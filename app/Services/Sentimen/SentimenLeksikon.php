<?php

namespace App\Services\Sentimen;

use App\Services\Konfigurasi\ParameterService;

/**
 * Penilaian sentimen teks Indonesia dengan kamus kata, frasa, dan negasi sederhana.
 */
class SentimenLeksikon
{
    public function __construct(private readonly ?ParameterService $parameter = null) {}

    /** @var list<string> */
    private const NEGATIF = [
        'buruk', 'parah', 'kecewa', 'mengecewakan', 'lambat', 'arogan', 'pungli', 'korupsi', 'kekerasan',
        'tidak ditanggapi', 'bohong', 'zalim', 'tewas', 'pelecehan', 'penipuan', 'pemerasan', 'marah', 'geram',
        'menyesal', 'tabrak lari', 'begal', 'pengeroyokan', 'pungli polisi', 'oknum', 'kesal',
        'no viral no justice', 'tidak digubris',
        'lamban', 'keluh', 'keluhkan', 'mengeluh', 'mengeluhkan', 'keluhan', 'kritik', 'dikritik', 'mengkritik',
        'kecam', 'dikecam', 'mengecam', 'kecaman', 'protes', 'memprotes', 'tuntut', 'menuntut', 'tuding', 'dituding',
        'menuding', 'tudingan', 'tuduh', 'dituduh', 'tuduhan', 'menolak laporan', 'penolakan laporan',
        'tak ditindaklanjuti', 'tidak ditindaklanjuti', 'ricuh', 'kericuhan', 'rusuh', 'kerusuhan', 'bentrok',
        'bentrokan', 'tembak', 'ditembak', 'penembakan', 'aniaya', 'dianiaya', 'penganiayaan', 'bacok', 'dibacok',
        'pembunuhan', 'dibunuh', 'luka-luka', 'tertipu', 'ditipu', 'pencurian', 'perampokan',
        'dirampok', 'hoaks', 'hoax', 'provokasi', 'resah', 'meresahkan', 'keresahan', 'dibakar', 'pembakaran',
        'kekecewaan',
    ];

    /** Hujatan, fitnah, tuduhan terhadap Polri, dan gangguan keamanan berat (definisi klien 7 Des 2026): bobot -2, jadi satu hujatan tidak tertutup satu pujian. @var list<string> */
    private const HUJATAN = [
        'fitnah', 'memfitnah', 'hujat', 'hujatan', 'menghujat', 'menyudutkan', 'menghina', 'hinaan', 'mengejek', 'ejekan',
        'bobrok', 'brengsek', 'bangsat', 'bajingan', 'goblok', 'tolol', 'biadab', 'brutal', 'represif', 'penganiayaan',
        'salah tangkap', 'rekayasa kasus', 'kriminalisasi', 'hoaks', 'kerusuhan', 'bentrok', 'penembakan',
        // "korban jiwa" tidak di kamus (10 Des 2026): kata itu sendiri tidak membuat negatif, supaya musibah netral tidak memicu cek ulang.
        'ricuh', 'kericuhan', 'anarkis', 'provokasi',
    ];

    /** @var list<string> */
    private const POSITIF = [
        'terima kasih', 'sigap', 'membantu', 'humanis', 'bagus', 'cepat tanggap', 'apresiasi', 'mantap',
        'salut', 'puas', 'ramah', 'berterima kasih', 'hebat', 'tanggap', 'prestasi', 'penghargaan', 'bangga',
        'berhasil mengungkap', 'berhasil menangkap',
    ];

    /** Penanda teks membahas Polri (kata utuh); tanpa satu pun, hasil positif atau netral menjadi 'lain'. */
    private const POLRI = [
        'polisi', 'polri', 'polda', 'polres', 'polsek', 'polresta', 'polrestabes', 'kapolri', 'kapolda', 'kapolres',
        'kapolsek', 'bhabinkamtibmas', 'brimob', 'densus', 'bareskrim', 'polwan', 'satlantas', 'reskrim', 'propam', 'divhumas',
        'kepolisian', 'bhayangkara', 'korlantas', 'kapolresta', 'kapolrestabes', 'wakapolri', 'wakapolda', 'wakapolres', 'polairud',
        'sabhara', 'intelkam', 'satreskrim', 'satresnarkoba', 'ditreskrimum', 'ditreskrimsus', 'ditresnarkoba', 'bripda', 'briptu',
        'bripka', 'aiptu', 'aipda', 'ipda', 'iptu', 'akp', 'kompol', 'akbp', 'kombes', 'irjen pol', 'brigjen pol',
    ];

    /** Label dari jawaban Autonomus: 'lain' disimpan apa adanya, selain itu diturunkan dari skor. */
    public function dariAi(?string $label, int $skor): array
    {
        return $label === 'lain' ? ['label' => 'lain', 'skor' => 0] : $this->nilaiSkor($skor);
    }

    /**
     * @return array{label: string, skor: int}
     */
    public function nilai(string $teks): array
    {
        $teks = mb_strtolower($teks);

        $skor = 0;

        $kamus = [...self::POSITIF, ...self::NEGATIF, ...self::HUJATAN];
        usort($kamus, fn ($a, $b) => strlen($b) <=> strlen($a));
        $frasa = implode('|', array_map(fn ($kata) => preg_quote($kata, '/'), $kamus));
        $negasi = '(?:tidak|belum|bukan|kurang|jangan)\s+(?:(?:ada|sangat|terlalu)\s+)?';
        $pola = '/(?<![\p{L}\p{N}])(?:(?<utuh>'.$frasa.')|'.$negasi.'(?<dinegasikan>'.$frasa.'))(?![\p{L}\p{N}])/u';
        preg_match_all($pola, $teks, $cocok, PREG_SET_ORDER);
        foreach ($cocok as $hasil) {
            $kata = $hasil['dinegasikan'] ?? $hasil['utuh'];
            $positif = in_array($kata, self::POSITIF, true);
            // Menyangkal tuduhan tidak otomatis berarti ada pujian.
            $skor += isset($hasil['dinegasikan']) ? ($positif ? -1 : 0) : ($positif ? 1 : (in_array($kata, self::HUJATAN, true) ? -2 : -1));
        }

        $hasil = $this->nilaiSkor($skor);
        if ($hasil['label'] !== 'negatif' && ! preg_match('/(?<![\p{L}\p{N}])(?:'.implode('|', array_map(fn ($kata) => preg_quote($kata, '/'), self::POLRI)).')(?![\p{L}\p{N}])/u', $teks)) {
            return ['label' => 'lain', 'skor' => 0];
        }

        return $hasil;
    }

    /** @return array{label: string, skor: int} */
    public function nilaiSkor(int $skor): array
    {
        return [
            'label' => match (true) {
                $skor >= $this->ambang('sentimen_ambang_positif', 1) => 'positif',
                $skor <= $this->ambang('sentimen_ambang_negatif', -1) => 'negatif',
                default => 'netral',
            },
            'skor' => $skor,
        ];
    }

    private function ambang(string $kunci, int $default): int
    {
        if ($this->parameter) {
            return (int) $this->parameter->nilai($kunci);
        }

        return app()->bound('config') ? (int) app(ParameterService::class)->nilai($kunci) : $default;
    }
}
