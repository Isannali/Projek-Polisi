<?php

namespace App\Services\Ingesti;

use App\Models\Satuan;
use Illuminate\Support\Facades\Cache;

/**
 * Daftar akun media sosial resmi, dari Master data (tabel akun_medsos_satuan). Bentuknya sama dengan config
 * akun_resmi.satuan yang dulu dipakai, jadi pembaca cukup berganti sumber.
 */
class AkunResmi
{
    private const KUNCI = 'ews.akun_resmi';

    /** @return list<array{polda: string, nama: string, akun: array<string, string>}> satu baris lagi bila satuan punya dua akun di platform yang sama */
    public static function satuan(): array
    {
        return self::muat()['satuan'];
    }

    /** @return array<string, list<string>> akun Mabes per platform, ditambah AKUN_INSTAGRAM_PUSAT di .env */
    public static function pusat(): array
    {
        $pusat = self::muat()['pusat'];
        $pusat['instagram'] = array_values(array_unique([...($pusat['instagram'] ?? []), ...(array) config('akun_resmi.pusat.instagram', [])]));

        return $pusat;
    }

    public static function lupakan(): void
    {
        Cache::forget(self::KUNCI);
    }

    private static function muat(): array
    {
        return Cache::rememberForever(self::KUNCI, function () {
            $polda = Satuan::query()->where('jenis', 'polda')->get(['kode', 'path']);
            $hasil = ['satuan' => [], 'pusat' => []];

            foreach (Satuan::query()->whereHas('akunMedsos')->with('akunMedsos')->orderBy('id')->get() as $satuan) {
                if ($satuan->jenis === 'mabes') {
                    foreach ($satuan->akunMedsos as $akun) {
                        $hasil['pusat'][$akun->platform][] = $akun->handle;
                    }

                    continue;
                }
                $kodePolda = (string) $polda->first(fn ($p) => str_starts_with($satuan->path, $p->path))?->kode;
                $baris = [];
                foreach ($satuan->akunMedsos as $akun) {
                    for ($i = 0; isset($baris[$i][$akun->platform]); $i++);
                    $baris[$i][$akun->platform] = $akun->handle;
                }
                foreach ($baris as $akun) {
                    $hasil['satuan'][] = ['polda' => $kodePolda, 'nama' => $satuan->nama, 'akun' => $akun];
                }
            }

            return $hasil;
        });
    }
}
