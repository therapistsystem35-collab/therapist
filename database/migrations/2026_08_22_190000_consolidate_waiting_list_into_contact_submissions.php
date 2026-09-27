<?php

declare(strict_types=1);

use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Support\WaitingListPhoneNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_submissions', function (Blueprint $table): void {
            $table->string('phone_digits', 30)->nullable()->after('phone');
        });

        $this->backfillWaitingListEntries();

        DB::statement(
            "CREATE UNIQUE INDEX contact_submissions_waiting_list_phone_digits_unique
            ON contact_submissions (phone_digits)
            WHERE enquiry_type = 'waiting_list' AND phone_digits IS NOT NULL",
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS contact_submissions_waiting_list_phone_digits_unique');

        Schema::table('contact_submissions', function (Blueprint $table): void {
            $table->dropColumn('phone_digits');
        });
    }

    private function backfillWaitingListEntries(): void
    {
        $normalizer = app(WaitingListPhoneNormalizer::class);
        $rows = DB::table('waiting_list_entries')
            ->orderBy('id')
            ->get();

        $normalizedRows = $rows
            ->map(function (object $row) use ($normalizer): array {
                return [
                    'id' => (int) $row->id,
                    'full_name' => (string) $row->full_name,
                    'phone' => (string) $row->phone,
                    'phone_digits' => $normalizer->digits((string) $row->phone),
                    'email' => $row->email !== null ? (string) $row->email : '',
                    'ip_address' => $row->ip_address !== null ? (string) $row->ip_address : null,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ];
            })
            ->all();

        $collisions = collect($normalizedRows)
            ->filter(static fn (array $row): bool => $row['phone_digits'] !== '')
            ->groupBy('phone_digits')
            ->filter(static fn ($group): bool => $group->count() > 1)
            ->map(static fn ($group): array => $group->pluck('id')->all())
            ->all();

        if ($collisions !== []) {
            throw new RuntimeException(
                'Waiting-list backfill phone_digits collisions: '.json_encode($collisions),
            );
        }

        foreach ($normalizedRows as $row) {
            $submittedAt = $row['created_at'] !== null
                ? Carbon::parse($row['created_at'])
                : now();

            DB::table('contact_submissions')->insert([
                'name' => $row['full_name'],
                'email' => $row['email'],
                'phone' => $row['phone'],
                'phone_digits' => $row['phone_digits'] !== '' ? $row['phone_digits'] : null,
                'enquiry_type' => ContactEnquiryType::WaitingList->value,
                'subject' => ContactSubmissionData::WAITING_LIST_SUBJECT,
                'message' => ContactSubmissionData::WAITING_LIST_MESSAGE,
                'ip_address' => $row['ip_address'],
                'user_agent' => null,
                'submitted_at' => $submittedAt,
                'created_at' => $submittedAt,
                'updated_at' => $row['updated_at'] !== null
                    ? Carbon::parse($row['updated_at'])
                    : $submittedAt,
            ]);
        }
    }
};
