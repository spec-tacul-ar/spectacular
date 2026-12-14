<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class WeightedScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder
            ->orderBy($model->qualifyColumn('weight'))
            ->orderBy($model->qualifyColumn($model->getKeyName()));
    }

    public static function sort(Collection $models): Collection
    {
        // PostgreSQL sorts nulls last in ascending order.
        $null_weight = $models->first()?->getConnection()->getDriverName() === 'pgsql' ? PHP_INT_MAX : PHP_INT_MIN;

        return $models->sortBy(fn(Model $model) => [$model->weight ?? $null_weight, $model->getKey()])->values();
    }
}
