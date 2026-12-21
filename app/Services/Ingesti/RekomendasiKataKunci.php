<?php

namespace App\Services\Ingesti;

use App\Models\KataKunci;
use App\Models\Pengaturan;
use App\Models\Satuan;
use App\Models\SumberKonten;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Usulan kata kunci baru dari isi postingan 7 hari terakhir: tagar dan frasa dua kata yang sering
 * muncul tetapi belum menjadi kata kunci. Dihitung dari data yang sudah ada, tanpa panggilan API.
 */
class RekomendasiKataKunci
{
    public const KUNCI_ABAIKAN = 'rekomendasi_abaikan';

    // shortcut: tidak ada daftar kata umum resmi di kodebase, ini daftar kecil buatan sendiri; tambah kata bila usulan masih penuh kata sampah.
    private const KATA_UMUM = [
        'yang', 'dan', 'di', 'ke', 'dari', 'ini', 'itu', 'untuk', 'dengan', 'pada', 'dalam', 'adalah', 'atau', 'juga', 'saya', 'kamu',
        'kami', 'kita', 'mereka', 'dia', 'anda', 'aku', 'kalian', 'nya', 'lah', 'kah', 'pun', 'akan', 'sudah', 'telah', 'belum', 'masih',
        'sedang', 'bisa', 'dapat', 'harus', 'mau', 'ingin', 'perlu', 'boleh', 'tidak', 'bukan', 'jangan', 'tanpa', 'ada', 'adanya',
        'karena', 'sebab', 'agar', 'supaya', 'jika', 'kalau', 'bila', 'maka', 'tetapi', 'tapi', 'namun', 'sedangkan', 'serta', 'lalu',
        'kemudian', 'setelah', 'sebelum', 'saat', 'ketika', 'sampai', 'hingga', 'sejak', 'oleh', 'bagi', 'antara', 'terhadap', 'tentang',
        'seperti', 'sebagai', 'secara', 'lebih', 'paling', 'sangat', 'banget', 'sekali', 'cukup', 'kurang', 'semua', 'setiap', 'beberapa',
        'banyak', 'sedikit', 'para', 'yaitu', 'yakni', 'bahwa', 'apa', 'siapa', 'mana', 'kapan', 'bagaimana', 'kenapa', 'mengapa',
        'berapa', 'sini', 'situ', 'sana', 'begitu', 'begini', 'gimana', 'gini', 'gitu', 'aja', 'saja', 'dong', 'sih', 'deh', 'kok',
        'nih', 'tuh', 'lho', 'yuk', 'ayo', 'mah', 'yg', 'dgn', 'dg', 'utk', 'krn', 'tdk', 'gak', 'ga', 'nggak', 'enggak', 'tak', 'udah',
        'sdh', 'blm', 'jgn', 'sama', 'lagi', 'pak', 'bapak', 'ibu', 'bang', 'mas', 'mbak', 'kak', 'kakak', 'min', 'admin', 'jadi',
        'hari', 'orang', 'video', 'viral', 'fyp', 'foryou', 'foryoupage', 'berita', 'info', 'terbaru', 'update', 'link', 'bio', 'follow',
        'like', 'share', 'comment', 'subscribe', 'repost', 'reels', 'tiktok', 'instagram', 'youtube', 'facebook', 'twitter', 'the', 'and',
    ];

    /** @return Collection<int, array{kata: string, jumlah: int, sebelumnya: int, naik: bool, topik: ?string, contoh: string}> */
    public function daftar(CarbonImmutable $sekarang): Collection
    {
        $minimal = (int) config('ews.rekomendasi.minimal_postingan', 3);
        $ini = collect($this->hitung($sekarang->subDays(7), $sekarang));
        $lalu = $this->hitung($sekarang->subDays(14), $sekarang->subDays(7));

        // Frasa pencarian Specific (kelompok "khusus") bukan kata kunci pantauan, jadi tetap boleh diusulkan.
        $sudah = KataKunci::query()->where('kelompok', '!=', 'khusus')->pluck('kata')->map(fn ($k) => mb_strtolower($k))
            ->merge((array) (Pengaturan::find(self::KUNCI_ABAIKAN)?->nilai ?? []))->flip();

        // Nama kesatuan ("polda metro", "polrestabes surabaya") bukan kata kunci isu.
        $satuan = Satuan::query()->pluck('nama')->map(fn ($n) => mb_strtolower($n))->all();
        $namaSatuan = fn (string $kata) => collect($satuan)->contains(fn ($n) => str_contains($n, $kata));

        return $ini->filter(fn ($d, $kata) => $d['jumlah'] >= $minimal && ! $sudah->has($kata) && ! $namaSatuan((string) $kata))
            ->map(function ($d, $kata) use ($lalu) {
                $sebelumnya = $lalu[$kata]['jumlah'] ?? 0;
                $topik = collect($d['topik'])->countBy()->sortDesc()->keys()->first();

                return [
                    'kata' => (string) $kata,
                    'jumlah' => $d['jumlah'],
                    'sebelumnya' => $sebelumnya,
                    'naik' => $d['jumlah'] >= 2 * max(1, $sebelumnya),
                    'topik' => $topik,
                    'contoh' => Str::limit($d['contoh'], 140),
                ];
            })
            ->sort(fn ($a, $b) => [$b['naik'], $b['jumlah']] <=> [$a['naik'], $a['jumlah']])
            ->take(15)->values();
    }

    /** Semua kode topik yang dikenal: dari kata kunci dan config. @return Collection<int, string> */
    public static function kodeTopik(): Collection
    {
        return KataKunci::query()->distinct()->pluck('topik')->merge(array_keys(config('kategori.topik', [])))->filter()->unique()->sort()->values();
    }

    /** @return array<string, array{jumlah: int, topik: list<string>, contoh: string}> */
    private function hitung(CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        $hasil = [];
        $umum = array_flip(self::KATA_UMUM);
        // shortcut: 5000 postingan terbaru per jendela supaya halaman admin tetap cepat; naikkan atau pindah ke tugas terjadwal bila volume 7 hari melewati itu.
        $posts = SumberKonten::query()->where('diambil_pada', '>=', $dari)->where('diambil_pada', '<', $sampai)
            ->orderByDesc('diambil_pada')->limit(5000)->get(['teks', 'topik']);

        foreach ($posts as $post) {
            $teks = mb_strtolower((string) $post->teks);
            $teks = preg_replace('~https?://\S+|www\.\S+|@\w+~u', ' ', $teks);
            preg_match_all('/#(\p{L}{3,})/u', $teks, $tagar);
            $kata = array_map(fn ($k) => trim($k, '-'), preg_split('/[^\p{L}-]+/u', preg_replace('/#\w+/u', ' ', $teks), -1, PREG_SPLIT_NO_EMPTY));

            $kandidat = $tagar[1];
            for ($i = 0; $i < count($kata) - 1; $i++) {
                [$a, $b] = [$kata[$i], $kata[$i + 1]];
                if (mb_strlen($a) >= 3 && mb_strlen($b) >= 3 && ! isset($umum[$a]) && ! isset($umum[$b])) {
                    $kandidat[] = $a.' '.$b;
                }
            }

            foreach (array_unique($kandidat) as $k) {
                $hasil[$k]['jumlah'] = ($hasil[$k]['jumlah'] ?? 0) + 1;
                $hasil[$k]['contoh'] ??= (string) $post->teks;
                if ($post->topik !== null) {
                    $hasil[$k]['topik'][] = $post->topik;
                }
            }
        }

        return array_map(fn ($d) => $d + ['topik' => []], $hasil);
    }
}
