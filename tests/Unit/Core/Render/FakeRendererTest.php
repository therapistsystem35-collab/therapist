<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Testing\FakeRenderer;
use PHPUnit\Framework\AssertionFailedError;

it('is the renderer bound under testing', function (): void {
    expect(app(IRenderer::class))->toBeInstanceOf(FakeRenderer::class)
        ->and(app(IRenderer::class))->toBe(app(IRenderer::class));
});

it('wraps the props in a stable, key-sorted payload', function (): void {
    $a = FakeRenderer::payload('blog.article', ['title' => 'T', 'meta' => ['z' => 1, 'a' => [3, 1]]], 'ar');
    $b = FakeRenderer::payload('blog.article', ['meta' => ['a' => [3, 1], 'z' => 1], 'title' => 'T'], 'ar');

    expect($a)->toBe($b)
        ->and($a)->toBe('<!--fake-render:blog.article-->{"dir":"rtl","locale":"ar","props":{"meta":{"a":[3,1],"z":1},"title":"T"},"template":"blog.article"}');
});

it('returns the wrapper for pages, mail and pdf', function (): void {
    $fake = new FakeRenderer;

    $page = $fake->page('_health', ['message' => 'hi'], 'en');
    $mail = $fake->mail('_health', ['message' => 'hi'], 'ar');
    $pdf = $fake->pdf('_health', ['message' => 'hi'], 'en');

    expect($page->html)->toBe(FakeRenderer::payload('_health', ['message' => 'hi'], 'en'))
        ->and($page->dir)->toBe('ltr')
        ->and($mail->subject)->toBe('fake:_health')
        ->and($mail->text)->toBe($mail->html)
        ->and($mail->html)->toContain('"dir":"rtl"')
        ->and($pdf)->toStartWith('%PDF-FAKE<!--fake-render:_health-->')
        ->and($fake->health()->reachable)->toBeTrue();
});

it('records calls for assertions', function (): void {
    $fake = new FakeRenderer;
    $fake->assertNothingRendered();

    $fake->mail('booking.confirmed', ['code' => 'A1'], 'en');

    $fake->assertRendered('booking.confirmed');
    $fake->assertRendered('booking.confirmed', fn (array $props): bool => $props['code'] === 'A1', 'mail');

    expect(fn () => $fake->assertRendered('booking.confirmed', kind: 'pdf'))->toThrow(AssertionFailedError::class)
        ->and(fn () => $fake->assertRendered('booking.confirmed', fn (array $props): bool => $props['code'] === 'B2'))->toThrow(AssertionFailedError::class)
        ->and(fn () => $fake->assertNothingRendered())->toThrow(AssertionFailedError::class)
        ->and($fake->rendered())->toHaveCount(1);
});
