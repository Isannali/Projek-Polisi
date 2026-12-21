<?php

namespace App\Services\Ingesti;

use App\Contracts\SumberKontenAdapter;
use App\Enums\Platform;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;
use SimpleXMLElement;

/**
 * Berita dari Google News lewat feed RSS pencarian publik (platform media_online).
 *
 * Yang diambil: judul, nama media, waktu terbit, dan tautan redirect. Isi artikel TIDAK diambil.
 * Mengambil isi berarti mengakses situs media, yang tunduk pada robots.txt dan syarat masing-masing media.
 * Views tidak tersedia, jadi impresi dan engagement bernilai 0.
 */
class GoogleNewsSumberKonten implements SumberKontenAdapter
{
    private const URL = 'https://news.google.com/rss/search';

    /** Jeda antar kata kunci. Permintaan beruntun dari satu IP server ditolak Google dengan HTTP 429. */
    private const JEDA_DETIK = 2;

    /** Jeda sebelum mengulang kata kunci yang kena HTTP 429 (milidetik); habis itu sisa kata kunci tidak dicoba. */
    private const ULANG_429_MS = [15000, 30000];

    /**
     * @return array<int, array{tautan: string, akun: ?string, teks: string, impresi: int, engagement: int, diambil_pada: CarbonInterface, akun_resmi: bool, jenis: string}>
     */
    public function cari(string $kataKunci, Platform $platform, CarbonInterface $sejak): array
    {
        if ($platform !== Platform::MediaOnline) {
            return [];
        }

        $respons = Http::timeout((int) config('services.google_news.timeout', 30))
            ->withHeaders(['User-Agent' => (string) config('services.google_news.user_agent')])
            ->get(self::URL, [
                'q' => $kataKunci,
                'hl' => 'id',
                'gl' => 'ID',
                'ceid' => 'ID:id',
            ]);

        if (! $respons->successful()) {
            throw new RuntimeException("Google News RSS menolak permintaan (HTTP {$respons->status()}).", $respons->status());
        }

        try {
            $xml = new SimpleXMLElement($respons->body(), LIBXML_NOCDATA);
        } catch (\Exception) {
            Log::warning('Google News RSS tidak bisa dibaca sebagai XML.');

            return [];
        }

        $hasil = [];

        foreach ($xml->channel->item ?? [] as $item) {
            $terbit = Carbon::parse((string) $item->pubDate);

            if ($terbit->lt($sejak)) {
                continue;
            }

            $media = trim((string) $item->source);
            $judul = $this->bersihkanJudul((string) $item->title, $media);
            $tautan = trim((string) $item->link);

            if ($judul === '' || $tautan === '') {
                continue;
            }

            $hasil[] = [
                'tautan' => $tautan,
                'akun' => $media !== '' ? $media : null,
                'teks' => $judul,
                'impresi' => 0,
                'engagement' => 0,
                'diambil_pada' => $terbit,
                'akun_resmi' => false,
                'jenis' => 'tag',
            ];
        }

        return $hasil;
    }

    /**
     * Semua kata kunci untuk putaran rutin, bentuk hasil sama dengan ApifySumberKonten::ambilSemua. Hanya berita sejak
     * $sejak yang diminta (operator when:), supaya tiap putaran berisi berita baru, bukan berita sehari yang sama.
     * Tiap item membawa kata pencariannya: Google mencocokkan isi artikel, sedangkan judul sering tidak memuat kata kunci.
     *
     * @param  array<int, string>  $kata
     * @param  callable(): bool|null  $cukup  true menghentikan sisa kata kunci (ambil cepat berbatas waktu)
     * @return array{items: array, berhasil: int, gagal: int, dilewati: int, dicoba: int, kata_dicoba: int, mentah: int, galat: ?string, kode: ?int}
     */
    public function ambilSemua(array $kata, CarbonInterface $sejak, ?callable $cukup = null): array
    {
        $hasil = ['items' => [], 'berhasil' => 0, 'gagal' => 0, 'dilewati' => 0, 'dicoba' => 0, 'kata_dicoba' => 0, 'mentah' => 0, 'galat' => null, 'kode' => null];
        // Menit dibulatkan ke bawah dulu: selisih beberapa milidetik tidak boleh menambah satu jam.
        $jam = max(1, (int) ceil(floor($sejak->diffInMinutes(now(), true)) / 60));

        // RSS media nasional lebih dulu, supaya tetap masuk walau Google menolak (429). Tidak dihitung di 'berhasil':
        // shortcut: bila Google gagal untuk semua kata, kumpulkan() beralih ke aktor berbayar dan berita situs putaran itu ikut terbuang.
        // Sumber tambahan: galat apa pun di sini (Error PHP juga) hanya membuang berita situs putaran ini, tidak menggagalkan
        // seluruh putaran seperti 17 Des 2026 (objek Carbon tak terbaca dari cache).
        if (config('ews.sumber.rss_situs')) {
            try {
                foreach (array_values($kata) as $frasa) {
                    foreach (app(RssSitusBerita::class)->cari($frasa, $sejak) as $item) {
                        $hasil['mentah']++;
                        $hasil['items'][] = $item + ['kata_pencarian' => $frasa];
                    }
                }
            } catch (\Throwable $galat) {
                report($galat);
                Log::warning('Berita RSS media nasional dilewati putaran ini: '.class_basename($galat).': '.mb_substr($galat->getMessage(), 0, 200));
                $hasil['items'] = [];
                $hasil['mentah'] = 0;
            }
        }

        foreach (array_values($kata) as $urutan => $frasa) {
            if ($cukup !== null && $cukup()) {
                break;
            }
            if ($urutan > 0) {
                Sleep::for(self::JEDA_DETIK)->seconds();
            }
            $hasil['dicoba']++;
            $hasil['kata_dicoba']++;
            try {
                $items = retry(self::ULANG_429_MS, fn () => $this->cari($frasa.' when:'.$jam.'h', Platform::MediaOnline, $sejak),
                    when: fn (\Throwable $galat) => $galat->getCode() === 429);
                $hasil['berhasil']++;
                $hasil['mentah'] += count($items);
                foreach ($items as $item) {
                    $hasil['items'][] = $item + ['kata_pencarian' => $frasa];
                }
            } catch (\Throwable $galat) {
                $hasil['gagal']++;
                $hasil['galat'] = mb_substr($galat->getMessage(), 0, 200);
                // Masih 429 setelah diulang: Google sedang membatasi IP ini, jadi sisa kata kunci tidak ditembakkan.
                if ($galat->getCode() === 429) {
                    break;
                }
            }
        }

        return $hasil;
    }

    /**
     * Google News menambahkan " - Nama Media" di akhir judul. Buang bagian itu.
     */
    private function bersihkanJudul(string $judul, string $media): string
    {
        $judul = trim($judul);

        if ($media !== '' && str_ends_with($judul, ' - '.$media)) {
            $judul = substr($judul, 0, -strlen(' - '.$media));
        }

        return trim($judul);
    }
}
