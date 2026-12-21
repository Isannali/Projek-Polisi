{{-- Tab halaman untuk menu yang menggabungkan beberapa halaman; rute lamanya tetap terbuka di sini. Halaman rincian (alamat bukan salah satu tab, mis. /tiket/12) tidak menampilkan strip. --}}
@if (($indukTab = \App\Support\Menu::tab(auth()->user())) && collect($indukTab['tab'])->contains(fn ($tab) => request()->is(ltrim($tab['url'], '/'))))
  @php $jumlahTab = \App\Support\Menu::jumlah(auth()->user()); @endphp
  <nav class="tab-halaman" aria-label="{{ $indukTab['label'] }}">
    @foreach ($indukTab['tab'] as $tab)
      <a href="{{ $tab['url'] }}" @if (\App\Support\Menu::aktif($tab)) aria-current="page" @endif>{{ $tab['label'] }}@if ($tab['hitung'] && ($jumlahTab[$tab['hitung']] ?? 0)) @php $n = $jumlahTab[$tab['hitung']]; $ket = number_format($n, 0, ',', '.').' '.\App\Support\Menu::keteranganHitung($tab['hitung']); @endphp<span class="count{{ $tab['merah'] ? ' red' : '' }}" title="{{ $ket }}" aria-label="{{ $ket }}" role="img">{{ number_format($n, 0, ',', '.') }}</span>@endif</a>
    @endforeach
  </nav>
@endif
