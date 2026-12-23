<?php

namespace App\Models;

use App\Actions\Projects\MarkProjectAsRead;
use App\Enums\Role;
use App\Events\ProjectItemSaved;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Staudenmeir\EloquentHasManyDeep\HasManyDeep;
use Staudenmeir\EloquentHasManyDeep\HasRelationships;

class Project extends Model
{
    use HasFactory;
    use HasRelationships;
    use Traits\BroadcastsActivity;
    use Traits\HasSqid;
    use Traits\Revisionable;

    protected $fillable = [
        'description',
        'locale',
        'name',
    ];

    protected $hidden = ['history_starts_at', 'revisions'];

    protected array $unversioned = ['archived_at'];

    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
            'history_starts_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::forceDeleting(function ($project) {
            $project->participants->each->delete();
            $project->features()->withTrashed()->get()->each->forceDelete();
            $project->invitations->each->delete();
            $project->actors()->withTrashed()->get()->each->forceDelete();
            $project->revisions()->delete();
        });
    }

    /* Relations */

    public function collaborators(): BelongsToMany
    {
        return $this->belongsToMany(Account::class, 'participants')
            ->wherePivotIn('role', Role::COLLABORATORS)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function actors(): HasMany
    {
        return $this->hasMany(Actor::class);
    }

    public function assignments()
    {
        return $this->hasManyThrough(Assignment::class, Actor::class);
    }

    public function criteria(): HasManyDeep
    {
        return $this->hasManyDeep(Criterion::class, [Feature::class, Requirement::class]);
    }

    public function features(): HasMany
    {
        return $this->hasMany(Feature::class)->chaperone();
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(Account::class, 'participants')
            ->wherePivot('role', Role::FOLLOWER)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function invitations()
    {
        return $this->hasMany(Invitation::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    public function slug(): HasOne
    {
        return $this->hasOne(Slug::class);
    }

    public function requirements(): HasManyThrough
    {
        return $this->hasManyThrough(Requirement::class, Feature::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(Revision::class)
            ->orderBy('timestamp')
            ->orderBy('id');
    }

    public function unknowns(): HasManyDeep
    {
        return $this->hasManyDeep(Unknown::class, [Feature::class, Requirement::class]);
    }

    /* Scopes */

    public function scopeOwnedBy($query, Account $account)
    {
        return $query->whereHas('participants', function ($query) use ($account) {
            return $query->whereBelongsTo($account)->where('role', Role::OWNER);
        });
    }

    public function scopeArchived($query, bool $archived = true)
    {
        return $archived
            ? $query->whereNotNull('archived_at')
            : $query->whereNull('archived_at');
    }

    public function scopeIsPublic(Builder $query, bool $is_public = true): Builder
    {
        return $is_public
            ? $query->has('slug')
            : $query->doesntHave('slug');
    }

    /* Helpers */

    public function purgeHistoryBefore(DateTimeInterface $before): void
    {
        if ($before > now()) {
            throw new InvalidArgumentException('Cannot purge history beyond the current time.');
        }

        $cutoff = Carbon::instance($before)->utc()->startOfSecond();

        DB::transaction(function () use ($cutoff): void {
            $project = static::lockForUpdate()->findOrFail($this->id);

            if ($project->revisions()->where('timestamp', '<', $cutoff)->delete()) {
                $project->history_starts_at = $cutoff;
                static::withoutTimestamps(fn() => $project->saveQuietly());
            }
        });
    }

    public function hasChangesAvailableSince(DateTimeInterface $since): bool
    {
        if ($this->history_starts_at !== null) {
            return $since >= $this->history_starts_at;
        }

        return $this->hasProjectHistoryAt(Carbon::instance($since));
    }

    public function handleRevision(Revision $revision): void
    {
        $activity_at = $revision->timestamp->startOfSecond();

        if ($account = auth()->user()) {
            MarkProjectAsRead::run($account, $this, $activity_at);
        }

        // Project saves already broadcast.
        if ($revision->revisionable_type !== $this->getMorphClass()) {
            // For child changes, only broadcast when the read marker advances.
            $activity_advanced = $this->revisions()
                ->where('id', '<', $revision->id)
                ->where('timestamp', '>=', $activity_at)
                ->doesntExist();

            if ($activity_advanced) {
                broadcast(new ProjectItemSaved($this))->toOthers();
            }
        }
    }

    public function resolveRouteBindingQuery(mixed $query, mixed $value, mixed $field = null): Builder|Relation
    {
        if ($field === 'slug') {
            return $query->whereRelation('slug', 'name', $value);
        }

        return parent::resolveRouteBindingQuery($query, $value, $field);
    }

    public function addParticipant(Account $account, Role $role): static
    {
        $this->participants()->make(['role' => $role])->account()->associate($account)->save();

        return $this;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function archive(): static
    {
        if (!$this->isArchived()) {
            $this->archived_at = now();
            $this->save();
        }

        return $this;
    }

    public function restore(): static
    {
        $this->archived_at = null;
        $this->save();

        return $this;
    }

    public static function import(array $data): static
    {
        // Note: This is only good for importing the demo project at the moment.

        $data = Validator::make($data, [
            'id' => ['nullable', 'uuid'],
            'name' => ['required', 'string'],
            'description' => ['nullable', 'string'],
            'actors' => ['required', 'array'],
            'actors.*.id' => ['required'],
            'actors.*.name' => ['required', 'string'],
            'actors.*.summary' => ['nullable', 'string'],
            'actors.*.weight' => ['nullable', 'integer'],
            'features' => ['required', 'array'],
            'features.*.name' => ['required', 'string'],
            'features.*.description' => ['nullable', 'string'],
            'features.*.weight' => ['nullable', 'integer'],
            'features.*.requirements' => ['required', 'array'],
            'features.*.requirements.*.name' => ['nullable', 'string'],
            'features.*.requirements.*.description' => ['nullable', 'string'],
            'features.*.requirements.*.blocked_reason' => ['nullable', 'string'],
            'features.*.requirements.*.is_draft' => ['sometimes', 'boolean'],
            'features.*.requirements.*.source' => ['nullable', 'string'],
            'features.*.requirements.*.reference' => ['nullable'],
            'features.*.requirements.*.weight' => ['nullable', 'integer'],
            'features.*.requirements.*.criteria' => ['sometimes', 'array'],
            'features.*.requirements.*.criteria.*.name' => ['required', 'string', 'max:250'],
            'features.*.requirements.*.criteria.*.is_complete' => ['boolean'],
            'features.*.requirements.*.criteria.*.weight' => ['nullable', 'integer'],
            'features.*.requirements.*.unknowns' => ['sometimes', 'array'],
            'features.*.requirements.*.unknowns.*.name' => ['required', 'string'],
            'features.*.requirements.*.actor_ids' => ['sometimes', 'array'],
        ])->validate();

        return DB::transaction(function () use ($data) {
            $project = new Project([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
            ]);

            $project->save();

            $actors = collect($data['actors'])
                ->keyBy('id')
                ->map(fn($actor) => $project->actors()->create([
                    'name' => $actor['name'],
                    'summary' => $actor['summary'] ?? null,
                    'weight' => $actor['weight'] ?? null,
                ]));

            foreach ($data['features'] as $feature_data) {
                $feature_model = $project->features()->create([
                    'name' => $feature_data['name'],
                    'description' => $feature_data['description'] ?? null,
                    'weight' => $feature_data['weight'] ?? null,
                ]);

                foreach ($feature_data['requirements'] as $requirement_data) {
                    $requirement_model = $feature_model->requirements()->create([
                        'name' => $requirement_data['name'] ?? null,
                        'description' => $requirement_data['description'] ?? null,
                        'blocked_reason' => $requirement_data['blocked_reason'] ?? null,
                        'is_draft' => $requirement_data['is_draft'] ?? false,
                        'source' => $requirement_data['source'] ?? null,
                        'reference' => $requirement_data['reference'] ?? null,
                        'weight' => $requirement_data['weight'] ?? null,
                    ]);

                    foreach ($requirement_data['criteria'] ?? [] as $criterion_data) {
                        $requirement_model->criteria()->create([
                            'name' => $criterion_data['name'],
                            'is_complete' => $criterion_data['is_complete'] ?? false,
                            'weight' => $criterion_data['weight'] ?? null,
                        ]);
                    }

                    foreach ($requirement_data['unknowns'] ?? [] as $unknown_data) {
                        $requirement_model->unknowns()->create([
                            'name' => $unknown_data['name'],
                        ]);
                    }

                    foreach ($requirement_data['actor_ids'] ?? [] as $actor_id) {
                        $requirement_model->assignments()->create([
                            'actor_id' => $actors[$actor_id]->id,
                        ]);
                    }
                }
            }

            return $project;
        });
    }

    /* Attributes */

    protected function activityAt(): Attribute
    {
        return Attribute::get(function ($value, array $attributes) {
            $timestamp = array_key_exists('activity_at', $attributes)
                ? $value
                : $this->revisions()->max('timestamp');

            // Participant read markers have second precision.
            return $timestamp ? Carbon::parse($timestamp)->startOfSecond() : null;
        })->withoutObjectCaching();
    }

    protected function url(): Attribute
    {
        return Attribute::make(
            get: fn() => url('app/projects/' . $this->getRouteKey()),
        );
    }
}
