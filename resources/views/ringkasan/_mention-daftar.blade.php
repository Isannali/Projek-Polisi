{{-- Daftar mention akun resmi per satuan ($men dari DashboardService::mentionAkunResmi); dipakai dialog Sentimen dan halaman Mention base. Perlu $angka dan $bolehAlarm.
     $tautanBuka (hanya Mention base) menambah tautan "Lihat semua"/"Tampilkan 50 lagi" bila isinya belum tampil semua. --}}
@if ($men['daftar'] === [])
  <p class="pc-kosong">Belum ada postingan atau komentar yang men-tag akun resmi pada periode ini.</p>
@else
  {{-- Tanda per baris (10 Des 2026): sentimen ditulis, bukan titik warna; level hanya untuk postingan negatif (komentar tanpa level).
       'lain' = tidak terkait Polri, kosong = belum dinilai Autonomus. Warna dari kelas badge bersama (tokens.css). --}}
  @php
    $labelSen = ['negatif' => 'Negatif', 'netral' => 'Netral', 'positif' => 'Positif', 'lain' => 'Tidak terkait'];
    $kelasSen = ['negatif' => 'badge-critical', 'positif' => 'badge-low'];
  @endphp
  {{-- Mention base ($tautanBuka) memuat kalimat ini di keterangan yang dilipat. --}}
  @unless (isset($tautanBuka))<p class="pc-catatan">Tanda di tiap baris menunjukkan sentimennya. Postingan negatif juga diberi level: Kritis, Tinggi, Sedang, atau Rendah.</p>@endunless
  <div class="rk-mn">
    @foreach ($men['daftar'] as $m)
      <div class="rk-mn-blok" id="mn-{{ $m['id'] ?? 'kapolri' }}">
        <div class="rk-mn-kepala">@if ($bolehAlarm)<a class="rk-mn-label" href="{{ $m['tautan'] }}">{{ $m['nama'] }}</a>@else<span class="rk-mn-label">{{ $m['nama'] }}</span>@endif<small>{{ $angka($m['jumlah']) }} mention · {{ $m['jumlah'] > 0 ? (int) round($m['negatif'] / $m['jumlah'] * 100) : 0 }}% negatif</small></div>
        @if ($m['contoh'] !== [])
          <ul class="rk-mn-daftar">
            @foreach ($m['contoh'] as $c)
              <li><span class="rk-mn-pf">{{ match ($c['platform']) { 'media_online' => 'Berita', 'facebook_group' => 'Facebook', default => \App\Enums\Platform::label($c['platform']) } }}</span><span class="rk-mn-tanda"><b class="{{ $kelasSen[$c['sentimen']] ?? 'badge-neutral' }}"@if ($c['sentimen'] === 'lain') title="Tidak terkait Polri"@endif>{{ $labelSen[$c['sentimen']] ?? 'Belum dinilai' }}</b>@if ($c['level'] ?? null)<b class="{{ $c['level']->kelasBadge() }}" title="Level {{ $c['level']->label() }}">{{ $c['level']->label() }}</b>@endif</span><span class="rk-mn-teks">{{ $c['teks'] }}</span>@if ($c['tautan'])<a class="pc-tautan" href="{{ $c['tautan'] }}" target="_blank" rel="noopener">Buka</a>@endif</li>
            @endforeach
          </ul>
        @endif
        @isset($tautanBuka)
          @php $kunci = (string) ($m['id'] ?? 'kapolri'); $dibuka = $kunci === ($buka ?? null); $tampak = count($m['contoh']); @endphp
          {{-- Yang dibuka berhenti saat isinya kurang dari yang diminta (isi kosong tidak ditampilkan, jadi bisa di bawah jumlah). --}}
          @if ($dibuka ? $tampak >= $bukaN && $tampak < $m['jumlah'] : $tampak < $m['jumlah'])
            <p class="rk-mn-semua"><a class="pc-tautan" href="{{ $tautanBuka($kunci, $dibuka ? $bukaN + 50 : 50) }}">{{ $dibuka ? 'Tampilkan 50 lagi' : 'Lihat semua '.$angka($m['jumlah']).' mention' }}</a></p>
          @endif
        @endisset
      </div>
    @endforeach
  </div>
@endif
