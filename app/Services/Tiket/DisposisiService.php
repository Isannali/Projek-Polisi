<?php

namespace App\Services\Tiket;

use App\Enums\Hak;
use App\Enums\StatusTiket;
use App\Models\Pengguna;
use App\Models\Satuan;
use App\Models\Tiket;
use App\Models\TiketBukti;
use App\Models\TiketDisposisi;
use App\Models\TiketDisposisiPerintah;
use App\Models\TiketDisposisiPerintahKomentar;
use App\Models\TiketKomentar;
use App\Services\Audit\AuditLogger;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Disposisi tiket lewat link. Polda membuat link per penerima dan mengirimnya sendiri (misalnya lewat
 * WhatsApp); sistem tidak mengirim pesan. Token acak adalah satu-satunya kredensial: disimpan sebagai hash,
 * berkedaluwarsa, dan hanya terlihat sekali saat dibuat.
 */
class DisposisiService
{
    private const MAKS_BUKTI = 20;

    public function __construct(private readonly TiketService $tiket, private readonly AuditLogger $audit) {}

    /** @return array{disposisi: TiketDisposisi, token: string} */
    public function buat(Tiket $tiket, Pengguna $aktor, Satuan $satuan, ?string $bagian = null, ?string $instruksi = null): array
    {
        $this->pastikanBolehKelola($tiket, $aktor);
        $bagian = self::namaBagian(trim((string) $bagian) ?: null, $satuan);

        return DB::transaction(function () use ($tiket, $aktor, $satuan, $bagian, $instruksi) {
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);
            $this->pastikanTiketBerjalan($terkini);

            if (! str_starts_with($satuan->path, $terkini->satuanTujuan()->firstOrFail()->path)) {
                throw new DomainException('Penerima harus satuan tujuan tiket atau satuan di bawahnya.');
            }

            // Polda sendiri hanya sebagai satker (bagian terisi).
            if ($aktor->operatorPolda() && $satuan->jenis !== \App\Models\Satuan::INSTANSI && ! ($bagian !== null && $satuan->id === $terkini->satuan_tujuan_id)
                && ($satuan->parent_id !== $terkini->satuan_tujuan_id || ! in_array($satuan->jenis, TiketService::JENIS_POLRES, true))) {
                throw new DomainException($satuan->id === $terkini->satuan_tujuan_id
                    ? 'Pilih satker (fungsi) bila penerimanya Polda sendiri.' : 'Pilih Polres di bawah Polda tujuan tiket.');
            }

            if (TiketDisposisi::where('tiket_id', $terkini->id)->where('satuan_id', $satuan->id)->where('bagian', $bagian)->whereNull('dicabut_pada')->exists()) {
                throw new DomainException('Penerima ini sudah punya link. Pakai "Buka link" pada daftar penerima.');
            }

            [$token, $rahasia] = $this->rahasiaBaru();
            $disposisi = TiketDisposisi::create($rahasia + [
                'tiket_id' => $terkini->id, 'satuan_id' => $satuan->id, 'bagian' => $bagian,
                'instruksi' => trim((string) $instruksi) ?: null, 'dibuat_oleh' => $aktor->id,
            ]);
            $this->audit->catat($aktor, 'tiket.disposisi', 'tiket', $terkini->id, null, ['disposisi_id' => $disposisi->id, 'satuan_id' => $satuan->id, 'bagian' => $bagian]);

            return ['disposisi' => $disposisi, 'token' => $token];
        });
    }

    /**
     * Satu lembar untuk banyak penerima: link per penerima dengan perintah yang sama, semuanya atau tidak sama sekali.
     *
     * @param  list<array{0: Satuan, 1: ?string}>  $penerima
     * @param  list<string>  $perintah
     * @return list<array{disposisi: TiketDisposisi, token: string}>
     */
    public function buatLembar(Tiket $tiket, Pengguna $aktor, array $penerima, array $perintah): array
    {
        if ($penerima === []) {
            throw new DomainException('Pilih minimal satu penerima.');
        }
        if ($perintah === []) {
            throw new DomainException('Pilih atau tulis minimal satu perintah.');
        }
        $instruksi = mb_substr(collect($perintah)->values()->map(fn ($teks, $i) => ($i + 1).'. '.$teks)->implode("\n"), 0, 1000);

        return DB::transaction(function () use ($tiket, $aktor, $penerima, $perintah, $instruksi) {
            $hasil = [];
            foreach ($penerima as [$satuan, $bagian]) {
                $dibuat = $this->buat($tiket, $aktor, $satuan, $bagian, $instruksi);
                foreach (array_values($perintah) as $i => $teks) {
                    TiketDisposisiPerintah::create(['disposisi_id' => $dibuat['disposisi']->id, 'urutan' => $i + 1, 'teks' => mb_substr($teks, 0, 500)]);
                }
                $hasil[] = $dibuat;
            }

            return $hasil;
        });
    }

    /** Penerima menandai satu perintah sudah dilaksanakan; menekan dua kali tidak mengubah apa pun. */
    public function tandaiPerintahSelesai(TiketDisposisi $disposisi, int $perintahId, ?string $komentar = null): TiketDisposisiPerintah
    {
        $perintah = $disposisi->perintah()->findOrFail($perintahId);
        if ($perintah->selesai_pada === null) {
            $perintah->update(['selesai_pada' => now(), 'selesai_oleh' => $disposisi->nama_petugas]);
            $this->audit->catat(null, 'tiket.perintah_selesai', 'tiket', $disposisi->tiket_id, null, ['disposisi_id' => $disposisi->id, 'perintah_id' => $perintah->id]);
            if (filled($komentar)) {
                $this->komentariPerintah($disposisi, $perintah->id, $komentar);
            }
        }

        return $perintah;
    }

    /** Penerima menambah langkah sendiri; paling banyak 20 yang masih berlaku. */
    public function tambahPerintah(TiketDisposisi $disposisi, string $teks): TiketDisposisiPerintah
    {
        if ($disposisi->perintah()->count() >= 20) {
            throw new DomainException('Paling banyak 20 langkah.');
        }
        $perintah = $disposisi->perintahSemua()->create([
            'urutan' => (int) $disposisi->perintahSemua()->max('urutan') + 1, 'teks' => mb_substr($teks, 0, 500), 'ditambah_penerima' => true,
        ]);
        $this->audit->catat(null, 'tiket.perintah_tambah', 'tiket', $disposisi->tiket_id, null, ['disposisi_id' => $disposisi->id, 'perintah_id' => $perintah->id]);

        return $perintah;
    }

    /** Langkah yang belum dilaksanakan boleh dihapus; barisnya disimpan supaya pemantau tahu. */
    public function hapusPerintah(TiketDisposisi $disposisi, int $perintahId): void
    {
        $perintah = $disposisi->perintah()->findOrFail($perintahId);
        if ($perintah->selesai_pada !== null) {
            throw new DomainException('Langkah yang sudah dilaksanakan tidak bisa dihapus.');
        }
        $perintah->update(['dihapus_pada' => now()]);
        $this->audit->catat(null, 'tiket.perintah_hapus', 'tiket', $disposisi->tiket_id, null, ['disposisi_id' => $disposisi->id, 'perintah_id' => $perintah->id]);
    }

    /** Penulis hanya bagian dan satuan penerima, bukan nama atau NRP petugas. */
    public function komentariPerintah(TiketDisposisi $disposisi, int $perintahId, string $teks): TiketDisposisiPerintahKomentar
    {
        $perintah = $disposisi->perintah()->findOrFail($perintahId);
        $komentar = $perintah->komentar()->create(['teks' => mb_substr($teks, 0, 1000), 'penulis' => mb_substr($disposisi->penerima(), 0, 150)]);
        $this->audit->catat(null, 'tiket.perintah_komentar', 'tiket', $disposisi->tiket_id, null, ['disposisi_id' => $disposisi->id, 'perintah_id' => $perintah->id]);

        return $komentar;
    }

    /** Polres dan Polsek memakai nama satuan (Sat…), Polda memakai nama direktorat (Dit…). */
    public static function tingkatPolres(Satuan $satuan): bool
    {
        return in_array($satuan->jenis, ['polres', 'polresta', 'polrestabes', 'polsek'], true);
    }

    /** Nama fungsi mengikuti tingkat penerima; nama di luar daftar (data lama) dibiarkan apa adanya. */
    public static function namaBagian(?string $bagian, Satuan $satuan): ?string
    {
        $daftar = config('fungsi.bagian');
        $polda = isset($daftar[$bagian]) ? $bagian : array_search($bagian, $daftar, true);
        if ($bagian === null || $polda === false) {
            return $bagian;
        }

        return self::tingkatPolres($satuan) ? $daftar[$polda] : $polda;
    }

    /** Link baru untuk penerima yang sama. Link lama langsung mati.
     * @return array{disposisi: TiketDisposisi, token: string} */
    public function buatUlang(TiketDisposisi $disposisi, Pengguna $aktor): array
    {
        $this->pastikanBolehKelola($disposisi->tiket, $aktor);
        $this->pastikanTiketBerjalan($disposisi->tiket);

        [$token, $rahasia] = $this->rahasiaBaru();
        $disposisi->update($rahasia + ['dicabut_pada' => null, 'dibuka_pada' => null]);
        $this->audit->catat($aktor, 'tiket.disposisi_ulang', 'tiket', $disposisi->tiket_id, null, ['disposisi_id' => $disposisi->id]);

        return ['disposisi' => $disposisi, 'token' => $token];
    }

    public function cabut(TiketDisposisi $disposisi, Pengguna $aktor): void
    {
        $this->pastikanBolehKelola($disposisi->tiket, $aktor);
        $this->pastikanTiketBerjalan($disposisi->tiket);

        $disposisi->update(['dicabut_pada' => now()]);
        // Link turunan berasal dari link ini, jadi ikut mati.
        $disposisi->anak()->whereNull('dicabut_pada')->update(['dicabut_pada' => now()]);
        $this->audit->catat($aktor, 'tiket.disposisi_cabut', 'tiket', $disposisi->tiket_id, null, ['disposisi_id' => $disposisi->id]);
        // Penerima yang tersisa bisa saja sudah lengkap semua. Tanpa aktor: pencabut bukan pelaksana, jadi ia tetap boleh memvalidasi.
        $this->tiket->ajukanBilaLengkap($disposisi->tiket, null);
    }

    /**
     * Koreksi salah input: link penerima lama dicabut dan link untuk penerima yang benar dibuat dalam satu langkah,
     * dengan fungsi dan instruksi yang sama. Bukti yang sudah diunggah penerima lama tetap tercatat di tiket.
     *
     * @return array{disposisi: TiketDisposisi, token: string}
     */
    public function ganti(TiketDisposisi $lama, Pengguna $aktor, Satuan $baru, string $alasan): array
    {
        $this->pastikanBolehKelola($lama->tiket, $aktor);

        if (trim($alasan) === '') {
            throw new DomainException('Alasan penggantian penerima wajib diisi.');
        }
        if ($lama->induk_id !== null) {
            throw new DomainException('Hanya penerima utama yang bisa diganti. Link di bawahnya ikut dicabut bersama link utamanya.');
        }
        if ($lama->dicabut_pada !== null) {
            throw new DomainException('Link ini sudah dicabut. Buat link untuk penerima yang benar.');
        }
        if ($baru->id === $lama->satuan_id) {
            throw new DomainException('Pilih penerima yang berbeda dari penerima saat ini.');
        }

        return DB::transaction(function () use ($lama, $aktor, $baru, $alasan) {
            $hasil = $this->buat($lama->tiket, $aktor, $baru, $lama->bagian, $lama->instruksi);

            $lama->update(['dicabut_pada' => now()]);
            // Link turunan berasal dari link lama, jadi ikut mati.
            $lama->anak()->whereNull('dicabut_pada')->update(['dicabut_pada' => now()]);

            $catatan = 'Penerima diganti dari '.$lama->penerima().' ke '.$hasil['disposisi']->penerima().'. Alasan: '.trim($alasan);
            TiketKomentar::create(['tiket_id' => $lama->tiket_id, 'pengguna_id' => $aktor->id, 'isi' => $catatan, 'waktu' => now()]);
            $this->audit->catat($aktor, 'tiket.disposisi_ganti', 'tiket', $lama->tiket_id,
                ['disposisi_id' => $lama->id, 'satuan_id' => $lama->satuan_id],
                ['disposisi_id' => $hasil['disposisi']->id, 'satuan_id' => $baru->id, 'alasan' => trim($alasan)]);

            return $hasil;
        });
    }

    /**
     * Polres penerima link menyatakan bukan wilayahnya: Polda membuat link untuk Polres yang benar lalu mencabut link lama.
     *
     * @return array{disposisi: TiketDisposisi, token: string}
     */
    public function pindah(TiketDisposisi $lama, Pengguna $aktor, Satuan $satuan): array
    {
        if ($lama->satuan_id === $satuan->id) {
            throw new DomainException('Pilih Polres lain.');
        }

        return DB::transaction(function () use ($lama, $aktor, $satuan) {
            $baru = $this->buat($lama->tiket, $aktor, $satuan, null, $lama->instruksi);
            $this->cabut($lama, $aktor);

            return $baru;
        });
    }

    /** Disposisi untuk token, hanya bila link masih berlaku. */
    public function cari(string $token): ?TiketDisposisi
    {
        $disposisi = TiketDisposisi::query()->where('token_hash', hash('sha256', $token))->first();

        // Tiket yang sudah ditutup tidak lagi bisa dibuka lewat link. Barisnya tidak dicabut, supaya riwayat
        // Polres dan KPI penerima tetap utuh.
        return $disposisi?->aktif() && ! $disposisi->tiket->status->selesai() ? $disposisi : null;
    }

    /** Pembukaan pertama link dicatat sekali: waktu dan jejak audit. */
    public function catatDibuka(TiketDisposisi $disposisi): void
    {
        if ($disposisi->dibuka_pada === null) {
            $disposisi->update(['dibuka_pada' => now()]);
            $this->audit->catat(null, 'tiket.disposisi_dibuka', 'tiket', $disposisi->tiket_id, null, ['disposisi_id' => $disposisi->id]);
        }
    }

    public function unggah(TiketDisposisi $disposisi, string $tahap, ?string $nama, ?string $nrp, ?UploadedFile $berkas, ?string $tautan, ?string $tindakan = null, ?string $komentar = null): TiketBukti
    {
        if ($disposisi->bukti()->count() >= self::MAKS_BUKTI) {
            throw new DomainException('Batas '.self::MAKS_BUKTI.' bukti untuk link ini sudah tercapai.');
        }

        $data = ['disposisi_id' => $disposisi->id, 'nama_pengunggah' => $nama, 'nrp_pengunggah' => $nrp, 'tindakan' => $tindakan, 'komentar' => $komentar];

        return $berkas
            ? $this->tiket->unggahBerkas($disposisi->tiket, null, $berkas, $tahap, $data + ['tautan' => $tautan])
            : $this->tiket->tambahBukti($disposisi->tiket, null, 'tautan', $tautan, tahap: $tahap, dariLink: $data);
    }

    /**
     * Beberapa berkas sekaligus dari satu link. Jumlah bukti link tetap dibatasi MAKS_BUKTI.
     *
     * @param  list<UploadedFile>  $berkas
     * @return list<TiketBukti>
     */
    public function unggahBanyak(TiketDisposisi $disposisi, string $tahap, ?string $nama, ?string $nrp, array $berkas, array $tautan, ?string $tindakan = null, ?string $komentar = null): array
    {
        if ($disposisi->bukti()->count() + count($berkas) + count($tautan) > self::MAKS_BUKTI) {
            throw new DomainException('Batas '.self::MAKS_BUKTI.' bukti untuk link ini sudah tercapai.');
        }

        $data = ['disposisi_id' => $disposisi->id, 'nama_pengunggah' => $nama, 'nrp_pengunggah' => $nrp, 'tindakan' => $tindakan, 'komentar' => $komentar];

        return $this->tiket->unggahBanyak($disposisi->tiket, null, $berkas, $tahap, $data + [
            'tautan' => $tautan[0] ?? null,
            'tautan_tambahan' => array_slice($tautan, 1),
        ]);
    }

    /** @param list<array{tautan: ?string, berkas: list<UploadedFile>}> $postingan */
    public function unggahPerPostingan(TiketDisposisi $disposisi, string $tahap, ?string $nama, ?string $nrp, array $postingan, ?string $tindakan = null, ?string $komentar = null): array
    {
        $jumlah = array_sum(array_map(fn ($item) => count($item['berkas']) ?: (filled($item['tautan']) ? 1 : 0), $postingan));
        if ($disposisi->bukti()->count() + $jumlah > self::MAKS_BUKTI) {
            throw new DomainException('Batas '.self::MAKS_BUKTI.' bukti untuk link ini sudah tercapai.');
        }

        return $this->tiket->unggahPerPostingan($disposisi->tiket, null, $postingan, $tahap, [
            'disposisi_id' => $disposisi->id,
            'nama_pengunggah' => $nama,
            'nrp_pengunggah' => $nrp,
            'tindakan' => $tindakan,
            'komentar' => $komentar,
        ]);
    }

    /**
     * Penerima link sudah membalas di postingan. Waktunya dicatat sebagai respons awal tanpa berkas, supaya poin
     * respons mengukur kecepatan membalas. Tindakan dan foto dikirim sesudah itu, lewat unggah penyelesaian.
     */
    public function catatBalasan(TiketDisposisi $disposisi, ?string $nama, ?string $nrp): TiketBukti
    {
        if ($disposisi->bukti()->count() >= self::MAKS_BUKTI) {
            throw new DomainException('Batas '.self::MAKS_BUKTI.' bukti untuk link ini sudah tercapai.');
        }

        return $this->tiket->tambahBukti($disposisi->tiket, null, 'balasan', null, null, null, tahap: 'respons', dariLink: [
            'disposisi_id' => $disposisi->id,
            'nama_pengunggah' => $nama,
            'nrp_pengunggah' => $nrp,
        ]);
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function rahasiaBaru(): array
    {
        $token = Str::random(40);

        return [$token, [
            'token_hash' => hash('sha256', $token),
            'token_enkripsi' => $token,
            'kedaluwarsa_pada' => now()->addHours((int) config('ews.disposisi_berlaku_jam')),
        ]];
    }

    private function pastikanBolehKelola(Tiket $tiket, Pengguna $aktor): void
    {
        if (! $this->tiket->boleh($aktor, $tiket, Hak::TiketDisposisi)) {
            throw new AuthorizationException('Peran Anda tidak punya hak membuat link penanganan untuk tiket ini.');
        }
    }

    private function pastikanTiketBerjalan(Tiket $tiket): void
    {
        if (($tiket->status === StatusTiket::Baru || $tiket->status->selesai())) {
            throw new DomainException('Link penanganan hanya untuk tiket yang sudah terkirim dan belum ditutup.');
        }
    }
}
