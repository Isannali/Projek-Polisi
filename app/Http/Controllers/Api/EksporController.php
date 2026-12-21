<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ekspor\EksporExcel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class EksporController extends Controller
{
    public function __construct(private readonly EksporExcel $ekspor) {}

    public function tiket(Request $request): Response
    {
        return $this->unduh($this->ekspor->tiket($request->user()), 'tiket');
    }

    public function isu(Request $request): Response
    {
        return $this->unduh($this->ekspor->isu($request->user()), 'isu');
    }

    private function unduh(string $isi, string $nama): Response
    {
        return response($isi, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="sas-'.$nama.'-'.now(\App\Support\Zona::nama())->format('Ymd-His').'.xlsx"',
        ]);
    }
}
