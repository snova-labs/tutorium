<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Guardian;
use App\Models\Learner;
use App\Support\Portal\PortalSubject;
use App\Support\Settings\ResolutionScope;
use App\Support\Settings\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Who may be let into a portal, and with what.
 *
 * One address can be linked in more than one academy — a parent with a child at two schools that
 * both run on this platform, or a tutor's own children. Each link is a separate record in a
 * separate academy, so signing in opens as many portals as there are links, and never joins them:
 * nothing about academy A is visible from the session for academy B.
 */
final class PortalAccess
{
    /** How long a portal token lasts before the address has to be proved again. */
    public const TOKEN_HOURS = 24;

    public const ABILITY = 'portal';

    public function __construct(
        private readonly TenantContext $tenancy,
        private readonly SettingsResolver $settings,
        private readonly SignInCodes $codes,
    ) {}

    /**
     * Every link this address has, in every academy whose portal is open.
     *
     * Deliberately a search across academies: at sign-in there is no tenant yet, exactly as there
     * is none when a staff member signs in. It is the only query in the portal that crosses that
     * line, and what it returns is scoped to one academy from then on.
     *
     * @return Collection<int, PortalSubject&Model> every portal subject is a record of its own
     */
    public function subjectsFor(string $email): Collection
    {
        $email = mb_strtolower(trim($email));

        if ($email === '') {
            return new Collection;
        }

        return $this->tenancy->withoutScoping(function () use ($email): Collection {
            $guardians = Guardian::query()
                ->with('tenant')
                ->where(fn (Builder $q) => $q
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->orWhereRaw('LOWER(secondary_email) = ?', [$email]))
                ->get();

            $learners = Learner::query()
                ->with('tenant')
                ->whereRaw('LOWER(email) = ?', [$email])
                ->get();

            /** @var Collection<int, PortalSubject&Model> $subjects */
            $subjects = $guardians->concat($learners)
                ->filter(fn (PortalSubject $subject) => $this->isOpenTo($subject))
                // One sort key, so the order cannot drift: the record a code was sent against
                // has to be the same one it is checked against when the code comes back.
                ->sortBy(fn (PortalSubject $s) => sprintf(
                    '%010d-%s-%010d',
                    (int) ($s->portalTenant()?->getKey() ?? 0),
                    $s->portalKind()->value,
                    (int) $s->getKey(),
                ))
                ->values();

            return $subjects;
        });
    }

    /**
     * Whether this particular link may be used to sign in.
     *
     * Read as: the academy must have the portal on, a guardian must be in an academy that has
     * guardians at all, and a learner gets their own portal only where nobody else is receiving
     * their reports — the same rule that decides where a report is posted (SL-510). A child whose
     * parent is on the portal does not quietly get a second one of their own.
     */
    public function isOpenTo(PortalSubject $subject): bool
    {
        $tenant = $subject->portalTenant();

        if ($tenant === null || $subject->portalEmail() === null) {
            return false;
        }

        return $this->tenancy->runAs($tenant, function () use ($subject): bool {
            if (! $this->flag('portal.enabled')) {
                return false;
            }

            if ($subject instanceof Guardian) {
                return $this->flag('people.guardians_enabled');
            }

            return $subject instanceof Learner
                && $subject->guardians()->wherePivot('receives_reports', true)->doesntExist();
        });
    }

    /** Email a code to an address, if any link answers to it. Says nothing either way. */
    public function sendCode(string $email): void
    {
        $subject = $this->subjectsFor($email)->first();

        if ($subject !== null) {
            $this->codes->send($subject);
        }
    }

    /**
     * Check a code and return every portal it opens.
     *
     * The code is checked against one link — the first, which is the one it was sent against —
     * and proving the address proves it for every link that shares it: they are the same inbox,
     * and the academies' own records say they are the same person.
     *
     * @return Collection<int, PortalSubject&Model> empty when the code is wrong
     */
    public function verifyCode(string $email, string $code): Collection
    {
        $subjects = $this->subjectsFor($email);
        $first = $subjects->first();

        if ($first === null || ! $this->codes->verify($first, $code)) {
            return new Collection;
        }

        return $subjects;
    }

    /**
     * No fallback is passed on purpose.
     *
     * The resolver takes the caller's default ahead of the catalogue's, so passing one here would
     * quietly overrule config/settings.php — and the value that matters most, portal.enabled, is
     * deliberately false there. An academy that has never touched the setting must read as shut.
     */
    private function flag(string $key): bool
    {
        return (bool) $this->settings->get($key, ResolutionScope::tenant());
    }
}
