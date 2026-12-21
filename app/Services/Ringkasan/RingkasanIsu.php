<?php

namespace App\Services\Ringkasan;

use App\Models\Isu;
use App\Models\Satuan;
use App\Models\SumberKonten;
use App\Services\Wilayah\PenentuWilayah;

/**
 * Ringkasan otomatis isu, berbasis aturan (tanpa model autonomus, tanpa layanan luar). Hanya memakai data
 * yang sudah tersimpan. Alert satu postingan memakai platform dan cuplikan isi postingan. Alert lama
 * berisi banyak postingan memakai kata kunci, jumlah, platform, sentimen, lokasi, dan akun resmi.
 * Handle akun dan bio tidak dimuat.
 */
class RingkasanIsu
{
    /** Kolom isu.ringkasan berukuran 255 karakter. */
    private const BATAS_KARAKTER = 255;

    private const JENDELA_JAM = 24;

    private const NAMA_PLATFORM = [
        'tiktok' => 'TikTok',
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'facebook_group' => 'Facebook grup',
        'youtube' => 'YouTube',
        'x' => 'X',
        'threads' => 'Threads',
        'media_online' => 'Media online',
    ];

    public function __construct(private readonly PenentuWilayah $wilayah) {}

    /** Judul cadangan (tanpa autonomus) paling banyak sekian kata. */
    private const MAKS_KATA_JUDUL = 10;

    private const KATA_SAMBUNG = ['yang', 'dan', 'di', 'ke', 'dari', 'atas', 'untuk', 'dengan', 'kini', 'karena', 'saat', 'pada',
        'oleh', 'atau', 'serta', 'bahwa', 'ini', 'itu', 'para', 'si', 'sang', 'akan', 'telah', 'sudah', 'lagi', 'juga', 'agar',
        'namun', 'tapi', 'tetapi', 'sedangkan', 'hingga', 'sampai', 'setelah', 'sebelum', 'ketika', 'usai', 'jadi', 'kabar', 'soal', 'tentang', 'masih',
        'paling', 'sangat', 'lebih', 'sedang', 'tengah', 'baru', 'pun', 'nya'];

    /**
     * Judul tampil dari isi postingan dengan engagement tertinggi, dihitung saat tampil supaya isu lama
     * ikut. Isi lengkap dan platform tetap ada di ringkasan tersimpan sebagai keterangan kedua.
     *
     * @param  \Illuminate\Support\Collection<int, SumberKonten>  $sumber
     */
    public function judul($sumber, string $cadangan): string
    {
        $judul = self::judulSingkat((string) $sumber->sortByDesc('engagement')->first()?->teks);

        return $judul === '' ? $cadangan : $judul;
    }

    /**
     * Kalimat pertama postingan tanpa tautan, sebutan akun, tagar, dan emoji, dipotong di batas kata
     * tanpa elipsis. Nama platform tidak ditulis karena kartu sudah memakai logonya.
     */
    public static function judulSingkat(string $teks): string
    {
        $teks = preg_replace(['~https?://\S+|www\.\S+~iu', '/[@#][\w.]+/u', '/[^\p{L}\p{N}\s.,!?:;\'"()\/&%-]/u'], ' ', $teks) ?? '';
        // Gelar ("dr. (h.c.)" di depan nama, ", s.i.k., s.h., m.si." di belakangnya) dibuang: komanya memotong judul di tengah nama.
        $teks = preg_replace(['/\b(?:dr|drs|ir|prof)\.\s*(?:\(\s*h\.\s*c\.\s*\)\s*)?/iu', '/(?:,\s*(?:\p{L}{1,3}\.){2,}\p{L}{0,3}\.?)+(?=[\s,]|$)/u'], ['', ''], $teks) ?? $teks;
        // Titik setelah singkatan pendek ("dr.", "(h.c.)", "m.si.") bukan akhir kalimat: minimal 3 huruf sebelum tanda baca.
        $kalimat = preg_split('/(?:(?<=[\p{L}\p{N}]{3}[.!?])|(?<=[.!?]{2})|(?<=[)"\'][.!?]))\s+|\R+/u', trim($teks), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        // Kalimat pertama yang cukup bermakna; "Wah!" atau "Breaking:" saja dilewati.
        $pilihan = collect($kalimat)->map(fn ($k) => trim((string) preg_replace('/\s+/u', ' ', $k)))
            ->first(fn ($k) => count(explode(' ', $k)) >= 3) ?? trim((string) preg_replace('/\s+/u', ' ', $kalimat[0] ?? ''));
        $kata = explode(' ', $pilihan);

        if (count($kata) > self::MAKS_KATA_JUDUL) {
            // Utamakan potongan di akhir anak kalimat (koma, titik dua, titik koma, tanda pisah) supaya utuh.
            $potong = 0;
            foreach (array_slice($kata, 0, self::MAKS_KATA_JUDUL + 2) as $i => $k) {
                if ($i >= 3 && preg_match('/[,:;]$|^[-–—]$/u', $k)) {
                    $potong = preg_match('/^[-–—]$/u', $k) ? $i : $i + 1;
                }
            }
            $kata = array_slice($kata, 0, $potong ?: self::MAKS_KATA_JUDUL);
            // Tanpa batas anak kalimat, kata sambung di ujung ("kini", "yang", "di") dibuang agar tidak menggantung.
            while (count($kata) > 3 && in_array(mb_strtolower(rtrim(end($kata), '.,:;!?')), self::KATA_SAMBUNG, true)) {
                array_pop($kata);
            }
        }

        return \Illuminate\Support\Str::ucfirst(rtrim(implode(' ', $kata), " \t.,:;!?-–—/&"));
    }

    /**
     * Tanpa mention, kembalikan kata kunci saja. Acuan waktu "24 jam terakhir" adalah dihitung_pada isu.
     */
    /** @param  \Illuminate\Support\Collection<int, SumberKonten>|null  $semua  postingan isu (dengan pivot) yang sudah dimuat */
    public function susun(Isu $isu, ?\Illuminate\Support\Collection $semua = null): string
    {
        $kata = $isu->kataKunci?->kata ?? $isu->ringkasan;
        $semua ??= $isu->sumber()->get();

        if ($semua->isEmpty()) {
            return $kata;
        }

        if ($semua->count() === 1) {
            $satu = $semua->first();
            $isi = trim((string) preg_replace(['/@[\w.]+/u', '/\s+/u'], ['', ' '], $satu->teks));
            $kalimat = (self::NAMA_PLATFORM[$satu->platform] ?? $satu->platform).': '.$isi
                .($satu->pivot->jenis === 'langsung' || $satu->pivot->akun_resmi_satuan_id !== null ? ' (Akun resmi disebut.)' : '');

            return mb_strimwidth($kalimat, 0, self::BATAS_KARAKTER, '...', 'UTF-8');
        }

        $acuan = $isu->dihitung_pada ?? now();
        $awal = $acuan->copy()->subHours(self::JENDELA_JAM);
        $terbaru = $semua->filter(fn (SumberKonten $s) => $s->diambil_pada->gte($awal) && $s->diambil_pada->lte($acuan))->values();

        $kalimat = [];
        $inti = $this->kalimatInti($kata, $terbaru);

        if ($inti === null) {
            $kalimat[] = ucfirst($kata).' tercatat '.$this->angka($semua->count()).' postingan, tidak ada dalam 24 jam terakhir.';
        } else {
            $kalimat[] = $inti;
        }

        $lokasi = $this->lokasiTerbanyak($terbaru);

        if ($lokasi !== null) {
            $kalimat[] = 'Lokasi disebut: '.$lokasi.'.';
        }

        if ($semua->contains(fn (SumberKonten $s) => $s->pivot->jenis === 'langsung' || $s->pivot->akun_resmi_satuan_id !== null)) {
            $kalimat[] = 'Akun resmi disebut.';
        }

        return mb_strimwidth(implode(' ', $kalimat), 0, self::BATAS_KARAKTER, '...', 'UTF-8');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, SumberKonten>  $terbaru
     */
    private function kalimatInti(string $kata, $terbaru): ?string
    {
        $jumlah = $terbaru->count();

        if ($jumlah === 0) {
            return null;
        }

        $platform = collect(\App\Enums\Platform::kodeUrut())->intersect($terbaru->pluck('platform')->unique())
            ->map(fn (string $p) => self::NAMA_PLATFORM[$p] ?? $p)
            ->values()
            ->all();

        $negatif = $terbaru->where('sentimen', 'negatif')->count();
        $nada = $negatif * 2 > $jumlah ? ', sebagian besar bernada negatif' : '';

        return ucfirst($kata).' terpantau '.$this->angka($jumlah).' postingan dalam 24 jam di '.$this->gabung($platform).$nada.'.';
    }

    /**
     * Nama satuan yang paling sering disebut di teks postingan 24 jam terakhir (teks saja, bukan akun).
     *
     * @param  \Illuminate\Support\Collection<int, SumberKonten>  $terbaru
     */
    private function lokasiTerbanyak($terbaru): ?string
    {
        $hitung = [];

        foreach ($terbaru as $s) {
            $id = $this->wilayah->tentukan((string) $s->teks);

            if ($id !== null) {
                $hitung[$id] = ($hitung[$id] ?? 0) + 1;
            }
        }

        if ($hitung === []) {
            return null;
        }

        arsort($hitung);
        $idTerbanyak = array_key_first($hitung);

        return Satuan::whereKey($idTerbanyak)->value('nama');
    }

    /**
     * @param  list<string>  $daftar
     */
    private function gabung(array $daftar): string
    {
        $akhir = array_pop($daftar);

        return $daftar === [] ? $akhir : implode(', ', $daftar).' dan '.$akhir;
    }

    private function angka(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }
}
