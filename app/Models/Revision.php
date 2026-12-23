<?php

namespace App\Models;

use App\Casts\AsSqid;
use DateTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Revision extends Model
{
    use Traits\HasSqid;

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'account_id',
        'data',
        'is_ai',
        'project_id',
        'timestamp',
    ];

    protected function casts(): array
    {
        return [
            'account_sqid' => AsSqid::class,
            'data' => 'array',
            'is_ai' => 'boolean',
            'timestamp' => 'datetime',
        ];
    }

    public function revisionable(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeAfterRevision(Builder $query, Revision $revision): void
    {
        $timestamp = $this->fromDateTime($revision->timestamp);

        $query
            ->where('timestamp', '>', $timestamp)
            // When revisions share a timestamp, the higher ID comes later.
            ->orWhere(
                fn(Builder $query) => $query
                ->where('timestamp', $timestamp)
                ->where('id', '>', $revision->id),
            );
    }

    public function scopeAfterTime(Builder $query, DateTime $timestamp): void
    {
        // Format the timestamp explicitly to preserve microseconds in the query.
        $query->where('timestamp', '>', $this->fromDateTime($timestamp));
    }
}
