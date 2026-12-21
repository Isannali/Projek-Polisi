<?php

namespace App\Console\Commands;

use App\Services\Audit\AuditLogger;
use App\Services\Teks\BahasaIndonesia;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Menghapus permanen alert (isu) dan postingan (sumber_konten) yang memuat kata tertentu, mis. promosi judi slot
 * ("gacor", "zeus"). Alert yang sudah punya tiket tidak disentuh, begitu pula postingan yang masih terkait alert lain.
 * Berita kegiatan (tulisan admin, bukan hasil scraping) hanya dihitung, tidak dihapus. Tidak bisa dibatalkan.
 */
class HapusKataCommand extends Command
{
    private const POTONGAN = 1000; // batas parameter Postgres tetap jauh di atas ini

    /** Tabel anak alert; dihapus eksplisit walau sebagian cascade. Mention dulu: restrictOnDelete. */
    private const ANAK_ISU = ['mention', 'isu_level_log', 'isu_level_riwayat', 'isu_status_riwayat'];

    private const ANAK_POSTINGAN = ['komentar_postingan', 'metrik_postingan'];

    protected $signature = 'ews:hapus-kata {kata?* : Kata yang dicari, tidak peka huruf besar} {--bahasa-asing : Sertakan postingan berbahasa asing (BahasaIndonesia::dominanAsing)} {--jalankan : Hapus sungguhan; tanpa opsi ini hanya menghitung}';

    protected $description = 'Hapus permanen alert dan postingan yang memuat kata tertentu (alert bertiket dilewati).';

    public function handle(AuditLogger $audit): int
    {
        $kata = collect($this->argument('kata'))->map(fn ($k) => mb_strtolower(trim($k)))->unique()->values();
        $asing = (bool) $this->option('bahasa-asing');
        if ($kata->isEmpty() && ! $asing) {
            $this->error('Isi minimal satu kata atau pakai --bahasa-asing.');

            return self::FAILURE;
        }
        if ($kata->contains(fn ($k) => mb_strlen($k) < 3)) {
            $this->error('Setiap kata minimal 3 huruf, supaya tidak menghapus terlalu banyak.');

            return self::FAILURE;
        }

        $db = DB::connection();
        $this->warn('Database tujuan: '.$db->getDriverName().' '.$db->getConfig('host').' / '.$db->getDatabaseName());

        $idAsing = [];
        if ($asing) {
            DB::table('sumber_konten')->select('id', 'teks')->chunkById(self::POTONGAN, function ($baris) use (&$idAsing) {
                foreach ($baris as $b) {
                    if (BahasaIndonesia::dominanAsing((string) $b->teks)) {
                        $idAsing[] = $b->id;
                    }
                }
            });
        }

        $memuat = function (Builder $q, string $kolom) use ($kata) {
            $q->where(function ($w) use ($kata, $kolom) {
                foreach ($kata as $k) {
                    $w->orWhereRaw("LOWER({$kolom}) LIKE ? ESCAPE '\\'", ['%'.addcslashes($k, '%_\\').'%']);
                }
            });

            return $q;
        };
        $postCocok = fn () => DB::table('sumber_konten')->select('id')->where(function ($q) use ($memuat, $kata, $idAsing) {
            if ($kata->isNotEmpty()) {
                $memuat($q, 'teks');
            }
            // Daftar id bisa besar: dipotong supaya di bawah batas parameter.
            foreach (array_chunk($idAsing, self::POTONGAN) as $potong) {
                $q->orWhereIn('id', $potong);
            }
            if ($kata->isEmpty() && ! $idAsing) {
                $q->whereRaw('1 = 0');
            }
        });
        $bertiket = fn () => DB::table('tiket')->whereNotNull('isu_id')->select('isu_id');

        $dilewati = DB::table('isu')->whereIn('id', $bertiket())
            ->where(fn ($q) => $memuat($q, 'ringkasan')->orWhereIn('id', DB::table('mention')->whereIn('sumber_konten_id', $postCocok())->select('isu_id')))
            ->count();
        $idAlert = DB::table('isu')->whereNotIn('id', $bertiket())
            ->where(fn ($q) => $memuat($q, 'ringkasan')->orWhereIn('id', DB::table('mention')->whereIn('sumber_konten_id', $postCocok())->select('isu_id')))
            ->pluck('id');
        $idPost = collect();
        $mention = 0;
        // Postingan cocok atau milik alert terhapus, kecuali masih bermention ke alert yang bertahan.
        // Dihitung sekarang: setelah mention dihapus, kaitannya tak terlihat lagi.
        foreach ($idAlert->chunk(self::POTONGAN) as $potong) {
            $mention += DB::table('mention')->whereIn('isu_id', $potong)->count();
            $idPost = $idPost->merge(DB::table('mention')->whereIn('isu_id', $potong)->pluck('sumber_konten_id'));
        }
        $idPost = $idPost->merge($postCocok()->pluck('id'))->unique()->values();
        $hapus = $idAlert->flip();
        $tertahan = collect();
        foreach ($idPost->chunk(self::POTONGAN) as $potong) {
            foreach (DB::table('mention')->whereIn('sumber_konten_id', $potong)->get(['isu_id', 'sumber_konten_id']) as $m) {
                if (! $hapus->has($m->isu_id)) {
                    $tertahan->push($m->sumber_konten_id);
                }
            }
        }
        $idPost = $idPost->diff($tertahan->unique())->values();

        $berita = $kata->isEmpty() ? 0 : DB::table('berita')->where(fn ($q) => $memuat($q, 'judul')->orWhere(fn ($w) => $memuat($w, 'isi')))->count();

        $sebaran = [];
        foreach ($idAlert->chunk(self::POTONGAN) as $potong) {
            foreach (DB::table('isu')->leftJoin('satuan', 'satuan.id', '=', 'isu.satuan_wilayah_id')->whereIn('isu.id', $potong)
                ->selectRaw('satuan.nama as nama, COUNT(*) as jumlah')->groupBy('satuan.nama')->get() as $b) {
                $sebaran[$b->nama ?? 'Semua wilayah'] = ($sebaran[$b->nama ?? 'Semua wilayah'] ?? 0) + $b->jumlah;
            }
        }
        ksort($sebaran);

        // Alert yang judulnya bersih tapi ikut cocok lewat salah satu postingannya: periksa dulu, bisa jadi topik campuran.
        $lewatPost = $idAlert->chunk(self::POTONGAN)->sum(fn ($p) => DB::table('isu')->whereIn('id', $p)->whereNot(fn ($q) => $memuat($q, 'ringkasan'))->count());

        $this->table(['Data', 'Jumlah'], [
            ['Alert dihapus', $idAlert->count()],
            ['  di antaranya cocok hanya lewat postingan (judul bersih)', $lewatPost],
            ['Postingan dihapus', $idPost->count()],
            ['Mention dihapus', $mention],
            ['Berita memuat kata (hanya dihitung, tidak dihapus)', $berita],
            ['Alert dilewati karena bertiket', $dilewati],
        ]);
        if ($sebaran) {
            $this->table(['Wilayah alert', 'Alert'], collect($sebaran)->map(fn ($n, $w) => [$w, $n])->values()->all());
        }

        if (! $this->option('jalankan')) {
            foreach (DB::table('isu')->whereIn('id', $idAlert->take(15))->pluck('ringkasan') as $r) {
                $this->line(' - '.mb_strimwidth($r, 0, 120, '...'));
            }
            $this->info('Belum ada yang dihapus. Jalankan dengan --jalankan untuk menghapus.');

            return self::SUCCESS;
        }
        if ($this->input->isInteractive() && ! $this->confirm('Semua data di atas dihapus permanen dan tidak bisa dikembalikan. Lanjutkan?')) {
            $this->info('Dibatalkan.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($audit, $idAlert, $idPost, $kata, $asing, $mention, $dilewati) {
            foreach ($idAlert->chunk(self::POTONGAN) as $potong) {
                foreach (self::ANAK_ISU as $tabel) {
                    DB::table($tabel)->whereIn('isu_id', $potong)->delete();
                }
                DB::table('isu')->whereIn('id', $potong)->delete();
            }
            foreach ($idPost->chunk(self::POTONGAN) as $potong) {
                foreach (self::ANAK_POSTINGAN as $tabel) {
                    DB::table($tabel)->whereIn('sumber_konten_id', $potong)->delete();
                }
                DB::table('sumber_konten')->whereIn('id', $potong)->delete();
            }
            $audit->catat(null, 'konten.hapus_kata', 'isu', null, null, [
                'kata' => $kata->all(), 'bahasa_asing' => $asing, 'alert' => $idAlert->count(), 'postingan' => $idPost->count(), 'mention' => $mention, 'dilewati_bertiket' => $dilewati,
            ]);
        });

        $this->info("Selesai: {$idAlert->count()} alert dan {$idPost->count()} postingan dihapus.");

        return self::SUCCESS;
    }
}
