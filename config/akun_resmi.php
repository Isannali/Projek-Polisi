<?php

return [
    'pusat' => [
        'instagram' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) env('AKUN_INSTAGRAM_PUSAT', '')))))),
    ],
    'satuan' => [],
    'handles' => [],
];
