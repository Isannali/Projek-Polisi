<?php

namespace App\Services\Ingesti;

use App\Contracts\SumberKontenAdapter;
use App\Enums\Platform;
use Carbon\CarbonInterface;

/**
 * Adapter uji. Menghasilkan konten tiruan yang deterministik dari kata kunci dan platform.
 * Dipakai selama akses platform belum ditetapkan (A3).
 */
class FakeSumberKonten implements SumberKontenAdapter
{
    public function cari(string $kataKunci, Platform $platform, CarbonInterface $sejak): iterable
    {
        // Pencarian mention (@handle): dua postingan warga yang men-tag akun itu, satu mengeluh dan satu memuji.
        if (str_starts_with($kataKunci, '@')) {
            $teks = ["Pelayanan di {$kataKunci} lambat sekali, laporan saya tidak ditanggapi dan warga kecewa", "Terima kasih {$kataKunci}, petugas ramah dan cepat membantu kami"];
            foreach ($teks as $i => $isi) {
                yield [
                    'tautan' => 'https://contoh.test/'.$platform->value.'/mention/'.md5($kataKunci.$i),
                    'akun' => 'warga_uji_'.$i, 'teks' => $isi, 'impresi' => 800 * ($i + 1), 'engagement' => 40 * ($i + 1),
                    'diambil_pada' => $sejak->copy()->addMinutes($i + 1), 'akun_resmi' => true, 'akun_resmi_satuan' => app(ApifySumberKonten::class)->satuanUntukHandle(ltrim($kataKunci, '@')),
                    'penulis_instansi' => false, 'jenis' => 'tag',
                ];
            }

            return;
        }

        $jumlah = (strlen($kataKunci) + strlen($platform->value)) % 4;

        for ($i = 0; $i < $jumlah; $i++) {
            yield [
                'tautan' => 'https://contoh.test/'.$platform->value.'/'.md5($kataKunci.$i),
                'akun' => 'akun_uji_'.$i,
                'teks' => "Contoh konten tentang {$kataKunci} nomor ".($i + 1).' di '.$platform->value,
                'impresi' => 1000 * ($i + 1),
                'engagement' => 50 * ($i + 1),
                'diambil_pada' => $sejak->copy()->addMinutes($i + 1),
                'akun_resmi' => $i === 0 && $platform === Platform::X,
                'jenis' => ['lonjakan', 'tag', 'reply', 'komentar'][$i % 4],
            ];
        }
    }
}
