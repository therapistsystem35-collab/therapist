<?php

declare(strict_types=1);

namespace App\Domains\Patients\Exports;

use App\Core\Export\SpreadsheetFormulaGuard;
use App\Core\Export\SimpleXlsxWriter;
use App\Core\Export\ExportBinary;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Patients\Interface\Repositories\IAdminPatientRepository;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminPatientsExport
{
    public function __construct(
        private readonly AdminPatientFilterData $filters,
        private readonly IAdminPatientRepository $repository,
    ) {}

    public function generate(): ExportBinary
    {
        $filename = 'theralink-patients-'.now()->format('Y-m-d').'.xlsx';
        $tempPath = tempnam(sys_get_temp_dir(), 'theralink-xlsx-');

        if ($tempPath === false) {
            throw new RuntimeException('Unable to create temporary export file.');
        }

        $xlsxPath = $tempPath.'.xlsx';

        if (! rename($tempPath, $xlsxPath)) {
            throw new RuntimeException('Unable to prepare temporary export file.');
        }

        SimpleXlsxWriter::toFile($xlsxPath, $this->headings(), $this->rows());
        $contents = (string) file_get_contents($xlsxPath);
        @unlink($xlsxPath);

        return new ExportBinary(
            contents: $contents,
            fileName: $filename,
            mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
    }

    public function download(): BinaryFileResponse
    {
        $binary = $this->generate();
        $tempPath = tempnam(sys_get_temp_dir(), 'theralink-xlsx-');

        if ($tempPath === false) {
            throw new RuntimeException('Unable to create temporary export file.');
        }

        $xlsxPath = $tempPath.'.xlsx';

        if (! rename($tempPath, $xlsxPath)) {
            throw new RuntimeException('Unable to prepare temporary export file.');
        }

        file_put_contents($xlsxPath, $binary->contents);

        return response()->download(
            $xlsxPath,
            $binary->fileName,
            ['Content-Type' => $binary->mimeType],
        )->deleteFileAfterSend(true);
    }

    /**
     * @return list<string>
     */
    private function headings(): array
    {
        return [
            'Patient Name',
            'File No',
            'Email',
            'Phone',
            'Date of Birth',
            'Age',
            'Gender',
            'Assigned Therapist(s)',
            'Discipline(s)',
            'Case Status',
            'Account Status',
            'Registered On',
        ];
    }

    /**
     * @return list<list<mixed>>
     */
    private function rows(): array
    {
        return $this->repository->listAllWithFilters($this->filters)
            ->map(function (User $user): array {
                $dob = $user->date_of_birth;
                $firstPatient = $user->patients->first();

                $therapists = $user->patients
                    ->map(function ($patient): string {
                        $therapistUser = $patient->therapist;

                        return trim(($therapistUser?->first_name ?? '').' '.($therapistUser?->last_name ?? ''));
                    })
                    ->filter()
                    ->unique()
                    ->implode(', ');

                $disciplines = $user->patients
                    ->map(fn ($patient) => $patient->therapist?->therapistProfile?->type?->value ?? '')
                    ->filter()
                    ->unique()
                    ->implode(', ');

                $caseStatus = (bool) ($user->has_open_case ?? false) ? 'Open' : 'Closed';

                return [
                    SpreadsheetFormulaGuard::sanitize(trim(implode(' ', array_filter([
                        $user->first_name,
                        $user->middle_name,
                        $user->last_name,
                    ])))),
                    SpreadsheetFormulaGuard::sanitize($firstPatient?->file_no ?? '—'),
                    SpreadsheetFormulaGuard::sanitize($user->email ?? '—'),
                    SpreadsheetFormulaGuard::sanitize(
                        app(PhoneDisplayFormatter::class)->format($user->phone, '—'),
                    ),
                    $dob !== null ? Carbon::parse($dob)->format('M d, Y') : '—',
                    $dob !== null ? Carbon::parse($dob)->age : '—',
                    SpreadsheetFormulaGuard::sanitize($user->gender ?? '—'),
                    SpreadsheetFormulaGuard::sanitize($therapists !== '' ? $therapists : '—'),
                    SpreadsheetFormulaGuard::sanitize($disciplines !== '' ? $disciplines : '—'),
                    $caseStatus,
                    (bool) $user->is_active ? 'Active' : 'Disabled',
                    $user->created_at !== null ? $user->created_at->format('M d, Y') : '—',
                ];
            })
            ->values()
            ->all();
    }
}
