<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PushLangganan extends Model
{
    protected $table = 'push_langganan';

    protected $fillable = ['pengguna_id', 'endpoint', 'p256dh', 'auth'];
}
