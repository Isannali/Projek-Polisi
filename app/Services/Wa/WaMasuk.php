<?php

namespace App\Services\Wa;

use App\Models\Tiket;
use App\Models\WaNomor;
use App\Models\WaPesan;
use Carbon\CarbonInterface;

/**
 * Menerima pesan WhatsApp masuk dari penyedia mana pun (penyedia hanya perlu memanggil terima()).
 * Hanya nomor Polsek yang sudah didaftarkan yang diterima. Bila pesan memuat nomor tiket milik satuan
 * pengirim atau induknya, pesan langsung dilekatkan ke tiket itu; bila tidak, ia menunggu di kotak masuk WA Center.
 */
class WaMasuk
{
    /** @return ?WaPesan null bila nomor pengirim belum terdaftar atau nonaktif (pesan tidak disimpan). */
    public function terima(string $dari, string $isi, ?string $idEksternal = null, ?CarbonInterface $waktu = null): ?WaPesan
    {
        $nomor = WaNomor::normalisasi($dari);
        $terdaftar = $nomor ? WaNomor::where('nomor', $nomor)->where('aktif', true)->first() : null;
        if (! $terdaftar) {
            return null;
        }

        if ($idEksternal && ($ada = WaPesan::where('id_eksternal', $idEksternal)->first())) {
            return $ada;
        }

        return WaPesan::create([
            'wa_nomor_id' => $terdaftar->id,
            'id_eksternal' => $idEksternal,
            'isi' => $isi,
            'diterima_pada' => $waktu ?? now(),
            'tiket_id' => $this->cariTiket($isi, $terdaftar)?->id,
        ]);
    }

    private function cariTiket(string $isi, WaNomor $nomor): ?Tiket
    {
        preg_match_all('/EWS-[A-Z0-9-]+?-\d{4}-\d{5}/i', $isi, $cocok);
        if ($cocok[0] === []) {
            return null;
        }

        // Tiket milik satuan pengirim atau satuan induknya: Polda yang mendisposisikan tiket ke Polres/Polsek
        // menerima laporan balik dari bawahan lewat nomor tiketnya. Satuan lain Polda tetap tidak terjangkau.
        $satuan = $nomor->satuan()->first();
        $idSatuan = $satuan ? array_filter(explode('/', (string) $satuan->path)) : [];
        $idSatuan[] = $nomor->satuan_id;

        return Tiket::whereIn('nomor', array_map('strtoupper', $cocok[0]))
            ->whereIn('satuan_tujuan_id', $idSatuan)
            ->first();
    }
}
