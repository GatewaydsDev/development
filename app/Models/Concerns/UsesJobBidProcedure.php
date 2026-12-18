<?php

namespace App\Models\Concerns;

use App\Support\JobBidTrackerProcedure;
use Illuminate\Database\Eloquent\Builder;

trait UsesJobBidProcedure
{
    protected function performInsert(Builder $query)
    {
        if (! JobBidTrackerProcedure::active()) {
            return parent::performInsert($query);
        }

        if ($this->fireModelEvent('creating') === false) {
            return false;
        }

        if ($this->usesTimestamps()) {
            $this->updateTimestamps();
        }

        $id = JobBidTrackerProcedure::call(
            JobBidTrackerProcedure::procedureFor($this->getTable()),
            JobBidTrackerProcedure::INSERT,
            null,
            JobBidTrackerProcedure::payload($this),
        );
        $this->setAttribute($this->getKeyName(), $id);
        $this->exists = true;
        $this->wasRecentlyCreated = true;
        $this->fireModelEvent('created', false);

        return true;
    }

    protected function performUpdate(Builder $query)
    {
        if (! JobBidTrackerProcedure::active()) {
            return parent::performUpdate($query);
        }

        if ($this->fireModelEvent('updating') === false) {
            return false;
        }

        if ($this->usesTimestamps()) {
            $this->updateTimestamps();
        }

        $dirty = $this->getDirty();

        if ($dirty !== []) {
            JobBidTrackerProcedure::call(
                JobBidTrackerProcedure::procedureFor($this->getTable()),
                JobBidTrackerProcedure::UPDATE,
                (int) $this->getKey(),
                JobBidTrackerProcedure::payload($this, $dirty),
            );
            $this->syncChanges();
            $this->fireModelEvent('updated', false);
        }

        return true;
    }

    protected function performDeleteOnModel()
    {
        if (! JobBidTrackerProcedure::active()) {
            parent::performDeleteOnModel();

            return;
        }

        JobBidTrackerProcedure::call(
            JobBidTrackerProcedure::procedureFor($this->getTable()),
            JobBidTrackerProcedure::DELETE,
            (int) $this->getKey(),
            [],
        );
        $this->exists = false;
    }
}
