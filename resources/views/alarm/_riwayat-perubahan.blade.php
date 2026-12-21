@foreach ($daftar as $x)
  <li>{{ $x['t']->timezone(\App\Support\Zona::nama())->translatedFormat('j M H.i') }} {{ \App\Support\Zona::label() }} &middot;
    @if ($x['level'])Level <span class="badge {{ $x['dari']->kelasBadge() }}">{{ $x['dari']->label() }}</span> &rarr; <span class="badge {{ $x['ke']->kelasBadge() }}">{{ $x['ke']->label() }}</span>@else Status {{ $x['dari']?->label() ?? '—' }} &rarr; {{ $x['ke']->label() }}@endif
    @if ($x['alasan']) &middot; {{ $x['alasan'] }}@endif &middot; {{ $x['oleh'] ?? 'Sistem' }}</li>
@endforeach
