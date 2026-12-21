<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Nama direktorat yang benar adalah Ditintelkam; fungsi yang sudah tersimpan di tiket ikut diganti.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('tiket_disposisi')->where('bagian', 'Dirintelkam')->update(['bagian' => 'Ditintelkam']);
    }

    public function down(): void
    {
        DB::table('tiket_disposisi')->where('bagian', 'Ditintelkam')->update(['bagian' => 'Dirintelkam']);
    }
};
