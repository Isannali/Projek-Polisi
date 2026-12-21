<?php

namespace App\Console\Commands;

use App\Models\Pengguna;
use App\Models\Satuan;
use App\Notifications\LaporanPagiNotifikasi;
use App\Services\Laporan\LaporanPagi;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;

/**
 * Laporan pagi: mulai jam 05.00 WIB, sekali sehari, kirim notifikasi berisi jumlah postingan viral dan
 * berpotensi viral beserta tautan PDF ke akun Mabes dan Polda. Aman dipanggil tiap putaran pengambilan.
 */
class LaporanPagiCommand extends Command
{
    public const KUNCI = 'laporan_pagi_terkirim';

    public const BERLAKU_HARI = 7;

    protected $signature = 'ews:laporan-pagi {--paksa : Kirim walau belum jam 05.00 atau sudah terkirim hari ini}';

    protected $description = 'Kirim laporan pagi postingan viral dan berpotensi viral ke akun Mabes dan Polda.';

    public function handle(LaporanPagi $laporan): int
    {
        $sekarang = CarbonImmutable::now('Asia/Jakarta');
        $hari = $sekarang->toDateString();
        // Penanda harian di cache database (tetap ada antar-run GitHub Actions); add() atomik, jadi
        // dua putaran bersamaan tidak mengirim dua kali.
        if (! $this->option('paksa') && ($sekarang->hour < 5 || ! Cache::store('database')->add(self::KUNCI.':'.$hari, true, now()->addDays(2)))) {
            $this->info('Laporan pagi belum waktunya atau sudah terkirim hari ini.');

            return self::SUCCESS;
        }

        // Satu cakupan per penerima: Mabes bila punya penugasan Mabes, selain itu Polda-nya.
        $penerima = Pengguna::query()->where('aktif', true)->get()
            ->map(fn (Pengguna $p) => [$p, $p->semuaPeranan()->pluck('cakupan')->filter(fn ($s) => in_array($s?->jenis, ['mabes', 'polda'], true))
                ->sortBy(fn (Satuan $s) => $s->jenis === 'mabes' ? 0 : 1)->first()])
            ->filter(fn (array $baris) => $baris[1] !== null);

        $jumlah = 0;
        foreach ($penerima->groupBy(fn (array $baris) => $baris[1]->id) as $kelompok) {
            $cakupan = $kelompok->first()[1];
            $data = $laporan->data($cakupan, $sekarang);
            // Tanpa APP_KEY (secret Actions belum diisi) tanda tangan tidak akan cocok di web: pakai tautan biasa yang butuh masuk.
            $tautan = config('app.key')
                ? URL::temporarySignedRoute('laporan.pagi', $sekarang->addDays(self::BERLAKU_HARI), ['satuan' => $cakupan->id, 'sampai' => $sekarang->timestamp], absolute: false)
                : route('laporan.pagi', ['satuan' => $cakupan->id, 'sampai' => $sekarang->timestamp], false);
            $nama = $cakupan->jenis === 'mabes' ? 'seluruh wilayah' : $cakupan->nama;
            $pesan = sprintf('%d postingan viral dan %d berpotensi viral dalam 24 jam terakhir di %s. Buka untuk PDF-nya.',
                $data['viral']->count(), $data['potensi']->count(), $nama);

            foreach ($kelompok as [$pengguna]) {
                $pengguna->notify(new LaporanPagiNotifikasi('Laporan pagi '.$sekarang->locale('id')->translatedFormat('j M'), $pesan, $tautan));
                $jumlah++;
            }
        }

        $this->info("Laporan pagi dikirim ke {$jumlah} akun.");

        return self::SUCCESS;
    }
}
