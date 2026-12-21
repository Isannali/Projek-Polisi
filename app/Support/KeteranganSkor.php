<?php

namespace App\Support;

/** Teks tooltip skor Potensi Viral dan cara level ditetapkan, satu kalimat dengan halaman petunjuk. */
final class KeteranganSkor
{
    public static function tooltip(): string
    {
        return 'Skor Potensi Viral 0 sampai 100%. '.\App\Services\Ews\LevelOtomatis::keteranganPeringkat().' Cara bacanya ada di tombol i.';
    }
}
