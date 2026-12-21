// Memperkecil foto sebelum diunggah: Vercel menolak badan permintaan di atas 4,5 MB (413) sebelum Laravel melihatnya.
(() => {
  if (window.__kompresUnggah) return;
  window.__kompresUnggah = true;
  const SISI_MAKS = 1600, BATAS_TOTAL = 4000000;
  const selesai = new WeakSet(); // File hasil proses (atau yang memang tak perlu), agar change sintetis tidak memproses ulang.
  let tahanPesan = false;
  const mb = n => (n / 1000000).toFixed(1).replace('.', ',');

  const kecilkan = async file => {
    try {
      const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
      const skala = Math.min(1, SISI_MAKS / Math.max(bmp.width, bmp.height));
      const c = document.createElement('canvas');
      c.width = Math.max(1, Math.round(bmp.width * skala));
      c.height = Math.max(1, Math.round(bmp.height * skala));
      const g = c.getContext('2d');
      g.fillStyle = '#fff';
      g.fillRect(0, 0, c.width, c.height);
      g.drawImage(bmp, 0, 0, c.width, c.height);
      bmp.close && bmp.close();
      const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.8));
      if (!blob || blob.size >= file.size) return file;
      return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: file.lastModified });
    } catch (e) {
      return file;
    }
  };

  const pesan = (form, teks, tombol) => {
    let p = form.querySelector('[data-unggah-galat]');
    if (!p && teks) {
      p = document.createElement('p');
      p.className = 'callout bad';
      p.setAttribute('role', 'alert');
      p.setAttribute('data-unggah-galat', '');
      tombol = tombol || form.querySelector('button:not([type=button]), [type=submit]');
      tombol ? tombol.before(p) : form.append(p);
    }
    if (p) { p.textContent = teks || ''; p.hidden = !teks; }
  };

  document.addEventListener('change', async e => {
    const input = e.target;
    if (!input.matches || !input.matches('input[type=file][data-kompres]')) return;
    const files = [...input.files];
    // Change sintetis setelah penolakan tidak boleh menghapus pesan penolakan: lewati satu kali pembersihan.
    if (tahanPesan) tahanPesan = false;
    else if (input.form) pesan(input.form, '');
    if (!files.length || files.every(f => selesai.has(f))) return;
    input.dataset.memproses = '1';
    try {
      const hasil = await Promise.all(files.map(async f => {
        if (selesai.has(f) || !/^image\/(jpeg|png)$/.test(f.type)) return f;
        return kecilkan(f);
      }));
      hasil.forEach(f => selesai.add(f));
      const ditolak = hasil.filter(f => f.size > BATAS_TOTAL);
      const dt = new DataTransfer();
      hasil.filter(f => f.size <= BATAS_TOTAL).forEach(f => dt.items.add(f));
      input.files = dt.files;
      if (ditolak.length && input.form) {
        tahanPesan = true;
        const total = [...input.form.querySelectorAll('input[type=file]')].reduce((s, i) => s + [...i.files].reduce((a, f) => a + f.size, 0), 0);
        pesan(input.form, 'Ditolak otomatis: ' + ditolak.map(f => `${f.name} (${mb(f.size)} MB)`).join(', ') + ' melebihi batas 4 MB. Pilih berkas yang lebih kecil.'
          + (total > BATAS_TOTAL ? ` Total berkas lain ${mb(total)} MB juga melebihi batas 4 MB sekali kirim. Kurangi jumlah berkas.` : ''));
      }
    } catch (err) { /* simpan berkas asli */ }
    delete input.dataset.memproses;
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });

  document.addEventListener('submit', e => {
    const form = e.target;
    if (!form.querySelectorAll) return;
    const inputs = [...form.querySelectorAll('input[type=file][data-kompres]')];
    if (!inputs.length) return;
    if (inputs.some(i => i.dataset.memproses)) {
      e.preventDefault();
      e.stopPropagation(); // handler lain (confirm, kunci tombol) baru jalan saat dikirim ulang
      const tunggu = setInterval(() => {
        if (inputs.some(i => i.dataset.memproses)) return;
        clearInterval(tunggu);
        form.requestSubmit(e.submitter || undefined);
      }, 100);
      return;
    }
    const total = [...form.querySelectorAll('input[type=file]')].reduce((s, i) => s + [...i.files].reduce((a, f) => a + f.size, 0), 0);
    if (total > BATAS_TOTAL) {
      e.preventDefault();
      e.stopPropagation();
      pesan(form, `Total berkas ${mb(total)} MB melebihi batas 4 MB sekali kirim. Foto sudah diperkecil otomatis. Kurangi jumlah berkas, lalu kirim sisanya pada kiriman berikutnya.`, e.submitter);
    }
  }, true);
})();
