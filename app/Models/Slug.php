<?php

namespace App\Models;

use App\Events\ProjectItemSaved;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Slug extends Model
{
    use HasFactory;

    protected $fillable = ['name'];

    protected static function booted(): void
    {
        $broadcast = function (Slug $slug): void {
            if ($slug->project) {
                broadcast(new ProjectItemSaved($slug->project))->toOthers();
            }
        };

        static::created($broadcast);
        static::updated($broadcast);
        static::deleted($broadcast);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
