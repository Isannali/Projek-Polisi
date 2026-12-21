<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Update postingan lama dikunci 50 per jam; nilai lama yang tersimpan (mis. 500) ditimpa.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('pengaturan')->updateOrInsert(
            ['kunci' => 'param.ews_pantau_maks'],
            ['nilai' => json_encode(['v' => 50, 'periode' => now()->format('Y-m')]), 'updated_at' => now(), 'created_at' => now()],
        );
    }

    public function down(): void {}
};
