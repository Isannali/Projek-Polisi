<?php

namespace App\Services\Ingesti;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SimpleXMLElement;

/**
 * Berita langsung dari RSS media nasional (config services.rss_berita.feeds), di samping RSS pencarian Google News.
 * Google News hanya memuat penerbit terdaftar dan kadang telat; feed media sendiri memuat semua berita terbarunya.
 * Feed tidak bisa dicari, jadi semua feed diambil sekali (disimpan beberapa menit) lalu disaring per kueri kata kunci.
 * Yang diambil sama dengan Google News: judul, nama media, waktu terbit, tautan. Isi artikel tidak diambil.
 */
class RssSitusBerita
{
    /**
     * Berita sejak $sejak yang cocok dengan kueri berita (format KataKunci::kueriBerita: kata, "a" OR "b", dan grup AND).
     *
     * @return array<int, array{tautan: string, akun: string, teks: string, impresi: int, engagement: int, diambil_pada: Carbon, akun_resmi: bool, jenis: string}>
     */
    public function cari(string $kueri, CarbonInterface $sejak): array
    {
        $syarat = self::syarat($kueri);
        if ($syarat === []) {
            return [];
        }

        $hasil = [];
        foreach ($this->semua() as $berita) {
            if ($berita['terbit'] < $sejak->getTimestamp() || ! self::cocok($syarat, $berita['saring'])) {
                continue;
            }
            $berita['diambil_pada'] = Carbon::createFromTimestamp($berita['terbit']);
            unset($berita['saring'], $berita['terbit']);
            $hasil[] = $berita;
        }

        return $hasil;
    }

    /**
     * Semua item dari semua feed; feed yang gagal dilewati agar feed lain tetap terbaca.
     *
     * Yang disimpan di cache hanya nilai skalar (waktu terbit sebagai detik Unix), karena cache tidak membuka objek
     * (config cache.serializable_classes = false): objek Carbon terbaca sebagai __PHP_Incomplete_Class dan
     * menggagalkan seluruh putaran pengambilan (17 Des 2026). Isi cache yang bentuknya tidak dikenali dibaca ulang dari feed.
     */
    private function semua(): array
    {
        $feeds = (array) config('services.rss_berita.feeds', []);
        $menit = max(1, (int) config('services.rss_berita.cache_menit', 5));
        $kunci = 'ews.rss_situs.v2.'.md5(json_encode($feeds));

        $tersimpan = Cache::get($kunci);
        if (self::bentukSah($tersimpan)) {
            return $tersimpan;
        }

        $semua = $this->bacaFeed($feeds);
        Cache::put($kunci, $semua, now()->addMinutes($menit));

        return $semua;
    }

    /** Daftar item hasil urai(): tiap item larik dengan waktu terbit berupa bilangan bulat dan teks saringan. */
    private static function bentukSah(mixed $nilai): bool
    {
        if (! is_array($nilai)) {
            return false;
        }
        foreach ($nilai as $item) {
            if (! is_array($item) || ! is_int($item['terbit'] ?? null) || ! is_string($item['saring'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private function bacaFeed(array $feeds): array
    {
        $respons = Http::pool(fn (Pool $pool) => array_map(fn (array $feed) => $pool->as($feed['nama'])
            ->timeout((int) config('services.rss_berita.timeout', 10))
            ->withHeaders(['User-Agent' => (string) config('services.google_news.user_agent')])
            ->get($feed['url']), $feeds));

        $semua = [];
        foreach ($feeds as $feed) {
            $r = $respons[$feed['nama']] ?? null;
            if (! $r instanceof Response || ! $r->successful()) {
                Log::warning("RSS {$feed['nama']} tidak terbaca".($r instanceof Response ? " (HTTP {$r->status()})." : '.'));

                continue;
            }
            array_push($semua, ...$this->urai($r->body(), $feed['nama']));
        }

        return $semua;
    }

    private function urai(string $xml, string $media): array
    {
        try {
            $dok = new SimpleXMLElement($xml, LIBXML_NOCDATA);
        } catch (\Exception) {
            Log::warning("RSS {$media} tidak bisa dibaca sebagai XML.");

            return [];
        }

        $hasil = [];
        foreach ($dok->channel->item ?? [] as $item) {
            $judul = trim(html_entity_decode(strip_tags((string) $item->title), ENT_QUOTES | ENT_HTML5));
            $tautan = trim((string) $item->link);
            if ($judul === '' || ! str_starts_with($tautan, 'http') || trim((string) $item->pubDate) === '') {
                continue;
            }
            try {
                $terbit = Carbon::parse((string) $item->pubDate);
            } catch (\Exception) {
                continue;
            }
            $ringkas = trim(html_entity_decode(strip_tags((string) $item->description), ENT_QUOTES | ENT_HTML5));
            $hasil[] = [
                'tautan' => $tautan,
                'akun' => $media,
                'teks' => $judul,
                'impresi' => 0,
                'engagement' => 0,
                // Detik Unix, bukan objek Carbon: daftar ini disimpan di cache. cari() mengubahnya kembali jadi diambil_pada.
                'terbit' => $terbit->getTimestamp(),
                'akun_resmi' => false,
                'jenis' => 'tag',
                // Disaring dari judul dan ringkasan; yang disimpan hanya judul, sama seperti berita Google News.
                'saring' => ' '.mb_strtolower($judul.' '.$ringkas).' ',
            ];
        }

        return $hasil;
    }

    /**
     * Kueri jadi daftar grup AND; tiap grup berisi pilihan OR. Kata lepas tanpa tanda kutip masing-masing wajib ada,
     * seperti pencarian Google ("pembakaran wamena" = pembakaran DAN wamena).
     *
     * @return array<int, array<int, string>>
     */
    public static function syarat(string $kueri): array
    {
        preg_match_all('/\(([^()]*)\)|"[^"]+"(?:\s+OR\s+"[^"]+")*|[^\s()"]+/ui', mb_strtolower($kueri), $cocok, PREG_SET_ORDER);
        $grup = [];
        foreach ($cocok as $c) {
            $isi = ($c[1] ?? '') !== '' ? $c[1] : $c[0];
            if ($isi === 'or') {
                continue;
            }
            $pilihan = array_values(array_filter(array_map(fn (string $p) => trim($p, " \"\t"), preg_split('/\s+or\s+/u', $isi))));
            if ($pilihan !== []) {
                $grup[] = $pilihan;
            }
        }

        return $grup;
    }

    /** Tiap grup harus punya satu pilihan yang muncul sebagai kata utuh di teks. */
    public static function cocok(array $syarat, string $teks): bool
    {
        foreach ($syarat as $pilihan) {
            $ada = false;
            foreach ($pilihan as $frasa) {
                if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($frasa, '/').'(?![\p{L}\p{N}])/u', $teks)) {
                    $ada = true;
                    break;
                }
            }
            if (! $ada) {
                return false;
            }
        }

        return true;
    }
}
