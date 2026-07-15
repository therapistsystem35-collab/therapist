<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Exports\Generators\AdminAnalyticsCsvGenerator;
use App\Domains\Exports\Generators\AdminPatientsXlsxGenerator;
use App\Domains\Exports\Generators\PatientCaseReportPdfGenerator;
use App\Domains\Exports\Generators\PatientSessionReportPdfGenerator;
use App\Domains\Exports\Generators\PhysioAnalyticsPdfGenerator;
use App\Domains\Exports\Generators\PhysioAnalyticsXlsxGenerator;
use App\Domains\Exports\Generators\PhysioAppointmentsDayPdfGenerator;
use App\Domains\Exports\Generators\PhysioAppointmentsWeekPdfGenerator;
use App\Domains\Exports\Generators\PhysioCaseReportPdfGenerator;
use App\Domains\Exports\Generators\PhysioInactivePatientsXlsxGenerator;
use App\Domains\Exports\Generators\PhysioIncomeStatementPdfGenerator;
use App\Domains\Exports\Generators\PhysioPatientRecordPdfGenerator;
use App\Domains\Exports\Interface\Generators\ExportGeneratorInterface;
use App\Domains\Exports\Interface\Services\IExportStorageService;
use App\Domains\Exports\Registry\ExportGeneratorRegistry;
use App\Domains\Exports\Services\ExportStorageService;
use Illuminate\Support\ServiceProvider;

final class ExportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ExportGeneratorRegistry::class, function ($app): ExportGeneratorRegistry {
            $registry = new ExportGeneratorRegistry();

            foreach ($this->generators() as $generatorClass) {
                /** @var ExportGeneratorInterface $generator */
                $generator = $app->make($generatorClass);
                $registry->register($generator);
            }

            return $registry;
        });

        $this->app->bind(IExportStorageService::class, ExportStorageService::class);
    }

    /**
     * @return list<class-string<ExportGeneratorInterface>>
     */
    private function generators(): array
    {
        return [
            AdminAnalyticsCsvGenerator::class,
            AdminPatientsXlsxGenerator::class,
            PhysioAnalyticsPdfGenerator::class,
            PhysioAnalyticsXlsxGenerator::class,
            PhysioInactivePatientsXlsxGenerator::class,
            PhysioPatientRecordPdfGenerator::class,
            PhysioCaseReportPdfGenerator::class,
            PhysioIncomeStatementPdfGenerator::class,
            PhysioAppointmentsDayPdfGenerator::class,
            PhysioAppointmentsWeekPdfGenerator::class,
            PatientCaseReportPdfGenerator::class,
            PatientSessionReportPdfGenerator::class,
        ];
    }
}
