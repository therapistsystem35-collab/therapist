<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\ExportExerciseProgramAction;
use App\Domains\Exercises\Actions\GetSharedExerciseFileAction;
use App\Domains\Exercises\Interface\Services\IExerciseGifConverter;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Services\ExerciseShareMediaService;
use App\Domains\Exercises\Services\ImagickExerciseGifConverter;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Services\SessionExerciseService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * @return array{therapist: User, patient: Patient, case: Injury, session: WorkoutSession}
 */
function shareContext(): array
{
    $therapist = User::factory()->therapist()->create(['first_name' => 'Maya', 'middle_name' => null, 'last_name' => 'Haddad']);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create(['first_name' => 'Rana', 'middle_name' => null, 'last_name' => 'Saleh']);
    $patient = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapist->id]);
    $case = Injury::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapist->id, 'title' => 'Left knee rehab']);
    $session = WorkoutSession::factory()->create(['injury_id' => $case->id, 'therapist_id' => $therapist->id]);

    return compact('therapist', 'patient', 'case', 'session');
}

function shareExercise(array $attributes = []): Exercise
{
    return Exercise::query()->create(array_merge([
        'user_id' => User::factory()->therapist()->create()->id,
        'name' => '3/4 Sit-Up',
        'instructions' => "Lie on your back.\nCurl up three quarters of the way.",
        'is_active' => true,
        'is_default' => false,
    ], $attributes));
}

function shareAttach(Exercise $exercise, string $bytes, string $extension): ExerciseDocument
{
    $path = 'exercises/test/'.$exercise->id.'.'.$extension;
    Storage::disk('r2')->put($path, $bytes);

    return ExerciseDocument::query()->create([
        'exercise_id' => $exercise->id,
        'file_path' => $path,
        'file_name' => 'original.'.$extension,
        'file_type' => $extension,
        'file_size' => strlen($bytes),
        'category' => 'image',
        'uploaded_by' => $exercise->user_id,
    ]);
}

/** A three-frame animated WebP: a red canvas, then two delta patches. */
function shareAnimatedWebp(): string
{
    $stillOf = static function (int $width, int $height, array $rgb): string {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]));
        ob_start();
        imagewebp($image, null, 90);

        return substr((string) ob_get_clean(), 12);
    };
    $le24 = static fn (int $value): string => substr(pack('V', $value), 0, 3);
    $anmf = static function (int $x, int $y, int $width, int $height, string $frame) use ($le24): string {
        $payload = $le24(intdiv($x, 2)).$le24(intdiv($y, 2)).$le24($width - 1).$le24($height - 1).$le24(100).chr(0).$frame;

        return 'ANMF'.pack('V', strlen($payload)).$payload.(strlen($payload) & 1 ? "\0" : '');
    };

    $body = 'WEBP'.'VP8X'.pack('V', 10).chr(0x02).str_repeat("\0", 3).$le24(99).$le24(99)
        .'ANIM'.pack('V', 6).str_repeat("\0", 4).pack('v', 0)
        .$anmf(0, 0, 100, 100, $stillOf(100, 100, [220, 30, 30]))
        .$anmf(60, 60, 20, 20, $stillOf(20, 20, [30, 30, 220]))
        .$anmf(10, 10, 20, 20, $stillOf(20, 20, [30, 200, 30]));

    return 'RIFF'.pack('V', strlen($body)).$body;
}

function sharePng(): string
{
    $image = imagecreatetruecolor(40, 30);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 20, 120, 200));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

function shareExport(array $context): void
{
    app(ExportExerciseProgramAction::class)->execute(
        (int) $context['therapist']->id,
        (int) $context['patient']->id,
        (int) $context['case']->id,
        (int) $context['session']->id,
    );
}

/**
 * Frame count of GIF bytes, and whether every whole (coalesced) frame covers the full canvas:
 * each frame is laid on magenta and a grid of points is sampled, so a hole left by the wrong
 * disposal shows up as magenta.
 */
function shareGifFrames(string $gif): array
{
    $image = new Imagick;
    $image->readImageBlob($gif);
    $coalesced = $image->coalesceImages();
    $opaque = true;

    foreach ($coalesced as $frame) {
        $width = $frame->getImageWidth();
        $height = $frame->getImageHeight();
        $canvas = new Imagick;
        $canvas->newImage($width, $height, new ImagickPixel('#ff00ff'));
        $canvas->compositeImage($frame->getImage(), Imagick::COMPOSITE_OVER, 0, 0);

        foreach ([0.05, 0.3, 0.5, 0.7, 0.95] as $fx) {
            foreach ([0.05, 0.3, 0.5, 0.7, 0.95] as $fy) {
                $rgb = $canvas->getImagePixelColor((int) ($width * $fx), (int) ($height * $fy))->getColor();
                $opaque = $opaque && ! ($rgb['r'] > 240 && $rgb['g'] < 20 && $rgb['b'] > 240);
            }
        }
    }

    return ['format' => $image->getImageFormat(), 'count' => $image->getNumberImages(), 'iterations' => $image->getImageIterations(), 'opaque' => $opaque];
}

/**
 * One assigned exercise with a picture, exported once so it has a token.
 *
 * @return array{context: array, exercise: Exercise, assignment: SessionExercise, document: ExerciseDocument, token: string}
 */
function sharedFixture(string $bytes, string $extension, array $assignment = []): array
{
    $context = shareContext();
    $exercise = shareExercise();
    $document = shareAttach($exercise, $bytes, $extension);
    $row = SessionExercise::query()->create(array_merge([
        'session_id' => $context['session']->id,
        'exercise_id' => $exercise->id,
    ], $assignment));

    shareExport($context);
    $row->refresh();

    return ['context' => $context, 'exercise' => $exercise, 'assignment' => $row, 'document' => $document, 'token' => (string) $row->share_token];
}

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('r2');
    Storage::fake('local');
    Cache::flush();
});

describe('share token', function (): void {
    it('adds a nullable unique share_token column and leaves existing rows empty', function (): void {
        $context = shareContext();
        $row = SessionExercise::query()->create(['session_id' => $context['session']->id, 'exercise_id' => shareExercise()->id]);

        expect(Schema::hasColumn('session_exercise', 'share_token'))->toBeTrue()
            ->and($row->fresh()->share_token)->toBeNull()
            ->and($row->fresh()->toArray())->not->toHaveKey('share_token');
    });

    it('creates a 64 character random token for every row on the first export and keeps it after', function (): void {
        $context = shareContext();
        $first = SessionExercise::query()->create(['session_id' => $context['session']->id, 'exercise_id' => shareExercise()->id]);
        $second = SessionExercise::query()->create(['session_id' => $context['session']->id, 'exercise_id' => shareExercise(['name' => 'Bridge'])->id]);

        shareExport($context);
        $tokens = [$first->fresh()->share_token, $second->fresh()->share_token];

        expect($tokens[0])->toMatch('/\A[a-f0-9]{64}\z/')
            ->and($tokens[1])->toMatch('/\A[a-f0-9]{64}\z/')
            ->and($tokens[0])->not->toBe($tokens[1]);

        shareExport($context);

        expect([$first->fresh()->share_token, $second->fresh()->share_token])->toBe($tokens);
    });

    it('rejects a duplicate token at the database', function (): void {
        $context = shareContext();
        $token = str_repeat('a', 64);
        SessionExercise::query()->create(['session_id' => $context['session']->id, 'exercise_id' => shareExercise()->id])->forceFill(['share_token' => $token])->save();

        expect(fn () => SessionExercise::query()->create(['session_id' => $context['session']->id, 'exercise_id' => shareExercise(['name' => 'Other'])->id])->forceFill(['share_token' => $token])->save())
            ->toThrow(Illuminate\Database\QueryException::class);
    });

    it('clears the token when the exercise is removed from the session, and the link stops working', function (): void {
        $fixture = sharedFixture(sharePng(), 'png');
        $this->get('/e/'.$fixture['token'])->assertOk();

        $spy = null;
        DB::listen(function ($query) use (&$spy, $fixture): void {
            if (str_contains($query->sql, 'update') && str_contains($query->sql, 'share_token')) {
                $spy = $fixture['assignment']->id;
            }
        });
        app(SessionExerciseService::class)->remove($fixture['assignment']);

        expect($spy)->toBe($fixture['assignment']->id)
            ->and(SessionExercise::query()->where('share_token', $fixture['token'])->exists())->toBeFalse();
        $this->get('/e/'.$fixture['token'])->assertNotFound();
    });
});

describe('play page', function (): void {
    it('shows the exercise name, animation, steps and Save to phone, and nothing about the patient', function (): void {
        $fixture = sharedFixture(shareAnimatedWebp(), 'webp', ['sets' => 3, 'reps' => 12, 'weight' => 5, 'times_per_day' => 2, 'notes' => 'Private therapist note']);

        $response = $this->get('/e/'.$fixture['token']);

        $response->assertOk()
            ->assertSee('id="root"', false)
            ->assertSee('__theralinkSpa', false)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->getJson('/e/'.$fixture['token'])
            ->assertOk()
            ->assertJsonPath('name', '3/4 Sit-Up')
            ->assertJsonPath('steps.0', 'Lie on your back.')
            ->assertJsonPath('steps.1', 'Curl up three quarters of the way.')
            ->assertJsonPath('has_media', true);

        $html = $response->getContent();

        foreach (['Rana', 'Saleh', 'Maya', 'Haddad', 'Left knee rehab', 'Private therapist note', '3 sets', '12 reps', '5 kg', 'times a day', $fixture['context']['patient']->file_no] as $private) {
            expect($html)->not->toContain($private);
        }

        // Media only ever goes through our routes, never a bucket URL.
        expect($html)->not->toContain('r2.')
            ->not->toContain('X-Amz')
            ->not->toContain('exercises/test/');
    });

    it('shows the empty line and no Save button for an exercise with no picture and no steps', function (): void {
        $context = shareContext();
        $row = SessionExercise::query()->create(['session_id' => $context['session']->id, 'exercise_id' => shareExercise(['instructions' => null])->id]);
        shareExport($context);

        $token = (string) $row->fresh()->share_token;

        $this->get('/e/'.$token)
            ->assertOk()
            ->assertSee('id="root"', false)
            ->assertDontSee('Save to phone');

        $this->getJson('/e/'.$token)
            ->assertOk()
            ->assertJsonPath('has_media', false)
            ->assertJsonPath('steps', []);
    });

    it('returns the name and steps as json and leaves out the patient', function (): void {
        $context = shareContext();
        $row = SessionExercise::query()->create([
            'session_id' => $context['session']->id,
            'exercise_id' => shareExercise()->id,
            'sets' => 3,
            'notes' => 'Private therapist note',
        ]);
        shareExport($context);
        $token = (string) $row->fresh()->share_token;

        $response = $this->getJson('/e/'.$token)
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('name', '3/4 Sit-Up')
            ->assertJsonPath('steps.0', 'Lie on your back.')
            ->assertJsonPath('steps.1', 'Curl up three quarters of the way.')
            ->assertJsonPath('has_media', false);

        foreach (['Rana', 'Saleh', 'Maya', 'Haddad', 'Left knee rehab', 'Private therapist note', '3 sets'] as $private) {
            expect($response->getContent())->not->toContain($private);
        }

        $this->getJson('/e/'.str_repeat('b', 64))
            ->assertNotFound()
            ->assertJsonPath('found', false);

        $this->get('/e/'.$token)->assertOk()->assertSee('__theralinkSpa', false);
        $this->get('/e/'.str_repeat('b', 64))->assertNotFound()->assertSee('data-portal="public"', false);
        $this->get('/next/e/'.$token)->assertRedirect('/e/'.$token);
    });

    it('returns a plain 404 with noindex for unknown, malformed and revoked tokens', function (): void {
        $fixture = sharedFixture(sharePng(), 'png');

        foreach (['/e/'.str_repeat('b', 64), '/e/not-a-token', '/e/'.str_repeat('c', 64).'/media', '/e/'.str_repeat('d', 64).'/download'] as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->get('/e/'.str_repeat('b', 64))->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $fixture['assignment']->forceFill(['share_token' => null])->save();

        $this->get('/e/'.$fixture['token'])->assertNotFound();
        $this->get('/e/'.$fixture['token'].'/media')->assertNotFound();
        $this->get('/e/'.$fixture['token'].'/download')->assertNotFound();
    });

    it('allows 60 requests a minute per IP, then answers 429', function (): void {
        $unknown = '/e/'.str_repeat('e', 64);

        foreach (range(1, 60) as $ignored) {
            $this->get($unknown)->assertNotFound();
        }

        $this->get($unknown)->assertStatus(429)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->get($unknown)->assertNotFound();
    });

    it('needs no login', function (): void {
        $fixture = sharedFixture(sharePng(), 'png');

        $this->assertGuest();
        $this->get('/e/'.$fixture['token'])->assertOk();
    });
});

describe('media and download', function (): void {
    it('streams the original animation inline through the app', function (): void {
        $bytes = shareAnimatedWebp();
        $fixture = sharedFixture($bytes, 'webp');

        $response = $this->get('/e/'.$fixture['token'].'/media');

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        expect($response->headers->get('Content-Disposition'))->toStartWith('inline')
            ->and($response->streamedContent())->toBe($bytes);
    });

    it('downloads an animated GIF named after the exercise, with the same frame count', function (): void {
        $fixture = sharedFixture(shareAnimatedWebp(), 'webp');

        $response = $this->get('/e/'.$fixture['token'].'/download');
        $gif = $response->streamedContent();

        $response->assertOk()->assertHeader('Content-Type', 'image/gif');
        expect($response->headers->get('Content-Disposition'))->toBe('attachment; filename=3-4-sit-up.gif')
            ->and(substr($gif, 0, 6))->toBe('GIF89a')
            ->and(shareGifFrames($gif))->toBe(['format' => 'GIF', 'count' => 3, 'iterations' => 0, 'opaque' => true]);
    });

    it('converts a real library animation to a GIF with all its frames, when the library is present', function (): void {
        $path = public_path('data/exercises/images_animated_webp/0001.webp');

        if (! is_file($path)) {
            $this->markTestSkipped('Library images are not on this machine.');
        }

        $source = new Imagick($path);
        $gif = (new ImagickExerciseGifConverter)->toGif((string) file_get_contents($path));

        expect(shareGifFrames((string) $gif))->toBe(['format' => 'GIF', 'count' => $source->getNumberImages(), 'iterations' => 0, 'opaque' => true]);
    });

    it('converts once, serves the cached GIF after, and never touches the original in the bucket', function (): void {
        $bytes = shareAnimatedWebp();
        $fixture = sharedFixture($bytes, 'webp');
        $counter = new stdClass;
        $counter->calls = 0;
        $this->app->bind(IExerciseGifConverter::class, fn (): IExerciseGifConverter => new class($counter) implements IExerciseGifConverter
        {
            public function __construct(private readonly stdClass $counter) {}

            public function toGif(string $bytes): ?string
            {
                $this->counter->calls++;

                return (new ImagickExerciseGifConverter)->toGif($bytes);
            }
        });
        $bucketBefore = Storage::disk('r2')->allFiles();

        $first = $this->get('/e/'.$fixture['token'].'/download')->streamedContent();
        $second = $this->get('/e/'.$fixture['token'].'/download')->streamedContent();

        expect($counter->calls)->toBe(1)
            ->and($second)->toBe($first)
            ->and(Storage::disk('local')->exists(ExerciseShareMediaService::gifPath($fixture['document'])))->toBeTrue()
            ->and(Storage::disk('local')->allFiles(ExerciseShareMediaService::GIF_DIRECTORY))->toHaveCount(1)
            ->and(Storage::disk('r2')->allFiles())->toBe($bucketBefore)
            ->and(Storage::disk('r2')->get($fixture['document']->file_path))->toBe($bytes);
    });

    it('makes a new GIF when the document changes', function (): void {
        $fixture = sharedFixture(shareAnimatedWebp(), 'webp');
        $this->get('/e/'.$fixture['token'].'/download')->assertOk();
        $oldPath = ExerciseShareMediaService::gifPath($fixture['document']);

        $fixture['document']->forceFill(['updated_at' => now()->addMinute()])->save();
        $this->get('/e/'.$fixture['token'].'/download')->assertOk();

        expect(ExerciseShareMediaService::gifPath($fixture['document']->fresh()))->not->toBe($oldPath)
            ->and(Storage::disk('local')->exists(ExerciseShareMediaService::gifPath($fixture['document']->fresh())))->toBeTrue();
    });

    it('downloads a static png as it is', function (): void {
        $bytes = sharePng();
        $fixture = sharedFixture($bytes, 'png');

        $response = $this->get('/e/'.$fixture['token'].'/download');

        $response->assertOk()->assertHeader('Content-Type', 'image/png');
        expect($response->headers->get('Content-Disposition'))->toBe('attachment; filename=3-4-sit-up.png')
            ->and($response->streamedContent())->toBe($bytes)
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('returns 404 for media when the stored file is missing', function (): void {
        $fixture = sharedFixture(sharePng(), 'png');
        Storage::disk('r2')->delete($fixture['document']->file_path);

        $this->get('/e/'.$fixture['token'].'/media')->assertNotFound();
        $this->get('/e/'.$fixture['token'].'/download')->assertNotFound();
    });

    it('slugifies the file name and falls back when nothing is left', function (): void {
        expect(GetSharedExerciseFileAction::fileName('3/4 Sit-Up', 'gif'))->toBe('3-4-sit-up.gif')
            ->and(GetSharedExerciseFileAction::fileName('Wall Angels', 'png'))->toBe('wall-angels.png')
            ->and(GetSharedExerciseFileAction::fileName('  ', 'gif'))->toBe('exercise.gif');
    });
});
