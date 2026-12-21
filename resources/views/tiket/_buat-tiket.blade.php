@pushOnce('kepala', 'u-tiket-css')
<link rel="stylesheet" href="/assets/css/u-tiket.css?v={{ filemtime(public_path('assets/css/u-tiket.css')) }}">
@endPushOnce
@php
  $pengguna = auth()->user();
  $commandCenter = $pengguna->punyaHak(\App\Enums\Hak::TiketBuat);
  $operator = $pengguna->punyaHak(\App\Enums\Hak::IsuVerifikasi);
  $wilayahFilter = $wilayahEws ?? null;
  $tautanEws = fn (array $filter) => '/alarm?'.http_build_query(array_filter($filter, fn ($nilai) => $nilai !== null && $nilai !== ''));
@endphp

@if (($operator || $commandCenter) && $pengguna->punyaHak(\App\Enums\Hak::MenuAlarm))
  <section class="card panel tk-u-buat" aria-labelledby="buat-tiket-title">
    <div class="tk-u-buat-ket">
      <h3 id="buat-tiket-title">Buat tiket</h3>
      @if ($commandCenter)
        <p class="sub">Pilih sentimen yang belum memiliki tiket, periksa, lalu kirim.</p>
      @else
        <p class="sub">Operator Pemantau menyaring sentimen. Mabes memeriksa dan mengirim tiket.</p>
      @endif
    </div>
    @if ($commandCenter)
      <a class="btn btn-primary fd-btn fd-btn-primary" href="{{ $tautanEws(['siap_tiket' => 1, 'wilayah' => $wilayahFilter]) }}">Pilih sentimen</a>
    @else
      <a class="btn btn-primary fd-btn fd-btn-primary" href="{{ $tautanEws(['verifikasi' => 'menunggu', 'wilayah' => $wilayahFilter]) }}">Verifikasi sentimen</a>
    @endif
  </section>
@endif
