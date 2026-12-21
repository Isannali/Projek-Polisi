<?php

namespace App\Services\Aduan;

use App\Enums\Hak;
use App\Models\Aduan;
use App\Models\Pengguna;
use App\Models\Satuan;
use App\Models\Tiket;
use App\Services\Audit\AuditLogger;
use App\Services\Tiket\TiketService;
use App\Services\Wilayah\PenentuWilayah;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Aduan dari kanal resmi (web, WhatsApp, telepon, surat). Aduan yang belum lengkap menunggu di antrean;
 * Command Center membuat tiket dari aduan yang lengkap. Kontak pelapor disimpan terenkripsi.
 */
class AduanService
{
    public const KANAL = ['web', 'whatsapp', 'telepon', 'surat', 'lainnya'];

    public function __construct(private readonly AuditLogger $audit, private readonly TiketService $tiket) {}

    /**
     * Terima aduan. Dengan kunci idempotensi yang sama, aduan yang sudah ada dikembalikan, bukan dibuat ulang.
     *
     * @param  array{kanal?: ?string, nama_pelapor?: ?string, kontak?: ?string, isi: string, lokasi_teks?: ?string, satuan_wilayah_id?: ?int}  $data
     * @return array{0: Aduan, 1: bool} aduan dan penanda apakah baru dibuat. $aktor: petugas yang mencatat (null bila dari API).
     */
    public function terima(array $data, ?string $kunci = null, ?Pengguna $aktor = null): array
    {
        if ($kunci !== null && ($ada = Aduan::where('kunci_idempotensi', $kunci)->first())) {
            return [$ada, false];
        }

        $aduan = new Aduan([
            'kode' => 'ADU-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
            'kanal' => in_array($data['kanal'] ?? 'web', self::KANAL, true) ? ($data['kanal'] ?? 'web') : 'lainnya',
            'nama_pelapor' => $data['nama_pelapor'] ?? null,
            'kontak' => $data['kontak'] ?? null,
            'isi' => trim($data['isi']),
            'lokasi_teks' => $data['lokasi_teks'] ?? null,
            'satuan_wilayah_id' => $data['satuan_wilayah_id']
                ?? app(PenentuWilayah::class)->tentukan($data['lokasi_teks'] ?? ''),
            'kunci_idempotensi' => $kunci,
        ]);
        $aduan->status = $aduan->kurang() === [] ? Aduan::STATUS_LENGKAP : Aduan::STATUS_BELUM_LENGKAP;

        try {
            $aduan->save();
        } catch (UniqueConstraintViolationException) {
            // Dua permintaan dengan kunci sama bersamaan: yang kalah mengembalikan yang menang.
            return [Aduan::where('kunci_idempotensi', $kunci)->firstOrFail(), false];
        }

        $this->audit->catat($aktor, 'aduan.terima', 'aduan', $aduan->id, null, ['kode' => $aduan->kode, 'kanal' => $aduan->kanal]);

        return [$aduan, true];
    }

    /** Lengkapi lokasi atau isi oleh petugas. Status menjadi lengkap bila semua syarat terpenuhi. */
    public function lengkapi(Aduan $aduan, Pengguna $aktor, array $data): Aduan
    {
        $this->pastikanHak($aktor, Hak::AduanKelola);

        return DB::transaction(function () use ($aduan, $aktor, $data) {
            $terkini = $this->antrean($aktor)->lockForUpdate()->findOrFail($aduan->id);
            $this->pastikanTerbuka($terkini);
            if (! $terkini->satuan_wilayah_id && ! isset($data['satuan_wilayah_id']) && filled($data['lokasi_teks'] ?? null)) {
                $data['satuan_wilayah_id'] = app(PenentuWilayah::class)->tentukan($data['lokasi_teks']);
            }
            if (isset($data['satuan_wilayah_id'])) {
                $this->wilayah($aktor)->whereKey($data['satuan_wilayah_id'])->firstOrFail();
            }

            $sebelum = ['status' => $terkini->status];
            $terkini->fill(array_filter([
                'isi' => isset($data['isi']) ? trim($data['isi']) : null,
                'lokasi_teks' => $data['lokasi_teks'] ?? null,
                'satuan_wilayah_id' => $data['satuan_wilayah_id'] ?? null,
            ], fn ($nilai) => $nilai !== null && $nilai !== ''));
            $terkini->status = $terkini->kurang() === [] ? Aduan::STATUS_LENGKAP : Aduan::STATUS_BELUM_LENGKAP;
            $terkini->diproses_oleh = $aktor->id;
            $terkini->save();

            $this->audit->catat($aktor, 'aduan.lengkapi', 'aduan', $terkini->id, $sebelum, ['status' => $terkini->status]);

            return $terkini;
        });
    }

    public function jadikanTiket(Aduan $aduan, Pengguna $aktor, Satuan $tujuan, string $urgensi, bool $langsungKePolres = false): Tiket
    {
        $this->pastikanHak($aktor, Hak::AduanDistribusi);

        $jenis = $langsungKePolres ? TiketService::JENIS_POLRES : TiketService::JENIS_TUJUAN;
        if (! $tujuan->aktif || ! in_array($tujuan->jenis, $jenis, true)) {
            throw new DomainException($langsungKePolres ? 'Pilih Polres yang aktif.' : 'Pilih Polda yang aktif.');
        }

        return DB::transaction(function () use ($aduan, $aktor, $tujuan, $urgensi, $langsungKePolres) {
            $terkini = $this->antrean($aktor)->lockForUpdate()->findOrFail($aduan->id);

            if ($terkini->status !== Aduan::STATUS_LENGKAP) {
                throw new DomainException('Hanya aduan yang sudah lengkap dapat dijadikan tiket.');
            }

            if ($langsungKePolres) {
                $induk = $tujuan->induk;
                if ($induk?->jenis !== 'polda' || ! $induk->aktif
                    || ($terkini->wilayah && ! str_starts_with($terkini->wilayah->path, $induk->path))) {
                    throw new DomainException('Polres tujuan harus berada di Polda wilayah aduan.');
                }
            }

            $tiket = $this->tiket->buat($aktor, [
                'satuan_tujuan_id' => $tujuan->id,
                'ringkasan' => Str::limit($terkini->isi, 200),
                'tingkat_urgensi' => $urgensi,
                'wilayah_teks' => $terkini->lokasi_teks ?: $terkini->wilayah?->nama,
            ], dariAduan: true);
            $terkini->update(['status' => Aduan::STATUS_TIKET, 'tiket_id' => $tiket->id, 'diproses_oleh' => $aktor->id,
                'satuan_wilayah_id' => $terkini->satuan_wilayah_id ?? $tujuan->id]);
            $tiket = $this->tiket->ubahStatus($tiket, $aktor, \App\Enums\StatusTiket::Terkirim);
            $this->audit->catat($aktor, 'aduan.tiket', 'aduan', $terkini->id, ['status' => Aduan::STATUS_LENGKAP], ['tiket' => $tiket->nomor]);

            return $tiket;
        });
    }

    public function tolak(Aduan $aduan, Pengguna $aktor, string $alasan): Aduan
    {
        $this->pastikanHak($aktor, Hak::AduanKelola);

        if (blank($alasan)) {
            throw new DomainException('Alasan penolakan wajib diisi.');
        }

        return DB::transaction(function () use ($aduan, $aktor, $alasan) {
            $terkini = $this->antrean($aktor)->lockForUpdate()->findOrFail($aduan->id);
            $this->pastikanTerbuka($terkini);

            $terkini->update(['status' => Aduan::STATUS_DITOLAK, 'alasan_tolak' => trim($alasan), 'diproses_oleh' => $aktor->id]);
            $this->audit->catat($aktor, 'aduan.tolak', 'aduan', $terkini->id, null, ['alasan' => trim($alasan)]);

            return $terkini;
        });
    }

    private function pastikanHak(Pengguna $aktor, Hak $hak): void
    {
        if (! $aktor->punyaHak($hak)) {
            throw new AuthorizationException('Peran Anda tidak punya hak untuk tindakan ini.');
        }
    }

    public function antrean(Pengguna $aktor): Builder
    {
        $query = Aduan::query();
        if ($this->nasional($aktor)) {
            return $query;
        }

        return $query->whereIn('satuan_wilayah_id', $this->wilayah($aktor)->select('id'));
    }

    public function wilayah(Pengguna $aktor): Builder
    {
        $query = Satuan::query()->where('aktif', true);
        if ($this->nasional($aktor)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($aktor) {
            $q->whereRaw('1 = 0');
            foreach ($aktor->perananAktif() as $item) {
                if ($item->cakupan->jenis === 'polda' && in_array(Hak::AduanKelola->value, $item->hak, true)) {
                    $q->orWhere('path', 'like', $item->cakupan->path.'%');
                }
            }
        });
    }

    private function nasional(Pengguna $aktor): bool
    {
        return $aktor->perananAktif()->contains(fn ($item) => $item->cakupan->jenis === 'mabes'
            && in_array(Hak::AduanKelola->value, $item->hak, true));
    }

    private function pastikanTerbuka(Aduan $aduan): void
    {
        if (in_array($aduan->status, [Aduan::STATUS_TIKET, Aduan::STATUS_DITOLAK], true)) {
            throw new DomainException('Aduan ini sudah diproses.');
        }
    }
}
