<?php

return [
    /*
    | Rahasia bersama untuk endpoint POST /api/wa/masuk (header X-Wa-Rahasia). Kosong = penerima WhatsApp
    | nonaktif. Format pesan netral: {dari, isi, id?, waktu?}; adaptor penyedia memetakan ke bentuk ini.
    */
    'rahasia' => env('WA_WEBHOOK_RAHASIA'),
];
