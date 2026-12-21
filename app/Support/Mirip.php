<?php

namespace App\Support;

/**
 * Aturan "ejaan mirip" untuk kolom cari: kata dicari apa adanya (boleh bagian dari kata lain), dan kata huruf/angka
 * 5+ karakter juga cocok dengan kata utuh yang lebih atau kurang satu huruf, atau dua huruf bersebelahan yang tertukar,
 * mis. "silvia" menemukan "silva" dan "lutfhie" menemukan "luthfie".
 * Satu huruf yang berganti tidak dianggap mirip: itu biasanya kata lain ("kucing" bukan "kuning", "pasar" bukan "pasal"). Ejaan mirip harus kata utuh dan huruf pertamanya sama: tanpa itu "ternate" ikut menemukan
 * "alternatif" dan "kaimana" menemukan "bagaimana". Dipakai Antrean masuk (kueri) dan Ringkasan (di memori)
 * supaya jumlahnya sama.
 */
class Mirip
{
    /** Pola LIKE tanpa pembungkus %; "_" = tepat satu karakter. Kata pendek atau bertanda baca: kosong (cari apa adanya). */
    public static function pola(string $kata): array
    {
        $kata = mb_strtolower($kata);
        if (! preg_match('/^[\p{L}\p{N}]{5,}$/u', $kata)) {
            return [];
        }
        $huruf = mb_str_split($kata);
        $pola = [$kata];
        foreach (array_keys($huruf) as $i) {
            if ($i === 0) {
                continue;
            }
            $pola[] = implode('', array_replace($huruf, [$i => '']));
            $pola[] = implode('', array_slice($huruf, 0, $i)).'_'.implode('', array_slice($huruf, $i));
            // Dua huruf bersebelahan bertukar ("lutfhie" untuk "luthfie"), huruf pertama tetap.
            if (isset($huruf[$i + 1]) && $huruf[$i] !== $huruf[$i + 1]) {
                $pola[] = implode('', array_replace($huruf, [$i => $huruf[$i + 1], $i + 1 => $huruf[$i]]));
            }
        }

        return array_values(array_unique($pola));
    }

    /**
     * Regex ejaan mirip sebagai kata utuh, atau null bila kata dicari apa adanya. Sintaksnya sengaja yang sama-sama
     * dipahami preg, SQLite (fungsi regexp), dan PostgreSQL (~), supaya kueri dan memori memakai satu pola.
     */
    public static function regex(string $kata): ?string
    {
        $pola = self::pola($kata);

        return $pola === [] ? null
            : '(^|[^[:alnum:]])('.str_replace('_', '[[:alnum:]]', implode('|', $pola)).')($|[^[:alnum:]])';
    }

    public static function cocok(string $teks, string $kata): bool
    {
        $regex = self::regex($kata);

        return mb_stripos($teks, $kata) !== false
            || ($regex !== null && preg_match('/(*UCP)'.$regex.'/u', mb_strtolower($teks)) === 1);
    }
}
