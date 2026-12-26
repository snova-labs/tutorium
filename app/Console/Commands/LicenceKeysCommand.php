<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Licensing\LicenceFile;
use Illuminate\Console\Command;

/**
 * Mint the release signing keypair (SL-503). Vendor side, run once per key.
 *
 * Printed rather than written anywhere: a secret key that a command quietly drops into a file is
 * a secret key that ends up committed. Whoever runs this has somewhere to put it, and this makes
 * them put it there deliberately.
 */
final class LicenceKeysCommand extends Command
{
    protected $signature = 'platform:licence-keys';

    protected $description = 'Generate an Ed25519 keypair for signing licences (vendor side, once per key)';

    public function handle(): int
    {
        [$public, $secret] = LicenceFile::keypair();

        $this->components->info('A new licence signing keypair. This is the only time the secret half is shown.');
        $this->newLine();

        $this->line('  Public  (ships with the release, and goes in every customer\'s .env):');
        $this->line('    LICENCE_PUBLIC_KEY='.$public);
        $this->newLine();
        $this->line('  Secret  (the issuing machine only — never a customer, never this repository):');
        $this->line('    LICENCE_SIGNING_KEY='.$secret);
        $this->newLine();

        $this->components->warn('Rotating this key does not invalidate licences already issued: a build only '
            .'verifies against the key it shipped with. Plan a rotation around a release, not around a Tuesday.');

        return self::SUCCESS;
    }
}
