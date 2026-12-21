<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pengirim kode OTP
    |--------------------------------------------------------------------------
    |
    | `log` hanya boleh di lingkungan local dan testing; kodenya tidak pernah ditulis ke log.
    | `nonaktif` menolak masuk dengan pesan jelas sampai penyedia WhatsApp/SMS dipilih.
    |
    */

    'driver' => env('OTP_DRIVER', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true) ? 'log' : 'nonaktif'),

    /*
    | Wajib OTP setelah kata sandi benar. Hanya dimatikan untuk tes (phpunit.xml).
    */
    'wajib' => env('OTP_WAJIB', false),

    'masa_berlaku_menit' => 5,

    // Setelah sekian kali salah, tantangan mati dan pengguna harus masuk ulang.
    'batas_salah' => 5,

    // Jumlah tantangan baru per akun dalam jendela waktu di bawah.
    'batas_tantangan' => 3,
    'jendela_tantangan_menit' => 15,
];
