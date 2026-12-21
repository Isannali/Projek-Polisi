<?php

namespace App\Http\Controllers\Web;

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Http\Controllers\Controller;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\Satuan;
use App\Services\Akses\HakAksesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** Halaman Hak Akses (hanya Super Admin; layanan memeriksa ulang). */
class HakAksesController extends Controller
{
    public function __construct(private readonly HakAksesService $hakAkses) {}

    public function index(Request $request)
    {
        $this->pastikanSuperAdmin($request);

        return view('admin.hak-akses', [
            'peran' => Peran::tampil(),
            'grup' => collect(Hak::cases())->groupBy(fn (Hak $hak) => $hak->grup()),
            'dasar' => array_filter(PeranKode::cases(), fn (PeranKode $p) => $p !== PeranKode::SuperAdmin),
        ]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $this->pastikanSuperAdmin($request);
        $data = $request->validate([
            // Daftar peran yang tampil di formulir; peran tanpa centang tetap ikut disimpan.
            'peran' => ['required', 'array'],
            'peran.*' => ['integer', 'exists:peran,id'],
            'hak' => ['nullable', 'array'],
            'hak.*.*' => [Rule::enum(Hak::class)],
        ]);

        $pilihan = [];
        foreach ($data['peran'] as $id) {
            $pilihan[$id] = $data['hak'][$id] ?? [];
        }

        $this->hakAkses->simpanPeran($request->user(), $pilihan);

        return redirect('/admin/hak-akses')->with('status', 'Hak akses disimpan.');
    }

    public function kembalikanSemua(Request $request): RedirectResponse
    {
        $this->hakAkses->kembalikanPeran($request->user());

        return redirect('/admin/hak-akses')->with('status', 'Semua peran kembali ke hak bawaan.');
    }

    public function kembalikanPeran(Request $request, int $id): RedirectResponse
    {
        $peran = Peran::findOrFail($id);
        $this->hakAkses->kembalikanPeran($request->user(), $peran);

        return redirect('/admin/hak-akses')->with('status', 'Hak '.$peran->nama.' kembali ke bawaan.');
    }

    public function tambahPeran(Request $request): RedirectResponse
    {
        $this->pastikanSuperAdmin($request);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:60', 'unique:peran,nama'],
            'dasar' => ['required', Rule::enum(PeranKode::class)],
        ]);

        $peran = $this->hakAkses->tambahPeran($request->user(), $data['nama'], PeranKode::from($data['dasar']));

        return redirect('/admin/hak-akses')->with('status', 'Peran '.$peran->kode.' '.$peran->nama.' ditambahkan.');
    }

    public function hapusPeran(Request $request, int $id): RedirectResponse
    {
        $this->hakAkses->hapusPeran($request->user(), Peran::findOrFail($id));

        return redirect('/admin/hak-akses')->with('status', 'Peran dihapus.');
    }

    public function akun(Request $request, int $id)
    {
        $this->pastikanSuperAdmin($request);
        $target = Pengguna::with(['satuan', 'penugasanPeran.peran', 'penugasanPeran.cakupan'])->findOrFail($id);
        $peranan = $target->semuaPeranan();

        return view('admin.hak-akses-akun', [
            'target' => $target,
            'penugasan' => $target->penugasanPeran,
            'peran' => Peran::bisaDitugaskan(),
            'satuan' => Satuan::where('aktif', true)->whereNotIn('jenis', \App\Services\Tiket\TiketService::JENIS_POLRES)->orderBy('path')->get(['id', 'nama', 'jenis', 'path', 'kode']),
            'kataSandiBaru' => session('kata_sandi_baru'),
            'peranan' => $peranan,
            'superAdmin' => $peranan->contains(fn ($item) => $item->peran === PeranKode::SuperAdmin),
            'khusus' => $target->hakKhusus(),
            // Hak dari peran saja, tanpa pengecualian akun, sebagai keterangan pilihan "Ikut peran".
            'dariPeran' => array_values(array_diff(
                $target->penugasanAktif()->toBase()->flatMap(fn ($tugas) => $tugas->peran->daftarHak())->unique()->all(),
                [Hak::PengambilanManual->value], // Scrap Now tidak ikut peran: hanya Super Admin/Owner atau izin per akun.
            )),
            'grup' => collect(Hak::cases())->groupBy(fn (Hak $hak) => $hak->grup()),
        ]);
    }

    public function simpanAkun(Request $request, int $id): RedirectResponse
    {
        $this->pastikanSuperAdmin($request);
        $target = Pengguna::findOrFail($id);
        // Tombol "Kembalikan" mengirim formulir tanpa pilihan, jadi semua pengecualian terhapus.
        $pilihan = $request->boolean('kembalikan') ? [] : (array) $request->input('hak', []);
        $this->hakAkses->simpanAkun($request->user(), $target, array_filter($pilihan, 'is_string'));

        return redirect(url()->query('/admin/hak-akses/akun/'.$id, Arr::only($request->query(), ['cari', 'satuan_id', 'status', 'page'])))
            ->with('status', 'Hak akses akun disimpan.');
    }

    private function pastikanSuperAdmin(Request $request): void
    {
        abort_unless($request->user()->punyaPeran(PeranKode::SuperAdmin), 403, 'Hanya Super Admin yang boleh melakukan ini.');
    }
}
