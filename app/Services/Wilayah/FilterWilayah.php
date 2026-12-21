<?php

namespace App\Services\Wilayah;

use App\Models\Pengguna;
use App\Models\Satuan;
use Illuminate\Support\Collection;

/**
 * Filter wilayah bertingkat (Polda lalu sub-satuan Polres/Polresta/Polrestabes) sesuai cakupan pengguna.
 */
class FilterWilayah
{
    public function __construct(private readonly CakupanTiket $cakupan) {}

    /**
     * Siapkan pilihan dropdown Polda dan sub-satuan serta daftar ID satuan untuk query.
     *
     * @return array{
     *     polda: ?int,
     *     wilayah: ?int,
     *     poldaPilihan: Collection<int, Satuan>,
     *     subPilihan: Collection<int, Satuan>,
     *     subPerPolda: array<int, list<array{id: int, nama: string}>>,
     *     idsFilter: ?list<int>
     * }
     */
    public function siapkan(Pengguna $pengguna, ?int $poldaId, ?int $wilayahId): array
    {
        $satuanCakupan = $this->cakupan->satuan($pengguna)
            ->where('aktif', true)
            ->orderBy('nama')
            ->get(['id', 'nama', 'jenis', 'parent_id', 'path']);

        $poldaPilihan = $satuanCakupan->where('jenis', 'polda')->values();
        $idPolda = $poldaPilihan->pluck('id')->all();

        // Lingkup sementara hanya Mabes dan Polda: Polres tidak ditawarkan sebagai pilihan filter.
        // Parameter wilayah (id Polres) tetap diterima agar tautan lama dan pembatasan cakupan tetap berlaku.
        $subSatuan = collect();

        $subPerPolda = [];
        foreach ($subSatuan as $sub) {
            $indukPoldaId = $this->poldaDariPath($sub, $idPolda);
            if ($indukPoldaId !== null) {
                $subPerPolda[$indukPoldaId][] = ['id' => $sub->id, 'nama' => $sub->nama];
            }
        }

        $wilayahTerpilih = $wilayahId ? $satuanCakupan->firstWhere('id', $wilayahId) : null;
        if ($wilayahTerpilih && $wilayahTerpilih->jenis === 'polda') {
            $poldaId ??= $wilayahTerpilih->id;
            $wilayahTerpilih = null;
        }

        $poldaTerpilih = $poldaId ? $poldaPilihan->firstWhere('id', $poldaId) : null;

        if ($wilayahTerpilih && ! $poldaTerpilih) {
            $indukId = $this->poldaDariPath($wilayahTerpilih, $idPolda);
            $poldaTerpilih = $indukId ? $poldaPilihan->firstWhere('id', $indukId) : null;
        }

        $poldaUntukSub = $poldaTerpilih ?? ($poldaPilihan->count() === 1 ? $poldaPilihan->first() : null);

        if ($wilayahTerpilih && $poldaTerpilih && $this->poldaDariPath($wilayahTerpilih, $idPolda) !== $poldaTerpilih->id) {
            $wilayahTerpilih = null;
        }

        $subPilihan = $poldaUntukSub
            ? $subSatuan->filter(fn (Satuan $s) => $this->poldaDariPath($s, $idPolda) === $poldaUntukSub->id)->values()
            : collect();

        $target = $wilayahTerpilih ?? $poldaTerpilih;

        return [
            'polda' => $poldaTerpilih?->id,
            'wilayah' => $wilayahTerpilih?->id,
            'poldaPilihan' => $poldaPilihan,
            'subPilihan' => $subPilihan,
            'subPerPolda' => $subPerPolda,
            'idsFilter' => $target ? $this->cakupan->idSatuanTurunan($target) : null,
        ];
    }

    /** @param list<int> $idPolda */
    private function poldaDariPath(Satuan $satuan, array $idPolda): ?int
    {
        foreach (array_reverse(array_filter(explode('/', (string) $satuan->path))) as $segmen) {
            $id = (int) $segmen;
            if (in_array($id, $idPolda, true)) {
                return $id;
            }
        }

        return null;
    }
}
