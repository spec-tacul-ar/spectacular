<?php

namespace App\Models\Traits;

use App\Events\ProjectItemSaved;

trait TracksActivity
{
    protected function initializeTracksActivity(): void
    {
        $this->mergeCasts([
            'activity_at' => 'datetime',
        ]);
    }

    public function trackActivity()
    {
        $this->activity_at = now();

        // A quiet save also clears the dirty attributes of an enclosing save.
        if ($this->isDirty('activity_at')) {
            self::withoutTimestamps(fn() => $this->saveQuietly());

            if (!$this->trashed()) {
                broadcast(new ProjectItemSaved($this))->toOthers();
            }
        }

        $this->handleActivity();
    }

    protected function handleActivity()
    {
        // Override this to call trackActivity on parent(s)
    }
}
