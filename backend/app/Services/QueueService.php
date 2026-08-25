<?php

namespace App\Services;

use App\Models\Customer;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * All queue-ordering and effective-priority logic lives here so that it is
 * calculated the same way everywhere (API responses, tests, the "who is
 * next" endpoint) and is never hard-coded or manually assigned.
 *
 * Every method accepts the point in time being assessed ($asOf) rather than
 * reading the clock itself (Rule 7), so the exact scenario in the brief -
 * and exact threshold boundaries - can be tested deterministically.
 */
class QueueService
{
    /** Lower number = served sooner. */
    private const PRIORITY_RANK = [
        Customer::PRIORITY_EMERGENCY => 0,
        Customer::PRIORITY_PRIORITY => 1,
        Customer::PRIORITY_NORMAL => 2,
    ];

    /**
     * Rule 3: waiting-time escalation.
     * Rule 4: effective priority is only meaningful while status is Waiting;
     * the clock runs from the original arrival timestamp and never resets.
     * Thresholds are inclusive ("greater than or equal to").
     */
    public function effectivePriority(Customer $customer, CarbonInterface $asOf): string
    {
        if ($customer->status !== Customer::STATUS_WAITING) {
            // Effective priority is not defined outside of Waiting; callers
            // that need a value for display should not call this for
            // non-waiting customers. Kept safe by returning the original.
            return $customer->original_priority;
        }

        $waitingMinutes = $this->waitingMinutes($customer, $asOf);

        return match ($customer->original_priority) {
            Customer::PRIORITY_EMERGENCY => Customer::PRIORITY_EMERGENCY,

            Customer::PRIORITY_PRIORITY => $waitingMinutes >= 45
                ? Customer::PRIORITY_EMERGENCY
                : Customer::PRIORITY_PRIORITY,

            Customer::PRIORITY_NORMAL => match (true) {
                $waitingMinutes >= 90 => Customer::PRIORITY_EMERGENCY,
                $waitingMinutes >= 60 => Customer::PRIORITY_PRIORITY,
                default => Customer::PRIORITY_NORMAL,
            },

            default => $customer->original_priority,
        };
    }

    /**
     * Rule 4: waiting time runs from the original arrival timestamp to the
     * point in time being assessed, and never resets.
     */
    public function waitingMinutes(Customer $customer, CarbonInterface $asOf): int
    {
        // Absolute difference in whole minutes. In normal operation
        // arrival_at is always at or before $asOf; abs() guards against
        // clock-skew edge cases without ever producing a negative wait.
        return (int) abs($customer->arrival_at->diffInMinutes($asOf));
    }

    /**
     * Rule 1 + Rule 2: the ordered queue of Waiting customers only.
     *
     * Sort order:
     *   1. effective priority (Emergency, then Priority, then Normal)
     *   2. original arrival date/time, earliest first
     *   3. record-creation order (id, which is assigned in strict
     *      insertion order by the database) as the final tie-break
     */
    public function orderedQueue(CarbonInterface $asOf): Collection
    {
        $customers = Customer::query()
            ->waiting()
            ->get()
            ->map(function (Customer $customer) use ($asOf) {
                $customer->setAttribute('effective_priority', $this->effectivePriority($customer, $asOf));
                $customer->setAttribute('waiting_minutes', $this->waitingMinutes($customer, $asOf));

                return $customer;
            })
            ->values()
            ->all();

        usort($customers, function (Customer $a, Customer $b) {
            $priorityComparison = self::PRIORITY_RANK[$a->effective_priority] <=> self::PRIORITY_RANK[$b->effective_priority];
            if ($priorityComparison !== 0) {
                return $priorityComparison;
            }

            $arrivalComparison = $a->arrival_at->getTimestamp() <=> $b->arrival_at->getTimestamp();
            if ($arrivalComparison !== 0) {
                return $arrivalComparison;
            }

            // Final tie-break: the database-generated id, assigned in
            // strict insertion (record-creation) order.
            return $a->id <=> $b->id;
        });

        return collect($customers);
    }

    /**
     * The single customer who should be served next, or null if nobody is
     * waiting.
     */
    public function next(CarbonInterface $asOf): ?Customer
    {
        return $this->orderedQueue($asOf)->first();
    }
}
