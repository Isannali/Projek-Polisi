<?php

namespace App\Services\Entitas;

use App\Models\Satuan;

/**
 * Entitas organisasi dan lokasi dari daftar kata. Baseline: hanya mengenali nama yang ada di daftar,
 * tanpa pengenalan nama orang. Daftar dapat diperluas tanpa mengubah pemanggil.
 */
class EntitasLeksikon
{
    /** Organisasi di luar Master Data; nama satuan Polri dibaca dari tabel satuan. @var array<string, string> kata => label */
    private const ORGANISASI = [
        'polri' => 'Polri',
        'bssn' => 'BSSN',
        'kominfo' => 'Kominfo',
    ];

    /** Kota yang tidak tercakup daftar kabupaten/kota (di sana namanya "Jakarta Selatan" dst.). @var array<string, string> */
    private const LOKASI = [
        'jakarta' => 'Jakarta',
    ];

    /** @var array{organisasi: array<string, string>, provinsi: array<string, string>}|null Master Data, dibaca sekali per instance */
    private ?array $master = null;

    /**
     * @return array{organisasi: list<string>, lokasi: list<string>}
     */
    public function temukan(string $teks): array
    {
        $teks = mb_strtolower($teks);
        $master = $this->master();

        return [
            'organisasi' => $this->cocok($teks, self::ORGANISASI + $master['organisasi']),
            'lokasi' => $this->cocok($teks, self::LOKASI + $master['provinsi'] + $this->daerah()),
        ];
    }

    /** Nama semua satuan aktif (Mabes, Polda, Polres, Polsek) dan nama wilayah Polda dari Master Data, bukan daftar satu daerah. */
    private function master(): array
    {
        if ($this->master === null) {
            $this->master = ['organisasi' => [], 'provinsi' => []];
            foreach (Satuan::query()->where('aktif', true)->get(['jenis', 'nama']) as $s) {
                $this->master['organisasi'][mb_strtolower($s->nama)] = $s->nama;
                if ($s->jenis === 'polda') {
                    $wilayah = preg_replace('/^Polda /i', '', $s->nama);
                    $this->master['provinsi'][mb_strtolower($wilayah)] = $wilayah;
                }
            }
        }

        return $this->master;
    }

    /** Nama daerah yang juga kata sehari-hari; dilewati supaya "batang pohon" tidak menjadi lokasi. */
    private const DAERAH_RANCU = ['batang', 'pati', 'karo', 'bone', 'buru', 'bima', 'agam', 'kaur', 'sigi', 'paser', 'malaka', 'siak', 'tual', 'pulau'];

    /** @var array<string, string>|null */
    private static ?array $daerah = null;

    /** Kabupaten dan kota semua Polda (config/wilayah.php), supaya lokasi di luar Jawa ikut dikenali. @return array<string, string> */
    private function daerah(): array
    {
        if (self::$daerah === null) {
            self::$daerah = [];
            foreach ((array) config('wilayah.kabupaten_kota', []) as $daftar) {
                foreach ($daftar as $nama) {
                    $nama = preg_replace('/^Kota /', '', (string) $nama);
                    if (! in_array(mb_strtolower($nama), self::DAERAH_RANCU, true)) {
                        self::$daerah[mb_strtolower($nama)] = $nama;
                    }
                }
            }
        }

        return self::$daerah;
    }

    /**
     * @param  array<string, string>  $daftar
     * @return list<string>
     */
    private function cocok(string $teks, array $daftar): array
    {
        $hasil = [];

        foreach ($daftar as $kata => $label) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($kata, '/').'(?![\p{L}\p{N}])/u', $teks)) {
                $hasil[] = $label;
            }
        }

        return array_values(array_unique($hasil));
    }
}
