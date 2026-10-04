<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Filament\TheraLinkUiAvatarsProvider;
use App\Domains\Therapists\Models\TherapistPhoto;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Services\TherapistPhotoService;
use App\Domains\Therapists\Support\TherapistPhotoProcessor;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\PhysioProfilePhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Therapist photo (T15 Part 4): orientation, square crop, metadata stripped, two WebP sizes,
| stored under avatars/{therapist_id}/ on the avatars disk, served from a cached app route.
|--------------------------------------------------------------------------
*/

beforeEach(function (): void {
    config()->set('filesystems.avatars_disk', 'public');
    Storage::fake('public');
    $this->withoutVite();
});

/**
 * A 400 x 200 JPEG: red on the left half, blue on the right, with an EXIF block that carries the
 * orientation and a GPS marker, as phones write them.
 */
function photoJpeg(int $orientation = 1): string
{
    $image = imagecreatetruecolor(400, 200);
    imagefilledrectangle($image, 0, 0, 199, 199, (int) imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 200, 0, 399, 199, (int) imagecolorallocate($image, 0, 0, 255));
    ob_start();
    imagejpeg($image, null, 95);
    $jpeg = (string) ob_get_clean();

    // Little endian TIFF: one IFD with Orientation (0x0112, SHORT) and a make string GPSMARKER.
    $make = "GPSMARKER\0";
    $tiff = 'II'.pack('v', 42).pack('V', 8)
        .pack('v', 2)
        .pack('vvVv', 0x0112, 3, 1, $orientation).pack('v', 0)
        .pack('vvVV', 0x010F, 2, strlen($make), 38)
        .pack('V', 0)
        .$make;
    $app1 = "\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\0\0".$tiff;

    return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
}

/**
 * @return array{0: int, 1: int, 2: int} red, green, blue at a point of a WebP
 */
function photoPixel(string $webp, int $x, int $y): array
{
    $image = imagecreatefromstring($webp);
    $rgb = imagecolorat($image, $x, $y);

    return [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
}

function photoTherapist(): User
{
    $user = User::factory()->therapist()->create(['first_name' => 'Rana', 'last_name' => 'Haddad']);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

it('makes a 512 and a 128 square WebP from the centre of the photo', function (): void {
    $images = app(TherapistPhotoProcessor::class)->process(photoJpeg());

    expect(array_keys($images))->toBe([512, 128]);

    foreach ($images as $size => $webp) {
        $info = getimagesizefromstring($webp);
        expect($info['mime'])->toBe('image/webp')->and([$info[0], $info[1]])->toBe([$size, $size]);
    }

    // Centre square of a red | blue picture: red on the left, blue on the right.
    expect(photoPixel($images[128], 10, 64)[0])->toBeGreaterThan(200)
        ->and(photoPixel($images[128], 118, 64)[2])->toBeGreaterThan(200);
});

it('turns the photo the way the camera says before cropping (EXIF orientation 6)', function (): void {
    $images = app(TherapistPhotoProcessor::class)->process(photoJpeg(6));

    // Turned a quarter clockwise, the red left half is now on top.
    expect(photoPixel($images[128], 64, 10)[0])->toBeGreaterThan(200)
        ->and(photoPixel($images[128], 64, 118)[2])->toBeGreaterThan(200);
});

it('keeps no metadata: no EXIF block and no GPS marker in the output', function (): void {
    expect(photoJpeg())->toContain('GPSMARKER');

    foreach (app(TherapistPhotoProcessor::class)->process(photoJpeg(6)) as $webp) {
        expect($webp)->not->toContain('Exif')->not->toContain('GPSMARKER');
    }
});

it('refuses a file that is not a photo, and one too small', function (string $bytes): void {
    expect(fn () => app(TherapistPhotoProcessor::class)->process($bytes))->toThrow(ValidationException::class);
})->with([
    'text' => 'not an image at all',
    'tiny' => (function (): string {
        ob_start();
        imagepng(imagecreatetruecolor(20, 20));

        return (string) ob_get_clean();
    })(),
]);

it('stores the photo under avatars/{therapist_id}/ on the avatars disk, never the documents bucket', function (): void {
    $therapist = photoTherapist();
    $this->actingAs($therapist);

    Livewire::test(PhysioProfilePhoto::class)
        ->assertSee('Upload photo')
        ->set('photo', UploadedFile::fake()->createWithContent('me.jpg', photoJpeg(6)))
        ->assertHasNoErrors()
        ->assertSee('Change photo')->assertSee('Remove');

    Storage::disk('public')->assertExists("avatars/{$therapist->id}/512.webp");
    Storage::disk('public')->assertExists("avatars/{$therapist->id}/128.webp");
    expect(TherapistPhoto::query()->where('therapist_id', $therapist->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'therapist.photo_updated')->count())->toBe(1)
        ->and(config('filesystems.disks.r2_avatars.bucket'))->not->toBe(config('filesystems.disks.r2.bucket'));
});

it('serves the photo from a versioned URL with a year of caching, and 404 without one', function (): void {
    $therapist = photoTherapist();
    app(TherapistPhotoService::class)->store($therapist->id, photoJpeg());
    $url = app(TherapistPhotoService::class)->urlFor($therapist->id, 512);

    expect($url)->toContain("/avatars/{$therapist->id}/512.webp?v=");

    $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
    $cache = (string) $response->headers->get('Cache-Control');
    expect($cache)->toContain('public')->toContain('max-age=31536000')->toContain('immutable');

    $this->get("/avatars/{$therapist->id}/64.webp")->assertNotFound();
    $this->get('/avatars/999999/512.webp')->assertNotFound();
});

it('uses the photo as the panel avatar and in the booking page header, and initials without one', function (): void {
    $therapist = photoTherapist();
    $provider = new TheraLinkUiAvatarsProvider;

    expect($provider->get($therapist))->toStartWith('https://ui-avatars.com/');

    app(TherapistPhotoService::class)->store($therapist->id, photoJpeg());

    expect($provider->get($therapist))->toContain("/avatars/{$therapist->id}/128.webp?v=");

    $html = view('booking.inactive', ['therapist' => $therapist])->render();
    expect($html)->toContain('data-therapist-photo')->toContain("/avatars/{$therapist->id}/512.webp?v=");
});

it('removes the photo and its files, and shows initials again', function (): void {
    $therapist = photoTherapist();
    $this->actingAs($therapist);
    app(TherapistPhotoService::class)->store($therapist->id, photoJpeg());

    Livewire::test(PhysioProfilePhoto::class)->call('removePhoto')->assertSee('Upload photo');

    Storage::disk('public')->assertMissing("avatars/{$therapist->id}/512.webp");
    expect(TherapistPhoto::query()->count())->toBe(0)
        ->and(app(TherapistPhotoService::class)->urlFor($therapist->id))->toBeNull()
        ->and(AuditLog::query()->where('action', 'therapist.photo_removed')->count())->toBe(1);
});
