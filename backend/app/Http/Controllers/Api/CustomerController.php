<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InvalidTransitionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateStatusRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Services\QueueService;
use App\Services\StatusTransitionService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function __construct(
        private readonly QueueService $queueService,
        private readonly StatusTransitionService $transitionService,
    ) {
    }

    /**
     * GET /api/customers
     * All customers (any status), most recently created first.
     */
    public function index(Request $request): JsonResponse
    {
        $asOf = $this->resolveAsOf($request);

        $customers = Customer::query()->orderByDesc('created_at')->orderByDesc('id')->get();

        return response()->json([
            'data' => CustomerResource::collection($customers)->map(
                fn (CustomerResource $resource) => $resource->toArray($request)
            ),
        ]);
    }

    /**
     * POST /api/customers
     * Add a customer to the queue.
     */
    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $customer = Customer::create([
            'name' => $request->validated('name'),
            'service_required' => $request->validated('service_required'),
            'arrival_at' => $request->validated('arrival_at')
                ? Carbon::parse($request->validated('arrival_at'))
                : now(),
            'original_priority' => $request->validated('original_priority'),
            'status' => Customer::STATUS_WAITING,
        ]);

        return response()->json([
            'data' => (new CustomerResource($customer))->toArray($request),
        ], 201);
    }

    /**
     * GET /api/queue
     * The ordered, calculated queue of Waiting customers only (Rule 5).
     * Accepts an optional ?as_of= ISO-8601 timestamp so the exact scenario
     * and threshold boundaries in the brief can be tested deterministically
     * (Rule 7) - normal operation omits it and uses the server clock.
     */
    public function queue(Request $request): JsonResponse
    {
        $asOf = $this->resolveAsOf($request);

        $ordered = $this->queueService->orderedQueue($asOf);

        $data = $ordered->values()->map(function (Customer $customer, int $index) use ($asOf, $request) {
            $resource = (new CustomerResource($customer, $asOf))->toArray($request);
            $resource['queue_position'] = $index + 1;

            return $resource;
        });

        return response()->json([
            'as_of' => $asOf->toIso8601String(),
            'data' => $data,
        ]);
    }

    /**
     * GET /api/queue/next
     * Who should be served next, or null if nobody is waiting.
     */
    public function next(Request $request): JsonResponse
    {
        $asOf = $this->resolveAsOf($request);
        $next = $this->queueService->next($asOf);

        return response()->json([
            'as_of' => $asOf->toIso8601String(),
            'data' => $next ? (new CustomerResource($next, $asOf))->toArray($request) : null,
        ]);
    }

    /**
     * PATCH /api/customers/{customer}/status
     * Update a customer's status, enforcing Rule 5 and Rule 6.
     */
    public function updateStatus(UpdateStatusRequest $request, Customer $customer): JsonResponse
    {
        try {
            $updated = $this->transitionService->transition($customer, $request->validated('status'));
        } catch (InvalidTransitionException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => (new CustomerResource($updated))->toArray($request),
        ]);
    }

    private function resolveAsOf(Request $request): Carbon
    {
        $asOf = $request->query('as_of');

        return $asOf ? Carbon::parse($asOf) : now();
    }
}
