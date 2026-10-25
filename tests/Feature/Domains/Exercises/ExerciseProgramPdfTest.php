<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Export\ArabicTextShaper;
use App\Domains\Exercises\Actions\ExportExerciseProgramAction;
use App\Domains\Exercises\DTO\ExerciseProgramDocument;
use App\Domains\Exercises\Exceptions\ExerciseProgramTooLargeException;
use App\Domains\Exercises\Interface\Services\IExerciseFrameExtractor;
use App\Domains\Exercises\Interface\Services\IExerciseProgramMediaService;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Services\ImagickExerciseFrameExtractor;
use App\Domains\Exercises\Support\ExerciseVideoLink;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\Enums\ExerciseSide;
use App\Domains\Sessions\Exceptions\InvalidSessionExerciseException;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Requests\SessionFormRules;
use App\Domains\Sessions\Services\SessionExerciseService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\CaseSessionPanel;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Records every text run dompdf paints, for the Arabic spike. */
class RecordingCpdf extends Dompdf\Adapter\CPDF
{
    /** @var list<array{float, float, string, float}> y, x, text, painted width in pt */
    public static array $texts = [];

    /** @var list<float> font size in pt of every text run */
    public static array $sizes = [];

    public function text($x, $y, $text, $font, $size, $color = [0, 0, 0], $word_space = 0.0, $char_space = 0.0, $angle = 0.0)
    {
        self::$sizes[] = (float) $size;
        self::$texts[] = [round((float) $y, 1), round((float) $x, 1), (string) $text, round((float) $this->get_text_width((string) $text, $font, $size, $word_space, $char_space), 1)];

        return parent::text($x, $y, $text, $font, $size, $color, $word_space, $char_space, $angle);
    }
}

/**
 * @return array{therapist: User, patient: Patient, case: Injury, session: WorkoutSession}
 */
function programContext(array $sessionOverrides = []): array
{
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'Maya',
        'middle_name' => null,
        'last_name' => 'Haddad',
        'phone' => '+96170'.random_int(100000, 999999),
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    TherapistLocation::query()->create([
        'therapist_profile_id' => $profile->id,
        'name' => 'Haddad Physio Clinic',
        'address' => 'Hamra Street, Beirut',
        'phone' => '+96171555555',
        'is_default' => true,
    ]);

    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Rana',
        'middle_name' => null,
        'last_name' => 'Saleh',
    ]);
    $patient = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapist->id]);
    $case = Injury::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'title' => 'Left knee rehab',
    ]);
    $session = WorkoutSession::factory()->create(array_merge([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->id,
        'session_date' => '2026-07-20',
        'notes' => 'SECRET SESSION NOTE',
        'treatment' => 'SECRET TREATMENT NOTE',
        'feedback' => 'SECRET FEEDBACK',
        'progression_evaluation' => 'SECRET PROGRESSION',
    ], $sessionOverrides));

    return compact('therapist', 'patient', 'case', 'session');
}

function programExercise(array $attributes = []): Exercise
{
    static $counter = 0;
    $counter++;

    return Exercise::query()->create(array_merge([
        'user_id' => User::factory()->therapist()->create()->id,
        'name' => 'Exercise '.$counter,
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
    ], $attributes));
}

function programAssign(WorkoutSession $session, Exercise $exercise, array $attributes = []): SessionExercise
{
    return SessionExercise::query()->create(array_merge([
        'session_id' => $session->id,
        'exercise_id' => $exercise->id,
    ], $attributes));
}

function programImageDocument(Exercise $exercise, string $bytes, string $extension, string $path = 'exercises/test/image'): ExerciseDocument
{
    Storage::disk('r2')->put($path.'.'.$extension, $bytes);

    return ExerciseDocument::query()->create([
        'exercise_id' => $exercise->id,
        'file_path' => $path.'.'.$extension,
        'file_name' => basename($path).'.'.$extension,
        'file_type' => $extension,
        'file_size' => strlen($bytes),
        'category' => 'image',
        'uploaded_by' => $exercise->user_id,
    ]);
}

function programPng(int $width = 800, int $height = 400): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 20, 120, 200));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

/** A real animated-WebP container (VP8X + ANIM + ANMF) around a still WebP frame. */
function programAnimatedWebp(): string
{
    $image = imagecreatetruecolor(320, 240);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 60, 60));
    ob_start();
    imagewebp($image, null, 80);
    $still = (string) ob_get_clean();

    $frame = substr($still, 12);
    $le24 = static fn (int $value): string => substr(pack('V', $value), 0, 3);
    $vp8x = 'VP8X'.pack('V', 10).chr(0x02).str_repeat("\0", 3).$le24(319).$le24(239);
    $anim = 'ANIM'.pack('V', 6).str_repeat("\0", 4).pack('v', 0);
    $anmfPayload = $le24(0).$le24(0).$le24(319).$le24(239).$le24(100).chr(0).$frame;
    $anmf = 'ANMF'.pack('V', strlen($anmfPayload)).$anmfPayload.(strlen($anmfPayload) & 1 ? "\0" : '');

    $body = 'WEBP'.$vp8x.$anim.$anmf;

    return 'RIFF'.pack('V', strlen($body)).$body;
}

/**
 * A real animated WebP made of delta frames, the way library files are stored: one full-canvas red frame,
 * then a blue 20x20 patch at (60,60), then a green 20x20 patch at (10,10). Each later frame is only its
 * sub-rectangle, so frame 3 is a whole picture only after frames 1 to 3 are composited.
 */
function programDeltaWebp(): string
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

    $vp8x = 'VP8X'.pack('V', 10).chr(0x02).str_repeat("\0", 3).$le24(99).$le24(99);
    $anim = 'ANIM'.pack('V', 6).str_repeat("\0", 4).pack('v', 0);
    $body = 'WEBP'.$vp8x.$anim
        .$anmf(0, 0, 100, 100, $stillOf(100, 100, [220, 30, 30]))
        .$anmf(60, 60, 20, 20, $stillOf(20, 20, [30, 30, 220]))
        .$anmf(10, 10, 20, 20, $stillOf(20, 20, [30, 200, 30]));

    return 'RIFF'.pack('V', strlen($body)).$body;
}

/** Dominant colour of one pixel of a JPEG: red, green, blue or other. */
function programPixel(string $jpeg, int $x, int $y): string
{
    $image = imagecreatefromstring($jpeg);
    $rgb = imagecolorat($image, $x, $y);
    [$r, $g, $b] = [($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255];

    return match (true) {
        $r > 150 && $g < 100 && $b < 100 => 'red',
        $g > 130 && $r < 100 && $b < 100 => 'green',
        $b > 150 && $r < 100 && $g < 100 => 'blue',
        default => 'other',
    };
}

/** @return list<string> JPEG bytes found in the data URIs of an HTML string. */
function programEmbeddedJpegs(string $html): array
{
    preg_match_all('#data:image/jpeg;base64,([A-Za-z0-9+/=]+)#', $html, $matches);

    return array_map(static fn (string $encoded): string => (string) base64_decode($encoded), $matches[1]);
}

function programFresh(Exercise $exercise): Exercise
{
    return Exercise::query()->with('coverImageDocument')->findOrFail($exercise->id);
}

/**
 * Runs the action and returns the document plus the HTML its view produced.
 * The view data is captured as it is built; dompdf frees its own copy once rendered.
 *
 * @return array{ExerciseProgramDocument, string}
 */
function programRender(array $context): array
{
    $captured = [];
    View::composer('exports.exercise-program', function ($view) use (&$captured): void {
        $captured = Arr::except($view->getData(), ['__env', 'app', 'errors']);
    });

    $document = app(ExportExerciseProgramAction::class)->execute(
        (int) $context['therapist']->id,
        (int) $context['patient']->id,
        (int) $context['case']->id,
        (int) $context['session']->id,
    );

    return [$document, view('exports.exercise-program', $captured)->render()];
}

/** Visible text of the rendered view: tags dropped, whitespace collapsed. */
function programText(string $html): string
{
    return trim((string) preg_replace('/\s+/u', ' ', strip_tags(Str::after($html, '<body>'))));
}

function programHtml(array $context): string
{
    return programRender($context)[1];
}

beforeEach(function (): void {
    Storage::fake('r2');
});

describe('ImagickExerciseFrameExtractor', function (): void {
    it('composites delta frames so the middle and last frames are whole pictures, not fragments', function (): void {
        $frames = (new ImagickExerciseFrameExtractor)->extract(programDeltaWebp());

        expect($frames)->toHaveCount(3);

        foreach ($frames as $jpeg) {
            expect(getimagesizefromstring($jpeg)[0])->toBe(100)
                ->and(getimagesizefromstring($jpeg)[1])->toBe(100);
        }

        [$first, $middle, $last] = $frames;

        // First: red only. Middle: red plus the blue patch. Last: red plus blue plus green.
        expect(programPixel($first, 70, 70))->toBe('red')
            ->and(programPixel($first, 20, 20))->toBe('red')
            ->and(programPixel($middle, 70, 70))->toBe('blue')
            ->and(programPixel($middle, 20, 20))->toBe('red')
            ->and(programPixel($middle, 5, 95))->toBe('red')
            ->and(programPixel($last, 70, 70))->toBe('blue')
            ->and(programPixel($last, 20, 20))->toBe('green')
            ->and(programPixel($last, 5, 95))->toBe('red');
    });

    it('reads a real library file into three full frames when the source folder is present', function (): void {
        $path = public_path('data/exercises/images_animated_webp/0001.webp');

        if (! is_file($path)) {
            $this->markTestSkipped('Library images are not on this machine.');
        }

        $frames = (new ImagickExerciseFrameExtractor)->extract((string) file_get_contents($path));

        expect($frames)->toHaveCount(3)
            ->and(getimagesizefromstring($frames[1])[0])->toBe(180)
            ->and(getimagesizefromstring($frames[2])[1])->toBe(180);
    });

    it('returns one frame for a static png and never enlarges it', function (): void {
        $frames = (new ImagickExerciseFrameExtractor)->extract(programPng(300, 150));

        expect($frames)->toHaveCount(1)
            ->and(getimagesizefromstring($frames[0])[0])->toBe(300);
    });

    it('caps a large static image at 900 px', function (): void {
        $frames = (new ImagickExerciseFrameExtractor)->extract(programPng(1800, 900));

        expect(getimagesizefromstring($frames[0])[0])->toBe(900);
    });

    it('returns null and logs a warning for bytes that are not an image', function (): void {
        Log::spy();

        expect((new ImagickExerciseFrameExtractor)->extract('not an image'))->toBeNull();
        Log::shouldHaveReceived('warning')->once();
    });
});

describe('ExerciseProgramMediaService', function (): void {
    it('reads the file but never writes to the bucket or changes the original', function (): void {
        $exercise = programExercise();
        $bytes = programDeltaWebp();
        programImageDocument($exercise, $bytes, 'webp');
        $before = Storage::disk('r2')->allFiles();

        $media = app(IExerciseProgramMediaService::class)->mediaFor(programFresh($exercise));

        expect($media?->isStrip)->toBeTrue()
            ->and(Storage::disk('r2')->allFiles())->toBe($before)
            ->and(Storage::disk('r2')->get('exercises/test/image.webp'))->toBe($bytes);
    });

    it('extracts once per file and version, and again after the document changes', function (): void {
        Cache::flush();
        $calls = new ArrayObject(['n' => 0]);
        $this->app->bind(IExerciseFrameExtractor::class, function () use ($calls) {
            return new class($calls) implements IExerciseFrameExtractor
            {
                public function __construct(private ArrayObject $calls) {}

                public function extract(string $bytes): array
                {
                    $this->calls['n']++;

                    return [programPng(40, 40), programPng(40, 40), programPng(40, 40)];
                }
            };
        });

        $exercise = programExercise();
        $document = programImageDocument($exercise, programPng(), 'png');

        app(IExerciseProgramMediaService::class)->mediaFor(programFresh($exercise));
        app(IExerciseProgramMediaService::class)->mediaFor(programFresh($exercise));
        expect($calls['n'])->toBe(1);

        $this->travel(5)->minutes();
        $document->touch();
        app(IExerciseProgramMediaService::class)->mediaFor(programFresh($exercise));

        expect($calls['n'])->toBe(2);
    });

    it('returns null and logs a warning when the file is missing', function (): void {
        Log::spy();
        $exercise = programExercise();
        ExerciseDocument::query()->create([
            'exercise_id' => $exercise->id,
            'file_path' => 'exercises/test/missing.png',
            'file_name' => 'missing.png',
            'file_type' => 'png',
            'category' => 'image',
            'uploaded_by' => $exercise->user_id,
        ]);

        expect(app(IExerciseProgramMediaService::class)->mediaFor(programFresh($exercise)))->toBeNull();
        Log::shouldHaveReceived('warning')->atLeast()->once();
    });

    it('returns null when the bucket throws', function (): void {
        Log::spy();
        $exercise = programExercise();
        programImageDocument($exercise, programPng(), 'png');
        $fresh = programFresh($exercise);
        Cache::flush();

        Storage::shouldReceive('disk')->andThrow(new RuntimeException('r2 is down'));

        expect(app(IExerciseProgramMediaService::class)->mediaFor($fresh))->toBeNull();
        Log::shouldHaveReceived('warning')->atLeast()->once();
    });

    it('returns null without a warning when the exercise only has a pdf document', function (): void {
        Log::spy();
        $exercise = programExercise();
        ExerciseDocument::query()->create([
            'exercise_id' => $exercise->id,
            'file_path' => 'exercises/test/sheet.pdf',
            'file_name' => 'sheet.pdf',
            'file_type' => 'pdf',
            'category' => 'pdf',
            'uploaded_by' => $exercise->user_id,
        ]);

        expect(app(IExerciseProgramMediaService::class)->mediaFor(programFresh($exercise)))->toBeNull();
        Log::shouldNotHaveReceived('warning');
    });

    it('names the missing file when the row exists but its object is gone from the bucket', function (): void {
        Storage::fake('r2', ['throw' => true]);
        Log::spy();
        $exercise = programExercise(['name' => '3/4 Sit-Up']);
        $document = ExerciseDocument::query()->create([
            'exercise_id' => $exercise->id,
            'file_path' => 'exercises/library/1/gone.webp',
            'file_name' => '0001.webp',
            'file_type' => 'webp',
            'file_size' => 47260,
            'category' => 'image',
            'uploaded_by' => $exercise->user_id,
        ]);

        expect(app(IExerciseProgramMediaService::class)->mediaFor(programFresh($exercise)))->toBeNull();
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $message === 'Exercise program PDF: picture file is missing from storage.'
            && $context['document_id'] === $document->id
            && $context['file_path'] === 'exercises/library/1/gone.webp'
            && $context['reason'] === League\Flysystem\UnableToReadFile::class);
    });
});

describe('3/4 Sit-Up with one webp attachment', function (): void {
    it('embeds a strip of three frames in the PDF', function (): void {
        $library = public_path('data/exercises/images_animated_webp/0001.webp');
        $bytes = is_file($library) ? (string) file_get_contents($library) : programDeltaWebp();
        $context = programContext();
        $exercise = programExercise(['name' => '3/4 Sit-Up']);
        programImageDocument($exercise, $bytes, 'webp', 'exercises/library/'.$exercise->id.'/sit-up');
        programAssign($context['session'], $exercise, ['sets' => 3, 'reps' => 12]);

        [$document, $html] = programRender($context);

        expect(ExerciseDocument::query()->where('exercise_id', $exercise->id)->count())->toBe(1)
            ->and(programEmbeddedJpegs($html))->toHaveCount(3)
            ->and($html)->toContain('class="ep-strip"')
            ->toContain('>Start</div>')
            ->toContain('>End</div>')
            ->toContain('Play animation')
            ->and(str_starts_with($document->pdf->output(), '%PDF'))->toBeTrue();
    });
});

describe('ArabicTextShaper wrapping', function (): void {
    $sentence = 'استلقِ على ظهرك مع ثني الركبتين وإبقاء القدمين مسطحتين على الأرض بعرض الوركين ثم ارفع الحوض ببطء حتى يصبح الجسم في خط مستقيم من الكتفين إلى الركبتين.';

    /** Greedy wrap at spaces, the way ar-php does it, for the expected logical lines. */
    $wrap = static function (string $text, int $max): array {
        $lines = [];
        $line = '';

        foreach (explode(' ', $text) as $word) {
            $candidate = $line === '' ? $word : $line.' '.$word;

            if ($line !== '' && mb_strlen($candidate) > $max) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }

        return [...$lines, $line];
    };

    it('shapes and reorders each wrapped line on its own, in reading order', function () use ($sentence, $wrap): void {
        $expected = $wrap($sentence, 50);

        $wrapped = explode("\n", ArabicTextShaper::shape($sentence, 50));

        expect($expected)->toHaveCount(4)
            ->and($wrapped)->toHaveCount(4)
            ->and($wrapped)->toBe(array_map(static fn (string $line): string => ArabicTextShaper::shape($line), $expected));

        // The first printed line is the sentence start; unwrapped, one long reversed line comes out instead.
        $first = implode('', array_reverse(mb_str_split((string) Normalizer::normalize($wrapped[0], Normalizer::FORM_KC))));
        expect(str_starts_with($first, 'استلق'))->toBeTrue()
            ->and(substr_count(ArabicTextShaper::shape($sentence), "\n"))->toBe(0);
    });

    it('wraps a long mixed Arabic and English line the same way', function (): void {
        $mixed = 'قم بأداء 3 sets مع Resistance band لمدة ثلاث دقائق ثم كرر الحركة مع Foam roller لمدة دقيقة واحدة بعد ذلك';

        $lines = explode("\n", ArabicTextShaper::shape($mixed, 40));

        expect(count($lines))->toBeGreaterThan(1)
            ->and(implode(' ', $lines))->toContain('Resistance band')
            ->toContain('Foam roller');
    });

    it('keeps the default path identical to calling ar-php directly', function () use ($sentence): void {
        $before = html_entity_decode((new ArPHP\I18N\Arabic)->utf8Glyphs($sentence, 200, false, true), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        expect(ArabicTextShaper::shape($sentence))->toBe($before)
            ->and(ArabicTextShaper::shape($sentence, null))->toBe($before)
            ->and(ArabicTextShaper::render($sentence))->toBe('<span class="arabic-text">'.e($before).'</span>');
    });

    it('leaves Latin text exactly as it was, wrapped directive or not', function (): void {
        $latin = 'Keep your knee in line with the second toe & breathe <steadily>.';

        expect(ArabicTextShaper::shape($latin, 20))->toBe($latin)
            ->and(ArabicTextShaper::render($latin, 20))->toBe(ArabicTextShaper::render($latin));
    });

    it('keeps a word longer than the line limit whole instead of losing text', function (): void {
        $word = str_repeat('ب', 60);

        expect(ArabicTextShaper::shape($word.' '.$word, 30))->toBe(ArabicTextShaper::shape($word.' '.$word));
    });
});

describe('ExerciseVideoLink', function (): void {
    it('keeps an http or https link and trims it', function (): void {
        expect(ExerciseVideoLink::normalize('  https://www.youtube.com/watch?v=abc123 '))->toBe('https://www.youtube.com/watch?v=abc123')
            ->and(ExerciseVideoLink::normalize('http://example.com/a'))->toBe('http://example.com/a');
    });

    it('ignores empty values, other schemes, missing hosts and very long links', function (): void {
        expect(ExerciseVideoLink::normalize(null))->toBeNull()
            ->and(ExerciseVideoLink::normalize('  '))->toBeNull()
            ->and(ExerciseVideoLink::normalize('javascript:alert(1)'))->toBeNull()
            ->and(ExerciseVideoLink::normalize('not a link'))->toBeNull()
            ->and(ExerciseVideoLink::normalize('https://'))->toBeNull()
            ->and(ExerciseVideoLink::normalize('https://example.com/'.str_repeat('a', 500)))->toBeNull();
    });
});

describe('ExportExerciseProgramAction', function (): void {
    it('prints the dose, steps, note, equipment, image, play and video buttons for a fully filled row', function (): void {
        $context = programContext();
        $exercise = programExercise([
            'name' => 'Bridge hold',
            'desc' => 'A glute strengthening move.',
            'instructions' => "Lie on your back.\n\n2. Lift your hips.\n- Hold for a moment.",
            'body_area' => 'Lower back',
            'target_munscle' => 'gluteus_medius',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => 'resistance_band',
            'video_url' => 'https://www.youtube.com/watch?v=abc123',
        ]);
        programImageDocument($exercise, programPng(), 'png');
        programAssign($context['session'], $exercise, [
            'sets' => 3,
            'reps' => 12,
            'weight' => 2.5,
            'duration_seconds' => 95,
            'notes' => 'Slow tempo',
        ]);

        $html = programHtml($context);

        expect(programText($html))->toContain('Prepared for Rana Saleh · Jul 20, 2026')
            ->toContain('Questions? Contact Maya Haddad · +961 71 555 555')
            ->toContain('Equipment: Resistance band');

        expect($html)->toContain('Your home exercise program')
            ->toContain('Jul 20, 2026')
            ->toContain('Maya Haddad')
            ->toContain('Haddad Physio Clinic')
            ->toContain('Hamra Street, Beirut')
            ->toContain('+961 71 555 555')
            ->toContain('How to use this program')
            ->toContain('Do the exercises in order and follow your dose.')
            ->toContain('Tap Play animation to see the movement and save it to your phone.')
            ->toContain('If pain gets worse, stop and call us.')
            ->not->toContain('Do these exercises as your therapist showed you.')
            ->toContain('Bridge hold')
            ->toContain('>3 sets of 12 reps · hold 1 min 35 sec · 2.5 kg</div>')
            ->not->toContain('Your dose')
            ->not->toContain('Also works')
            ->toContain('How to do it')
            ->toContain('A glute strengthening move.')
            ->toContain('Note from your therapist')
            ->toContain('Slow tempo')
            ->toContain('data:image/jpeg;base64,')
            ->toContain('<a class="ep-button" href="https://www.youtube.com/watch?v=abc123">Watch how to do it</a>')
            ->toMatch('#<a class="ep-button" href="http[^"]+/e/[a-f0-9]{64}">Play animation</a>#')
            ->not->toContain('View in TheraLink')
            ->not->toContain('Case')
            ->not->toContain('Left knee rehab')
            ->not->toContain('Target muscle')
            ->not->toContain('Difficulty')
            ->not->toContain('Body area')
            ->not->toContain('Lower back')
            ->not->toContain('gluteus')
            ->not->toContain('beginner');

        // Steps are numbered by the card; typed numbers and bullets are dropped, empty lines ignored.
        expect(substr_count($html, 'class="ep-step"'))->toBe(3)
            ->and($html)->toContain('>1.</div>')
            ->toContain('>3.</div>')
            ->toContain('Lie on your back.')
            ->toContain('Lift your hips.')
            ->toContain('Hold for a moment.')
            ->not->toContain('2. Lift');
    });

    it('prints the dose as plain sentences with only the parts that exist', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise(['name' => 'Reps only']), ['reps' => 8]);
        programAssign($context['session'], programExercise(['name' => 'Held']), ['duration_seconds' => 30, 'weight' => 0]);
        programAssign($context['session'], programExercise(['name' => 'One set']), ['sets' => 1, 'reps' => 1, 'weight' => 5]);
        programAssign($context['session'], programExercise(['name' => 'Three rounds']), ['sets' => 3, 'duration_seconds' => 60]);
        programAssign($context['session'], programExercise(['name' => 'Nothing', 'instructions' => 'Walk.']));

        $html = Str::after(programHtml($context), '<body>');

        expect(substr_count($html, 'class="ep-dose-line"'))->toBe(4)
            ->and($html)->toContain('>8 reps</div>')
            ->toContain('>Hold 30 sec</div>')
            ->toContain('>1 set of 1 rep · 5 kg</div>')
            ->toContain('>3 sets · hold 1 min</div>')
            ->not->toContain('class="ep-dose"')
            ->not->toContain('ep-dose-value')
            ->not->toContain('Sets')
            ->not->toContain('Weight');
    });

    it('prints only name and number for an all-empty row, with no dashes', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise(['name' => 'Plain walk']));

        $html = Str::after(programHtml($context), '<body>');

        expect($html)->toContain('Plain walk')
            ->toContain('<span class="ep-number">1.</span>')
            ->toContain('<div class="ep-empty">Your therapist will show you how to do this one.</div>')
            ->not->toContain('ep-dose-line')
            ->not->toContain('Your dose')
            ->not->toContain('How to do it')
            ->not->toContain('ep-note')
            ->not->toContain('Equipment')
            ->not->toContain('class="ep-button"')
            ->not->toContain('class="ep-media"')
            ->not->toContain('Play animation</a>')
            ->not->toContain('—')
            ->not->toContain('–');
    });

    it('prints the empty line only when the card has no media, dose, steps, description or note', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise(['name' => 'Dose only']), ['reps' => 5]);
        programAssign($context['session'], programExercise(['name' => 'Steps only', 'instructions' => 'Stand tall.']));
        programAssign($context['session'], programExercise(['name' => 'Note only']), ['notes' => 'Easy pace']);
        programAssign($context['session'], programExercise(['name' => 'Bare']));

        expect(substr_count(programHtml($context), 'Your therapist will show you how to do this one.'))->toBe(1);
    });

    it('draws no image box for an exercise with no image or only a pdf document', function (): void {
        $context = programContext();
        $withPdf = programExercise(['name' => 'Pdf only']);
        ExerciseDocument::query()->create([
            'exercise_id' => $withPdf->id,
            'file_path' => 'exercises/test/sheet.pdf',
            'file_name' => 'sheet.pdf',
            'file_type' => 'pdf',
            'category' => 'pdf',
            'uploaded_by' => $withPdf->user_id,
        ]);
        programAssign($context['session'], $withPdf, ['instructions' => null, 'sets' => 2]);
        programAssign($context['session'], programExercise(['name' => 'No document']));

        $html = Str::after(programHtml($context), '<body>');

        expect($html)->not->toContain('class="ep-media"')
            ->not->toContain('data:image/jpeg');
    });

    it('embeds a static image once, at most 150 pt (200 px) wide and never larger than its source', function (): void {
        $context = programContext();
        $exercise = programExercise(['name' => 'With picture']);
        programImageDocument($exercise, programPng(300, 150), 'png');
        programAssign($context['session'], $exercise);

        $html = programHtml($context);

        expect(count(programEmbeddedJpegs($html)))->toBe(1)
            ->and($html)->toContain('class="ep-media"')
            ->toContain('width="200" height="100"')
            ->not->toContain('class="ep-strip"')
            ->not->toContain('>Start<')
            ->not->toContain('ep-image')
            ->not->toContain('min-height');
    });

    it('puts media left of the name and dose in one top row, and buttons last', function (): void {
        $context = programContext();
        $withMedia = programExercise(['name' => 'With media', 'equipment_needed' => 'band', 'video_url' => 'https://youtu.be/abc']);
        programImageDocument($withMedia, programDeltaWebp(), 'webp');
        programAssign($context['session'], $withMedia, ['sets' => 3, 'notes' => 'Slow']);
        programAssign($context['session'], programExercise(['name' => 'No media']), ['reps' => 8]);

        $html = Str::after(programHtml($context), '<body>');
        $firstCard = Str::before(Str::after($html, 'With media'), 'No media');

        expect(substr_count($html, 'class="ep-top"'))->toBe(2)
            ->and(substr_count($html, 'class="ep-top-media"'))->toBe(1)
            ->and($html)->toContain('<a class="ep-button" href="https://youtu.be/abc">Watch how to do it</a>')
            ->not->toContain('ep-badge')
            ->not->toContain('ep-wide')
            ->not->toContain('position: absolute')
            // Equipment, then the note, then the buttons.
            ->and(strpos($firstCard, 'Equipment'))->toBeLessThan(strpos($firstCard, 'Note from your therapist'))
            ->and(strpos($firstCard, 'Note from your therapist'))->toBeLessThan(strpos($firstCard, 'Play animation</a>'))
            ->and(strpos($firstCard, 'Play animation</a>'))->toBeLessThan(strpos($firstCard, 'Watch how to do it</a>'));
    });

    it('caps a tall static image at about 150 pt (200 px) high', function (): void {
        $context = programContext();
        $exercise = programExercise(['name' => 'Tall picture']);
        programImageDocument($exercise, programPng(600, 800), 'png');
        programAssign($context['session'], $exercise);

        expect(programHtml($context))->toContain('width="150" height="200"');
    });

    it('embeds three composited frames labelled Start, Middle and End for an animated webp', function (): void {
        $context = programContext();
        $exercise = programExercise(['name' => 'Animated']);
        programImageDocument($exercise, programDeltaWebp(), 'webp');
        programAssign($context['session'], $exercise);

        $html = programHtml($context);
        $frames = programEmbeddedJpegs($html);

        expect($frames)->toHaveCount(3)
            ->and($html)->toContain('class="ep-strip"')
            ->toContain('>Start</div>')
            ->toContain('>Middle</div>')
            ->toContain('>End</div>')
            ->and(getimagesizefromstring($frames[2])[0])->toBe(100)
            ->and(programPixel($frames[2], 20, 20))->toBe('green')
            ->and(programPixel($frames[2], 70, 70))->toBe('blue');
    });

    it('shows only the button for an exercise with a video link and no media', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise(['name' => 'Video only', 'video_url' => 'https://youtu.be/lfguSp3of6w']));

        $html = programHtml($context);

        expect($html)->toContain('<a class="ep-button" href="https://youtu.be/lfguSp3of6w">Watch how to do it</a>')
            ->not->toContain('Play animation</a>')
            ->not->toContain('class="ep-media"')
            ->not->toContain('data:image/jpeg')
            ->and(programText($html))->not->toContain('youtu.be');
    });

    it('prints no button for a missing or unsafe video value', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise(['name' => 'Unsafe', 'video_url' => 'javascript:alert(1)']));
        programAssign($context['session'], programExercise(['name' => 'None', 'video_url' => null]));

        expect(Str::after(programHtml($context), '<body>'))->not->toContain('class="ep-button"')
            ->not->toContain('javascript:');
    });

    it('leaves out the QR code completely', function (): void {
        $context = programContext();
        $exercise = programExercise(['name' => 'Linked', 'video_url' => 'https://www.youtube.com/watch?v=abc123']);
        programImageDocument($exercise, programPng(), 'png');
        programAssign($context['session'], $exercise, ['sets' => 3]);

        [$document, $html] = programRender($context);

        expect($html)->not->toContain('Scan to watch')
            ->not->toContain('ep-qr')
            ->and(class_exists('App\\Domains\\Exercises\\Support\\ExerciseVideoQr'))->toBeFalse()
            ->and(str_starts_with($document->pdf->output(), '%PDF'))->toBeTrue();
    });

    it('still produces a PDF, without media, when frame extraction returns nothing', function (): void {
        Log::spy();
        Cache::flush();
        $this->app->bind(IExerciseFrameExtractor::class, fn () => new class implements IExerciseFrameExtractor
        {
            public function extract(string $bytes): ?array
            {
                return null;
            }
        });
        $context = programContext();
        $exercise = programExercise(['name' => 'Broken media', 'video_url' => 'https://youtu.be/lfguSp3of6w']);
        programImageDocument($exercise, programDeltaWebp(), 'webp');
        programAssign($context['session'], $exercise, ['sets' => 3]);

        [$document, $html] = programRender($context);

        expect(str_starts_with($document->pdf->output(), '%PDF'))->toBeTrue()
            ->and($html)->not->toContain('data:image/jpeg')
            ->not->toContain('class="ep-media"')
            ->toContain('Watch how to do it')
            ->toContain('Broken media');
        Log::shouldHaveReceived('warning')->atLeast()->once();
    });

    it('still produces a PDF when the extractor throws', function (): void {
        Cache::flush();
        $this->app->bind(IExerciseFrameExtractor::class, fn () => new class implements IExerciseFrameExtractor
        {
            public function extract(string $bytes): ?array
            {
                throw new RuntimeException('decoder blew up');
            }
        });
        $context = programContext();
        $exercise = programExercise(['name' => 'Throwing media']);
        programImageDocument($exercise, programPng(), 'png');
        programAssign($context['session'], $exercise);

        [$document, $html] = programRender($context);

        expect(str_starts_with($document->pdf->output(), '%PDF'))->toBeTrue()
            ->and($html)->toContain('Throwing media')
            ->not->toContain('data:image/jpeg');
    });

    it('prints how often and which side, only the parts that are set', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise(['name' => 'Full']), ['sets' => 2, 'times_per_day' => 2, 'days_per_week' => 5, 'side' => 'each_side']);
        programAssign($context['session'], programExercise(['name' => 'Daily']), ['times_per_day' => 1]);
        programAssign($context['session'], programExercise(['name' => 'Side only']), ['side' => 'left']);
        programAssign($context['session'], programExercise(['name' => 'Week only']), ['days_per_week' => 3]);

        $html = Str::after(programHtml($context), '<body>');

        expect($html)->toContain('>2 sets</div>')
            ->toContain('>2 times a day, 5 days a week · each side</div>')
            ->toContain('>1 time a day</div>')
            ->toContain('>Left side</div>')
            ->toContain('>3 days a week</div>')
            ->and(substr_count($html, 'class="ep-dose-line"'))->toBe(5);
    });

    it('keeps a short card whole and lets a card taller than a page start fresh and break', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise(['name' => 'Short', 'instructions' => 'One step.']));
        programAssign($context['session'], programExercise([
            'name' => 'Very long',
            'instructions' => implode("\n", array_fill(0, 40, 'Keep the knee in line with the second toe and breathe steadily while you move.')),
        ]));

        $html = Str::after(programHtml($context), '<body>');

        expect($html)->toContain('class="ep-card ep-card--keep"')
            ->and($html)->toContain('class="ep-card ep-card--long"');
    });

    it('never paints text below 9pt and keeps body text at 11pt', function (): void {
        $context = programContext();
        $exercise = programExercise(['name' => 'Size check', 'desc' => 'Body text.', 'instructions' => 'A step.', 'equipment_needed' => 'band', 'video_url' => 'https://youtu.be/abc']);
        programAssign($context['session'], $exercise, ['sets' => 3, 'times_per_day' => 2, 'notes' => 'A note']);
        $html = programHtml($context);

        RecordingCpdf::$sizes = [];
        $recorder = new Dompdf\Dompdf(array_merge((array) config('dompdf.options'), ['pdf_backend' => RecordingCpdf::class]));
        $recorder->loadHtml($html);
        $recorder->setPaper('A4', 'portrait');
        $recorder->render();

        expect(RecordingCpdf::$sizes)->not->toBeEmpty()
            ->and(min(RecordingCpdf::$sizes))->toBeGreaterThanOrEqual(9.0)
            ->and($html)->toContain('body { font-family: \'Inter\', \'DejaVu Sans\', sans-serif; font-size: 11pt;');
    });

    it('humanizes underscores in equipment', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise(['name' => 'Band row', 'equipment_needed' => 'foam_roller']));

        expect(programText(programHtml($context)))->toContain('Equipment: Foam roller');
    });

    it('runs to more than one page for a long program', function (): void {
        $context = programContext();
        $longText = implode("\n", array_fill(0, 12, 'Keep the knee in line with the second toe and breathe steadily.'));

        foreach (range(1, 14) as $index) {
            programAssign($context['session'], programExercise([
                'name' => 'Long exercise '.$index,
                'instructions' => $longText,
            ]), ['sets' => 3, 'reps' => 10]);
        }

        $document = app(ExportExerciseProgramAction::class)->execute(
            (int) $context['therapist']->id,
            (int) $context['patient']->id,
            (int) $context['case']->id,
            (int) $context['session']->id,
        );
        $bytes = $document->pdf->output();

        expect(str_starts_with($bytes, '%PDF'))->toBeTrue()
            ->and((int) preg_match_all('/\/Type\s*\/Page(?![s\w])/', $bytes))->toBeGreaterThan(1);
    });

    it('names the file after the file number and never the patient', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise());

        $document = app(ExportExerciseProgramAction::class)->execute(
            (int) $context['therapist']->id,
            (int) $context['patient']->id,
            (int) $context['case']->id,
            (int) $context['session']->id,
        );

        expect($document->fileName)->toMatch('/^exercise-program-'.preg_quote((string) $context['patient']->file_no, '/').'-\d{4}-\d{2}-\d{2}\.pdf$/')
            ->and(strtolower($document->fileName))->not->toContain('rana');
    });

    it('refuses more than 60 exercises with a clear error', function (): void {
        $context = programContext();

        foreach (range(1, 61) as $index) {
            programAssign($context['session'], programExercise(['name' => 'Bulk '.$index]));
        }

        expect(fn () => programHtml($context))->toThrow(
            ExerciseProgramTooLargeException::class,
            'This session has 61 exercises. The PDF can hold up to 60.',
        );
    });

    it('accepts exactly 60 exercises', function (): void {
        $context = programContext();

        foreach (range(1, 60) as $index) {
            programAssign($context['session'], programExercise(['name' => 'Bulk '.$index]));
        }

        expect(programHtml($context))->toContain('Bulk 60');
    });

    it('does not count an assignment whose exercise row is missing toward the cap', function (): void {
        $context = programContext();

        foreach (range(1, 60) as $index) {
            programAssign($context['session'], programExercise(['name' => 'Existing '.$index]));
        }

        DB::statement('ALTER TABLE session_exercise DROP CONSTRAINT session_exercise_exercise_id_foreign');
        DB::table('session_exercise')->insert([
            'session_id' => $context['session']->id,
            'exercise_id' => 999999999,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        expect(programHtml($context))->toContain('Existing 60');
    });

    it('never renders session, treatment or progression notes', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise(['name' => 'Bridge hold']));

        $html = programHtml($context);

        expect($html)->not->toContain('SECRET SESSION NOTE')
            ->not->toContain('SECRET TREATMENT NOTE')
            ->not->toContain('SECRET FEEDBACK')
            ->not->toContain('SECRET PROGRESSION');
    });

    it('writes the audit entry with patient, case and session', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise());

        programHtml($context);

        $entry = AuditLog::query()->where('action', 'physio.exercise_program_downloaded')->sole();

        expect((int) $entry->user_id)->toBe((int) $context['therapist']->id)
            ->and($entry->new_values['patient_id'])->toBe((int) $context['patient']->id)
            ->and($entry->new_values['case_id'])->toBe((int) $context['case']->id)
            ->and($entry->new_values['session_id'])->toBe((int) $context['session']->id)
            ->and($entry->new_values['exercise_count'])->toBe(1);
    });
});

describe('frequency and side on session exercises', function (): void {
    it('adds three nullable columns and leaves existing rows empty', function (): void {
        expect(Schema::hasColumns('session_exercise', ['times_per_day', 'days_per_week', 'side']))->toBeTrue();

        $context = programContext();
        $row = programAssign($context['session'], programExercise());
        $row = $row->fresh();

        expect($row->times_per_day)->toBeNull()
            ->and($row->days_per_week)->toBeNull()
            ->and($row->side)->toBeNull();
    });

    it('stores and casts the side as an enum', function (): void {
        $context = programContext();
        $row = programAssign($context['session'], programExercise(), ['times_per_day' => 3, 'days_per_week' => 7, 'side' => 'each_side'])->fresh();

        expect($row->side)->toBe(ExerciseSide::EachSide)
            ->and($row->times_per_day)->toBe(3)
            ->and($row->days_per_week)->toBe(7)
            ->and($row->frequencyParts())->toBe(['3 times a day, 7 days a week', 'Each side']);
    });

    it('validates times per day 1 to 10, days per week 1 to 7 and a known side', function (): void {
        $rules = SessionFormRules::exerciseFormRules('exerciseForm');
        $base = ['exerciseForm_exercise_id' => programExercise()->id];
        $passes = fn (array $data): bool => Validator::make($base + $data, $rules)->passes();

        expect($passes(['exerciseForm_times_per_day' => 1, 'exerciseForm_days_per_week' => 7, 'exerciseForm_side' => 'both']))->toBeTrue()
            ->and($passes(['exerciseForm_times_per_day' => 10]))->toBeTrue()
            ->and($passes([]))->toBeTrue()
            ->and($passes(['exerciseForm_times_per_day' => 0]))->toBeFalse()
            ->and($passes(['exerciseForm_times_per_day' => 11]))->toBeFalse()
            ->and($passes(['exerciseForm_days_per_week' => 0]))->toBeFalse()
            ->and($passes(['exerciseForm_days_per_week' => 8]))->toBeFalse()
            ->and($passes(['exerciseForm_side' => 'diagonal']))->toBeFalse();
    });

    it('rejects out-of-range values in the service too', function (): void {
        $context = programContext();
        $exercise = programExercise();
        $make = fn (array $extra): AddExerciseToSessionData => new AddExerciseToSessionData(...array_merge([
            'sessionId' => (int) $context['session']->id,
            'exerciseId' => (int) $exercise->id,
            'sets' => null,
            'reps' => null,
            'weight' => null,
            'durationSeconds' => null,
            'equipment' => null,
            'notes' => null,
        ], $extra));

        expect(fn () => app(SessionExerciseService::class)->add($make(['timesPerDay' => 11])))->toThrow(InvalidSessionExerciseException::class)
            ->and(fn () => app(SessionExerciseService::class)->add($make(['daysPerWeek' => 8])))->toThrow(InvalidSessionExerciseException::class)
            ->and(fn () => app(SessionExerciseService::class)->add($make(['side' => 'diagonal'])))->toThrow(InvalidSessionExerciseException::class);

        $saved = app(SessionExerciseService::class)->add($make(['timesPerDay' => 2, 'daysPerWeek' => 5, 'side' => 'both']));

        expect($saved->fresh()->side)->toBe(ExerciseSide::Both);
    });

    it('counts frequency and side as a dose for the confirm modal', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise(), ['times_per_day' => 2]);
        programAssign($context['session'], programExercise(), ['side' => 'left']);
        programAssign($context['session'], programExercise());

        expect(ExportExerciseProgramAction::hasDose(SessionExercise::query()->where('times_per_day', 2)->sole()))->toBeTrue()
            ->and(ExportExerciseProgramAction::hasDose(SessionExercise::query()->where('side', 'left')->sole()))->toBeTrue()
            ->and(ExportExerciseProgramAction::hasDose(SessionExercise::query()->whereNull('side')->whereNull('times_per_day')->sole()))->toBeFalse();
    });
});

describe('authorization', function (): void {
    it('returns 403 for another therapist, a session outside the case and a case outside the patient', function (): void {
        $context = programContext();
        $other = programContext();

        $run = function (int $therapist, int $patient, int $case, int $session): ?int {
            try {
                app(ExportExerciseProgramAction::class)->execute($therapist, $patient, $case, $session);
            } catch (HttpException $exception) {
                return $exception->getStatusCode();
            }

            return null;
        };

        $ids = [
            'patient' => (int) $context['patient']->id,
            'case' => (int) $context['case']->id,
            'session' => (int) $context['session']->id,
        ];

        // Another therapist's patient.
        expect($run((int) $other['therapist']->id, $ids['patient'], $ids['case'], $ids['session']))->toBe(403);

        // Own patient, but a session that belongs to a different case.
        $strayCase = Injury::factory()->create([
            'user_id' => $context['patient']->user_id,
            'therapist_id' => $context['therapist']->id,
        ]);
        $straySession = WorkoutSession::factory()->create([
            'injury_id' => $strayCase->id,
            'therapist_id' => $context['therapist']->id,
        ]);
        expect($run((int) $context['therapist']->id, $ids['patient'], $ids['case'], (int) $straySession->id))->toBe(403);

        // Own patient, but a case that belongs to another patient.
        expect($run((int) $context['therapist']->id, $ids['patient'], (int) $other['case']->id, (int) $other['session']->id))->toBe(403);

        expect(AuditLog::query()->where('action', 'physio.exercise_program_downloaded')->count())->toBe(0);
    });
});

describe('session panel', function (): void {
    function programPanel(array $context): Testable
    {
        test()->actingAs($context['therapist']);

        return Livewire::test(CaseSessionPanel::class, [
            'patientId' => (int) $context['patient']->id,
            'caseId' => (int) $context['case']->id,
            'sessionId' => (int) $context['session']->id,
        ]);
    }

    it('shows Download PDF only when the session has exercises and queues the export', function (): void {
        Queue::fake();

        $context = programContext();

        programPanel($context)->assertDontSee('Download PDF');

        programAssign($context['session'], programExercise(['name' => 'Bridge hold']));

        programPanel($context)
            ->assertSee('Download PDF')
            ->call('downloadExerciseProgram')
            ->assertNotified();

        expect(\App\Domains\Exports\Models\PhysioExportRequest::query()
            ->where('export_type', \App\Domains\Exports\Enums\PhysioExportType::ExerciseProgramPdf)
            ->exists())->toBeTrue();
    });

    it('keeps Download PDF on a closed case while hiding Create and Add', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise());
        $context['case']->forceFill(['status' => 'closed', 'end_date' => now()])->save();

        programPanel($context)
            ->assertSee('Download PDF')
            ->assertDontSee('Create exercise');
    });

    it('asks before downloading when an exercise has no dose', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise(['name' => 'Has dose']), ['sets' => 3]);
        programAssign($context['session'], programExercise(['name' => 'No dose']));

        programPanel($context)
            ->assertSee('1 exercise has no dose.')
            ->assertSee('A dose is sets, reps, weight, hold time, how often or side.')
            ->assertSee('Your patient will only see the name and instructions for those. Download anyway?')
            ->assertSee('Download anyway')
            ->assertSee('open-exercise-program-confirm', false);
    });

    it('counts every exercise without a dose in the warning', function (): void {
        $context = programContext();
        programAssign($context['session'], programExercise());
        programAssign($context['session'], programExercise(), ['weight' => 0, 'duration_seconds' => 0]);
        programAssign($context['session'], programExercise(), ['duration_seconds' => 45]);

        programPanel($context)->assertSee('2 exercises have no dose.');
    });

    it('queues directly when every exercise has a dose', function (): void {
        Queue::fake();

        $context = programContext();
        programAssign($context['session'], programExercise(), ['sets' => 3]);
        programAssign($context['session'], programExercise(), ['duration_seconds' => 45]);

        programPanel($context)
            ->assertDontSee('no dose')
            ->assertDontSee('open-exercise-program-confirm', false)
            ->assertSeeHtml('wire:click="downloadExerciseProgram"')
            ->call('downloadExerciseProgram')
            ->assertNotified();
    });

    it('shows an error instead of a broken file above 60 exercises', function (): void {
        $context = programContext();

        foreach (range(1, 61) as $index) {
            programAssign($context['session'], programExercise(['name' => 'Bulk '.$index]));
        }

        programPanel($context)
            ->call('downloadExerciseProgram')
            ->assertNoFileDownloaded();
    });
});

describe('Arabic spike (writes a file for review, asserts only that it renders)', function (): void {
    it('renders Arabic fixtures and records line order and shaping', function (): void {
        $context = programContext();
        $context['patient']->user->forceFill(['first_name' => 'علي', 'last_name' => 'حداد'])->save();

        $paragraph = [
            'استلقِ على ظهرك مع ثني الركبتين وإبقاء القدمين مسطحتين على الأرض بعرض الوركين ثم ارفع الحوض ببطء حتى يصبح الجسم في خط مستقيم من الكتفين إلى الركبتين.',
            'ثبّت الوضعية لمدة ثلاث ثوانٍ مع شد عضلات الأرداف ثم انزل ببطء إلى الوضع الابتدائي وتنفس بانتظام طوال التمرين ولا تقوس أسفل الظهر.',
            'كرر الحركة عشر مرات ثم ارتح لمدة دقيقة قبل المجموعة التالية.',
            'قم بأداء 3 sets مع Resistance band لمدة ثلاث دقائق',
        ];
        // One very long logical line (about twice the content width) so wrapping is actually exercised.
        $paragraph[] = $paragraph[0].' '.$paragraph[1];
        $exercise = programExercise([
            'name' => 'تمرين الجسر',
            'desc' => 'تمرين لتقوية عضلات الأرداف',
            'instructions' => implode("\n", $paragraph),
        ]);
        programAssign($context['session'], $exercise, ['sets' => 3, 'reps' => 12, 'notes' => 'ببطء']);

        // A card with an image and a QR code is the narrowest text column (about 54 characters).
        $narrow = programExercise([
            'name' => 'تمرين الجسر الثاني',
            'desc' => $paragraph[1],
            'instructions' => $paragraph[0]."\n".'قم بأداء 3 sets مع Resistance band لمدة ثلاث دقائق ثم كرر الحركة مع Foam roller لمدة دقيقة واحدة بعد ذلك مباشرة',
            'video_url' => 'https://youtu.be/lfguSp3of6w',
        ]);
        programImageDocument($narrow, programPng(900, 700), 'png', 'exercises/spike/narrow');
        programAssign($context['session'], $narrow, ['sets' => 2, 'reps' => 10, 'notes' => $paragraph[2]]);

        [$document, $rawHtml] = programRender($context);
        $html = $rawHtml;

        $dir = storage_path('app/tmp');
        is_dir($dir) || mkdir($dir, 0775, true);

        // Same HTML and options, but on a canvas that records every painted text run.
        $source = implode("\n", $paragraph);
        $analysis = [];
        $record = function (string $markup, string $file) use ($dir, $source, &$analysis): void {
            RecordingCpdf::$texts = [];
            $recorder = new Dompdf\Dompdf(array_merge((array) config('dompdf.options'), ['pdf_backend' => RecordingCpdf::class]));
            $recorder->loadHtml($markup);
            $recorder->setPaper('A4', 'portrait');
            $recorder->render();
            file_put_contents($dir.'/'.$file, implode("\n", array_map(
                static fn (array $row): string => sprintf('y=%06.1f x=%06.1f w=%06.1f | %s', $row[0], $row[1], $row[3], $row[2]),
                RecordingCpdf::$texts,
            ))."\n");

            // Undo shaping (NFKC) and the visual reversal, then find where each painted line sits in the logical source.
            foreach (RecordingCpdf::$texts as $row) {
                if (preg_match('/\p{Arabic}/u', $row[2]) !== 1 || mb_strlen($row[2]) < 25) {
                    continue;
                }
                $logical = implode('', array_reverse(mb_str_split((string) \Normalizer::normalize($row[2], \Normalizer::FORM_KC))));
                $analysis[$file][] = sprintf('y=%06.1f  logical offset in source=%s  (%d chars)', $row[0], var_export(mb_strpos($source, mb_substr($logical, 4, 9)), true), mb_strlen($logical));
            }
        };

        $record($rawHtml, 'exercise-program-arabic-spike-layout.txt');
        // Variant: let the Arabic spans wrap like ordinary block text, to see what wrapping does to line order.
        $record(str_replace('</head>', '<style>.arabic-text{display:block;white-space:normal;}</style></head>', $rawHtml), 'exercise-program-arabic-spike-layout-wrapping.txt');

        file_put_contents($dir.'/exercise-program-arabic-spike-order.txt', json_encode($analysis, JSON_PRETTY_PRINT));

        $bytes = $document->pdf->output();
        file_put_contents($dir.'/exercise-program-arabic-spike.pdf', $bytes);

        expect(str_starts_with($bytes, '%PDF'))->toBeTrue()
            ->and((int) preg_match('/[\x{FE70}-\x{FEFF}]/u', $html))->toBe(1);
    });
});

describe('Review samples (write files to storage/app/tmp, assert only that they render)', function (): void {
    /** Library animation by source id, or a generated one when the library folder is not on this machine. */
    $library = static function (int $sourceId): string {
        $path = public_path(sprintf('data/exercises/images_animated_webp/%04d.webp', $sourceId));

        return is_file($path) ? (string) file_get_contents($path) : programDeltaWebp();
    };

    $save = static function (string $name, string $bytes): void {
        $dir = storage_path('app/tmp');
        is_dir($dir) || mkdir($dir, 0775, true);
        file_put_contents($dir.'/'.$name, $bytes);
    };

    it('renders a P-0015 stand-in (3/4 Sit-Up from the library) and saves its GIF download', function () use ($library, $save): void {
        Storage::fake('local');
        $context = programContext();
        $exercise = programExercise([
            'name' => '3/4 Sit-Up',
            'instructions' => "Lie flat on your back with your knees bent and feet flat on the ground.\nPlace your hands behind your head with your elbows pointing outwards.\nEngaging your abs, slowly lift your upper body off the ground, curling forward until your torso is at a 45 degree angle.\nPause for a moment at the top, then slowly lower your upper body back down to the starting position.\nRepeat for the desired number of reps.",
            'equipment_needed' => 'body weight',
        ]);
        programImageDocument($exercise, $library(1), 'webp', 'exercises/library/'.$exercise->id.'/sit-up');
        $row = programAssign($context['session'], $exercise, ['sets' => 3, 'reps' => 12, 'times_per_day' => 1, 'days_per_week' => 5, 'notes' => 'Keep your chin off your chest.']);

        [$document] = programRender($context);
        $bytes = $document->pdf->output();
        $save('exercise-program-p0015-standin.pdf', $bytes);

        $gif = $this->get('/e/'.$row->fresh()->share_token.'/download')->streamedContent();
        $save('3-4-sit-up.gif', $gif);

        expect(str_starts_with($bytes, '%PDF'))->toBeTrue()
            ->and(substr($gif, 0, 6))->toBe('GIF89a');
    });

    it('renders a six exercise sample with library animations, a still, video, Arabic and an empty card', function () use ($library, $save): void {
        $context = programContext();

        $rows = [
            ['3/4 Sit-Up', null, "Lie on your back with knees bent.\nCurl up until your torso is at about 45 degrees.\nLower slowly.", 'body_weight', null, ['sets' => 3, 'reps' => 12, 'duration_seconds' => 60, 'weight' => 5, 'times_per_day' => 2, 'days_per_week' => 5, 'side' => 'both'], 1],
            ['Barbell Lunge', 'Leg strength and balance.', "Stand tall with the bar across your upper back.\nStep forward and lower the back knee toward the floor.\nPush back to the start.\nSwitch legs.", 'barbell', 'https://youtu.be/lfguSp3of6w', ['sets' => 3, 'reps' => 10, 'side' => 'each_side', 'notes' => 'Keep the front knee over the ankle. Stop if the knee hurts.'], 54],
            ['Ankle Circles', null, "Sit with one leg lifted.\nDraw slow circles with your foot.\nChange direction halfway.", null, null, ['reps' => 10, 'times_per_day' => 3], 1368],
            ['All Fours Quad Stretch', null, "Start on hands and knees.\nReach back and hold one foot.\nHold the stretch, then switch.", 'Mat', null, ['duration_seconds' => 30, 'side' => 'each_side'], 1512],
            ['تمرين الجسر', null, "استلقِ على ظهرك مع ثني الركبتين.\nارفع الوركين ببطء ثم أنزلهما.", null, null, ['sets' => 2, 'reps' => 15, 'notes' => 'حافظ على استقامة الظهر.'], 'still'],
            ['Seated March', null, null, null, null, [], null],
        ];

        foreach ($rows as [$name, $desc, $instructions, $equipment, $video, $dose, $media]) {
            $exercise = programExercise(['name' => $name, 'desc' => $desc, 'instructions' => $instructions, 'equipment_needed' => $equipment, 'video_url' => $video]);

            if ($media === 'still') {
                programImageDocument($exercise, programPng(900, 700), 'jpg', 'exercises/sample/'.$exercise->id);
            } elseif (is_int($media)) {
                programImageDocument($exercise, $library($media), 'webp', 'exercises/library/'.$exercise->id.'/sample');
            }

            programAssign($context['session'], $exercise, $dose);
        }

        [$document] = programRender($context);
        $bytes = $document->pdf->output();
        $save('exercise-program-sample-6.pdf', $bytes);

        expect(str_starts_with($bytes, '%PDF'))->toBeTrue();
    });
});
