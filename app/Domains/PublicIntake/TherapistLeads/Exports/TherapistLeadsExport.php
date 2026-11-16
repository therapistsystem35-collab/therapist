<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Exports;

use App\Core\Export\SpreadsheetFormulaGuard;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class TherapistLeadsExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles
{
    /** @param Collection<int, TherapistLead> $leads */
    public function __construct(
        private readonly Collection $leads,
    ) {}

    public function collection(): Collection
    {
        return $this->leads->map(static fn (TherapistLead $lead): array => array_map(
            static fn (mixed $cell): mixed => SpreadsheetFormulaGuard::sanitizeCell($cell),
            [
                (string) $lead->name,
                (string) ($lead->phone ?? ''),
                (string) ($lead->instagram_handle ?? ''),
                (string) ($lead->email ?? ''),
                $lead->type?->label() ?? '',
                (string) ($lead->city ?? ''),
                (string) ($lead->region ?? ''),
                (string) ($lead->website ?? ''),
                $lead->followers,
                $lead->source?->label() ?? '',
                $lead->found_at?->toDateString() ?? '',
                $lead->status->label(),
                $lead->follow_up_date?->toDateString() ?? '',
                $lead->last_contacted_at?->toDateTimeString() ?? '',
                (string) ($lead->notes ?? ''),
                (string) ($lead->import_batch ?? ''),
                (string) ($lead->external_id ?? ''),
                $lead->created_at?->toDateTimeString() ?? '',
            ],
        ));
    }

    /** @return list<string> */
    public function headings(): array
    {
        return [
            'Name',
            'Phone',
            'Instagram',
            'Email',
            'Type',
            'City',
            'Region',
            'Website',
            'Followers',
            'Source',
            'Found',
            'Status',
            'Follow-up date',
            'Last contacted',
            'Notes',
            'Import batch',
            'File ID',
            'Created',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'size' => 11],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F3F4F6'],
                ],
            ],
        ];
    }
}
