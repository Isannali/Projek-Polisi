{{-- Daftar centang postingan untuk laporan aduan; dimuat ke form lewat fetch. Tidak dicentang = semua. --}}
{{-- Urutan baris: tentang apa (uraian respon), isi postingannya, lalu asal dan nomor respon. --}}
@forelse ($pilihan as $p)
  <label class="lp-post"><input type="checkbox" name="tiket[]" value="{{ $p['id'] }}">
    <span><b>{{ $p['uraian'] ?: 'Tanpa uraian' }}</b>
      @if (filled($p['teks']))<q>{{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', $p['teks'])), 180) }}</q>@endif
      <small>{{ implode(' · ', array_filter([$p['akun'], $p['platform'], ucfirst($p['urgensi']), $p['polda'], $p['nomor']])) }}@if ($p['tautan']) · <a href="{{ $p['tautan'] }}" target="_blank" rel="noopener noreferrer">Lihat postingan ↗</a>@endif</small></span></label>
@empty
  <p class="lp-petunjuk">Tidak ada postingan pada waktu dan saringan ini.</p>
@endforelse
