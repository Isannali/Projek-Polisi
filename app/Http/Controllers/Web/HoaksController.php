<?php

namespace App\Http\Controllers\Web;

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Enums\StatusTiket;
use App\Http\Controllers\Controller;
use App\Models\KlarifikasiHoaks;
use App\Models\KlarifikasiPublikasi;
use App\Models\Tiket;
use App\Services\Audit\AuditLogger;
use App\Services\Hoaks\FlyerHoaks;
use App\Services\Wilayah\CakupanTiket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Klarifikasi hoaks oleh Humas untuk tiket hasil cek hoax. */
class HoaksController extends Controller
{
    public function __construct(private readonly CakupanTiket $cakupan, private readonly FlyerHoaks $flyer) {}

    public function index(Request $request)
    {
        $this->pastikanHumas($request);

        $dasar = $this->cakupan->tiket($request->user())
            ->whereHas('hasilCekTerakhir', fn ($q) => $q->where('hasil', 'hoax'));
        $ada = KlarifikasiHoaks::select('tiket_id');

        // Status tak dikenal diabaikan (tampil semua). Hitungan tile = kondisi filter yang sama.
        $cari = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $status = in_array($request->query('status'), ['belum', 'ada'], true) ? $request->query('status') : null;
        $dasar->when($cari !== '', fn ($q) => $q->where(fn ($w) => $w->whereMengandung('nomor', $cari)->orWhereMengandung('ringkasan', $cari)));
        $tiket = (clone $dasar)
            ->when($status === 'belum', fn ($q) => $q->whereNotIn('id', $ada))
            ->when($status === 'ada', fn ($q) => $q->whereIn('id', $ada))
            ->with('satuanTujuan:id,nama')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('hoaks.index', [
            'status' => $status,
            'cari' => $cari,
            'jumlahTiket' => (clone $dasar)->count(),
            // Belum ada e-flyer: sekadar penyaring. E-flyer opsional, jadi tidak masuk daftar kerja dasbor.
            'jumlahBelum' => (clone $dasar)->whereNotIn('id', $ada)->count(),
            'jumlahAda' => (clone $dasar)->whereIn('id', $ada)->count(),
            'tiket' => $tiket,
            'klarifikasi' => KlarifikasiHoaks::whereIn('tiket_id', $tiket->pluck('id'))->get()->keyBy('tiket_id'),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $tiket = $this->tiketHoax($request, $id);
        $editor = $this->flyer->editor($request->user(), $tiket);
        ['klarifikasi' => $klarifikasi, 'publikasi' => $publikasi] = $editor;

        return view('hoaks.show', $editor + [
            'tiket' => $tiket,
            // Bawaan dulu sesuai urutan KANAL, lalu kanal tambahan menurut waktu dibuat.
            'kanalDaftar' => $publikasi->except(KlarifikasiPublikasi::KANAL_RESMI)->sortBy(fn ($p) => [
                ($i = array_search($p->kanal, KlarifikasiPublikasi::KANAL, true)) === false ? 1 : 0, $i === false ? 0 : $i, $p->id,
            ])->values(),
            'tahap' => $this->tahap($tiket, $klarifikasi, $publikasi),
            'mention' => $tiket->isu?->mention()->count(),
            'jangkauan' => $publikasi->sum('jangkauan'),
            'bolehTerbit' => $this->bolehTerbit($request, $tiket),
        ]);
    }

    /**
     * Enam tahap klarifikasi, diturunkan dari data yang sudah tersimpan (tanpa kolom baru). Urutannya
     * mengikuti urutan data: tiket dikirim sebelum hasil cek, dan terbit resmi baru bisa
     * setelah teks e-flyer tersimpan dan tiket divalidasi lewat bukti penanganan. Tahap dihitung berurutan, jadi tidak ada tahap selesai sesudah tahap sekarang.
     *
     * @return list<array{label: string, state: string, waktu: ?\Carbon\CarbonInterface}>
     */
    private function tahap(Tiket $tiket, KlarifikasiHoaks $klarifikasi, Collection $publikasi): array
    {
        $cek = $tiket->hasilCekTerakhir()->first();
        $kirimLog = $tiket->statusLog()->where('ke', StatusTiket::Terkirim->value)->first();
        $tayang = $publikasi->pluck('tayang_pada')->filter()->sort()->first();
        $resmi = $publikasi->get(KlarifikasiPublikasi::KANAL_RESMI)?->tayang_pada;

        $daftar = [
            ['label' => 'Deteksi data', 'selesai' => true, 'waktu' => $tiket->created_at],
            ['label' => 'Perintah ke Humas', 'selesai' => $kirimLog !== null || $tiket->pic_pengguna_id !== null, 'waktu' => $kirimLog?->waktu],
            ['label' => 'Verifikasi fakta', 'selesai' => $cek !== null, 'waktu' => $cek?->waktu],
            // E-flyer opsional: saat gilirannya, tahap ini tidak ditandai "sekarang" (dipakai bila Humas perlu).
            ['label' => 'Buat e-flyer', 'selesai' => $klarifikasi->exists, 'waktu' => $klarifikasi->created_at, 'opsional' => true],
            ['label' => 'Publikasi', 'selesai' => $tayang !== null, 'waktu' => $tayang],
            ['label' => 'Validasi & terbit resmi', 'selesai' => $resmi !== null, 'waktu' => $resmi],
        ];

        $kini = collect($daftar)->search(fn (array $t) => ! $t['selesai']);

        return collect($daftar)->map(fn (array $t, int $i) => [
            'label' => $t['label'],
            'state' => $kini === false || $i < $kini ? 'done' : ($i === $kini ? (($t['opsional'] ?? false) ? 'opsional' : 'now') : 'todo'),
            'waktu' => $t['waktu'],
        ])->all();
    }

    public function simpan(Request $request, int $id): RedirectResponse
    {
        $tiket = $this->tiketHoax($request, $id);
        $data = $this->isian($request, true);

        $baru = KlarifikasiHoaks::updateOrCreate(
            ['tiket_id' => $tiket->id],
            $data + ['status' => KlarifikasiHoaks::STATUS_DRAF, 'diubah_oleh' => $request->user()->id],
        );
        if ($baru->wasRecentlyCreated) {
            foreach (KlarifikasiPublikasi::KANAL as $kanal) {
                $baru->publikasi()->create(['kanal' => $kanal]);
            }
        }

        // Disimpan dari tab E-flyer di halaman tiket: tetap di halaman tiket.
        return redirect($request->input('kembali') === 'tiket' ? "/tiket/{$tiket->id}#tk-flyer" : "/hoaks/{$tiket->id}")
            ->with('status', 'Teks e-flyer disimpan.');
    }

    /** Pratinjau langsung: PNG dari isian formulir yang belum disimpan (POST) atau dari teks tersimpan/bawaan (GET). */
    public function pratinjau(Request $request, int $id)
    {
        $tiket = $this->tiketHoax($request, $id);
        $klarifikasi = KlarifikasiHoaks::firstWhere('tiket_id', $tiket->id) ?? $this->flyer->drafBaru($tiket);
        if ($request->isMethod('post')) {
            $klarifikasi->fill($this->isian($request, false));
        }
        $klarifikasi->judul = trim((string) $klarifikasi->judul) ?: $tiket->ringkasan;
        $klarifikasi->fakta = trim((string) $klarifikasi->fakta) ?: 'Fakta sebenarnya tampil di sini setelah ditulis.';

        return $this->flyer->respons($tiket, $klarifikasi)->header('Cache-Control', 'no-store');
    }

    /** Isian formulir e-flyer; pratinjau memakai aturan yang sama tanpa kewajiban judul dan fakta. */
    private function isian(Request $request, bool $wajib): array
    {
        $data = $request->validate([
            'judul' => [$wajib ? 'required' : 'nullable', 'string', 'max:200'],
            'fakta' => [$wajib ? 'required' : 'nullable', 'string', 'max:2000'],
            'klaim' => ['nullable', 'string', 'max:500'],
            'ajakan' => ['nullable', 'string', 'max:120'],
            'teks_flyer' => ['nullable', 'array'],
            'teks_flyer.*' => ['nullable', 'string', 'max:60'],
            'teks_flyer.stempel' => ['nullable', 'string', 'max:14'],
        ]);
        // Hanya kunci yang dikenal, nilai kosong dibuang supaya bawaan berlaku.
        $teksFlyer = array_filter(array_map(
            fn ($v) => trim((string) $v),
            array_intersect_key($data['teks_flyer'] ?? [], array_flip(['satuan', 'beredar', ...array_keys(FlyerHoaks::TEKS)])),
        ), fn ($v) => $v !== '');
        $data['teks_flyer'] = $teksFlyer ?: null;
        $data['tampil_gambar'] = $request->boolean('tampil_gambar');

        return $data;
    }

    private function pastikanHumas(Request $request): void
    {
        abort_unless($request->user()->punyaHak(Hak::HoaksKlarifikasi), 403, 'Anda tidak berwenang mengelola klarifikasi hoaks.');
    }

    private function tiketHoax(Request $request, int $id): Tiket
    {
        return $this->flyer->tiketHoax($request->user(), $id);
    }

    public function flyer(Request $request, int $id)
    {
        $tiket = $this->tiketHoax($request, $id);
        $klarifikasi = KlarifikasiHoaks::where('tiket_id', $tiket->id)->firstOrFail();

        return view('hoaks.flyer', ['tiket' => $tiket, 'klarifikasi' => $klarifikasi, 'f' => $this->flyer->data($tiket, $klarifikasi)]);
    }

    public function publikasi(Request $request, int $id): RedirectResponse
    {
        $tiket = $this->tiketHoax($request, $id);
        $klarifikasi = KlarifikasiHoaks::where('tiket_id', $tiket->id)->first();
        abort_unless($klarifikasi, 422, 'Simpan teks e-flyer dulu.');

        $data = $request->validate([
            'kanal' => ['required', 'string', 'max:30'],
            'tautan' => ['nullable', 'url', 'max:500'],
            'jangkauan' => ['nullable', 'integer', 'min:0'],
        ]);
        $kanal = trim($data['kanal']);
        if (mb_strtolower($kanal) === mb_strtolower(KlarifikasiPublikasi::KANAL_RESMI)) {
            throw ValidationException::withMessages(['kanal' => 'Nama kanal ini dipakai sistem.']);
        }
        // Samakan ejaan dengan baris yang ada, lalu dengan daftar bawaan.
        $kanal = $klarifikasi->publikasi()->pluck('kanal')->merge(KlarifikasiPublikasi::KANAL)
            ->first(fn ($k) => mb_strtolower($k) === mb_strtolower($kanal)) ?? $kanal;

        $baris = KlarifikasiPublikasi::firstOrNew(['klarifikasi_id' => $klarifikasi->id, 'kanal' => $kanal]);
        $baris->tautan = $data['tautan'] ?? null;
        $baris->jangkauan = $data['jangkauan'] ?? null;
        if ($baris->tautan !== null || $baris->jangkauan !== null) {
            $baris->tayang_pada ??= now();
        }
        $baris->save();

        return redirect("/hoaks/{$tiket->id}")->with('status', "Kanal {$kanal} dicatat.");
    }

    public function hapusPublikasi(Request $request, int $id, int $publikasiId): RedirectResponse
    {
        $tiket = $this->tiketHoax($request, $id);
        $klarifikasi = KlarifikasiHoaks::where('tiket_id', $tiket->id)->first();
        abort_unless($klarifikasi, 422, 'Simpan teks e-flyer dulu.');

        $baris = KlarifikasiPublikasi::where('klarifikasi_id', $klarifikasi->id)->whereKey($publikasiId)
            ->where('kanal', '!=', KlarifikasiPublikasi::KANAL_RESMI)->firstOrFail();
        $baris->delete();

        return redirect("/hoaks/{$tiket->id}")->with('status', "Kanal {$baris->kanal} dihapus dari daftar.");
    }

    public function terbitkan(Request $request, int $id, AuditLogger $audit): RedirectResponse
    {
        $tiket = $this->tiketHoax($request, $id);
        abort_unless($this->bolehTerbit($request, $tiket), 403);

        DB::transaction(function () use ($request, $tiket, $audit) {
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);
            abort_unless($terkini->status === StatusTiket::Tertangani && $terkini->hasilCekTerakhir?->hasil === 'hoax', 409, 'Validasi dan tutup tiket hoaks terlebih dahulu.');
            $draf = KlarifikasiHoaks::query()->where('tiket_id', $terkini->id)->lockForUpdate()->first();
            abort_unless($draf, 409, 'Simpan teks e-flyer terlebih dahulu.');
            $publikasi = $draf->publikasi()->firstOrCreate(['kanal' => KlarifikasiPublikasi::KANAL_RESMI], ['tayang_pada' => now()]);
            if ($publikasi->wasRecentlyCreated) {
                $audit->catat($request->user(), 'hoaks.terbitkan', 'tiket', $terkini->id, null, ['klarifikasi_id' => $draf->id]);
            }
        });

        return redirect("/hoaks/{$id}")->with('status', 'Klarifikasi resmi terbit.');
    }

    public function klarifikasiResmi(int $id)
    {
        $klarifikasi = KlarifikasiHoaks::query()->where('tiket_id', $id)
            ->whereHas('tiket', fn ($q) => $q->where('status', StatusTiket::Tertangani)
                ->whereHas('hasilCekTerakhir', fn ($cek) => $cek->where('hasil', 'hoax')))
            ->whereHas('publikasi', fn ($q) => $q->where('kanal', KlarifikasiPublikasi::KANAL_RESMI)->whereNotNull('tayang_pada'))
            ->firstOrFail();

        return view('hoaks.resmi', ['klarifikasi' => $klarifikasi]);
    }

    private function bolehTerbit(Request $request, Tiket $tiket): bool
    {
        $path = $tiket->satuanTujuan()->value('path');

        return $request->user()->perananAktif()->contains(fn ($item) => in_array(Hak::HoaksKlarifikasi->value, $item->hak, true)
            && (($item->cakupan->jenis === 'mabes' && in_array($item->peran, [PeranKode::SuperAdmin, PeranKode::CommandCenter], true))
                || ($item->cakupan->jenis === 'polda' && str_starts_with($path, $item->cakupan->path))));
    }

    public function flyerPng(Request $request, int $id)
    {
        return $this->flyer->respons($this->tiketHoax($request, $id));
    }
}
