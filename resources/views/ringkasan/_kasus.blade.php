{{-- Ringkasan satu data di dialog Topik teramai (8 Des 2026). Baca saja: verifikasi, peringatan dini, dan tiket ada di /alarm setelah "Lanjut penanganan". --}}
@php
  $negatif = $isu->negatif();
  $labelBukanNegatif = $isu->statusSentimen() === 'belum_dinilai' ? 'Belum dinilai' : 'Cukup diketahui';
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
@endphp
<div class="pc-kepala"><div>
  <h2>{{ $isu->judul() }}</h2>
  <p><span class="badge {{ $negatif ? $isu->level->kelasBadge() : 'badge-neutral' }}">{{ $negatif ? $isu->level->label() : $labelBukanNegatif }}</span> AL-{{ str_pad((string) $isu->id, 6, '0', STR_PAD_LEFT) }} · {{ $isu->status_verifikasi->label() }}@if ($isu->dihitung_pada) · {{ $isu->dihitung_pada->copy()->setTimezone(\App\Support\Zona::nama())->translatedFormat('d M Y, H.i').' '.\App\Support\Zona::label() }}@endif</p>
</div></div>
<div class="rk-angka-tiga">
  @if ($belumDinilai)
    <div><span>Skor Potensi Viral</span><strong class="is-teks" title="Sentimen postingan belum dinilai Autonomus, jadi skornya belum bisa dihitung.">Belum dinilai</strong></div>
    <div><span>Sentimen negatif</span><strong class="is-teks">Belum dinilai</strong></div>
  @else
    <div><span>Skor Potensi Viral</span><strong>{{ $angka($isu->skor) }}<small>%</small></strong></div>
    <div><span>Sentimen negatif</span><strong>{{ $persenNegatif !== null ? $persenNegatif.'%' : '—' }}</strong></div>
  @endif
  <div><span>Interaksi</span><strong>{{ $angka($engagement) }}</strong></div>
</div>
<dl class="rk-ks-fakta">
  <div><dt>Wilayah</dt><dd>{{ $namaWilayah ?? 'Semua wilayah' }}</dd></div>
  <div><dt>Sumber</dt><dd>{{ $platformKonten->isNotEmpty() ? $platformKonten->map(fn ($n, $p) => \App\Enums\Platform::label($p).' '.$angka($n))->implode(' · ') : 'Belum ada sumber' }}</dd></div>
  <div><dt>Topik</dt><dd>{{ $isu->labelTopik('Belum ditetapkan') }}</dd></div>
</dl>
@if ($konten->isNotEmpty())
  <h3 class="rk-alert-sub">{{ $konten->count() > 3 ? 'Postingan paling ramai · 3 dari '.$angka($konten->count()) : 'Postingan · '.$konten->count() }}</h3>
  <ol class="rk-tt-daftar">
    @foreach ($konten->take(3) as $k)
      <li><span class="rk-tt-plat">{{ \App\Enums\Platform::label((string) $k->platform) }}</span><span class="rk-tt-teks">{{ filled($k->ringkasan_ai) ? $k->ringkasan_ai : \Illuminate\Support\Str::limit(trim((string) $k->teks), 200) }}</span>@if ($k->tautanPublik())<a href="{{ $k->tautanPublik() }}" target="_blank" rel="noopener noreferrer">Buka</a>@endif</li>
    @endforeach
  </ol>
@endif
