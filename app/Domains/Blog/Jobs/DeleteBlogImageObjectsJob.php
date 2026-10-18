<?php

declare(strict_types=1);

namespace App\Domains\Blog\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class DeleteBlogImageObjectsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /** @param list<string> $prefixes */
    public function __construct(public readonly array $prefixes) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 120, 300];
    }

    public function handle(): void
    {
        $disk = (string) config('filesystems.blog_disk', 'r2');
        foreach ($this->prefixes as $prefix) {
            if (! preg_match('#\Ablog/[A-Za-z0-9-]+(?:/[A-Za-z0-9-]+)?\z#', $prefix)) {
                Log::warning('blog.image_delete_invalid_prefix');

                continue;
            }
            foreach (Storage::disk($disk)->allFiles($prefix) as $key) {
                try {
                    Storage::disk($disk)->delete($key);
                } catch (Throwable $exception) {
                    Log::error('blog.image_delete_failed', ['key' => $key, 'exception_type' => $exception::class]);
                    throw $exception;
                }
            }
        }
    }
}
