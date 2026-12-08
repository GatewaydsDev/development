<?php

namespace App\Models\Concerns;

use App\Support\ClientPaymentViews;

trait UsesClientPaymentView
{
    public function getTable(): string
    {
        return ClientPaymentViews::table(parent::getTable());
    }
}
