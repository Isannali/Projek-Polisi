<?php

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Models\Peran;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Menu Pimpinan hanya untuk Super Admin dan peran operasional (3 Desember 2026), tidak untuk Mabes.
     * Hanya berpengaruh bila hak Mabes pernah disimpan dari matriks Hak akses; hak bawaan sudah diubah di kode.
     */
    public function up(): void
    {
        $mabes = Peran::where('kode', PeranKode::CommandCenter->value)->first();

        if ($mabes?->hak !== null) {
            $mabes->update(['hak' => array_values(array_diff($mabes->hak, [Hak::MenuPimpinan->value]))]);
        }
    }

    public function down(): void {}
};
