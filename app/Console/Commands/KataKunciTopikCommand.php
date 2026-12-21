<?php

namespace App\Console\Commands;

use App\Models\Isu;
use App\Models\Kejadian;
use App\Services\Ingesti\KlasifikasiAi;
use App\Services\Ingesti\PengaturanAi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Mengisi kata kunci pendek topik yang belum punya, semua Polda; berhenti bila autonomus tidak menjawab. Aman diulang. */
class KataKunciTopikCommand extends Command
{
    protected $signature = 'topik:kata-kunci {--hari=7} {--batas=100}';

    protected $description = 'Isi kata kunci pendek topik yang belum punya (memakai kuota mesin autonomus).';

    public function handle(PengaturanAi $pengaturan, KlasifikasiAi $ai): int
    {
        $konfigurasi = $pengaturan->aktif();
        if ($konfigurasi === null) {
            $this->error('Mesin autonomus belum aktif; tidak ada kata kunci yang diisi.');

            return self::FAILURE;
        }
        $mulai = now()->subDays((int) $this->option('hari'));
        $terisi = 0;
        $ids = DB::table('isu')->join('kejadian', 'kejadian.id', '=', 'isu.kejadian_id')->join('mention', 'mention.isu_id', '=', 'isu.id')
            ->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id')
            ->whereNull('kejadian.label')->where('sumber_konten.diambil_pada', '>=', $mulai)->groupBy('isu.kejadian_id')
            ->orderByRaw('max(sumber_konten.diambil_pada) desc')->limit((int) $this->option('batas'))->pluck('isu.kejadian_id');
        foreach (Kejadian::findMany($ids)->sortBy(fn ($k) => $ids->search($k->id)) as $k) {
            $awal = Isu::query()->where('kejadian_id', $k->id)->oldest('id')->first();
            $teks = trim((string) $awal?->sumber()->orderBy('sumber_konten.id')->value('teks'));
            if ($teks === '') {
                continue;
            }
            $hasil = $ai->cocokkanKejadian($konfigurasi, $teks, [], []);
            if ($hasil === null) {
                break;
            }
            if (($hasil['kata_kunci'] ?? '') !== '') {
                $k->update(['label' => $hasil['kata_kunci']]);
                $terisi++;
            }
        }
        $this->info("{$terisi} topik diisi kata kuncinya.");

        return self::SUCCESS;
    }
}
