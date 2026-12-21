<?php

namespace App\Console\Commands;

use App\Enums\StatusVerifikasi;
use App\Models\Isu;
use App\Models\KataKunci;
use App\Models\Satuan;
use App\Models\SumberKonten;
use App\Services\Ingesti\IngestKonten;
use App\Services\Ingesti\KlasifikasiAi;
use App\Services\Ingesti\PengaturanAi;
use App\Services\Ingesti\PenilaianSusulan;
use App\Services\Isu\IsuService;
use App\Services\Wilayah\PenentuWilayah;
use Illuminate\Console\Command;

/**
 * Membaca ulang sentimen postingan berlabel negatif (atau label lain lewat --sentimen) dengan prompt autonomus terbaru, lalu menghitung ulang level
 * alertnya. Untuk memperbaiki alert lama yang terlanjur Kritis karena laporan kegiatan biasa dibaca negatif.
 * Kuota harian autonomus tetap berlaku: bila habis, sisa postingan dilewati dan bisa dijalankan lagi besok.
 *
 * Dengan --belum-dibaca yang dibaca adalah postingan yang belum pernah dibaca autonomus (ringkasannya kosong, mis.
 * saat penyedia menolak karena nama model salah): topik, sentimen, ringkasan, dan lokasinya diisi, dan alert tanpa
 * tiket yang seluruh postingannya berbahasa asing ditandai tidak relevan. Tidak ada baris yang dihapus.
 *
 * Dengan --perlu-polri hanya tanda "perlu ditangani Polri" yang diisi untuk postingan beralert yang belum punya tanda (data sebelum
 * 9 Des 2026), supaya Data Potensi Viral langsung terisi. Sentimen, skor, dan jejak penilaian tidak diubah.
 */
class KlasifikasiUlangCommand extends Command
{
    protected $signature = 'ews:klasifikasi-ulang
        {--hari=7 : Postingan yang diambil dalam sekian hari terakhir (1 sampai 90)}
        {--maks=300 : Paling banyak postingan yang dibaca ulang}
        {--belum-dibaca : Baca postingan yang belum pernah dibaca autonomus, bukan yang berlabel negatif}
        {--menunggu : Nilai postingan yang sentimennya masih kosong karena Autonomus tidak tersedia saat diambil}
        {--sentimen=negatif : Label yang dibaca ulang: negatif, netral, positif, lain, atau semua}
        {--berisiko : Cek ulang netral/positif hari ini yang perlu ditangani Polri, memuat kata berisiko, atau ramai (sekali per postingan)}
        {--perlu-polri : Hanya isi tanda perlu ditangani Polri yang masih kosong; sentimen tidak diubah}
        {--jalankan : Panggil autonomus dan simpan; tanpa opsi ini hanya menghitung calon}';

    protected $description = 'Baca ulang sentimen postingan negatif dengan prompt terbaru dan hitung ulang level alertnya.';

    public function handle(PengaturanAi $pengaturan, KlasifikasiAi $ai, PenilaianSusulan $penilaian, IngestKonten $ingest): int
    {
        if ($this->option('berisiko')) {
            return $this->berisiko($pengaturan, $ai, $ingest);
        }
        $hari = max(1, min(90, (int) $this->option('hari')));
        $maks = max(1, (int) $this->option('maks'));
        $menunggu = (bool) $this->option('menunggu');
        $polri = (bool) $this->option('perlu-polri');
        $belum = (bool) $this->option('belum-dibaca') || $menunggu;
        $label = $this->option('sentimen');
        if (! in_array($label, ['negatif', 'netral', 'positif', 'lain', 'semua'], true)) {
            $this->error('--sentimen harus negatif, netral, positif, lain, atau semua.');

            return self::FAILURE;
        }
        $calon = SumberKonten::query()
            ->when($polri, fn ($q) => $q->whereNull('perlu_polri')->whereHas('isu'), fn ($q) => $q->when($belum, fn ($q) => $menunggu ? $q->whereNull('sentimen') : $q->whereNull('ringkasan_ai'), fn ($q) => $label === 'semua' ? $q->whereNotNull('sentimen') : $q->where('sentimen', $label)))
            ->where('diambil_pada', '>=', now()->subDays($hari))
            // Koreksi manusia (koreksi_sentimen) tidak dibalikkan oleh mesin; --perlu-polri tidak mengubah sentimen, jadi tetap mengisi tandanya.
            ->when(! $polri, fn ($q) => $q->whereDoesntHave('koreksi'))
            ->whereNotNull('teks');
        if ($menunggu && ! $polri) {
            $tanpaTeks = (clone $calon)->select(['id', 'teks'])->toBase()->lazyById(500)
                ->reject(fn ($sumber) => KlasifikasiAi::punyaTeksUntukPenilaian($sumber->teks))
                ->pluck('id')->all();
            if ($tanpaTeks !== []) {
                $calon->whereIntegerNotInRaw('id', $tanpaTeks);
                $this->line(count($tanpaTeks).' postingan tanpa teks setelah tautan disaring; tidak dikirim ke Autonomus.');
            }
        }
        $seluruhnya = (clone $calon)->count();
        $jumlah = min($maks, $seluruhnya);

        if (! $this->option('jalankan')) {
            $this->info("{$jumlah} postingan ".($polri ? 'yang belum punya tanda perlu ditangani Polri' : ($menunggu ? 'yang menunggu penilaian autonomus' : ($belum ? 'yang belum dibaca autonomus' : ($label === 'semua' ? 'bersentimen' : $label))))." dalam {$hari} hari terakhir akan dibaca ulang"
                .($seluruhnya > $jumlah ? " (seluruhnya {$seluruhnya}, dibatasi --maks)" : '').'. Jalankan dengan --jalankan untuk menyimpan.');

            return self::SUCCESS;
        }

        // Jadwal per jam: tanpa calon tidak perlu menyentuh konfigurasi atau kuota.
        if ($jumlah === 0) {
            $this->info('0 postingan menunggu dibaca.');

            return self::SUCCESS;
        }

        $konfigurasi = $pengaturan->aktif();
        if (! $konfigurasi) {
            $this->error('Penilaian Autonomus tidak aktif: '.$pengaturan->alasanNonaktif().'.');

            return self::FAILURE;
        }

        // Kuota habis membuat setiap panggilan gagal diam-diam; sebut sejak awal supaya penyebabnya jelas.
        $kuota = app(\App\Services\Ingesti\KuotaAi::class);
        $batas = $kuota->kuota();
        $terpakai = $kuota->pemakaianHariIni();
        $this->line('Kuota autonomus harian: '.($batas > 0 ? $batas : 'tanpa batas').', terpakai hari ini: '.$terpakai.'.');
        if ($batas > 0 && $terpakai >= $batas) {
            $this->error('Kuota autonomus harian sudah habis. Naikkan Parameter "Kuota panggilan autonomus per hari" atau jalankan lagi besok.');

            return self::FAILURE;
        }

        // Pilihan topik wajib terisi untuk prompt. Wilayah hanya dipakai untuk alert yang masih tanpa wilayah (lihat di bawah).
        $topik = KataKunci::query()->whereNotNull('topik')->distinct()->orderBy('topik')->pluck('topik')->all();
        $satuan = Satuan::query()->where('aktif', true)->whereNotIn('jenis', ['mabes', Satuan::INSTANSI])
            ->orderBy('kode')->get(['id', 'kode', 'nama', 'jenis', 'path'])->keyBy('kode');
        $penentu = app(PenentuWilayah::class);
        $berubah = 0;
        $gagal = 0;
        $gagalBeruntun = 0;
        $isuTerdampak = collect();
        $asing = [];

        if ($menunggu) {
            // Paling depan (QC 15 Des 2026), sampai separuh jatah: alert Kritis dan postingan yang menyebut Kapolri.
            $kataKapolri = array_values(array_filter(array_map('trim', explode(',', mb_strtolower((string) config('ews.mention.kapolri'))))));
            $utama = (clone $calon)->where(fn ($q) => $q->whereHas('isu', fn ($i) => $i->where('level', \App\Enums\LevelIsu::Kritis))
                ->orWhere(fn ($w) => array_map(fn (string $k) => $w->orWhereMengandung('teks', $k), $kataKapolri)))
                ->orderByRaw('penilaian_dicoba_pada is not null')->orderBy('penilaian_dicoba_pada')->orderByDesc('engagement')->limit(intdiv($maks, 2))->get();
            // Seperlima jatah dibaca lebih dulu untuk yang paling lama tidak tersentuh (sejak tersimpan atau terakhir gagal;
            // diambil_pada adalah jam terbit), supaya postingan berinteraksi rendah tetap kebagian giliran.
            $lama = (clone $calon)->whereNotIn('id', $utama->modelKeys())->orderByRaw('coalesce(penilaian_dicoba_pada, created_at)')->orderBy('id')->limit(intdiv($maks, 5))->get();
            // Sisanya: yang belum pernah dicoba menurut interaksi, lalu yang pernah gagal mulai dari percobaan terlama.
            $baris = $utama->concat($lama)->concat((clone $calon)->whereNotIn('id', [...$utama->modelKeys(), ...$lama->modelKeys()])->orderByRaw('penilaian_dicoba_pada is not null')
                ->orderBy('penilaian_dicoba_pada')->orderByDesc('engagement')->limit(max(0, $maks - $utama->count() - $lama->count()))->get());
        } elseif ($polri) {
            // Jadwal per jam: yang pernah gagal diberi tanda turun ke belakang, supaya tidak menyumbat antrean tiap jam.
            $baris = $calon->orderByRaw('penilaian_dicoba_pada is not null')->orderBy('penilaian_dicoba_pada')->orderByDesc('engagement')->limit($maks)->get();
        } else {
            $baris = $calon->orderByDesc('engagement')->limit($maks)->get();
        }

        // Satu panggilan autonomus per postingan bisa makan belasan menit; bilah proses supaya tidak terlihat macet.
        $proses = $this->output->createProgressBar($baris->count());
        $proses->setFormat(' %current%/%max% [%bar%] %percent:3s%% · %elapsed:6s% berjalan, sisa ±%remaining:-6s%');
        $proses->start();
        foreach ($baris as $sumber) {
            $proses->advance();
            if ($polri) {
                $hasil = $ai->klasifikasi($konfigurasi, '', (string) $sumber->teks, $topik, $penentu->pilihanAi($satuan, (string) $sumber->teks));
                $gagalPanggil = $hasil === null;
            } else {
                $status = $penilaian->nilai($sumber, $konfigurasi, $topik, $satuan, $belum, $menunggu);
                $gagalPanggil = $status === 'gagal';
            }
            if ($gagalPanggil) {
                $gagal++;
                // Yang gagal pindah ke belakang antrean menunggu, supaya tidak terpilih lagi paling atas tiap jam.
                if ($menunggu || $polri) {
                    $sumber->forceFill(['penilaian_dicoba_pada' => now()])->save();
                }
                // Penyedia menolak terus (saldo, API key, kuota): berhenti supaya tidak membuang panggilan.
                if (++$gagalBeruntun >= 5) {
                    $this->error('Penyedia autonomus gagal 5 kali berturut-turut; dihentikan. Periksa saldo dan API key di Sistem › Autonomus, lalu kuota harian.');

                    break;
                }

                continue;
            }
            $gagalBeruntun = 0;
            if ($polri) {
                $tanda = $hasil['penilaian']['perlu_polri'] ?? null;
                $tanda === null && $gagal++;
                $sumber->forceFill($tanda === null ? ['penilaian_dicoba_pada' => now()] : ['perlu_polri' => $tanda])->save();

                continue;
            }
            if ($status === 'asing') {
                $asing[] = $sumber->id;
            } elseif ($status === 'berubah') {
                $berubah++;
                $isuTerdampak = $isuTerdampak->merge($sumber->isu()->pluck('isu.id'));
            }
        }
        $proses->finish();
        $this->newLine();

        if ($polri) {
            $terisi = $baris->whereNotNull('perlu_polri')->count();
            $this->info("{$jumlah} postingan dinilai: {$terisi} terisi (".$baris->where('perlu_polri', true)->count()." perlu ditangani Polri), {$gagal} tidak terbaca (kuota habis atau penyedia gagal).");

            return self::SUCCESS;
        }

        $isuTerdampak = $isuTerdampak->unique()->values();
        $mulai = now();
        Isu::query()->whereIn('id', $isuTerdampak)->get()->each(fn (Isu $isu) => $ingest->hitungUlang($isu, now()));
        // Yang baru dinilai diperlakukan seperti data baru (naik ke Tinggi/Kritis tetap memberi tahu, seperti sebelumnya);
        // data lain hanya bergeser peringkat.
        if ($isuTerdampak->isNotEmpty()) {
            app(\App\Services\Ews\LevelOtomatis::class)->terapkanPeringkat($mulai);
        }

        // Alert tanpa tiket yang seluruh postingannya berbahasa asing keluar dari antrean; datanya tetap ada.
        $diabaikan = app(IsuService::class)->sisihkanOlehSistem($asing, 'Konten berbahasa asing (dinilai autonomus).');

        $this->info("{$jumlah} postingan dibaca ulang: {$berubah} berubah sentimen, {$gagal} tidak terbaca (kuota habis atau penyedia gagal). {$isuTerdampak->count()} alert dihitung ulang."
            .($belum ? ' '.count($asing)." postingan berbahasa asing, {$diabaikan} alert ditandai tidak relevan." : ''));

        return self::SUCCESS;
    }

    /**
     * Cek ulang otomatis lapis 2 (18 Des 2026): hanya postingan beralert yang masuk hari ini (WIB), bersentimen netral atau
     * positif, belum pernah cek ulang, belum dikoreksi manusia, dan perlu ditangani Polri / memuat kata berisiko / ramai
     * (interaksi postingan itu sendiri sampai ambang Sedang). Sekali per postingan: cek_berisiko_pada diisi pada setiap percobaan.
     * Memakai penilai kedua yang sama dengan klasifikasi biasa dan menghormati sakelar serta batas kuota 90%.
     */
    private function berisiko(PengaturanAi $pengaturan, KlasifikasiAi $ai, IngestKonten $ingest): int
    {
        $maks = max(1, $this->input->hasParameterOption('--maks') ? (int) $this->option('maks') : 50);
        $ambang = app(\App\Services\Ews\SkorEws::class)->ambangAktif()['sedang'];
        $kata = \App\Services\Ews\LevelOtomatis::kataBerisiko();
        $awalHari = now('Asia/Jakarta')->startOfDay()->utc();

        $calon = SumberKonten::query()->whereIn('sentimen', ['netral', 'positif'])->whereNull('cek_ulang')->whereNull('cek_berisiko_pada')
            ->whereDoesntHave('koreksi')->whereHas('isu')->whereNotNull('teks')->where('created_at', '>=', $awalHari)
            ->where(function ($q) use ($ambang, $kata) {
                $q->where('perlu_polri', true)->orWhere('engagement', '>=', $ambang);
                foreach ($kata as $k) {
                    $q->orWhereRaw('lower(teks) like ?', ['%'.addcslashes($k, '%_\\').'%']);
                }
            })->orderByDesc('engagement')->limit($maks * 3)->get()
            ->filter(fn (SumberKonten $s) => $s->perlu_polri === true || (int) $s->engagement >= $ambang || \App\Services\Ews\LevelOtomatis::kataBerisikoDi((string) $s->teks, $kata) !== [])
            ->take($maks)->values();

        if (! $this->option('jalankan')) {
            $this->info("{$calon->count()} postingan netral/positif berisiko masuk hari ini akan dicek ulang. Jalankan dengan --jalankan untuk menyimpan.");

            return self::SUCCESS;
        }
        if ($calon->isEmpty()) {
            $this->info('0 postingan berisiko menunggu dicek ulang.');

            return self::SUCCESS;
        }
        if (! $ai->cekUlangDiizinkan()) {
            $this->info('Cek ulang tidak berjalan: sakelar cek ulang mati atau kuota harian Autonomus sudah hampir habis.');

            return self::SUCCESS;
        }
        $konfigurasi = $pengaturan->aktif();
        if (! $konfigurasi) {
            $this->error('Penilaian Autonomus tidak aktif: '.$pengaturan->alasanNonaktif().'.');

            return self::FAILURE;
        }

        $sentimen = app(\App\Services\Sentimen\SentimenLeksikon::class);
        $berubah = 0;
        $gagal = 0;
        $isuTerdampak = collect();
        foreach ($calon as $sumber) {
            // Kuota bisa menyentuh 90% di tengah putaran: sisanya jangan ditandai, supaya tidak kehilangan satu-satunya percobaan.
            if (! $ai->cekUlangDiizinkan()) {
                break;
            }
            $sumber->forceFill(['cek_berisiko_pada' => now()])->save();
            $awal = $sumber->penilaian_ai['awal'] ?? ['sentimen' => $sumber->sentimen, 'skor' => (int) $sumber->skor_sentimen, 'dasar' => null];
            $ulang = $ai->cekUlangBerisiko($konfigurasi, (string) $sumber->teks, $awal);
            if ($ulang === null) {
                $gagal++;

                continue;
            }
            $penilaian = ($sumber->penilaian_ai ?? ['awal' => $awal, 'perlu_polri' => $sumber->perlu_polri]) + ['ulang' => null, 'pemicu' => null];
            $sumber->fill(IngestKonten::kolomPenilaian(['ulang' => $ulang, 'pemicu' => 'berisiko', 'perlu_polri' => $sumber->perlu_polri] + $penilaian));
            $baru = $sentimen->dariAi($ulang['sentimen'], $ulang['skor']);
            if ($baru['label'] === $sumber->sentimen && (float) $baru['skor'] === (float) $sumber->skor_sentimen) {
                $sumber->save();

                continue;
            }
            if (! PenilaianSusulan::tulisSentimen($sumber, $baru)) {
                continue;
            }
            rescue(fn () => app(\App\Services\Notifikasi\NotifikasiService::class)->beritahuKapolri($sumber));
            $berubah++;
            $isuTerdampak = $isuTerdampak->merge($sumber->isu()->pluck('isu.id'));
        }

        $isuTerdampak = $isuTerdampak->unique()->values();
        $mulai = now();
        Isu::query()->whereIn('id', $isuTerdampak)->get()->each(fn (Isu $isu) => $ingest->hitungUlang($isu, $mulai));
        if ($isuTerdampak->isNotEmpty()) {
            app(\App\Services\Ews\LevelOtomatis::class)->terapkanPeringkat($mulai);
        }

        $this->info("{$calon->count()} postingan dicek ulang: {$berubah} berubah sentimen, {$gagal} tidak terbaca. {$isuTerdampak->count()} alert dihitung ulang.");

        return self::SUCCESS;
    }
}
