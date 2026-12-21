<?php

namespace Database\Seeders;

use App\Models\Satuan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SatuanPoldaSeeder extends Seeder
{
    // https://eppid.polri.go.id/e-ppid-polda dan dua Polda baru yang dikonfirmasi Lemdiklat Polri.
    private const POLDA = [
        'ACEH' => 'Aceh',
        'SUMUT' => 'Sumatera Utara',
        'SUMBAR' => 'Sumatera Barat',
        'RIAU' => 'Riau',
        'KEPRI' => 'Kepulauan Riau',
        'JAMBI' => 'Jambi',
        'SUMSEL' => 'Sumatera Selatan',
        'BABEL' => 'Kepulauan Bangka Belitung',
        'BENGKULU' => 'Bengkulu',
        'LAMPUNG' => 'Lampung',
        'BANTEN' => 'Banten',
        'METRO-JAYA' => 'Metro Jaya',
        'JABAR' => 'Jawa Barat',
        'JATENG' => 'Jawa Tengah',
        'DIY' => 'Daerah Istimewa Yogyakarta',
        'JATIM' => 'Jawa Timur',
        'BALI' => 'Bali',
        'NTB' => 'Nusa Tenggara Barat',
        'NTT' => 'Nusa Tenggara Timur',
        'KALBAR' => 'Kalimantan Barat',
        'KALTENG' => 'Kalimantan Tengah',
        'KALSEL' => 'Kalimantan Selatan',
        'KALTIM' => 'Kalimantan Timur',
        'KALTARA' => 'Kalimantan Utara',
        'SULUT' => 'Sulawesi Utara',
        'GORONTALO' => 'Gorontalo',
        'SULTENG' => 'Sulawesi Tengah',
        'SULBAR' => 'Sulawesi Barat',
        'SULSEL' => 'Sulawesi Selatan',
        'SULTRA' => 'Sulawesi Tenggara',
        'MALUKU' => 'Maluku',
        'MALUT' => 'Maluku Utara',
        'PAPUA' => 'Papua',
        'PAPUA-BARAT' => 'Papua Barat',
        'PAPUA-TENGAH' => 'Papua Tengah',
        'PAPUA-BARAT-DAYA' => 'Papua Barat Daya',
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $mabes = Satuan::where('kode', 'MABES')->where('jenis', 'mabes')->firstOrFail();
            $polda = Satuan::where('jenis', 'polda')->get(['kode', 'nama']);
            $normal = static fn (string $nama) => Str::slug(str_replace(['sumatra ', 'kep.'], ['sumatera ', 'kepulauan '], Str::lower($nama)));
            $kodeAda = $polda->pluck('kode')->map($normal);
            $namaAda = $polda->pluck('nama')->map($normal);

            foreach (self::POLDA as $kode => $wilayah) {
                $nama = 'Polda '.$wilayah;
                $varian = [$normal($nama), $normal('Polda '.$kode)];
                if ($kode === 'DIY') {
                    array_push($varian, 'polda-yogyakarta', 'polda-d-i-yogyakarta', 'polda-di-yogyakarta');
                }
                if ($kodeAda->contains($normal($kode)) || $namaAda->intersect($varian)->isNotEmpty()) {
                    continue;
                }

                $satuan = Satuan::create([
                    'kode' => $kode, 'nama' => $nama, 'jenis' => 'polda',
                    'parent_id' => $mabes->id, 'path' => '', 'aktif' => true,
                    'lintang' => Satuan::KOORDINAT[$kode][0] ?? null, 'bujur' => Satuan::KOORDINAT[$kode][1] ?? null,
                ]);
                $satuan->update(['path' => Satuan::pathUntuk($mabes, $satuan->id)]);
            }
        });
    }
}
