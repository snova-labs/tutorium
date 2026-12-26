<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\StoreLearnerRequest;
use App\Http\Requests\Api\V1\UpdateLearnerRequest;
use App\Http\Resources\LearnerResource;
use App\Models\Batch;
use App\Models\Learner;
use App\Services\EnrollmentService;
use App\Services\GuardianService;
use App\Services\LearnerService;
use App\Support\People\DuplicateCandidate;
use App\Support\People\DuplicateDetector;
use App\Support\People\LearnerColumns;
use App\Support\People\LearnerIndexQuery;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class LearnerController
{
    public function __construct(
        private readonly LearnerService $learners,
        private readonly GuardianService $guardians,
        private readonly EnrollmentService $enrollments,
        private readonly DuplicateDetector $duplicates,
        private readonly LearnerIndexQuery $listing,
        private readonly TenantContext $tenancy,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('viewAny', Learner::class), 403);

        $learners = $this->listing->build($request, $request->user())->paginate(25);

        // The catalogue travels with the list so the interface builds its table and its column
        // chooser from the same columns the exporter writes, rather than a copy of them.
        return LearnerResource::collection($learners)->additional([
            'columns' => LearnerColumns::all(),
            'default_columns' => LearnerColumns::DEFAULT,
        ]);
    }

    /**
     * The list as a file: the same rows, the same order, the columns the person chose.
     *
     * Everything the screen filtered by is honoured because the query is the same one, and the
     * teacher scoping inside it is honoured for the same reason. Streamed rather than built in
     * memory, and walked in chunks, so a roll of any size leaves at most a few hundred learners
     * loaded at once.
     */
    public function export(Request $request): StreamedResponse
    {
        // Two permissions, because they are two different things. A teacher may look up any
        // learner they teach; carrying the roll out of the building as a file is what
        // data.export governs, and the role catalogue already withholds it from them.
        abort_unless(
            $request->user()->can('viewAny', Learner::class) && $request->user()->can('data.export'),
            403,
        );

        $validated = $request->validate([
            'columns' => ['nullable', 'array'],
            'columns.*' => ['string', Rule::in(LearnerColumns::keys())],
        ]);

        /** @var list<string>|null $chosen */
        $chosen = $validated['columns'] ?? null;
        $columns = LearnerColumns::resolve($chosen);
        $catalogue = LearnerColumns::all();
        $query = $this->listing->build($request, $request->user());

        // The callback below runs after the request has been handed back, by which point the
        // middleware that put this academy in scope has long since run its course. Carrying the
        // tenant in and entering it again is what keeps the file from coming back empty — and,
        // worse, is what would stop a future change from reading across academies here.
        $tenant = $this->tenancy->require();
        $filename = 'learners-'.now()->toDateString().'.csv';

        return response()->streamDownload(function () use ($tenant, $query, $columns, $catalogue): void {
            $handle = fopen('php://output', 'wb');

            // A spreadsheet opening a UTF-8 file without this reads the first name with an
            // accent in it as mojibake, and the academy concludes the export is broken.
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_map(fn (string $key) => $catalogue[$key], $columns));

            $this->tenancy->runAs($tenant, function () use ($query, $handle, $columns): void {
                $query->chunkById(500, function ($learners) use ($handle, $columns): void {
                    foreach ($learners as $learner) {
                        fputcsv($handle, array_map(
                            fn (string $key) => LearnerColumns::value($learner, $key),
                            $columns,
                        ));
                    }
                });
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Create a learner, optionally with a guardian and an immediate enrollment.
     *
     * Possible duplicates are returned as a 409 with the matches rather than being created
     * silently or refused outright. Two children in one family genuinely can share a name, so the
     * decision belongs to the person at the desk — but they should be shown what already exists
     * before they make it.
     */
    public function store(StoreLearnerRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (! $request->boolean('force')) {
            $matches = $this->duplicates->check(
                $data['legal_name'],
                $data['guardian']['email'] ?? null,
                $data['guardian']['phone'] ?? null,
                isset($data['date_of_birth']) ? new \DateTimeImmutable($data['date_of_birth']) : null,
            );

            if ($matches->isNotEmpty()) {
                return response()->json([
                    'message' => 'This may already be someone you have on file.',
                    'data' => [
                        'possible_duplicates' => $matches->map(fn (DuplicateCandidate $c) => $c->toArray()),
                        'to_continue' => 'Send the same request again with "force": true.',
                    ],
                ], 409);
            }
        }

        $learner = DB::transaction(function () use ($data): Learner {
            $learner = $this->learners->create(collect($data)->except(['guardian', 'batch_id', 'force'])->all());

            if (! empty($data['guardian'])) {
                $this->guardians->attachOrCreate(
                    $learner,
                    Arr::except(Arr::wrap($data['guardian']), 'receives_reports'),
                    isPrimary: true,
                    receivesReports: $data['guardian']['receives_reports'] ?? true,
                );
            }

            if (! empty($data['batch_id'])) {
                $this->enrollments->enroll($learner, Batch::query()->findOrFail($data['batch_id']));
            }

            return $learner;
        });

        return (new LearnerResource($learner->load(['status', 'guardians', 'enrollments.status'])))
            ->response()->setStatusCode(201);
    }

    public function show(Request $request, Learner $learner): LearnerResource
    {
        abort_unless($request->user()->can('view', $learner), 403);

        return new LearnerResource(
            $learner->load(['status', 'guardians.relationType', 'enrollments.status', 'enrollments.batch']),
        );
    }

    public function update(UpdateLearnerRequest $request, Learner $learner): LearnerResource
    {
        return new LearnerResource(
            $this->learners->update($learner, $request->validated())->load(['status', 'guardians']),
        );
    }

    public function destroy(Request $request, Learner $learner): JsonResponse
    {
        abort_unless($request->user()->can('archive', $learner), 403);

        // Archiving, not deleting: the reports already sent home were built on this history.
        $learner->delete();

        return response()->json([
            'data' => ['message' => $learner->displayName().' archived. Every record is kept.'],
        ]);
    }
}
