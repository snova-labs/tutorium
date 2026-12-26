<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operator;

use App\Models\IssuedLicence;
use App\Services\LicenceIssuer;
use App\Support\Licensing\LicenceProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * Issuing licences to self-hosted customers (SL-503).
 *
 * The console's half of the bargain in docs/SELF-HOSTED-LICENCE.md: a customer, a cap, two dates
 * and a set of features, signed with the release key and handed over as a file.
 */
final class LicenceController
{
    public function __construct(private readonly LicenceIssuer $issuer) {}

    /** What we have issued, soonest to expire first: the renewals worth chasing are at the top. */
    public function index(Request $request): JsonResponse
    {
        $licences = IssuedLicence::query()
            ->when($request->filled('q'), fn ($q) => $q->where('licensee', 'like', '%'.$request->string('q').'%'))
            ->when($request->boolean('expiring'), fn ($q) => $q->whereDate('expires_on', '<=', now()->addDays(60)))
            ->orderBy('expires_on')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => [
                'licences' => $licences->map(fn (IssuedLicence $l): array => $l->toSummary())->values(),
                'total' => $licences->count(),
                // Shown so that whoever is issuing can see at a glance which key this console
                // signs with, and catch a machine still holding last year's.
                'signing_key_configured' => config('licence.signing_key') !== '',
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'licensee' => ['required', 'string', 'max:160'],
            'tenant_id' => ['nullable', 'integer', 'exists:tenants,id'],
            'issued_on' => ['required', 'date'],
            // after_or_equal rather than after: a one-day licence is a legitimate thing to issue
            // for a trial or a demonstration.
            'expires_on' => ['required', 'date', 'after_or_equal:issued_on'],
            'max_learners' => ['nullable', 'integer', 'min:1'],
            // Named, not listed. A licence's features are read back by name on the customer's
            // server (array_key_exists($key, $features)), so ["sso"] would sign cleanly, verify
            // cleanly, show in this console as granted, and grant nothing at all: the keys on the
            // other side would be 0 and 1. The shape is the whole meaning here, so it is checked.
            'features' => ['nullable', 'array', self::namedFeatures(...)],
            'features.*' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $licence = $this->issuer->issue($validated, $request->user('operator'));
            $this->issuer->verify($licence);
        } catch (RuntimeException|LicenceProblem $e) {
            // 503 rather than 500: the request was fine, this machine is not set up to answer it.
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json([
            'data' => [
                'licence' => $licence->toSummary(),
                'file_name' => $licence->fileName(),
                'download' => route('operator.licences.download', $licence->licence_id),
            ],
        ], 201);
    }

    public function show(string $licenceId): JsonResponse
    {
        $licence = $this->find($licenceId);

        return response()->json([
            'data' => [
                'licence' => $licence->toSummary(),
                'issued_by' => $licence->issuedBy?->name,
                'file_name' => $licence->fileName(),
                'download' => route('operator.licences.download', $licence->licence_id),
            ],
        ]);
    }

    /**
     * The file itself — the same bytes that were signed.
     *
     * Re-signing identical claims would produce a different file, and a customer comparing the
     * one they were sent twice should not find two different things.
     */
    public function download(string $licenceId): Response
    {
        $licence = $this->find($licenceId);

        return response($this->issuer->verify($licence), 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="'.$licence->fileName().'"',
        ]);
    }

    /**
     * Features must be named rather than listed.
     *
     * A list is the natural mistake and the silent one: it signs, it verifies, and this console
     * reports it as granted, while the customer's install looks each feature up by name and finds
     * keys 0 and 1. Nobody learns otherwise until they say a feature they paid for is off.
     */
    private static function namedFeatures(string $attribute, mixed $value, callable $fail): void
    {
        foreach (array_keys((array) $value) as $key) {
            if (! is_string($key) || $key === '') {
                $fail('Features must be named, as {"sso": true}. A list of names would grant nothing.');

                return;
            }
        }
    }

    private function find(string $licenceId): IssuedLicence
    {
        return IssuedLicence::query()->where('licence_id', $licenceId)->firstOrFail();
    }
}
