<?php

namespace App\Services;

use Illuminate\Support\Str;

class TicketSigner
{
    public function sign(array $payload): string
    {
        $encodedPayload = $this->base64UrlEncode(json_encode($payload, JSON_UNESCAPED_SLASHES));
        $signature = hash_hmac('sha256', $encodedPayload, (string) config('app.key'));

        return $encodedPayload.'.'.$this->base64UrlEncode($signature);
    }

    public function verify(string $signedPayload): ?array
    {
        $parts = explode('.', $signedPayload);

        if (count($parts) !== 2) {
            return null;
        }

        [$encodedPayload, $encodedSignature] = $parts;
        $expectedSignature = hash_hmac('sha256', $encodedPayload, (string) config('app.key'));
        $actualSignature = $this->base64UrlDecode($encodedSignature);

        if ($actualSignature === null || ! hash_equals($expectedSignature, $actualSignature)) {
            return null;
        }

        $decodedPayload = $this->base64UrlDecode($encodedPayload);

        if ($decodedPayload === null) {
            return null;
        }

        $payload = json_decode($decodedPayload, true);

        return is_array($payload) ? $payload : null;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(Str::replace(['+', '/', '='], ['-', '_', ''], base64_encode($value)), '=');
    }

    private function base64UrlDecode(string $value): ?string
    {
        $padding = (4 - (strlen($value) % 4)) % 4;
        $decoded = base64_decode(
            str_replace(['-', '_'], ['+', '/'], $value).str_repeat('=', $padding),
            true,
        );

        return $decoded === false ? null : $decoded;
    }
}
