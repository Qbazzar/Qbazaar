<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Actions\Reports\MakeReportAction;
use App\Enums\ReportCategory;
use App\Enums\ReportTarget;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Reports\MakeReportRequest;
use App\Http\Resources\Api\V1\Reports\ReportResource;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Abuse-reports submission endpoint.
 *
 * Filing is one endpoint. The reporter can follow their own reports
 * (`index`, `show`: status and outcome only, never staff notes); nobody
 * sees another user's reports, and the queue itself lives in the admin
 * panel, so the rate of incoming reports is not exposed.
 *
 * @group Reports
 */
class ReportsController extends Controller
{
    public function __construct(
        private readonly MakeReportAction $action,
    ) {}

    /**
     * GET /api/v1/account/reports — the caller's own reports, newest first.
     *
     * @authenticated
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return ReportResource::collection(
            Report::query()->where('reporter_id', $user->id)->latest()->latest('id')->paginate(20),
        );
    }

    /**
     * GET /api/v1/account/reports/{id} — one of the caller's own reports.
     * A report of someone else answers 404, like a missing one.
     *
     * @authenticated
     *
     * @throws DomainException
     */
    public function show(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $report = Report::query()->where('reporter_id', $user->id)->whereKey($id)->first()
            ?? throw new DomainException(ErrorCode::REPORT_NOT_FOUND);

        return response()->json((new ReportResource($report))->toArray($request));
    }

    /**
     * POST /api/v1/reports — file a report.
     *
     * The action emits domain errors (self-report, duplicate, missing
     * target) — those are caught by the global exception renderer and
     * shaped into the standard error envelope.
     *
     * @authenticated
     */
    public function store(MakeReportRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{target_type: string, target_id: string, category: string, description?: ?string} $data */
        $data = $request->validated();

        $report = $this->action->execute(
            $user,
            ReportTarget::from($data['target_type']),
            $data['target_id'],
            ReportCategory::from($data['category']),
            $data['description'] ?? null,
        );

        return response()
            ->json((new ReportResource($report))->toArray($request))
            ->setStatusCode(SymfonyResponse::HTTP_CREATED);
    }
}
