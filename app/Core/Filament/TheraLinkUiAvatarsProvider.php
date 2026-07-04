<?php

declare(strict_types=1);

namespace App\Core\Filament;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

final class TheraLinkUiAvatarsProvider implements AvatarProvider
{
    public function get(Model | Authenticatable $record): string
    {
        $name = str(Filament::getNameForDefaultAvatar($record))
            ->trim()
            ->explode(' ')
            ->map(fn (string $segment): string => filled($segment) ? mb_substr($segment, 0, 1) : '')
            ->join(' ');

        $background = $this->resolveBackgroundHex();

        return 'https://ui-avatars.com/api/?name='.urlencode($name).'&color=FFFFFF&background='.urlencode($background);
    }

    private function resolveBackgroundHex(): string
    {
        $primary = Filament::getCurrentPanel()?->getColors()['primary'] ?? '#3E6AB3';

        if (is_string($primary)) {
            return ltrim($primary, '#');
        }

        return '3E6AB3';
    }
}
