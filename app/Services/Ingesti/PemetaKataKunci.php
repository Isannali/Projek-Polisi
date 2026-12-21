<?php

namespace App\Services\Ingesti;

use Illuminate\Support\Str;

/**
 * Memetakan satu item hasil scraping ke kata kunci yang benar-benar dimuat teksnya. Huruf besar/kecil dan
 * diakritik diabaikan; tiap kata frasa harus ada utuh (batas kata, urutan bebas), termasuk "#kata" dan kata kunci tanpa spasi sebagai tagar.
 */
class PemetaKataKunci
{
    /** Variasi terbatas untuk isu perundungan; bukan substring atau fuzzy matching umum. */
    private const VARIASI_BULLY = ['bully', 'bullying', 'dibully', 'membully', 'pembullyan', 'perundungan', 'merundung', 'dirundung'];

    /**
     * @param  array{teks?: string, judul?: string}  $item
     * @param  array<int, string|list<string>>  $kata  id kata kunci => teks kata kunci, atau kata beserta variannya
     * @return array<int, int> id kata kunci yang cocok
     */
    public function cocok(array $item, array $kata): array
    {
        $mentah = Str::ascii(mb_strtolower(($item['judul'] ?? '').' '.($item['teks'] ?? '')));
        $teks = ' '.$this->normal($mentah).' ';
        $hasil = [];
        $kataTeks = explode(' ', trim($teks));
        $adaBully = array_intersect(self::VARIASI_BULLY, $kataTeks) !== [];

        foreach ($kata as $id => $istilah) {
            foreach ((array) $istilah as $frasa) {
                if ($this->cocokFrasa((string) $frasa, $teks, $mentah, $kataTeks, $adaBully)) {
                    $hasil[] = $id;
                    break;
                }
            }
        }

        return $hasil;
    }

    /** @param  list<string>  $kataTeks */
    private function cocokFrasa(string $frasa, string $teks, string $mentah, array $kataTeks, bool $adaBully): bool
    {
        $normal = $this->normal($frasa);
        if ($normal === '') {
            return false;
        }
        $tanpaSpasi = str_replace(' ', '', $normal);
        // Frasa juga cocok bila semua katanya ada di teks dengan urutan bebas ("terima kasih pak polisi").
        foreach (explode(' ', $normal) as $token) {
            if (! in_array($token, $kataTeks, true) && ! ($adaBully && in_array($token, self::VARIASI_BULLY, true))) {
                return str_contains($teks, ' '.$tanpaSpasi.' ')
                    || preg_match('/#'.preg_quote($tanpaSpasi, '/').'(?![a-z0-9])/', $mentah) === 1;
            }
        }

        return true;
    }

    private function normal(string $teks): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::ascii(mb_strtolower($teks))) ?? '');
    }
}
