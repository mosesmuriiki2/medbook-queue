<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->name(),
            'service_required' => $this->faker->randomElement([
                'Consultation', 'Lab test', 'Pharmacy', 'Vitals check', 'Referral',
            ]),
            'arrival_at' => now(),
            'original_priority' => Customer::PRIORITY_NORMAL,
            'status' => Customer::STATUS_WAITING,
        ];
    }

    public function priority(): self
    {
        return $this->state(fn () => ['original_priority' => Customer::PRIORITY_PRIORITY]);
    }

    public function emergency(): self
    {
        return $this->state(fn () => ['original_priority' => Customer::PRIORITY_EMERGENCY]);
    }

    public function arrivedAt(string $dateTime): self
    {
        return $this->state(fn () => ['arrival_at' => $dateTime]);
    }

    public function beingServed(): self
    {
        return $this->state(fn () => ['status' => Customer::STATUS_BEING_SERVED]);
    }

    public function completed(): self
    {
        return $this->state(fn () => ['status' => Customer::STATUS_COMPLETED]);
    }

    public function cancelled(): self
    {
        return $this->state(fn () => ['status' => Customer::STATUS_CANCELLED]);
    }
}
