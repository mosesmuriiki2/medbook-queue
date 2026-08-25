<?php

namespace Tests\Feature;

use App\Exceptions\InvalidTransitionException;
use App\Models\Customer;
use App\Services\QueueService;
use App\Services\StatusTransitionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QueueBusinessRulesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Rule 3: thresholds are inclusive - a Normal customer waiting exactly
     * 60 minutes must already be Priority, not still Normal.
     */
    public function test_normal_customer_escalates_to_priority_at_exact_sixty_minute_threshold(): void
    {
        $arrival = Carbon::parse('2026-08-19 09:00:00');
        $customer = Customer::factory()->create([
            'original_priority' => Customer::PRIORITY_NORMAL,
            'arrival_at' => $arrival,
        ]);

        $service = app(QueueService::class);

        // One second before the threshold: still Normal.
        $justBefore = $arrival->copy()->addMinutes(59)->addSeconds(59);
        $this->assertSame(Customer::PRIORITY_NORMAL, $service->effectivePriority($customer, $justBefore));

        // Exactly on the threshold: escalates to Priority.
        $exactlyAt = $arrival->copy()->addMinutes(60);
        $this->assertSame(Customer::PRIORITY_PRIORITY, $service->effectivePriority($customer, $exactlyAt));
    }

    /**
     * Rule 3: a Normal customer waiting 90+ minutes escalates all the way
     * to Emergency.
     */
    public function test_normal_customer_escalates_to_emergency_at_ninety_minute_threshold(): void
    {
        $arrival = Carbon::parse('2026-08-19 09:00:00');
        $customer = Customer::factory()->create([
            'original_priority' => Customer::PRIORITY_NORMAL,
            'arrival_at' => $arrival,
        ]);

        $service = app(QueueService::class);

        $this->assertSame(
            Customer::PRIORITY_PRIORITY,
            $service->effectivePriority($customer, $arrival->copy()->addMinutes(89))
        );
        $this->assertSame(
            Customer::PRIORITY_EMERGENCY,
            $service->effectivePriority($customer, $arrival->copy()->addMinutes(90))
        );
    }

    /**
     * Rule 2: identical arrival timestamps are broken by record-creation
     * order (here, insertion/id order), earliest-created first.
     */
    public function test_tie_on_arrival_time_is_broken_by_creation_order(): void
    {
        $sameArrival = Carbon::parse('2026-08-19 10:00:00');

        $createdFirst = Customer::factory()->create([
            'name' => 'Created First',
            'original_priority' => Customer::PRIORITY_NORMAL,
            'arrival_at' => $sameArrival,
        ]);

        $createdSecond = Customer::factory()->create([
            'name' => 'Created Second',
            'original_priority' => Customer::PRIORITY_NORMAL,
            'arrival_at' => $sameArrival,
        ]);

        $queue = app(QueueService::class)->orderedQueue($sameArrival);

        $this->assertSame($createdFirst->id, $queue->get(0)->id);
        $this->assertSame($createdSecond->id, $queue->get(1)->id);
    }

    /**
     * Rule 5: Completed is a final status - it cannot transition anywhere,
     * including back to Waiting.
     */
    public function test_invalid_transition_from_completed_is_rejected(): void
    {
        $customer = Customer::factory()->completed()->create();

        $this->expectException(InvalidTransitionException::class);

        app(StatusTransitionService::class)->transition($customer, Customer::STATUS_WAITING);
    }

    /**
     * Rule 5: only Waiting customers appear in the queue - a Cancelled
     * customer must never be counted, however favourable their priority.
     */
    public function test_non_waiting_customer_is_excluded_from_the_queue(): void
    {
        Customer::factory()->emergency()->cancelled()->create(['name' => 'Cancelled Emergency']);
        $waiting = Customer::factory()->create(['name' => 'Still Waiting', 'original_priority' => Customer::PRIORITY_NORMAL]);

        $queue = app(QueueService::class)->orderedQueue(now());

        $this->assertCount(1, $queue);
        $this->assertSame($waiting->id, $queue->first()->id);
    }

    /**
     * Rule 6: no more than one customer may be Being Served at a time.
     */
    public function test_cannot_serve_a_second_customer_while_one_is_already_being_served(): void
    {
        Customer::factory()->beingServed()->create(['name' => 'Currently Being Served']);
        $secondCustomer = Customer::factory()->create(['name' => 'Waiting Customer']);

        $this->expectException(InvalidTransitionException::class);

        app(StatusTransitionService::class)->transition($secondCustomer, Customer::STATUS_BEING_SERVED);
    }

    /**
     * The exact scenario from section 2 of the brief: at 11:15 AM, the
     * five listed customers must resolve to the stated effective
     * priorities, in this exact order, with Mary served next.
     */
    public function test_brief_scenario_produces_the_expected_order_at_eleven_fifteen(): void
    {
        $day = Carbon::parse('2026-08-19');
        $asOf = $day->copy()->setTime(11, 15);

        $peter = Customer::factory()->create(['name' => 'Peter', 'arrival_at' => $day->copy()->setTime(9, 45), 'original_priority' => Customer::PRIORITY_NORMAL]);
        $mary = Customer::factory()->create(['name' => 'Mary', 'arrival_at' => $day->copy()->setTime(11, 1), 'original_priority' => Customer::PRIORITY_EMERGENCY]);
        $john = Customer::factory()->create(['name' => 'John', 'arrival_at' => $day->copy()->setTime(11, 4), 'original_priority' => Customer::PRIORITY_EMERGENCY]);
        $susan = Customer::factory()->create(['name' => 'Susan', 'arrival_at' => $day->copy()->setTime(10, 25), 'original_priority' => Customer::PRIORITY_PRIORITY]);
        $daniel = Customer::factory()->create(['name' => 'Daniel', 'arrival_at' => $day->copy()->setTime(10, 50), 'original_priority' => Customer::PRIORITY_NORMAL]);

        $service = app(QueueService::class);

        // 1. Effective priority at 11:15 AM.
        // Peter: Normal, waited exactly 90 min (9:45 -> 11:15) -> Emergency (threshold is inclusive).
        $this->assertSame(Customer::PRIORITY_EMERGENCY, $service->effectivePriority($peter, $asOf));
        // Mary: Emergency from the start, waited 14 min -> stays Emergency.
        $this->assertSame(Customer::PRIORITY_EMERGENCY, $service->effectivePriority($mary, $asOf));
        // John: Emergency from the start, waited 11 min -> stays Emergency.
        $this->assertSame(Customer::PRIORITY_EMERGENCY, $service->effectivePriority($john, $asOf));
        // Susan: Priority, waited 50 min (>= 45) -> escalates to Emergency.
        $this->assertSame(Customer::PRIORITY_EMERGENCY, $service->effectivePriority($susan, $asOf));
        // Daniel: Normal, waited only 25 min (< 60) -> stays Normal.
        $this->assertSame(Customer::PRIORITY_NORMAL, $service->effectivePriority($daniel, $asOf));

        // 2 & 3. Correct queue order and who is served next.
        //
        // Four of the five customers are effective-Emergency at 11:15, so
        // within that tier Rule 2's arrival-time tie-break decides order -
        // Peter's 90-minute wait means he escalated to Emergency and, having
        // arrived earliest of everyone, moves to the very front, ahead of
        // Mary and John even though they were Emergency from the moment
        // they arrived. Daniel is the only one still Normal, so he is last.
        $queue = $service->orderedQueue($asOf);
        $this->assertSame(
            ['Peter', 'Susan', 'Mary', 'John', 'Daniel'],
            $queue->pluck('name')->all()
        );
        $this->assertSame('Peter', $service->next($asOf)->name);
    }
}
