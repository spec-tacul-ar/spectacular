<?php

namespace App\Models;

use App\Casts\AsSqid;
use App\Enums\RequirementState;
use App\Models\Scopes\WeightedScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Znck\Eloquent\Relations\BelongsToThrough;
use Znck\Eloquent\Traits\BelongsToThrough as HasBelongsToThrough;

class Requirement extends Model
{
    use HasFactory;
    use Traits\BroadcastsActivity;
    use Traits\HasSqid;
    use Traits\Revisionable;
    use HasBelongsToThrough;

    protected $appends = ['title'];

    protected $attributes = [
        'is_draft' => false,
        'is_verified' => false,
    ];

    protected $casts = [
        'actor_id' => 'integer',
        'actor_sqid' => AsSqid::class,
        'feature_sqid' => AsSqid::class,
        'is_draft' => 'boolean',
        'is_verified' => 'boolean',
    ];

    protected $fillable = [
        'blocked_reason',
        'description',
        'is_draft',
        'name',
        'feature_id',
        'source',
        'actor_id',
        'weight',
    ];

    public function scopeDraft($query, bool $is_draft = true)
    {
        return $query->where($query->qualifyColumn('is_draft'), $is_draft);
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new WeightedScope());

        static::created(function ($requirement) {
            // We have to do it like this to prevent duplicates from race conditions.
            DB::transaction(function () use ($requirement) {
                $project = $requirement->feature->project()->lockForUpdate()->first();

                $next_requirement_reference = $project->next_requirement_reference;

                $project->incrementQuietly('next_requirement_reference');

                $requirement->reference = $next_requirement_reference;
                $requirement->save();
            });
        });

        static::updating(function (Requirement $requirement): void {
            if (!$requirement->isDirty('is_verified')) {
                $requirement->is_verified = false;
            }
        });

        static::deleting(function ($requirement) {
            $requirement->assignments->each->delete();
            $requirement->criteria->each->delete();
            $requirement->unknowns->each->delete();
        });

        static::forceDeleting(function ($requirement) {
            $requirement->assignments()->withTrashed()->forceDelete();
            $requirement->criteria()->withTrashed()->forceDelete();
            $requirement->unknowns()->withTrashed()->forceDelete();
        });
    }

    /* Relations */

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class)->chaperone();
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(Criterion::class)->chaperone();
    }

    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }

    public function project(): BelongsToThrough
    {
        return $this->belongsToThrough(Project::class, Feature::class)
            ->withTrashed()
            ->withTrashed('features.deleted_at');
    }

    public function unknowns(): HasMany
    {
        return $this->hasMany(Unknown::class)->chaperone();
    }

    /* Scopes */

    public function scopeVerified(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_verified'), true);
    }

    /* Attributes */

    public function isBlocked(): Attribute
    {
        return new Attribute(fn() => !!$this->blocked_reason);
    }

    public function state(): Attribute
    {
        return new Attribute(function () {
            if ($this->is_draft) {
                return RequirementState::DRAFT;
            }

            if ($this->is_blocked) {
                return RequirementState::BLOCKED;
            }

            if ($this->is_verified) {
                return RequirementState::VERIFIED;
            }

            $criteria = $this->relationLoaded('criteria') ? $this->criteria : $this->criteria()->get();

            return $criteria->isNotEmpty() && $criteria->doesntContain('is_complete', false)
                ? RequirementState::IMPLEMENTED
                : RequirementState::OPEN;
        });
    }

    public function name(): Attribute
    {
        return new Attribute(set: fn($value) => rtrim($value, '.?!'));
    }

    public function title(): Attribute
    {
        return new Attribute(function () {
            $locale = $this->feature->project->locale;

            $assigned = new Collection($this->assignments->pluck('actor')->filter());
            $actors = WeightedScope::sort($assigned)->pluck('name');

            if ($actors->isEmpty()) {
                $actors->push(__('Users', locale: $locale));
            }

            // We will try and use PHP 8.5's IntlListFormatter when available.
            // This has better support for languages that change the conjunction based on vowel sounds.
            if (class_exists(\IntlListFormatter::class)) {
                try {
                    $roles = (new \IntlListFormatter($locale))->format($actors->all());

                    if ($roles !== false) {
                        return $roles . ' ' . __('can', locale: $locale) . ' ' . $this->name;
                    }
                } catch (\IntlException|\ValueError) {
                    // Fall back to the simple method below.
                }
            }

            $last_actor = $actors->pop();

            return (!$actors->isEmpty() ? $actors->implode(', ') . ' ' . __('and', locale: $locale) . ' ' : '') . $last_actor . ' ' . __('can', locale: $locale) . ' ' . $this->name;
        });
    }

    /* Helpers */

    public function invalidateVerification(): void
    {
        if ($this->is_verified) {
            $this->markUnverified();
        }
    }

    public function markVerified(): void
    {
        $this->is_draft = false;
        $this->is_verified = true;
        $this->saveOrFail();
    }

    public function markUnverified(): void
    {
        $this->is_verified = false;
        $this->saveOrFail();
    }
}
