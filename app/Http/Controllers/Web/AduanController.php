<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Aduan;
use App\Models\Satuan;
use App\Services\Aduan\AduanService;
use App\Services\Audit\AuditLogger;
use App\Services\Tiket\TiketService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AduanController extends Controller
{
    private const KANAL = ['web' => 'Web', 'whatsapp' => 'WhatsApp', 'telepon' => 'Telepon', 'surat' => 'Surat', 'lainnya' => 'Lainnya'];

    private const TAB = ['belum_lengkap' => 'Belum lengkap', 'lengkap' => 'Siap diproses', 'menjadi_tiket' => 'Jadi tiket', 'ditolak' => 'Ditolak'];

    public function __construct(private readonly AduanService $layanan, private readonly AuditLogger $audit) {}

    public function index(Request $request)
    {
        $cari = mb_substr(trim($request->teks('q')), 0, 120);
        $kanal = \App\Support\Pilihan::daftar($request->query('kanal'), array_keys(self::KANAL));
        $urut = $request->query('urut') === 'terlama' ? 'terlama' : 'terbaru';
        // Cari dan kanal ikut menyaring hitungan tab supaya angka tab sama dengan isi daftarnya.
        $antrean = $this->layanan->antrean($request->user())
            ->when($cari !== '', fn ($q) => $q->where(fn ($w) => $w->whereMengandung('kode', $cari)->orWhereMengandung('isi', $cari)
                ->orWhereMengandung('lokasi_teks', $cari)->orWhereMengandung('nama_pelapor', $cari)))
            ->when($kanal, fn ($q) => $q->whereIn('kanal', $kanal));
        $wilayah = $this->layanan->wilayah($request->user());
        $jumlah = (clone $antrean)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $tab = array_key_exists($request->teks('status'), self::TAB) ? $request->query('status') : 'belum_lengkap';
        // Tanpa pilihan tab dan antrean "Belum lengkap" kosong: buka tab pertama yang berisi.
        if (! array_key_exists($request->teks('status'), self::TAB) && ! ($jumlah['belum_lengkap'] ?? 0)) {
            $tab = collect(array_keys(self::TAB))->first(fn ($kode) => ($jumlah[$kode] ?? 0) > 0) ?? $tab;
        }
        $tabLain = collect(array_keys(self::TAB))->first(fn ($kode) => $kode !== $tab && ($jumlah[$kode] ?? 0) > 0);
        $daftar = (clone $antrean)->with('wilayah:id,nama')->where('status', $tab)->orderBy('id', $urut === 'terlama' ? 'asc' : 'desc')->paginate(15)->withQueryString();
        $terpilih = $request->integer('id')
            ? (clone $antrean)->with(['wilayah', 'tiket:id,nomor'])->findOrFail($request->integer('id'))
            : $daftar->first();

        if ($terpilih) {
            // Kontak pelapor sensitif: setiap kali ditampilkan, tercatat di catatan riwayat.
            if (filled($terpilih->kontak)) {
                $this->audit->catat($request->user(), 'aduan.lihat_kontak', 'aduan', $terpilih->id);
            }
            $terpilih->load('wilayah');
        }

        return view('aduan.index', [
            'tab' => $tab,
            'saring' => ['q' => $cari !== '' ? $cari : null, 'kanal' => \App\Support\Pilihan::teks($kanal), 'urut' => $urut === 'terlama' ? 'terlama' : null],
            'kanal' => self::KANAL,
            'tabs' => self::TAB,
            'tabLain' => $tabLain,
            'jumlah' => $jumlah,
            'daftar' => $daftar,
            'terpilih' => $terpilih,
            'bolehTiket' => $request->user()->punyaHak(\App\Enums\Hak::AduanDistribusi),
            // Nomor tiket hanya ditautkan bila halaman tiketnya bisa dibuka peran ini.
            'bolehBukaTiket' => $terpilih?->tiket_id !== null && app(\App\Services\Wilayah\CakupanTiket::class)->tiket($request->user())->whereKey($terpilih->tiket_id)->exists(),
            'polres' => (clone $wilayah)->whereIn('jenis', TiketService::JENIS_POLRES)
                ->whereHas('induk', fn ($induk) => $induk->where('jenis', 'polda')->where('aktif', true)
                    ->when($terpilih?->wilayah?->path, fn ($q, $path) => $q->whereIn('id', explode('/', trim($path, '/')))))
                ->orderBy('nama')->get(['id', 'nama']),
            'wilayah' => $wilayah->whereIn('jenis', ['polda', ...TiketService::JENIS_POLRES])->orderBy('nama')->get(['id', 'nama']),
        ]);
    }

    /** Mencatat aduan yang diterima petugas lewat telepon, surat, atau WhatsApp. */
    public function simpan(Request $request): RedirectResponse
    {
        $pengguna = $request->user();
        $wilayah = $this->layanan->wilayah($pengguna);
        $nasional = (clone $wilayah)->where('jenis', 'mabes')->exists();
        $data = $request->validate([
            'kanal' => ['required', Rule::in(['telepon', 'surat', 'whatsapp', 'lainnya'])],
            'isi' => ['required', 'string', 'min:10', 'max:5000'],
            'nama_pelapor' => ['nullable', 'string', 'max:255'],
            'kontak' => ['nullable', 'string', 'max:255'],
            'lokasi_teks' => ['nullable', 'string', 'max:255'],
            // Petugas Polda hanya melihat aduan di wilayahnya, jadi wilayah wajib agar aduan tidak hilang dari antrean.
            'satuan_wilayah_id' => [$nasional ? 'nullable' : 'required', 'integer', Rule::in((clone $wilayah)->pluck('id')->all())],
        ], [], ['isi' => 'isi aduan', 'satuan_wilayah_id' => 'wilayah satuan']);

        [$aduan] = $this->layanan->terima(array_filter($data, fn ($nilai) => $nilai !== null && $nilai !== ''), null, $pengguna);

        return redirect("/aduan?status={$aduan->status}&id={$aduan->id}")->with('status', "Aduan {$aduan->kode} dicatat.");
    }

    public function lengkapi(Request $request, int $id): RedirectResponse
    {
        // Isi yang dikirim (form selalu mengirimnya) harus berisi seperti saat mencatat; isi kosong tidak lagi diabaikan diam-diam.
        $data = $request->validate([
            'isi' => ['sometimes', 'required', 'string', 'min:10', 'max:5000'],
            'lokasi_teks' => ['nullable', 'string', 'max:255'],
            'satuan_wilayah_id' => ['nullable', 'integer', Rule::exists('satuan', 'id')],
        ], [], ['isi' => 'isi aduan', 'satuan_wilayah_id' => 'wilayah satuan']);

        return $this->jalankan($request, $id, fn (Aduan $aduan) => $this->layanan->lengkapi($aduan, $request->user(), $data),
            fn (Aduan $aduan) => $aduan->kurang() === [] ? 'Aduan lengkap dan siap diproses.'
                : 'Aduan disimpan, tetapi masih kurang: '.implode(' dan ', array_map(fn ($k) => $k === 'isi' ? 'isi aduan (minimal 30 karakter)' : 'lokasi', $aduan->kurang())).'.');
    }

    public function tiket(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'polda_id' => ['required_without:polres_id', 'prohibits:polres_id', 'integer', Rule::exists('satuan', 'id')],
            'polres_id' => ['required_without:polda_id', 'prohibits:polda_id', 'integer', Rule::exists('satuan', 'id')],
            'tingkat_urgensi' => ['required', Rule::in(['rendah', 'sedang', 'tinggi', 'kritis'])],
        ], [
            // Form hanya punya pilihan Polres; polda_id tetap diterima untuk alur lama tanpa memunculkan namanya.
            'polres_id.required_without' => 'Pilih Polres tujuan.',
            'polda_id.required_without' => 'Pilih Polres tujuan.',
        ], ['polres_id' => 'Polres tujuan', 'polda_id' => 'Polda tujuan', 'tingkat_urgensi' => 'tingkat urgensi']);

        $langsung = isset($data['polres_id']);

        return $this->jalankan($request, $id, fn (Aduan $aduan) => $this->layanan->jadikanTiket(
            $aduan, $request->user(), Satuan::findOrFail($data['polres_id'] ?? $data['polda_id']), $data['tingkat_urgensi'], $langsung,
        ), $langsung ? 'Tiket dibuat dan dikirim ke Polres.' : 'Tiket dibuat dan dikirim ke Polda.');
    }

    public function tolak(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:1000']]);

        return $this->jalankan($request, $id, fn (Aduan $aduan) => $this->layanan->tolak($aduan, $request->user(), $data['alasan']), 'Aduan ditolak.');
    }

    /** @param  string|\Closure(Aduan): string  $pesan */
    private function jalankan(Request $request, int $id, callable $aksi, string|\Closure $pesan): RedirectResponse
    {
        $aduan = $this->layanan->antrean($request->user())->findOrFail($id);

        try {
            $aksi($aduan);
        } catch (AuthorizationException|DomainException $e) {
            return redirect("/aduan?id={$id}&status={$aduan->status}")->withErrors(['aksi' => $e->getMessage()]);
        }

        $aduan->refresh();

        return redirect("/aduan?id={$id}&status=".$aduan->status)->with('status', $pesan instanceof \Closure ? $pesan($aduan) : $pesan);
    }
}
