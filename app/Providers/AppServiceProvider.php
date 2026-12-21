<?php

namespace App\Providers;

use App\Contracts\PengirimOtp;
use App\Contracts\SumberKontenAdapter;
use App\Models\Pengguna;
use App\Services\Ingesti\ApifySumberKonten;
use App\Services\Ingesti\FakeSumberKonten;
use App\Services\Ingesti\GoogleNewsSumberKonten;
use App\Services\Ingesti\KombinasiSumberKonten;
use App\Services\Notifikasi\WebPushPengirim;
use App\Services\Otp\PengirimOtpLog;
use App\Services\Otp\PengirimOtpNonaktif;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Dibaca untuk setiap kartu alert dan setiap postingan saat ingest: satu instance per permintaan/job
        // supaya parameter, bobot, dan ambang cukup dibaca sekali (memo dibuang saat nilainya diubah).
        $this->app->scoped(\App\Services\Konfigurasi\ParameterService::class);
        $this->app->scoped(\App\Services\Ews\SkorEws::class);
        $this->app->scoped(\App\Services\Ews\LevelOtomatis::class);
        // Worker antrean sudah membuangnya per job; buang juga setiap permintaan selesai (tes memakai satu container untuk banyak permintaan).
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Foundation\Http\Events\RequestHandled::class,
            fn () => array_map([$this->app, 'forgetInstance'], [\App\Services\Konfigurasi\ParameterService::class, \App\Services\Ews\SkorEws::class, \App\Services\Ews\LevelOtomatis::class]));

        // Jenis sumber konten dipilih dari config ews.sumber.driver. Default tetap `fake`; `apify` memakai layanan pengambilan data (A2 nomor 13).
        $this->app->bind(SumberKontenAdapter::class, match (config('ews.sumber.driver')) {
            'fake' => FakeSumberKonten::class,
            'apify' => ApifySumberKonten::class,
            'campuran' => KombinasiSumberKonten::class,
            'berita' => GoogleNewsSumberKonten::class,
            default => throw new \InvalidArgumentException('Jenis sumber konten belum tersedia: '.config('ews.sumber.driver')),
        });

        // Driver OTP dibaca saat dipakai (bukan saat boot), agar konfigurasi tes bisa diganti per permintaan.
        $this->app->bind(PengirimOtp::class, function () {
            return match (config('otp.driver')) {
                'log' => $this->pengirimOtpLog(),
                'nonaktif' => new PengirimOtpNonaktif,
                default => throw new \InvalidArgumentException('Driver OTP belum tersedia: '.config('otp.driver')),
            };
        });
    }

    /**
     * Driver `log` menulis ke log, jadi hanya boleh di lingkungan pengembangan.
     */
    private function pengirimOtpLog(): PengirimOtpLog
    {
        if (! $this->app->environment(['local', 'testing'])) {
            throw new \InvalidArgumentException('Driver OTP "log" hanya boleh di lingkungan local dan testing.');
        }

        return new PengirimOtpLog;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // /up dipakai pemantau dari luar (.github/workflows/pantau-produksi.yml): gagal bila database tidak menjawab atau
        // penjadwal berhenti lebih dari 45 menit (ews:cek-kesehatan jalan tiap 15 menit dan mencatat detaknya).
        Event::listen(\Illuminate\Foundation\Events\DiagnosingHealth::class, function (): void {
            \Illuminate\Support\Facades\DB::select('select 1');
            $detak = \Illuminate\Support\Facades\Cache::get(\App\Console\Commands\CekKesehatanCommand::KUNCI_DETAK);
            if ($detak && \Illuminate\Support\Carbon::parse($detak)->lt(now()->subMinutes(45))) {
                throw new \RuntimeException('Penjadwal berhenti: pemeriksaan kesehatan terakhir '.$detak.'.');
            }
        });

        // Buat/ubah/hapus oleh pengguna yang masuk tercatat untuk menu Log (Super Admin).
        \App\Services\Audit\AuditOtomatis::daftarkan();

        // Isian teks dari query/form: ?q[]=x dikirim sebagai array; tanpa ini (string) memicu 500 "Array to string conversion".
        Request::macro('teks', fn (string $kunci, string $bawaan = ''): string => is_string($nilai = $this->input($kunci)) ? $nilai : $bawaan);

        // Tautan ke /alarm hanya untuk yang boleh membukanya (hak menu Antrean alert).
        // Isian tunggal yang dikirim sebagai larik (nama[]=x) kembali lewat old() dan membuat halaman 500 saat di-echo; larik dicetak kosong.
        \Illuminate\Support\Facades\Blade::setEchoFormat('e(is_array($__gema = (%s)) ? \'\' : $__gema)');
        \Illuminate\Support\Facades\Blade::if('alarm',fn () => (bool) auth()->user()?->punyaHak(\App\Enums\Hak::MenuAlarm));

        // Pencarian "mengandung" dari isian pengguna: % dan _ dicari apa adanya, bukan wildcard. Tanpa beda
        // huruf besar/kecil di semua driver (lower + escape '!' juga berlaku di SQLite dan PostgreSQL).
        QueryBuilder::macro('whereMengandung', function (string $kolom, string $kata, string $boolean = 'and') {
            /** @var QueryBuilder $this */
            $pola = '%'.strtr(mb_strtolower($kata), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

            return $this->whereRaw('lower('.$this->getGrammar()->wrap($kolom).") like ? escape '!'", [$pola], $boolean);
        });
        QueryBuilder::macro('orWhereMengandung', fn (string $kolom, string $kata) => $this->whereMengandung($kolom, $kata, 'or'));
        // Seperti whereMengandung, tetapi kata huruf/angka 5+ karakter juga cocok dengan kata utuh yang ejaannya beda
        // satu huruf (lebih, kurang, atau tertukar), mis. "silvia" menemukan "silva". Polanya di App\Support\Mirip.
        QueryBuilder::macro('whereMirip', function (string $kolom, string $kata, string $boolean = 'and') {
            /** @var QueryBuilder $this */
            $regex = \App\Support\Mirip::regex($kata);
            if ($regex === null) {
                return $this->whereMengandung($kolom, $kata, $boolean);
            }
            $driver = $this->getConnection()->getDriverName();
            if ($driver === 'sqlite') {
                // SQLite tidak punya regexp bawaan; didaftarkan saat dipakai. "X regexp P" memanggil regexp(P, X).
                $pdo = $this->getConnection()->getPdo();
                $cocok = fn ($pola, $teks) => (int) (preg_match('/(*UCP)'.$pola.'/u', (string) $teks) === 1);
                method_exists($pdo, 'createFunction') ? $pdo->createFunction('regexp', $cocok, 2) : $pdo->sqliteCreateFunction('regexp', $cocok, 2);
            }
            $sql = 'lower('.$this->getGrammar()->wrap($kolom).') '.($driver === 'pgsql' ? '~' : 'regexp').' ?';

            return $this->where(fn ($q) => $q->whereMengandung($kolom, $kata)->orWhereRaw($sql, [$regex]), null, null, $boolean);
        });
        QueryBuilder::macro('orWhereMirip', fn (string $kolom, string $kata) => $this->whereMirip($kolom, $kata, 'or'));

        Paginator::defaultView('vendor.pagination.senlert');
        Paginator::defaultSimpleView('vendor.pagination.senlert');

        // Notifikasi yang tersimpan di aplikasi juga dikirim ke peramban berlangganan, supaya berbunyi walau tab di latar.
        Event::listen(NotificationSent::class, function (NotificationSent $event) {
            if ($event->channel !== 'database' || ! $event->notifiable instanceof Pengguna || ! method_exists($event->notification, 'toArray')) {
                return;
            }
            $data = $event->notification->toArray($event->notifiable);
            $url = ! empty($data['tiket_id']) ? '/tiket/'.(int) $data['tiket_id']
                : (! empty($data['isu_id']) && $event->notifiable->punyaHak(\App\Enums\Hak::MenuAlarm) ? '/alarm?id='.(int) $data['isu_id']
                    : (str_starts_with((string) ($data['tautan'] ?? ''), '/') ? $data['tautan'] : '/notifikasi'));
            try {
                app(WebPushPengirim::class)->kirim($event->notifiable->id, [
                    'id' => (string) $event->notification->id,
                    'judul' => (string) ($data['judul'] ?? 'Notifikasi SAS'),
                    'pesan' => Str::limit((string) ($data['pesan'] ?? ''), 240),
                    'url' => $url,
                ]);
            } catch (\Throwable $e) {
                // Push hanya pelengkap: notifikasi di aplikasi sudah tersimpan, jadi kegagalan cukup dicatat.
                Log::warning('Web Push tidak terkirim', ['pesan' => $e->getMessage()]);
            }
        });

        if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Batas percobaan masuk per alamat IP. Mencegah penebakan NRP lintas akun, di luar kunci per akun.
        RateLimiter::for('masuk', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        // Jenis berkas ditulis dengan nama yang dikenal pengguna (JPG, PNG, MP4, PDF), bukan tipe MIME.
        \Illuminate\Support\Facades\Validator::replacer('mimetypes', function (string $pesan, string $atribut, string $aturan, array $parameter) {
            $nama = array_map(fn (string $mime) => ['image/jpeg' => 'JPG', 'image/png' => 'PNG', 'video/mp4' => 'MP4', 'application/pdf' => 'PDF'][$mime] ?? strtoupper(substr(strrchr($mime, '/') ?: $mime, 1) ?: $mime), $parameter);
            $akhir = array_pop($nama);
            $daftar = $nama === [] ? $akhir : implode(', ', $nama).(count($nama) > 1 ? ', atau ' : ' atau ').$akhir;

            return str_replace(':values', $daftar, $pesan);
        });

        // Link penanganan tanpa akun: hitungan terpisah per IP, token, dan aksi, jadi membuka halaman
        // dan gambar capture tidak menghabiskan jatah kirim hasil cek atau bukti.
        RateLimiter::for('link-penanganan', fn (Request $request) => Limit::perMinute(match ($request->route()?->getActionMethod()) {
            'hasilCek' => 10,
            'unggah' => 20,
            default => 60,
        })->by($request->ip().'|'.$request->method().'|'.$request->path()));
    }
}
