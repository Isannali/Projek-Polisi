{{-- Ambang interaksi: syarat jangkauan Tinggi dan Kritis (4 Desember 2026), juga penanda viral laporan pagi. --}}
    <section class="card panel adc-grup" id="grup-ambang" aria-labelledby="judul-ambang">
      <div class="panel-head">
        <div>
          <h3 id="judul-ambang">Batas interaksi per postingan</h3>
          <p class="sub">Sentimen hanya bisa jadi Tinggi atau Kritis kalau postingannya sudah ramai. Ramai artinya interaksinya mencapai angka di bawah ini, atau tayangannya mencapai batas tayangan di atas. Angka Tinggi juga dipakai untuk menandai postingan viral di laporan pagi.</p>
        </div>
      </div>
      @if ($galatAmbang = $errors->first('ambang') ?: collect($errors->get('ambang.*'))->flatten()->first() ?: $errors->first('konfigurasi'))
        <div class="callout bad" role="alert">{{ $galatAmbang }}</div>
      @endif
      <form method="post" action="/admin/konfigurasi/ambang" class="admin-config-form adc-form" id="form-ambang">
        @csrf
        <input type="hidden" name="ambang[rendah]" value="0">
        <p class="sub">Rendah: 0 sampai <output data-sampai="rendah">{{ number_format($ambang['sedang'] - 1, 0, ',', '.') }}</output> · sekarang {{ $isuPerLevel['rendah'] ?? 0 }} sentimen</p>
        {{-- Terkunci setelah disimpan; tombol Edit membuka kolom. Galat validasi langsung membuka mode edit. --}}
        <fieldset id="isi-ambang" class="adc-form" style="border:0;padding:0;margin:0" @disabled(! $errors->has('ambang') && ! $errors->has('ambang.*'))>
        @foreach (['sedang' => 'tinggi', 'tinggi' => 'kritis', 'kritis' => null] as $level => $berikut)
          <div class="adc-field">
            <label for="ambang-{{ $level }}">{{ ucfirst($level) }} mulai dari (interaksi)</label>
            <input id="ambang-{{ $level }}" name="ambang[{{ $level }}]" type="number" inputmode="numeric" min="1" max="1000000000" step="1" required value="{{ old('ambang.'.$level, $ambang[$level]) }}" aria-describedby="ambang-{{ $level }}-rentang">
            <div class="adc-bantu" id="ambang-{{ $level }}-rentang">
              @if ($berikut)
                Sampai <output data-sampai="{{ $level }}">{{ number_format($ambang[$berikut] - 1, 0, ',', '.') }}</output> interaksi
              @else
                Ke atas, tanpa batas
              @endif
              · sekarang {{ $isuPerLevel[$level] ?? 0 }} sentimen
            </div>
          </div>
        @endforeach
        </fieldset>
        @php $mulaiEdit = $errors->has('ambang') || $errors->has('ambang.*'); @endphp
        <div class="adc-tombol">
          <button type="button" class="fd-btn-outline" id="edit-ambang" @if ($mulaiEdit) hidden @endif>Ubah batas</button>
          <button class="fd-btn fd-btn-primary" id="simpan-ambang" @unless ($mulaiEdit) hidden @endunless>Simpan batas</button>
          <button type="button" class="fd-btn-outline" id="batal-ambang" @unless ($mulaiEdit) hidden @endunless>Batal</button>
        </div>
      </form>
      <script>
        (() => {
          const form = document.getElementById('form-ambang');
          const isi = document.getElementById('isi-ambang');
          const tombol = {edit: document.getElementById('edit-ambang'), simpan: document.getElementById('simpan-ambang'), batal: document.getElementById('batal-ambang')};
          const awal = Object.fromEntries([...isi.querySelectorAll('input')].map((el) => [el.id, el.value]));
          const mode = (ubah) => {
            isi.disabled = !ubah;
            tombol.edit.hidden = ubah;
            tombol.simpan.hidden = !ubah;
            tombol.batal.hidden = !ubah;
          };
          tombol.edit.addEventListener('click', () => { mode(true); isi.querySelector('input').focus(); });
          tombol.batal.addEventListener('click', () => {
            isi.querySelectorAll('input').forEach((el) => { el.value = awal[el.id]; });
            form.dispatchEvent(new Event('input'));
            mode(false);
          });
        })();
        document.getElementById('form-ambang').addEventListener('input', () => {
          Object.entries({rendah: 'sedang', sedang: 'tinggi', tinggi: 'kritis'}).forEach(([level, berikut]) => {
            const batas = Number(document.getElementById('ambang-' + berikut).value);
            document.querySelector(`[data-sampai="${level}"]`).value = batas > 0 ? (batas - 1).toLocaleString('id-ID') : '—';
          });
        });
      </script>
    </section>
