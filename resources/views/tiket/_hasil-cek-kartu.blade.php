@if ($bolehHasilCek)
      <section class="tk-ref-card tk-ref-section tk-hasil-kartu @unless ($hasilFinal) is-perlu @endunless" aria-labelledby="tk-hasil-title"><h3 id="tk-hasil-title" class="tk-ref-heading">Catat hasil cek</h3><p class="tk-ref-meta">Pilih hasil pengecekan di lapangan. Hasil resmi menjadi syarat penutupan tiket.</p><div class="tk-ref-actions">
          <form method="post" action="/tiket/{{ $tiket->id }}/hasil-cek" class="tk-hasil">@csrf
            <label for="tkAlasanCek">Catatan hasil cek (wajib diisi)</label>
            @error('alasan', 'hasilCek')<span id="tkAlasanCek-galat" class="tk-galat-bidang" role="alert">{{ $message }}</span>@enderror
            <textarea id="tkAlasanCek" name="alasan" rows="2" maxlength="1000" required @error('alasan', 'hasilCek') aria-invalid="true" aria-describedby="tkAlasanCek-galat" @enderror>{{ old('alasan') }}</textarea>
            <div class="tk-hasil-grid">@foreach (\Illuminate\Support\Arr::except(\App\Models\HasilCek::LABEL, ['salah_wilayah']) as $kode => $nama)<button type="submit" name="hasil" value="{{ $kode }}" class="secondary">{{ $nama }}</button>@endforeach</div>
          </form>
      </div></section>
@endif
