<?php

namespace OGame\Console\Commands\Scheduler;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use OGame\Services\AuctionService;

#[Description('Finish ended Auctioneer auctions (the item goes to the highest bidder) and start the hourly auction')]
#[Signature('ogamex:scheduler:process-auctions')]
class ProcessAuctions extends Command
{
    /**
     * Execute the console command. The Auctioneer page does the same lazily; both lock the auction row.
     */
    public function handle(AuctionService $auctionService): int
    {
        $auctionService->sync();

        return 0;
    }
}
