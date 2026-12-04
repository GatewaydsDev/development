<?php

namespace App\Models\Concerns;

use App\Support\SupplierQuotationOverview;

trait UsesSupplierQuotationView
{
    public function getTable(): string
    {
        return SupplierQuotationOverview::table(parent::getTable());
    }
}
