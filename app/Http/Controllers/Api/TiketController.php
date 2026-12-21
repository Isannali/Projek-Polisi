<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusTiket;
use App\Http\Controllers\Controller;
use App\Models\HasilCek;
use App\Models\Pengguna;
use App\Models\Satuan;
use App\Models\Tiket;
use App\Services\Tiket\TiketService;
use App\Services\Wilayah\CakupanTiket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class TiketController extends Controller
{
    public function __construct(
        private readonly CakupanTiket $cakupan,
        private readonly TiketService $tiket,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = $this->cakupan->tiket($request->user())->with('satuanTujuan:id,nama,kode');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->latest('id')->paginate(20));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $tiket = $this->temukan($request, $id)->load(['satuanTujuan:id,nama,kode,jenis', 'statusLog', 'komentar', 'bukti', 'hasilCek', 'isu.sumber']);

        return response()->json(array_merge($tiket->toArray(), [
            // Hak pemanggil terhadap tiket ini; aplikasi memakainya untuk menampilkan tombol.
            'hak' => $this->tiket->hakUntuk($request->user(), $tiket),
            'jenis_tindakan' => config('ews.jenis_tindakan'),
        ]));
    }

    /**
     * Berkas foto atau video bukti untuk APK. Tiket di luar cakupan dijawab 404.
     */
    public function unduhBukti(Request $request, int $id, int $bukti)
    {
        $tiket = $this->temukan($request, $id);
        $berkas = $tiket->bukti()->whereKey($bukti)->whereNotNull('berkas_path')->firstOrFail();

        abort_unless(Storage::disk(config('filesystems.default'))->exists($berkas->berkas_path), 404);

        // Dokumen selalu diunduh, tidak ditampilkan di asal situs ini.
        return Storage::disk(config('filesystems.default'))->response($berkas->berkas_path, 'bukti-'.$berkas->id.'.'.pathinfo($berkas->berkas_path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ], $berkas->jenis === 'dokumen' ? 'attachment' : 'inline');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'isu_id' => ['nullable', 'integer', 'exists:isu,id'],
            'satuan_tujuan_id' => ['required', 'integer', 'exists:satuan,id'],
            'ringkasan' => ['required', 'string', 'max:255'],
            'tingkat_urgensi' => ['required', Rule::in(['rendah', 'sedang', 'tinggi', 'kritis'])],
            'wilayah_teks' => ['nullable', 'string', 'max:255'],
            'rekomendasi_awal' => ['nullable', 'string'],
        ]);

        $tiket = $this->tiket->buat($request->user(), $data);

        return response()->json($tiket, 201);
    }

    public function status(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'ke' => ['required', Rule::enum(StatusTiket::class)],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'induk_id' => ['nullable', 'integer'],
        ]);

        // Tiket induk harus berada dalam cakupan pengguna.
        $indukId = isset($data['induk_id']) ? $this->temukan($request, (int) $data['induk_id'])->id : null;

        $tiket = $this->tiket->ubahStatus(
            $this->temukan($request, $id),
            $request->user(),
            StatusTiket::from($data['ke']),
            $data['catatan'] ?? null,
            $indukId,
        );

        return response()->json($tiket);
    }

    public function teruskanPolres(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'satuan_id' => ['required', 'integer', 'exists:satuan,id'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json($this->tiket->teruskanKePolres(
            $this->temukan($request, $id), $request->user(), Satuan::findOrFail($data['satuan_id']), $data['catatan'] ?? null,
        ));
    }

    public function kembalikanKePolda(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:1000']]);

        return response()->json($this->tiket->kembalikanKePolda($this->temukan($request, $id), $request->user(), $data['alasan']));
    }

    public function kolaborasiMedia(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['aktif' => ['required', 'boolean']]);

        $tiket = $this->tiket->tandaiKolaborasiMedia($this->temukan($request, $id), $request->user(), $data['aktif']);

        return response()->json($tiket);
    }

    public function komentar(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['isi' => ['required', 'string', 'max:5000']]);

        $komentar = $this->tiket->komentar($this->temukan($request, $id), $request->user(), $data['isi']);

        return response()->json($komentar, 201);
    }

    public function bukti(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(TiketService::aturanBukti() + [
            'jenis' => ['required', Rule::in(['foto', 'dokumen', 'tautan'])],
        ]);
        $tiket = $this->temukan($request, $id);
        $tahap = $data['tahap'] ?? 'respons';
        $rincian = ['tindakan' => $data['tindakan'] ?? null, 'tautan' => $data['tautan'] ?? null];
        $bukti = isset($data['berkas'])
            ? $this->tiket->unggahBerkas($tiket, $request->user(), $data['berkas'], $tahap, $rincian)
            : $this->tiket->tambahBukti($tiket, $request->user(), 'tautan', $data['tautan'], tahap: $tahap);

        return response()->json($bukti, 201);
    }

    /**
     * Unggah foto atau video dari kamera Android (PRD 11.2 poin 5). Berkas disimpan di disk privat
     * dengan nama acak dan hash SHA-256. Batas 4 MB.
     */
    public function buktiBerkas(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(array_replace(TiketService::aturanBukti(), [
            'berkas' => ['required', ...TiketService::ATURAN_BERKAS],
            'jenis' => ['required', Rule::in(['foto', 'dokumen'])],
        ]));

        $bukti = $this->tiket->unggahBerkas($this->temukan($request, $id), $request->user(), $data['berkas'], $data['tahap'] ?? 'respons',
            ['tindakan' => $data['tindakan'] ?? null, 'tautan' => $data['tautan'] ?? null]);

        return response()->json($bukti, 201);
    }

    public function hasilCek(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'hasil' => ['required', Rule::in(array_keys(HasilCek::LABEL))],
            'alasan' => ['nullable', 'string', 'max:1000', Rule::requiredIf(in_array($request->input('hasil'), HasilCek::WAJIB_ALASAN, true))],
        ]);

        $hasil = $this->tiket->catatHasilCek($this->temukan($request, $id), $request->user(), $data['hasil'], $data['alasan'] ?? null);

        return response()->json($hasil, 201);
    }

    /**
     * Tiket di luar cakupan dianggap tidak ada (404), supaya keberadaannya tidak bocor.
     */
    private function temukan(Request $request, int $id): Tiket
    {
        /** @var Pengguna $pengguna */
        $pengguna = $request->user();

        return $this->cakupan->tiket($pengguna)->whereKey($id)->firstOrFail();
    }
}
