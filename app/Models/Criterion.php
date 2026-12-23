<?php

namespace App\Models;

use App\Casts\AsSqid;
use App\Models\Scopes\WeightedScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Znck\Eloquent\Relations\BelongsToThrough;
use Znck\Eloquent\Traits\BelongsToThrough as HasBelongsToThrough;

class Criterion extends Model
{
    use HasFactory;
    use Traits\BroadcastsActivity;
    use Traits\HasSqid;
    use Traits\Revisionable;
    use HasBelongsToThrough;

    protected $casts = [
        'is_complete' => 'boolean',
        'requirement_sqid' => AsSqid::class,
    ];

    protected $fillable = [
        'is_complete',
        'name',
        'requirement_id',
        'weight',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new WeightedScope());

        $invalidate = function (Criterion $criterion): void {
            $criterion->load('requirement')->requirement
                ?->setRelation('project', $criterion->project)
                ->invalidateVerification();
        };

        static::created($invalidate);
        static::updated($invalidate);
        static::deleted($invalidate);
    }

    /* Relations */

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(Requirement::class);
    }

    public function project(): BelongsToThrough
    {
        return $this->belongsToThrough(Project::class, [Feature::class, Requirement::class])
            ->withTrashed()
            ->withTrashed('features.deleted_at', 'requirements.deleted_at');
    }
}
