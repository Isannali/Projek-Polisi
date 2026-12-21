@php
    $snapshotApify = \Illuminate\Support\Facades\Cache::store('database')->get(\App\Console\Commands\SnapshotPemakaianApifyCommand::KUNCI_CACHE);
    $snapshotDiambil = data_get($snapshotApify, 'diambil_pada');
    $snapshotUmurJam = null;
    if (is_string($snapshotDiambil)) {
        try {
            $snapshotUmurJam = \Illuminate\Support\Carbon::parse($snapshotDiambil)->timezone(\App\Support\Zona::nama())->diffInHours(now(\App\Support\Zona::nama()));
        } catch (\Throwable) {
            $snapshotUmurJam = null;
        }
    }
    $snapshotSiap = is_array($snapshotApify)
        && is_numeric(data_get($snapshotApify, 'terpakai_usd'))
        && is_numeric(data_get($snapshotApify, 'batas_usd'));
    $siklusKedaluwarsa = false;
    if (is_string(data_get($snapshotApify, 'akhir'))) {
        try {
            $siklusKedaluwarsa = \Illuminate\Support\Carbon::parse($snapshotApify['akhir'])->timezone(\App\Support\Zona::nama())->isPast();
        } catch (\Throwable) {
            $siklusKedaluwarsa = true;
        }
    }
    $snapshotKedaluwarsa = ! $snapshotSiap || $snapshotUmurJam === null || $snapshotUmurJam > 36 || $siklusKedaluwarsa;
    // Pengguna hanya melihat kredit. Hitungannya satu dengan kartu Pemakaian kredit di Ringkasan.
    $bulanIni = $snapshotSiap ? app(\App\Services\Ingesti\PerkiraanKredit::class)->bulanIni() : null;
    $terpakaiToken = $bulanIni['terpakai'] ?? null;
    $batasToken = $bulanIni['batas'] ?? null;
    $tersisaToken = $bulanIni['sisa'] ?? null;
    $persenPemakaian = $bulanIni['persen'] ?? 0;
    // Sama dengan kartu "Pemakaian kredit bulan ini" di Ringkasan: bila kartu diisi (PerkiraanKredit::kartu), angka itu yang tampil.
    $kuotaTangan = app(\App\Services\Ingesti\PerkiraanKredit::class)->kartu();
    if ($kuotaTangan) {
        // Terpakai = pengambilan data + Autonomus dari batas bersama (batas paling kecil 1); tiap bagian punya barnya. Tanggalnya selalu hari ini.
        $batasToken = $kuotaTangan['batas'];
        $terpakaiToken = $kuotaTangan['terpakai'];
        $tersisaToken = $kuotaTangan['sisa'];
        $persenPemakaian = min(100, $terpakaiToken / $batasToken * 100);
        $bagianKuota = ['Pengambilan data' => $kuotaTangan['apify'], 'Autonomus' => $kuotaTangan['autonomus']];
        $perKuota = now(\App\Support\Zona::nama())->translatedFormat('j M Y');
    }
    $persenTeks = fn (float $p) => number_format($p, 0, ',', '.').'%';
@endphp

{{-- Menyegarkan diri saat snapshot pemakaian berganti (kredit-segar.js). --}}
@push('skrip')
<script src="/assets/js/kredit-segar.js?v={{ filemtime(public_path('assets/js/kredit-segar.js')) }}" defer></script>
@endpush
<section class="apify-usage" id="pemakaian-apify" data-kredit-segar="{{ route('kredit.tanda') }}" data-tanda="{{ $snapshotDiambil }}" aria-labelledby="pemakaian-apify-title">
    <style>
        .apify-usage{--apify-ink:var(--c-ink);--apify-muted:var(--c-ink-2);--apify-line:var(--c-line);--apify-blue:var(--c-blue-hover);color:var(--apify-ink)}
        .apify-usage__card{background:#fff;border-radius:var(--r-lg);padding:clamp(var(--sp-5),2.2vw,var(--sp-7));box-shadow:var(--sh-1)}
        .apify-usage__head{display:flex;justify-content:space-between;align-items:flex-start;gap:var(--sp-4);margin-bottom:var(--sp-6)}
        .apify-usage__eyebrow{margin:0 0 var(--sp-1);color:var(--apify-muted);font-size:.85rem;font-weight:650;letter-spacing:.04em;text-transform:uppercase}
        .apify-usage__title{margin:0;font-family:inherit;font-size:var(--fs-20);font-weight:var(--fw-tebal);line-height:var(--lh-rapat)}
        .apify-usage__description{margin:var(--sp-2) 0 0;color:var(--apify-muted);font-size:.93rem;line-height:var(--lh-isi)}
        .apify-usage__status{display:inline-flex;align-items:center;gap:var(--sp-2);flex:0 0 auto;padding:var(--sp-2) var(--sp-3);border-radius:var(--r-pill);background:var(--c-blue-soft);color:#244a9b;font-size:.82rem;font-weight:var(--fw-judul)}
        .apify-usage__dot{width:8px;height:8px;border-radius:50%;background:#17a365}
        .apify-usage__status--stale{background:var(--c-tinggi-bg);color:var(--c-sedang-tx)}.apify-usage__status--stale .apify-usage__dot{background:#e69a24}
        .apify-usage__grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,190px),1fr));gap:var(--sp-3)}
        .apify-usage__metric{min-width:0;padding:var(--sp-4);border:1px solid var(--apify-line);border-radius:var(--r-lg);background:var(--c-bg-2)}
        .apify-usage__label{display:block;color:var(--apify-muted);font-size:.84rem;font-weight:var(--fw-label)}
        .apify-usage__value{display:block;margin-top:var(--sp-2);font-size:clamp(1.25rem,2vw,1.65rem);font-weight:760;letter-spacing:-.03em;font-variant-numeric:tabular-nums;overflow-wrap:anywhere}
        .apify-usage__budget{margin-top:var(--sp-5);padding:var(--sp-4) var(--sp-4);border-radius:var(--r-lg);background:var(--c-bg)}
        .apify-usage__budget-head{display:flex;justify-content:space-between;gap:var(--sp-3);margin-bottom:var(--sp-2);color:var(--c-ink-2);font-size:.86rem;font-weight:650}
        .apify-usage__track{height:8px;overflow:hidden;border-radius:var(--r-pill);background:var(--c-line-2)}
        .apify-usage__fill{height:100%;border-radius:inherit;background:linear-gradient(90deg,var(--c-blue-hover),#3983ff)}
        .apify-usage__card .apify-usage__empty{margin-top:var(--sp-4);padding:var(--sp-4) var(--sp-4);border:1px dashed var(--c-line);border-radius:var(--r-md);color:var(--c-ink-2);background:var(--c-bg-2);line-height:var(--lh-isi)}
        @media(max-width:760px){.apify-usage__head{display:block}.apify-usage__status{margin-top:var(--sp-4)}.apify-usage__grid{grid-template-columns:1fr}.apify-usage__metric{padding:var(--sp-3) var(--sp-4)}.apify-usage__budget-head{align-items:flex-start;flex-direction:column;gap:var(--sp-1)}}
    </style>

    <div class="apify-usage__card">
        <div class="apify-usage__head">
            <div>
                <h2 class="apify-usage__title" id="pemakaian-apify-title">Pemakaian kredit bulan ini</h2>
                <p class="apify-usage__description">Kredit yang dipakai semua platform bulan ini, dibandingkan dengan batas kredit bulan ini.</p>
            </div>
            @if ($kuotaTangan)
                <span class="apify-usage__status" role="status"><span class="apify-usage__dot" aria-hidden="true"></span>Per {{ $perKuota }}</span>
            @else
                <span class="apify-usage__status {{ $snapshotKedaluwarsa ? 'apify-usage__status--stale' : '' }}" role="status">
                    <span class="apify-usage__dot" aria-hidden="true"></span>
                    {{ ! $snapshotSiap ? 'Belum ada data' : ($snapshotKedaluwarsa ? 'Data belum diperbarui' : 'Data terbaru') }}
                </span>
            @endif
        </div>

        <div class="apify-usage__grid" aria-live="polite">
            <div class="apify-usage__metric">
                <span class="apify-usage__label">Terpakai bulan ini</span>
                <strong class="apify-usage__value">{{ $terpakaiToken !== null ? \App\Support\Token::format($terpakaiToken) : ($kuotaTangan ? $persenTeks($persenPemakaian) : '—') }}</strong>
            </div>
            <div class="apify-usage__metric">
                <span class="apify-usage__label">Sisa</span>
                <strong class="apify-usage__value">{{ $tersisaToken !== null ? \App\Support\Token::format($tersisaToken) : '—' }}</strong>
            </div>
            <div class="apify-usage__metric">
                <span class="apify-usage__label">Batas</span>
                <strong class="apify-usage__value">{{ $batasToken !== null ? \App\Support\Token::format($batasToken) : '—' }}</strong>
            </div>
        </div>

        @if ($snapshotSiap || $kuotaTangan)
            <div class="apify-usage__budget" aria-label="{{ number_format($persenPemakaian, 1, ',', '.') }} persen dari batas kredit digunakan">
                <div class="apify-usage__budget-head">
                    <span>Kredit terpakai dari batas</span>
                    {{-- Kartu memakai persen bulat, sama dengan Ringkasan. --}}
                    <span>{{ $kuotaTangan ? $persenTeks($persenPemakaian) : number_format($persenPemakaian, 1, ',', '.').'%' }}</span>
                </div>
                <div class="apify-usage__track" role="progressbar" aria-valuenow="{{ (int) round($persenPemakaian) }}" aria-valuemin="0" aria-valuemax="100" aria-label="Persen pemakaian kredit">
                    <div class="apify-usage__fill" style="width: {{ $persenPemakaian }}%"></div>
                </div>
            </div>
            @if ($kuotaTangan)
                @foreach ($bagianKuota as $namaBagian => $kreditBagian)
                @php $persenBagian = min(100, $kreditBagian / $batasToken * 100); @endphp
                <div class="apify-usage__budget" aria-label="{{ round($persenBagian) }} persen dari batas kredit dipakai {{ $namaBagian }}">
                    <div class="apify-usage__budget-head">
                        <span>Bagian {{ $namaBagian }} dari batas</span>
                        <span>{{ $persenTeks($persenBagian) }} · {{ \App\Support\Token::format($kreditBagian) }}</span>
                    </div>
                    <div class="apify-usage__track" role="progressbar" aria-valuenow="{{ (int) round($persenBagian) }}" aria-valuemin="0" aria-valuemax="100" aria-label="Persen kredit dipakai {{ $namaBagian }}">
                        <div class="apify-usage__fill" style="width: {{ $persenBagian }}%"></div>
                    </div>
                </div>
                @endforeach
            @elseif ($snapshotKedaluwarsa)
                <p class="apify-usage__empty">Data pemakaian ini sudah lebih dari 36 jam, atau masa tagihannya sudah berakhir. Data ini diperbarui otomatis secara rutin. Batas tetap dicek sebelum tiap pengambilan.</p>
            @endif
        @else
            <p class="apify-usage__empty">Belum ada data pemakaian. Data muncul setelah pembaruan akun pengambilan data dijalankan. Pengambilan tetap mengecek batas, dan berhenti bila pemakaian tidak bisa dicek.</p>
        @endif
    </div>
</section>
