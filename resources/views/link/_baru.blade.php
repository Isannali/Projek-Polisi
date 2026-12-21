{{-- Pesan link penanganan: setelah link dibuat (sesi), atau dari "Buka link" di daftar penerima ($baru, $idPesan).
     Tombol WhatsApp membuka aplikasi pengirim, sistem tidak mengirim pesan. --}}
@php
  $dariSesi = ! isset($baru);
  $baru ??= session('link_baru');
  $idPesan ??= 'tk-pesan-link';
  $pesan = \App\Support\PesanWa::linkPenanganan($tiket, $baru['penerima'], $baru['instruksi'], $baru['url'], filled($baru['kedaluwarsa'] ?? null) ? \Illuminate\Support\Carbon::parse($baru['kedaluwarsa']) : null);
@endphp
@if ($dariSesi)<b>Link untuk {{ $baru['penerima'] }}</b>@endif
@if (empty($baru['wa']))<p>Telepon satuan belum diisi di Master Data. Pilih sendiri kontak penerima di WhatsApp.</p>@endif
<p>Link siap dikirim dalam satu pesan. Bisa dibuka lagi kapan saja lewat "Buka link" di daftar penerima.</p>
<label for="{{ $idPesan }}">Pesan WhatsApp</label>
<textarea id="{{ $idPesan }}" rows="6" readonly>{{ $pesan }}</textarea>
<a class="tombol-wa" style="display:flex;align-items:center;justify-content:center;min-height:46px;border-radius:10px;background:#15803D;color:#fff;font-weight:700;text-decoration:none" href="https://wa.me/{{ $baru['wa'] ?? '' }}?text={{ rawurlencode($pesan) }}" target="_blank" rel="noopener noreferrer">Kirim pesan lewat WhatsApp</a>
<div class="tk-u-row8-mt8"><button type="button" data-salin="{{ $idPesan }}">Salin pesan</button><a class="tk-ref-button" href="{{ $baru['url'] }}" target="_blank" rel="noopener">Buka halaman link</a></div>
@once
<script>
document.querySelectorAll('[data-salin]').forEach((tombol) => tombol.addEventListener('click', async () => {
  const isian = document.getElementById(tombol.dataset.salin);
  isian.select();
  try {
    await navigator.clipboard.writeText(isian.value);
    tombol.textContent = 'Pesan tersalin';
  } catch {
    tombol.textContent = 'Pilih teks lalu salin';
  }
}));
</script>
@endonce
