@php
  $labelTautan ??= 'Tautan (boleh kosong)';
  $labelBerkas ??= 'Foto/berkas';
  $ringkas ??= false;
@endphp
<div class="bukti-postingan-list" data-posting-groups>
  @forelse ($sumber as $index => $post)
    <fieldset class="bukti-postingan">
      <legend>Postingan {{ $index + 1 }}</legend>
      <p class="bukti-postingan-ringkas">{{ \Illuminate\Support\Str::limit($post->teks, 100) }}</p>
      @if ($post->tautanPublik())<a href="{{ $post->tautanPublik() }}" target="_blank" rel="noopener noreferrer">Buka postingan</a>@endif
      <label for="postingan-{{ $index }}-tautan">{!! $labelTautan !!}</label>
      <input id="postingan-{{ $index }}-tautan" type="url" name="postingan[{{ $index }}][tautan]" maxlength="2048" placeholder="https://" value="{{ old("postingan.{$index}.tautan", "") }}">
      @unless ($ringkas)<small class="berkas-batas">Tempel tautan balasan Anda di media sosial. Periksa lagi sebelum menyimpan. Tautan bisa diperbaiki selama tiket belum divalidasi.</small>@endunless
      <label for="postingan-{{ $index }}-berkas">{!! $labelBerkas !!}</label>
      <input class="berkas-input" data-kompres id="postingan-{{ $index }}-berkas" type="file" name="postingan[{{ $index }}][berkas][]" multiple accept="image/jpeg,image/png,application/pdf"><div class="berkas-baris"><label class="berkas-btn" for="postingan-{{ $index }}-berkas">Pilih berkas</label><span class="berkas-nama" data-berkas-nama>Belum ada berkas</span></div>@unless ($ringkas)<small class="berkas-batas">Foto JPG/PNG atau PDF. Maks. 4 MB per kiriman. Foto diperkecil otomatis.</small>@endunless<div class="berkas-pratinjau" data-berkas-pratinjau></div>
      <button type="button" class="hapus-postingan" data-remove-posting hidden>Hapus</button>
    </fieldset>
  @empty
    <fieldset class="bukti-postingan">
      <legend>Postingan 1</legend>
      <label for="postingan-0-tautan">{!! $labelTautan !!}</label>
      <input id="postingan-0-tautan" type="url" name="postingan[0][tautan]" maxlength="2048" placeholder="https://">
      @unless ($ringkas)<small class="berkas-batas">Tempel tautan balasan Anda di media sosial. Periksa lagi sebelum menyimpan. Tautan bisa diperbaiki selama tiket belum divalidasi.</small>@endunless
      <label for="postingan-0-berkas">{!! $labelBerkas !!}</label>
      <input class="berkas-input" data-kompres id="postingan-0-berkas" type="file" name="postingan[0][berkas][]" multiple accept="image/jpeg,image/png,application/pdf"><div class="berkas-baris"><label class="berkas-btn" for="postingan-0-berkas">Pilih berkas</label><span class="berkas-nama" data-berkas-nama>Belum ada berkas</span></div>@unless ($ringkas)<small class="berkas-batas">Foto JPG/PNG atau PDF. Maks. 4 MB per kiriman. Foto diperkecil otomatis.</small>@endunless<div class="berkas-pratinjau" data-berkas-pratinjau></div>
      <button type="button" class="hapus-postingan" data-remove-posting hidden>Hapus</button>
    </fieldset>
  @endforelse
</div>
<button type="button" class="tambah-postingan" data-add-posting>+ Tambah postingan</button>
<template data-posting-template>
  <fieldset class="bukti-postingan">
    <legend>Postingan baru</legend>
    <label for="postingan-__INDEX__-tautan">{!! $labelTautan !!}</label>
    <input id="postingan-__INDEX__-tautan" type="url" name="postingan[__INDEX__][tautan]" maxlength="2048" placeholder="https://">
      @unless ($ringkas)<small class="berkas-batas">Tempel tautan balasan Anda di media sosial. Periksa lagi sebelum menyimpan. Tautan bisa diperbaiki selama tiket belum divalidasi.</small>@endunless
    <label for="postingan-__INDEX__-berkas">{!! $labelBerkas !!}</label>
    <input class="berkas-input" data-kompres id="postingan-__INDEX__-berkas" type="file" name="postingan[__INDEX__][berkas][]" multiple accept="image/jpeg,image/png,application/pdf"><div class="berkas-baris"><label class="berkas-btn" for="postingan-__INDEX__-berkas">Pilih berkas</label><span class="berkas-nama" data-berkas-nama>Belum ada berkas</span></div>@unless ($ringkas)<small class="berkas-batas">Foto JPG/PNG atau PDF. Maks. 4 MB per kiriman. Foto diperkecil otomatis.</small>@endunless<div class="berkas-pratinjau" data-berkas-pratinjau></div>
    <button type="button" class="hapus-postingan" data-remove-posting>Hapus</button>
  </fieldset>
</template>
<small>Maks. {{ config('ews.maks_berkas_unggah') }} berkas. Bisa dikirim bertahap bila berkas banyak.</small>
<script src="/assets/js/kompres-unggah.js?v={{ filemtime(public_path('assets/js/kompres-unggah.js')) }}"></script>
@error('postingan')<small class="galat">{{ $message }}</small>@enderror
@foreach ($errors->getMessages() as $namaField => $pesanField)
  @if (\Illuminate\Support\Str::startsWith($namaField, 'postingan.'))<small class="galat">{{ $pesanField[0] }}</small>@endif
@endforeach
<style>
.bukti-postingan{position:relative}
.bukti-postingan .berkas-input{position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;border:0}
.bukti-postingan .berkas-baris{display:flex;flex-wrap:wrap;align-items:center;gap:10px;min-width:0}
.bukti-postingan .berkas-btn{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:8px 16px;border:1px solid #CBD5E1;border-radius:999px;background:#fff;color:#1E3A8A;font:700 13px 'Plus Jakarta Sans',system-ui,sans-serif;cursor:pointer;margin:0}
.bukti-postingan .berkas-btn:hover{background:#EFF6FF;border-color:#93B4FF}
.bukti-postingan .berkas-input:focus-visible+.berkas-baris .berkas-btn{outline:2px solid #1E5EFF;outline-offset:2px}
.bukti-postingan .berkas-batas{font-size:12px;color:#526077}
.bukti-postingan .berkas-nama{flex:1 1 160px;min-width:0;font-size:13px;color:#526077;overflow-wrap:anywhere}
/* Pratinjau berkas yang dipilih, supaya tidak salah kirim. */
.bukti-postingan .berkas-pratinjau{display:flex;flex-wrap:wrap;gap:8px;min-width:0}
.bukti-postingan .berkas-pratinjau:empty{display:none}
.bukti-postingan .berkas-thumb{display:flex;flex-direction:column;gap:4px;width:112px;min-width:0;font-size:12px;color:#526077;text-decoration:none}
.bukti-postingan .berkas-thumb img,.bukti-postingan .berkas-thumb .berkas-ikon{width:112px;height:112px;object-fit:cover;border:1px solid #cbd5e1;border-radius:9px;background:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;color:#1e3a8a}
.bukti-postingan .berkas-thumb span{overflow-wrap:anywhere;line-height:1.3}
.bukti-postingan-list{display:flex;flex-direction:column;gap:12px;min-width:0}
.bukti-postingan{box-sizing:border-box;width:100%;min-width:0;margin:0;padding:16px 18px;border:1px solid #dbe3ef;border-radius:12px;background:#f8fafc;display:flex;flex-direction:column;gap:8px}
.bukti-postingan legend{padding:0 6px;font-weight:700;color:#102a63}
.bukti-postingan-ringkas{margin:0;color:#526077;font-size:13px;line-height:1.55;overflow-wrap:anywhere}
.bukti-postingan>a{display:inline-flex;align-items:center;min-height:32px;width:fit-content;color:#1e4fd8;font-size:13px;font-weight:600}
.bukti-postingan>label{margin-top:4px;color:#334155;font-size:13px;font-weight:700}
.bukti-postingan input[type=url]{box-sizing:border-box;width:100%;min-width:0;min-height:44px;padding:10px 12px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;color:#0f172a;font:14px/1.4 'Plus Jakarta Sans',system-ui,sans-serif}
.bukti-postingan input[type=url]:focus-visible{border-color:#1e5eff;outline:2px solid #1e5eff;outline-offset:2px}
.tambah-postingan,.hapus-postingan{display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;width:fit-content;min-height:42px;margin:4px 0 0;padding:8px 12px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;color:#1e4fd8;font:600 14px/1.3 'Plus Jakarta Sans',system-ui,sans-serif;cursor:pointer}
.tambah-postingan:hover{background:#eff6ff;border-color:#93b4ff}
.tambah-postingan:disabled{opacity:.65;cursor:not-allowed}
.bukti-postingan-list .bukti-postingan button.hapus-postingan{align-self:flex-start;border-color:#fecaca;background:#fff;color:#b91c1c}
.bukti-postingan-list .bukti-postingan button.hapus-postingan:hover{background:#fef2f2;border-color:#fca5a5}
.tambah-postingan:focus-visible,.bukti-postingan .hapus-postingan:focus-visible{outline:2px solid #1e5eff;outline-offset:2px}
@media(max-width:640px){.bukti-postingan{padding:12px}.tambah-postingan{width:100%}</style>
<script>
(() => {
  const list = document.querySelector('[data-posting-groups]');
  const template = document.querySelector('[data-posting-template]');
  const add = document.querySelector('[data-add-posting]');
  document.addEventListener('change', event => {
    const input = event.target;
    if (!input.matches || !input.matches('.berkas-input')) return;
    const nama = input.closest('.bukti-postingan').querySelector('[data-berkas-nama]');
    const berkas = [...input.files].map(f => f.name);
    nama.textContent = berkas.length ? berkas.join(', ') : 'Belum ada berkas';
    // Pratinjau: foto tampil kecil dan bisa dibuka penuh; PDF tampil sebagai nama berkas.
    const pratinjau = input.closest('.bukti-postingan').querySelector('[data-berkas-pratinjau]');
    (pratinjau.dataset.url || '').split(' ').filter(Boolean).forEach(u => URL.revokeObjectURL(u));
    pratinjau.replaceChildren();
    const urls = [];
    [...input.files].forEach(f => {
      const a = document.createElement('a');
      a.className = 'berkas-thumb';
      const nama = document.createElement('span');
      nama.textContent = f.name;
      if (f.type.startsWith('image/')) {
        const u = URL.createObjectURL(f);
        urls.push(u);
        a.href = u; a.target = '_blank'; a.rel = 'noopener';
        a.title = 'Buka foto ukuran penuh';
        const img = document.createElement('img');
        img.src = u; img.alt = 'Pratinjau ' + f.name;
        a.append(img);
      } else {
        const ikon = document.createElement('div');
        ikon.className = 'berkas-ikon';
        ikon.textContent = 'PDF';
        a.append(ikon);
      }
      a.append(nama);
      pratinjau.append(a);
    });
    pratinjau.dataset.url = urls.join(' ');
  });
  if (!list || !template || !add) return;
  const refresh = () => {
    [...list.querySelectorAll('.bukti-postingan')].forEach((group, index) => {
      group.querySelector('legend').textContent = `Postingan ${index + 1}`;
      group.querySelector('[data-remove-posting]').hidden = list.children.length < 2;
    });
    add.disabled = list.children.length >= 10;
    add.textContent = list.children.length >= 10 ? 'Maksimal 10 postingan' : '+ Tambah postingan';
  };
  add.addEventListener('click', () => {
    if (list.children.length >= 10) return;
    const html = template.innerHTML.replaceAll('__INDEX__', String(list.children.length));
    list.insertAdjacentHTML('beforeend', html);
    refresh();
  });
  list.addEventListener('click', event => {
    if (event.target.closest('[data-remove-posting]') && list.children.length > 1) {
      event.target.closest('.bukti-postingan').remove();
      [...list.children].forEach((group, index) => {
        group.querySelectorAll('[name]').forEach(input => input.name = input.name.replace(/postingan\[\d+\]/, `postingan[${index}]`));
        group.querySelectorAll('[id]').forEach(input => input.id = input.id.replace(/postingan-\d+-/, `postingan-${index}-`));
        group.querySelectorAll('label[for]').forEach(label => label.htmlFor = label.htmlFor.replace(/postingan-\d+-/, `postingan-${index}-`));
      });
      refresh();
    }
  });
  refresh();
})();
</script>
