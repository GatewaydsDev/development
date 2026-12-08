<?php

namespace App\Console\Commands;

use App\Services\ClientTermCharger;
use Illuminate\Console\Command;

class ChargeDueClientPaymentTerms extends Command
{
    protected $signature = 'payments:charge-due-terms';

    protected $description = 'Charge saved cards for payment terms that are due and set to run automatically';

    public function handle(ClientTermCharger $charger): int
    {
        $charged = $charger->chargeDue();
        $this->info('Charged '.$charged.' payment term'.($charged === 1 ? '' : 's').'.');

        return self::SUCCESS;
    }
}
