<?php

namespace App\Models\Concerns;

use App\Support\LeadViews;

trait UsesLeadView
{
    public function getTable(): string
    {
        return LeadViews::table(parent::getTable());
    }
}
