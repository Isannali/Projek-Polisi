<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Hoaks\FlyerHoaks;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class HoaksController extends Controller
{
    public function __construct(private readonly FlyerHoaks $flyer) {}

    /** E-flyer klarifikasi (PNG) untuk Humas. Otorisasi sama dengan rute web /hoaks/{id}/flyer.png. */
    public function flyerPng(Request $request, int $id): Response
    {
        return $this->flyer->respons($this->flyer->tiketHoax($request->user(), $id));
    }
}
