<?php

namespace App\Services\Otp;

use App\Contracts\PengirimOtp;
use App\Models\KodeVerifikasi;
use App\Models\Pengguna;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Penerbitan tantangan OTP. Verifikasi kode ada di AkunService::verifikasiOtp.
 */
class OtpService
{
    public function __construct(private readonly PengirimOtp $pengirim) {}

    /**
     * Membuat tantangan baru dan mengirim kodenya. Tantangan lama milik akun yang sama dimatikan.
     * Bila pengiriman gagal, tantangan dibatalkan (rollback) sehingga tidak ikut terhitung.
     *
     * @throws OtpTerlaluSeringException
     * @throws OtpTidakTersediaException
     */
    public function buat(Pengguna $pengguna): KodeVerifikasi
    {
        return DB::transaction(function () use ($pengguna) {
            // Kunci baris akun agar dua permintaan bersamaan tidak melewati batas jumlah tantangan.
            Pengguna::whereKey($pengguna->id)->lockForUpdate()->first();

            $jendela = config('otp.jendela_tantangan_menit');
            $batas = config('otp.batas_tantangan');
            $riwayat = KodeVerifikasi::where('pengguna_id', $pengguna->id)
                ->where('created_at', '>', now()->subMinutes($jendela));

            if ((clone $riwayat)->count() >= $batas) {
                $sampai = Carbon::parse((clone $riwayat)->min('created_at'))->addMinutes($jendela);

                throw new OtpTerlaluSeringException($sampai);
            }

            KodeVerifikasi::where('pengguna_id', $pengguna->id)
                ->whereNull('dipakai_pada')
                ->where('percobaan', '<', config('otp.batas_salah'))
                ->update(['percobaan' => config('otp.batas_salah')]);

            $kode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            $tantangan = KodeVerifikasi::create([
                'pengguna_id' => $pengguna->id,
                'tantangan' => Str::random(40),
                'kode_hash' => Hash::make($kode),
                'kadaluarsa_pada' => now()->addMinutes(config('otp.masa_berlaku_menit')),
                'percobaan' => 0,
            ]);

            $this->pengirim->send($pengguna, $kode);

            return $tantangan;
        });
    }
}
