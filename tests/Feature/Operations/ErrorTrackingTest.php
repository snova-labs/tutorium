<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Models\ErrorEvent;
use App\Models\Operator;
use App\Notifications\ErrorAlertNotification;
use App\Support\Errors\ErrorTracker;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * Exceptions and failed jobs surface without anybody reading a log file (SL-414).
 */
final class ErrorTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config()->set('errors.enabled', true);
        config()->set('errors.alerts', true);
        config()->set('errors.webhook', null);
    }

    #[Test]
    public function a_fault_nobody_has_seen_alerts_the_operators(): void
    {
        $operator = Operator::factory()->create(['is_active' => true]);

        app(ErrorTracker::class)->record(new RuntimeException('The thing broke.'));

        $this->assertSame(1, ErrorEvent::query()->count());
        Notification::assertSentTo($operator, ErrorAlertNotification::class);
    }

    #[Test]
    public function an_operator_who_has_left_is_not_told(): void
    {
        $gone = Operator::factory()->create(['is_active' => false]);

        app(ErrorTracker::class)->record(new RuntimeException('The thing broke.'));

        Notification::assertNotSentTo($gone, ErrorAlertNotification::class);
    }

    #[Test]
    public function the_same_fault_is_one_row_with_a_count(): void
    {
        $tracker = app(ErrorTracker::class);

        for ($i = 0; $i < 5; $i++) {
            $tracker->record($this->thrownAt('The thing broke.'));
        }

        $this->assertSame(1, ErrorEvent::query()->count());
        $this->assertSame(5, (int) ErrorEvent::query()->value('occurrences'));
    }

    #[Test]
    public function a_flood_of_one_fault_does_not_send_a_flood_of_alerts(): void
    {
        Operator::factory()->create(['is_active' => true]);
        $tracker = app(ErrorTracker::class);

        for ($i = 0; $i < 50; $i++) {
            $tracker->record($this->thrownAt('The thing broke.'));
        }

        // One message, not fifty. The point of the window: a broken endpoint under load would
        // otherwise bury every other alert, including the next new fault.
        Notification::assertCount(1);
    }

    #[Test]
    public function a_new_fault_is_still_heard_through_a_flood_of_an_old_one(): void
    {
        Operator::factory()->create(['is_active' => true]);
        $tracker = app(ErrorTracker::class);

        for ($i = 0; $i < 50; $i++) {
            $tracker->record($this->thrownAt('The old thing broke.'));
        }

        Notification::assertCount(1);

        // Rate limiting that silenced this would be worse than no alerting, because it would
        // look like it was working.
        $tracker->record(new RuntimeException('Something else entirely.'));

        Notification::assertCount(2);
    }

    #[Test]
    public function the_window_opens_again_so_a_fault_that_is_still_running_is_repeated(): void
    {
        Operator::factory()->create(['is_active' => true]);
        config()->set('errors.repeat_after_minutes', 60);
        $tracker = app(ErrorTracker::class);

        $tracker->record($this->thrownAt('The thing broke.'));
        Notification::assertCount(1);

        $this->travel(61)->minutes();
        $tracker->record($this->thrownAt('The thing broke.'));

        // Nobody fixed it in an hour, so it is said again: silence after one message would
        // read as resolved.
        Notification::assertCount(2);
    }

    #[Test]
    public function two_different_faults_are_two_rows(): void
    {
        $tracker = app(ErrorTracker::class);

        $tracker->record(new RuntimeException('One.'));
        $tracker->record(new RuntimeException('Two.'));

        $this->assertSame(2, ErrorEvent::query()->count());
    }

    #[Test]
    public function the_same_fault_about_different_records_is_one_row(): void
    {
        $tracker = app(ErrorTracker::class);

        // "No query results for model [Learner] 41" and the same for 42 are one bug. Keying on
        // the message would file them as two and hide how often it is really happening.
        $line = __LINE__ + 2;
        foreach ([41, 42, 43] as $id) {
            $tracker->record(new RuntimeException('No query results for model [Learner] '.$id));
        }

        $this->assertSame(1, ErrorEvent::query()->count());
        $this->assertSame(3, (int) ErrorEvent::query()->value('occurrences'));
        $this->assertSame($line, (int) ErrorEvent::query()->value('line'));
    }

    #[Test]
    public function a_message_carrying_somebody_s_details_is_not_stored_as_it_came(): void
    {
        app(ErrorTracker::class)->record(new RuntimeException(
            'Could not deliver to parent@example.test with token abcdefghijklmnopqrstuvwxyz0123456789',
        ));

        $message = (string) ErrorEvent::query()->value('message');

        // The table is read by operators across every academy, so it keeps the shape of the
        // message, not a guardian's address or a live token.
        $this->assertStringNotContainsString('parent@example.test', $message);
        $this->assertStringNotContainsString('abcdefghijklmnopqrstuvwxyz0123456789', $message);
        $this->assertStringContainsString('[email]', $message);
        $this->assertStringContainsString('[redacted]', $message);
    }

    #[Test]
    public function a_fault_that_happens_again_comes_back_to_the_list(): void
    {
        $tracker = app(ErrorTracker::class);
        $tracker->record($this->thrownAt('The thing broke.'));

        ErrorEvent::query()->update(['resolved_at' => now()]);
        $this->assertSame(0, ErrorEvent::query()->whereNull('resolved_at')->count());

        $tracker->record($this->thrownAt('The thing broke.'));

        // It was not resolved after all, whatever anybody marked. A list that says otherwise
        // while the same fault runs is worse than no list.
        $this->assertSame(1, ErrorEvent::query()->whereNull('resolved_at')->count());
    }

    #[Test]
    public function recording_never_throws_over_the_thing_it_is_recording(): void
    {
        // The database is one of the things that breaks. If the tracker threw here, it would
        // replace the real fault with its own and the original would be lost.
        ErrorEvent::query()->getConnection()->statement('DROP TABLE error_events');

        $result = app(ErrorTracker::class)->record(new RuntimeException('The thing broke.'));

        $this->assertNull($result);
    }

    #[Test]
    public function an_install_can_point_at_its_own_endpoint_instead(): void
    {
        // An explicit stub rather than a bare Http::fake(): the bare form spends five seconds
        // per run here, and the point of the test is the payload, not the transport.
        Http::fake(['*' => Http::response('', 200)]);
        config()->set('errors.webhook', 'https://alerts.example.test/hook');

        app(ErrorTracker::class)->record(new RuntimeException('The thing broke.'));

        Http::assertSent(fn ($request): bool => $request->url() === 'https://alerts.example.test/hook'
            && $request['exception'] === RuntimeException::class);
    }

    #[Test]
    public function a_webhook_that_is_down_does_not_take_the_request_with_it(): void
    {
        Http::fake(fn () => throw new RuntimeException('Connection refused'));
        config()->set('errors.webhook', 'https://alerts.example.test/hook');

        $event = app(ErrorTracker::class)->record(new RuntimeException('The thing broke.'));

        // Recorded and stamped regardless: the fault we were told about matters more than the
        // endpoint we could not reach.
        $this->assertNotNull($event);
        $this->assertNotNull($event->refresh()->alerted_at);
    }

    #[Test]
    public function an_exception_the_application_reports_is_recorded_without_anybody_asking(): void
    {
        // Through report(), the way the application actually raises one — not by calling the
        // tracker. The wiring in bootstrap/app.php is the whole feature: a tracker nothing
        // calls records nothing.
        report(new RuntimeException('The thing broke.'));

        $this->assertSame(1, ErrorEvent::query()->count());
        $this->assertSame(ErrorEvent::EXCEPTION, (string) ErrorEvent::query()->value('kind'));
    }

    #[Test]
    public function an_install_that_wants_none_of_this_records_nothing(): void
    {
        config()->set('errors.enabled', false);

        report(new RuntimeException('The thing broke.'));

        // Off means off at the wiring, so an install that has turned it off is not paying for
        // a write on every exception.
        $this->assertSame(0, ErrorEvent::query()->count());
    }

    #[Test]
    public function a_fault_in_a_command_is_not_labelled_as_a_web_request(): void
    {
        // Tests run in the console, which is the point: labelling this "GET /" would send
        // whoever is diagnosing a nightly command to the home page to look for it.
        report(new RuntimeException('From a command.'));

        $origin = (string) ErrorEvent::query()->value('origin');

        // "console" under the test runner, whose argv[1] is a flag; "artisan platform:welcome"
        // when a real command raises one. Either way, not a request that never happened.
        $this->assertStringStartsNotWith('GET ', $origin);
        $this->assertContains($origin, ['console', 'artisan '.($_SERVER['argv'][1] ?? '')]);
    }

    #[Test]
    public function a_fault_in_a_request_is_labelled_with_its_route(): void
    {
        Route::get('sample/{id}', fn () => throw new RuntimeException('From a request.'));

        $this->getJson('/sample/41');
        $this->getJson('/sample/42');

        // The route pattern, not the path: two learners hitting the same broken page are one
        // fault, and a list with a row per id would bury everything else.
        $this->assertSame(1, ErrorEvent::query()->count());
        $this->assertSame('GET sample/{id}', (string) ErrorEvent::query()->value('origin'));
    }

    #[Test]
    public function a_job_that_dies_is_recorded_beside_the_exceptions(): void
    {
        $job = $this->job('App\\Jobs\\GenerateReportJob');

        // A failed job says nothing to anybody by itself: the work is simply gone. The point of
        // recording it here is that both kinds of fault end up in one list.
        event(new JobFailed('database', $job, new RuntimeException('The report never rendered.')));

        $event = ErrorEvent::query()->sole();

        $this->assertSame(ErrorEvent::FAILED_JOB, $event->kind);
        $this->assertSame('App\\Jobs\\GenerateReportJob', $event->origin);
    }

    #[Test]
    public function one_dead_job_is_one_row_even_though_the_worker_tells_us_twice(): void
    {
        $job = $this->job('App\\Jobs\\GenerateReportJob');
        $exception = new RuntimeException('The report never rendered.');

        // What a real worker does: it fails the job, then reports the same exception. Without
        // deduplication that is two rows, two alerts, and a wrong count of how many distinct
        // things are broken.
        event(new JobFailed('database', $job, $exception));
        report($exception);

        $event = ErrorEvent::query()->sole();

        // The row that knows which job it was is the one worth keeping.
        $this->assertSame(ErrorEvent::FAILED_JOB, $event->kind);
        $this->assertSame('App\\Jobs\\GenerateReportJob', $event->origin);
        $this->assertSame(1, $event->occurrences);
    }

    #[Test]
    public function the_same_failure_in_two_different_jobs_stays_two_rows(): void
    {
        foreach (['App\\Jobs\\GenerateReportJob', 'App\\Jobs\\SendInvoiceJob'] as $name) {
            $job = $this->job($name);

            // Same exception, same line, different job. Folding these together would hide one
            // of two broken features behind the other.
            event(new JobFailed('database', $job, new RuntimeException('Shared helper blew up.')));
        }

        $this->assertSame(2, ErrorEvent::query()->count());
    }

    /** A job double that knows only its own name, which is all the listener reads. */
    private function job(string $name): Job
    {
        $job = Mockery::mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn($name);

        /** @var Job $job */
        return $job;
    }

    private function thrownAt(string $message): RuntimeException
    {
        // Built on one line so every call shares a file and line, which is what a fingerprint
        // is made of.
        return new RuntimeException($message);
    }
}
