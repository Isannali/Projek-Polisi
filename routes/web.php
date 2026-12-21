<?php

use App\Http\Controllers\Web\AdminController;
use App\Http\Controllers\Web\AduanController;
use App\Http\Controllers\Web\AmbilCepatController;
use App\Http\Controllers\Web\ArsipController;
use App\Http\Controllers\Web\AturanPenilaianController;
use App\Http\Controllers\Web\BeritaController;
use App\Http\Controllers\Web\CariController;
use App\Http\Controllers\Web\EskalasiController;
use App\Http\Controllers\Web\HakAksesController;
use App\Http\Controllers\Web\HoaksController;
use App\Http\Controllers\Web\KeputusanController;
use App\Http\Controllers\Web\LaporanAduanController;
use App\Http\Controllers\Web\LinkPenangananController;
use App\Http\Controllers\Web\MenuController;
use App\Http\Controllers\Web\NotifikasiController;
use App\Http\Controllers\Web\PantauTiketController;
use App\Http\Controllers\Web\PeranController;
use App\Http\Controllers\Web\PlatformController;
use App\Http\Controllers\Web\PoldaRincianController;
use App\Http\Controllers\Web\ProfilController;
use App\Http\Controllers\Web\SiaranLiveController;
use App\Http\Controllers\Web\WaCenterController;
use App\Http\Controllers\Web\WebController;
use Illuminate\Support\Facades\Route;

Route::get('/', [WebController::class, 'beranda']);
Route::get('/klarifikasi-resmi/{id}', [HoaksController::class, 'klarifikasiResmi'])->whereNumber('id')->name('hoaks.resmi');
Route::get('/kegiatan/{slug}', [BeritaController::class, 'kegiatan'])->where('slug', '[a-z0-9-]+');
Route::get('/pantau/{token}', [PantauTiketController::class, 'tampil'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1');
Route::get('/pantau/{token}/bukti/{bukti}', [PantauTiketController::class, 'berkas'])->where('token', '[A-Za-z0-9]{40}')->whereNumber('bukti')->middleware('throttle:60,1')->name('pantau.bukti');
Route::get('/berita/{id}/foto', [BeritaController::class, 'foto'])->whereNumber('id')->name('berita.foto');
// Laporan penanganan yang dibagikan: tanpa akun, dijaga tanda tangan URL (cakupan dan periode terkunci) dan masa berlaku.
// Laporan pagi (viral dan berpotensi viral): tautan relatif bertanda tangan dari notifikasi.
Route::get('/laporan-pagi/{satuan}', \App\Http\Controllers\Web\LaporanPagiController::class)->whereNumber('satuan')->middleware('throttle:30,1')->name('laporan.pagi');
Route::get('/laporan-aduan/{satuan}', [LaporanAduanController::class, 'publik'])->whereNumber('satuan')->middleware(['signed', 'throttle:30,1'])->name('laporan.aduan.publik');

// Link penanganan: tanpa akun, dijaga token acak.
Route::prefix('p/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->group(function () {
    Route::get('/', [LinkPenangananController::class, 'tampil'])->middleware('throttle:link-penanganan');
    Route::post('/bukti', [LinkPenangananController::class, 'unggah'])->middleware('throttle:link-penanganan');
    Route::post('/balas', [LinkPenangananController::class, 'balas'])->middleware('throttle:link-penanganan');
    Route::post('/hasil-cek', [LinkPenangananController::class, 'hasilCek'])->middleware('throttle:link-penanganan');
    Route::post('/kirim-ulang', [LinkPenangananController::class, 'kirimUlang'])->middleware('throttle:link-penanganan');
    Route::get('/bukti/{bukti}/berkas', [LinkPenangananController::class, 'berkas'])->whereNumber('bukti')->middleware('throttle:link-penanganan');
    Route::post('/bukti/{bukti}/berkas', [LinkPenangananController::class, 'gantiBerkas'])->whereNumber('bukti')->middleware('throttle:link-penanganan');
    Route::post('/bukti/{bukti}/tautan', [LinkPenangananController::class, 'perbaikiTautan'])->whereNumber('bukti')->middleware('throttle:link-penanganan');
    Route::post('/perintah/{perintah}', [LinkPenangananController::class, 'perintahSelesai'])->whereNumber('perintah')->middleware('throttle:link-penanganan');
    Route::post('/perintah', [LinkPenangananController::class, 'perintahTambah'])->middleware('throttle:link-penanganan');
    Route::post('/perintah/{perintah}/hapus', [LinkPenangananController::class, 'perintahHapus'])->whereNumber('perintah')->middleware('throttle:link-penanganan');
    Route::post('/perintah/{perintah}/komentar', [LinkPenangananController::class, 'perintahKomentar'])->whereNumber('perintah')->middleware('throttle:link-penanganan');
    Route::get('/capture', [LinkPenangananController::class, 'capture'])->middleware('throttle:link-penanganan');
});

Route::middleware('guest')->group(function () {
    Route::get('/masuk', [WebController::class, 'masukForm'])->name('masuk');
    Route::post('/masuk', [WebController::class, 'masuk'])->middleware('throttle:masuk');
    Route::get('/masuk/verifikasi', [WebController::class, 'verifikasiForm'])->name('masuk.verifikasi');
    Route::post('/masuk/verifikasi', [WebController::class, 'verifikasi'])->middleware('throttle:masuk');
    Route::post('/masuk/verifikasi/kirim-ulang', [WebController::class, 'kirimUlangOtp'])->middleware('throttle:masuk');
});

Route::middleware(['auth', 'akun.aktif', 'hanya.lihat'])->group(function () {
    Route::post('/keluar', [WebController::class, 'keluar']);
    Route::get('/ganti-kata-sandi', [WebController::class, 'gantiSandiForm']);
    Route::post('/ganti-kata-sandi', [WebController::class, 'gantiSandi']);

    Route::middleware('sandi.diganti')->group(function () {
        Route::get('/ringkasan', [WebController::class, 'ringkasan']);
        Route::get('/ringkasan/sentimen', [WebController::class, 'ringkasanSentimen']);
        Route::get('/ringkasan/sentimen/{sentimen}', [WebController::class, 'ringkasanSentimenDaftar'])->whereIn('sentimen', ['negatif', 'netral', 'positif']);
        Route::get('/ringkasan/kasus/{isu}', [WebController::class, 'ringkasanKasus'])->whereNumber('isu')->middleware('hak:menu.alarm');
        Route::get('/ringkasan/topik/{kode}', [WebController::class, 'ringkasanTopik'])->where('kode', '[tk][0-9]+')->middleware('hak:menu.alarm');
        Route::get('/mention', fn (\Illuminate\Http\Request $r) => redirect('/ambil-data/mention'.($r->getQueryString() ? '?'.$r->getQueryString() : ''), 301));
        Route::view('/bantuan', 'bantuan');
        Route::get('/topik', [WebController::class, 'dasbor']);
        Route::view('/ambil-data', 'ambil-data')->middleware('hak:ingest.scrap_now');
        Route::get('/ambil-data/mention', [WebController::class, 'mentionBase']);
        Route::post('/ambil-data/mention', [MenuController::class, 'ambilMention'])->middleware('throttle:6,1')->name('ambil-data.mention');
        Route::get('/topik/ekspor.xlsx', [WebController::class, 'dasbor'])->middleware('hak:menu.isu')->name('topik.ekspor');
        // Alamat lama Topik (7 Des 2026): tautan berfilter tetap jalan, query string ikut. Tanpa filter alamat ini dulu halaman awal
        // (bookmark, isian otomatis peramban), jadi ke halaman awal; 302 karena 301 disimpan peramban selamanya.
        Route::get('/dasbor', fn (\Illuminate\Http\Request $r) => $r->getQueryString()
            ? redirect('/topik?'.$r->getQueryString(), 301) : redirect($r->user()->halamanAwal()));
        Route::get('/dasbor/ekspor.xlsx', fn (\Illuminate\Http\Request $r) => redirect('/topik/ekspor.xlsx'.($r->getQueryString() ? '?'.$r->getQueryString() : ''), 301));
        Route::get('/platform/{platform}', [PlatformController::class, 'show'])->where('platform', 'tiktok|instagram|facebook|youtube|x|threads|media_online');
        Route::get('/platform/{platform}/wilayah/{satuanId}', [PlatformController::class, 'region'])->where(['platform' => 'tiktok|instagram|facebook|youtube|x|threads|media_online', 'satuanId' => '[0-9]+']);
        Route::get('/platform/{platform}/post/{id}', [PlatformController::class, 'post'])->where(['platform' => 'tiktok|instagram|facebook|youtube|x|threads|media_online', 'id' => '[0-9]+']);
        Route::get('/dasbor/pimpinan', [WebController::class, 'dasborPimpinan'])->middleware('hak:menu.pimpinan');
        Route::get('/dasbor/kapolri', [WebController::class, 'dasborKapolri'])->middleware('hak:menu.kapolri');
        Route::get('/dasbor/kapolri/polda/{id}', [PoldaRincianController::class, 'show'])->whereNumber('id')->middleware('hak:menu.kapolri');
        Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
        Route::get('/notifikasi/panel', [NotifikasiController::class, 'panel'])->name('notifikasi.panel');
        Route::get('/cari', CariController::class)->name('cari');
        Route::get('/notifikasi/belum-dibaca', [NotifikasiController::class, 'hitungBelumDibaca'])->name('notifikasi.belum-dibaca');
        Route::post('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'])->name('notifikasi.baca-semua');
        Route::post('/notifikasi/push', [NotifikasiController::class, 'langganPush'])->middleware('throttle:20,1')->name('notifikasi.push');
        Route::post('/notifikasi/push/hapus', [NotifikasiController::class, 'hapusPush'])->middleware('throttle:20,1')->name('notifikasi.push.hapus');
        Route::post('/notifikasi/{id}/baca', [NotifikasiController::class, 'baca'])->name('notifikasi.baca');

        Route::get('/alarm', [MenuController::class, 'alarm'])->middleware('hak:menu.alarm');
        Route::get('/live', [SiaranLiveController::class, 'index'])->middleware('hak:menu.alarm');
        Route::post('/live/akun', [SiaranLiveController::class, 'simpanAkun'])->middleware(['hak:menu.alarm', 'throttle:10,1'])->name('live.akun');
        Route::get('/kpi', [MenuController::class, 'kpi'])->middleware('hak:menu.kpi');
        Route::get('/keputusan', [KeputusanController::class, 'index'])->middleware('hak:menu.kpi');
        Route::post('/keputusan/bacaan', [KeputusanController::class, 'bacaan'])->middleware(['hak:menu.kpi', 'throttle:6,1'])->name('keputusan.bacaan');
        Route::get('/spkt', [MenuController::class, 'spkt'])->middleware('hak:menu.spkt');
        Route::get('/aduan', [AduanController::class, 'index'])->middleware('hak:aduan.kelola');
        Route::post('/aduan', [AduanController::class, 'simpan'])->middleware('hak:aduan.kelola');
        Route::post('/aduan/{id}/lengkapi', [AduanController::class, 'lengkapi'])->whereNumber('id')->middleware('hak:aduan.kelola');
        Route::post('/aduan/{id}/tiket', [AduanController::class, 'tiket'])->whereNumber('id')->middleware('hak:aduan.kelola');
        Route::post('/aduan/{id}/tolak', [AduanController::class, 'tolak'])->whereNumber('id')->middleware('hak:aduan.kelola');
        // Super Admin dan peran bercakupan Polda; diperiksa di controller lewat CakupanTiket::bolehKelolaWa.
        Route::post('/spkt/wa/nomor', [WaCenterController::class, 'daftar']);
        Route::post('/spkt/wa/nomor/{id}/status', [WaCenterController::class, 'ubahStatus'])->whereNumber('id');
        Route::post('/spkt/wa/pesan/{id}/lekatkan', [WaCenterController::class, 'lekatkan'])->whereNumber('id')->middleware('hak:menu.spkt');
        Route::post('/spkt/{id}/mulai', [MenuController::class, 'mulaiPenanganan'])->whereNumber('id')->middleware('hak:menu.spkt');
        Route::get('/eskalasi', [MenuController::class, 'eskalasi'])->middleware('hak:menu.eskalasi');
        Route::post('/eskalasi/{id}/ingatkan-pic', [EskalasiController::class, 'ingatkanPic'])->whereNumber('id')->middleware('hak:menu.eskalasi');
        Route::post('/eskalasi/{id}/eskalasikan', [EskalasiController::class, 'eskalasikan'])->whereNumber('id')->middleware('hak:menu.eskalasi');
        Route::post('/eskalasi/{id}/perpanjang-sla', [EskalasiController::class, 'perpanjangSla'])->whereNumber('id')->middleware('hak:menu.eskalasi');
        Route::post('/eskalasi/{id}/ambil-alih', [EskalasiController::class, 'ambilAlih'])->whereNumber('id')->middleware('hak:menu.eskalasi');
        Route::get('/hoaks', [HoaksController::class, 'index']);
        Route::get('/hoaks/{id}', [HoaksController::class, 'show'])->whereNumber('id');
        Route::post('/hoaks/{id}', [HoaksController::class, 'simpan'])->whereNumber('id');
        Route::get('/hoaks/{id}/flyer', [HoaksController::class, 'flyer'])->whereNumber('id');
        Route::get('/hoaks/{id}/flyer.png', [HoaksController::class, 'flyerPng'])->whereNumber('id');
        Route::match(['get', 'post'], '/hoaks/{id}/flyer-pratinjau', [HoaksController::class, 'pratinjau'])->whereNumber('id');
        Route::post('/hoaks/{id}/publikasi', [HoaksController::class, 'publikasi'])->whereNumber('id');
        Route::delete('/hoaks/{id}/publikasi/{publikasiId}', [HoaksController::class, 'hapusPublikasi'])->whereNumber(['id', 'publikasiId']);
        Route::get('/hoaks/{id}/terbitkan', fn (int $id) => redirect("/hoaks/{$id}")->with('status', 'Untuk menerbitkan klarifikasi, gunakan tombol di halaman klarifikasi.'))->whereNumber('id');
        Route::post('/hoaks/{id}/terbitkan', [HoaksController::class, 'terbitkan'])->whereNumber('id');
        Route::get('/laporan', [MenuController::class, 'laporan'])->middleware('hak:menu.laporan');
        Route::get('/laporan/penanganan', [MenuController::class, 'rekapPenanganan'])->middleware('hak:menu.laporan')->name('laporan.penanganan');
        Route::get('/laporan/volume-platform.{format}', [WebController::class, 'unduhVolumePlatform'])->where('format', 'csv|pdf')->middleware('hak:menu.laporan')->name('laporan.volume-platform');
        Route::match(['get', 'post'], '/laporan/aduan.pdf', [LaporanAduanController::class, 'unduh'])->middleware('hak:menu.laporan')->name('laporan.aduan');
        Route::get('/laporan/bulanan.pdf', \App\Http\Controllers\Web\LaporanBulananController::class)->middleware('hak:menu.laporan')->name('laporan.bulanan');
        Route::post('/laporan/aduan/postingan', [LaporanAduanController::class, 'daftar'])->middleware('hak:menu.laporan');
        Route::post('/laporan/aduan/tautan', [LaporanAduanController::class, 'bagikan'])->middleware('hak:menu.laporan');
        Route::post('/topik/{id}/gabung-tiket', [WebController::class, 'gabungKeTiket'])->whereNumber('id')->name('topik.gabung-tiket');
        Route::get('/pengaturan', [MenuController::class, 'pengaturan']);
        Route::post('/pengaturan/jadwal-apify', [MenuController::class, 'simpanJadwalApify'])->name('pengaturan.jadwal-apify');
        Route::post('/pengaturan/scrap-now', [MenuController::class, 'scrapNow'])->middleware('throttle:6,1')->name('pengaturan.scrap-now');
        Route::post('/ambil-data-historis', [MenuController::class, 'ambilDataHistoris'])->middleware('throttle:6,1')->name('ambil-data-historis');
        Route::get('/pengaturan/scrap-now/status', [MenuController::class, 'statusScrapNow'])->middleware('throttle:60,1')->name('pengaturan.scrap-now.status');
        // Tombol Refresh di sidebar: waktu data terakhir untuk menandai "ada data baru".
        Route::get('/pengambilan/status', fn () => response()->json([
            'berjalan' => app(\App\Services\Ingesti\StatusPengambilan::class)->berjalan() !== null,
            'terakhir' => app(\App\Services\Ingesti\StatusPengambilan::class)->dataTerakhir()?->toIso8601String(),
        ]))
            ->middleware('throttle:60,1')->name('pengambilan.status');
        // Kartu Pemakaian kredit menyegarkan diri (kredit-segar.js): tanda berubah tiap snapshot pemakaian baru, yaitu setelah tiap
        // siklus pengambilan. Satu bacaan cache, tanpa angka kredit; untuk yang melihat kartu itu di Ringkasan (Super Admin dan Owner).
        Route::get('/kredit/tanda', function () {
            abort_unless(request()->user()->punyaPeran(\App\Enums\PeranKode::SuperAdmin), 403);

            return response()->json(['tanda' => data_get(\Illuminate\Support\Facades\Cache::store('database')->get(\App\Console\Commands\SnapshotPemakaianApifyCommand::KUNCI_CACHE), 'diambil_pada')]);
        })->middleware('throttle:60,1,kredit-tanda')->name('kredit.tanda');
        // Ambil data sekarang berbatas waktu (5/10/15 menit), Super Admin dan Owner. Awalan throttle memisahkan hitungannya
        // dari rute lain, supaya polling status tidak menghabiskan jatah tombol Mulai dan Berhenti.
        Route::post('/ambil-cepat', [AmbilCepatController::class, 'mulai'])->middleware('throttle:6,1,cepat-mulai')->name('ambil-cepat.mulai');
        Route::get('/ambil-cepat/status', [AmbilCepatController::class, 'status'])->middleware('throttle:60,1,cepat-status')->name('ambil-cepat.status');
        Route::post('/ambil-cepat/berhenti', [AmbilCepatController::class, 'berhenti'])->middleware('throttle:20,1,cepat-berhenti')->name('ambil-cepat.berhenti');
        Route::post('/isu/{id}/scrap-now', [MenuController::class, 'scrapNowIsu'])->whereNumber('id')->middleware('throttle:6,1')->name('isu.scrap-now');
        Route::post('/pengaturan/izin-sumber', [MenuController::class, 'simpanIzinSumber'])->name('pengaturan.izin-sumber');
        Route::post('/pengaturan/profil', [ProfilController::class, 'perbarui'])->middleware('throttle:10,1')->name('pengaturan.profil.perbarui');
        Route::get('/peta', [MenuController::class, 'peta'])->middleware('hak:menu.peta');
        Route::get('/peta/rincian/{metrik}', [MenuController::class, 'rincianPeta'])->where('metrik', 'postingan|tiket|sla|satuan')->middleware('hak:menu.peta');
        Route::get('/peran', [PeranController::class, 'form']);
        Route::post('/peran', [PeranController::class, 'pilih']);

        Route::get('/tiket', [WebController::class, 'tiketIndex']);
        Route::get('/tiket/ekspor.xlsx', [WebController::class, 'eksporTiket']);
        Route::get('/tiket/{id}', [WebController::class, 'tiketShow'])->whereNumber('id');
        Route::get('/tiket/{id}/laporan.pdf', [WebController::class, 'unduhLaporanTiket'])->whereNumber('id')->name('tiket.laporan.pdf');
        Route::get('/tiket/{id}/bukti/{bukti}', [WebController::class, 'buktiBerkas'])->whereNumber(['id', 'bukti'])->name('tiket.bukti.berkas');
        Route::post('/tiket/{id}/bukti', [WebController::class, 'tambahBukti'])->whereNumber('id');
        Route::post('/tiket/{id}/bukti/{bukti}/tautan', [WebController::class, 'perbaikiTautanBukti'])->whereNumber(['id', 'bukti'])->name('tiket.bukti.tautan');
        Route::post('/tiket/{id}/bukti/{bukti}/berkas', [WebController::class, 'gantiBerkasBukti'])->whereNumber(['id', 'bukti'])->name('tiket.bukti.ganti');
        Route::delete('/tiket/{id}/bukti/{bukti}', [WebController::class, 'hapusBerkasBukti'])->whereNumber(['id', 'bukti'])->name('tiket.bukti.hapus');
        Route::get('/tiket/{id}/capture', [WebController::class, 'captureTiket'])->whereNumber('id');
        Route::post('/tiket/{id}/disposisi/lembar', [LinkPenangananController::class, 'lembar'])->whereNumber('id');
        Route::post('/tiket/{id}/disposisi', [LinkPenangananController::class, 'simpan'])->whereNumber('id');
        Route::post('/tiket/{id}/disposisi/{disposisi}/ulang', [LinkPenangananController::class, 'ulang'])->whereNumber(['id', 'disposisi']);
        Route::post('/tiket/{id}/disposisi/{disposisi}/ganti', [LinkPenangananController::class, 'ganti'])->whereNumber(['id', 'disposisi']);
        Route::post('/tiket/{id}/disposisi/{disposisi}/cabut', [LinkPenangananController::class, 'cabut'])->whereNumber(['id', 'disposisi']);
        Route::post('/tiket/{id}/disposisi/{disposisi}/pindah', [LinkPenangananController::class, 'pindah'])->whereNumber(['id', 'disposisi']);
        Route::post('/tiket/{id}/draf-klarifikasi', [WebController::class, 'drafKlarifikasi'])->whereNumber('id')->middleware('throttle:10,1');
        Route::post('/tiket/{id}/tautan-pantau', [PantauTiketController::class, 'buat'])->whereNumber('id');
        Route::post('/tiket/{id}/tautan-pantau/cabut', [PantauTiketController::class, 'cabut'])->whereNumber('id');
        Route::post('/tiket/{id}/hasil-cek', [WebController::class, 'catatHasilCek'])->whereNumber('id');
        Route::post('/tiket/{id}/alihkan', [WebController::class, 'alihkanTiket'])->whereNumber('id');
        Route::post('/tiket/{id}/minta-alih', [WebController::class, 'mintaAlihTiket'])->whereNumber('id');
        Route::post('/tiket/{id}/kembalikan-polda', [WebController::class, 'kembalikanKePolda'])->whereNumber('id');
        Route::post('/tiket/{id}/minta-alih/tolak', [WebController::class, 'tolakMintaAlihTiket'])->whereNumber('id');
        Route::post('/tiket/{id}/komentar', [WebController::class, 'komentar'])->whereNumber('id');
        Route::post('/tiket/{id}/status', [WebController::class, 'ubahStatus'])->whereNumber('id');

        Route::get('/isu', [WebController::class, 'isuIndex'])->middleware('hak:menu.isu');
        Route::get('/isu/ekspor.xlsx', [WebController::class, 'eksporIsu'])->middleware('hak:menu.isu');
        Route::get('/isu/ekspor.pdf', [WebController::class, 'eksporIsuPdf'])->middleware(['hak:menu.isu', 'throttle:20,1']);
        Route::get('/isu/{id}/laporan.pdf', [WebController::class, 'unduhLaporanIsu'])->whereNumber('id')->middleware('hak:menu.isu')->name('isu.laporan.pdf');
        Route::get('/isu/antrean', [WebController::class, 'antreanOperator']);
        Route::post('/isu/{id}/early-warning', [WebController::class, 'earlyWarning'])->whereNumber('id');
        Route::post('/isu/{id}/tidak-relevan', [WebController::class, 'tidakRelevan'])->whereNumber('id');
        Route::post('/isu/{id}/koreksi-negatif', [WebController::class, 'koreksiNegatif'])->whereNumber('id')->middleware(['hak:isu.koreksi_sentimen', 'throttle:30,1'])->name('isu.koreksi-negatif');
        Route::post('/isu/{id}/nilai-sekarang', [WebController::class, 'nilaiSekarang'])->whereNumber('id')->middleware(['hak:isu.nilai_sekarang', 'throttle:6,1'])->name('isu.nilai-sekarang');
        Route::post('/isu/{id}/wilayah', [WebController::class, 'tetapkanWilayah'])->whereNumber('id')->middleware('hak:isu.verifikasi')->name('isu.wilayah');
        Route::post('/isu/{id}/buat-tiket', [WebController::class, 'buatTiketDariIsu'])->whereNumber('id')->name('isu.buat-tiket');

        Route::get('/admin/hak-akses', [HakAksesController::class, 'index']);
        Route::post('/admin/hak-akses', [HakAksesController::class, 'simpan']);
        Route::post('/admin/hak-akses/kembalikan', [HakAksesController::class, 'kembalikanSemua']);
        Route::post('/admin/hak-akses/peran', [HakAksesController::class, 'tambahPeran']);
        Route::post('/admin/hak-akses/peran/{id}/kembalikan', [HakAksesController::class, 'kembalikanPeran'])->whereNumber('id');
        Route::post('/admin/hak-akses/peran/{id}/hapus', [HakAksesController::class, 'hapusPeran'])->whereNumber('id');
        Route::get('/admin/hak-akses/akun/{id}', [HakAksesController::class, 'akun'])->whereNumber('id');
        Route::post('/admin/hak-akses/akun/{id}', [HakAksesController::class, 'simpanAkun'])->whereNumber('id');

        Route::get('/admin/satuan', [AdminController::class, 'satuan'])->name('admin.satuan');
        Route::post('/admin/satuan', [AdminController::class, 'buatSatuan'])->name('admin.satuan.buat');
        Route::post('/admin/satuan/{id}', [AdminController::class, 'ubahSatuan'])->whereNumber('id')->name('admin.satuan.ubah');
        Route::post('/admin/satuan/{id}/aktif', [AdminController::class, 'aktifkanSatuan'])->whereNumber('id')->name('admin.satuan.aktif');
        Route::post('/admin/satuan/{id}/kontak', [AdminController::class, 'simpanKontak'])->whereNumber('id')->name('admin.satuan.kontak');
        Route::post('/admin/satuan/{id}/akun', [AdminController::class, 'simpanAkunMedsos'])->whereNumber('id')->name('admin.satuan.akun');
        Route::post('/admin/satuan/{id}/akun/{akun}/hapus', [AdminController::class, 'hapusAkunMedsos'])->whereNumber(['id', 'akun'])->name('admin.satuan.akun.hapus');
        Route::get('/admin/akun', [AdminController::class, 'akun']);
        Route::get('/admin/log', [AdminController::class, 'log']);
        Route::post('/admin/akun', [AdminController::class, 'buatAkun']);
        Route::post('/admin/akun/{id}/identitas', [AdminController::class, 'ubahIdentitasAkun'])->whereNumber('id');
        Route::post('/admin/akun/{id}/atur-sandi', [AdminController::class, 'aturSandiAkun'])->whereNumber('id');
        Route::post('/admin/akun/{id}/aktif', [AdminController::class, 'aktif'])->whereNumber('id');
        Route::post('/admin/akun/{id}/hapus', [AdminController::class, 'hapusAkun'])->whereNumber('id');
        Route::post('/admin/akun/{id}/peran', [AdminController::class, 'tambahPeran'])->whereNumber('id');
        Route::post('/admin/akun/{id}/peran/{penugasan}/hapus', [AdminController::class, 'hapusPeran'])->whereNumber(['id', 'penugasan']);
        Route::post('/admin/akun/{id}/reset-sandi', [AdminController::class, 'resetSandi'])->whereNumber('id');

        Route::get('/admin/berita', [BeritaController::class, 'index']);
        Route::post('/admin/berita', [BeritaController::class, 'simpan']);
        Route::get('/admin/berita/{id}', [BeritaController::class, 'ubah'])->whereNumber('id');
        Route::post('/admin/berita/{id}', [BeritaController::class, 'perbarui'])->whereNumber('id');
        Route::post('/admin/berita/{id}/tampil', [BeritaController::class, 'tampil'])->whereNumber('id');

        Route::get('/admin/konfigurasi', [AdminController::class, 'konfigurasi']);
        Route::get('/admin/konfigurasi/ai', [AdminController::class, 'konfigurasiAi']);
        Route::post('/admin/konfigurasi/ai', [AdminController::class, 'simpanKonfigurasiAi']);
        Route::post('/admin/konfigurasi/ai/tes', [AdminController::class, 'tesAi'])->middleware('throttle:10,1');
        // Tiap halaman dipecah jadi beberapa tab (4 Des 2026); tanpa {bagian} berarti tab pertama.
        Route::get('/admin/parameter', [AdminController::class, 'parameter']);
        Route::redirect('/admin/parameter/level', '/admin/parameter#langkah-2'); // alamat lama tab Aturan level
        Route::get('/admin/aturan', [AturanPenilaianController::class, 'index']);
        Route::post('/admin/aturan/{jenis}', [AturanPenilaianController::class, 'simpan'])->whereIn('jenis', \App\Services\Konfigurasi\ParameterService::JENIS_ATURAN);
        Route::post('/admin/aturan/{jenis}/saran', [AturanPenilaianController::class, 'saran'])->whereIn('jenis', \App\Services\Konfigurasi\ParameterService::JENIS_ATURAN)->middleware('throttle:10,1');
        Route::get('/admin/pengambilan/{bagian?}', [MenuController::class, 'pengambilan'])->whereIn('bagian', ['kredit', 'data']);
        Route::post('/admin/parameter/{kunci}', [AdminController::class, 'ubahParameter'])->where('kunci', '[a-z_]+');
        Route::post('/admin/bobot-skor', [AdminController::class, 'ubahBobot']);
        Route::post('/admin/bobot-skor/dampak', [AdminController::class, 'dampakBobot'])->middleware('throttle:10,1');
        Route::post('/admin/bobot-skor/pratinjau', [AdminController::class, 'pratinjauBobot'])->middleware('throttle:60,1');
        Route::get('/admin/bobot-skor/analisis', [AdminController::class, 'analisisBobot'])->middleware('throttle:30,1');
        Route::get('/admin/arsip', [ArsipController::class, 'index']);
        Route::get('/admin/arsip/{periode}/unduh', [ArsipController::class, 'unduh'])->where('periode', '\d{4}-\d{2}');
        Route::post('/admin/arsip/{periode}/hapus', [ArsipController::class, 'hapus'])->where('periode', '\d{4}-\d{2}');
        Route::post('/admin/konfigurasi/kata-kunci', [AdminController::class, 'ubahKataKunci']);
        Route::post('/admin/konfigurasi/jadwal-tema', [AdminController::class, 'simpanJadwalTema']);
        Route::post('/admin/konfigurasi/rekomendasi/tambah', [AdminController::class, 'tambahRekomendasi']);
        Route::post('/admin/konfigurasi/rekomendasi/abaikan', [AdminController::class, 'abaikanRekomendasi']);
        Route::post('/admin/konfigurasi/kategori', [AdminController::class, 'ubahKategori']);
        Route::post('/admin/konfigurasi/ambang', [AdminController::class, 'ubahAmbang']);

        Route::get('/admin/rekap', [AdminController::class, 'rekap']);
        Route::post('/admin/rekap', [AdminController::class, 'buatRekap']);
        Route::get('/admin/rekap/{periode}/unduh', [AdminController::class, 'unduhRekap'])->where('periode', '\d{4}-\d{2}');
    });
});
