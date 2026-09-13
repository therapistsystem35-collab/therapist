<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services\Concerns;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared list/count/paginate/find/delete forwarding for clinical-history Services.
 * Create/update (+ domain asserts) stay on each concrete Service.
 *
 * @template TModel of Model
 * @template TRepository of object
 */
trait ForwardsPatientOwnedCrud
{
    /**
     * @return TRepository
     */
    abstract protected function patientOwnedRepository(): object;

    /**
     * @return Collection<int, TModel>
     */
    public function listForPatient(int $patientUserId): Collection
    {
        return $this->patientOwnedRepository()->listForPatient($patientUserId);
    }

    public function countForPatient(int $patientUserId): int
    {
        return $this->patientOwnedRepository()->countForPatient($patientUserId);
    }

    /**
     * @return Collection<int, TModel>
     */
    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection
    {
        return $this->patientOwnedRepository()->paginateForPatient($patientUserId, $page, $perPage);
    }

    /**
     * @return TModel|null
     */
    public function findById(int $id): ?Model
    {
        return $this->patientOwnedRepository()->findById($id);
    }

    /**
     * @param  TModel  $model
     */
    public function delete(Model $model): void
    {
        $this->patientOwnedRepository()->delete($model);
    }
}
