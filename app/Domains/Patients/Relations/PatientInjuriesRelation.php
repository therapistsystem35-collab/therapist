<?php

declare(strict_types=1);

namespace App\Domains\Patients\Relations;

use App\Domains\Patients\Models\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * HasMany of injuries scoped by both patient user_id and therapist_id.
 *
 * Eloquent eager-load bootstraps relations via {@see Model::newInstance()}
 * under {@see Relation::noConstraints()}, so parent attributes are empty.
 * A `whereColumn(injuries.therapist_id, patients.therapist_id)` baked into
 * {@see Patient::injuries()} therefore blows up
 * on eager load (patients is not in the FROM clause). This relation:
 *
 * - applies a concrete therapist_id where on hydrated parents
 * - adds (user_id, therapist_id) pair constraints on eager load
 * - correlates therapist_id on existence queries (whereHas / withCount)
 * - matches eager results by the composite key
 */
final class PatientInjuriesRelation extends HasMany
{
    public function addEagerConstraints(array $models): void
    {
        parent::addEagerConstraints($models);

        $pairs = [];

        foreach ($models as $model) {
            $userId = $model->getAttribute($this->localKey);
            $therapistId = $model->getAttribute('therapist_id');

            if ($userId === null || $therapistId === null) {
                continue;
            }

            $pairs[(int) $userId.':'.(int) $therapistId] = [(int) $userId, (int) $therapistId];
        }

        if ($pairs === []) {
            $this->query->whereRaw('0 = 1');

            return;
        }

        $foreignKey = $this->getQualifiedForeignKeyName();

        $this->query->where(function (Builder $query) use ($pairs, $foreignKey): void {
            foreach ($pairs as [$userId, $therapistId]) {
                $query->orWhere(function (Builder $inner) use ($foreignKey, $userId, $therapistId): void {
                    $inner->where($foreignKey, $userId)
                        ->where($this->qualifyTherapistColumn(), $therapistId);
                });
            }
        });
    }

    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*'])
    {
        $relation = parent::getRelationExistenceQuery($query, $parentQuery, $columns);

        $relation->whereColumn(
            $this->qualifyTherapistColumn(),
            $parentQuery->qualifyColumn('therapist_id'),
        );

        return $relation;
    }

    public function match(array $models, Collection $results, $relation)
    {
        $dictionary = [];

        foreach ($results as $result) {
            $key = $this->compositeKey(
                $result->getAttribute($this->getForeignKeyName()),
                $result->getAttribute('therapist_id'),
            );
            $dictionary[$key][] = $result;
        }

        foreach ($models as $model) {
            $key = $this->compositeKey(
                $model->getAttribute($this->localKey),
                $model->getAttribute('therapist_id'),
            );

            $model->setRelation(
                $relation,
                $this->related->newCollection($dictionary[$key] ?? []),
            );
        }

        return $models;
    }

    private function qualifyTherapistColumn(): string
    {
        return $this->related->getTable().'.therapist_id';
    }

    private function compositeKey(mixed $userId, mixed $therapistId): string
    {
        return (string) (int) $userId.'|'.(string) (int) $therapistId;
    }
}
