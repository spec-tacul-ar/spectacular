<?php

namespace App\Models\Traits;

use App\Models\Project;
use App\Models\Revision;
use App\Models\Scopes\WeightedScope;
use Carbon\Carbon;
use Closure;
use DateTime;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use LogicException;

trait Revisionable
{
    use HasUuids;
    use SoftDeletes;

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function initializeRevisionable(): void
    {
        $this->makeHidden('history');
    }

    public static function bootRevisionable(): void
    {
        static::created(fn($model) => $model->saveRevision(null));

        static::updated(function ($model) {
            $data = array_intersect_key($model->getOriginal(), $model->getChanges());

            $data = Arr::except($data, ['updated_at', ...($model->unversioned ?? [])]);

            if ($data) {
                $model->saveRevision($data);
            }
        });

        // Laravel thinks we're calling the method trashed() if we don't use registerModelEvent()
        static::registerModelEvent('trashed', fn($model) => $model->saveRevision(['deleted_at' => null]));
    }

    /* Relations */

    public function history(): MorphMany
    {
        return $this->morphMany(Revision::class, 'revisionable')
            ->orderBy('timestamp')
            ->orderBy('id');
    }

    /* Scopes */

    public function scopeWithHistorySince(Builder $query, DateTime $since): void
    {
        $query->withWhereHas('history', fn($query) => $query->afterTime($since));
    }

    /* Helpers */

    private function projectId(): int
    {
        return match (true) {
            $this instanceof Project => $this->id,
            isset($this->project_id) => $this->project_id,
            default => $this->project->id,
        };
    }

    private function saveRevision(?array $data): static
    {
        $revision = $this->history()->create([
            'account_id' => auth()->user()?->getKey(),
            'data' => $data,
            'is_ai' => request()->isMcp(),
            'project_id' => $this->projectId(),
            'timestamp' => now(),
        ]);

        $project = $this instanceof Project ? $this : $this->project;

        $project->handleRevision($revision);

        return $this->unsetRelation('history')->unsetRelation('revisions');
    }

    public function getHistory(?string $since = null): Collection
    {
        return $this->history()
            ->whereNotNull('data')
            ->when($since !== null, fn($query) => $query->afterTime(Carbon::parse($since)->utc()))
            ->get();
    }

    public function hasProjectHistoryAt(DateTime $timestamp): bool
    {
        $first = Revision::where('project_id', $this->projectId())->oldest('timestamp')->value('timestamp');

        return $first !== null && $first->lessThanOrEqualTo($timestamp);
    }

    public function rollBackToTime(DateTimeInterface $timestamp, array $with = []): void
    {
        $timestamp = Carbon::instance($timestamp)->utc();

        if (!$this->hasProjectHistoryAt($timestamp)) {
            throw new LogicException('Cannot roll back beyond the available project history.');
        }

        $this->rollBack(fn($query) => $query->afterTime($timestamp), $with);
    }

    public function rollBackToRevision(int $revision_id, array $with = []): void
    {
        $revision = Revision::where('project_id', $this->projectId())->findOrFail($revision_id);

        $this->rollBack(fn($query) => $query->afterRevision($revision), $with);
    }

    private function rollBack(Closure $history, array $with): void
    {
        $revisions = ['history' => $history];

        $this->load($revisions);

        if ($this->history->containsStrict('data', null)) {
            $this->unsetRelation('history');

            throw new LogicException('Cannot roll back before model was created.');
        }

        self::restoreFromHistory($this);

        if (empty($with)) {
            return;
        }

        $rollback = function (Relation $query) use ($revisions): void {
            if ($query instanceof HasOneOrManyThrough) {
                $query->withTrashedParents();
            }

            $query->withTrashed()
                ->with($revisions)
                ->afterQuery(fn($models) => $models
                    ->reject(fn($model) => $model->history->containsStrict('data', null))
                    ->each(self::restoreFromHistory(...))
                    ->whereNull('deleted_at')
                    ->when($query->getRelated()::hasGlobalScope(WeightedScope::class), WeightedScope::sort(...)));
        };

        // Load the tree once so nested loads cannot replace rolled-back parents.
        $relations = [];

        foreach ($with as $relation) {
            $path = '';

            foreach (explode('.', $relation) as $segment) {
                $path = $path === '' ? $segment : $path . '.' . $segment;
                $relations[$path] = $rollback;
            }
        }

        $this->load($relations);
    }

    private static function restoreFromHistory(Model $model): void
    {
        $model->history
            ->reverse()
            ->each(fn(Revision $revision) => $model->forceFill($revision->data));

        $model->unsetRelation('history');
    }

    /**
     * Returns the fields that have changed since a given timestamp and what their values are now.
     */
    public function getChangesSince(DateTime $timestamp): array
    {
        if ($this->deleted_at) {
            return [
                'id' => $this->sqid,
                'deleted_at' => $this->deleted_at,
            ];
        }

        $history = $this->historySince($timestamp);

        if ($history->containsStrict('data', null)) {
            return $this->toObfuscatedArray();
        }

        $fields = $history
            ->map(fn(Revision $revision) => array_keys($revision->data))
            ->flatten()
            ->unique()
            ->toArray();

        return $this->toObfuscatedArray($fields);
    }

    private function historySince(DateTime $timestamp): Collection
    {
        if ($this->relationLoaded('history')) {
            return $this->history->where('timestamp', '>', $timestamp);
        }

        return $this->history()
            ->afterTime(Carbon::instance($timestamp)->utc())
            ->get();
    }
}
