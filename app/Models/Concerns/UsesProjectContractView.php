<?php

namespace App\Models\Concerns;

use App\Support\ProjectContractViews;

trait UsesProjectContractView
{
    public function getTable(): string
    {
        return ProjectContractViews::table(parent::getTable());
    }
}
