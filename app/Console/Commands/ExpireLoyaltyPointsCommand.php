<?php

namespace App\Console\Commands;

use App\Services\LoyaltyService;
use Illuminate\Console\Command;

class ExpireLoyaltyPointsCommand extends Command
{
    protected $signature = 'loyalty:expire-points';

    protected $description = 'Expire loyalty points whose earning batch has passed its expiry date';

    public function handle(): int
    {
        $count = LoyaltyService::expireDue();

        $this->info("Expired loyalty point batches: {$count}");

        return self::SUCCESS;
    }
}
