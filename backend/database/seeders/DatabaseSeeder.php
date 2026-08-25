<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;

/**
 * Seeds the exact scenario from section 2 of the assessment brief:
 * five customers waiting as of 11:15 AM. Run with `php artisan db:seed`.
 *
 * This only seeds the raw data (name, arrival time, original priority) -
 * effective priority and queue order are always calculated by
 * QueueService, never hard-coded here.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $today = now()->startOfDay();

        $customers = [
            ['name' => 'Peter', 'time' => '09:45', 'priority' => Customer::PRIORITY_NORMAL],
            ['name' => 'Mary', 'time' => '11:01', 'priority' => Customer::PRIORITY_EMERGENCY],
            ['name' => 'John', 'time' => '11:04', 'priority' => Customer::PRIORITY_EMERGENCY],
            ['name' => 'Susan', 'time' => '10:25', 'priority' => Customer::PRIORITY_PRIORITY],
            ['name' => 'Daniel', 'time' => '10:50', 'priority' => Customer::PRIORITY_NORMAL],
        ];

        foreach ($customers as $data) {
            [$hour, $minute] = explode(':', $data['time']);

            Customer::create([
                'name' => $data['name'],
                'service_required' => 'Consultation',
                'arrival_at' => $today->copy()->setTime((int) $hour, (int) $minute),
                'original_priority' => $data['priority'],
                'status' => Customer::STATUS_WAITING,
            ]);
        }
    }
}
