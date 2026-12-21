<?php

namespace App\Services\Laporan;

use App\Enums\Platform;
use App\Models\MetrikPostingan;
use App\Models\Satuan;
use App\Models\SumberKonten;
use App\Services\Ews\PotensiViral;
use App\Services\Ews\SkorEws;
use App\Services\Konfigurasi\ParameterService;
use App\Support\Zona;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Laporan pagi (notulen 1 Des 2026): postingan 24 jam terakhir yang sudah viral dan yang berpotensi viral,
 * per cakupan satuan. Viral = interaksi mencapai ambang Tinggi atau tayangan di atas batas Kritis.
 * Berpotensi viral = belum viral tetapi ditandai naik cepat oleh Pantau viral.
 */
class LaporanPagi
{
    public const BATAS_BARIS = 30;

    /** @return array{viral: Collection<int, array<string, mixed>>, potensi: Collection<int, array<string, mixed>>} */
    public function data(Satuan $cakupan, CarbonImmutable $sampai): array
    {
        $dari = $sampai->subDay();
        $interaksi = (int) app(SkorEws::class)->ambangAktif()['tinggi'];
        $tayangan = (int) app(ParameterService::class)->nilai('kritis_tayangan');

        $postingan = SumberKonten::query()
            // Postingan yang masuk sistem dalam 24 jam laporan (created_at), sama dengan Ringkasan; laju viral tetap dari waktu terbit.
            ->whereBetween('created_at', [$dari->utc(), $sampai->utc()])
            ->when($cakupan->jenis !== 'mabes', fn ($q) => $q->whereHas('isu', fn ($i) => $i->whereIn('satuan_wilayah_id', Satuan::query()->denganTurunan($cakupan)->select('id'))))
            ->with('isu.satuanWilayah:id,nama')
            ->get();

        $viral = fn (SumberKonten $s) => (int) $s->engagement >= $interaksi || ($s->impresi_tersedia && (int) $s->impresi > $tayangan);
        $naikCepat = MetrikPostingan::query()->where('lonjakan', true)
            ->whereBetween('diambil_pada', [$dari->utc(), $sampai->utc()])
            ->whereIn('sumber_konten_id', $postingan->modelKeys())->pluck('sumber_konten_id')->flip();

        $urut = fn (Collection $c) => $c->sortByDesc(fn (SumberKonten $s) => [(int) $s->engagement, (int) $s->impresi])->take(self::BATAS_BARIS)->values()->map(fn ($s) => $this->baris($s));

        return [
            'viral' => $urut($postingan->filter($viral)),
            // Rumus yang sama dengan kartu Data Potensi Viral: ditandai perlu ditangani Polri, lalu naik cepat atau laju sejak terbit
            // diperkirakan sampai batas viral (PotensiViral).
            'potensi' => $urut($postingan->reject($viral)->filter(fn (SumberKonten $s) => $s->perlu_polri === true && ($naikCepat->has($s->id) || PotensiViral::hitung((int) $s->engagement,
                $s->impresi_tersedia ? (int) $s->impresi : null, $s->diambil_pada, $sampai, $interaksi, $tayangan)['persen'] >= 100))),
        ];
    }

    /** @return array<string, mixed> */
    private function baris(SumberKonten $s): array
    {
        $isu = $s->isu->sortByDesc(fn ($i) => $i->level->urutan())->first();

        return [
            'platform' => Platform::label($s->platform),
            'akun' => $s->akun ? '@'.ltrim($s->akun, '@') : '—',
            'teks' => Str::limit((string) $s->teks, 220),
            'waktu' => $s->diambil_pada?->copy()->timezone(Zona::nama())->format('d/m H.i'),
            'interaksi' => (int) $s->engagement,
            'tayangan' => $s->impresi_tersedia ? (int) $s->impresi : null,
            'sentimen' => $s->sentimen,
            'wilayah' => $isu?->satuanWilayah?->nama ?? 'Wilayah belum ditentukan',
            'level' => $isu?->level->label(),
            'tautan' => $s->tautanPublik(),
        ];
    }
}
