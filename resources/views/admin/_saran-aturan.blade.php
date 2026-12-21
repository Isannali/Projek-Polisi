{{-- Hasil "Minta saran" untuk satu jenis aturan ($jenis); dipakai Sistem › Alert (urutan) dan Sistem › Poin & respon. --}}
@if (($saran['jenis'] ?? null) === $jenis)
  <div class="at-saran" role="status">
    <h4>Perkiraan hasil kalau isian ini dipakai pada data yang sama <span class="bobot-label">Belum disimpan</span></h4>
    @if ($saran['sama'])
      <p>Isian ini sama dengan yang berlaku sekarang. Ubah salah satu angka untuk melihat dampaknya.</p>
    @else
      <table class="at-tabel">
        <thead><tr><th scope="col">Ukuran</th><th scope="col">Sekarang</th><th scope="col">Sesudah</th></tr></thead>
        <tbody>
          @foreach ($saran['sebelum'] as $label => $nilai)
            <tr><td>{{ $label }}</td><td>{{ $nilai }}</td><td><b>{{ $saran['sesudah'][$label] ?? '-' }}</b></td></tr>
          @endforeach
        </tbody>
      </table>
      @if ($saran['teks'])
        <p><b>Saran Autonomus.</b> {{ $saran['teks'] }}</p>
      @elseif ($saran['ai_aktif'])
        <p>Saran Autonomus belum bisa dibuat (kuota habis atau Autonomus tidak menjawab). Angka di atas tetap berlaku.</p>
      @else
        <p>Autonomus belum diaktifkan, jadi tidak ada saran tertulis. Angka di atas tetap dihitung sistem.</p>
      @endif
    @endif
  </div>
@endif
