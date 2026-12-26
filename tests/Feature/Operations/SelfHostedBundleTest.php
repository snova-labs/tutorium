<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * SL-502: the install bundle, checked by the same suite as the code.
 *
 * Nothing here runs Docker. These are the mistakes that only show up on somebody else's server at
 * eight in the morning — a variable the compose file demands and the example file never mentions,
 * a tag that drifted to `latest`, a rollback path that restores half of what it should — and every
 * one of them is a text comparison that CI can make for free.
 */
final class SelfHostedBundleTest extends TestCase
{
    private const DIR = 'deploy/self-hosted';

    #[Test]
    public function every_required_variable_is_in_the_example_file(): void
    {
        $compose = $this->read('compose.yml');
        $example = $this->read('.env.example');

        preg_match_all('/\$\{([A-Z0-9_]+):\?/', $compose, $matches);
        $required = array_unique($matches[1]);

        $this->assertNotEmpty($required, 'compose.yml marks nothing as required, which cannot be right.');

        foreach ($required as $name) {
            // Compose refuses to start when one of these is missing. Somebody copying .env.example
            // must therefore find every one of them in it, even if the value is left blank.
            $this->assertMatchesRegularExpression(
                '/^'.preg_quote($name, '/').'=/m',
                $example,
                "compose.yml requires {$name}, but .env.example never mentions it.",
            );
        }
    }

    #[Test]
    public function both_images_are_pinned_to_the_same_explicit_tag(): void
    {
        $compose = $this->read('compose.yml');

        $this->assertStringContainsString('${API_IMAGE:-ghcr.io/snova-labs/tutorium-api}:${IMAGE_TAG:?', $compose);
        $this->assertStringContainsString('${WEB_IMAGE:-ghcr.io/snova-labs/tutorium-web}:${IMAGE_TAG}', $compose);

        // A moving tag means two servers running this file a week apart are not running the same
        // software, and neither can say which it has.
        $this->assertStringNotContainsString(':latest', $compose);
    }

    #[Test]
    public function the_migrate_step_goes_through_the_upgrade_command(): void
    {
        // Not `migrate --force` directly: that would skip the backup, and with it the only cheap
        // moment to change your mind.
        $this->assertStringContainsString('artisan platform:upgrade', $this->read('compose.yml'));
    }

    #[Test]
    public function the_database_is_not_reachable_from_outside_the_stack(): void
    {
        $compose = $this->read('compose.yml');
        $published = substr_count($compose, "\n    ports:");

        // Exactly one published port, and it is the staff client's. A MySQL port open on a school's
        // VM is how a self-hosted install becomes somebody else's data.
        $this->assertSame(1, $published, 'Only the web service should publish a port.');
        $this->assertStringContainsString('"${PORT:-8080}:3000"', $compose);
    }

    #[Test]
    public function both_scripts_are_executable_and_stop_at_the_first_error(): void
    {
        foreach (['install.sh', 'upgrade.sh'] as $script) {
            $path = base_path(self::DIR.'/'.$script);

            $this->assertTrue(is_executable($path), "{$script} is not executable, so ./{$script} will not run.");
            $this->assertStringContainsString('#!/usr/bin/env bash', $this->read($script));
            // Without this, a failed pull is followed cheerfully by everything after it.
            $this->assertStringContainsString('set -euo pipefail', $this->read($script));
        }
    }

    #[Test]
    public function every_failed_upgrade_puts_the_tag_back(): void
    {
        $upgrade = $this->read('upgrade.sh');

        // The two ways an upgrade can fail — the pull and the migrate — must both leave .env
        // describing what is actually running, or a later rollback walks the install forward into
        // the release it was backing out of.
        $this->assertSame(
            2,
            substr_count($upgrade, "\n  restore_tag\n"),
            'Each failure path in upgrade.sh must call restore_tag.',
        );

        // Guarded, not unconditional: re-running the release already installed would otherwise
        // record that release as the one to go back to, and lose the tag that could have helped.
        $this->assertMatchesRegularExpression(
            '/if \[ "\$target" != "\$current" \]; then\n  write_var PREVIOUS_IMAGE_TAG "\$current"\nfi/',
            $upgrade,
        );
    }

    #[Test]
    public function the_guide_documents_all_three_commands(): void
    {
        $guide = (string) file_get_contents(base_path('docs/SELF-HOSTED.md'));

        foreach (['./install.sh', './upgrade.sh', '--rollback', 'platform:verify'] as $needle) {
            $this->assertStringContainsString($needle, $guide, "docs/SELF-HOSTED.md never mentions {$needle}.");
        }
    }

    private function read(string $file): string
    {
        $path = base_path(self::DIR.'/'.$file);

        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
