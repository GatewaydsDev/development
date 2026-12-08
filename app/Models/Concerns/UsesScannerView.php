<?php

namespace App\Models\Concerns;

use App\Support\ScannerViews;

trait UsesScannerView
{
    public function getTable(): string
    {
        return ScannerViews::table(parent::getTable());
    }
}
