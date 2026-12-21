@if (! empty($topik) && $topik['jumlah'] > 1)
<section class="ews-related" aria-labelledby="ews-topik-title">
  <h3 id="ews-topik-title">Topik: {{ $topik['judul'] }}</h3>
  <p>{{ $topik['jumlah'] }} postingan · {{ $topik['platform'] }} platform · {{ number_format($topik['engagement'], 0, ',', '.') }} interaksi · {{ number_format($topik['impresi'], 0, ',', '.') }} tayangan</p>
  <ol class="ews-topik-list">
    @foreach ($topik['baris']->take(10) as $baris)
      @php($s = $baris['sumber'])
      <li @class(['is-pendorong' => $s->id === $topik['pendorong']])>
        <div class="ews-topik-isi">
          <p class="ews-topik-meta"><b>{{ \App\Enums\Platform::label((string) $s->platform) }}@if ($s->akun) · {{ $s->akun }}@endif</b>
            @if ($s->id === $topik['awal'])<span class="ews-topik-tanda">Postingan awal yang terpantau</span>@endif
            @if ($s->id === $topik['pendorong'])<span class="ews-topik-tanda is-pendorong">Pendorong utama</span>@endif</p>
          <p class="ews-topik-teks">{{ \Illuminate\Support\Str::limit($s->teks, 140) }}</p>
          <p class="ews-topik-meta">{{ $s->diambil_pada?->timezone(\App\Support\Zona::nama())->translatedFormat('d M H.i') }} · {{ number_format($s->engagement, 0, ',', '.') }} interaksi</p>
        </div>
        @if ($s->tautanPublik())<a class="btn btn-sm btn-ghost ews-topik-sumber" href="{{ $s->tautanPublik() }}" target="_blank" rel="noopener noreferrer">Buka ↗</a>@endif
      </li>
    @endforeach
  </ol>
  <small>Postingan awal adalah postingan pertama yang ditemukan sistem. Belum tentu itu unggahan aslinya.</small>
</section>
@endif
