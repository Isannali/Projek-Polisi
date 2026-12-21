<?php

namespace App\Services\Ingesti;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Memicu workflow GitHub Actions `apify-ingest.yml` agar permintaan Scrap Now diproses segera,
 * karena container web produksi tidak menjalankan scheduler Laravel. Tanpa token, permintaan
 * tetap tersimpan dan diproses pada run workflow per jam berikutnya.
 */
class PemicuWorkflow
{
    public function aktif(): bool
    {
        return filled(config('services.github.dispatch_token')) && filled(config('services.github.repo'));
    }

    public function picu(): bool
    {
        if (! $this->aktif()) {
            return false;
        }

        try {
            return Http::withToken((string) config('services.github.dispatch_token'))
                ->acceptJson()
                ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
                ->timeout(10)
                ->post('https://api.github.com/repos/'.config('services.github.repo').'/actions/workflows/apify-ingest.yml/dispatches', [
                    'ref' => config('services.github.ref', 'main'),
                ])
                ->successful();
        } catch (Throwable) {
            return false;
        }
    }
}
