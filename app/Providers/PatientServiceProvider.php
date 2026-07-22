<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Patients\Interface\Repositories\IAdminPatientRepository;
use App\Domains\Patients\Interface\Repositories\IMedicalHistoryRepository;
use App\Domains\Patients\Interface\Repositories\IMedicationRepository;
use App\Domains\Patients\Interface\Repositories\IMonthlyNeglectedCasesReportDeliveryRepository;
use App\Domains\Patients\Interface\Repositories\IPatientDocumentRepository;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Repositories\IRehabilitationRepository;
use App\Domains\Patients\Interface\Repositories\ISurgicalHistoryRepository;
use App\Domains\Patients\Interface\Services\IAdminPatientService;
use App\Domains\Patients\Interface\Services\IGuardianService;
use App\Domains\Patients\Interface\Services\IMedicalHistoryService;
use App\Domains\Patients\Interface\Services\IMedicationService;
use App\Domains\Patients\Interface\Services\IMonthlyNeglectedCasesMailer;
use App\Domains\Patients\Interface\Services\IMonthlyNeglectedCasesReportService;
use App\Domains\Patients\Interface\Services\IPatientDocumentService;
use App\Domains\Patients\Interface\Services\IPatientIdentityService;
use App\Domains\Patients\Interface\Services\IPatientSearchService;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Interface\Services\IPhysioPatientListService;
use App\Domains\Patients\Interface\Services\IRehabilitationService;
use App\Domains\Patients\Interface\Services\ISurgicalHistoryService;
use App\Domains\Patients\Repositories\AdminPatientRepository;
use App\Domains\Patients\Repositories\MedicalHistoryRepository;
use App\Domains\Patients\Repositories\MedicationRepository;
use App\Domains\Patients\Repositories\MonthlyNeglectedCasesReportDeliveryRepository;
use App\Domains\Patients\Repositories\PatientDocumentRepository;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Repositories\RehabilitationRepository;
use App\Domains\Patients\Repositories\SurgicalHistoryRepository;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Patients\Services\GuardianService;
use App\Domains\Patients\Services\LaravelMonthlyNeglectedCasesMailer;
use App\Domains\Patients\Services\MedicalHistoryService;
use App\Domains\Patients\Services\MedicationService;
use App\Domains\Patients\Services\MonthlyNeglectedCasesReportService;
use App\Domains\Patients\Services\PatientDocumentService;
use App\Domains\Patients\Services\PatientIdentityService;
use App\Domains\Patients\Services\PatientSearchService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Patients\Services\PhysioPatientListService;
use App\Domains\Patients\Services\RehabilitationService;
use App\Domains\Patients\Services\SurgicalHistoryService;
use Illuminate\Support\ServiceProvider;

class PatientServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IPatientRepository::class, PatientRepository::class);

        $this->app->bind(
            IMonthlyNeglectedCasesReportDeliveryRepository::class,
            MonthlyNeglectedCasesReportDeliveryRepository::class,
        );

        $this->app->bind(IMonthlyNeglectedCasesMailer::class, LaravelMonthlyNeglectedCasesMailer::class);

        $this->app->bind(
            IMonthlyNeglectedCasesReportService::class,
            MonthlyNeglectedCasesReportService::class,
        );

        $this->app->bind(IPatientService::class, PatientService::class);

        $this->app->bind(IPatientIdentityService::class, PatientIdentityService::class);

        $this->app->bind(IMedicationRepository::class, MedicationRepository::class);

        $this->app->bind(IMedicationService::class, MedicationService::class);

        $this->app->bind(IMedicalHistoryRepository::class, MedicalHistoryRepository::class);
        $this->app->bind(IMedicalHistoryService::class, MedicalHistoryService::class);

        $this->app->bind(ISurgicalHistoryRepository::class, SurgicalHistoryRepository::class);
        $this->app->bind(ISurgicalHistoryService::class, SurgicalHistoryService::class);

        $this->app->bind(IRehabilitationRepository::class, RehabilitationRepository::class);
        $this->app->bind(IRehabilitationService::class, RehabilitationService::class);

        $this->app->bind(
            IPatientDocumentRepository::class,
            PatientDocumentRepository::class,
        );
        $this->app->bind(
            IPatientDocumentService::class,
            PatientDocumentService::class,
        );

        $this->app->bind(IPatientSearchService::class, PatientSearchService::class);

        $this->app->bind(IGuardianService::class, GuardianService::class);

        $this->app->bind(IAdminPatientRepository::class, AdminPatientRepository::class);
        $this->app->bind(IAdminPatientService::class, AdminPatientService::class);

        $this->app->bind(IPhysioPatientListService::class, PhysioPatientListService::class);
    }
}
