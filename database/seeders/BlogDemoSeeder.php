<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogContentRenderer;
use App\Domains\Blog\Services\BlogImageService;
use App\Domains\Blog\Services\BlogPostService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Intervention\Image\Typography\Font;
use RuntimeException;

final class BlogDemoSeeder extends Seeder
{
    public const string CATEGORY_MARKER = 'Local blog demo category.';

    /** @var array<string,array{name:string,color:string}> */
    private const array CATEGORIES = [
        'practice-management' => ['name' => 'Practice Management', 'color' => '#1A6B9E'],
        'no-shows-and-reminders' => ['name' => 'No-Shows and Reminders', 'color' => '#287FAF'],
        'clinical-documentation' => ['name' => 'Clinical Documentation', 'color' => '#356A78'],
        'home-exercise-programs' => ['name' => 'Home Exercise Programs', 'color' => '#4CAF93'],
        'running-a-clinic-in-lebanon' => ['name' => 'Running a Clinic in Lebanon', 'color' => '#398D79'],
        'announcements' => ['name' => 'Announcements', 'color' => '#1F2A37'],
    ];

    /** @return array<string,array{name:string,color:string}> */
    public static function categoryDefinitions(): array
    {
        return self::CATEGORIES;
    }

    public function run(BlogPostService $posts, BlogImageService $images, BlogContentRenderer $renderer): void
    {
        $this->guardLocalDisk();

        $author = User::query()->where('role', UserRole::Admin->value)->orderBy('id')->first();
        if ($author === null) {
            throw new RuntimeException('BlogDemoSeeder needs an existing admin user to own the demo posts. Nothing was written.');
        }

        $categories = [];
        foreach (self::CATEGORIES as $slug => $definition) {
            $categories[$slug] = BlogCategory::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name_en' => $definition['name'], 'name_ar' => '',
                    'description_en' => self::CATEGORY_MARKER, 'is_active' => true, 'sort_order' => 0,
                ],
            );
        }

        $created = 0;
        foreach ($this->postDefinitions() as $index => $definition) {
            if (BlogPost::query()->where('slug', $definition['slug'])->exists()) {
                continue;
            }

            $category = $categories[$definition['category']];
            $post = $posts->create(BlogPostData::fromArray([
                'translation_group_id' => (string) Str::uuid(),
                'locale' => 'en',
                'blog_category_id' => $category->id,
                'author_id' => $author->id,
                'title' => $definition['title'],
                'slug' => $definition['slug'],
                'excerpt' => $definition['excerpt'],
                'summary' => $definition['summary'] ?? '',
                'body' => $definition['body'],
                'faqs' => $definition['faqs'] ?? null,
                'reviewer_name' => $definition['reviewer_name'] ?? null,
                'reviewer_credentials' => $definition['reviewer_credentials'] ?? null,
                'meta_title' => null,
                'meta_description' => null,
                'robots' => ($definition['noindex'] ?? false) ? 'noindex,follow' : 'index,follow',
            ]), $author->id);

            $cover = $this->temporaryImage(1600, 900, self::CATEGORIES[$definition['category']]['color'], $category->name_en);
            try {
                $images->upload($post, $cover, BlogImageRole::Featured, $definition['title']);
            } finally {
                @unlink($cover->getRealPath());
            }

            if (($definition['inline_images'] ?? 0) > 0) {
                $body = $post->body;
                foreach (range(1, $definition['inline_images']) as $imageNumber) {
                    $inline = $this->temporaryImage(1200, 800, self::CATEGORIES[$definition['category']]['color'], "{$category->name_en}\nExample {$imageNumber}");
                    try {
                        $stored = $images->upload($post, $inline, BlogImageRole::Inline, "Demo {$category->name_en} example {$imageNumber}");
                    } finally {
                        @unlink($inline->getRealPath());
                    }
                    $body .= "\n\n![{$stored->alt}](".$renderer->imageUrl($stored->setRelation('post', $post), 'hero').')';
                }
                $post->forceFill(['body' => $body])->save();
            }

            if (! ($definition['draft'] ?? false)) {
                $posts->publish($post->refresh(), $author->id);
                $post->forceFill(['published_at' => CarbonImmutable::now()->subDays($index * 6)])->save();
            }

            $created++;
        }

        $this->command?->info("Blog demo ready: {$created} post(s) created, ".(15 - $created).' already present.');
    }

    private function guardLocalDisk(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('BlogDemoSeeder is local-only. APP_ENV must be local; nothing was written.');
        }

        $disk = (string) config('filesystems.blog_disk');
        $driver = (string) config("filesystems.disks.{$disk}.driver");
        if ($disk === 'r2' || $driver !== 'local') {
            throw new RuntimeException("BlogDemoSeeder requires a local blog image disk; '{$disk}' uses '{$driver}'. Nothing was written.");
        }
    }

    private function temporaryImage(int $width, int $height, string $color, string $label): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'blog-demo-');
        if ($path === false) {
            throw new RuntimeException('Could not create a temporary demo image.');
        }

        $manager = new ImageManager(new Driver);
        $image = $manager->create($width, $height)->fill($color);
        $font = (new Font(public_path('fonts/inter/Inter-SemiBold.ttf')))
            ->setColor('#FFFFFF')->setSize($width === 1600 ? 72 : 52)
            ->setAlignment('center')->setValignment('middle')->setWrapWidth((int) ($width * 0.78));
        $image->text($label, (int) ($width / 2), (int) ($height / 2), $font);
        $image->toPng()->save($path);

        return new UploadedFile($path, 'blog-demo.png', 'image/png', null, true);
    }

    /** @return list<array<string,mixed>> */
    private function postDefinitions(): array
    {
        $quick = 'A reliable clinic workflow makes the next action obvious for both the physiotherapist and the patient. Start with a small, measurable process, assign ownership, review the result weekly, and improve one friction point at a time instead of adding more administration.';
        $faqs = fn (string $topic): array => [
            ['question' => "How often should we review {$topic}?", 'answer' => 'Review the first results after two weeks, then include the measure in a short monthly operations review.'],
            ['question' => 'Who should own the process?', 'answer' => 'Choose one named owner while keeping the clinical team involved in decisions that affect patient care.'],
            ['question' => 'What should a small clinic measure?', 'answer' => 'Track one process measure and one patient-facing outcome before adding more indicators.'],
        ];

        return [
            $this->longPost('demo-reducing-no-shows-with-a-patient-centred-reminder-system', 'Reducing No-Shows With a Patient-Centred Reminder System', 'no-shows-and-reminders', $quick, $faqs('reminders'), 'Demo Reviewer', 'DPT'),
            $this->longPost('demo-clinical-documentation-that-supports-better-decisions', 'Clinical Documentation That Supports Better Decisions Without Taking Over the Working Day', 'clinical-documentation', $quick, $faqs('documentation'), 'Demo Reviewer', 'DPT', "\n\n> A useful note helps the next clinician understand what changed, why it matters, and what happens next."),
            $this->longPost('demo-building-home-exercise-programs-patients-can-follow', 'Building Home Exercise Programs Patients Can Actually Follow', 'home-exercise-programs', $quick, $faqs('home exercise programmes'), 'Demo Reviewer', 'DPT', "\n\n1. Agree on the patient’s priority.\n2. Select the smallest useful exercise dose.\n3. Demonstrate and observe a return demonstration.\n\n- Record pain rules.\n- Define progression.\n- Confirm the review date."),
            $this->shortPost('demo-five-minute-morning-clinic-huddle', 'A Five-Minute Morning Clinic Huddle', 'practice-management'),
            $this->shortPost('demo-when-to-send-an-appointment-reminder', 'When Should a Physiotherapy Clinic Send an Appointment Reminder?', 'no-shows-and-reminders'),
            $this->shortPost('demo-one-exercise-is-sometimes-enough', 'Why One Well-Chosen Home Exercise Is Sometimes Enough', 'home-exercise-programs'),
            $this->standardPost('demo-simple-weekly-clinic-metrics', 'Simple Weekly Metrics for a Small Physiotherapy Clinic', 'practice-management', "\n\n| Measure | Why it helps | Review |\n|---|---|---|\n| Attendance rate | Shows scheduling reliability | Weekly |\n| Rebooking rate | Highlights continuity gaps | Weekly |\n| Plan completion | Tests follow-through | Monthly |"),
            $this->standardPost('demo-opening-closing-checklists', 'Opening and Closing Checklists for Busy Clinics', 'running-a-clinic-in-lebanon', "\n\n1. Confirm rooms and essential equipment.\n2. Review the first appointments and accessibility needs.\n3. Check urgent messages.\n\n- Close incomplete notes.\n- Secure paper records.\n- Confirm tomorrow’s schedule."),
            $this->standardPost('demo-consistent-exercise-naming', 'A Consistent Naming Pattern for Exercise Libraries', 'home-exercise-programs', "\n\n```text\nRegion - Movement - Position - Level\nKnee - Extension - Seated - Band 1\nShoulder - External rotation - Standing - Band 2\n```"),
            $this->standardPost('demo-testing-long-content-overflow', 'Testing Long Content in a Clinical Article', 'clinical-documentation', "\n\nReference: https://example.test/physiotherapy/resources/clinical-documentation/implementation/this-is-an-intentionally-very-long-path-that-must-wrap-without-breaking-the-article-layout-or-causing-horizontal-scrolling\n\nPneumonoultramicroscopicsilicovolcanoconiosisDocumentationContinuityAccessibilityInteroperability", noindex: true),
            $this->standardPost('demo-a-practical-guide-to-keeping-patient-communication-clear-consistent-and-manageable-across-every-stage', 'A Practical Guide to Keeping Patient Communication Clear, Consistent, and Manageable Across Every Stage of Care', 'practice-management'),
            $this->standardPost('demo-explaining-progress-with-visual-examples', 'Explaining Progress With Visual Examples', 'clinical-documentation', '', $quick, $faqs('visual progress reviews'), inlineImages: 2),
            $this->standardPost('demo-online-booking-for-physiotherapy-clinics', 'Online Booking Is Now Available for Physiotherapy Clinics', 'announcements', "\n\nOnline booking gives patients a clear route to request an appropriate appointment while the clinic retains control of availability. Start with a limited set of visit types, check confirmation messages, and review booking patterns during the first month."),
            $this->standardPost('demo-draft-planning-clinic-capacity-before-winter', 'Planning Clinic Capacity Before the Winter Rush', 'running-a-clinic-in-lebanon', draft: true),
            $this->standardPost('demo-draft-documentation-template-review', 'A Draft Framework for Reviewing Documentation Templates', 'clinical-documentation', draft: true),
        ];
    }

    /** @return array<string,mixed> */
    private function longPost(string $slug, string $title, string $category, string $summary, array $faqs, string $reviewer, string $credentials, string $extra = ''): array
    {
        $sections = ['Define the clinic problem', 'Map the patient journey', 'Design the smallest useful workflow', 'Support the clinical team', 'Measure what changes', 'Review and improve'];
        $paragraphs = [
            'Physiotherapy practices work best when operational decisions protect clinical attention. Begin by describing the current situation in observable terms: what the patient experiences, what the receptionist or clinician must do, where information is delayed, and which step creates avoidable uncertainty. A shared description prevents the team from jumping to a new tool before it understands the actual constraint.',
            'The workflow should remain realistic on a fully booked day. Give every step a clear owner, a practical trigger, and a visible completion point. Ask the people who perform the work to test the sequence with common situations and exceptions. This exposes hidden handoffs and makes it easier to remove duplicate messages, repeated entry, and instructions that depend on memory.',
            'Improvement should be measured without turning care into a spreadsheet exercise. Choose a small baseline, review a useful patient-facing outcome, and pair it with feedback from the team. When results are mixed, adjust one part of the process and observe another cycle. This steady approach produces learning while preserving continuity, professional judgement, and trust.',
        ];
        $body = 'A practical clinic system should reduce friction while leaving room for clinical judgement. This guide offers a structured way to improve the work without losing the human conversation at the centre of physiotherapy care.';
        foreach ($sections as $heading) {
            $body .= "\n\n## {$heading}\n\n".implode("\n\n", array_merge($paragraphs, $paragraphs));
        }

        return $this->definition($slug, $title, $category, $body.$extra, $summary, $faqs, $reviewer, $credentials);
    }

    /** @return array<string,mixed> */
    private function shortPost(string $slug, string $title, string $category): array
    {
        $body = "Small improvements are easier to sustain when the whole clinic can understand them. Start by naming one recurring problem and the result patients should notice.\n\n## Try it this week\n\nChoose one owner, test the idea for five working days, and record what happened. Keep the conversation short and specific. If the change reduces confusion without adding clinical risk, keep it; otherwise adjust the step and test again.\n\nA useful workflow should make a busy day calmer, not create another task that only works when the diary is quiet.";

        return $this->definition($slug, $title, $category, $body);
    }

    /** @return array<string,mixed> */
    private function standardPost(string $slug, string $title, string $category, string $extra = '', ?string $summary = null, ?array $faqs = null, bool $draft = false, bool $noindex = false, int $inlineImages = 0): array
    {
        $body = "Reliable clinic systems support patient care by making routine decisions clear. Start with the patient’s goal, define what the team needs to know, and keep the process simple enough to use during a busy clinical day.\n\n## A practical starting point\n\nObserve the current workflow before changing it. Note delays, repeated questions, unclear ownership, and moments when a patient does not know what happens next. Agree on one improvement and test it with a small number of appointments.\n\n## Making the change stick\n\nWrite down the agreed step, assign an owner, and review it with the people doing the work. Use a short weekly check to identify exceptions and unintended consequences. A useful process becomes easier with repetition while still allowing the physiotherapist to apply professional judgement.{$extra}";

        return $this->definition($slug, $title, $category, $body, $summary, $faqs, draft: $draft, noindex: $noindex, inlineImages: $inlineImages);
    }

    /** @return array<string,mixed> */
    private function definition(string $slug, string $title, string $category, string $body, ?string $summary = null, ?array $faqs = null, ?string $reviewer = null, ?string $credentials = null, bool $draft = false, bool $noindex = false, int $inlineImages = 0): array
    {
        return compact('slug', 'title', 'category', 'body', 'summary', 'faqs', 'reviewer', 'credentials', 'draft', 'noindex', 'inlineImages') + [
            'excerpt' => Str::limit(strip_tags(Str::markdown($body)), 155, ''),
            'reviewer_name' => $reviewer,
            'reviewer_credentials' => $credentials,
            'inline_images' => $inlineImages,
        ];
    }
}
