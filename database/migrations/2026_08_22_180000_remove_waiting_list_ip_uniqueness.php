<?php

declare(strict_types=1);

use App\Domains\PublicIntake\Submissions\Support\WaitingListPhoneNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $normalizedRows = $this->normalizedRows();
        $collisions = $this->collisions($normalizedRows);

        if ($collisions !== []) {
            throw new RuntimeException(
                'Waiting-list phone normalization would create duplicate phone_digits values: '
                .json_encode($collisions),
            );
        }

        foreach ($normalizedRows as $row) {
            if ($row['phone_digits'] === $row['normalized_phone_digits']) {
                continue;
            }

            DB::table('waiting_list_entries')
                ->where('id', $row['id'])
                ->update(['phone_digits' => $row['normalized_phone_digits']]);
        }

        DB::statement('DROP INDEX IF EXISTS waiting_list_entries_ip_address_unique');
        DB::statement('CREATE INDEX IF NOT EXISTS waiting_list_entries_ip_address_index ON waiting_list_entries (ip_address) WHERE ip_address IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS waiting_list_entries_ip_address_index');
        DB::statement('CREATE UNIQUE INDEX waiting_list_entries_ip_address_unique ON waiting_list_entries (ip_address) WHERE ip_address IS NOT NULL');
    }

    /**
     * @return list<array{id: int, phone_digits: ?string, normalized_phone_digits: ?string}>
     */
    private function normalizedRows(): array
    {
        $normalizer = app(WaitingListPhoneNormalizer::class);

        return DB::table('waiting_list_entries')
            ->select('id', 'phone', 'phone_digits')
            ->orderBy('id')
            ->get()
            ->map(function (object $row) use ($normalizer): array {
                $digits = $normalizer->digits((string) $row->phone);

                return [
                    'id' => (int) $row->id,
                    'phone_digits' => $row->phone_digits !== null ? (string) $row->phone_digits : null,
                    'normalized_phone_digits' => $digits !== '' ? $digits : null,
                ];
            })
            ->all();
    }

    /**
     * @param  list<array{id: int, phone_digits: ?string, normalized_phone_digits: ?string}>  $rows
     * @return array<string, list<int>>
     */
    private function collisions(array $rows): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $digits = $row['normalized_phone_digits'];

            if ($digits === null || $digits === '') {
                continue;
            }

            $groups[$digits][] = $row['id'];
        }

        return array_filter($groups, static fn (array $ids): bool => count($ids) > 1);
    }
};
