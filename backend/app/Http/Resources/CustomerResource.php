<?php

namespace App\Http\Resources;

use App\Models\Customer;
use App\Services\QueueService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    public function __construct($resource, private readonly ?\Carbon\CarbonInterface $asOf = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $asOf = $this->asOf ?? now();
        /** @var QueueService $queueService */
        $queueService = app(QueueService::class);

        $isWaiting = $this->status === Customer::STATUS_WAITING;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'service_required' => $this->service_required,
            'arrival_at' => $this->arrival_at->toIso8601String(),
            'original_priority' => $this->original_priority,
            'status' => $this->status,
            // Effective priority / waiting time are only meaningful while
            // Waiting (Rule 4) - null otherwise rather than a stale value.
            'effective_priority' => $isWaiting ? $queueService->effectivePriority($this->resource, $asOf) : null,
            'waiting_minutes' => $isWaiting ? $queueService->waitingMinutes($this->resource, $asOf) : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
