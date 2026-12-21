<?php

namespace App\Services\Teks;

/**
 * Penyaring promo judi online yang menumpang kata kunci (mis. "POLISI SLOT" di tengah iklan slot gacor).
 * Teks dinormalkan (huruf kecil, g4c0r jadi gacor, pemisah disisipkan G❈A❈C❈O❈R dibuang untuk gacor/maxwin), lalu:
 * gacor/maxwin 3 kali atau lebih selalu promo; selain itu promo bila tanpa kata penegakan hukum/imbauan dan memuat
 * satu istilah kuat (pola slot, slot gacor, rtp live, depo pulsa, ...) atau tiga istilah lemah berbeda (slot, zeus, jackpot, ...).
 * Berita pengungkapan, pemblokiran, atau imbauan memuat kata penegakan sehingga tetap masuk.
 * shortcut: daftar istilah ditulis tangan; promo dengan jargon baru atau satu istilah lemah saja (mis. hanya "togel") lolos,
 * dan promo yang menyelipkan kata seperti "bahaya" lolos. Yang lolos ditangkap lapisan autonomus (promosi_judi).
 */
class PromoJudi
{
    private const BATAS = 3;

    private const PEMBUKA = '/gacor|maxwin/';

    private const KUAT = [
        // "gacor" sendirian bisa berarti burung atau mesin yang bagus; hanya rangkaian judi yang kuat.
        '/maxwin/', '/(?:pola|slot|situs|link|room|jam) ?gacor/', '/\bgacor hari ini\b/', '/\brtp live\b/', '/\bpola slot\b/', '/\bbocoran slot\b/', '/\bscatter hitam\b/', '/\bjp paus\b/',
        '/\blink alternatif\b/', '/\bslot ?88\b/', '/\bbonus new member\b/', '/\bdepo(?:sit)? (?:via )?(?:pulsa|dana|ovo|gopay)\b/',
        '/\bwd berapa ?pun dibayar\b/',
    ];

    private const LEMAH = [
        '/\bslot\b/', '/\btogel\b/', '/\bzeus\b/', '/\bolympus\b/', '/\bmahjong\b/', '/\bstarlight princess\b/', '/\bsweet bonanza\b/',
        '/\bpragmatic\b/', '/\bpg ?soft\b/', '/\bscatter\b/', '/\bjackpot\b/', '/\brtp\b/', '/\bjp\b/', '/\bdeposit\b/', '/\bdepo\b/',
        '/\bwd\b/', '/\bmember baru\b/', '/\bdaftar sekarang\b/', '/\blink di bio\b/', '/\bsitus\b/',
    ];

    private const PENEGAKAN = '/\b(?:tangkap|ditangkap|menangkap|penangkapan|tertangkap|ungkap|diungkap|mengungkap|pengungkapan|bongkar|dibongkar|membongkar'
        .'|tersangka|diamankan|mengamankan|ringkus|diringkus|berantas|memberantas|pemberantasan|blokir|diblokir|memblokir|pemblokiran'
        .'|sita|disita|menyita|penyitaan|pelaku|sidang|vonis|penjara|pidana|razia|imbau|imbauan|mengimbau|bahaya|jerat|dijerat'
        .'|kominfo|komdigi|satgas)\b/';

    public static function cocok(string $teks): bool
    {
        // Angka yang menyamar jadi huruf hanya untuk pencocokan; teks asli tidak berubah.
        $teks = strtr(mb_strtolower($teks), ['4' => 'a', '0' => 'o', '1' => 'i', '3' => 'e']);
        // Bentuk rapat menangkap g.a.c.o.r dan G❈A❈C❈O❈R; hanya untuk istilah satu kata agar tidak menyambung antarkata.
        $rapat = preg_replace('/[^\p{L}\p{N}]+/u', '', $teks) ?? $teks;
        if (preg_match_all(self::PEMBUKA, $rapat) >= self::BATAS || preg_match_all(self::PEMBUKA, $teks) >= self::BATAS) {
            return true;
        }
        if (self::penegakan($teks)) {
            return false;
        }
        $cocok = fn (array $pola) => count(array_filter($pola, fn (string $p) => preg_match($p, $teks)));
        $lemah = $cocok(self::LEMAH);

        // gacor yang disamarkan dan sendirian (motor gacor) bukan promo; harus ditemani istilah judi lain.
        return str_contains($rapat, 'maxwin') || $cocok(self::KUAT) >= 1 || $lemah >= self::BATAS
            || (str_contains($rapat, 'gacor') && $lemah >= 1);
    }

    /** Teks memuat kata penegakan hukum, pemblokiran, atau imbauan (ciri berita, bukan promo). */
    public static function penegakan(string $teks): bool
    {
        return (bool) preg_match(self::PENEGAKAN, mb_strtolower($teks));
    }
}
