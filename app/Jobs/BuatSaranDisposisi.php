<?php

namespace App\Jobs;

use App\Models\Satuan;
use App\Models\Tiket;
use App\Services\Ingesti\KlasifikasiAi;
use App\Services\Ingesti\PengaturanAi;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Menyiapkan saran disposisi (penerima dan perintah) dari autonomus; gagal tidak mengganggu, lembar memakai cadangan. */
class BuatSaranDisposisi implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $tiketId) {}

    public function handle(KlasifikasiAi $ai, PengaturanAi $pengaturan): void
    {
        $konfigurasi = $pengaturan->aktif();
        $tiket = Tiket::with(['satuanTujuan', 'isu.sumber'])->find($this->tiketId);
        if ($konfigurasi === null || $tiket === null || $tiket->satuanTujuan?->jenis !== 'polda' || $tiket->saran_disposisi_pada !== null) {
            return;
        }

        $polda = $tiket->satuanTujuan;
        $satuan = Satuan::query()->where('aktif', true)->where('parent_id', $polda->id)->whereIn('jenis', \App\Services\Tiket\TiketService::JENIS_POLRES)->get()->prepend($polda);
        $peta = $satuan->mapWithKeys(fn ($s) => [mb_strtolower(trim($s->nama)) => $s]);
        $fungsi = array_keys(config('fungsi.bagian'));

        $hasil = $ai->saranDisposisi($konfigurasi, [
            'polda' => $polda->nama,
            'ringkasan' => $tiket->ringkasan,
            'wilayah_teks' => $tiket->wilayah_teks,
            'rekomendasi' => $tiket->rekomendasi_awal ?? $tiket->isu?->rekomendasi_awal,
            'topik' => $tiket->isu?->topik(),
            'kutipan' => ($tiket->isu?->sumber ?? collect())->take(3)->map(fn ($s) => mb_substr((string) $s->teks, 0, 600))->values()->all(),
            'daftar_penerima' => $satuan->pluck('nama')->values()->all(),
            'daftar_fungsi' => $fungsi,
        ]);
        if ($hasil === null) {
            return;
        }

        $penerima = collect(is_array($hasil['penerima']) ? $hasil['penerima'] : [])
            ->map(fn ($p) => is_array($p) && is_string($p['satuan'] ?? null) && ($s = $peta[mb_strtolower(trim($p['satuan']))] ?? null)
                ? ['satuan_id' => $s->id, 'bagian' => in_array($p['fungsi'] ?? null, $fungsi, true) ? $p['fungsi'] : null] : null)
            ->filter()->unique(fn ($p) => $p['satuan_id'].':'.$p['bagian'])->take(4)->values()->all();
        $perintah = collect(is_array($hasil['perintah']) ? $hasil['perintah'] : [])
            ->filter(fn ($t) => is_string($t))->map(fn ($t) => trim($t))->filter(fn ($t) => $t !== '' && mb_strlen($t) <= 200)->take(6)->values()->all();

        if ($perintah !== []) {
            $tiket->update(['saran_disposisi' => ['penerima' => $penerima, 'perintah' => $perintah], 'saran_disposisi_pada' => now()]);
        }
    }
}
