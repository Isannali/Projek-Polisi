<?php

namespace App\Http\Controllers\Web;

use App\Enums\Hak;
use App\Enums\LevelIsu;
use App\Enums\PeranKode;
use App\Enums\Platform;
use App\Http\Controllers\Controller;
use App\Models\KataKunci;
use App\Models\PengambilanLog;
use App\Models\SumberKonten;
use App\Services\Audit\AuditLogger;
use App\Services\Ingesti\AmbilCepat;
use App\Services\Ingesti\KendaliPengambilan;
use App\Console\Commands\IngestKontenCommand;
use App\Services\Ingesti\PenarikanSegera;
use App\Services\Ingesti\StatusPengambilan;
use App\Support\Zona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Ambil data sekarang berbatas waktu (ambil cepat): mulai, pantau, dan berhenti. Hanya Super Admin dan Owner. */
class AmbilCepatController extends Controller
{
    public function __construct(private readonly AmbilCepat $cepat) {}

    public function mulai(Request $request, PenarikanSegera $penarikan, KendaliPengambilan $kendali, AuditLogger $audit): JsonResponse
    {
        $this->pastikanBoleh($request);
        $menit = (int) $request->validate(
            ['menit' => ['required', 'integer', Rule::in(AmbilCepat::MENIT)]],
            ['menit.*' => 'Pilih lama pengambilan 5, 10, atau 15 menit.'],
        )['menit'];
        // Specific berbatas waktu: frasa yang diketik dicari berulang sampai waktu habis. Hanya Super Admin dan Owner, sama seperti Scrap now Specific.
        $khusus = null;
        // Tautan selalu sekali ambil (MenuController::scrapNow); di sini jangan diam-diam menjadi General.
        abort_if($request->input('jenis') === 'tautan', 422, 'Ambil dari tautan selalu sekali ambil.');
        if ($request->input('jenis') === 'specific') {
            abort_unless($request->user()->punyaPeran(PeranKode::SuperAdmin), 403, 'Ambil data Specific hanya untuk Super Admin dan Owner.');
            $khusus = KataKunci::frasaKhusus($request->input('kata'), $request->user()->id)
                ?? throw \Illuminate\Validation\ValidationException::withMessages(['kata' => 'Isi konten yang dicari, 3 sampai 80 huruf.']);
        }

        if (config('ews.sumber.driver') === 'apify' && ! $penarikan->langsung()) {
            return response()->json(['pesan' => 'Ambil data sekarang belum tersedia di server ini.'], 409);
        }
        if ($penarikan->sisaHariIni() === 0) {
            return response()->json(['pesan' => PenarikanSegera::pesanHabis()], 409);
        }
        if ($kendali->dijedaSampai()) {
            return response()->json(['pesan' => 'Pengambilan data sedang dijeda.'], 409);
        }
        $sesi = $this->cepat->mulai($menit, (int) $request->user()->id, $khusus?->id);
        if ($sesi === null) {
            return response()->json(['pesan' => 'Pengambilan data historis sedang berjalan. Ambil data sekarang bisa dipakai setelah selesai.'], 409);
        }
        $audit->catat($request->user(), 'ingest.cepat.mulai', 'pengaturan', null, null, array_filter(['menit' => $menit, 'kata' => $khusus?->kata]));

        // Sama dengan Scrap Now: berjalan di proses permintaan ini setelah respons terkirim.
        app()->terminating(fn () => $penarikan->jalankanCepat($sesi['id']));
        $respons = $this->jawab($request);
        // Panjang isi pasti agar browser menutup permintaan sekarang, bukan setelah pengambilan selesai.
        $respons->headers->set('Content-Length', (string) strlen((string) $respons->getContent()));

        return $respons;
    }

    public function status(Request $request): JsonResponse
    {
        $this->pastikanBoleh($request);

        return $this->jawab($request);
    }

    public function berhenti(Request $request, AuditLogger $audit): JsonResponse
    {
        $this->pastikanBoleh($request);
        if (! $this->cepat->aktif()) {
            return response()->json(['pesan' => 'Tidak ada pengambilan yang sedang berjalan.'], 409);
        }
        $this->cepat->berhenti($this->cepat->sesi()['id']);
        $audit->catat($request->user(), 'ingest.cepat.berhenti', 'pengaturan', null);

        return $this->jawab($request);
    }

    private function pastikanBoleh(Request $request): void
    {
        abort_unless($request->user()->punyaHak(\App\Enums\Hak::PengambilanManual), 403, 'Peran Anda tidak boleh menjalankan Ambil data sekarang.');
    }

    /** Status sesi terakhir beserta postingan yang dibuatnya; 'tidak_ada' bila belum pernah atau sudah lama lewat. */
    private function jawab(Request $request): JsonResponse
    {
        $sesi = $this->cepat->sesi();
        // Sekali ambil (satu putaran) menunggu atau berjalan: kotak yang sama menampilkan kemajuannya. Putaran tidak punya
        // batas waktu, jadi "batas" di sini perkiraan dari lama siklus terakhir, dan postingannya dihitung sejak tombol ditekan.
        $penarikan = app(PenarikanSegera::class);
        $putaran = ! $this->cepat->aktif() && $penarikan->manual() ? app(StatusPengambilan::class)->berjalan() : null;
        $permintaan = Cache::get(IngestKontenCommand::KUNCI_MANUAL_DIMINTA);
        $log = null;
        if ($putaran) {
            $diminta = Carbon::parse($permintaan['waktu'] ?? $putaran['mulai'] ?? now());
            $sesi = ['id' => '', 'status' => 'berjalan', 'menit' => null, 'pesan' => null, 'mulai' => $diminta->toIso8601String(),
                'batas' => ($putaran['mulai'] ?? $diminta)->copy()->addSeconds($putaran['perkiraan_detik'])->toIso8601String()];
        } elseif (! $this->cepat->aktif() && ! empty($permintaan['waktu']) && ! $penarikan->digantikan()) {
            // Sekali ambil terakhir sudah berakhir dan lebih baru dari sesi ambil cepat: hasilnya tinggal di kotak ini. "mulai" sama
            // dengan saat berjalan supaya Tutup tetap berlaku; log dan batas postingannya sama dengan laporan Scrap now (statusScrapNow).
            $diminta = Carbon::parse($permintaan['waktu']);
            $log = PengambilanLog::where('pemicu', 'manual')->where('mulai', '>=', $diminta)->latest('mulai')->first();
            $tuntas = $log && $log->status !== 'berjalan';
            $sumber = collect($log?->per_platform ?? []);
            $gagal = $sumber->filter(fn ($p) => (int) ($p['gagal'] ?? 0) > 0)->keys()->map(fn ($kode) => Platform::label($kode));
            $galat = $log?->galat ?: $sumber->pluck('galat')->filter()->first();
            $sesi = ['id' => '', 'status' => $tuntas && ! in_array($log->status, ['gagal', 'terputus'], true) ? 'selesai' : 'gagal', 'menit' => null,
                // Tanpa log, atau lognya tertinggal "berjalan": siklusnya tidak pernah selesai (dilewati, dijeda, atau prosesnya mati).
                'pesan' => ! $tuntas ? 'Pengambilan tidak selesai. Lihat log pengambilan, lalu coba lagi.'
                    : (collect([$gagal->isNotEmpty() ? 'Sumber gagal: '.$gagal->implode(', ') : null, $galat ? Str::limit($galat, 120) : null])->filter()->implode('. ') ?: null),
                'mulai' => $diminta->toIso8601String(), 'batas' => ($log?->selesai ?? $log?->mulai ?? $diminta)->toIso8601String()];
        }
        $sekali = $sesi !== null && $sesi['id'] === '';
        if ($sesi === null) {
            return response()->json(['status' => 'tidak_ada', 'mulai' => null, 'batas' => null, 'menit' => null, 'sisa_detik' => 0,
                'jumlah' => 0, 'per_platform' => [], 'per_level' => [], 'jumlah_level_semua' => 0, 'jumlah_platform_semua' => 0, 'terbaru' => [], 'total_tersaring' => 0, 'ada_lagi' => false, 'pesan' => null, 'platform' => null, 'level' => null]);
        }

        $sisa = max(0, (int) now()->diffInSeconds(Carbon::parse($sesi['batas']), false));
        $status = $sesi['status'];
        // Waktu habis atau diminta berhenti, tetapi prosesnya masih menyimpan hasil.
        if (! $sekali && $status === 'berjalan' && ($sisa === 0 || $this->cepat->dimintaBerhenti($sesi['id']))) {
            $status = 'memproses';
        }
        // Chip platform: semua platform kecuali grup Facebook, yang dihitung bersama Facebook.
        $kodeChip = array_values(array_diff(Platform::kodeUrut(), ['facebook_group']));
        $platform = in_array($request->query('platform'), $kodeChip, true) ? $request->query('platform') : null;
        $level = LevelIsu::tryFrom((string) $request->query('level'));
        $urut = $request->query('urut') === 'terlama' ? 'asc' : 'desc';
        $batas = max(10, min(1000, (int) $request->query('batas', 10)));
        // Sekali ambil: semua postingan sejak tombol ditekan kecuali hasil ambil cepat, yang punya sesi dan labelnya sendiri;
        // setelah log ditutup, yang masuk belakangan milik pengambilan berikutnya.
        // Ambil cepat Specific menyimpan frasanya di sesi.
        $idKata = $sekali ? ($permintaan['kata_kunci_id'] ?? null) : ($sesi['kata_kunci_id'] ?? null);
        $kata = $idKata ? KataKunci::find($idKata) : null;
        // Specific (frasa diketik): hanya postingan frasa itu, bukan yang kebetulan masuk dari pengambilan lain pada waktu yang sama.
        $mention = $kata?->kelompok === 'Sistem' && $kata->kata === config('ews.mention.kata');
        // Mention base disaring sama seperti Specific: hanya postingan yang isunya berkata kunci mention.
        $khusus = $kata?->kelompok === 'khusus' || $mention ? $kata : null;
        // Setelah selesai, hasil Specific dibaca dari daftar yang dicatat siklusnya: postingan yang sudah tersimpan sebelumnya
        // (mis. terambil jadwal per jam) tetap terhitung. Selama masih berjalan daftar itu belum ada, jadi dipakai jendela waktu.
        $cocok = $khusus ? Cache::get(IngestKontenCommand::KUNCI_MANUAL_HASIL) : null;
        $idCocok = $khusus && ($cocok['kata_kunci_id'] ?? null) === $khusus->id ? $cocok['sumber_id'] : null;
        $dasar = fn () => $idCocok !== null ? SumberKonten::query()->whereIn('id', $idCocok) : SumberKonten::query()->where(fn ($q) => $sekali ? $q->whereNull('asal')->orWhere('asal', '!=', 'cepat') : $q->where('asal', 'cepat'))
            ->where('created_at', '>=', Carbon::parse($sesi['mulai']))
            ->when($log?->selesai, fn ($q, $selesai) => $q->where('created_at', '<=', $selesai))
            ->when($khusus, fn ($q) => $q->whereHas('isu', fn ($i) => $i->where('isu.kata_kunci_id', $khusus->id)));
        // Kalimat pembuka hasil Specific: jumlah, rentang tanggal unggah, dan pengunggah paling awal.
        $pertama = $khusus ? $dasar()->oldest('diambil_pada')->first() : null;
        $rangkum = $pertama ? ($mention ? 'Dari hasil ambil mention' : ($khusus->kata === KataKunci::TAUTAN ? 'Dari tautan yang ditempel' : 'Dari hasil '.($sekali ? 'scrap now' : 'ambil data').' "'.$khusus->kata.'"')).' terkumpul sebanyak '.$dasar()->count().' data dari tanggal '.Zona::waktu($pertama->diambil_pada, 'j M Y, H.i')
            .' sampai '.Zona::waktu(Carbon::parse($dasar()->max('diambil_pada')), 'j M Y, H.i').' dengan pengunggah pertama dari '.Platform::label($pertama->platform)
            .(filled($pertama->akun) ? ' ('.$pertama->akun.')' : '').'.' : null;
        $saringPlatform = fn ($q) => $q->when($platform, fn ($q) => $q->whereIn('platform', Platform::kelompok($platform)));
        $saringLevel = fn ($q) => $q->when($level, fn ($q) => $q->whereHas('isu', fn ($i) => $i->where('isu.level', $level->value)));
        // Hitungan silang: chip platform memakai saringan level, chip level memakai saringan platform.
        $perPlatform = $saringLevel($dasar())->selectRaw('platform, count(*) as n')->groupBy('platform')->toBase()->pluck('n', 'platform');
        $perLevel = collect(array_reverse(LevelIsu::cases()))->map(fn (LevelIsu $l) => [
            'level' => $l->value, 'label' => $l->label(), 'warna' => $l->warna(),
            'jumlah' => $saringPlatform($dasar())->whereHas('isu', fn ($i) => $i->where('isu.level', $l->value))->count(),
        ])->values();
        $bukaAlarm = $request->user()->punyaHak(Hak::MenuAlarm);
        $tersaring = $saringLevel($saringPlatform($dasar()));
        $totalTersaring = (clone $tersaring)->count();
        // Waktu postingan kosong di belakang pada kedua arah (portabel, tanpa NULLS LAST).
        $terbaru = $tersaring->with('isu.satuanWilayah')->orderByRaw('diambil_pada is null')->orderBy('diambil_pada', $urut)->orderBy('id', $urut)->limit($batas)->get()->map(function (SumberKonten $s) use ($bukaAlarm) {
            $isu = $s->isu->sortBy('id')->first();

            return [
                'platform' => $s->platform,
                'platform_label' => Platform::label($s->platform),
                'teks' => Str::limit($s->ringkasan_ai ?: $s->teks, 140),
                'wilayah' => $isu?->satuanWilayah?->nama,
                'waktu' => $s->diambil_pada?->toIso8601String(),
                'waktu_teks' => Zona::waktu($s->diambil_pada, 'j M, H.i'),
                'tautan' => $isu ? ($bukaAlarm ? '/alarm?id='.$isu->id : '/ringkasan?isu='.$isu->id.'#rk-grafik') : null,
            ];
        });

        return response()->json([
            'status' => $status,
            'mulai' => $sesi['mulai'],
            'batas' => $sesi['batas'],
            'menit' => $sesi['menit'],
            'sisa_detik' => $status === 'berjalan' ? $sisa : 0,
            'jumlah' => $dasar()->count(),
            'per_platform' => collect($kodeChip)->map(fn ($kode) => [
                'platform' => $kode,
                'label' => $kode === 'media_online' ? 'Berita' : Platform::label($kode),
                'jumlah' => (int) collect(Platform::kelompok($kode))->sum(fn ($k) => $perPlatform[$k] ?? 0),
            ])->values(),
            'per_level' => $perLevel,
            'jumlah_level_semua' => $saringPlatform($dasar())->count(),
            'jumlah_platform_semua' => $saringLevel($dasar())->count(),
            'terbaru' => $terbaru,
            'total_tersaring' => $totalTersaring,
            'ada_lagi' => $totalTersaring > $terbaru->count(),
            'pesan' => $sesi['pesan'],
            'platform' => $platform,
            'level' => $level?->value,
            'putaran' => $sekali,
            'total_detik' => $putaran['perkiraan_detik'] ?? null,
            // Hasil Specific sudah menghitung postingan yang tersimpan sebelumnya, jadi tidak disebut "dilewati".
            'duplikat' => $log && ! $khusus ? (int) $log->duplikat : null,
            'kata' => $kata?->kata,
            'rangkum' => $rangkum,
        ]);
    }
}
