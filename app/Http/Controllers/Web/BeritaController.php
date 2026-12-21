<?php

namespace App\Http\Controllers\Web;

use App\Enums\Hak;
use App\Http\Controllers\Controller;
use App\Models\Berita;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Berita kegiatan: halaman publik /kegiatan/{slug} dan foto, serta kelola oleh Super Admin.
 * Berita tidak dihapus; disembunyikan lewat `tampil`.
 */
class BeritaController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function kegiatan(string $slug)
    {
        $berita = Berita::tampil()->where('slug', $slug)->firstOrFail();

        return view('kegiatan', ['berita' => $berita]);
    }

    /** Foto berita publik. Hanya untuk berita yang tampil. */
    public function foto(int $id)
    {
        $berita = Berita::tampil()->whereKey($id)->firstOrFail();
        abort_unless(Storage::disk(config('filesystems.default'))->exists($berita->foto_path), 404);

        return Storage::disk(config('filesystems.default'))->response($berita->foto_path, null, [
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function index(Request $request)
    {
        $this->pastikanSuperAdmin($request);

        return view('admin.berita', [
            'berita' => Berita::orderBy('urutan')->orderBy('id')->get(),
        ]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $this->pastikanSuperAdmin($request);
        $data = $request->validate($this->aturan(wajibFoto: true));

        $berita = Berita::create([
            'slug' => $this->slugUnik($data['judul']),
            'judul' => $data['judul'],
            'ringkasan' => $data['ringkasan'],
            'tanggal' => $data['tanggal'] ?? null,
            'sumber' => $data['sumber'] ?? null,
            'isi' => $data['isi'] ?? null,
            'urutan' => $data['urutan'],
            'tampil' => $request->boolean('tampil'),
            'foto_path' => $request->file('foto')->store('berita', config('filesystems.default')),
            'diubah_oleh' => $request->user()->id,
        ]);

        $this->audit->catat($request->user(), 'berita.simpan', 'berita', $berita->id, null, ['judul' => $berita->judul]);

        return redirect('/admin/berita')->with('ok', 'Berita disimpan.');
    }

    public function ubah(Request $request, int $id)
    {
        $this->pastikanSuperAdmin($request);

        return view('admin.berita-ubah', ['berita' => Berita::whereKey($id)->firstOrFail()]);
    }

    public function perbarui(Request $request, int $id): RedirectResponse
    {
        $this->pastikanSuperAdmin($request);
        $berita = Berita::whereKey($id)->firstOrFail();
        $data = $request->validate($this->aturan(wajibFoto: false));
        $sebelum = $berita->only(['judul', 'ringkasan', 'tanggal', 'sumber', 'urutan', 'tampil']);

        $berita->fill([
            'judul' => $data['judul'],
            'ringkasan' => $data['ringkasan'],
            'tanggal' => $data['tanggal'] ?? null,
            'sumber' => $data['sumber'] ?? null,
            'isi' => $data['isi'] ?? null,
            'urutan' => $data['urutan'],
            'tampil' => $request->boolean('tampil'),
            'diubah_oleh' => $request->user()->id,
        ]);

        $lama = null;

        if ($request->hasFile('foto')) {
            $lama = $berita->foto_path;
            $berita->foto_path = $request->file('foto')->store('berita', config('filesystems.default'));
        }

        $berita->save();

        if ($lama) {
            Storage::disk(config('filesystems.default'))->delete($lama);
        }

        $this->audit->catat($request->user(), 'berita.ubah', 'berita', $berita->id, $sebelum, $berita->only(['judul', 'ringkasan', 'tanggal', 'sumber', 'urutan', 'tampil']));

        return redirect('/admin/berita')->with('ok', 'Berita diperbarui.');
    }

    public function tampil(Request $request, int $id): RedirectResponse
    {
        $this->pastikanSuperAdmin($request);
        $berita = Berita::whereKey($id)->firstOrFail();
        $berita->update(['tampil' => ! $berita->tampil, 'diubah_oleh' => $request->user()->id]);

        $this->audit->catat($request->user(), 'berita.tampil', 'berita', $berita->id, null, ['tampil' => $berita->tampil]);

        return redirect('/admin/berita')->with('ok', $berita->tampil ? 'Berita ditampilkan.' : 'Berita disembunyikan.');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function aturan(bool $wajibFoto): array
    {
        return [
            'judul' => ['required', 'string', 'max:150'],
            'ringkasan' => ['required', 'string', 'max:255'],
            'tanggal' => ['nullable', 'date'],
            'sumber' => ['nullable', 'string', 'max:150'],
            'isi' => ['nullable', 'string', 'max:10000'],
            'urutan' => ['required', 'integer', 'min:0', 'max:999'],
            'tampil' => ['sometimes', 'boolean'],
            'foto' => [$wajibFoto ? 'required' : 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }

    private function slugUnik(string $judul): string
    {
        $dasar = Str::slug($judul) ?: 'berita';
        $slug = $dasar;

        while (Berita::where('slug', $slug)->exists()) {
            $slug = $dasar.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }

    private function pastikanSuperAdmin(Request $request): void
    {
        abort_unless($request->user()?->punyaHak(Hak::AdminBerita), 403, 'Peran Anda tidak punya hak mengelola berita.');
    }
}
