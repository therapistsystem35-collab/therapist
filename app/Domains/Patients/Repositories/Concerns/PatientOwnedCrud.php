<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared patient-owned clinical-history CRUD (user_id scoped).
 *
 * @template TModel of Model
 */
trait PatientOwnedCrud
{
    /**
     * @return class-string<TModel>
     */
    abstract protected function modelClass(): string;

    /**
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    abstract protected function applyDefaultOrder(Builder $query): Builder;

    /**
     * @return Collection<int, TModel>
     */
    public function listForPatient(int $patientUserId): Collection
    {
        return $this->patientOwnedQuery($patientUserId)->get();
    }

    public function countForPatient(int $patientUserId): int
    {
        return $this->modelClass()::query()
            ->where('user_id', $patientUserId)
            ->count();
    }

    /**
     * @return Collection<int, TModel>
     */
    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection
    {
        $safePage = max(1, $page);
        $safePerPage = max(1, $perPage);
        $offset = ($safePage - 1) * $safePerPage;

        return $this->patientOwnedQuery($patientUserId)
            ->offset($offset)
            ->limit($safePerPage)
            ->get();
    }

    /**
     * @return TModel|null
     */
    public function findById(int $id): ?Model
    {
        return $this->modelClass()::query()->find($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    public function create(array $attributes): Model
    {
        return $this->modelClass()::query()->create($attributes);
    }

    /**
     * @param  TModel  $model
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    public function update(Model $model, array $attributes): Model
    {
        $model->update($attributes);

        return $model->fresh() ?? $model;
    }

    /**
     * @param  TModel  $model
     */
    public function delete(Model $model): void
    {
        $model->delete();
    }

    /**
     * @return Builder<TModel>
     */
    protected function patientOwnedQuery(int $patientUserId): Builder
    {
        return $this->applyDefaultOrder(
            $this->modelClass()::query()->where('user_id', $patientUserId)
        );
    }
}
