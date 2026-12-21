<?php

namespace App\Services\Notifikasi;

use App\Enums\Hak;
use App\Enums\LevelIsu;
use App\Enums\PeranKode;
use App\Enums\Platform;
use App\Models\Isu;
use App\Models\SumberKonten;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\Satuan;
use App\Models\Tiket;
use App\Notifications\IsuNotifikasi;
use App\Notifications\TiketNotifikasi;
use App\Services\Wilayah\CakupanTiket;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Menentukan penerima notifikasi tiket dari cakupan satuan, lalu mengirimkannya.
 */
class NotifikasiService
{
    /**
     * Pengguna dengan peran tertentu yang cakupannya memuat satuan tujuan tiket.
     *
     * @param  list<PeranKode>  $peran
     * @return Collection<int, Pengguna>
     */
    public function penerimaTiket(Tiket $tiket, array $peran): Collection
    {
        $satuan = $tiket->satuanTujuan()->firstOrFail();
        $idPeran = Peran::whereIn('dasar', array_map(fn (PeranKode $p) => $p->value, $peran))->pluck('id');
        $idCakupan = Satuan::query()->whereRaw('? LIKE path || \'%\'', [$satuan->path])->pluck('id');

        return Pengguna::query()
            ->where('aktif', true)
            ->whereHas('penugasanPeran', function ($q) use ($idPeran, $idCakupan) {
                $q->whereIn('peran_id', $idPeran)->whereIn('cakupan_satuan_id', $idCakupan)
                    ->where(fn ($q) => $q->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>', now()));
            })
            ->get();
    }

    /** Semua pengguna aktif yang ditugaskan langsung di satuan tujuan tiket (satu Polda, tanpa pembagian peran). */
    public function penerimaSatuanTujuan(Tiket $tiket): Collection
    {
        return Pengguna::query()->where('aktif', true)
            ->whereHas('penugasanPeran', fn ($q) => $q->where('cakupan_satuan_id', $tiket->satuan_tujuan_id)
                ->where(fn ($q) => $q->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>', now())))
            ->get();
    }

    public function penerimaOperatorPolda(Tiket $tiket): Collection
    {
        $satuan = $tiket->satuanTujuan()->firstOrFail();
        if ($satuan->jenis !== 'polda') {
            return collect();
        }

        $idPeran = Peran::where('dasar', PeranKode::Operator->value)->pluck('id');

        return Pengguna::query()->where('aktif', true)
            ->whereHas('penugasanPeran', fn ($q) => $q->whereIn('peran_id', $idPeran)
                ->where('cakupan_satuan_id', $satuan->id)
                ->where(fn ($q) => $q->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>', now())))
            ->get()
            ->filter(fn (Pengguna $pengguna) => $pengguna->semuaPeranan()->contains(fn ($peran) =>
                $peran->peran === PeranKode::Operator && $peran->cakupan->id === $satuan->id
                && in_array(Hak::TiketLihat->value, $peran->hak, true)))
            ->values();
    }

    /** Akun tingkat Mabes yang boleh membuat dan mengirim tiket: penerima permintaan pengalihan dari Polda. */
    public function penerimaMabes(): Collection
    {
        return Pengguna::query()->where('aktif', true)->get()
            ->filter(fn (Pengguna $p) => $p->semuaPeranan()->contains(
                fn ($peran) => $peran->cakupan->jenis === 'mabes' && in_array(Hak::TiketBuat->value, $peran->hak, true)))
            ->values();
    }

    /** Pengguna aktif pemegang hak Scrap Now (Operator dan Command Center bawaan): pemantau alert. */
    public function pemantau(): Collection
    {
        return Pengguna::query()->where('aktif', true)->get()
            ->filter(fn (Pengguna $p) => $p->semuaPeranan()->contains(
                fn ($peran) => in_array(Hak::PengambilanManual->value, $peran->hak, true)))
            ->values();
    }

    /** Alert naik ke Tinggi atau Kritis: beri tahu pemantau dan akun Polda yang cakupannya memuat alert ini. */
    public function beritahuLevelNaik(Isu $isu, ?LevelIsu $dari): void
    {
        $level = $isu->level->label();
        $pesan = sprintf('"%s" naik dari %s ke %s.', $isu->ringkasan, $dari?->label() ?? 'baru', $level);
        if ($isu->satuan_wilayah_id && $wilayah = Satuan::find($isu->satuan_wilayah_id)) {
            $pesan .= " Wilayah: {$wilayah->nama}.";
        }

        // Peran "Polda" (dasar Supervisor) tidak memegang hak Scrap Now, jadi ditambahkan di sini.
        $akunPolda = Pengguna::query()->where('aktif', true)->get()
            ->filter(fn (Pengguna $p) => $p->semuaPeranan()->contains(fn ($peran) => $peran->peran === PeranKode::Supervisor
                && $peran->cakupan->jenis === 'polda' && in_array(Hak::MenuAlarm->value, $peran->hak, true)));

        $this->pemantau()->merge($akunPolda)->unique('id')
            ->filter(fn (Pengguna $p) => app(CakupanTiket::class)->isu($p)->whereKey($isu->id)->exists())
            ->each(fn (Pengguna $p) => $p->notify(new IsuNotifikasi("Sentimen naik ke {$level}", $pesan, $isu->id, $isu->level->value)));
    }

    /** Command Center Mabes dan semua pengguna Polda (termasuk Command Center Polda) yang membawahi wilayah data: penerima pantauan. */
    public function penerimaPantau(Isu $isu): Collection
    {
        $path = $isu->satuanWilayah?->path;
        $polda = $path === null ? collect()
            : Satuan::query()->where('jenis', 'polda')->get()->filter(fn (Satuan $s) => str_starts_with($path, $s->path))->pluck('id');

        return Pengguna::query()->where('aktif', true)
            ->whereHas('penugasanPeran', fn ($q) => $q
                ->where(fn ($q) => $q->where(fn ($q) => $q->whereHas('peran', fn ($p) => $p->where('dasar', PeranKode::CommandCenter->value))
                    ->whereHas('cakupan', fn ($s) => $s->where('jenis', 'mabes')))
                    ->orWhereIn('cakupan_satuan_id', $polda))
                ->where(fn ($q) => $q->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>', now())))
            ->get();
    }

    /** Teks menyebut Kapolri (kata ews.mention.kapolri). "Wakapolri" tidak dihitung; "@suyudiarioseto" tetap cocok lewat "arioseto". */
    public static function menyebutKapolri(string $teks): bool
    {
        $kata = array_filter(array_map(fn ($k) => preg_quote(trim($k), '/'), explode(',', mb_strtolower((string) config('ews.mention.kapolri')))));

        return $kata !== [] && preg_match('/(?<!wa)(?:'.implode('|', $kata).')/iu', $teks) === 1;
    }

    /**
     * Postingan negatif yang menyebut Kapolri dan baru terbit: beri tahu penerima pantauan sekali per postingan, tanpa menunggu level Tinggi.
     * Unggahan akun resmi sendiri (mention 'langsung') dan postingan lama (lewat ews.mention.kapolri_segar_jam) tidak diberitahukan.
     */
    public function beritahuKapolri(SumberKonten $sumber): void
    {
        if (Isu::$tanpaNotifikasi || $sumber->sentimen !== 'negatif' || ! self::menyebutKapolri((string) $sumber->teks)
            || $sumber->diambil_pada?->lt(now()->subHours((int) config('ews.mention.kapolri_segar_jam')))) {
            return;
        }
        $isu = $sumber->isu()->wherePivot('jenis', '<>', 'langsung')->orderBy('isu.id')->first();
        if (! $isu || ! Cache::add('ews.kapolri.diberitahu.'.$sumber->id, true, now()->addDays(2))) {
            return;
        }

        $pesan = Platform::label($sumber->platform).': "'.Str::limit(trim((string) $sumber->teks), 140).'"';
        $this->penerimaPantau($isu)->each(fn (Pengguna $p) => $p->notify(new IsuNotifikasi('Kapolri disebut negatif', $pesan, $isu->id)));
    }

    public function kirim(Collection $penerima, string $judul, string $pesan, Tiket $tiket): void
    {
        foreach ($penerima as $pengguna) {
            $pengguna->notify(new TiketNotifikasi($judul, $pesan, $tiket->id, $tiket->nomor));
        }
    }
}
