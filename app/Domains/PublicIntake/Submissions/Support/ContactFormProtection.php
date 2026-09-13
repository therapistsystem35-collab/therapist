<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use JsonException;

final class ContactFormProtection
{
    public const MINIMUM_AGE_SECONDS = 2;

    public const MAXIMUM_AGE_SECONDS = 7200;

    private const SESSION_KEY = 'contact.form_nonces';

    private const MAX_ACTIVE_TOKENS = 6;

    public function issue(Request $request): string
    {
        $issuedAt = now()->timestamp;
        $nonce = Str::random(48);
        $payload = $this->encode(json_encode([
            'nonce' => $nonce,
            'issued_at' => $issuedAt,
        ], JSON_THROW_ON_ERROR));

        $activeTokens = array_filter(
            (array) $request->session()->get(self::SESSION_KEY, []),
            static fn (mixed $timestamp): bool => is_int($timestamp)
                && $timestamp >= now()->timestamp - self::MAXIMUM_AGE_SECONDS,
        );

        $activeTokens[hash('sha256', $nonce)] = $issuedAt;
        $request->session()->put(
            self::SESSION_KEY,
            array_slice($activeTokens, -self::MAX_ACTIVE_TOKENS, null, true),
        );

        return $payload.'.'.$this->signature($payload);
    }

    public function verifyAndConsume(Request $request, string $token): bool
    {
        if (strlen($token) > 512) {
            return false;
        }

        $parts = explode('.', $token, 2);

        if (count($parts) !== 2 || ! hash_equals($this->signature($parts[0]), $parts[1])) {
            return false;
        }

        try {
            $decoded = json_decode($this->decode($parts[0]), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }

        if (! is_array($decoded)
            || ! is_string($decoded['nonce'] ?? null)
            || ! is_int($decoded['issued_at'] ?? null)) {
            return false;
        }

        $nonceHash = hash('sha256', $decoded['nonce']);
        $activeTokens = (array) $request->session()->get(self::SESSION_KEY, []);
        $storedTimestamp = $activeTokens[$nonceHash] ?? null;

        if (! is_int($storedTimestamp) || $storedTimestamp !== $decoded['issued_at']) {
            return false;
        }

        unset($activeTokens[$nonceHash]);
        $request->session()->put(self::SESSION_KEY, $activeTokens);

        $age = now()->timestamp - $decoded['issued_at'];

        return $age >= self::MINIMUM_AGE_SECONDS
            && $age <= self::MAXIMUM_AGE_SECONDS;
    }

    private function signature(string $payload): string
    {
        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function decode(string $value): string
    {
        $padding = strlen($value) % 4;

        if ($padding !== 0) {
            $value .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        if ($decoded === false) {
            throw new JsonException('Invalid contact form token encoding.');
        }

        return $decoded;
    }
}
