<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Laporan pagi jam 05.00: tautannya ke PDF bertanda tangan untuk cakupan penerima. */
class LaporanPagiNotifikasi extends Notification
{
    public function __construct(public string $judul, public string $pesan, public string $tautan) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['judul' => $this->judul, 'pesan' => $this->pesan, 'tautan' => $this->tautan, 'isu_id' => null, 'tiket_id' => null, 'nomor' => null];
    }
}
