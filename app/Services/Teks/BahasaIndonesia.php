<?php

namespace App\Services\Teks;

/**
 * Penyaring kasar untuk konten media sosial dari luar Indonesia (mis. kata "sabu" yang di bahasa Odia berarti "semua").
 * shortcut: heuristik kata penghubung, bukan deteksi bahasa penuh; teks di bawah 4 kata tidak dinilai, ganti dengan
 * pustaka deteksi bahasa bila masih banyak yang lolos.
 */
class BahasaIndonesia
{
    private const KATA_UMUM = [
        'yang', 'dan', 'di', 'ke', 'dari', 'ini', 'itu', 'untuk', 'dengan', 'tidak', 'nggak', 'gak', 'ga', 'ada', 'pada', 'akan',
        'saya', 'aku', 'kita', 'kami', 'kamu', 'anda', 'dia', 'mereka', 'juga', 'sudah', 'udah', 'belum', 'bisa', 'karena', 'atau',
        'sama', 'lagi', 'aja', 'banget', 'dalam', 'oleh', 'sebagai', 'para', 'warga', 'polisi', 'polres', 'polda', 'polri', 'kapolri',
        'kota', 'kabupaten', 'jalan', 'orang', 'apa', 'siapa', 'kenapa', 'mau', 'jadi', 'kalau', 'tapi', 'lebih', 'sangat', 'telah',
    ];

    private const KATA_INGGRIS = [
        'the', 'is', 'are', 'was', 'were', 'be', 'been', 'of', 'and', 'by', 'in', 'on', 'with', 'for', 'to', 'from', 'this', 'that',
        'these', 'those', 'it', 'its', 'as', 'at', 'an', 'a', 'his', 'her', 'their', 'they', 'he', 'she', 'we', 'you', 'your', 'our',
        'has', 'have', 'had', 'will', 'would', 'released', 'directed', 'stars', 'starring', 'movie', 'version', 'english', 'official',
        'trailer', 'episode', 'season', 'watch', 'full', 'about', 'after', 'before', 'into', 'over', 'who', 'what', 'when', 'where',
        'which', 'why', 'how', 'not', 'no', 'yes', 'but', 'or', 'if', 'so', 'than', 'then', 'there', 'here', 'all', 'more', 'most',
        'new', 'one', 'two',
    ];

    /**
     * Kata penghubung Spanyol, Tagalog/Kapampangan, dan Hindi beraksara Latin yang lolos ke autonomus di produksi (15 Des 2026).
     * Kata yang juga lazim di Indonesia/Jawa (para, ya, si, mas, es, mi, yo, lo, al, la, hoy, sa, po, ing, kasi) sengaja tidak dimasukkan.
     */
    private const KATA_ASING_LAIN = [
        'el', 'los', 'las', 'que', 'qué', 'con', 'por', 'una', 'del', 'su', 'sus', 'muy', 'pero', 'como', 'cuando', 'porque',
        'todo', 'también', 'está', 'esta', 'este', 'más', 'tiene', 'nada',
        'ang', 'ng', 'mga', 'naman', 'lang', 'yung', 'talaga', 'wala', 'ako', 'siya', 'ikaw', 'kayo', 'keng', 'reng', 'ming',
        'hai', 'nahi', 'nahin', 'nhi', 'aur', 'kya', 'tha', 'thi', 'hain', 'mein', 'bhi', 'kisi', 'yeh', 'woh', 'raha', 'rahe',
        'hota', 'sirf', 'mera', 'tera', 'bahut', 'kyun', 'kuch', 'abhi',
    ];

    /** Kata baku Melayu Malaysia yang tidak dipakai dalam bahasa Indonesia sehari-hari; dua kata sudah cukup menandai konten Malaysia. */
    private const KATA_MALAYSIA = [
        'polis', 'kenderaan', 'perkhidmatan', 'sahaja', 'kerana', 'tular', 'kakitangan', 'tahniah', 'mahu', 'peperiksaan',
        'kerosakan', 'insurans', 'kebimbangan', 'soalan', 'resit', 'pejabat', 'cukai',
    ];

    /**
     * Konten asing yang pasti dibuang: aksara non-Latin; teks (min. 4 kata) yang kata asingnya (Inggris, Spanyol, Tagalog,
     * Hindi Latin) >= 3 dan lebih banyak daripada kata umum Indonesia; atau memuat >= 2 kata khas Malaysia.
     * Kalimat Indonesia dengan sedikit kata Inggris tetap lolos.
     * shortcut: heuristik daftar kata, bukan deteksi bahasa; ganti dengan pustaka deteksi bahasa bila masih ada yang bocor.
     */
    public static function dominanAsing(string $teks): bool
    {
        if (! self::aksaraLatin($teks)) {
            return true;
        }
        $kata = preg_split('/[^\p{L}]+/u', mb_strtolower($teks), -1, PREG_SPLIT_NO_EMPTY);
        if (count($kata) < 4) {
            return false;
        }
        $asing = count(array_filter($kata, fn ($k) => in_array($k, self::KATA_INGGRIS, true) || in_array($k, self::KATA_ASING_LAIN, true)));
        $indonesia = count(array_filter($kata, fn ($k) => in_array($k, self::KATA_UMUM, true)));
        $malaysia = count(array_intersect(array_unique($kata), self::KATA_MALAYSIA));

        return ($asing >= 3 && $asing > $indonesia) || $malaysia >= 2;
    }

    /** Aksara non-Latin (Devanagari, Odia, Arab, Han, dan lain-lain) mendominasi: pasti bukan bahasa Indonesia. */
    public static function aksaraLatin(string $teks): bool
    {
        $huruf = preg_match_all('/\p{L}/u', $teks);

        return $huruf < 3 || preg_match_all('/\p{Latin}/u', $teks) / $huruf >= 0.5;
    }

    /**
     * Aksara Latin dan memuat kata umum Indonesia. Kalimat sehari-hari yang pendek sering tidak memuat kata dari
     * daftar ("Razia tadi malam bikin macet, tolong diatur"), jadi aturan kata umum hanya dipakai IngestKonten
     * bila autonomus tidak menilai bahasanya.
     */
    public static function cocok(string $teks): bool
    {
        if (! self::aksaraLatin($teks) || self::dominanAsing($teks)) {
            return false;
        }

        $kata = preg_split('/[^\p{L}]+/u', mb_strtolower($teks), -1, PREG_SPLIT_NO_EMPTY);
        if (count($kata) < 4) {
            return true;
        }

        return array_intersect($kata, self::KATA_UMUM) !== [];
    }
}
