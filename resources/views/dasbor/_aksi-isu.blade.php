{{-- Aksi satu alert (sumber data) di kartu topik Ringkasan. --}}
<span class="fd-data-aksi">
  @if (! empty($scrapNow) && $i->kata_kunci_id && $scrapNow['aktif'] && ! $scrapNow['menunggu'])
    <form method="post" action="/isu/{{ $i->id }}/scrap-now" onsubmit="return confirm('Jalankan pengambilan data sekarang? Proses ini memakai kredit pengambilan.')">@csrf<button type="submit" class="fd-link" title="Ambil ulang data untuk kata kunci sumber data ini"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px;margin-right:4px"><path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4v7h-7"/></svg>Scrap topik ini</button></form>
  @endif
  @if ($bolehIsu)<a class="fd-link" href="{{ route('isu.laporan.pdf', $i->id) }}">Unduh PDF</a>@endif
  @if ($pengguna->punyaHak(\App\Enums\Hak::MenuAlarm))<a class="fd-link" href="/alarm?id={{ $i->id }}">Lihat sentimen</a>@endif
</span>
