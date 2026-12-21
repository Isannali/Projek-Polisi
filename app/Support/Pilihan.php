<?php

namespace App\Support;

/** Filter multi-pilih: nilai dari URL berupa larik (level[]=a&level[]=b) atau teks berkoma (level=a,b). */
class Pilihan
{
    /**
     * @param  list<string>  $boleh
     * @return list<string> pilihan yang sah, dalam urutan $boleh
     */
    public static function daftar(mixed $nilai, array $boleh): array
    {
        $nilai = is_array($nilai) ? $nilai : explode(',', is_string($nilai) ? $nilai : '');

        return array_values(array_intersect($boleh, array_filter($nilai, 'is_string')));
    }

    /** Filter untuk tautan: nilai kosong dibuang, pilihan ganda jadi teks berkoma supaya URL tetap `tingkat=kritis,tinggi`. */
    public static function kueri(array $filter): array
    {
        return array_map(fn ($n) => is_array($n) ? implode(',', $n) : $n, array_filter($filter, fn ($n) => $n !== null && $n !== []));
    }

    /** Bentuk untuk tautan dan input tersembunyi: "a,b", atau null bila kosong. */
    public static function teks(array $daftar): ?string
    {
        return $daftar ? implode(',', $daftar) : null;
    }
}
