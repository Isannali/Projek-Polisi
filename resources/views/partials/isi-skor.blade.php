{{-- Cara skor Potensi Viral dan level dihitung, dengan angka dari parameter aktif. Dipakai pop-up di halaman Alert/Topik dan halaman Bantuan. --}}
@php
  $par = app(\App\Services\Konfigurasi\ParameterService::class);
  $bobotSkor = \App\Services\Ews\SkorEws::bobot();
  $ambangLevel = app(\App\Services\Ews\SkorEws::class)->ambangAktif();
  $persen = fn ($n) => number_format($n * 100, 0, ',', '.').'%';
@endphp
  <p><strong>Skor Potensi Viral 0 sampai 100%</strong>. Skor naik bila narasi negatif postingan makin keras, komentar negatifnya makin banyak, serta interaksi dan tayangannya makin besar.</p>
  <ul>
    <li>Narasi postingan negatif (dinilai Autonomus): bobot {{ $persen($bobotSkor['narasi']) }}. Keluhan ringan dihitung sepertiga, keluhan serius dua pertiga, perkara berat penuh.</li>
    <li>Komentar negatif: bobot {{ $persen($bobotSkor['komentar']) }}.</li>
    <li>Tayangan postingan negatif: bobot {{ $persen($bobotSkor['tayangan']) }}. Nilainya penuh pada {{ number_format((int) $par->nilai('tinggi_tayangan'), 0, ',', '.') }} tayangan.</li>
    <li>Interaksi postingan negatif (suka, komentar, dan share): bobot {{ $persen($bobotSkor['share']) }}. Nilainya penuh pada {{ number_format($ambangLevel['tinggi'], 0, ',', '.') }} interaksi, jadi separuh jumlah itu bernilai separuh.</li>
  </ul>
  <p>Bagian yang tidak ada datanya tidak dihitung.</p>
  <p>{{ \App\Services\Ews\LevelOtomatis::keteranganPeringkat() }} Data dengan skor sama dibagi dengan urutan acak yang tetap, tidak menurut waktu. Sentimen positif dan netral cukup diketahui, tanpa level.</p>

  <h4 class="isi-skor-landasan">Kenapa aturannya begini</h4>
  <ul>
    <li><strong>Sentimen.</strong> Ukurannya citra Polri. Positif berisi prestasi, keberhasilan, penghargaan, atau apresiasi kepada Polri. Netral berisi kegiatan harian Polri yang disampaikan apa adanya, atau informasi yang tidak memuji dan tidak menyudutkan. Negatif berisi hal yang menyudutkan Polri (hujatan, fitnah, sindiran, tuduhan, keluhan) walaupun bagian lainnya memuji. Kabar kejahatan dan gangguan keamanan, seperti pembunuhan, begal, kerusuhan, penembakan, dan hoaks yang meresahkan, juga negatif. Kalau isinya polisi berhasil menangkap pelaku, nilainya positif. Musibah seperti kecelakaan dan bencana dinilai dari sikap terhadap polisi. Netral bila polisi hanya menangani. Negatif bila polisi disalahkan atau dianggap lambat. Kata "tewas" atau "korban jiwa" saja belum membuat negatif.</li>
    <li><strong>Nilai −3 hanya untuk perkara berat.</strong> Dengan nilai −3, bagian narasi dihitung penuh. Nilai ini dipakai untuk korban jiwa atau luka berat, kekerasan, kerusuhan, ajakan aksi massa, atau pelanggaran berat oleh aparat. Korban musibah seperti kecelakaan tidak termasuk, kecuali polisi dianggap lalai. Kata-kata keras saja belum cukup. Makian tanpa perkara berat paling jauh diberi −2. Kalau ragu, pilih −2 supaya peringkat teratas tidak penuh oleh hal yang belum genting.</li>
    <li><strong>Penilaian kedua.</strong> Yang dinilai dua kali hanya postingan yang paling berpengaruh pada level (−2, −3, atau penilaian yang ragu) dan sampel acak. Hasil penting jadi diperiksa ulang tanpa menghabiskan kuota harian.</li>
    <li><strong>Isi postingan berbobot paling besar ({{ $persen($bobotSkor['narasi']) }}).</strong> Isi postingan menentukan ada tidaknya masalah. Komentar menunjukkan reaksi publik, sedangkan interaksi dan tayangan menunjukkan seberapa jauh postingan menyebar.</li>
    <li><strong>Bobot dibagi ulang bila data tidak ada.</strong> Tidak semua platform memberi angka komentar atau tayangan. Bagian yang kosong tidak dianggap nol agar postingan dari platform itu tidak tampak lebih aman daripada kenyataannya.</li>
    <li><strong>Batas ramai {{ number_format($ambangLevel['tinggi'], 0, ',', '.') }} interaksi dan {{ number_format((int) $par->nilai('tinggi_tayangan'), 0, ',', '.') }} tayangan.</strong> Dengan batas ini skor juga memperhitungkan seberapa ramai postingannya.</li>
    <li><strong>Level mengikuti peringkat.</strong> Semua data negatif nasional diurutkan menurut skor lalu dibagi sesuai persentase di atas. Dengan begitu Kritis hanya berisi yang paling genting dan Rendah tetap terisi. Level sebuah data bisa bergeser saat data lain masuk.</li>
  </ul>
