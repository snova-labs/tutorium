<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\People\LearnerColumns;
use Illuminate\Console\Command;

/**
 * Publish the learner column catalogue to the staff client.
 *
 * The catalogue lives in PHP because the exporter reads it. The interface needs the same list to
 * draw its table and its column chooser, and a second list written in TypeScript would be free
 * to disagree the moment either changed. This writes one file that both sides answer to, and a
 * test fails if it is out of date.
 */
final class LearnerColumnsCommand extends Command
{
    protected $signature = 'platform:learner-columns {--check : Fail if the written file is out of date}';

    protected $description = 'Write the learner column catalogue for the staff client to read';

    public const PATH = 'web/src/lib/learner-columns.generated.json';

    public function handle(): int
    {
        $path = base_path(self::PATH);
        $wanted = self::contents();

        if ($this->option('check')) {
            if (is_file($path) && file_get_contents($path) === $wanted) {
                $this->info('The learner column catalogue is up to date.');

                return self::SUCCESS;
            }

            $this->error('The learner column catalogue has changed. Run: php artisan platform:learner-columns');

            return self::FAILURE;
        }

        file_put_contents($path, $wanted);
        $this->info('Wrote '.self::PATH);

        return self::SUCCESS;
    }

    public static function contents(): string
    {
        return json_encode([
            'columns' => LearnerColumns::all(),
            'default' => LearnerColumns::DEFAULT,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
    }
}
