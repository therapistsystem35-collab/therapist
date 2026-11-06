<?php

declare(strict_types=1);

use App\Core\Support\EncodedCursor;
use App\Core\Support\EncryptedId;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('round-trips an id and answers null for anything it did not encode', function (): void {
    expect(EncryptedId::tryDecode(EncryptedId::encode(42)))->toBe(42)
        ->and(EncryptedId::tryDecode('not-encrypted'))->toBeNull()
        ->and(EncryptedId::tryDecode(Crypt::encryptString('abc')))->toBeNull()
        ->and(EncryptedId::tryDecode(Crypt::encryptString('0')))->toBeNull();
});

it('answers 404 from decode where tryDecode answers null', function (): void {
    expect(EncryptedId::decode(EncryptedId::encode(7)))->toBe(7);

    EncryptedId::decode('not-encrypted');
})->throws(NotFoundHttpException::class);

it('reads an empty cursor as the first page and a cursor it issued as that page', function (): void {
    $cursor = new Cursor(['id' => 10]);

    expect(EncodedCursor::read(null))->toBeNull()
        ->and(EncodedCursor::read(''))->toBeNull()
        ->and(EncodedCursor::read($cursor->encode())?->parameter('id'))->toBe(10);
});

it('refuses a cursor it did not issue on the cursor field', function (string $value): void {
    try {
        EncodedCursor::read($value);
        $this->fail('Expected a validation error.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('cursor');
    }
})->with(['not-a-cursor', 'bm90LWpzb24', 'e30']);
