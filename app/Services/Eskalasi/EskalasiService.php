<?php

namespace App\Services\Eskalasi;

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Models\Pengguna;
use App\Models\Tiket;
use App\Models\TiketEskalasi;
use App\Services\Notifikasi\NotifikasiService;
use App\Services\Tiket\TiketService;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Aksi eskalasi tiket oleh Command Center, Supervisor, dan Pimpinan, serta pengingat otomatis
 * (PRD revisi bagian 3.2, rantai eskalasi). Setiap aksi tercatat di tiket_eskalasi.
 */
class EskalasiService
{
    /** Batas perpanjangan batas penanganan per tiket oleh unit penanganan; Command Center dan Super Admin dikecualikan. */
    public const MAKS_PERPANJANGAN_SLA = 3;

    public function __construct(private readonly NotifikasiService $notifikasi) {}

    /** Apakah pengguna boleh mengingatkan, mengeskalasi, atau memperpanjang batas penanganan tiket ini. */
    public function bolehMenindak(Tiket $tiket, Pengguna $aktor): bool
    {
        return app(TiketService::class)->boleh($aktor, $tiket, Hak::EskalasiTindak);
    }

    /** Mengembalikan kalimat siapa yang diingatkan, untuk pesan ke pengirim. */
    public function ingatkanPic(Tiket $tiket, Pengguna $aktor): string
    {
        $this->pastikanAktor($tiket, $aktor, Hak::EskalasiTindak);

        // Ingatkan piket SPKT satuan tujuannya.
        $penerima = collect([$tiket->pic])->filter();
        $hasil = $tiket->pic ? 'Petugas personil '.$tiket->pic->nama.' diingatkan.' : null;
        if ($penerima->isEmpty()) {
            $penerima = $this->notifikasi->penerimaTiket($tiket, [PeranKode::PiketSpkt]);
            $hasil = $penerima->count().' piket SPKT '.$tiket->satuanTujuan->nama.' diingatkan.';
        }
        if ($penerima->isEmpty()) {
            throw new \DomainException('Pengingat tidak terkirim: '.$tiket->satuanTujuan->nama.' belum punya piket SPKT aktif.');
        }

        // Nama peran pengirim yang sebenarnya, bukan selalu Command Center.
        $pengirim = $aktor->perananAktif()->first(fn ($item) => in_array(Hak::EskalasiTindak->value, $item->hak, true))?->nama ?? 'Command Center';
        $this->notifikasi->kirim($penerima, 'Pengingat dari '.$pengirim, "Tiket {$tiket->nomor} lewat batas waktu. Segera tangani.", $tiket);
        $this->catat($tiket, 'ingatkan_pic', null, $aktor);

        return $hasil;
    }

    public function eskalasikan(Tiket $tiket, Pengguna $aktor, string $catatan): void
    {
        $this->pastikanAktor($tiket, $aktor, Hak::EskalasiTindak);
        if ($this->sudahDicatat($tiket, 'eskalasikan')) {
            throw new \DomainException('Tiket ini sudah dieskalasi.');
        }

        $penerima = $this->notifikasi->penerimaTiket($tiket, [PeranKode::CommandCenter]);
        $this->notifikasi->kirim($penerima, 'Eskalasi batas penanganan', "Tiket {$tiket->nomor} dieskalasi. {$catatan}", $tiket);
        $this->catat($tiket, 'eskalasikan', $catatan, $aktor);
    }

    /**
     * Tambah 1 jam dari batas sekarang (atau dari batas lama bila belum lewat). Poin respons tetap
     * dihitung dari target awal; alasan wajib tertulis.
     */
    public function perpanjangSla(Tiket $tiket, Pengguna $aktor, string $alasan): void
    {
        $this->pastikanAktor($tiket, $aktor, Hak::EskalasiTindak);

        // Tanpa batas, unit penanganan bisa memperpanjang batas penanganannya sendiri tanpa akhir.
        if (! $aktor->punyaPeran(PeranKode::CommandCenter) && ! $aktor->punyaPeran(PeranKode::SuperAdmin)
            && TiketEskalasi::where('tiket_id', $tiket->id)->where('jenis', 'perpanjang_sla')->count() >= self::MAKS_PERPANJANGAN_SLA) {
            throw new \DomainException('Batas penanganan tiket ini sudah diperpanjang '.self::MAKS_PERPANJANGAN_SLA.' kali. Tidak bisa diperpanjang lagi. Minta Command Center bila masih perlu.');
        }

        if ($tiket->dijeda()) {
            throw new \DomainException('Batas waktu tiket sedang dijeda karena menunggu validasi.');
        }

        $dasar = $tiket->sla_batas_at->isPast() ? now() : $tiket->sla_batas_at;
        $tiket->update(['sla_batas_at' => $dasar->copy()->addHour(), 'sla_peringatan_pada' => null]);

        $this->notifikasi->kirim(
            $this->notifikasi->penerimaTiket($tiket, [PeranKode::PiketSpkt, PeranKode::Supervisor]),
            'Batas waktu diperpanjang',
            "Tiket {$tiket->nomor} diperpanjang 1 jam. Alasan: {$alasan}",
            $tiket,
        );
        $this->catat($tiket, 'perpanjang_sla', $alasan, $aktor);
    }

    public function ambilAlih(Tiket $tiket, Pengguna $aktor, string $catatan): void
    {
        $this->pastikanAktor($tiket, $aktor, Hak::EskalasiAmbilAlih);
        if ($this->sudahDicatat($tiket, 'ambil_alih')) {
            throw new \DomainException('Tiket ini sudah ditandai diambil alih.');
        }

        $this->notifikasi->kirim(
            $this->notifikasi->penerimaTiket($tiket, [PeranKode::Supervisor, PeranKode::PiketSpkt]),
            'Tiket ditandai diambil alih Command Center',
            "Tiket {$tiket->nomor} ditandai diambil alih Command Center. {$catatan}",
            $tiket,
        );
        $this->catat($tiket, 'ambil_alih', $catatan, $aktor);
    }

    /**
     * Pengingat otomatis sekali per jenis per tiket. Mengembalikan false bila sudah pernah dicatat.
     *
     * @param  list<PeranKode>  $peran
     */
    public function otomatis(Tiket $tiket, string $jenis, array $peran, string $judul, string $pesan): bool
    {
        if ($this->sudahDicatat($tiket, $jenis)) {
            return false;
        }

        $this->notifikasi->kirim($this->notifikasi->penerimaTiket($tiket, $peran), $judul, $pesan, $tiket);
        $this->catat($tiket, $jenis, null, null);

        return true;
    }

    public function sudahDicatat(Tiket $tiket, string $jenis): bool
    {
        return TiketEskalasi::where('tiket_id', $tiket->id)->where('jenis', $jenis)->exists();
    }

    private function pastikanAktor(Tiket $tiket, Pengguna $aktor, Hak $hak): void
    {
        // Hak harus berlaku untuk tiket ini, bukan sekadar dimiliki di wilayah lain.
        if (! app(TiketService::class)->boleh($aktor, $tiket, $hak)) {
            throw new AuthorizationException('Peran Anda tidak boleh melakukan eskalasi ini.');
        }
    }

    private function catat(Tiket $tiket, string $jenis, ?string $catatan, ?Pengguna $aktor): void
    {
        TiketEskalasi::create([
            'tiket_id' => $tiket->id,
            'jenis' => $jenis,
            'catatan' => $catatan,
            'dibuat_oleh' => $aktor?->id,
            'waktu' => now(),
        ]);
    }
}
