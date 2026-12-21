<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const BATAS_KONTAK = 100;

    public function up(): void
    {
        $this->impor(require database_path('data/kontak_akun_polres.php'));
    }

    /** Impor idempoten: tidak menimpa isian admin, tidak memindah atau menghapus akun. @return array{satuan:int,kontak:int,akun:int,tak_dikenal:int} */
    public function impor(array $data): array
    {
        $nomor = fn (?string $t) => ($a = preg_replace('/\D/', '', (string) $t)) === '' ? null : (str_starts_with($a, '0') ? '62'.substr($a, 1) : $a);
        $hasil = ['satuan' => 0, 'kontak' => 0, 'akun' => 0, 'tak_dikenal' => 0];

        DB::transaction(function () use ($data, $nomor, &$hasil) {
            foreach ($data as $kode => $isi) {
                $satuan = DB::table('satuan')->where('kode', $kode)->first(['id', 'telepon']);
                if (! $satuan) {
                    $hasil['tak_dikenal']++;

                    continue;
                }
                $berubah = false;
                foreach ($isi['akun'] ?? [] as $akun) {
                    [$platform, $handle] = explode(':', $akun, 2);
                    if (! DB::table('akun_medsos_satuan')->where(['platform' => $platform, 'handle' => $handle])->exists()) {
                        DB::table('akun_medsos_satuan')->insert(['satuan_id' => $satuan->id, 'platform' => $platform, 'handle' => $handle, 'created_at' => now(), 'updated_at' => now()]);
                        $hasil['akun']++;
                        $berubah = true;
                    }
                }

                $ada = DB::table('kontak_satuan')->where('satuan_id', $satuan->id)->get();
                $punyaNomor = $ada->map(fn ($k) => $nomor($k->telepon))->filter()->all();
                $perluUtama = ! $ada->contains('utama', true) && blank($satuan->telepon);
                $jumlah = $ada->count();
                foreach ($isi['kontak'] ?? [] as $kontak) {
                    $wa = $nomor($kontak['telepon'] ?? null);
                    if ($jumlah >= self::BATAS_KONTAK) {
                        break;
                    }
                    if ($wa === null || in_array($wa, $punyaNomor, true)) {
                        continue;
                    }
                    DB::table('kontak_satuan')->insert([
                        'satuan_id' => $satuan->id, 'nama' => $kontak['nama'] ?? null, 'bagian' => $kontak['bagian'] ?? null, 'telepon' => $kontak['telepon'],
                        'utama' => $perluUtama, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    if ($perluUtama) {
                        DB::table('satuan')->where('id', $satuan->id)->update(['telepon' => $kontak['telepon']]);
                        $perluUtama = false;
                    }
                    $punyaNomor[] = $wa;
                    $jumlah++;
                    $hasil['kontak']++;
                    $berubah = true;
                }
                $hasil['satuan'] += $berubah ? 1 : 0;
            }
        });

        \App\Services\Ingesti\AkunResmi::lupakan();
        if (! app()->runningUnitTests()) {
            echo "Impor kontak dan akun Polres: {$hasil['satuan']} satuan diisi, {$hasil['kontak']} kontak baru, {$hasil['akun']} akun baru, {$hasil['tak_dikenal']} kode tak dikenal.\n";
        }

        return $hasil;
    }

    public function down(): void
    {
        // Impor data tidak dibatalkan otomatis: isian bisa sudah diubah admin.
    }
};
