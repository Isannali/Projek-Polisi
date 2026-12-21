{{-- Templat balasan komentar (config/templat_balasan.php). Hanya bantuan tulis: tidak bernama, jadi tidak ikut terkirim. --}}
@php
  $templat = collect(config('templat_balasan'))->map(fn (array $t) => array_map(fn (string $s) => str_replace('[Nama Satuan]', $satuanSaya, $s), $t))->values();
@endphp
<details class="mf-lain mf-templat" data-templat>
  <summary>Pakai contoh balasan</summary>
  <label for="tpl-pilih">Jenis balasan</label>
  <select id="tpl-pilih" data-tpl-pilih>
    @foreach ($templat as $i => $t)<option value="{{ $i }}">{{ $t['judul'] }}</option>@endforeach
  </select>
  <label class="mf-centang"><input type="checkbox" data-tpl-lengkap> Versi lengkap (terlalu panjang untuk X)</label>
  <label for="tpl-teks">Teks balasan (boleh diubah)</label>
  <div class="mf-contoh"><textarea id="tpl-teks" rows="5" data-tpl-teks>{{ $templat[0]['singkat'] }}</textarea></div>
  <p>Isi dulu bagian dalam kurung siku, salin, lalu tempel sebagai komentar di postingan.</p>
  <div class="mf-aksi"><button type="button" class="mf-sekunder" data-tpl-salin>Salin teks</button></div>
  <script type="application/json" data-tpl-data>@json($templat)</script>
</details>
