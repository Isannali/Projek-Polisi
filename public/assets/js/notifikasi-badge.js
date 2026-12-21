(function () {
  var bell = document.querySelector('[data-notifikasi-bell]');
  var badge = document.querySelector('[data-notifikasi-count]');
  if (!bell || !badge) return;

  // Suara wajib aktif: buang setelan bisu lama.
  try { localStorage.removeItem('senlert_suara_notifikasi'); } catch (e) {}
  var KUNCI_TERAKHIR = 'senlert_notifikasi_terakhir_id';
  var ULANG_MS = 5 * 60 * 1000;
  var KUNCI_ULANG = 'sas_kritis_terakhir_bunyi';
  // Cadangan di memori bila localStorage diblokir, supaya tidak berbunyi setiap polling.
  var ulangTerakhirLokal = 0;
  function waktuBunyiUlang() {
    try { return Math.max(Number(localStorage.getItem(KUNCI_ULANG)) || 0, ulangTerakhirLokal); } catch (e) { return ulangTerakhirLokal; }
  }
  function catatBunyiUlang() {
    ulangTerakhirLokal = Date.now();
    try { localStorage.setItem(KUNCI_ULANG, String(ulangTerakhirLokal)); } catch (e) {}
  }
  var audioCtx = null;
  var terakhirId = bell.dataset.notifikasiLatest || '';
  var jumlahTerakhir = badge.hidden ? 0 : (Number(badge.textContent.replace('+', '')) || 0);

  try {
    var tersimpan = sessionStorage.getItem(KUNCI_TERAKHIR);
    if (terakhirId) {
      sessionStorage.setItem(KUNCI_TERAKHIR, terakhirId);
    } else if (tersimpan) {
      terakhirId = tersimpan;
    }
  } catch (e) {}

  // Nada Bip ganda: biasa 0,5 detik, kritis 0,8 detik; diputar utuh, paling lama DURASI_NADA, ujungnya dilemahkan supaya tidak berbunyi klik.
  // ?v= dinaikkan setiap berkas nada diganti: nada dimuat dengan force-cache, jadi tanpa itu peramban tetap memutar nada lama.
  var NADA = { biasa: '/assets/audio/bip-ganda.wav?v=1', kritis: '/assets/audio/bip-ganda-kritis.wav?v=1' };
  var DURASI_NADA = 1;
  var PUDAR_NADA = 0.1;
  var nadaBuffer = {};
  var nadaMemuat = {};
  var nadaSumber = null;
  var menunggu = null; // null = tidak ada bunyi tertunda; true/false = Kritis atau biasa (berkas belum termuat)
  // Peramban menahan suara sampai ada klik atau tekan tombol di halaman ini. Bunyi yang datang sebelum itu
  // disimpan di sini dan dimainkan saat pengguna pertama kali berinteraksi, bukan dibuang diam-diam.
  var bunyiTertunda = null; // null = tidak ada; true/false = Kritis atau biasa
  var bunyiTertundaSejak = 0;
  var TUNGGU_KLIK_MS = 2 * 60 * 1000; // lebih dari ini, bunyi tertahan dianggap basi dan tidak dimainkan

  function muatNada(ctx) {
    Object.keys(NADA).forEach(function (jenis) {
      if (nadaBuffer[jenis] || nadaMemuat[jenis]) return;
      nadaMemuat[jenis] = true;
      fetch(NADA[jenis], { cache: 'force-cache' })
        .then(function (r) { return r.arrayBuffer(); })
        .then(function (data) { return new Promise(function (ok, gagal) { ctx.decodeAudioData(data, ok, gagal); }); })
        .then(function (buffer) {
          nadaBuffer[jenis] = buffer;
          if (menunggu !== null && nadaBuffer.biasa) { var k = menunggu; menunggu = null; putarNadaNotifikasi(k); }
        })
        .catch(function () { nadaMemuat[jenis] = false; });
    });
  }

  function siapkanAudio() {
    var Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) return null;
    if (!audioCtx) audioCtx = new Ctx();
    if (audioCtx.state === 'suspended') {
      audioCtx.resume().catch(function () {});
    }
    muatNada(audioCtx);
    return audioCtx;
  }

  // Mengembalikan true bila bunyi akan terdengar; false bila peramban memblokir dan bunyi ditahan sampai klik.
  function putarNadaNotifikasi(kritis) {
    var ctx = siapkanAudio();
    if (!ctx) return false;
    if (ctx.state !== 'running') {
      bunyiTertunda = !!kritis;
      bunyiTertundaSejak = Date.now();
      return false;
    }

    var buffer = (kritis && nadaBuffer.kritis) || nadaBuffer.biasa;
    if (buffer) {
      try {
        if (nadaSumber) nadaSumber.stop();
      } catch (e) {}
      var sumber = ctx.createBufferSource();
      sumber.buffer = buffer;
      var durasi = Math.min(DURASI_NADA, buffer.duration);
      var volume = ctx.createGain();
      var t = ctx.currentTime;
      volume.gain.setValueAtTime(1, t + durasi - PUDAR_NADA);
      volume.gain.linearRampToValueAtTime(0, t + durasi);
      sumber.connect(volume);
      volume.connect(ctx.destination);
      sumber.start(t, 0, durasi);
      nadaSumber = sumber;
      return true;
    }

    // Berkas nada belum termuat: tunggu lalu putar nadanya. Tidak ada bunyi pengganti.
    menunggu = !!kritis;
    return true;
  }

  siapkanAudio();

  ['pointerdown', 'keydown'].forEach(function (ev) {
    window.addEventListener(ev, function bukaAudio() {
      var ctx = siapkanAudio();
      window.removeEventListener(ev, bukaAudio);
      if (!ctx) return;
      // Bunyi yang tertahan sebelum klik ini dimainkan sekarang, setelah peramban mengizinkan audio.
      ctx.resume().then(function () {
        if (bunyiTertunda !== null && ctx.state === 'running') {
          var kritisTertunda = bunyiTertunda;
          var masihBaru = Date.now() - bunyiTertundaSejak < TUNGGU_KLIK_MS;
          bunyiTertunda = null;
          if (masihBaru) putarNadaNotifikasi(kritisTertunda);
        }
      }).catch(function () {});
    }, { once: true, passive: true });
  });

  // Setiap bunyi disertai toast yang menyebut sebabnya; klik membuka tautan notifikasi atau panel lonceng.
  function tampilkanToast(sebab, judul, isi, tautan) {
    var lama = document.getElementById('senlert-notif-toast');
    if (lama) lama.remove();

    var ponsel = window.matchMedia('(max-width: 760px)').matches;
    var toast = document.createElement('div');
    toast.id = 'senlert-notif-toast';
    toast.setAttribute('role', 'status');
    toast.style.cssText = 'position:fixed;z-index:9999;display:flex;gap:10px;align-items:flex-start;background:#0f172a;color:#fff;padding:12px 8px 12px 16px;border-radius:12px;box-shadow:0 10px 28px rgba(15,23,42,.28);font-size:13px;line-height:1.45;cursor:pointer;'
      + (ponsel ? 'left:16px;right:16px;bottom:calc(88px + env(safe-area-inset-bottom));' : 'right:20px;bottom:20px;max-width:360px;');
    var teks = document.createElement('div');
    teks.style.cssText = 'flex:1;min-width:0;';
    var label = document.createElement('span');
    label.style.cssText = 'display:block;font-size:12px;font-weight:700;color:#FCD34D;';
    label.textContent = sebab;
    teks.appendChild(label);
    if (judul) {
      var strong = document.createElement('strong');
      strong.style.display = 'block';
      strong.textContent = judul;
      teks.appendChild(strong);
    }
    if (isi) {
      var span = document.createElement('span');
      span.style.opacity = '0.88';
      span.textContent = isi;
      teks.appendChild(span);
    }
    var tutup = document.createElement('button');
    tutup.type = 'button';
    tutup.setAttribute('aria-label', 'Tutup pemberitahuan');
    tutup.textContent = '\u00d7';
    tutup.style.cssText = 'flex:none;width:44px;height:44px;margin:-10px 0;border:0;border-radius:10px;background:transparent;color:#fff;font-size:22px;cursor:pointer;';
    tutup.addEventListener('click', function (event) { event.stopPropagation(); toast.remove(); });
    toast.appendChild(teks);
    toast.appendChild(tutup);
    toast.addEventListener('click', function () {
      toast.remove();
      if (tautan && tautan.charAt(0) === '/') window.location.href = tautan; else bell.click();
    });
    document.body.appendChild(toast);
    window.setTimeout(function () {
      if (toast.parentNode) toast.remove();
    }, 12000);
  }

  function tampilkanJumlah(data, dariPolling) {
    var jumlah = Number(data.belum_dibaca) || 0;
    var idBaru = data.terbaru_id ? String(data.terbaru_id) : '';
    var adaBaru = dariPolling && jumlah > 0 && (
      (idBaru && idBaru !== terakhirId) || (!idBaru && jumlah > jumlahTerakhir)
    );

    bell.setAttribute('aria-label', jumlah ? 'Notifikasi, ' + jumlah + ' belum dibaca' : 'Notifikasi');
    badge.textContent = jumlah > 99 ? '99+' : String(jumlah);
    badge.hidden = jumlah === 0;

    if (adaBaru) {
      var kritisBaru = data.terbaru_level === 'kritis';
      var bunyiBaru = putarNadaNotifikasi(kritisBaru);
      tampilkanToast(bunyiBaru ? (kritisBaru ? 'Bunyi: sentimen Kritis baru masuk' : 'Bunyi: notifikasi baru masuk') : 'Klik halaman untuk menyalakan suara',
        data.terbaru_judul || 'Notifikasi baru', bunyiBaru ? data.terbaru_isi : (data.terbaru_isi || ''),
        bunyiBaru ? data.terbaru_tautan : null);
    }

    // Kritis dan tiket terlambat berbunyi berulang: waktu bunyi terakhir disimpan di localStorage
    // yang dipakai semua tab, jadi beberapa tab terbuka tidak berbunyi sendiri-sendiri. Dicatat
    // sebelum memutar supaya tab lain yang polling hampir bersamaan sudah melihat stempel baru.
    var kritis = Number(data.kritis_aktif) || 0;
    var terlambat = Number(data.terlambat_aktif) || 0;
    if (dariPolling && (kritis > 0 || terlambat > 0)) {
      if (adaBaru) {
        catatBunyiUlang();
      } else if (Date.now() - waktuBunyiUlang() >= ULANG_MS) {
        catatBunyiUlang();
        var bunyiUlang = putarNadaNotifikasi(kritis > 0);
        var rincian = [];
        if (kritis > 0) rincian.push(kritis + ' sentimen Kritis belum dibuka');
        if (terlambat > 0) rincian.push(terlambat + ' tiket terlambat penanganan');
        tampilkanToast(bunyiUlang ? 'Bunyi pengingat, berulang tiap 5 menit' : 'Klik halaman untuk menyalakan suara',
          kritis > 0 ? 'Sentimen Kritis belum ditangani' : 'Tiket terlambat penanganan',
          'Masih ada ' + rincian.join(' dan ') + '.', kritis > 0 ? '/alarm?level=kritis' : '/eskalasi');
      }
    }

    jumlahTerakhir = jumlah;
    if (idBaru) {
      terakhirId = idBaru;
      try { sessionStorage.setItem(KUNCI_TERAKHIR, idBaru); } catch (e) {}
    } else if (jumlah === 0) {
      terakhirId = '';
      try { sessionStorage.removeItem(KUNCI_TERAKHIR); } catch (e) {}
    }
  }

  // Polling tetap jalan saat tab tersembunyi, tetapi peramban memperlambatnya (sekitar 1 menit).
  // Web Push (sw.js) membangunkan tab segera dan menampilkan notifikasi sistem walau tab ditutup.
  async function perbaruiJumlah(dariPolling) {
    try {
      var response = await fetch('/notifikasi/belum-dibaca', {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        cache: 'no-store'
      });
      if (!response.ok) return;
      tampilkanJumlah(await response.json(), !!dariPolling);
    } catch (error) {
      // Badge tetap memakai angka saat halaman dimuat.
    }
  }

  window.setInterval(function () { perbaruiJumlah(true); }, 15000);

  var tombolPush = document.querySelector('[data-notifikasi-push]');
  if (tombolPush && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window) {
    navigator.serviceWorker.register('/sw.js').catch(function () {});
    navigator.serviceWorker.addEventListener('message', function (event) {
      if (event.data && event.data.jenis === 'senlert-notifikasi') perbaruiJumlah(true);
    });

    var kunciKeByte = function (base64) {
      var mentah = atob((base64 + '='.repeat((4 - base64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/'));
      return Uint8Array.from(mentah, function (c) { return c.charCodeAt(0); });
    };
    var statusPush = function (langganan) {
      (tombolPush.closest('[data-notifikasi-push-baris]') || tombolPush).hidden = false;
      var aktif = !!langganan && Notification.permission === 'granted';
      tombolPush.setAttribute('aria-pressed', aktif ? 'true' : 'false');
      tombolPush.textContent = Notification.permission === 'denied' ? 'Notif perangkat: Diblokir' : (aktif ? 'Notif perangkat: Aktif' : 'Aktifkan notif perangkat');
      tombolPush.title = Notification.permission === 'denied'
        ? 'Izinkan notifikasi untuk situs ini di pengaturan browser, lalu muat ulang halaman.'
        : 'Notifikasi tetap muncul walau tab SAS di latar atau ditutup.';
    };
    var sinkronPush = async function (minta) {
      var reg = await navigator.serviceWorker.ready;
      var langganan = await reg.pushManager.getSubscription();
      if (!langganan && minta && (await Notification.requestPermission()) === 'granted') {
        langganan = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: kunciKeByte(tombolPush.dataset.kunci) });
      }
      if (langganan && Notification.permission === 'granted') {
        // Kirim ulang sekali per sesi tab supaya langganan ikut pengguna yang sedang masuk.
        var penanda = 'senlert_push_' + tombolPush.dataset.pengguna;
        var tercatat = null;
        try { tercatat = sessionStorage.getItem(penanda); } catch (e) {}
        if (minta || tercatat !== langganan.endpoint) {
          var r = await fetch('/notifikasi/push', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': tombolPush.dataset.token },
            body: JSON.stringify(langganan.toJSON())
          });
          if (r.ok) { try { sessionStorage.setItem(penanda, langganan.endpoint); } catch (e) {} }
        }
      }
      statusPush(langganan);
    };
    tombolPush.addEventListener('click', function () {
      siapkanAudio();
      sinkronPush(true).catch(function () { tombolPush.textContent = 'Notif perangkat: Gagal'; });
    });
    sinkronPush(false).catch(function () {});
  }

  const panel = document.getElementById('panel-notifikasi');
  if (!panel?.showModal) return;

  const tombolTesSuara = panel.querySelector('[data-notifikasi-sound-test]');

  if (tombolTesSuara) {
    tombolTesSuara.addEventListener('click', function () {
      putarNadaNotifikasi();
    });
  }

  const isi = panel.querySelector('[data-notifikasi-panel]');
  const status = panel.querySelector('[data-notifikasi-status]');
  const tutup = panel.querySelector('[autofocus]');
  let memuat = false;

  async function muatPanel() {
    const response = await fetch(panel.dataset.url, {redirect: 'error', cache: 'no-store'});
    if (!response.ok) throw new Error();
    isi.innerHTML = await response.text();
    const slot = panel.querySelector('[data-notifikasi-slot-semua]');
    const semua = isi.querySelector('.notification-mark-all');
    if (slot) slot.replaceChildren(...(semua ? [semua] : []));
  }

  bell.addEventListener('click', async (event) => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    panel.showModal();
    if (memuat) return;
    memuat = true;
    isi.replaceChildren();
    status.textContent = 'Memuat notifikasi…';
    try {
      await muatPanel();
      status.textContent = '';
      await perbaruiJumlah(false);
    } catch {
      status.textContent = 'Notifikasi tidak bisa dimuat. Buka halaman notifikasi untuk mencoba lagi.';
    } finally {
      memuat = false;
    }
  });

  panel.addEventListener('click', (event) => {
    if (event.target === panel) panel.close();
  });

  // Di panel, bukan di isi: form "Tandai semua dibaca" sudah dipindah ke kepala panel. Form tutup (method=dialog) dibiarkan.
  panel.addEventListener('submit', async (event) => {
    if (event.target.getAttribute('method') === 'dialog') return;
    event.preventDefault();
    if (memuat) return;
    memuat = true;
    const form = event.target;
    const tombol = event.submitter;
    if (tombol) tombol.disabled = true;
    try {
      const response = await fetch(form.action, {
        method: 'POST', body: new FormData(form),
        headers: {Accept: 'application/json'}, redirect: 'error',
      });
      if (!response.ok) throw new Error();
      tampilkanJumlah(await response.json(), false);
      if (panel.open) tutup.focus();
      await muatPanel();
      status.textContent = 'Status notifikasi diperbarui.';
    } catch {
      status.textContent = 'Tidak bisa memperbarui panel. Buka halaman notifikasi untuk mencoba lagi.';
    } finally {
      if (tombol) tombol.disabled = false;
      memuat = false;
    }
  });
})();
