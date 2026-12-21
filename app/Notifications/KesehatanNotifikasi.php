<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Peringatan gangguan sistem ke Super Admin (PRD bagian 4 R1: memantau kesehatan server dan pengambilan data).
 * Sengaja tidak dalam antrean: bila worker antrean mati, peringatan tetap terkirim.
 */
class KesehatanNotifikasi extends Notification
{
    /**
     * @param  list<string>  $masalah
     */
    public function __construct(
        public string $judul,
        public array $masalah,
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
            'pesan' => implode(' ', $this->masalah),
            'masalah' => $this->masalah,
        ];
    }
}
