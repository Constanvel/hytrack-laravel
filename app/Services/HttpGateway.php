<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * What every outside API HyTrack calls has in common: settings under config/services.php
 * ("services.<name>.*"), an API key that only lives in the server environment, a JSON
 * request carrying that key in a header, and short timeouts so a slow gateway cannot hold
 * up the page. Subclasses (WhatsApp, GeminiChat) add what they send.
 */
abstract class HttpGateway
{
    /** The block in config/services.php, e.g. "wangsaf". */
    abstract protected function service(): string;

    /** The header that carries the API key. */
    abstract protected function keyHeader(): string;

    /** Off until the key is set, so the app keeps working without the gateway. */
    public function enabled(): bool
    {
        return $this->key() !== '';
    }

    /** Trimmed: a value pasted or piped into the host's settings often ends with a newline. */
    protected function setting(string $name): string
    {
        return trim((string) config("services.{$this->service()}.{$name}"));
    }

    protected function key(): string
    {
        return $this->setting('key');
    }

    protected function request(int $timeoutSeconds): PendingRequest
    {
        return Http::acceptJson()
            ->withHeader($this->keyHeader(), $this->key())
            ->connectTimeout(3)
            ->timeout($timeoutSeconds);
    }
}
