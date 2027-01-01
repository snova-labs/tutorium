<?php

declare(strict_types=1);

namespace Tests\Feature\Onboarding;

use App\Enums\WelcomeMessage;
use App\Models\Branch;
use App\Models\Course;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\WelcomeSequenceNotification;
use App\Services\OnboardingChecklist;
use App\Services\SampleDataService;
use App\Services\TenantProvisioner;
use App\Services\WelcomeSequence;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * SL-405. The sequence must answer "what have they done", never "how long has it been", so most
 * of these tests move the academy's data rather than the clock, and the ones that do move the
 * clock check that moving it alone changes nothing about what is said.
 */
final class WelcomeSequenceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->tenant = app(TenantProvisioner::class)->provision([
            'name' => 'Sample Academy',
            'owner_name' => 'Sample Owner',
            'owner_email' => 'owner@sample.test',
            'password' => 'a-long-enough-password',
            'timezone' => 'Europe/Amsterdam',
            'preset_code' => 'blank',
        ])['tenant'];
    }

    #[Test]
    public function the_first_message_names_the_step_they_are_actually_on(): void
    {
        $due = app(WelcomeSequence::class)->due($this->tenant);

        $this->assertSame(WelcomeMessage::Welcome, $due['message']);
        // Provisioning already made a brand and a branch, so neither is what they are told to do.
        $this->assertSame('course', $due['step']);
    }

    #[Test]
    public function a_step_already_done_is_never_what_the_academy_is_told_to_do(): void
    {
        // The failure this slice exists to prevent: "here is how to add your first class" landing
        // on somebody who already has one. Walk three weeks, doing real work partway through, and
        // check the invariant at every single step rather than only at the end.
        $sequence = app(WelcomeSequence::class);
        $checklists = app(OnboardingChecklist::class);
        $named = 0;

        for ($day = 0; $day < 20; $day++) {
            $this->travel($day === 0 ? 0 : 1)->days();

            $tenant = $this->tenant->refresh();
            $due = $sequence->due($tenant);

            if ($due !== null && $due['step'] !== null) {
                $step = collect($checklists->for($tenant)['steps'])->firstWhere('key', $due['step']);

                $this->assertFalse(
                    $step['done'],
                    "On day {$day} the sequence named '{$due['step']}', which was already done.",
                );
                $named++;
            }

            $sequence->sendDue();

            if ($day === 4) {
                app(SampleDataService::class)->load($this->tenant);
            }
        }

        // And it did speak, so the assertion above was not vacuous.
        $this->assertGreaterThan(0, $named);
    }

    #[Test]
    public function time_passing_on_its_own_does_not_change_what_is_said(): void
    {
        $sequence = app(WelcomeSequence::class);
        $sequence->sendDue();

        // Three weeks of silence. A day-numbered sequence would be well past "add your learners"
        // by now; this one is still on the step they never finished.
        $this->travel(21)->days();

        $due = $sequence->due($this->tenant->refresh());

        $this->assertSame(WelcomeMessage::Stalled, $due['message']);
        $this->assertSame('course', $due['step']);
    }

    #[Test]
    public function doing_the_step_retires_its_nudge(): void
    {
        $sequence = app(WelcomeSequence::class);
        $sequence->sendDue();

        $this->travel(3)->days();
        $sequence->sendDue();
        $this->assertContains('stalled:course', $this->tenant->refresh()->welcome_emails_sent);

        $this->addCourse('Beginners', 'BEG');

        $this->travel(3)->days();
        $due = $sequence->due($this->tenant->refresh());

        // Moved on, rather than repeating itself or going quiet.
        $this->assertNotSame('course', $due['step']);
    }

    #[Test]
    public function a_nudge_waits_for_them_to_actually_stop(): void
    {
        $sequence = app(WelcomeSequence::class);
        $sequence->sendDue();

        // Still working on it today: nothing to say.
        $this->assertNull($sequence->due($this->tenant->refresh()));

        $this->travel(1)->days();
        $this->assertNull($sequence->due($this->tenant->refresh()));

        $this->travel(2)->days();
        $this->assertSame(WelcomeMessage::Stalled, $sequence->due($this->tenant->refresh())['message']);
    }

    #[Test]
    public function steady_progress_is_never_nudged(): void
    {
        $sequence = app(WelcomeSequence::class);
        $sequence->sendDue();

        // A fortnight of slow but real work. The clock moves; so does the data.
        for ($week = 0; $week < 2; $week++) {
            $this->travel(5)->days();
            $this->addCourse('Course '.$week, 'CRS-'.$week);

            $this->assertNotSame(
                WelcomeMessage::Stalled,
                $sequence->due($this->tenant->refresh())['message'] ?? null,
                'Somebody working steadily was nudged for being slow.',
            );
        }
    }

    #[Test]
    public function reaching_the_register_is_announced_whatever_is_left_on_the_checklist(): void
    {
        app(SampleDataService::class)->load($this->tenant);

        $sequence = app(WelcomeSequence::class);
        $due = $sequence->due($this->tenant->refresh());

        $this->assertContains($due['message'], [WelcomeMessage::ReadyToTeach, WelcomeMessage::Finished]);
    }

    #[Test]
    public function the_sequence_ends_and_does_not_start_again(): void
    {
        app(SampleDataService::class)->load($this->tenant);
        $sequence = app(WelcomeSequence::class);

        // Run it out: every message it has to give, given this state.
        for ($i = 0; $i < 6; $i++) {
            $this->travel(3)->days();
            $sequence->sendDue();
        }

        $this->travel(60)->days();
        $this->assertNull($sequence->due($this->tenant->refresh()));
    }

    #[Test]
    public function each_message_is_sent_at_most_once(): void
    {
        $sequence = app(WelcomeSequence::class);

        $sequence->sendDue();
        $this->assertSame(['sent' => 0], $sequence->sendDue());

        $sent = $this->tenant->refresh()->welcome_emails_sent;
        $this->assertSame(array_values(array_unique($sent)), $sent);
    }

    #[Test]
    public function closing_the_checklist_stops_the_sequence(): void
    {
        app(OnboardingChecklist::class)->dismiss($this->tenant);

        $this->travel(10)->days();

        $this->assertNull(app(WelcomeSequence::class)->due($this->tenant->refresh()));
        $this->assertSame(['sent' => 0], app(WelcomeSequence::class)->sendDue());
    }

    #[Test]
    public function the_message_reaches_the_owner(): void
    {
        app(WelcomeSequence::class)->sendDue();

        Notification::assertSentTo(
            app(TenantContext::class)->runAs(
                $this->tenant,
                fn () => User::query()->orderBy('id')->firstOrFail(),
            ),
            WelcomeSequenceNotification::class,
        );
    }

    #[Test]
    public function a_cancelled_academy_is_left_alone(): void
    {
        app(TenantContext::class)->withoutScoping(
            fn () => $this->tenant->update(['status' => Tenant::STATUS_CANCELLED]),
        );

        $this->travel(10)->days();

        $this->assertSame(['sent' => 0], app(WelcomeSequence::class)->sendDue());
    }

    #[Test]
    public function the_message_reads_as_english_whatever_the_step_is_called(): void
    {
        // Step titles are a mix of noun phrases and instructions, and an earlier version spliced
        // them into "the next step is ...", which produced "the next step is add your learners".
        $imperative = (new WelcomeSequenceNotification(
            WelcomeMessage::Welcome, 'Add your learners', 'Type them in, or paste from a spreadsheet.', 5, 6,
        ))->toMail(new \stdClass);

        $this->assertContains(
            'Next: Add your learners — type them in, or paste from a spreadsheet.',
            $imperative->introLines,
        );

        $nounPhrase = (new WelcomeSequenceNotification(
            WelcomeMessage::Welcome, 'A course', 'What you teach, and how often you report on it.', 2, 6,
        ))->toMail(new \stdClass);

        $this->assertContains(
            'Next: A course — what you teach, and how often you report on it.',
            $nounPhrase->introLines,
        );
    }

    #[Test]
    public function the_last_message_says_it_is_the_last(): void
    {
        $mail = (new WelcomeSequenceNotification(WelcomeMessage::Finished, null, null, 6, 6))
            ->toMail(new \stdClass);

        $this->assertStringContainsString('last of these messages', implode(' ', $mail->outroLines));
    }

    private function addCourse(string $name, string $code): void
    {
        app(TenantContext::class)->runAs($this->tenant, function () use ($name, $code): void {
            Course::query()->create([
                'brand_id' => Branch::query()->orderBy('id')->firstOrFail()->brand_id,
                'name' => $name,
                'code' => $code,
                'audience' => 'kids',
            ]);
        });
    }
}
