<?php

namespace App\Http\Controllers\Web;

use App\Enums\Platform;
use App\Http\Controllers\Controller;
use App\Models\Mention;
use App\Models\SumberKonten;
use App\Services\Wilayah\CakupanTiket;
use App\Support\Rentang;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlatformController extends Controller
{
    public function __construct(private readonly CakupanTiket $cakupan) {}

    public function show(Request $request, string $platform)
    {
        abort_unless(Platform::tryFrom($platform), 404);

        $rentang = Rentang::kode($request->query('rentang')) ?? '24j';
        $isu = $this->cakupan->isu($request->user());
        $sejak = $rentang;
        $mention = $this->mentionQuery($platform, $sejak, $isu);
        $konten = $this->kontenQuery($platform, $sejak, $isu);
        // Hari dibagi menurut WIB, bukan UTC, menurut waktu masuk sistem; dikelompokkan di basis data.
        $hari = \App\Support\Zona::tanggalWibSql('sumber_konten.created_at');
        $tren = (clone $konten)->whereNotNull('sentimen')->toBase()
            ->selectRaw("{$hari} as hari, sentimen, count(*) as jumlah")->groupByRaw("{$hari}, sentimen")->get()
            ->groupBy('hari')
            ->sortKeys()
            ->map(fn ($baris) => $baris->mapWithKeys(fn ($b) => [$b->sentimen => (int) $b->jumlah]));
        // Semua angka ringkas dalam satu kueri (subkueri cakupan cukup dijalankan sekali).
        $agregat = (clone $konten)->toBase()->selectRaw("count(*) as total, sum(case when sentimen = 'negatif' then 1 else 0 end) as negatif, "
            .'sum(engagement) as engagement, sum(case when impresi_tersedia then impresi else 0 end) as tayangan, count(distinct akun) as akun')->first();
        $total = (int) $agregat->total;
        $negatif = (int) $agregat->negatif;
        $isuIds = (clone $mention)->select('isu_id')->distinct();

        return view('platform.show', [
            'platform' => Platform::from($platform),
            'rentang' => $rentang,
            'tren' => $tren,
            'metrik' => [
                'mention' => $total,
                'negatif' => $total ? (int) round($negatif * 100 / $total) : null,
                'engagement' => (int) $agregat->engagement,
                'tayangan' => (int) $agregat->tayangan,
                'akun' => (int) $agregat->akun,
                'alert' => (clone $isu)->whereIn('id', $isuIds)->count(),
                'tiket' => $this->cakupan->tiket($request->user())->whereIn('isu_id', $isuIds)->count(),
            ],
            'topik' => (clone $isu)->whereIn('isu.id', $isuIds)->join('kata_kunci', 'kata_kunci.id', '=', 'isu.kata_kunci_id')
                ->selectRaw('kata_kunci.topik, count(distinct isu.id) as jumlah')->groupBy('kata_kunci.topik')->orderByDesc('jumlah')->limit(5)->get(),
            'wilayah' => (clone $isu)->whereIn('isu.id', $isuIds)->whereNotNull('isu.satuan_wilayah_id')
                ->join('satuan', 'satuan.id', '=', 'isu.satuan_wilayah_id')
                ->selectRaw('satuan.id, satuan.nama, count(distinct isu.id) as jumlah')->groupBy('satuan.id', 'satuan.nama')->orderByDesc('jumlah')->limit(5)->get(),
            'posts' => (clone $konten)->orderByDesc('diambil_pada')->orderByDesc('id')->paginate(15)->withQueryString(),
        ]);
    }

    public function post(Request $request, string $platform, int $id)
    {
        abort_unless(Platform::tryFrom($platform), 404);

        $rentang = Rentang::kode($request->query('rentang')) ?? '24j';
        $isuQuery = $this->cakupan->isu($request->user());
        $post = $this->kontenQuery($platform, null, $isuQuery)->whereKey($id)->firstOrFail();
        $isuIds = $this->mentionQuery($platform, null, $isuQuery)
            ->where('sumber_konten_id', $post->id)->select('isu_id')->distinct();
        $isu = (clone $isuQuery)->whereIn('isu.id', $isuIds)->with('kataKunci')->get();
        $tiket = $this->cakupan->tiket($request->user())->whereIn('isu_id', $isuIds)
            ->latest('id')->paginate(15, ['id', 'nomor', 'ringkasan', 'status'], 'halaman_tiket')->withQueryString();

        return view('platform.post', [
            'platform' => Platform::from($platform),
            'post' => $post,
            'isu' => $isu,
            'tiket' => $tiket,
            'rentang' => $rentang,
        ]);
    }

    public function region(Request $request, string $platform, int $satuanId)
    {
        abort_unless(Platform::tryFrom($platform), 404);

        $rentang = Rentang::kode($request->query('rentang')) ?? '24j';
        $isuQuery = $this->cakupan->isu($request->user())->where('isu.satuan_wilayah_id', $satuanId);
        // Wilayah dalam cakupan tanpa data tetap dibuka (halaman kosong beralasan); wilayah di luar cakupan 404.
        $satuan = $this->cakupan->satuan($request->user())->whereKey($satuanId)->firstOrFail();
        $sejak = $rentang;
        $mention = $this->mentionQuery($platform, $sejak, $isuQuery);
        $konten = $this->kontenQuery($platform, $sejak, $isuQuery);
        $isuIds = (clone $mention)->select('isu_id')->distinct();
        $urutan = in_array($request->query('urutan'), ['tayangan', 'terbaru', 'interaksi'], true) ? $request->query('urutan') : 'tayangan';
        $postsQuery = clone $konten;
        match ($urutan) {
            'terbaru' => $postsQuery->orderByDesc('diambil_pada')->orderByDesc('id'),
            'interaksi' => $postsQuery->orderByDesc('engagement')->orderByDesc('diambil_pada')->orderByDesc('id'),
            default => $postsQuery->orderByDesc('impresi')->orderByDesc('diambil_pada')->orderByDesc('id'),
        };

        if ($request->boolean('unduh')) {
            return new StreamedResponse(function () use ($konten) {
                $output = fopen('php://output', 'w');
                fputcsv($output, ['Waktu', 'Akun', 'Konten', 'Tayangan', 'Suka', 'Komentar', 'Dibagikan', 'Interaksi', 'Sentimen', 'Tautan'], escape: '');
                (clone $konten)->orderByDesc('diambil_pada')->orderByDesc('id')->chunk(500, function ($posts) use ($output) {
                    foreach ($posts as $post) {
                        $baris = [$post->diambil_pada?->toIso8601String(), $post->akun, $post->teks, $post->impresi_tersedia ? $post->impresi : null, $post->jumlah_suka, $post->jumlah_komentar, $post->jumlah_repost, $post->engagement, $post->sentimen, $post->tautanPublik()];
                        foreach ([1, 2, 8, 9] as $kolom) {
                            if (is_string($baris[$kolom]) && preg_match('/\A\s*[=+@-]/u', $baris[$kolom])) {
                                $baris[$kolom] = "'".$baris[$kolom];
                            }
                        }
                        fputcsv($output, $baris, escape: '');
                    }
                });
                fclose($output);
            }, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="konten-wilayah.csv"']);
        }

        return view('platform.region', [
            'platform' => Platform::from($platform),
            'satuan' => $satuan,
            'rentang' => $rentang,
            'jumlahIsu' => (clone $isuQuery)->whereIn('isu.id', $isuIds)->distinct()->count('isu.id'),
            'jumlahTiket' => $this->cakupan->tiket($request->user())->whereIn('isu_id', $isuIds)->count(),
            'metrik' => [
                'post' => (clone $konten)->count(),
                'tayangan' => (int) (clone $konten)->where('impresi_tersedia', true)->sum('impresi'),
                'tayangan_terhitung' => (clone $konten)->where('impresi_tersedia', true)->count(),
                'interaksi' => (int) (clone $konten)->sum('engagement'),
                'akun' => (clone $konten)->whereNotNull('akun')->distinct()->count('akun'),
            ],
            'urutan' => $urutan,
            'posts' => $postsQuery->paginate(15)->withQueryString(),
        ]);
    }

    /** $sejak menyaring waktu postingan masuk sistem (created_at), sama dengan Ringkasan; bukan waktu terbit. */
    private function mentionQuery(string $platform, $sejak, $isu): \Illuminate\Database\Eloquent\Builder
    {
        return Mention::query()->whereIn('isu_id', (clone $isu)->select('isu.id'))
            ->whereHas('sumber', fn ($q) => $q->whereIn('platform', $platform === 'facebook' ? ['facebook', 'facebook_group'] : [$platform])
                ->when($sejak, fn ($query) => Rentang::saring($query, 'sumber_konten.created_at', $sejak)));
    }

    private function kontenQuery(string $platform, $sejak, $isu): \Illuminate\Database\Eloquent\Builder
    {
        return SumberKonten::query()->whereIn('platform', $platform === 'facebook' ? ['facebook', 'facebook_group'] : [$platform])
            ->when($sejak, fn ($query) => Rentang::saring($query, 'sumber_konten.created_at', $sejak))
            ->whereIn('id', $this->mentionQuery($platform, $sejak, $isu)->select('sumber_konten_id'));
    }
}
