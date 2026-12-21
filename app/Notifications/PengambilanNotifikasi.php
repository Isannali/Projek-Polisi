<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan siklus pengambilan data terjadwal (tiap jam) sudah selesai, berhasil maupun gagal.
 */
class PengambilanNotifikasi extends Notification
{
    public function __construct(
        public string $judul,
        public string $pesan,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'judul' => $this->judul,
            'pesan' => $this->pesan,
            'tautan' => '/alarm',
        ];
    }
}
