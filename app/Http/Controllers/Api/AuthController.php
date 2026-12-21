<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengguna;
use App\Services\Akun\AkunService;
use App\Services\Akun\AkunTerkunciException;
use App\Services\Otp\OtpException;
use App\Services\Otp\OtpService;
use App\Services\Otp\OtpTerlaluSeringException;
use App\Services\Otp\OtpTidakTersediaException;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly AkunService $akun, private readonly OtpService $otp) {}

    public function login(Request $request): JsonResponse
    {
        // Login memakai NRP (PRD revisi: petugas) atau email dinas.
        $data = $request->validate([
            'login' => ['required_without:email', 'nullable', 'string', 'max:255'],
            'email' => ['required_without:login', 'nullable', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        try {
            $pengguna = $this->akun->masuk($data['login'] ?? $data['email'], $data['password']);
        } catch (AkunTerkunciException $e) {
            return response()->json([
                'message' => 'Akun terkunci sementara karena terlalu banyak percobaan. Coba lagi setelah '.$e->sampai->timezone('Asia/Jakarta')->format('H:i').' WIB.',
            ], 423);
        }

        if (config('otp.wajib')) {
            try {
                $otp = $this->otp->buat($pengguna);
            } catch (OtpTerlaluSeringException $e) {
                return response()->json([
                    'message' => 'Kode verifikasi sudah diminta berulang kali. Coba lagi setelah '.$e->sampai->timezone('Asia/Jakarta')->format('H:i').' WIB.',
                ], 429);
            } catch (OtpTidakTersediaException $e) {
                return response()->json(['message' => $e->getMessage()], 503);
            }

            return response()->json(['butuh_otp' => true, 'tantangan' => $otp->tantangan]);
        }

        return $this->tokenUntuk($pengguna);
    }

    /**
     * Langkah kedua login: kode OTP 6 digit untuk tantangan dari POST /api/login.
     */
    public function verifikasiOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tantangan' => ['required', 'string', 'size:40'],
            'kode' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        try {
            $pengguna = $this->akun->verifikasiOtp($data['tantangan'], $data['kode']);
        } catch (OtpException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->tokenUntuk($pengguna);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['ok' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'pengguna' => $this->ringkas($request->user()),
            'harus_ganti_sandi' => $request->user()->harus_ganti_sandi,
            'poin_bulan_ini' => $this->poinBulanIni($request->user()),
        ]);
    }

    /**
     * Jumlah poin respons tiket yang ditutup bulan ini dan terlihat oleh pengguna (PRD 10.3).
     */
    private function poinBulanIni(Pengguna $pengguna): int
    {
        return (int) app(\App\Services\Wilayah\CakupanTiket::class)->tiket($pengguna)
            ->whereNotNull('poin_respons')
            ->where('ditutup_pada', '>=', now('Asia/Jakarta')->startOfMonth()->utc())
            ->sum('poin_respons');
    }

    public function gantiKataSandi(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kata_sandi_lama' => ['required', 'string'],
            'kata_sandi_baru' => ['required', 'string', Password::min(10)],
        ]);

        try {
            $pengguna = $this->akun->gantiKataSandi($request->user(), $data['kata_sandi_lama'], $data['kata_sandi_baru']);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['kata_sandi_baru' => $e->getMessage()]);
        }

        return response()->json(['ok' => true, 'harus_ganti_sandi' => $pengguna->harus_ganti_sandi]);
    }

    private function tokenUntuk(Pengguna $pengguna): JsonResponse
    {
        return response()->json([
            'token' => $pengguna->createToken('api')->plainTextToken,
            'harus_ganti_sandi' => $pengguna->harus_ganti_sandi,
            'pengguna' => $this->ringkas($pengguna),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkas(Pengguna $pengguna): array
    {
        // Satu kueri tambahan untuk satuan (tanpa N+1); null bila pengguna belum punya satuan.
        $pengguna->loadMissing('satuan:id,nama,kode,jenis');

        return [
            'id' => $pengguna->id,
            'nama' => $pengguna->nama,
            'satuan_id' => $pengguna->satuan_id,
            'satuan' => $pengguna->satuan ? [
                'id' => $pengguna->satuan->id,
                'nama' => $pengguna->satuan->nama,
                'kode' => $pengguna->satuan->kode,
                'jenis' => $pengguna->satuan->jenis,
            ] : null,
            'peran' => $pengguna->perananAktif()->map(fn ($item) => [
                'kode' => $item->peran->value,
                'nama' => $item->nama,
                'cakupan_satuan_id' => $item->cakupan->id,
            ])->values(),
            'hak' => $pengguna->daftarHak(),
        ];
    }
}
