<?php

namespace App\Models\Concerns;

use App\Support\DailyOshaMeetingViews;

trait UsesDailyOshaMeetingView
{
    public function getTable(): string
    {
        return DailyOshaMeetingViews::table(parent::getTable());
    }
}
