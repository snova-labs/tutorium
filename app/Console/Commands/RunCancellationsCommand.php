<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Command;

final class RunCancellationsCommand extends Command
{
    protected $signature = 'platform:cancellations';

    protected $description = 'End the subscriptions whose cancelled period has run out, and start their retention clock';

    public function handle(SubscriptionService $subscriptions): int
    {
        $result = $subscriptions->endDueCancellations();

        $this->table(['Cancellations taking effect'], [[$result['ended']]]);

        return self::SUCCESS;
    }
}
