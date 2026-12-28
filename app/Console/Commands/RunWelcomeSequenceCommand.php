<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\WelcomeSequence;
use Illuminate\Console\Command;

final class RunWelcomeSequenceCommand extends Command
{
    protected $signature = 'platform:welcome';

    protected $description = 'Send the welcome message each academy is due, judged by what they have set up';

    public function handle(WelcomeSequence $sequence): int
    {
        $this->table(['Welcome messages sent'], [[$sequence->sendDue()['sent']]]);

        return self::SUCCESS;
    }
}
