<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const BATAS_KONTAK = 100;

    private const JENIS = ['polda', 'polres', 'polresta', 'polrestabes'];

    public function up(): void
    {
        $this->samakan(require database_path('data/kontak_akun_polres.php'));
    }

    /** Samakan akun dan kontak Polda/Polres/Polresta/Polrestabes persis dengan Excel (hanya yang kodenya ada di file); Mabes, Polsek, instansi tidak disentuh. Idempoten. @return array{satuan:int,akun_hapus:int,akun_tambah:int,akun_bentrok:int,akun_pindah:int,kontak_hapus:int,kontak_tambah:int,tak_dikenal:int,satuan_baru:int} */
    public function samakan(array $data): array
    {
        $nomor = fn (?string $t) => ($a = preg_replace('/\D/', '', (string) $t)) === '' ? null : (str_starts_with($a, '0') ? '62'.substr($a, 1) : $a);
        $hasil = ['satuan' => 0, 'akun_hapus' => 0, 'akun_tambah' => 0, 'akun_bentrok' => 0, 'akun_pindah' => 0, 'kontak_hapus' => 0, 'kontak_tambah' => 0, 'tak_dikenal' => 0, 'satuan_baru' => 0];

        DB::transaction(function () use ($data, $nomor, &$hasil) {
            foreach ($data as $kode => $isi) {
                $baru = $isi['satuan_baru'] ?? null;
                $induk = $baru ? DB::table('satuan')->where('kode', $baru['induk'])->first(['id', 'path']) : null;
                if ($induk && ! DB::table('satuan')->where('kode', $kode)->exists()) {
                    $id = DB::table('satuan')->insertGetId(['kode' => $kode, 'nama' => $baru['nama'], 'jenis' => $baru['jenis'], 'parent_id' => $induk->id, 'path' => '', 'aktif' => true, 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('satuan')->where('id', $id)->update(['path' => ($induk->path ?: '/').$id.'/']);
                    $hasil['satuan_baru']++;
                }
            }
            // Polres yang kodenya tidak ada di file dibiarkan utuh (akun dan kontak).
            $satuan = DB::table('satuan')->whereIn('jenis', self::JENIS)->whereIn('kode', array_keys($data))->get(['id', 'kode', 'telepon']);
            $hasil['tak_dikenal'] = count(array_diff(array_keys($data), DB::table('satuan')->pluck('kode')->all()));
            $berubah = [];

            // Hapus dulu untuk semua satuan, supaya akun yang pindah antar Polres tidak dianggap bentrok.
            $dikehendaki = $tambahSaja = $platform = $diklaim = [];
            foreach ($satuan as $s) {
                $dikehendaki[$s->id] = array_values(array_unique($data[$s->kode]['akun'] ?? []));
                // Hanya platform yang tercantum di file yang dibuat persis sama; daftar kosong = tidak ada perubahan akun.
                $platform[$s->id] = array_values(array_unique(array_map(fn ($x) => explode(':', $x, 2)[0], $dikehendaki[$s->id])));
                $tambahSaja[$s->id] = (bool) ($data[$s->kode]['tambah_saja'] ?? false);
                foreach (DB::table('akun_medsos_satuan')->where('satuan_id', $s->id)->get(['id', 'platform', 'handle']) as $a) {
                    if (! $tambahSaja[$s->id] && in_array($a->platform, $platform[$s->id], true) && ! in_array($a->platform.':'.$a->handle, $dikehendaki[$s->id], true)) {
                        DB::table('akun_medsos_satuan')->where('id', $a->id)->delete();
                        $hasil['akun_hapus']++;
                        $berubah[$s->id] = true;
                    }
                }
            }
            foreach ($satuan as $s) {
                foreach ($dikehendaki[$s->id] as $akun) {
                    [$platform, $handle] = explode(':', $akun, 2);
                    if (isset($diklaim[$akun])) {
                        continue; // pasangan yang sama di dua kode: kode pertama di file menang
                    }
                    $diklaim[$akun] = true;
                    $pemilik = DB::table('akun_medsos_satuan')->where(['platform' => $platform, 'handle' => $handle])->first(['id', 'satuan_id']);
                    if ($pemilik === null) {
                        DB::table('akun_medsos_satuan')->insert(['satuan_id' => $s->id, 'platform' => $platform, 'handle' => $handle, 'created_at' => now(), 'updated_at' => now()]);
                        $hasil['akun_tambah']++;
                        $berubah[$s->id] = true;
                    } elseif ((int) $pemilik->satuan_id !== (int) $s->id) {
                        // Excel adalah sumber resmi: akun dipindah ke satuan di file, kecuali milik Mabes.
                        if (DB::table('satuan')->where('id', $pemilik->satuan_id)->value('jenis') === 'mabes') {
                            $hasil['akun_bentrok']++;
                        } else {
                            DB::table('akun_medsos_satuan')->where('id', $pemilik->id)->update(['satuan_id' => $s->id, 'updated_at' => now()]);
                            $hasil['akun_pindah']++;
                            $berubah[$s->id] = true;
                        }
                    }
                }
            }

            foreach ($satuan as $s) {
                if (empty($data[$s->kode]['kontak'])) {
                    continue; // daftar kosong: kontak dan telepon dibiarkan
                }
                $file = [];
                foreach ($data[$s->kode]['kontak'] ?? [] as $k) {
                    $wa = $nomor($k['telepon'] ?? null);
                    if ($wa !== null && ! isset($file[$wa]) && count($file) < self::BATAS_KONTAK) {
                        $file[$wa] = $k;
                    }
                }
                $ada = DB::table('kontak_satuan')->where('satuan_id', $s->id)->orderBy('id')->get();
                $punya = [];
                foreach ($ada as $k) {
                    $wa = $nomor($k->telepon);
                    if ($tambahSaja[$s->id]) {
                        if ($wa !== null) {
                            $punya[$wa] = $k->id;
                        }

                        continue;
                    }
                    if ($wa === null || ! isset($file[$wa]) || isset($punya[$wa])) {
                        DB::table('kontak_satuan')->where('id', $k->id)->delete();
                        $hasil['kontak_hapus']++;
                        $berubah[$s->id] = true;

                        continue;
                    }
                    $punya[$wa] = $k->id;
                    $f = $file[$wa];
                    if ($k->nama !== ($f['nama'] ?? null) || $k->bagian !== ($f['bagian'] ?? null)) {
                        DB::table('kontak_satuan')->where('id', $k->id)->update(['nama' => $f['nama'] ?? null, 'bagian' => $f['bagian'] ?? null, 'updated_at' => now()]);
                        $berubah[$s->id] = true;
                    }
                }
                $jumlah = count($punya);
                foreach ($file as $wa => $k) {
                    if (! isset($punya[$wa]) && $jumlah < self::BATAS_KONTAK) {
                        $punya[$wa] = DB::table('kontak_satuan')->insertGetId([
                            'satuan_id' => $s->id, 'nama' => $k['nama'] ?? null, 'bagian' => $k['bagian'] ?? null, 'telepon' => $k['telepon'],
                            'utama' => false, 'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $jumlah++;
                        $hasil['kontak_tambah']++;
                        $berubah[$s->id] = true;
                    }
                }

                $pertama = array_key_first($file);
                if ($tambahSaja[$s->id]) {
                    // Hanya mengisi utama dan telepon bila satuan belum punya keduanya.
                    if ($pertama !== null && isset($punya[$pertama]) && blank($s->telepon) && ! DB::table('kontak_satuan')->where('satuan_id', $s->id)->where('utama', true)->exists()) {
                        DB::table('kontak_satuan')->where('id', $punya[$pertama])->update(['utama' => true, 'updated_at' => now()]);
                        DB::table('satuan')->where('id', $s->id)->update(['telepon' => $file[$pertama]['telepon']]);
                        $berubah[$s->id] = true;
                    }

                    continue;
                }
                foreach ($punya as $wa => $id) {
                    $utama = $wa === $pertama;
                    if (DB::table('kontak_satuan')->where('id', $id)->where('utama', '!=', $utama)->update(['utama' => $utama, 'updated_at' => now()])) {
                        $berubah[$s->id] = true;
                    }
                }
                $telepon = $pertama === null ? null : $file[$pertama]['telepon'];
                if ($s->telepon !== $telepon) {
                    DB::table('satuan')->where('id', $s->id)->update(['telepon' => $telepon]);
                    $berubah[$s->id] = true;
                }
            }
            $hasil['satuan'] = count($berubah);
        });

        \App\Services\Ingesti\AkunResmi::lupakan();
        if (! app()->runningUnitTests()) {
            echo "Samakan Polres dengan Excel: {$hasil['satuan']} satuan disamakan, {$hasil['akun_hapus']} akun dihapus, {$hasil['akun_tambah']} akun ditambah, {$hasil['akun_pindah']} akun dipindah, {$hasil['akun_bentrok']} akun bentrok dilewati, {$hasil['kontak_hapus']} kontak dihapus, {$hasil['kontak_tambah']} kontak ditambah, {$hasil['tak_dikenal']} kode tak dikenal, {$hasil['satuan_baru']} satuan baru.\n";
        }

        return $hasil;
    }

    public function down(): void
    {
        // Penyamaan data tidak dibatalkan otomatis: data yang dihapus tidak disimpan.
    }
};
