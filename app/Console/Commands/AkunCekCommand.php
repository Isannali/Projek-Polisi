<?php

namespace App\Console\Commands;

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Models\PenugasanPeran;
use App\Models\Pengguna;
use App\Models\Peran;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Baca saja: peran, pengecualian hak, dan hak penentu menu satu akun, atau semua akun Super Admin dan Mabes. Tidak mengubah data. */
class AkunCekCommand extends Command
{
    protected $signature = 'ews:akun-cek {email? : Kosong = semua akun Super Admin dan Mabes}';

    protected $description = 'Tampilkan peran dan hak efektif akun (baca saja).';

    public function handle(): int
    {
        $db = DB::connection();
        $this->warn('Database: '.$db->getDriverName().' '.$db->getConfig('host').' / '.$db->getDatabaseName());

        $mabes = Peran::where('kode', PeranKode::CommandCenter->value)->first();
        $this->line('Hak peran Mabes di database: '.($mabes?->hak === null ? 'null (bawaan kode)' : count($mabes->hak).' hak tersimpan'
            .', menu.pimpinan='.(in_array(Hak::MenuPimpinan->value, $mabes->hak, true) ? 'ya' : 'tidak')));

        $email = $this->argument('email');
        $akun = Pengguna::query()
            ->when($email, fn ($q) => $q->where('email', mb_strtolower(trim($email))))
            ->unless($email, fn ($q) => $q->whereIn('id', PenugasanPeran::whereHas('peran', fn ($p) => $p->whereIn('kode', ['R1', 'R3']))->select('pengguna_id')))
            ->orderBy('email')->get();

        if ($akun->isEmpty()) {
            $this->error('Akun tidak ditemukan.');

            return self::FAILURE;
        }

        $penting = [Hak::MenuPimpinan, Hak::MenuKapolri, Hak::AdminSatuan, Hak::AdminKonfigurasi, Hak::AdminParameter];

        foreach ($akun as $pengguna) {
            $this->newLine();
            $this->info("{$pengguna->email} (nama: {$pengguna->nama}, ".($pengguna->aktif ? 'aktif' : 'nonaktif').')');
            $this->table(['Peran', 'Cakupan', 'Berlaku sampai'], PenugasanPeran::with(['peran', 'cakupan'])->where('pengguna_id', $pengguna->id)->get()
                ->map(fn (PenugasanPeran $t) => ["{$t->peran->kode} {$t->peran->nama}", $t->cakupan->nama, $t->berlaku_sampai?->toDateTimeString() ?? '-'])->all());
            $this->line('Pengecualian hak akun: '.(collect($pengguna->hakKhusus())->map(fn ($boleh, $hak) => ($boleh ? '+' : '-').$hak)->implode(', ') ?: 'tidak ada'));
            $hak = $pengguna->daftarHak();
            $this->line('Hak penentu menu: '.collect($penting)->map(fn (Hak $h) => $h->value.'='.(in_array($h->value, $hak, true) ? 'ya' : 'tidak'))->implode(', '));
        }

        return self::SUCCESS;
    }
}
