{{-- Keadaan hitung ulang level di antrean (App\Jobs\HitungUlangLevel), supaya admin tahu kapan level baru sudah berlaku. --}}
@php
  $hitung = \App\Jobs\HitungUlangLevel::status();
  $jam = fn (?string $t) => $t ? \Illuminate\Support\Carbon::parse($t)->timezone(\App\Support\Zona::nama())->translatedFormat('d M H.i') : '';
  $angkaHitung = fn ($n) => number_format((int) $n, 0, ',', '.');
  // Tidak ada kemajuan 5 menit: worker antrean di server kemungkinan tidak berjalan.
  $macet = $hitung && in_array($hitung['keadaan'], ['menunggu', 'berjalan'], true)
    && \Illuminate\Support\Carbon::parse($hitung['diperbarui'])->lt(now()->subMinutes(5));
@endphp
@if ($hitung)
  <p class="sub" role="status" data-hitung-ulang="{{ $macet ? 'macet' : $hitung['keadaan'] }}">
    @if ($macet)
      Hitung ulang level sejak {{ $jam($hitung['mulai']) }} belum bergerak ({{ $angkaHitung($hitung['diproses']) }} sentimen). Proses di server sepertinya berhenti. Minta admin server memeriksanya.
    @elseif ($hitung['keadaan'] === 'menunggu')
      Hitung ulang level sedang menunggu giliran (disimpan {{ $jam($hitung['mulai']) }}).
    @elseif ($hitung['keadaan'] === 'berjalan')
      Hitung ulang level berjalan: {{ $angkaHitung($hitung['diproses']) }} sentimen sudah dihitung. Muat ulang halaman untuk melihat kemajuannya.
    @elseif ($hitung['keadaan'] === 'gagal')
      Hitung ulang level gagal setelah {{ $angkaHitung($hitung['diproses']) }} sentimen ({{ $jam($hitung['diperbarui']) }}). Simpan ulang, atau minta admin server memeriksanya.
    @else
      Hitung ulang level terakhir selesai {{ $jam($hitung['diperbarui']) }}: {{ $angkaHitung($hitung['diproses']) }} sentimen, {{ $angkaHitung($hitung['berubah']) }} berubah level atau skor.
    @endif
  </p>
@endif
