<?php

namespace App\Services\Notifikasi;

use App\Models\PushLangganan;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Mengirim notifikasi ke peramban yang berlangganan (Web Push dengan kunci VAPID).
 * Tanpa kunci di konfigurasi, pengiriman dilewati dan notifikasi tetap tersimpan di aplikasi.
 */
class WebPushPengirim
{
    public function aktif(): bool
    {
        return filled(config('services.webpush.public')) && filled(config('services.webpush.private'));
    }

    /** @param  array{id: string, judul: string, pesan: string, url: string}  $data */
    public function kirim(int $penggunaId, array $data): void
    {
        if (! $this->aktif()) {
            return;
        }

        $langganan = PushLangganan::where('pengguna_id', $penggunaId)->get();
        if ($langganan->isEmpty()) {
            return;
        }

        // shortcut: dikirim langsung di dalam permintaan web; pindahkan ke antrean bila penerimanya sudah ratusan.
        $push = new WebPush(['VAPID' => [
            'subject' => config('services.webpush.subjek') ?: config('app.url'),
            'publicKey' => config('services.webpush.public'),
            'privateKey' => config('services.webpush.private'),
        ]], ['TTL' => 3600, 'urgency' => 'high'], new Client(['timeout' => 5, 'connect_timeout' => 3]));

        foreach ($langganan as $item) {
            $push->queueNotification(Subscription::create([
                'endpoint' => $item->endpoint,
                'publicKey' => $item->p256dh,
                'authToken' => $item->auth,
                'contentEncoding' => 'aes128gcm',
            ]), json_encode($data, JSON_UNESCAPED_UNICODE));
        }

        foreach ($push->flush() as $laporan) {
            if ($laporan->isSubscriptionExpired()) {
                PushLangganan::where('endpoint', $laporan->getEndpoint())->delete();
            } elseif (! $laporan->isSuccess()) {
                Log::warning('Web Push gagal', ['alasan' => $laporan->getReason()]);
            }
        }
    }
}
