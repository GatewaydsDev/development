<?php

namespace App\Models\Concerns;

use App\Support\ContractSigningViews;

trait UsesContractSigningView
{
    public function getTable(): string
    {
        return ContractSigningViews::table(parent::getTable());
    }
}
