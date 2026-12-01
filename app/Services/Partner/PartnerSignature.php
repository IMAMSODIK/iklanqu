<?php

namespace App\Services\Partner;

use App\Models\Partner;
use Illuminate\Support\Str;

class PartnerSignature
{
    public static function canonicalString(string $method, string $path, string $rawBody, string $timestamp, string $nonce): string
    {
        return strtoupper($method)."\n"
            .$path."\n"
            .$timestamp."\n"
            .$nonce."\n"
            .hash('sha256', $rawBody === '' ? '' : $rawBody);
    }

    public static function sign(string $method, string $path, string $rawBody, int|string $timestamp, string $nonce, string $secret): string
    {
        return hash_hmac(
            'sha256',
            self::canonicalString($method, $path, $rawBody, (string) $timestamp, $nonce),
            $secret
        );
    }

    public static function webhookCanonicalString(string $event, string $eventId, string $timestamp, string $rawBody): string
    {
        return 'POST'."\n"
            .$event."\n"
            .$eventId."\n"
            .$timestamp."\n"
            .hash('sha256', $rawBody === '' ? '' : $rawBody);
    }

    public static function signWebhook(string $event, string $eventId, string $rawBody, int|string $timestamp, string $secret): string
    {
        return hash_hmac(
            'sha256',
            self::webhookCanonicalString($event, $eventId, (string) $timestamp, $rawBody),
            $secret
        );
    }

    public static function createCredentials(): array
    {
        $apiKey = 'pk_'.Str::random(40);
        $secret = Str::random(64);

        return [$apiKey, $secret];
    }

    public static function hashApiKey(string $apiKey): string
    {
        return hash('sha256', $apiKey);
    }

    public static function checkApiKey(Partner $partner, string $apiKey): bool
    {
        $expected = $partner->api_key_hash;

        if (str_starts_with($expected, '$2y$') || str_starts_with($expected, '$argon')) {
            try {
                if (password_verify($apiKey, $expected)) {
                    return true;
                }
            } catch (\Throwable $e) {
            }
        }

        return hash_equals($expected, self::hashApiKey($apiKey));
    }
}
