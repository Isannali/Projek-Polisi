<?php

namespace App\Console\Commands;

use App\Enums\LevelIsu;
use App\Models\Isu;
use App\Models\Satuan;
use App\Services\Ews\LevelOtomatis;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Simulasi usulan satu skor 0–100 (LevelOtomatis::skorTunggal) atas semua alert semua Polda: berapa yang levelnya
 * bergeser dibanding level tersimpan. Hanya membaca; tidak ada skor, level, atau jejak yang disimpan.
 */
class SimulasiSkorCommand extends Command
{
    protected $signature = 'ews:simulasi-skor
        {--bobot=40,35,25 : Bobot isi negatif, jangkauan, berat isi dalam persen (berjumlah 100)}
        {--rentang=40,60,90 : Batas bawah skor untuk Sedang, Tinggi, Kritis}';

    protected $description = 'Simulasikan satu skor 0–100 penentu level atas semua alert, tanpa menyimpan apa pun.';

    public function handle(LevelOtomatis $level): int
    {
        $b = array_map('intval', explode(',', (string) $this->option('bobot')));
        $r = array_map('intval', explode(',', (string) $this->option('rentang')));
        if (count($b) !== 3 || array_sum($b) !== 100 || count($r) !== 3 || ! ($r[0] < $r[1] && $r[1] < $r[2] && $r[2] <= 100)) {
            $this->error('Bobot harus tiga angka berjumlah 100, dan rentang tiga angka naik paling besar 100.');

            return self::FAILURE;
        }
        $bobot = array_combine(['isi', 'jangkauan', 'berat'], $b);
        $rentang = array_combine(['sedang', 'tinggi', 'kritis'], $r);

        $nama = array_map(fn (LevelIsu $l) => $l->value, LevelIsu::cases());
        $kosong = array_fill_keys($nama, 0);
        $matriks = array_fill_keys($nama, $kosong);
        // Keluhan asalnya: skor lama penuh tetapi levelnya berbeda-beda.
        $penuh = $kosong;
        [$perPolda, $contoh, $total] = [[], ['naik' => [], 'turun' => []], 0];
        $satuan = Satuan::query()->get(['id', 'nama', 'jenis', 'path'])->keyBy('id');
        $polda = function (?int $id) use ($satuan): string {
            foreach (array_reverse(array_filter(explode('/', (string) $satuan->get($id)?->path))) as $leluhur) {
                if ($satuan->get((int) $leluhur)?->jenis === 'polda') {
                    return $satuan->get((int) $leluhur)->nama;
                }
            }

            return 'Mabes · semua wilayah';
        };

        Isu::query()->has('mention')->with('sumber')->chunkById(200, function ($daftar) use ($level, $bobot, $rentang, $polda, &$matriks, &$penuh, &$perPolda, &$contoh, &$total) {
            foreach ($daftar as $isu) {
                $lama = $isu->level instanceof LevelIsu ? $isu->level : LevelIsu::from((string) $isu->level);
                $hasil = LevelOtomatis::skorTunggal($level->bahan($isu->sumber), $bobot, $rentang);
                $baru = $hasil['level'];
                $total++;
                $matriks[$lama->value][$baru->value]++;
                $penuh[$lama->value] += (int) ((float) $isu->skor >= 99.5);
                $p = $polda($isu->satuan_wilayah_id);
                $perPolda[$p] ??= ['alert' => 0, 'naik' => 0, 'turun' => 0];
                $perPolda[$p]['alert']++;
                if ($baru !== $lama) {
                    $arah = $baru->urutan() > $lama->urutan() ? 'naik' : 'turun';
                    $perPolda[$p][$arah]++;
                    if (count($contoh[$arah]) < 5) {
                        $u = $hasil['unsur'];
                        $contoh[$arah][] = [$isu->id, $p, $lama->label().' → '.$baru->label(), round((float) $isu->skor).' → '.round($hasil['skor']),
                            round($u['isi']).' / '.round($u['jangkauan']).' / '.round($u['berat']), Str::limit($isu->judul(), 60)];
                    }
                }
            }
        });

        $this->info("Simulasi atas {$total} alert. Bobot isi/jangkauan/berat: ".implode('/', $bobot).'. Rentang Sedang/Tinggi/Kritis: '.implode('/', $rentang).'.');
        $this->line('Level sekarang (baris) menjadi level usulan (kolom):');
        $this->table(array_merge(['Sekarang'], array_map('ucfirst', $nama), ['Jumlah']),
            array_map(fn (string $l) => array_merge([ucfirst($l)], array_values($matriks[$l]), [array_sum($matriks[$l])]), $nama));
        $this->line('Jumlah usulan: '.implode(', ', array_map(fn (string $l) => ucfirst($l).' '.array_sum(array_column($matriks, $l)), $nama)));
        $this->line('Alert berskor lama penuh (100) per level sekarang: '.implode(', ', array_map(fn (string $l) => ucfirst($l).' '.$penuh[$l], $nama)));
        uasort($perPolda, fn ($x, $y) => ($y['naik'] + $y['turun']) <=> ($x['naik'] + $x['turun']));
        $this->table(['Polda', 'Alert', 'Naik', 'Turun'], array_map(fn (string $p) => array_merge([$p], array_values($perPolda[$p])), array_keys($perPolda)));
        foreach ($contoh as $arah => $baris) {
            if ($baris !== []) {
                $this->line('Contoh yang '.$arah.':');
                $this->table(['Alert', 'Polda', 'Level', 'Skor', 'Isi / jangkauan / berat', 'Judul'], $baris);
            }
        }

        return self::SUCCESS;
    }
}
