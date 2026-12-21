<?php

namespace App\Http\Controllers\Web;

use App\Enums\StatusTiket;
use App\Http\Controllers\Controller;
use App\Models\HasilCek;
use App\Models\Satuan;
use App\Models\Tiket;
use App\Services\Tiket\DisposisiService;
use App\Services\Tiket\TiketService;
use App\Services\Wilayah\CakupanTiket;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Link penanganan: pengelolaan oleh petugas yang masuk, dan halaman penerima yang hanya butuh link.
 */
class LinkPenangananController extends Controller
{
    public function __construct(private readonly DisposisiService $disposisi, private readonly CakupanTiket $cakupan, private readonly TiketService $tiket) {}

    public function simpan(Request $request, int $id): RedirectResponse
    {
        try {
            $data = $request->validate([
                'satuan_id' => ['required', 'integer', 'exists:satuan,id'],
                'bagian' => ['nullable', Rule::in(array_keys(config('fungsi.bagian')))],
                'instruksi' => ['nullable', 'string', 'max:1000'],
            ]);
        } catch (ValidationException $e) {
            throw $e->redirectTo("/tiket/{$id}#tk-disposisi");
        }
        $tiket = $this->tiket($request, $id);

        return $this->kelola($tiket, fn () => $this->disposisi->buat($tiket, $request->user(), Satuan::findOrFail($data['satuan_id']), $data['bagian'] ?? null, $data['instruksi'] ?? null));
    }

    /** Lembar disposisi: banyak penerima ("id:bagian") dengan perintah yang sama, satu link per penerima. */
    public function lembar(Request $request, int $id): RedirectResponse
    {
        $kembali = "/tiket/{$id}#tk-disposisi";
        try {
            $data = $request->validate([
                'penerima' => ['required', 'array'], 'penerima.*' => ['nullable', 'string', 'max:200'],
                'penerima_khusus' => ['nullable', 'array'], 'penerima_khusus.*' => ['nullable', 'string', 'max:80'],
                'perintah' => ['nullable', 'array'], 'perintah.*' => ['nullable', 'string', 'max:200'],
                'perintah_lain' => ['nullable', 'string', 'max:1000'],
            ]);
        } catch (ValidationException $e) {
            throw $e->redirectTo($kembali);
        }

        $tiket = $this->tiket($request, $id);
        $penerima = [];
        foreach ($data['penerima'] as $i => $nilai) {
            if ($nilai === null || $nilai === '') {
                continue;
            }
            if ($nilai === 'khusus') {
                $nama = trim((string) ($data['penerima_khusus'][$i] ?? ''));
                if ($nama === '') {
                    return redirect($kembali)->withErrors(['disposisi' => 'Tulis nama satuan khusus.'])->withInput();
                }
                $penerima[] = [$tiket->satuanTujuan, $nama];

                continue;
            }
            if (! preg_match('/^(\d+):(.*)$/', $nilai, $cocok) || ($cocok[2] !== '' && ! array_key_exists($cocok[2], config('fungsi.bagian')))) {
                return redirect($kembali)->withErrors(['disposisi' => 'Penerima tidak valid.'])->withInput();
            }
            $penerima[] = [Satuan::findOrFail((int) $cocok[1]), $cocok[2] ?: null];
        }
        $penerima = array_values(collect($penerima)->unique(fn ($p) => $p[0]->id.':'.mb_strtolower((string) $p[1]))->all());

        $perintah = collect($data['perintah'] ?? [])->merge(preg_split('/\R/', (string) ($data['perintah_lain'] ?? '')))
            ->map(fn ($t) => trim((string) $t))->filter()->unique()->values();
        if ($perintah->count() > 10) {
            return redirect($kembali)->withErrors(['disposisi' => 'Perintah paling banyak 10.'])->withInput();
        }

        try {
            $hasil = $this->disposisi->buatLembar($tiket, $request->user(), $penerima, $perintah->all());
        } catch (DomainException|AuthorizationException $e) {
            return redirect($kembali)->withErrors(['disposisi' => $e->getMessage()])->withInput();
        }

        return redirect($kembali)->with('status', 'Link untuk '.count($hasil).' penerima dibuat. Kirim tiap link lewat WhatsApp.')
            ->with('link_baru_daftar', array_map($this->ringkasLink(...), $hasil));
    }

    /** Penerima link menandai satu perintah sudah dilaksanakan. */
    public function perintahSelesai(Request $request, string $token, int $perintah)
    {
        $data = $request->validate(['komentar' => ['nullable', 'string', 'max:1000']]);

        return $this->ubahPerintah($token, 'Perintah ditandai sudah dilaksanakan.', fn ($d) => $this->disposisi->tandaiPerintahSelesai($d, $perintah, $data['komentar'] ?? null));
    }

    public function perintahTambah(Request $request, string $token)
    {
        $data = $request->validate(['teks' => ['required', 'string', 'max:300']]);

        return $this->ubahPerintah($token, 'Langkah ditambahkan.', fn ($d) => $this->disposisi->tambahPerintah($d, $data['teks']));
    }

    public function perintahHapus(string $token, int $perintah)
    {
        return $this->ubahPerintah($token, 'Langkah dihapus.', fn ($d) => $this->disposisi->hapusPerintah($d, $perintah));
    }

    public function perintahKomentar(Request $request, string $token, int $perintah)
    {
        $data = $request->validate(['komentar' => ['required', 'string', 'max:1000']]);

        return $this->ubahPerintah($token, 'Komentar ditambahkan.', fn ($d) => $this->disposisi->komentariPerintah($d, $perintah, $data['komentar']));
    }

    /** Pola bersama aksi langkah: token tidak berlaku atau langkah bukan milik link ini = 404. */
    private function ubahPerintah(string $token, string $pesan, \Closure $aksi)
    {
        $disposisi = $this->disposisi->cari($token);
        if (! $disposisi) {
            return response()->view('link.tidak-berlaku', [], 404);
        }
        try {
            $aksi($disposisi);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->view('link.tidak-berlaku', [], 404);
        } catch (\DomainException $e) {
            return redirect("/p/{$token}#perintah")->withErrors(['perintah' => $e->getMessage()]);
        }

        return redirect("/p/{$token}#perintah")->with('status', $pesan);
    }

    public function ulang(Request $request, int $id, int $disposisi): RedirectResponse
    {
        $tiket = $this->tiket($request, $id);
        $baris = $tiket->disposisi()->findOrFail($disposisi);

        return $this->kelola($tiket, fn () => $this->disposisi->buatUlang($baris, $request->user()));
    }

    public function cabut(Request $request, int $id, int $disposisi): RedirectResponse
    {
        $tiket = $this->tiket($request, $id);
        $baris = $tiket->disposisi()->findOrFail($disposisi);

        return $this->kelola($tiket, fn () => $this->disposisi->cabut($baris, $request->user()));
    }

    public function ganti(Request $request, int $id, int $disposisi): RedirectResponse
    {
        try {
            $data = $request->validate([
                'satuan_id' => ['required', 'integer', 'exists:satuan,id'],
                'alasan' => ['required', 'string', 'max:1000'],
            ]);
        } catch (ValidationException $e) {
            throw $e->redirectTo("/tiket/{$id}#tk-disposisi");
        }
        $tiket = $this->tiket($request, $id);
        $baris = $tiket->disposisi()->findOrFail($disposisi);

        return $this->kelola($tiket, fn () => $this->disposisi->ganti($baris, $request->user(), Satuan::findOrFail($data['satuan_id']), $data['alasan']));
    }

    /** Pindahkan link ke Polres lain (penerima lama menyatakan bukan wilayahnya). */
    public function pindah(Request $request, int $id, int $disposisi): RedirectResponse
    {
        $tiket = $this->tiket($request, $id);
        $baris = $tiket->disposisi()->findOrFail($disposisi);
        $data = $request->validate(['satuan_id' => ['required', 'integer', 'exists:satuan,id']]);

        return $this->kelola($tiket, fn () => $this->disposisi->pindah($baris, $request->user(), Satuan::findOrFail($data['satuan_id'])));
    }

    public function tampil(Request $request, string $token)
    {
        $disposisi = $this->disposisi->cari($token);

        if (! $disposisi) {
            return response()->view('link.tidak-berlaku', [], 404);
        }

        // Pembuat tiket yang menekan "Buka link" tidak dihitung sebagai penerima yang membuka.
        if (! $request->user()) {
            $this->disposisi->catatDibuka($disposisi);
        }

        $disposisi->load(['satuan', 'bukti', 'anak.satuan', 'anak.bukti', 'anak.anak', 'tiket.satuanTujuan', 'tiket.isu.sumber', 'perintah.komentar']);

        return view('link.tangani', ['token' => $token, 'disposisi' => $disposisi, 'tiket' => $disposisi->tiket, 'bisaHasilCek' => $disposisi->satuan->jenis !== \App\Models\Satuan::INSTANSI && $this->tiket->tahapBisaCatatHasilCek($disposisi->tiket) && $disposisi->tiket->status !== \App\Enums\StatusTiket::MenungguValidasi, 'hasilCek' => $disposisi->tiket->hasilCekTerakhir,
            'bisaSalahWilayah' => $disposisi->satuan->jenis !== \App\Models\Satuan::INSTANSI && $this->tiket->bisaNyatakanSalahWilayah($disposisi->tiket),
            'alasanKembali' => $disposisi->tiket->status === \App\Enums\StatusTiket::Dikembalikan
                ? $disposisi->tiket->statusLog()->where('ke', \App\Enums\StatusTiket::Dikembalikan->value)->latest('id')->value('catatan') : null]);
    }

    public function unggah(Request $request, string $token): RedirectResponse
    {
        $disposisi = $this->disposisi->cari($token);

        if (! $disposisi) {
            return redirect("/p/{$token}");
        }

        TiketService::normalisasiBerkas($request);
        $aturan = [
            'tahap' => ['required', Rule::in(['respons', 'penyelesaian'])],
            'postingan' => ['required', 'array', 'min:1', 'max:10'],
            'postingan.*' => ['array'],
            'postingan.*.tautan' => ['nullable', 'url:http,https', 'max:2048'],
            'postingan.*.berkas' => ['nullable', 'array'],
            'postingan.*.berkas.*' => TiketService::ATURAN_BERKAS,
            'tindakan' => ['nullable', Rule::in(array_keys(config('ews.jenis_tindakan')))],
            'komentar' => ['nullable', 'string', 'max:1000'],
        ];
        $data = $this->validasi($request, $token, $aturan);
        $postingan = [];
        $jumlahBerkas = 0;
        foreach ($data['postingan'] as $index => $item) {
            $berkas = $request->file("postingan.{$index}.berkas", []) ?? [];
            $tautan = trim((string) ($item['tautan'] ?? '')) ?: null;
            $jumlahBerkas += count($berkas);
            $postingan[] = ['tautan' => $tautan, 'berkas' => $berkas];
        }
        $galat = [];
        if ($jumlahBerkas > (int) config('ews.maks_berkas_unggah')) {
            $galat['postingan'] = 'Maksimal '.config('ews.maks_berkas_unggah').' berkas untuk semua postingan.';
        }
        $adaIsi = collect($postingan)->contains(fn ($item) => $item['tautan'] || $item['berkas'] !== []);
        if (($data['tahap'] === 'penyelesaian' && collect($postingan)->contains(fn ($item) => $item['berkas'] === []))
            || ($data['tahap'] === 'respons' && ! $adaIsi)) {
            $galat['postingan'] = $data['tahap'] === 'penyelesaian'
                ? 'Setiap postingan pada tahap penyelesaian wajib memiliki minimal satu foto/berkas. Tautan boleh dikosongkan.'
                : 'Tambahkan minimal satu foto/berkas atau tautan pada salah satu postingan.';
        }
        if ($data['tahap'] === 'penyelesaian' && blank($data['tindakan'] ?? null)) {
            $galat['tindakan'] = 'Tindakan wajib diisi bila tahap berisi penyelesaian.';
        }
        if ($galat !== []) {
            throw ValidationException::withMessages($galat)->redirectTo("/p/{$token}");
        }

        // Penyelesaian sudah tersimpan dan menunggu pemeriksaan; mengirim ulang hanya bila tiket dikembalikan atau dibuka kembali.
        if ($data['tahap'] === 'penyelesaian' && $disposisi->tiket->penyelesaianMenunggu($disposisi)) {
            return redirect("/p/{$token}")->withErrors(['aksi' => 'Bukti penyelesaian sudah tersimpan dan sedang menunggu pemeriksaan. Tidak perlu mengirim ulang.']);
        }

        try {
            $this->disposisi->unggahPerPostingan($disposisi, $data['tahap'], null, null, $postingan, $data['tindakan'] ?? null, $data['komentar'] ?? null);
        } catch (DomainException|AuthorizationException $e) {
            return redirect("/p/{$token}")->withErrors(['aksi' => $e->getMessage()])->withInput();
        }

        $this->tiket->beritahuDariLink($disposisi->tiket, 'Penanganan dari link',
            $disposisi->satuan->nama.' mengunggah bukti '.($data['tahap'] === 'penyelesaian' ? 'penyelesaian' : 'respons').' untuk tiket '.$disposisi->tiket->nomor.'.');

        $tiket = $disposisi->tiket->refresh();

        return redirect("/p/{$token}")->with('status', match (true) {
            $data['tahap'] !== 'penyelesaian' => 'Bukti respons terkirim. Segera lakukan tindakan kepolisian, publikasikan, lalu kirim bukti penyelesaian.',
            // Tiket baru diajukan otomatis setelah hasil cek tercatat.
            $disposisi->satuan->jenis !== \App\Models\Satuan::INSTANSI && $tiket->status !== StatusTiket::MenungguValidasi && ! $tiket->hasilCek()->exists() => 'Bukti penyelesaian terkirim. Satu langkah lagi: catat hasil cek supaya tiket bisa diperiksa.',
            default => 'Bukti penyelesaian terkirim. Menunggu pemeriksaan.',
        });
    }

    /** Berkas bukti milik penerima ini, untuk pratinjau di halaman link. */
    public function berkas(string $token, int $bukti)
    {
        $disposisi = $this->disposisi->cari($token);
        abort_unless($disposisi, 404);
        $berkas = $disposisi->bukti()->whereKey($bukti)->whereNotNull('berkas_path')->firstOrFail();
        $disk = Storage::disk(config('filesystems.default'));
        abort_unless($disk->exists($berkas->berkas_path), 404);

        return $disk->response($berkas->berkas_path, 'bukti-'.$berkas->id.'.'.pathinfo($berkas->berkas_path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff',
        ], $berkas->jenis === 'dokumen' ? 'attachment' : 'inline');
    }

    /** Penerima mengganti foto buktinya sendiri sampai tiket ditutup. */
    public function gantiBerkas(Request $request, string $token, int $bukti): RedirectResponse
    {
        return $this->ubahBukti($request, $token, $bukti, ['berkas' => ['required', ...TiketService::ATURAN_BERKAS]],
            fn ($disposisi, $baris, $data) => $this->tiket->gantiBerkas($disposisi->tiket, null, $baris, $data['berkas'], $disposisi), 'Foto bukti sudah diganti.');
    }

    public function perbaikiTautan(Request $request, string $token, int $bukti): RedirectResponse
    {
        return $this->ubahBukti($request, $token, $bukti, ['tautan' => ['required', 'url:http,https', 'max:2048']],
            fn ($disposisi, $baris, $data) => $this->tiket->perbaikiTautan($disposisi->tiket, null, $baris, $data['tautan'], $disposisi), 'Tautan bukti sudah diperbaiki.');
    }

    private function ubahBukti(Request $request, string $token, int $bukti, array $aturan, callable $aksi, string $pesan): RedirectResponse
    {
        $disposisi = $this->disposisi->cari($token);

        if (! $disposisi) {
            return redirect("/p/{$token}");
        }

        $data = $this->validasi($request, $token, $aturan);

        try {
            $aksi($disposisi, $disposisi->bukti()->findOrFail($bukti), $data);
        } catch (DomainException|AuthorizationException $e) {
            return redirect("/p/{$token}")->withErrors(['ubah' => $e->getMessage()]);
        }

        return redirect("/p/{$token}")->with('status', $pesan.' Bila tiket dikembalikan, tekan "Kirim ulang ke pemeriksa".');
    }

    /** Setelah tiket dikembalikan, penerima mengirim ulang bukti yang sudah diperbaiki ke validator. */
    public function kirimUlang(Request $request, string $token): RedirectResponse
    {
        $disposisi = $this->disposisi->cari($token);

        if (! $disposisi) {
            return redirect("/p/{$token}");
        }

        try {
            $this->tiket->kirimUlangDariLink($disposisi->tiket, $disposisi);
        } catch (DomainException|AuthorizationException $e) {
            return redirect("/p/{$token}")->withErrors(['ubah' => $e->getMessage()]);
        }

        $this->tiket->beritahuDariLink($disposisi->tiket, 'Penanganan dari link',
            $disposisi->satuan->nama.' mengirim ulang bukti tiket '.$disposisi->tiket->nomor.' setelah dikembalikan.');

        $tiket = $disposisi->tiket->refresh();

        return redirect("/p/{$token}")->with('status', $tiket->status === StatusTiket::MenungguValidasi
            ? 'Terkirim ulang ke pemeriksa. Menunggu pemeriksaan.'
            : 'Terkirim ulang. Belum diajukan: '.($this->tiket->kurangUntukValidasi($tiket, true) ?? 'menunggu pihak lain.'));
    }

    /** Penerima link menandai sudah membalas di postingan. Tanpa berkas; tindakan dan foto dikirim sesudahnya. */
    public function balas(Request $request, string $token): RedirectResponse
    {
        $disposisi = $this->disposisi->cari($token);

        if (! $disposisi) {
            return redirect("/p/{$token}");
        }

        if ($disposisi->bukti->contains('tahap', 'respons')) {
            return redirect("/p/{$token}")->with('status', 'Balasan sudah tercatat. Lanjutkan dengan tindakan dan foto hasil penanganan.');
        }

        try {
            $this->disposisi->catatBalasan($disposisi, null, null);
        } catch (DomainException|AuthorizationException $e) {
            return redirect("/p/{$token}")->withErrors(['aksi' => $e->getMessage()]);
        }

        $this->tiket->beritahuDariLink($disposisi->tiket, 'Penanganan dari link',
            $disposisi->satuan->nama.' sudah membalas di postingan untuk tiket '.$disposisi->tiket->nomor.'.');

        return redirect("/p/{$token}")->with('status', 'Balasan dicatat. Sekarang pilih tindakan dan unggah foto hasil penanganan.');
    }

    /** Penerima link mencatat Benar atau Hoaks (dan hasil lain) sebagai bagian dari penanganannya. */
    public function hasilCek(Request $request, string $token): RedirectResponse
    {
        $disposisi = $this->disposisi->cari($token);

        if (! $disposisi) {
            return redirect("/p/{$token}");
        }

        $data = $this->validasi($request, $token, [
            'hasil' => ['required', Rule::in(array_keys(HasilCek::LABEL))],
            'alasan' => ['nullable', 'string', 'max:1000', Rule::requiredIf(in_array($request->input('hasil'), HasilCek::WAJIB_ALASAN, true))],
        ]);

        try {
            $this->tiket->catatHasilCekDariLink($disposisi->tiket, $disposisi, $data['hasil'], $data['alasan'] ?? null, null, null);
        } catch (DomainException|AuthorizationException $e) {
            return redirect("/p/{$token}")->withErrors(['hasil' => $e->getMessage()])->withInput();
        }

        $this->tiket->beritahuDariLink($disposisi->tiket, 'Hasil cek dari link',
            $disposisi->satuan->nama.' mencatat hasil cek '.HasilCek::LABEL[$data['hasil']].' untuk tiket '.$disposisi->tiket->nomor.'.');

        // Pesan mengikuti status sesudahnya: hasil cek yang belum final tidak membawa tiket ke validasi.
        $tiket = $disposisi->tiket->refresh();

        return redirect("/p/{$token}")->with('status', 'Hasil cek tercatat: '.HasilCek::LABEL[$data['hasil']].'. '.match (true) {
            $data['hasil'] === 'salah_wilayah' => 'Polda akan memindahkan link ke Polres yang benar.',
            $tiket->status === StatusTiket::MenungguValidasi => 'Tiket masuk validasi. Polda atau Mabes memeriksa dan menutupnya.',
            default => 'Belum masuk validasi: '.($this->tiket->kurangUntukValidasi($tiket, true) ?? 'menunggu pihak lain.'),
        });
    }

    /** Capture postingan sumber untuk penerima link. */
    public function capture(Request $request, string $token)
    {
        $disposisi = $this->disposisi->cari($token);
        abort_unless($disposisi, 404);

        return self::berkasCapture($disposisi->tiket);
    }

    public static function berkasCapture(Tiket $tiket)
    {
        $disk = Storage::disk(config('filesystems.default'));
        abort_unless($tiket->capture_path && $disk->exists($tiket->capture_path), 404);

        return $disk->response($tiket->capture_path, 'capture-'.$tiket->id.'.'.pathinfo($tiket->capture_path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Galat kembali ke halaman link, bukan ke URL sebelumnya: gambar capture di halaman itu ikut
     * tercatat sebagai URL sebelumnya, sehingga back() mendaratkan penerima di berkas PNG.
     */
    private function validasi(Request $request, string $token, array $aturan): array
    {
        try {
            return $request->validate($aturan);
        } catch (ValidationException $e) {
            throw $e->redirectTo("/p/{$token}");
        }
    }

    private function ringkasLink(array $hasil): array
    {
        return [
            'penerima' => $hasil['disposisi']->penerima(),
            'wa' => $hasil['disposisi']->nomorWa(),
            'url' => url('/p/'.$hasil['token']),
            'instruksi' => $hasil['disposisi']->instruksi,
            // Sesi memakai serialisasi JSON, jadi waktu disimpan sebagai teks ISO dan diurai lagi di tampilan.
            'kedaluwarsa' => $hasil['disposisi']->kedaluwarsa_pada?->toIso8601String(),
        ];
    }

    private function tiket(Request $request, int $id): Tiket
    {
        return $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();
    }

    private function kelola(Tiket $tiket, callable $aksi): RedirectResponse
    {
        $kembali = redirect("/tiket/{$tiket->id}#tk-disposisi");

        try {
            $hasil = $aksi();
        } catch (DomainException|AuthorizationException $e) {
            return $kembali->withErrors(['disposisi' => $e->getMessage()]);
        }

        // Link hanya dapat ditampilkan sekali, tepat setelah dibuat.
        return $hasil === null
            ? $kembali->with('status', 'Link dicabut.')
            : $kembali->with('status', 'Link penanganan untuk '.$hasil['disposisi']->penerima().' dibuat. Kirim lewat WhatsApp atau salin pesannya. Link bisa dibuka lagi lewat "Buka link".')->with('link_baru', $this->ringkasLink($hasil));
    }
}
