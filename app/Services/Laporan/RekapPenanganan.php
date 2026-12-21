<?php

namespace App\Services\Laporan;

use App\Enums\LevelIsu;
use App\Enums\Platform;
use App\Enums\StatusTiket;
use App\Models\Pengguna;
use App\Models\Satuan;
use App\Services\Ews\LevelOtomatis;
use App\Services\Wilayah\CakupanTiket;
use App\Services\Wilayah\FilterWilayah;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Sumber data tunggal rekap penanganan: halaman, PDF, dan Excel memakai hasil yang sama. */
class RekapPenanganan
{
    private const ZONA = 'Asia/Jakarta';

    private const LEVEL = ['kritis', 'tinggi', 'sedang', 'rendah'];

    /** @return array{periode: string, tanggal: CarbonImmutable, bulan: CarbonImmutable, level: list<string>, status: string, polda: ?int, wilayah: ?int} */
    public static function filter(Request $request): array
    {
        $teks = static fn ($v): ?string => is_string($v) || is_int($v) ? trim((string) $v) : null;
        $waktu = static function (?string $nilai, string $format, string $bawaan): CarbonImmutable {
            $hasil = $nilai !== null && $nilai !== '' ? CarbonImmutable::createFromFormat('!'.$format, $nilai, self::ZONA) : false;

            // createFromFormat meluapkan tanggal mustahil (31 Feb); tolak kalau hasilnya tidak sama dengan masukan.
            return $hasil && $hasil->format($format) === $nilai ? $hasil : CarbonImmutable::createFromFormat('!'.$format, $bawaan, self::ZONA);
        };
        $sekarang = CarbonImmutable::now(self::ZONA);
        $level = $request->query('level');
        $level = is_array($level) ? $level : explode(',', (string) (is_string($level) ? $level : ''));
        $polda = $teks($request->query('polda'));
        $wilayah = $teks($request->query('wilayah'));
        $status = $teks($request->query('status'));

        return [
            'periode' => $teks($request->query('periode')) === 'bulanan' ? 'bulanan' : 'harian',
            'tanggal' => $waktu($teks($request->query('tanggal')), 'Y-m-d', $sekarang->format('Y-m-d'))->startOfDay(),
            'bulan' => $waktu($teks($request->query('bulan')), 'Y-m', $sekarang->format('Y-m'))->startOfMonth(),
            'level' => array_values(array_intersect(self::LEVEL, array_map(fn ($v) => is_string($v) ? strtolower(trim($v)) : '', $level))),
            'status' => in_array($status, ['sudah', 'belum'], true) ? $status : 'semua',
            'polda' => $polda !== null && ctype_digit($polda) && (int) $polda > 0 ? (int) $polda : null,
            'wilayah' => $wilayah !== null && ctype_digit($wilayah) && (int) $wilayah > 0 ? (int) $wilayah : null,
        ];
    }

    /** @return array{baris: Collection, ringkasan: array, terpotong: bool, judul: string, filter_teks: string} */
    public function data(Pengguna $pengguna, array $f, int $batas): array
    {
        $wilayahFilter = app(FilterWilayah::class)->siapkan($pengguna, $f['polda'], $f['wilayah']);
        [$awal, $akhir] = $f['periode'] === 'bulanan'
            ? [$f['bulan'], $f['bulan']->addMonth()]
            : [$f['tanggal'], $f['tanggal']->addDay()];

        $dasar = fn (): Builder => app(CakupanTiket::class)->isu($pengguna)
            ->where('isu.created_at', '>=', $awal->utc())
            ->where('isu.created_at', '<', $akhir->utc())
            ->when($f['level'] !== [], fn (Builder $q) => $q->whereIn('level', $f['level']))
            ->when($wilayahFilter['idsFilter'] !== null, fn (Builder $q) => $q->whereIn('satuan_wilayah_id', $wilayahFilter['idsFilter']))
            ->when($f['status'] === 'sudah', fn (Builder $q) => $q->whereHas('tiket', fn (Builder $t) => $t->where('status', StatusTiket::Tertangani)))
            ->when($f['status'] === 'belum', fn (Builder $q) => $q->whereDoesntHave('tiket', fn (Builder $t) => $t->where('status', StatusTiket::Tertangani)));

        $perLevel = array_merge(array_fill_keys(self::LEVEL, 0),
            $dasar()->reorder()->selectRaw('level, count(*) as jumlah')->groupBy('level')->pluck('jumlah', 'level')
                ->map(fn ($n) => (int) $n)->all());
        $total = array_sum($perLevel);
        $sudah = $dasar()->whereHas('tiket', fn (Builder $t) => $t->where('status', StatusTiket::Tertangani))->count();

        $isu = $dasar()->with(['sumber', 'satuanWilayah', 'tiket.bukti'])->orderByDesc('isu.created_at')->orderByDesc('isu.id')->limit($batas + 1)->get();

        return [
            'baris' => $isu->take($batas)->map(fn ($i) => $this->baris($i))->values(),
            'ringkasan' => ['total' => $total, 'per_level' => $perLevel, 'sudah' => $sudah, 'belum' => $total - $sudah],
            'terpotong' => $isu->count() > $batas,
            'judul' => $f['periode'] === 'bulanan'
                ? 'Rekap penanganan bulanan · '.$f['bulan']->locale('id')->translatedFormat('F Y')
                : 'Rekap penanganan harian · '.$f['tanggal']->locale('id')->translatedFormat('l, j F Y'),
            'filter_teks' => $this->teksFilter($f, $wilayahFilter),
        ];
    }

    private function baris(\App\Models\Isu $isu): array
    {
        $utama = $isu->sumber->sortByDesc('engagement')->first();
        $tiket = $isu->tiket->sortByDesc('id')->first();
        $bukti = $tiket?->bukti ?? collect();
        $berkas = $bukti->filter(fn ($b) => filled($b->berkas_path));
        $terakhirBerkas = $berkas->sortByDesc('id')->first();
        $komentar = $bukti->where('tahap', 'respons')->filter(fn ($b) => filled($b->tautan))->sortByDesc('id')->first();
        $alasan = $isu->sumber->isEmpty() ? '' : app(LevelOtomatis::class)->analisis($isu->sumber)['alasan'];

        return [
            'waktu' => $isu->created_at->copy()->setTimezone(self::ZONA),
            'wilayah' => $isu->satuanWilayah?->nama ?? 'Belum ditentukan',
            'platform' => $utama ? Platform::label($utama->platform) : '-',
            'akun' => $utama?->akun ?: '-',
            'judul' => $isu->ringkasan,
            'isi' => mb_substr((string) $utama?->teks, 0, 240),
            'level' => $isu->level,
            'uraian' => (filled($isu->catatan_awal) ? $isu->catatan_awal.'. ' : '').$alasan,
            'status' => $tiket ? $tiket->status->label().' · '.$tiket->nomor : 'Belum ada tiket',
            'sudah' => $isu->tiket->contains(fn ($t) => $t->status === StatusTiket::Tertangani),
            'tiket_nomor' => $tiket?->nomor,
            'tiket_url' => $tiket ? url('/tiket/'.$tiket->id) : null,
            'tautan_postingan' => self::aman($utama?->tautan),
            'tautan_komentar' => self::aman($komentar?->tautan),
            'screenshot_url' => $tiket && $terakhirBerkas ? route('tiket.bukti.berkas', [$tiket->id, $terakhirBerkas->id, 'v' => $terakhirBerkas->versi()]) : null,
            'jumlah_screenshot' => $berkas->count(),
        ];
    }

    /** Tautan hasil pengambilan data hanya dipakai bila http(s), supaya tidak ada skema berbahaya di href. */
    private static function aman(?string $tautan): ?string
    {
        return $tautan !== null && preg_match('#^https?://#i', $tautan) ? $tautan : null;
    }

    private function teksFilter(array $f, array $wilayahFilter): string
    {
        $bagian = [];
        if ($f['level'] !== []) {
            $bagian[] = 'Level: '.implode(', ', array_map(fn ($l) => LevelIsu::from($l)->label(), $f['level']));
        }
        if ($f['status'] !== 'semua') {
            $bagian[] = 'Status: '.$f['status'].' ditangani';
        }
        $id = $wilayahFilter['wilayah'] ?? $wilayahFilter['polda'];
        if ($id && ($nama = Satuan::whereKey($id)->value('nama'))) {
            $bagian[] = 'Wilayah: '.$nama;
        }

        return implode(' · ', $bagian);
    }
}
