<?php

namespace App\Services\Isu;

use App\Models\Kejadian;
use App\Models\Satuan;
use App\Models\TopikBesar;
use App\Services\Ingesti\KlasifikasiAi;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Lapisan di atas kasus: kasus yang serupa atau sewilayah diringkas jadi satu topik besar (mis. "Kerusuhan di Papua").
 * Tanpa jawaban autonomus kasus dibiarkan.
 */
class TopikBesarService
{
    private const HARI_TERBUKA = 7;

    private const MAKS_PILIHAN = 40;

    public function __construct(private readonly KlasifikasiAi $ai) {}

    /** @return 'gabung'|'baru'|'dibiarkan'|'gagal' gagal = autonomus tidak menjawab (mati, kuota habis, penyedia gagal) */
    public function kelompokkan(Kejadian $kasus, array $konfigurasi, CarbonInterface $sekarang): string
    {
        if ($kasus->topik_besar_id !== null) {
            return 'dibiarkan';
        }
        $batas = $sekarang->copy()->subDays(self::HARI_TERBUKA);
        $topik = TopikBesar::query()->where('terakhir_pada', '>=', $batas)->latest('terakhir_pada')->limit(self::MAKS_PILIHAN)->get();
        $bebas = Kejadian::query()->whereNull('topik_besar_id')->where('terakhir_pada', '>=', $batas)
            ->whereKeyNot($kasus->id)->latest('terakhir_pada')->limit(self::MAKS_PILIHAN)->get();
        $anggota = Kejadian::query()->whereIn('topik_besar_id', $topik->modelKeys())->pluck('topik_besar_id', 'id');
        [$tally, $nama] = $this->polda(array_merge([$kasus->id], $bebas->modelKeys(), $anggota->keys()->all()));

        $calon = collect();
        foreach ($topik as $t) {
            $per = [];
            foreach ($anggota->filter(fn ($tid) => $tid == $t->id)->keys() as $kid) {
                foreach ($tally[$kid] ?? [] as $polda => $n) {
                    $per[$polda] = ($per[$polda] ?? 0) + $n;
                }
            }
            $calon->push(['id' => 't'.$t->id, 'judul' => $t->judul, 'polda' => $per, 'waktu' => $t->terakhir_pada]);
        }
        foreach ($bebas as $k) {
            $calon->push(['id' => 'k'.$k->id, 'judul' => $k->judul, 'polda' => $tally[$k->id] ?? [], 'waktu' => $k->terakhir_pada]);
        }

        $asal = $this->utama($tally[$kasus->id] ?? []);
        // Sewilayah didahulukan, lalu yang terbaru secara nasional (sort stabil mempertahankan urutan terbaru).
        $pilihan = $calon->sortByDesc('waktu')->sortBy(fn (array $c) => $asal !== null && isset($c['polda'][$asal]) ? 0 : 1)->take(self::MAKS_PILIHAN)
            ->map(fn (array $c) => ['id' => $c['id'], 'judul' => $c['judul'], 'wilayah' => ($p = $this->utama($c['polda'])) === null ? null : $nama[$p]])->values()->all();
        if ($pilihan === []) {
            return 'dibiarkan';
        }

        $hasil = $this->ai->cocokkanTopikBesar($konfigurasi, $kasus->judul, $asal === null ? null : $nama[$asal], $pilihan);
        if ($hasil === null) {
            return 'gagal';
        }
        if ($hasil['pilih'] === null) {
            return 'dibiarkan';
        }

        $id = (int) substr($hasil['pilih'], 1);
        if ($hasil['pilih'][0] === 't') {
            $besar = TopikBesar::find($id);
            if ($besar === null) {
                return 'dibiarkan';
            }
            $kasus->update(['topik_besar_id' => $besar->id]);
            TopikBesar::query()->whereKey($besar->id)->where('terakhir_pada', '<', $sekarang)->update(['terakhir_pada' => $sekarang]);

            return 'gabung';
        }

        // Kasus lain yang dipilih bisa sudah dipakai sejak daftar dibuat.
        $lain = Kejadian::find($id);
        if ($lain === null || $lain->topik_besar_id !== null) {
            return 'dibiarkan';
        }
        $besar = DB::transaction(function () use ($kasus, $lain, $hasil, $sekarang) {
            $besar = TopikBesar::create([
                'judul' => $hasil['judul'] !== '' ? $hasil['judul'] : $lain->judul,
                'terakhir_pada' => $lain->terakhir_pada?->greaterThan($sekarang) ? $lain->terakhir_pada : $sekarang,
            ]);
            Kejadian::query()->whereKey([$kasus->id, $lain->id])->update(['topik_besar_id' => $besar->id]);
            $kasus->topik_besar_id = $besar->id;

            return $besar;
        });
        // Topik besar baru bisa kembar dengan yang sudah ada (mis. tiga topik kerusuhan Papua): cocokkan sekali.
        if ($this->gabungKeLama($besar, $konfigurasi, $sekarang) === true) {
            $kasus->topik_besar_id = Kejadian::whereKey($kasus->id)->value('topik_besar_id');
        }

        return 'baru';
    }

    /**
     * Topik besar dicocokkan dengan topik besar lain yang lebih lama (7 hari terakhir); bila serupa atau sewilayah,
     * kasusnya dipindah ke yang lama dan topik ini dihapus. Null = autonomus tidak menjawab.
     */
    public function gabungKeLama(TopikBesar $topik, array $konfigurasi, CarbonInterface $sekarang): ?bool
    {
        $lama = TopikBesar::query()->where('terakhir_pada', '>=', $sekarang->copy()->subDays(self::HARI_TERBUKA))
            ->where('id', '<', $topik->id)->latest('terakhir_pada')->limit(self::MAKS_PILIHAN)->get();
        if ($lama->isEmpty()) {
            return false;
        }
        $anggota = Kejadian::query()->whereIn('topik_besar_id', [...$lama->modelKeys(), $topik->id])->pluck('topik_besar_id', 'id');
        [$tally, $nama] = $this->polda($anggota->keys()->all());
        $wilayah = function (int $tid) use ($anggota, $tally, $nama): ?string {
            $per = [];
            foreach ($anggota->filter(fn ($t) => $t == $tid)->keys() as $kid) {
                foreach ($tally[$kid] ?? [] as $polda => $n) {
                    $per[$polda] = ($per[$polda] ?? 0) + $n;
                }
            }

            return ($p = $this->utama($per)) === null ? null : $nama[$p];
        };
        $pilihan = $lama->map(fn (TopikBesar $t) => ['id' => 't'.$t->id, 'judul' => $t->judul, 'wilayah' => $wilayah($t->id)])->values()->all();

        $hasil = $this->ai->cocokkanTopikBesar($konfigurasi, $topik->judul, $wilayah($topik->id), $pilihan);
        if ($hasil === null) {
            return null;
        }
        $tujuan = $hasil['pilih'] === null ? null : $lama->firstWhere('id', (int) substr($hasil['pilih'], 1));
        if ($tujuan === null) {
            return false;
        }
        DB::transaction(function () use ($topik, $tujuan) {
            Kejadian::query()->where('topik_besar_id', $topik->id)->update(['topik_besar_id' => $tujuan->id]);
            if ($topik->terakhir_pada?->greaterThan($tujuan->terakhir_pada)) {
                $tujuan->update(['terakhir_pada' => $topik->terakhir_pada]);
            }
            $topik->delete();
        });

        return true;
    }

    /**
     * Polda alert tiap kasus: [kasus id => [Polda id => jumlah alert]], dan nama Polda.
     *
     * @param  list<int>  $kasusId
     * @return array{0: array<int, array<int, int>>, 1: array<int, string>}
     */
    private function polda(array $kasusId): array
    {
        $polda = Satuan::query()->where('jenis', 'polda')->get(['id', 'nama', 'path']);
        $tally = [];
        $baris = DB::table('isu')->join('satuan', 'satuan.id', '=', 'isu.satuan_wilayah_id')->whereIn('isu.kejadian_id', $kasusId)
            ->groupBy('isu.kejadian_id', 'satuan.path')->selectRaw('isu.kejadian_id as kid, satuan.path as path, count(*) as n')->get();
        foreach ($baris as $b) {
            $induk = $polda->first(fn (Satuan $p) => str_starts_with((string) $b->path, (string) $p->path));
            if ($induk !== null) {
                $tally[$b->kid][$induk->id] = ($tally[$b->kid][$induk->id] ?? 0) + (int) $b->n;
            }
        }

        return [$tally, $polda->pluck('nama', 'id')->all()];
    }

    /** Polda dengan alert terbanyak; null bila tidak ada. */
    private function utama(array $per): ?int
    {
        arsort($per);

        return array_key_first($per);
    }
}
