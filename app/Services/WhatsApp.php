<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;

/**
 * Mengirim pesan teks WhatsApp lewat gateway Wangsaf (docs.wangsaf.com). API key hanya ada di
 * environment server (WANGSAF_API_KEY); key itu juga menentukan perangkat pengirim.
 * INHERITANCE (pewarisan): class ini mewarisi HttpGateway.
 */
class WhatsApp extends HttpGateway
{
    protected function service(): string
    {
        return 'wangsaf';
    }

    protected function keyHeader(): string
    {
        return 'Api-Key';
    }

    /** @param  string  $phone  normalized number, e.g. "6281234567890" */
    public function send(string $phone, string $message): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        try {
            $response = $this->request(10)->post(rtrim($this->setting('url'), '/').'/chat/send-text', [
                'target' => $phone.'@s.whatsapp.net',
                'message' => $message,
            ]);
        } catch (ConnectionException) {
            Log::warning('Wangsaf could not be reached.');

            return false;
        }

        // Key yang salah dibalas HTTP 200 dengan status 401 di body, jadi keduanya dicek.
        if ($response->successful() && (int) $response->json('status') === 200) {
            return true;
        }

        // Nomor ponsel dan isi pesan tidak ditulis ke log.
        Log::warning('Wangsaf did not send the message.', [
            'http' => $response->status(),
            'status' => $response->json('status'),
        ]);

        return false;
    }
}
