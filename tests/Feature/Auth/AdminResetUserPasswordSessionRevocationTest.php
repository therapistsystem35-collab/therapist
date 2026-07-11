<?php

declare(strict_types=1);

use App\Core\Auth\Actions\AdminResetUserPasswordAction;
use App\Core\Auth\Models\Session;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('revokes all active sessions when an admin resets a user password', function (): void {
    config(['session.driver' => 'database']);

    $user = User::factory()->patient()->create([
        'password' => bcrypt('old-password'),
        'account_claimed_at' => now(),
        'portal_enabled_at' => now(),
        'is_active' => true,
    ]);

    $oldSessionId = Str::random(40);
    $otherSessionId = Str::random(40);
    $sessionCookieName = config('session.cookie');
    $lastActivity = now()->timestamp;

    foreach ([$oldSessionId, $otherSessionId] as $sessionId) {
        DB::table('sessions')->insert([
            'id' => $sessionId,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'TestBrowser/1.0',
            'payload' => base64_encode(serialize([])),
            'last_activity' => $lastActivity,
        ]);
    }

    expect(Session::query()->where('user_id', $user->id)->count())->toBe(2);

    $rememberBefore = $user->remember_token;

    app(AdminResetUserPasswordAction::class)->execute($user, 'new-secure-password-99');

    expect(Session::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(Session::query()->where('id', $oldSessionId)->exists())->toBeFalse()
        ->and(Session::query()->where('id', $otherSessionId)->exists())->toBeFalse()
        ->and($user->fresh()->remember_token)->not->toBe($rememberBefore);

    $this->withUnencryptedCookie($sessionCookieName, $oldSessionId)
        ->get('/patient-dashboard')
        ->assertRedirect('/login');
});
