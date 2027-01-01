<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Models\ErrorEvent;
use App\Models\Operator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Reading the fault list without a log file: the console and the command (SL-414).
 */
final class ErrorConsoleTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = Operator::factory()->create(['name' => 'Sample Operator'])
            ->createToken('console', ['console'])->plainTextToken;
    }

    #[Test]
    public function the_console_lists_what_is_outstanding_most_recent_first(): void
    {
        ErrorEvent::factory()->create(['message' => 'Older.', 'last_seen_at' => now()->subHour()]);
        ErrorEvent::factory()->create(['message' => 'Newer.', 'last_seen_at' => now()]);
        ErrorEvent::factory()->create(['message' => 'Dealt with.', 'resolved_at' => now()]);

        $this->withToken($this->token)->getJson('/operator/v1/errors')
            ->assertOk()
            ->assertJsonCount(2, 'data.errors')
            ->assertJsonPath('data.errors.0.message', 'Newer.')
            ->assertJsonPath('data.errors.1.message', 'Older.')
            ->assertJsonPath('data.outstanding', 2);
    }

    #[Test]
    public function the_console_says_whether_it_is_recording_at_all(): void
    {
        config()->set('errors.enabled', false);

        // An empty list because recording is off and an empty list because nothing is wrong
        // look identical, and mean opposite things.
        $this->withToken($this->token)->getJson('/operator/v1/errors')
            ->assertOk()
            ->assertJsonPath('data.recording', false);
    }

    #[Test]
    public function a_fault_can_be_marked_dealt_with(): void
    {
        $event = ErrorEvent::factory()->create();

        $this->withToken($this->token)->postJson('/operator/v1/errors/'.$event->getKey().'/resolve')
            ->assertOk()
            ->assertJsonPath('data.resolved_at', fn ($v): bool => $v !== null);

        $this->assertNotNull($event->refresh()->resolved_at);
    }

    #[Test]
    public function the_fault_list_is_closed_to_anyone_without_an_operator_token(): void
    {
        $event = ErrorEvent::factory()->create();

        // It names files, lines and which academies are affected: a map of where this release
        // is weakest, which is not a customer's to read.
        $this->getJson('/operator/v1/errors')->assertUnauthorized();
        $this->postJson('/operator/v1/errors/'.$event->getKey().'/resolve')->assertUnauthorized();
    }

    #[Test]
    public function the_command_shows_what_is_outstanding(): void
    {
        ErrorEvent::factory()->create(['message' => 'The thing broke.']);

        $this->artisan('platform:errors')
            ->expectsOutputToContain('The thing broke.')
            ->assertSuccessful();
    }

    #[Test]
    public function the_command_says_so_when_there_is_nothing_to_show(): void
    {
        $this->artisan('platform:errors')->expectsOutputToContain('Nothing outstanding.')->assertSuccessful();
    }

    #[Test]
    public function the_command_can_mark_one_dealt_with(): void
    {
        $event = ErrorEvent::factory()->create();

        $this->artisan('platform:errors --resolve='.$event->getKey())->assertSuccessful();

        $this->assertNotNull($event->refresh()->resolved_at);
    }

    #[Test]
    public function marking_one_that_is_not_there_fails_rather_than_saying_nothing(): void
    {
        $this->artisan('platform:errors --resolve=9999')->assertFailed();
    }
}
