<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Notifikasi untuk isu (peringatan dini dari Operator ke Command Center). Bentuk datanya sama
 * dengan TiketNotifikasi supaya daftar notifikasi di web dan APK tidak berubah.
 */
class IsuNotifikasi extends Notification
{
    public function __construct(
        public string $judul,
        public string $pesan,
        public int $isuId,
        public ?string $level = null,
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
            'isu_id' => $this->isuId,
            'level' => $this->level,
            'tiket_id' => null,
            'nomor' => null,
        ];
    }
}
