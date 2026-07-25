<?php

declare(strict_types=1);

namespace App\Core\Auth\Services;

use App\Core\Auth\Actions\ClearStaleDeviceFingerprintSessionsAction;
use App\Core\Auth\Models\DeviceFingerprint;
use App\Domains\Notifications\Models\Notification;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;

class DeviceDetectionService
{
    private const MAX_DEVICES = 3;

    /**
     * Build a fingerprint hash from request device signals.
     *
     * Uses full User-Agent + timezone only. Screen resolution is intentionally
     * excluded — docking / display scaling mint duplicate rows with identical
     * UI labels. UA version bumps still create a new row (accepted tradeoff so
     * distinct concurrent machines are not collapsed into one fingerprint).
     */
    public static function getFingerprint(Request $request): string
    {
        return hash('sha256',
            $request->userAgent().'|'.
            $request->input('timezone', 'unknown')
        );
    }

    public static function parseBrowser(string $userAgent): string
    {
        $agent = strtolower($userAgent);

        if (str_contains($agent, 'edg')) {
            return 'Edge';
        }
        if (str_contains($agent, 'opr') || str_contains($agent, 'opera')) {
            return 'Opera';
        }
        if (str_contains($agent, 'chrome')) {
            return 'Chrome';
        }
        if (str_contains($agent, 'firefox')) {
            return 'Firefox';
        }
        if (str_contains($agent, 'safari')) {
            return 'Safari';
        }

        return 'Unknown';
    }

    public static function parseOS(string $userAgent): string
    {
        $agent = strtolower($userAgent);

        if (str_contains($agent, 'windows')) {
            return 'Windows';
        }
        if (str_contains($agent, 'macintosh') || str_contains($agent, 'mac os')) {
            return 'MacOS';
        }
        if (str_contains($agent, 'iphone')) {
            return 'iPhone';
        }
        if (str_contains($agent, 'android')) {
            return 'Android';
        }
        if (str_contains($agent, 'linux')) {
            return 'Linux';
        }

        return 'Unknown';
    }

    /**
     * Handle therapist device tracking and max-device enforcement.
     *
     * Returns:
     * - null for allowed login
     * - 'max_devices' when user reached max allowed devices
     */
    public static function handle(User $user, Request $request): ?string
    {
        if (! $user->isTherapist()) {
            return null;
        }

        $fingerprint = self::getFingerprint($request);
        $sessionId = $request->session()->getId();

        if (DeviceFingerprint::isKnownDevice((int) $user->id, $fingerprint)) {
            DeviceFingerprint::query()
                ->forUser((int) $user->id)
                ->where('fingerprint_hash', $fingerprint)
                ->update([
                    'last_seen_at' => now(),
                    'session_id' => $sessionId,
                ]);

            return null;
        }

        // Drop idle-expired session_ids before counting so ghost slots after
        // Redis TTL / session GC do not block a legitimate new device.
        app(ClearStaleDeviceFingerprintSessionsAction::class)
            ->execute((int) $user->id, $sessionId);

        // Count live slots from device_fingerprints.session_id — same source of
        // truth as Devices list isRevocable and RevokeUserSessionsAction::
        // executeForSession(). Under SESSION_DRIVER=redis the SQL sessions
        // table is a best-effort shadow index and under-counts live devices.
        $activeSessionCount = DeviceFingerprint::query()
            ->forUser((int) $user->id)
            ->whereNotNull('session_id')
            ->count();
        if ($activeSessionCount >= self::MAX_DEVICES) {
            return 'max_devices';
        }

        $userAgent = (string) $request->userAgent();
        $browser = self::parseBrowser($userAgent);
        $os = self::parseOS($userAgent);

        DeviceFingerprint::create([
            'user_id' => $user->id,
            'fingerprint_hash' => $fingerprint,
            'browser_name' => $browser,
            'os_name' => $os,
            'ip_address' => $request->ip(),
            'session_id' => $sessionId,
            'last_seen_at' => now(),
        ]);

        Notification::create([
            'from_user_id' => $user->id,
            'to_user_id' => $user->id,
            'title' => 'New Device Login Detected',
            'message' => 'A new device logged into your account: '.$browser.' on '.$os.' (IP: '.$request->ip().'). If this was not you, please change your password immediately or contact your administrator.',
            'type' => 'security',
            'severity' => 'danger',
            'status' => 'unread',
        ]);

        app(IAuditLogService::class)->log(
            'device.new_login',
            $user,
            (int) $user->id,
            [],
            [
                'browser_name' => $browser,
                'os_name' => $os,
                'ip_address' => $request->ip(),
            ],
        );

        return null;
    }
}
