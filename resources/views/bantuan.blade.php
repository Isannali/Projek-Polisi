@extends('layouts.app')
@section('gaya-c', '1')

@section('judul', 'Bantuan')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/evaluasi-c.css?v={{ filemtime(public_path('assets/css/evaluasi-c.css')) }}">
@endpush

@section('isi')
{{-- Semua angka dibaca dari setelan yang sedang berlaku (ParameterService, config/ews.php, Saw::KRITERIA), jadi halaman ini
     ikut berubah saat setelan diubah. Nama dan tautan menu diambil dari App\Support\Menu supaya sama dengan sidebar;
     tautan hanya muncul bila akun ini boleh membukanya. --}}
@php
  $par = app(\App\Services\Konfigurasi\ParameterService::class);
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $poin = fn ($n) => ($n > 0 ? '+' : ($n < 0 ? '−' : '')).abs((int) $n);
  $menit = fn (int $m) => $m % 60 === 0 ? ($m / 60).' jam' : $m.' menit';

  // kunci menu => [label seperti di sidebar, url, superAdmin]; tab memakai "Induk › Tab".
  $petaMenu = function (array $grup) {
      $hasil = [];
      foreach ($grup as $g) {
          foreach ($g['item'] as $item) {
              foreach ($item['tab'] ?: [$item] as $t) {
                  $hasil[$t['kunci']] = ['label' => $item['tab'] && $item['label'] !== $t['label'] ? $item['label'].' › '.$t['label'] : $t['label'], 'url' => $t['url'], 'superAdmin' => $t['superAdmin']];
              }
          }
      }

      return $hasil;
  };
  $semuaMenu = $petaMenu(\App\Support\Menu::struktur());
  $menuSaya = $petaMenu(\App\Support\Menu::untuk(auth()->user()));
  // Nama menu, bertaut bila boleh dibuka. Menu yang dimatikan lewat setelan tidak disebut.
  $menu = function (string $kunci, ?string $tab = null) use ($semuaMenu, $menuSaya) {
      if (! isset($semuaMenu[$kunci])) {
          return '';
      }
      $nama = e($semuaMenu[$kunci]['label'].($tab ? ', tab '.$tab : ''));

      return isset($menuSaya[$kunci]) ? '<a href="'.e($menuSaya[$kunci]['url']).'"><b>'.$nama.'</b></a>' : '<b>'.$nama.'</b>';
  };
  $siapa = fn (string $kunci) => isset($menuSaya[$kunci]) ? 'Akun Anda boleh mengubahnya.'
      : (($semuaMenu[$kunci]['superAdmin'] ?? false) ? 'Hanya Super Admin.' : 'Akun yang diberi hak menu ini oleh Super Admin.');

  $ubah = array_filter([
      ['Bobot skor Potensi Viral (narasi, komentar, tayangan, interaksi), langkah 1', 'admin-parameter', null],
      ['Batas tayangan dan setelan komentar yang dipakai skor, langkah 2', 'admin-parameter', null],
      ['Bobot urutan "yang perlu didahulukan" di Ringkasan, langkah 3', 'admin-parameter', null],
      ['Tabel poin Indeks Kinerja, aturan hasil penanganan', 'admin-aturan', null],
      ['Batas waktu respons, pengingat, batas membuat tiket, bonus kolaborasi', 'admin-arsip', null],
      ['Kata kunci yang dipantau', 'admin-konfigurasi', null],
      ['Jadwal dan wilayah pengambilan data', 'admin-pengambilan', null],
      ['Anggaran kredit pengambilan data', 'admin-pengambilan-kredit', null],
      ['Mesin Autonomus (penilai isi postingan dan pembuat penjelasan)', 'admin-konfigurasi-ai', null],
      ['Akun pengguna', 'admin-akun', null],
      ['Siapa boleh membuka menu apa', 'admin-hak', null],
      ['Satuan, wilayah, dan kontaknya', 'admin-satuan', null],
  ], fn ($b) => isset($semuaMenu[$b[1]]));
@endphp
<style>
.bt { display:flex; flex-direction:column; gap:var(--sp-4); }
.bt .ev-kartu p, .bt .ev-kartu li { font-size:var(--fs-14); line-height:var(--lh-isi); max-width:80ch; margin:0; }
.bt .ev-kartu ul, .bt .ev-kartu ol { margin:0; padding-left:var(--sp-5); display:flex; flex-direction:column; gap:var(--sp-2); }
.bt h3 { margin:var(--sp-2) 0 0; font-family:inherit; font-size:var(--fs-16); font-weight:var(--fw-tebal); }
.bt-ubah { margin:0; padding:var(--sp-3) var(--sp-4); border-radius:var(--r-md); background:var(--c-blue-soft); }
.bt-sub { color:var(--fd-muted); }
/* Alur kerja: langkah bernomor, satu judul dan satu-dua kalimat tiap langkah. */
.bt .ev-kartu ol.bt-langkah { list-style:none; padding:0; gap:0; counter-reset:langkah; }
.bt-langkah li { position:relative; display:flex; flex-direction:column; gap:2px; padding:0 0 var(--sp-4) var(--sp-8); counter-increment:langkah; max-width:none; }
.bt-langkah li::before { content:counter(langkah); position:absolute; left:0; top:0; display:grid; place-items:center; width:30px; height:30px; border-radius:50%; background:var(--c-navy); color:#fff; font-size:var(--fs-14); font-weight:var(--fw-tebal); }
.bt-langkah li::after { content:''; position:absolute; left:14px; top:34px; bottom:4px; width:2px; background:var(--c-line); }
.bt-langkah li:last-child { padding-bottom:0; } .bt-langkah li:last-child::after { display:none; }
.bt-langkah b { font-size:var(--fs-16); color:var(--fd-ink); }
.bt-langkah span { color:var(--c-ink); }
.bt-langkah small { font-size:var(--fs-13); color:var(--fd-muted); }
/* Sisanya tanya jawab yang dilipat: yang dibuka hanya yang sedang dicari. */
.bt-tanya-judul { margin:var(--sp-3) 0 0; font-family:inherit; font-size:var(--fs-16); font-weight:var(--fw-tebal); }
.bt details.bt-tanya { padding:0; display:block; }
.bt-tanya > summary { display:flex; align-items:center; justify-content:space-between; gap:var(--sp-3); padding:var(--sp-4) var(--sp-5); cursor:pointer; list-style:none; }
.bt-tanya > summary::-webkit-details-marker { display:none; }
.bt-tanya > summary h2 { margin:0; font-family:inherit; font-size:var(--fs-16); font-weight:var(--fw-judul); line-height:var(--lh-rapat); }
.bt-tanya > summary::after { content:'+'; flex:none; font-size:var(--fs-20); line-height:var(--lh-angka); color:var(--c-blue); }
.bt-tanya[open] > summary::after { content:'−'; }
.bt-tanya[open] > summary { border-bottom:1px solid var(--fd-line); }
.bt-tanya-isi { display:flex; flex-direction:column; gap:var(--sp-3); padding:var(--sp-4) var(--sp-5) var(--sp-5); }
.bt details.bt-tanya { scroll-margin-top:16px; }
/* Isi jawaban: batang bobot, kotak level, cip hasil. Bukan paragraf. */
.bt-bobot { display:grid; grid-template-columns:minmax(0,max-content) minmax(60px,1fr) 44px; gap:var(--sp-3) var(--sp-4); align-items:center; max-width:640px; }
.bt-bobot div { display:flex; flex-direction:column; font-size:var(--fs-14); } .bt-bobot small { font-size:var(--fs-13); color:var(--fd-muted); }
.bt-bobot strong { text-align:right; font-size:var(--fs-16); }
.bt-bar { height:10px; border-radius:var(--r-pill); background:linear-gradient(90deg,var(--c-navy) var(--p),var(--c-line-2) 0); }
.bt-level { display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:var(--sp-3); }
.bt-level div { display:flex; flex-direction:column; gap:var(--sp-1); padding:var(--sp-3) var(--sp-4); border-radius:var(--r-md); font-size:var(--fs-14); line-height:var(--lh-isi); }
.bt-level b { font-size:var(--fs-16); }
.bt-cip { display:inline-block; padding:2px var(--sp-3); border-radius:var(--r-pill); font-size:var(--fs-13); font-weight:var(--fw-judul); white-space:nowrap; background:var(--c-bg); color:var(--c-ink-2); }
.bt .is-rendah { background:var(--c-rendah-bg); color:var(--c-rendah-tx); } .bt .is-sedang { background:var(--c-sedang-bg); color:var(--c-tinggi-tx); }
.bt .is-tinggi { background:var(--c-tinggi-bg); color:var(--c-tinggi-tx); } .bt .is-kritis { background:var(--c-kritis-bg); color:var(--c-kritis-tx); }
.bt .ev-kartu p.bt-sub { font-size:var(--fs-14); }
/* Kotak cari, ringkasan alur, dan gambar langkah. */
.bt-alur { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:var(--sp-3); align-items:stretch; }
@media (max-width:1100px) { .bt-alur { grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media (max-width:480px) { .bt-alur { grid-template-columns:minmax(0,1fr); } }
.bt-alur a, .bt-alur span { display:flex; align-items:center; gap:var(--sp-3); padding:var(--sp-4); border-radius:var(--r-md); background:var(--c-blue-soft); color:var(--fd-ink); font-weight:var(--fw-judul); text-decoration:none; }
.bt-alur a:hover { background:var(--c-blue-soft); } .bt-alur span { background:var(--c-bg); color:var(--c-ink-2); } .bt-alur span b { background:var(--c-ink-3); }
.bt-alur b { display:grid; place-items:center; flex:none; width:28px; height:28px; border-radius:50%; background:var(--c-navy); color:#fff; font-size:var(--fs-14); }
.bt-jumlah { margin-left:auto; flex:none; white-space:nowrap; align-self:flex-start; padding-top:var(--sp-1); font-size:var(--fs-13); color:var(--fd-muted); }
.bt-langkah b b { color:var(--c-navy); }
.bt-gbr { display:block; margin-top:var(--sp-2); max-width:720px; }
.bt-gbr img { display:block; width:auto; max-width:100%; height:auto; max-height:560px; border:1px solid var(--c-line); border-radius:var(--r-md); box-shadow:var(--sh-1); }
.bt [hidden] { display:none !important; }
</style>

<div class="bt">
  @php
    // Panduan per tugas, dikelompokkan: [judul kelompok, [[id, judul, kata cari, kunci menu|null, [[perintah, penjelasan|null, gambar|null], ...]], ...]].
    // Panduan hanya tampil bila akun ini boleh membuka menunya atau punya hak untuk tindakannya.
    // Gambar dibuat docs/bantuan/potret.mjs dari server lokal berisi data contoh (bukan data asli).
    $st = fn (\App\Enums\StatusTiket $x) => $x->label();
    $kelompok = [
        ['Mulai dari sini', [
            ['bt-cara-masuk', 'Cara masuk ke SAS', 'login masuk username lupa', null, [
                ['Ketik <b>Username</b> dan <b>Kata sandi</b>, lalu klik <b>Masuk</b>.', 'Lupa kata sandi? Minta admin mengaturnya ulang.', 'masuk-1'],
            ]],
            ['bt-cara-sandi', 'Cara mengganti kata sandi dan zona waktu', 'ganti ubah kata sandi password profil nama zona waktu wib wita wit', null, [
                ['Klik <b>nama Anda</b> di kiri bawah.', null, 'akun-0'],
                ['Ganti kata sandi: klik <b>Ganti kata sandi</b>. Ganti zona waktu: pilih zonanya, lalu klik <b>Simpan profil</b>.', 'Zona waktu hanya mengubah jam yang tampil di akun Anda.', 'akun-1'],
            ]],
            ['bt-cara-notif', 'Cara melihat notifikasi', 'notifikasi lonceng pemberitahuan tandai dibaca', null, [
                ['Klik gambar <b>lonceng</b> di kanan atas.', 'Angka merah di lonceng adalah jumlah yang belum dibaca.', 'notif-1'],
                ['Klik notifikasinya untuk membuka halaman yang dimaksud.', 'Tombol tandai dibaca hanya ada pada notifikasi yang belum dibaca.', null],
            ]],
        ]],
        ['Memantau', [
            ['bt-cara-ringkasan', 'Cara membaca halaman Ringkasan', 'ringkasan beranda dasbor angka topik teramai sentimen tiket waktu respons tren potensi viral sebaran kredit', 'ringkasan', [
                ['Klik menu <b>Ringkasan</b>. Empat kartu di atas: Topik teramai, Sentimen, Tiket, dan Waktu respons.', 'Angka besar adalah angka hari ini, atau waktu yang Anda pilih di kanan atas. Di bawahnya ada pembanding dengan waktu sebelumnya.', 'ringkasan-1'],
                ['Klik judul kartu untuk melihat rinciannya.', 'Di bawah kartu ada Tren topik 7 hari, Data Potensi Viral, Sebaran, Level sentimen, dan Pemakaian kredit atau Status sistem. Data Potensi Viral berisi data Rendah atau Sedang yang naik cepat dan perlu ditangani Polri.', null],
            ]],
            ['bt-cara-topik', 'Cara mencari topik dan postingan', 'cari topik postingan kata akun platform filter excel unduh peringatan dini abaikan', 'topik', [
                ['Klik menu <b>Topik</b>. Ketik kata yang dicari, lalu klik <b>Cari</b>.', 'Klik <b>Filter</b> untuk memilih platform, level, atau waktu. Satu topik berisi banyak postingan tentang kejadian yang sama.', 'topik-1'],
                ['Tombol tindakan ada di bawah tiap kartu.', '<b>Buat tiket</b>: kirim untuk ditangani. <b>Peringatan dini</b>: kabari Polda dulu tanpa tiket. <b>Abaikan</b>: bila tidak perlu. Unduh PDF ada di <b>Lainnya</b>. Tombol yang muncul mengikuti akun Anda.', 'topik-2'],
            ]],
            ['bt-cara-peta', 'Cara melihat peta sebaran', 'peta sebaran wilayah polda paling ramai', 'peta', [
                ['Klik menu <b>Peta</b>.', 'Daftar di kanan mengurutkan Polda yang paling perlu perhatian. Nomor 1 paling atas. Titik merah berarti ada tiket terlambat.', 'peta-1'],
                ['Klik nama Polda untuk melihat rinciannya.', null, null],
            ]],
            ['bt-cara-mention', 'Cara melihat postingan yang men-tag akun resmi', 'mention tag akun resmi humas polri kapolri', 'ambil-mention', [
                ['Klik menu <b>Data Sentimen</b>, lalu tab <b>Mention base</b>.', 'Isinya postingan yang men-tag akun resmi Polri di wilayah Anda. Klik <b>Buka</b> untuk melihat postingannya.', 'mention-1'],
            ]],
            ['bt-cara-ambildata', 'Cara mengambil data sekarang', 'ambil data sekarang scrap now manual tarik postingan kredit', 'ambil-data', [
                ['Klik menu <b>Data Sentimen</b>, lalu tab <b>Ambil data</b>.', 'Pilih <b>General</b> untuk semua kata kunci atau <b>Spesifik</b>, lalu klik <b>Mulai ambil data</b>. Hasilnya masuk ke Topik. Cara ini memakai kredit.', 'ambil-1'],
            ]],
        ]],
        ['Sentimen', [
            ['bt-cara-alert', 'Cara memeriksa sentimen yang masuk', 'cek periksa verifikasi data sentimen antrean masuk peringatan dini postingan', 'alarm', [
                ['Klik menu <b>Data Sentimen</b> di kiri.', 'Angka di sebelahnya adalah jumlah sentimen yang menunggu.', 'alert-1'],
                ['Klik satu sentimen di daftar.', 'Isinya muncul di sebelah kanan.', 'alert-2'],
                ['Baca postingannya.', 'Lihat isi tulisan, akun yang mengunggah, dan angka interaksinya.', 'alert-3'],
                ['Pilih tombolnya.', 'Perlu ditangani: klik <b>Buat tiket</b>. Bukan urusan kepolisian: klik <b>Tidak relevan</b>. Sentimen positif atau netral cukup diketahui, jadi tidak ada tombol Buat tiket.', 'alert-4'],
            ]],
            ['bt-cara-tiket', 'Cara membuat tiket', 'bikin buat tiket baru kirim polda polres tujuan', \App\Enums\Hak::TiketBuat, [
                ['Buka <b>Data Sentimen</b>, klik sentimennya, lalu klik tombol biru <b>Buat tiket</b>.', 'Bisa juga dari kartu topik di menu Topik.', 'tiket-1'],
                ['Pilih tujuan tiket.', 'Sistem sudah mengisi rekomendasinya. Ganti hanya kalau salah. Akun Mabes memilih Polda. Akun Polda memilih Polda sendiri atau Polres di bawahnya.', 'tiket-2'],
                ['Klik tombol biru <b>Kirim tiket ke</b> (nama tujuan).', null, 'tiket-3'],
                ['Selesai. Tiket sekarang ada di menu <b>Tiket</b>.', 'Tujuan langsung mendapat notifikasi. Sentimen yang belum dibuatkan tiket setelah '.$menit((int) $par->nilai('tiket_batas_menit')).' ditandai terlambat.', 'tiket-4'],
            ]],
            ['bt-cara-tidak', 'Cara menandai sentimen tidak relevan', 'abaikan buang hapus sentimen bukan polisi tidak relevan', \App\Enums\Hak::IsuVerifikasi, [
                ['Buka <b>Data Sentimen</b>, klik sentimennya, lalu klik <b>Tidak relevan</b>.', null, 'tidak-1'],
                ['Tulis alasannya, lalu klik <b>Tandai tidak relevan</b>.', 'Alasan wajib diisi. Setelah itu sentimen keluar dari antrean.', 'tidak-2'],
            ]],
        ]],
        ['Tiket', [
            ['bt-cara-baru', 'Cara melihat tiket yang baru masuk', 'tiket baru masuk antrean satuan', 'spkt', [
                ['Klik menu <b>Tiket</b>, lalu tab <b>Baru masuk</b>.', 'Tiket yang batas waktunya paling dekat ada di atas. Klik <b>Mulai penanganan</b> di daftar, atau klik judulnya untuk membuka tiket.', 'baru-1'],
            ]],
            ['bt-cara-tangani', 'Cara menangani tiket sampai selesai', 'kerjakan tangani mulai penanganan hasil cek unggah bukti foto awal akhir penyelesaian', [\App\Enums\Hak::TiketMulai, \App\Enums\Hak::TiketBukti], [
                ['Klik menu <b>Tiket</b>, lalu klik judul tiketnya.', null, 'tangani-1'],
                ['Di kotak <b>Langkah Anda</b>, klik <b>Mulai penanganan</b>.', 'Catatan boleh kosong. Status tiket berubah menjadi '.$st(\App\Enums\StatusTiket::DalamPenanganan).'.', 'tangani-2'],
                ['Klik <b>Catat hasil cek</b>.', null, 'tangani-5'],
                ['Tulis catatannya, lalu klik hasilnya: Benar, Hoaks, Belum terverifikasi, atau Di luar kewenangan.', 'Catatan wajib diisi. Hoaks baru bisa dipilih setelah ada bukti di tiket.', 'tangani-6'],
                ['Klik <b>Unggah bukti penanganan</b>.', 'Halaman pindah ke tab Unggah bukti.', 'tangani-3'],
                ['Bukti awal: klik <b>Unggah respons awal</b>.', 'Isinya foto atau tautan balasan Anda di postingan.', 'bukti-0'],
                ['Tempel tautan balasan atau klik <b>Pilih berkas</b> untuk tangkapan layar, lalu klik <b>Simpan bukti</b>.', 'Boleh juga hanya menempel tautannya.', 'bukti-1'],
                ['Bukti akhir: klik <b>Unggah bukti penyelesaian</b>, pilih <b>Jenis tindakan</b>, pilih fotonya, lalu klik <b>Simpan bukti</b>.', 'Foto wajib ada dan harus berbeda dari bukti awal.', 'bukti-2'],
                ['Selesai. Tiket otomatis masuk '.$st(\App\Enums\StatusTiket::MenungguValidasi).'.', 'Tiap tiket punya batas respons '.$angka($par->nilai('sla_jam')).' jam. Pengingat dikirim '.$menit((int) $par->nilai('sla_peringatan_menit')).' sebelum batas habis.', 'bukti-3'],
            ]],
            ['bt-cara-polres', 'Cara meneruskan tiket ke Polres (disposisi)', 'teruskan disposisi polres polsek satuan link penanganan whatsapp wa', [\App\Enums\Hak::TiketDisposisi, 'polda'], [
                ['Buka tiketnya, lalu klik tab <b>Disposisi</b>. Pilih penerima dan centang perintahnya, lalu klik <b>Kirim disposisi</b>.', 'Saran penerima sudah terisi. Boleh diganti atau dihapus.', 'polres-1'],
                ['Penerima sudah masuk daftar. Klik <b>Buka link</b>, salin alamatnya, lalu kirim ke petugas lewat WhatsApp.', 'Salah kirim? Klik <b>Salah penerima? Ganti</b> atau <b>Cabut</b>.', 'polres-2'],
                ['Petugas mengisi lewat link itu tanpa perlu akun.', 'Bukti dan statusnya muncul sendiri di tiket.', null],
            ]],
            ['bt-cara-alih', 'Cara memindahkan tiket yang salah alamat', 'salah alamat wilayah alihkan pindah satuan penerima kembalikan mabes', [\App\Enums\Hak::TiketBuat, \App\Enums\Hak::TiketValidasi], [
                ['Buka tiketnya, cari kotak <b>Penerima tiket</b> di kanan.', 'Klik <b>Ubah satuan penerima</b> untuk memindahkan. Akun Polda juga bisa klik <b>Bukan wilayah kami? Kembalikan ke Mabes</b>. Tombol yang muncul mengikuti akun Anda.', 'alih-1'],
            ]],
            ['bt-cara-tutup', 'Cara menutup tiket', 'tutup validasi setujui selesai tertangani', [\App\Enums\Hak::TiketValidasi, 'mabes'], [
                ['Buka tiket berstatus '.$st(\App\Enums\StatusTiket::MenungguValidasi).'. Lihat kotak <b>Validasi penutupan</b>.', 'Semua baris harus sudah bercentang. Klik <b>Periksa dan validasi</b>.', 'tutup-1'],
                ['Periksa buktinya di tab <b>Unggah bukti</b>.', 'Klik fotonya untuk memperbesar.', 'bukti-4'],
                ['Kalau sudah benar, klik <b>Setujui dan tutup tiket</b> di kotak Langkah Anda.', 'Penutupnya harus orang lain, bukan yang mengerjakan atau yang mencatat hasil cek. Tiket untuk Polda ditutup Mabes. Tiket untuk Polres ditutup Polda di atasnya atau Mabes.', 'tutup-2'],
                ['Selesai. Status menjadi '.$st(\App\Enums\StatusTiket::Tertangani).'.', 'Poinnya masuk Indeks Kinerja.', 'tutup-3'],
            ]],
            ['bt-cara-kembali', 'Cara mengembalikan tiket yang belum benar', 'kembalikan tolak perbaiki revisi penanganan', [\App\Enums\Hak::TiketValidasi, 'mabes'], [
                ['Buka tiket berstatus '.$st(\App\Enums\StatusTiket::MenungguValidasi).'. Di kotak Langkah Anda, isi <b>Catatan (wajib)</b>, lalu klik <b>Kembalikan ke penanganan</b>.', 'Tulis apa yang harus diperbaiki. Tiket kembali ke satuan yang mengerjakan.', 'kembali-1'],
            ]],
            ['bt-cara-hoaks', 'Cara mengklarifikasi hoaks', 'hoaks klarifikasi bohong flyer publikasi humas', 'hoaks', [
                ['Di tiket yang sudah ada buktinya, klik <b>Catat hasil cek</b>. Tulis catatannya, lalu klik <b>Hoaks</b>.', null, 'hoaks-0'],
                ['Klik menu <b>Tiket</b>, tab <b>Hoaks</b>, lalu klik <b>Tulis klarifikasi</b>.', null, 'hoaks-1'],
                ['Ikuti tahapnya dari kiri ke kanan.', 'Ada enam tahap, dari Deteksi dini sampai Validasi dan terbit resmi. E-flyer tidak wajib. Buat hanya bila Humas perlu.', 'hoaks-2'],
            ]],
            ['bt-cara-terlambat', 'Cara melihat tiket yang terlambat', 'terlambat lewat batas eskalasi sla', 'eskalasi', [
                ['Klik menu <b>Tiket</b>, lalu tab <b>Terlambat penanganan</b>.', 'Tiket yang lewat batas waktu ada di sini, yang paling lama di atas. Kotak <b>Yang terjadi otomatis</b> menjelaskan langkah sistem.', 'terlambat-1'],
            ]],
            ['bt-cara-bagi', 'Cara membagikan tiket lewat WhatsApp atau tautan pantau', 'bagikan whatsapp wa tautan pantau pimpinan ringkasan pengingat tolak duplikat', [\App\Enums\Hak::TiketBuat, \App\Enums\Hak::TiketMulai], [
                ['Buka tiketnya, cari kotak <b>Tindakan lain</b> di kanan.', 'Tombol hijau mengirim ringkasan, instruksi, atau pengingat lewat WhatsApp. Tolak tiket dan Tandai duplikat ada di <b>Aksi lain</b>.', 'lain-1'],
                ['Untuk orang yang hanya perlu melihat: klik <b>Buat tautan pantau</b>.', 'Tautan itu bisa dibuka tanpa akun dan hanya untuk dilihat.', 'pantau-1'],
            ]],
        ]],
        ['Evaluasi dan laporan', [
            ['bt-cara-kpi', 'Cara melihat Indeks Kinerja', 'indeks kinerja kpi peringkat polda poin rekap unduh', 'kpi', [
                ['Klik menu <b>Indeks Kinerja</b>. Pilih waktunya: Hari ini, Minggu ini, Bulan ini, atau Pilih tanggal.', 'Polda dengan poin terbanyak ada di atas. Klik <b>Unduh rekap kinerja</b> untuk menyimpannya.', 'kpi-1'],
            ]],
            ['bt-cara-laporan', 'Cara membuat laporan', 'laporan pdf unduh download cetak harian mingguan bulanan aduan', 'laporan', [
                ['Klik menu <b>Laporan</b>. Ikuti nomor 1, 2, 3 di layar.', 'Nomor 1: pilih Laporan aduan atau Laporan bulanan. Nomor 2: pilih waktunya. Nomor 3 boleh dilewati.', 'laporan-1'],
                ['Klik <b>Lihat dulu</b> untuk memeriksa isinya, lalu klik <b>Unduh PDF</b>.', null, null],
            ]],
        ]],
        ['Pengaturan sistem', [
            ['bt-cara-akun', 'Cara menambah akun pengguna', 'tambah akun pengguna user baru atur sandi nonaktif', 'admin-akun', [
                ['Klik menu <b>Pengguna & hak</b>, lalu klik <b>Tambah akun</b>.', 'Isi formulirnya, lalu klik <b>Buat akun</b>. Untuk mengubah, mengatur ulang sandi, atau menonaktifkan, klik <b>Atur akun & akses</b> di baris akunnya.', 'adm-akun-1'],
            ]],
            ['bt-cara-hak', 'Cara mengatur siapa boleh membuka menu apa', 'hak akses peran menu centang izin', 'admin-hak', [
                ['Klik menu <b>Pengguna & hak</b>, tab <b>Hak akses</b>. Centang hak tiap peran, lalu klik <b>Simpan hak akses</b> di bawah.', 'Berlaku untuk semua akun di peran itu.', 'adm-hak-1'],
            ]],
            ['bt-cara-satuan', 'Cara menambah satuan dan nomor WhatsApp piket', 'tambah satuan polres polsek polda master data nomor whatsapp wa piket alamat', 'admin-satuan', [
                ['Klik menu <b>Master Data</b>, lalu klik <b>+ Tambah satuan</b>.', 'Untuk mengubah satuan yang sudah ada, klik <b>Ubah</b> di barisnya. Akun Polda hanya bisa mengubah satuan di wilayahnya.', 'adm-satuan-1'],
                ['Isi Kesatuan, Di bawah, Nama, dan <b>Nomor WhatsApp piket</b>, lalu klik <b>Simpan satuan</b>.', 'Nomor WhatsApp wajib diisi. Link penanganan dikirim ke nomor itu.', 'adm-satuan-2'],
            ]],
            ['bt-cara-kata', 'Cara menambah kata kunci yang dipantau', 'kata kunci keyword pantau tambah topik kategori', 'admin-konfigurasi', [
                ['Klik menu <b>Sistem</b>, tab <b>Kata kunci</b>, lalu klik <b>Lihat daftar kata kunci</b>.', null, 'adm-kata-1'],
                ['Klik <b>Tambah kata</b>, isi katanya, lalu klik <b>Simpan kata kunci</b>.', 'Berlaku mulai pengambilan data berikutnya. Kalau daftar sudah penuh, nonaktifkan satu kata dulu.', 'adm-kata-2'],
            ]],
            ['bt-cara-bobot', 'Cara mengubah bobot skor', 'bobot skor potensi viral narasi komentar tayangan interaksi', 'admin-parameter', [
                ['Klik menu <b>Sistem</b>, tab <b>Sentimen</b>, bagian <b>Langkah 1 · Hitung skor</b>. Ubah angkanya, lalu klik <b>Simpan bobot</b>.', 'Jumlahnya harus 100%. Kotak di kanan menunjukkan dampaknya sebelum disimpan.', 'adm-bobot-1'],
            ]],
            ['bt-cara-level', 'Cara melihat aturan level sentimen', 'aturan batas level rendah sedang tinggi kritis tayangan komentar peringkat', 'admin-parameter', [
                ['Klik menu <b>Sistem</b>, tab <b>Sentimen</b>, bagian <b>Langkah 2 · Tentukan level</b>.', 'Level diambil dari peringkat skor se-Indonesia. Batas tayangan Tinggi dan setelan komentar di bawahnya masih dipakai untuk menghitung skor. Ubah angkanya, lalu klik <b>Simpan</b> di baris itu.', 'adm-level-1'],
            ]],
            ['bt-cara-aturan', 'Cara mengubah bobot urutan dan tabel poin', 'urutan poin tabel aturan hasil penanganan minta saran', 'admin-aturan', [
                ['Bobot urutan: klik menu <b>Sistem</b>, tab <b>Sentimen</b>, bagian <b>Langkah 3 · Urutkan</b>. Tabel poin dan hasil penanganan: tab <b>Poin & tiket</b>.', 'Ubah angkanya, klik <b>Minta saran</b> untuk melihat dampaknya, lalu klik <b>Simpan</b>.', 'adm-aturan-1'],
            ]],
            ['bt-cara-ambil', 'Cara memeriksa pengambilan data dan kredit', 'pengambilan data scraping sumber gagal kredit jadwal data masuk platform', 'admin-pengambilan', [
                ['Klik menu <b>Sistem</b>, tab <b>Pengambilan data</b>.', 'Tiap kotak adalah satu platform. Kotak merah berarti pengambilannya bermasalah. Klik <b>Periksa sumber</b>.', 'adm-ambil-1'],
                ['Tab <b>Kredit</b> menunjukkan pemakaian dan sisa kredit bulan ini.', null, 'adm-kredit-1'],
                ['Tab <b>Data masuk</b> menunjukkan jumlah data per hari dan porsi tiap platform.', null, 'adm-data-1'],
            ]],
            ['bt-cara-arsip', 'Cara mengubah batas waktu tiket dan arsip', 'batas waktu respons sla pengingat arsip hapus data lama bonus', 'admin-arsip', [
                ['Klik menu <b>Sistem</b>, tab <b>Tiket & arsip</b>.', 'Batas waktu respons ada di bagian <b>Penanganan tiket</b>. Ubah angkanya, lalu klik <b>Simpan</b>.', 'adm-arsip-1'],
            ]],
            ['bt-cara-ai', 'Cara memantau Autonomus', 'autonomus mesin penilai penilaian kedua kuota batas harian', 'admin-konfigurasi-ai', [
                ['Klik menu <b>Sistem</b>, tab <b>Autonomus</b>.', 'Lihat hasil penilaian kedua 7 hari terakhir. Batas panggilan per hari diatur di bagian <b>Batas harian</b>.', 'adm-ai-1'],
            ]],
        ]],
    ];
    // Kelompok tanpa panduan yang boleh dilihat akun ini tidak ditampilkan.
    // Syarat: null (semua akun), kunci menu, satu hak, 'mabes', 'polda', atau daftar (cukup salah satu terpenuhi).
    // 'mabes' = Command Center Mabes: ia memvalidasi tiket lewat TiketService::hakUntuk, bukan lewat hak akun.
    // 'polda' = akun bercakupan Polda: semua akun Polda boleh mendisposisi (TiketService::hakUntuk).
    $penugasan = auth()->user()->perananAktif();
    $akunMabes = $penugasan->contains(fn ($item) => $item->peran === \App\Enums\PeranKode::CommandCenter && $item->cakupan->jenis === 'mabes');
    $akunPolda = $penugasan->contains(fn ($item) => $item->cakupan->jenis === 'polda');
    $bolehPanduan = function ($syarat) use ($menuSaya, $akunMabes, $akunPolda) {
        foreach ($syarat === null ? [] : (is_array($syarat) ? $syarat : [$syarat]) as $satu) {
            if ($satu instanceof \App\Enums\Hak ? auth()->user()->punyaHak($satu) : match ($satu) { 'mabes' => $akunMabes, 'polda' => $akunPolda, default => isset($menuSaya[$satu]) }) {
                return true;
            }
        }

        return $syarat === null;
    };
    $kelompok = array_filter(array_map(fn ($k) => [$k[0], array_filter($k[1], fn ($g) => $bolehPanduan($g[3]))], $kelompok), fn ($k) => $k[1]);
    $adaPanduan = array_flip(array_merge(...array_map(fn ($k) => array_column($k[1], 0), array_values($kelompok))));
  @endphp
  {{-- Bilah cari yang sama dengan halaman lain (kartu putih, menempel di atas saat digulir); 4 Des 2026: kotak polos ikut hilang saat digulir. --}}
  <section class="fd-toolbar fd-card" aria-label="Cari panduan">
    <div class="fd-search-row" role="search">
      <span class="fd-search">
        <svg class="icon" aria-hidden="true" width="18" height="18"><use href="#ic-search"/></svg>
        <label for="bt-cari-kotak" class="fd-sr">Cari panduan</label>
        <input type="search" id="bt-cari-kotak" placeholder="Cari cara, mis. membuat tiket" autocomplete="off">
      </span>
    </div>
    <p class="bt-sub" id="bt-cari-kosong" hidden>Tidak ketemu. Coba kata lain, misalnya: tiket, sentimen, laporan, poin.</p>
  </section>

  <section class="fd-card ev-kartu" id="bt-alur" aria-labelledby="bt-alur-judul" data-bt-cari>
    <div class="ev-kepala"><h2 id="bt-alur-judul">Alur kerja dari sentimen sampai tiket selesai</h2></div>
    <div class="bt-alur">
      @if (isset($adaPanduan['bt-cara-alert']))<a href="#bt-cara-alert"><b>1</b>Sentimen diperiksa</a>@else<span><b>1</b>Sentimen diperiksa</span>@endif
      @if (isset($adaPanduan['bt-cara-tiket']))<a href="#bt-cara-tiket"><b>2</b>Tiket dibuat</a>@else<span><b>2</b>Tiket dibuat</span>@endif
      @if (isset($adaPanduan['bt-cara-tangani']))<a href="#bt-cara-tangani"><b>3</b>Satuan menangani</a>@else<span><b>3</b>Satuan menangani</span>@endif
      @if (isset($adaPanduan['bt-cara-tutup']))<a href="#bt-cara-tutup"><b>4</b>Tiket ditutup</a>@else<span><b>4</b>Tiket ditutup</span>@endif
    </div>
    <p class="bt-sub">Kotak biru bisa diklik untuk melihat caranya. Kotak abu-abu dikerjakan akun lain. Panduan di bawah hanya berisi hal yang bisa dikerjakan akun Anda.</p>
  </section>

  @foreach ($kelompok as [$namaKelompok, $daftar])
    <h2 class="bt-tanya-judul">{{ $namaKelompok }}</h2>
    @foreach ($daftar as [$id, $judul, $kata, , $langkah])
      <details class="fd-card ev-kartu bt-tanya" id="{{ $id }}" data-bt-cari="{{ $kata }}">
        <summary><h2>{{ $judul }}</h2><span class="bt-jumlah">{{ count($langkah) }} langkah</span></summary>
        <div class="bt-tanya-isi">
          <ol class="bt-langkah">
            @foreach ($langkah as [$perintah, $ket])
              <li>
                <b>{!! $perintah !!}</b>
                @if ($ket)<span>{!! $ket !!}</span>@endif
              </li>
            @endforeach
          </ol>
          @if (in_array($id, ['bt-cara-tangani', 'bt-cara-tutup', 'bt-cara-kembali', 'bt-cara-alih'], true))<p class="bt-ubah"><b>Tombol tidak muncul?</b> Biasanya status tiket, peran, atau cakupan wilayah akun Anda belum sesuai untuk langkah itu.</p>@endif
        </div>
      </details>
    @endforeach
  @endforeach

  <h2 class="bt-tanya-judul">Penjelasan angka dan setelan</h2>

  @php
    $bobotSkor = \App\Services\Ews\SkorEws::bobot();
    $ambangLevel = app(\App\Services\Ews\SkorEws::class)->ambangAktif();
    $ah = $par->aturan('hasil');
    $naikKe = $ah['gagal_dari_bawah'] === 'tinggi' ? 'Tinggi atau Kritis' : 'Kritis';
    $bahanSkor = [
        ['Narasi', 'seberapa keras isi postingan negatifnya', $bobotSkor['narasi']],
        ['Komentar', 'banyaknya komentar negatif', $bobotSkor['komentar']],
        ['Tayangan', 'penuh pada '.$angka($par->nilai('tinggi_tayangan')).' tayangan', $bobotSkor['tayangan']],
        ['Interaksi', 'penuh pada '.$angka($ambangLevel['tinggi']).' interaksi', $bobotSkor['share']],
    ];
  @endphp
  <details class="fd-card ev-kartu bt-tanya" id="bt-skor" data-bt-cari="skor level viral rendah sedang tinggi kritis bobot">
    <summary><h2 id="bt-skor-judul">Bagaimana skor dan level sentimen dihitung?</h2></summary>
    <div class="bt-tanya-isi">
    <h3>Skor Potensi Viral (0 sampai 100%) dibentuk dari empat hal</h3>
    <div class="bt-bobot">
      @foreach ($bahanSkor as [$nama, $ket, $bobot])
        <div><b>{{ $nama }}</b><small>{{ $ket }}</small></div><span class="bt-bar" style="--p:{{ round($bobot * 100) }}%"></span><strong>{{ round($bobot * 100) }}%</strong>
      @endforeach
    </div>
    {{-- Level data negatif dari peringkat nasional (LevelOtomatis::terapkanPeringkat, 8 Desember 2026). --}}
    @php $jatah = \App\Services\Ews\LevelOtomatis::JATAH; @endphp
    <h3>Level ditentukan dari peringkat skor</h3>
    <p>Semua data negatif se-Indonesia diurutkan dari skor tertinggi, lalu dibagi:</p>
    <div class="bt-level">
      <div class="is-kritis"><b>Kritis</b><span>{{ $jatah['kritis'] }}% teratas.</span></div>
      <div class="is-tinggi"><b>Tinggi</b><span>{{ $jatah['tinggi'] }}% berikutnya.</span></div>
      <div class="is-sedang"><b>Sedang</b><span>{{ 100 - array_sum($jatah) }}% berikutnya.</span></div>
      <div class="is-rendah"><b>Rendah</b><span>{{ $jatah['rendah'] }}% terbawah.</span></div>
    </div>
    <div class="ev-tabel-wrap">
      <table class="ev-tabel ev-tabel-kecil">
        <thead><tr><th scope="col">Keadaan khusus</th><th scope="col">Akibatnya</th></tr></thead>
        <tbody>
          <tr><td>Skor sama</td><td>Dibagi dengan urutan acak yang tetap, bukan menurut waktu, supaya tiap hari dan tiap Polda kebagian tiap level.</td></tr>
          <tr><td>Data lain masuk dengan skor lebih tinggi</td><td>Level sebuah data bisa turun walau datanya sendiri tidak berubah.</td></tr>
          <tr><td>Sentimen positif atau netral</td><td>Cukup diketahui, tanpa level.</td></tr>
          <tr><td>Salah satu data skor tidak ada</td><td>Bagian itu tidak ikut dihitung.</td></tr>
        </tbody>
      </table>
    </div>
    <p class="bt-ubah">Bobot skor diubah di {!! $menu('admin-parameter') !!}, langkah 1. {{ $siapa('admin-parameter') }}</p>
    </div>
  </details>

  <details class="fd-card ev-kartu bt-tanya" id="bt-urutan" data-bt-cari="urutan prioritas didahulukan saran perkiraan">
    <summary><h2 id="bt-urutan-judul">Kenapa satu sentimen didahulukan dari yang lain?</h2></summary>
    <div class="bt-tanya-isi">
    <h3>Urutan di {!! $menu('ringkasan') !!} dihitung dari empat hal</h3>
    <div class="bt-bobot">
      @foreach ($par->bobotUrutan() as [$label, $bobot])
        <div><b>{{ $label }}</b></div><span class="bt-bar" style="--p:{{ round($bobot * 100) }}%"></span><strong>{{ round($bobot * 100) }}%</strong>
      @endforeach
    </div>
    <p class="bt-sub">Makin besar persennya, makin besar pengaruhnya. Sentimen dengan jumlah nilai terbesar ada di urutan pertama.</p>
    <h3>Arti saran sistem di tiap sentimen</h3>
    <div class="ev-tabel-wrap">
      <table class="ev-tabel ev-tabel-kecil">
        <thead><tr><th scope="col">Saran</th><th scope="col">Artinya</th></tr></thead>
        <tbody>
          <tr><td><b>Tangani sekarang</b></td><td>Skor diperkirakan naik ke level berikutnya, atau masih naik saat sudah Tinggi atau Kritis.</td></tr>
          <tr><td><b>Pantau ketat</b></td><td>Skor mulai naik.</td></tr>
          <tr><td><b>Mereda</b></td><td>Skor turun atau sudah melewati puncak.</td></tr>
          <tr><td><b>Tertahan</b></td><td>Skor tidak bergerak.</td></tr>
        </tbody>
      </table>
    </div>
    <p class="bt-sub">Perkiraan dibuat dari kecepatan naik skor dua jam terakhir, diteruskan {{ \App\Services\Keputusan\LacakLevel::JAM_PRAKIRAAN }} jam ke depan. Bisa meleset.</p>
    <p class="bt-ubah">Bobot urutan diubah di {!! $menu('admin-aturan') !!}. {{ $siapa('admin-aturan') }} Cara perkiraan tidak bisa diubah lewat menu.</p>
    </div>
  </details>

  <details class="fd-card ev-kartu bt-tanya" id="bt-hasil" data-bt-cari="hasil berhasil gagal dimaklumi nilai">
    <summary><h2 id="bt-hasil-judul">Bagaimana hasil penanganan tiket dinilai?</h2></summary>
    <div class="bt-tanya-isi">
    <p class="bt-sub">Level sentimen saat tiket dibuat dibandingkan dengan levelnya saat tiket ditutup.</p>
    <div class="ev-tabel-wrap">
      <table class="ev-tabel">
        <thead><tr><th scope="col">Hasil</th><th scope="col">Level saat tiket dibuat</th><th scope="col">Sampai tiket ditutup</th></tr></thead>
        <tbody>
          <tr><td data-label="Hasil" rowspan="3"><span class="bt-cip is-rendah">Berhasil</span></td><td data-label="Saat dibuat">Rendah atau Sedang</td><td data-label="Sampai ditutup">Tidak naik ke {{ $naikKe }}</td></tr>
          <tr><td data-label="Saat dibuat">Tinggi</td><td data-label="Sampai ditutup">Turun ke {{ ucfirst($ah['berhasil_tinggi']) }}</td></tr>
          <tr><td data-label="Saat dibuat">Kritis</td><td data-label="Sampai ditutup">Turun ke {{ ucfirst($ah['berhasil_kritis']) }}</td></tr>
          <tr><td data-label="Hasil" rowspan="2"><span class="bt-cip is-kritis">Gagal</span></td><td data-label="Saat dibuat">Rendah atau Sedang</td><td data-label="Sampai ditutup">Naik ke {{ $naikKe }}</td></tr>
          <tr><td data-label="Saat dibuat">Tinggi</td><td data-label="Sampai ditutup">Naik ke Kritis</td></tr>
          <tr><td data-label="Hasil"><span class="bt-cip is-sedang">Dimaklumi</span></td><td data-label="Saat dibuat">Kritis</td><td data-label="Sampai ditutup">Tidak turun ke {{ ucfirst($ah['berhasil_kritis']) }}</td></tr>
          <tr><td data-label="Hasil"><span class="bt-cip">Tidak dihitung</span></td><td data-label="Saat dibuat">Selain di atas</td><td data-label="Sampai ditutup">Misalnya Tinggi yang tetap Tinggi</td></tr>
          <tr><td data-label="Hasil"><span class="bt-cip">Berjalan</span></td><td data-label="Saat dibuat">Level apa pun</td><td data-label="Sampai ditutup">Tiket belum ditutup</td></tr>
        </tbody>
      </table>
    </div>
    <p class="bt-sub"><b>Ketepatan level</b>: sentimen yang dikirim sebagai peringatan dini dihitung tepat, yang ditandai tidak relevan dihitung salah.</p>
    <p class="bt-ubah">Diubah di {!! $menu('admin-aturan') !!}. Tiket yang sudah ditutup tetap memakai hasil lamanya. Angkanya ada di {!! $menu('ringkasan') !!}@if (isset($semuaMenu['keputusan'])) dan {!! $menu('keputusan') !!} (tingkat Mabes)@endif.</p>
    </div>
  </details>

  <details class="fd-card ev-kartu bt-tanya" id="bt-poin" data-bt-cari="poin indeks kinerja kpi nilai bonus">
    <summary><h2 id="bt-poin-judul">Bagaimana poin di Indeks Kinerja dihitung?</h2></summary>
    <div class="bt-tanya-isi">
    <h3>Poin respons</h3>
    <p class="bt-sub">Dihitung dari tiket ditugaskan ke satuan sampai ditutup. Poin masuk setelah tiket ditutup.</p>
    <div class="ev-tabel-wrap">
      <table class="ev-tabel ev-tabel-kecil">
        <thead><tr><th scope="col">Lama sampai ditutup</th><th scope="col" class="num">Poin</th></tr></thead>
        <tbody>
          @foreach ($par->poin('poin_respons') as $b)
            <tr><td>{{ $b['label'] }}</td><td class="num">{{ $poin($b['poin']) }}</td></tr>
          @endforeach
          <tr><td>Lebih lama dari itu</td><td class="num">{{ $poin($par->poin('poin_di_atas_tiga_jam')) }}</td></tr>
          <tr><td>Ditangani bersama penggiat media (bonus)</td><td class="num">{{ $poin($par->nilai('bonus_kolaborasi')) }}</td></tr>
        </tbody>
      </table>
    </div>
    <h3>Poin penyelesaian</h3>
    <p class="bt-sub">Untuk satuan yang menerima link penanganan, dihitung dari link dibuat sampai bukti penyelesaian diunggah.</p>
    <div class="ev-tabel-wrap">
      <table class="ev-tabel ev-tabel-kecil">
        <thead><tr><th scope="col">Selesai dalam</th><th scope="col" class="num">Poin</th></tr></thead>
        <tbody>
          @foreach ($par->poin('poin_penyelesaian') as $b)
            <tr><td>Paling lama {{ $menit($b['maks_menit']) }}</td><td class="num">{{ $poin($b['poin']) }}</td></tr>
          @endforeach
          <tr><td>Lewat dari itu atau tidak selesai</td><td class="num">{{ $poin($par->poin('poin_penyelesaian_lewat')) }}</td></tr>
        </tbody>
      </table>
    </div>
    <p class="bt-sub">Satuan penerima link juga mendapat poin respons dari bukti pertamanya. Yang tidak mengunggah bukti tercatat tanpa respons.</p>
    <p class="bt-ubah">Tabel poin diubah di {!! $menu('admin-aturan') !!}, bonus kolaborasi di {!! $menu('admin-arsip') !!}. Poin tiket yang sudah ditutup tidak ikut berubah.</p>
    </div>
  </details>

  <details class="fd-card ev-kartu bt-tanya" id="bt-ubah" data-bt-cari="ubah setelan pengaturan menu sandi akun">
    <summary><h2 id="bt-ubah-judul">Mau mengubah setelan, buka menu mana?</h2></summary>
    <div class="bt-tanya-isi">
    <div class="ev-tabel-wrap">
      <table class="ev-tabel">
        <thead><tr><th scope="col">Yang diubah</th><th scope="col">Menu</th><th scope="col">Siapa yang boleh</th></tr></thead>
        <tbody>
          @foreach ($ubah as [$apa, $kunci, $tab])
            <tr><td data-label="Yang diubah">{{ $apa }}</td><td data-label="Menu">{!! $menu($kunci, $tab) !!}</td><td data-label="Siapa yang boleh">{{ $siapa($kunci) }}</td></tr>
          @endforeach
          <tr><td data-label="Yang diubah">Kata sandi dan zona waktu akun sendiri</td><td data-label="Menu"><b>Nama Anda di bawah menu</b></td><td data-label="Siapa yang boleh">Semua akun.</td></tr>
        </tbody>
      </table>
    </div>
    <p>Perubahan bobot skor, aturan level, bobot urutan, tabel poin, dan aturan hasil penanganan berlaku untuk semua Polda.</p>
    </div>
  </details>
</div>
<script>
  (function () {
    // Tautan ke satu jawaban (#bt-skor dan seterusnya) langsung membukanya.
    function buka() { var d = location.hash && document.querySelector('details' + location.hash); if (d) { d.hidden = false; d.open = true; d.scrollIntoView(); } }
    window.addEventListener('hashchange', buka); buka();
    // Cari: semua kata yang diketik harus ada di judul, isi, atau kata bantu. Bila hasilnya satu, langsung dibuka.
    var kotak = document.getElementById('bt-cari-kotak'), butir = [].slice.call(document.querySelectorAll('[data-bt-cari]'));
    kotak.addEventListener('input', function () {
      var kata = kotak.value.toLowerCase().split(/\s+/).filter(Boolean), cocok = [];
      butir.forEach(function (b) {
        var teks = (b.textContent + ' ' + b.getAttribute('data-bt-cari')).toLowerCase();
        var ya = kata.every(function (k) { return teks.indexOf(k) > -1; });
        b.hidden = !ya; if (ya) cocok.push(b);
      });
      document.querySelectorAll('.bt-tanya-judul').forEach(function (j) { j.hidden = kata.length > 0; });
      document.getElementById('bt-cari-kosong').hidden = cocok.length > 0;
      // Yang dibuka: satu-satunya hasil, atau satu-satunya yang judul atau kata bantunya memuat semua kata.
      var rinci = cocok.filter(function (b) { return b.tagName === 'DETAILS'; });
      var judul = rinci.filter(function (b) { var j = (b.querySelector('summary').textContent + ' ' + b.getAttribute('data-bt-cari')).toLowerCase(); return kata.every(function (k) { return j.indexOf(k) > -1; }); });
      var pilih = rinci.length === 1 ? rinci[0] : (judul.length === 1 ? judul[0] : null);
      butir.forEach(function (b) { if (b.tagName === 'DETAILS') b.open = kata.length > 0 && b === pilih; });
      // Bilah cari menempel, jadi saat mengetik di tengah halaman hasilnya dibawa ke atas.
      kotak.closest('.bt').scrollIntoView();
    });
  })();
</script>
@endsection
