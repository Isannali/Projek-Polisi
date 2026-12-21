<?php

namespace App\Services\Topik;

use Illuminate\Database\Eloquent\Builder as Eloquent;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks kartu Topik di tabel sementara milik koneksi ini: saringan, urutan, halaman, dan hitungan dikerjakan database,
 * jadi memori PHP tidak ikut jumlah alert. Aturan kartunya sama dengan FeedTopik::rakit(): satu kartu per kejadian
 * (atau per alert tanpa kejadian), alert utama = level tertinggi lalu skor tertinggi, kategori = topik terbanyak pada
 * postingan alert utama dengan cadangan topik kata kuncinya, wilayah = wilayah alert utama.
 */
class IndeksTopik
{
    private const LEVEL = ['rendah' => 0, 'sedang' => 1, 'tinggi' => 2, 'kritis' => 3];

    /**
     * @param  Eloquent  $jendela alert dalam cakupan yang punya postingan dalam jendela waktu
     * @param  Eloquent  $cakupan semua alert dalam cakupan pengguna
     */
    public function __construct(Eloquent $jendela, Eloquent $cakupan)
    {
        foreach (['_topik_kartu', '_topik_platform', '_topik_alert'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
        Schema::create('_topik_alert', function (Blueprint $t) {
            $t->temporary();
            $t->unsignedBigInteger('id')->primary();
            // Id kejadian, atau minus id alert untuk alert tanpa kejadian.
            $t->bigInteger('kunci')->index();
            $t->smallInteger('level');
            $t->float('skor');
            $t->unsignedBigInteger('wilayah_id')->nullable();
            $t->string('topik')->nullable();
        });
        Schema::create('_topik_platform', function (Blueprint $t) {
            $t->temporary();
            $t->bigInteger('kunci')->index();
            $t->string('platform');
            $t->integer('n');
            $t->dateTime('terakhir');
        });
        Schema::create('_topik_kartu', function (Blueprint $t) {
            $t->temporary();
            $t->bigInteger('kunci')->primary();
            $t->unsignedBigInteger('utama');
            $t->smallInteger('level');
            $t->unsignedBigInteger('wilayah_id')->nullable();
            $t->string('kategori')->nullable();
            $t->dateTime('terakhir')->nullable();
        });

        $kolom = ['id', 'kunci', 'level', 'skor', 'wilayah_id', 'topik'];
        $pilih = fn (Eloquent $isu) => $isu->toBase()->reorder()->leftJoin('kata_kunci', 'kata_kunci.id', '=', 'isu.kata_kunci_id')
            ->selectRaw("isu.id, coalesce(isu.kejadian_id, -isu.id), case isu.level when 'kritis' then 3 when 'tinggi' then 2 when 'sedang' then 1 else 0 end, isu.skor, isu.satuan_wilayah_id, kata_kunci.topik");
        DB::table('_topik_alert')->insertUsing($kolom, $pilih($jendela));
        // Alert lain milik kejadian yang sama ikut, walau postingannya di luar jendela, supaya angka topik utuh.
        DB::table('_topik_alert')->insertUsing($kolom, $pilih($cakupan->whereHas('sumber'))
            ->whereIn('isu.kejadian_id', fn (Builder $q) => $q->from('_topik_alert')->where('kunci', '>', 0)->select('kunci'))
            ->whereNotIn('isu.id', fn (Builder $q) => $q->from('_topik_alert')->select('id')));

        // Postingan per kartu per platform; postingan yang dipakai dua alert sekejadian dihitung sekali.
        DB::table('_topik_platform')->insertUsing(['kunci', 'platform', 'n', 'terakhir'], DB::table('_topik_alert as a')
            ->join('mention as m', 'm.isu_id', '=', 'a.id')->join('sumber_konten as s', 's.id', '=', 'm.sumber_konten_id')
            ->groupBy('a.kunci', 's.platform')->selectRaw('a.kunci, s.platform, count(distinct s.id), max(s.diambil_pada)'));

        DB::statement('insert into _topik_kartu (kunci, utama, level, wilayah_id, kategori)
            select kunci, id, level, wilayah_id, topik from (
                select a.*, row_number() over (partition by kunci order by level desc, skor desc, id desc) as urutan from _topik_alert a
            ) t where urutan = 1');
        DB::statement('update _topik_kartu set terakhir = (select max(p.terakhir) from _topik_platform p where p.kunci = _topik_kartu.kunci)');
        // Seri jumlah dimenangkan postingan yang lebih dulu masuk, sama dengan Isu::topik().
        DB::statement("update _topik_kartu set kategori = coalesce((
                select s.topik from mention m join sumber_konten s on s.id = m.sumber_konten_id
                where m.isu_id = _topik_kartu.utama and s.topik is not null and s.topik not in ('', '0')
                group by s.topik order by count(*) desc, min(m.id) asc limit 1
            ), kategori)");
    }

    /**
     * Kartu yang lolos saringan; bentuk $f dan $kecuali sama dengan FeedTopik::saring(), tanpa kata cari.
     *
     * @param  list<string>  $kecuali
     */
    private function kartu(array $f, array $kecuali = []): Builder
    {
        $ada = fn (string $k) => ! in_array($k, $kecuali, true) && ! empty($f[$k]);

        return DB::table('_topik_kartu as k')
            ->when($ada('level'), fn (Builder $q) => $q->whereIn('k.level', array_map(fn (string $l) => self::LEVEL[$l] ?? -1, (array) $f['level'])))
            ->when($ada('kategori'), fn (Builder $q) => $q->where('k.kategori', $f['kategori']))
            ->when($ada('jenis'), fn (Builder $q) => $q->whereIn('k.kategori', array_keys(array_filter(\App\Support\Kategori::semua(), fn (array $k) => ($k['jenis'] ?? null) === $f['jenis']))))
            // shortcut: wilayah kartu = wilayah alert utamanya, bukan gabungan seluruh wilayah alert dalam kejadian.
            ->when($ada('wilayah'), fn (Builder $q) => $q->whereIntegerInRaw('k.wilayah_id', $f['wilayah']))
            ->when($ada('platform'), fn (Builder $q) => $q->whereExists(fn (Builder $p) => $p->from('_topik_platform as fp')->whereColumn('fp.kunci', 'k.kunci')->whereIn('fp.platform', \App\Enums\Platform::kelompok($f['platform']))));
    }

    public function jumlah(array $f): int
    {
        return $this->kartu($f)->count();
    }

    /**
     * Baris kartu satu halaman, siap untuk FeedTopik::muat().
     *
     * @return Collection<int, array{kunci: string, isu_id: list<int>}>
     */
    public function halaman(array $f, string $urut, int $batas): Collection
    {
        $arah = $urut === 'terlama' ? 'asc' : 'desc';
        // Saat filter Level dipakai: level dulu (Kritis di atas), baru waktu di dalam tiap level.
        $q = $this->kartu($f);
        if (in_array($urut, ['level_naik', 'level_turun'], true)) {
            // Urutan level eksplisit; waktu terbaru di dalam tiap level.
            $q->orderBy('k.level', $urut === 'level_naik' ? 'asc' : 'desc');
            $arah = 'desc';
        } elseif (! empty($f['level'])) {
            $q->orderByDesc('k.level');
        }
        $kunci = $q->orderBy('k.terakhir', $arah)->orderByDesc('k.utama')->limit($batas)->pluck('k.kunci');
        $isu = DB::table('_topik_alert')->whereIntegerInRaw('kunci', $kunci->all())->get(['id', 'kunci'])->groupBy('kunci');

        return $kunci->map(fn ($k) => ['kunci' => $k > 0 ? 'k'.$k : 'i'.(-$k), 'isu_id' => $isu[$k]->pluck('id')->map(fn ($id) => (int) $id)->all()]);
    }

    /** @param  list<string>  $kecuali  @return Collection<string, int> platform => jumlah postingan pada kartu yang lolos */
    public function platform(array $f, array $kecuali = []): Collection
    {
        // Postingan yang tertaut ke dua kartu dihitung sekali, bukan dijumlah per kartu.
        return DB::table('_topik_alert as a')->joinSub($this->kartu($f, $kecuali)->select('k.kunci'), 'lolos', 'lolos.kunci', '=', 'a.kunci')
            ->join('mention as m', 'm.isu_id', '=', 'a.id')->join('sumber_konten as s', 's.id', '=', 'm.sumber_konten_id')
            ->groupBy('s.platform')->selectRaw('s.platform as platform, count(distinct s.id) as n')->pluck('n', 'platform')->map(fn ($n) => (int) $n)->sortDesc();
    }

    /**
     * Topik dengan postingan terbanyak di antara kartu yang lolos saringan (panel Topik teramai).
     *
     * @return Collection<int, object{utama: int, n: int}>
     */
    public function teramai(array $f, int $batas): Collection
    {
        return $this->kartu($f)->join('_topik_platform as p', 'p.kunci', '=', 'k.kunci')
            // Dengan pil platform: jumlah postingan kelompok itu saja, sama dengan sumber yang tampil di kartu.
            ->when(! empty($f['platform']), fn (Builder $q) => $q->whereIn('p.platform', \App\Enums\Platform::kelompok($f['platform'])))
            ->groupBy('k.kunci', 'k.utama')->selectRaw('k.utama, sum(p.n) as n')
            ->orderByDesc('n')->orderByDesc('k.utama')->limit($batas)->get()
            ->map(fn ($b) => (object) ['utama' => (int) $b->utama, 'n' => (int) $b->n]);
    }

    /** @return Collection<int, int> id satuan wilayah => jumlah kartu yang lolos */
    public function wilayah(array $f): Collection
    {
        return $this->kartu($f)->whereNotNull('k.wilayah_id')->groupBy('k.wilayah_id')->selectRaw('k.wilayah_id, count(*) as n')
            ->pluck('n', 'wilayah_id')->map(fn ($n) => (int) $n);
    }

    /** Id semua alert di dalam kartu yang lolos, sebagai subkueri (untuk unduhan). */
    public function idIsu(array $f): Builder
    {
        return DB::table('_topik_alert as a')->joinSub($this->kartu($f)->select('k.kunci'), 'lolos', 'lolos.kunci', '=', 'a.kunci')->select('a.id');
    }
}
