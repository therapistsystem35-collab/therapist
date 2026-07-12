<?php

declare(strict_types=1);

use App\Core\Auth\Services\PasswordRecoveryService;
use App\Core\Logging\LogRedactor;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Log;

it('does not log raw email addresses during password recovery', function (): void {
    Log::spy();

    $user = User::factory()->create([
        'email' => 'recovery.user@theralink.test',
        'account_claimed_at' => now(),
    ]);

    app(PasswordRecoveryService::class)->initiateRecovery((string) $user->email);

    Log::shouldHaveReceived('debug')
        ->atLeast()
        ->once()
        ->withArgs(function (string $message, array $context) use ($user): bool {
            if ($message !== 'PasswordReset: reset requested') {
                return false;
            }

            $payload = json_encode($context);

            return str_contains((string) $payload, (string) $user->email) === false
                && ($context['user_id'] ?? null) === (int) $user->id
                && ($context['masked_contact'] ?? null) === LogRedactor::maskContact((string) $user->email);
        });
});
