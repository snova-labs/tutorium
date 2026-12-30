<?php

declare(strict_types=1);

namespace App\Support\People;

use App\Models\Learner;

/**
 * The columns a learner list can show, and what each one holds.
 *
 * One catalogue, published to the interface and read by the exporter, because SL-412 asks that an
 * export match the screen "including column choices" — and a second list of columns written in
 * the interface would be free to disagree with this one the moment either changed.
 *
 * A key is a promise: once an academy has a saved view or a bookmarked URL naming it, renaming it
 * silently drops the column. Add rather than rename.
 */
final class LearnerColumns
{
    /** Shown when the person has chosen nothing: what the list always showed. */
    public const DEFAULT = ['number', 'name', 'guardian', 'status'];

    /**
     * Every column, in the order they appear when all are chosen.
     *
     * @return array<string, string> key => heading
     */
    public static function all(): array
    {
        return [
            'number' => 'Number',
            'name' => 'Name',
            'legal_name' => 'Legal name',
            'date_of_birth' => 'Date of birth',
            'email' => 'Email',
            'phone' => 'Phone',
            'guardian' => 'Main guardian',
            'guardian_email' => 'Main guardian email',
            'status' => 'Status',
            'status_changed_on' => 'Status changed on',
            'country' => 'Country',
            'home_timezone' => 'Home timezone',
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /**
     * The chosen columns, in catalogue order, falling back to the default set.
     *
     * Ordered here rather than as asked for: a column's place in the list is part of what the
     * catalogue means, and two people exporting the same columns should get the same file.
     *
     * @param list<string>|null $chosen
     * @return list<string>
     */
    public static function resolve(?array $chosen): array
    {
        if ($chosen === null || $chosen === []) {
            return self::DEFAULT;
        }

        return array_values(array_filter(self::keys(), fn (string $key) => in_array($key, $chosen, true)));
    }

    /** One cell, as text. Never null: a blank cell says "nothing recorded" without ambiguity. */
    public static function value(Learner $learner, string $key): string
    {
        $guardian = $learner->relationLoaded('guardians') ? $learner->guardians->first() : null;

        return match ($key) {
            'number' => (string) $learner->number,
            'name' => $learner->displayName(),
            'legal_name' => (string) $learner->legal_name,
            'date_of_birth' => $learner->date_of_birth?->toDateString() ?? '',
            'email' => (string) $learner->email,
            'phone' => (string) $learner->phone,
            'guardian' => (string) ($guardian->name ?? ''),
            'guardian_email' => (string) ($guardian->email ?? ''),
            'status' => (string) ($learner->status->name ?? ''),
            'status_changed_on' => $learner->status_changed_on?->toDateString() ?? '',
            'country' => (string) $learner->country,
            'home_timezone' => (string) $learner->home_timezone,
            default => '',
        };
    }
}
