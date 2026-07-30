<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;

class LogBullServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (config('app.env') === 'testing' || empty(env('LOGBULL_PROJECT_ID'))) {
            $channels = Config::get('logging.channels.stack.channels', []);
            Config::set(
                'logging.channels.stack.channels',
                array_values(array_filter($channels, fn (string $channel): bool => $channel !== 'logbull')),
            );
        }
    }
}
