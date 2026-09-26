<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * Per-HTTP-request memo for repeated domain lookups (e.g. patient/case
 * resolves across nested Livewire islands). Uses request attributes so
 * values never leak across Octane workers / subsequent requests.
 */
final class RequestMemo
{
    public static function remember(string $key, callable $resolver): mixed
    {
        $attributes = request()->attributes;

        if ($attributes->has($key)) {
            return $attributes->get($key);
        }

        $value = $resolver();
        $attributes->set($key, $value);

        return $value;
    }

    public static function forget(string $key): void
    {
        request()->attributes->remove($key);
    }
}
