<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Notifikasi dalam aplikasi dan web (PRD revisi bagian 3.2 poin 3: bukan WhatsApp).
 */
class TiketNotifikasi extends Notification
{
    public function __construct(
        public string $judul,
        public string $pesan,
        public int $tiketId,
        public string $nomor,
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
            'tiket_id' => $this->tiketId,
            'nomor' => $this->nomor,
        ];
    }
}
