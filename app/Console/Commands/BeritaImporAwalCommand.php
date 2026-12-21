<?php

namespace App\Console\Commands;

use App\Models\Berita;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Memindahkan lima berita awal dari aset publik ke tabel berita. Hanya berjalan bila tabel masih kosong.
 */
class BeritaImporAwalCommand extends Command
{
    protected $signature = 'berita:impor-awal';

    protected $description = 'Isi tabel berita dengan lima kegiatan awal dari aset landing (sekali, bila tabel kosong).';

    /** @var list<array{judul: string, ringkasan: string, foto: string}> */
    private const AWAL = [
        ['judul' => 'Pernyataan Resmi', 'ringkasan' => 'Komitmen kepolisian proaktif', 'foto' => 'kapolri-podium.jpg'],
        ['judul' => 'Apel Kesiapan Personel', 'ringkasan' => 'Kesiapsiagaan jajaran Polri', 'foto' => 'polri-apel-masker.png'],
        ['judul' => 'Upacara Kenegaraan', 'ringkasan' => 'Sinergi Polri dengan pimpinan negara', 'foto' => 'kapolri-upacara-prabowo.jpg'],
        ['judul' => 'Program Makan Bergizi', 'ringkasan' => 'Pengawalan program prioritas nasional', 'foto' => 'kegiatan-mbg.jpg'],
        ['judul' => 'Polri Bersama Sekolah', 'ringkasan' => 'Edukasi dan kedekatan dengan masyarakat', 'foto' => 'kegiatan-sekolah.png'],
    ];

    public function handle(): int
    {
        if (Berita::exists()) {
            $this->info('Tabel berita sudah berisi; impor awal dilewati.');

            return self::SUCCESS;
        }

        foreach (self::AWAL as $urutan => $item) {
            $sumber = public_path('assets/img/'.$item['foto']);
            $ekstensi = pathinfo($item['foto'], PATHINFO_EXTENSION);
            $path = Storage::disk(config('filesystems.default'))->putFileAs('berita', new \Illuminate\Http\File($sumber), Str::random(40).'.'.$ekstensi);

            Berita::create([
                'slug' => Str::slug($item['judul']),
                'judul' => $item['judul'],
                'ringkasan' => $item['ringkasan'],
                'foto_path' => $path,
                'urutan' => $urutan + 1,
                'tampil' => true,
            ]);
        }

        $this->info('Lima berita awal dimasukkan.');

        return self::SUCCESS;
    }
}
