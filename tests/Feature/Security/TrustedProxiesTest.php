<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * B7: X-Forwarded-For is believed only from Cloudflare's edges and the private ranges nginx and
 * Traefik sit on (config/trustedproxy.php), never from any peer.
 */
beforeEach(function (): void {
    Route::get('/__client-ip', fn (Request $request): string => (string) $request->ip());
});

function clientIpVia(string $peer, ?string $forwardedFor = null): string
{
    $headers = $forwardedFor !== null ? ['X-Forwarded-For' => $forwardedFor] : [];

    return (string) test()->withServerVariables(['REMOTE_ADDR' => $peer])
        ->get('/__client-ip', $headers)
        ->assertOk()
        ->getContent();
}

it('keeps the peer address when an untrusted peer sends a forged X-Forwarded-For', function (): void {
    expect(clientIpVia('203.0.113.10', '198.51.100.7'))->toBe('203.0.113.10')
        ->and(clientIpVia('2001:db8::10', '198.51.100.7'))->toBe('2001:db8::10');
});

it('takes the forwarded client through the nginx container', function (): void {
    expect(clientIpVia('172.18.0.5', '198.51.100.7'))->toBe('198.51.100.7')
        ->and(clientIpVia('172.18.0.5'))->toBe('172.18.0.5');
});

it('ignores what a visitor wrote to the left of the address the proxy added', function (): void {
    expect(clientIpVia('172.18.0.5', '203.0.113.99, 198.51.100.7'))->toBe('198.51.100.7');
});

it('walks back through a Cloudflare edge to the visitor', function (): void {
    // Visitor forges 203.0.113.99; Cloudflare appends the visitor; Traefik appends the edge.
    expect(clientIpVia('172.18.0.5', '203.0.113.99, 198.51.100.7, 162.158.1.2'))->toBe('198.51.100.7')
        ->and(clientIpVia('172.18.0.5', '198.51.100.7, 2606:4700:10::6816:1'))->toBe('198.51.100.7');
});

it('ships Cloudflare and private ranges, and never trusts every peer', function (): void {
    $proxies = config('trustedproxy.proxies');

    expect($proxies)->toBeArray()
        ->toContain('173.245.48.0/20', '2400:cb00::/32', '172.16.0.0/12', '10.0.0.0/8', '127.0.0.1')
        ->not->toContain('*')
        ->and((string) file_get_contents(base_path('bootstrap/app.php')))->not->toContain("at: '*'");
});

it('uses only the TRUSTED_PROXIES list when one is set', function (): void {
    $_SERVER['TRUSTED_PROXIES'] = '10.9.0.0/16, 10.8.0.1 ,';
    $_ENV['TRUSTED_PROXIES'] = $_SERVER['TRUSTED_PROXIES'];

    // Required in a scope of its own: the file's local variables must not overwrite this test's.
    $load = static fn (): array => (require config_path('trustedproxy.php'))['proxies'];

    try {
        $override = $load();
    } finally {
        unset($_SERVER['TRUSTED_PROXIES'], $_ENV['TRUSTED_PROXIES']);
    }

    expect($override)->toBe(['10.9.0.0/16', '10.8.0.1'])
        ->and($load())->toContain('173.245.48.0/20');

    config()->set('trustedproxy.proxies', $override);

    expect(clientIpVia('172.18.0.5', '198.51.100.7'))->toBe('172.18.0.5')
        ->and(clientIpVia('10.9.1.1', '198.51.100.7'))->toBe('198.51.100.7');
});
