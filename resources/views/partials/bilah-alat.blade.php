{{-- Bilah alat gaya C (kartu putih lekat): cari + Filter + Urutkan. Pakai: @include('partials.bilah-alat', ['aksi' => '/tiket', 'q' => $q, 'placeholder' => 'Cari respon…', 'jumlahFilter' => 1, 'urut' => $urut, 'opsiUrut' => ['baru' => 'Terbaru'], 'tersembunyi' => ['status' => 'aktif'], 'filterView' => 'tiket._filter', 'filterData' => [...], 'aturUlang' => $url, 'pilView' => 'tiket._pil']). filter (HTML) dapat menggantikan filterView; pilView = baris pil opsional; tambahanView = partial opsional dengan $bagian 'tombol' (sebelum Cari) dan 'setup' (baris di bawah pencarian). --}}
@php $idAlat = 'ba-'.substr(md5($aksi), 0, 6); @endphp
<section class="fd-toolbar fd-card" aria-label="Cari, saring, dan urutkan">
  <form method="get" action="{{ $aksi }}" role="search" class="fd-search-row">
    @foreach (array_filter($tersembunyi ?? [], fn ($v) => $v !== null && $v !== '') as $nama => $nilai)<input type="hidden" name="{{ $nama }}" value="{{ $nilai }}">@endforeach
    <span class="fd-search">
      <svg class="icon" aria-hidden="true" width="18" height="18"><use href="#ic-search"/></svg>
      <label for="{{ $idAlat }}-q" class="fd-sr">{{ rtrim($placeholder ?? 'Cari', '…') }}</label>
      <input id="{{ $idAlat }}-q" type="search" name="q" value="{{ $q ?? '' }}" maxlength="120" placeholder="{{ $placeholder ?? 'Cari…' }}">
    </span>
    @if (isset($filterView) || isset($filter))
      <details class="fd-filter">
        <summary class="fd-btn-outline">Filter @if ($jumlahFilter ?? 0)<span class="fd-badge">{{ $jumlahFilter }}</span>@endif</summary>
        <div class="fd-filter-panel">
          @isset($filterView)@include($filterView, $filterData ?? [])@else{!! $filter !!}@endisset
          <button type="submit" class="fd-btn fd-btn-primary">Terapkan</button>
          @if (($jumlahFilter ?? 0) && filled($aturUlang ?? null))<a class="fd-btn-outline" href="{{ $aturUlang }}">Atur ulang filter</a>@endif
        </div>
      </details>
    @endif
    @if (! empty($opsiUrut))
      <label for="{{ $idAlat }}-urut" class="fd-urut-label">Urutkan</label>
      <select id="{{ $idAlat }}-urut" name="urut" class="fd-select" onchange="this.form.requestSubmit()">
        @foreach ($opsiUrut as $kode => $label)<option value="{{ $kode }}" @selected((string) ($urut ?? '') === (string) $kode)>{{ $label }}</option>@endforeach
      </select>
    @endif
    @if (! empty($tambahanView))@include($tambahanView, ['bagian' => 'tombol'])@endif
    <button type="submit" class="fd-btn fd-btn-primary fd-cari-btn">Cari</button>
  </form>
  @if (! empty($tambahanView))@include($tambahanView, ['bagian' => 'setup'])@endif
  @isset($pilView)<div class="fd-pill-row">@include($pilView, $pilData ?? [])</div>@endisset
</section>
