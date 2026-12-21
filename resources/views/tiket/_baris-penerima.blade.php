{{-- Satu baris penerima lembar disposisi. $nilai terpilih ('' = kosong), $saran = nilai itu dari saran, $urut nomor tampil. --}}
<div class="tk-penerima-baris">
  <div class="tk-penerima-pilih">
    <select name="penerima[]" data-cari="Cari satuan" aria-label="Penerima {{ $urut }}" @if ($saran) data-saran="{{ $nilai }}" @endif>
      <option value="">Pilih satuan</option>
      <option value="khusus" @selected($nilai === 'khusus')>Satuan lain (tulis sendiri)</option>
      @foreach ($lembar['pilihan'] as $o)<option value="{{ $o['nilai'] }}" @selected($o['nilai'] === $nilai)>{{ $o['label'] }}</option>@endforeach
    </select>
    <em class="tk-tag-saran" @if (! $saran) hidden @endif>disarankan</em>
    {{-- Selalu terkirim (hidden, bukan disabled) agar indeksnya sejajar dengan penerima[]. --}}
    <div class="tk-penerima-khusus-wrap" @if ($nilai !== 'khusus') hidden @endif>
      <input type="text" name="penerima_khusus[]" maxlength="80" class="tk-penerima-khusus" placeholder="Nama satuan khusus" aria-label="Nama satuan khusus penerima {{ $urut }}" value="{{ $khusus ?? '' }}">
      <small>Dikirim sebagai bagian {{ $tiket->satuanTujuan->nama }}.</small>
    </div>
  </div>
  <button type="button" class="tk-penerima-hapus" data-penerima-hapus aria-label="Hapus penerima {{ $urut }}" hidden><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 4l8 8M12 4l-8 8"/></svg></button>
</div>
