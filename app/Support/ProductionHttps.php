<?php

namespace App\Support;

use Illuminate\Support\Facades\URL;

class ProductionHttps
{
    public static function enforce(): void
    {
        if (app()->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
