<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_customer_can_be_added_via_the_api(): void
    {
        $response = $this->postJson('/api/customers', [
            'name' => 'Grace',
            'service_required' => 'Consultation',
            'original_priority' => Customer::PRIORITY_NORMAL,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.name', 'Grace');
        $response->assertJsonPath('data.status', Customer::STATUS_WAITING);
        $this->assertDatabaseHas('customers', ['name' => 'Grace']);
    }

    public function test_adding_a_customer_without_a_name_fails_validation(): void
    {
        $response = $this->postJson('/api/customers', [
            'service_required' => 'Consultation',
            'original_priority' => Customer::PRIORITY_NORMAL,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('name');
    }

    public function test_queue_endpoint_returns_positions_using_the_as_of_query_parameter(): void
    {
        Customer::factory()->create([
            'name' => 'Early Bird',
            'arrival_at' => '2026-08-19 09:00:00',
            'original_priority' => Customer::PRIORITY_NORMAL,
        ]);
        Customer::factory()->emergency()->create([
            'name' => 'Urgent Case',
            'arrival_at' => '2026-08-19 09:30:00',
        ]);

        $response = $this->getJson('/api/queue?as_of=2026-08-19T09:35:00');

        $response->assertOk();
        $response->assertJsonPath('data.0.name', 'Urgent Case');
        $response->assertJsonPath('data.0.queue_position', 1);
        $response->assertJsonPath('data.1.name', 'Early Bird');
    }

    public function test_status_update_endpoint_rejects_an_invalid_transition_with_a_clear_message(): void
    {
        $customer = Customer::factory()->completed()->create();

        $response = $this->patchJson("/api/customers/{$customer->id}/status", [
            'status' => Customer::STATUS_WAITING,
        ]);

        $response->assertStatus(422);
        $response->assertJsonStructure(['message']);
    }
}
