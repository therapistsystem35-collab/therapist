<?php

declare(strict_types=1);

use App\Core\Storage\Actions\CleanLivewireTemporaryUploadsAction;
use Illuminate\Support\Facades\Storage;

it('deletes only livewire-tmp files older than the age cutoff and caps deletes', function (): void {
    Storage::fake('local');
    config(['livewire.temporary_file_upload.disk' => 'local']);

    $disk = Storage::disk('local');
    $disk->put('livewire-tmp/old.bin', 'old');
    $disk->put('livewire-tmp/fresh.bin', 'fresh');
    $disk->put('other/keep.bin', 'keep');

    $oldPath = $disk->path('livewire-tmp/old.bin');
    touch($oldPath, now()->subHours(CleanLivewireTemporaryUploadsAction::MAX_AGE_HOURS + 1)->timestamp);

    $deleted = app(CleanLivewireTemporaryUploadsAction::class)->execute();

    expect($deleted)->toBe(1)
        ->and($disk->exists('livewire-tmp/old.bin'))->toBeFalse()
        ->and($disk->exists('livewire-tmp/fresh.bin'))->toBeTrue()
        ->and($disk->exists('other/keep.bin'))->toBeTrue();
});
