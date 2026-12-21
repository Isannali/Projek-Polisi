<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Akun yang dipantau sedang live, atau komentar live-nya banyak yang negatif. Tautannya ke /live. */
class SiaranNotifikasi extends Notification
{
    public function __construct(public string $judul, public string $pesan) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['judul' => $this->judul, 'pesan' => $this->pesan, 'siaran' => true, 'isu_id' => null, 'tiket_id' => null, 'nomor' => null];
    }
}
