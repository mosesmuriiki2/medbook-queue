<?php

namespace App\Services;

use App\Exceptions\InvalidTransitionException;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;

/**
 * Applies status changes to a customer, enforcing:
 *  - Rule 5: only the listed transitions are allowed.
 *  - Rule 6: no more than one customer may be Being Served at a time.
 *
 * Invalid actions are rejected with a clear message and never leave the
 * data in an inconsistent state - the "being served" check and the update
 * happen inside a single locked transaction, so two simultaneous requests
 * cannot both succeed in putting a different customer into Being Served.
 */
class StatusTransitionService
{
    /** Allowed next statuses per Rule 5. */
    private const ALLOWED_TRANSITIONS = [
        Customer::STATUS_WAITING => [Customer::STATUS_BEING_SERVED, Customer::STATUS_CANCELLED],
        Customer::STATUS_BEING_SERVED => [Customer::STATUS_COMPLETED, Customer::STATUS_WAITING],
        Customer::STATUS_COMPLETED => [],
        Customer::STATUS_CANCELLED => [],
    ];

    /**
     * @throws InvalidTransitionException
     */
    public function transition(Customer $customer, string $newStatus): Customer
    {
        if (!in_array($newStatus, Customer::STATUSES, true)) {
            throw new InvalidTransitionException("'{$newStatus}' is not a valid status.");
        }

        return DB::transaction(function () use ($customer, $newStatus) {
            // Lock this customer's row for the duration of the transaction
            // so two concurrent requests against the same customer are
            // serialised.
            /** @var Customer $locked */
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            $allowed = self::ALLOWED_TRANSITIONS[$locked->status] ?? [];

            if (!in_array($newStatus, $allowed, true)) {
                throw new InvalidTransitionException(
                    "Cannot move customer from '{$locked->status}' to '{$newStatus}'. ".
                    ($allowed === []
                        ? "'{$locked->status}' is a final status and cannot change."
                        : 'Allowed next status(es): '.implode(', ', $allowed).'.')
                );
            }

            if ($newStatus === Customer::STATUS_BEING_SERVED) {
                // Rule 6: lock the whole table's being-served rows so a
                // concurrent request cannot also promote a different
                // customer inside this transaction's lifetime.
                $alreadyServing = Customer::query()
                    ->beingServed()
                    ->where('id', '!=', $locked->id)
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyServing) {
                    throw new InvalidTransitionException(
                        'Another customer is already Being Served. Complete or return that customer to Waiting first.'
                    );
                }
            }

            $locked->status = $newStatus;
            $locked->save();

            return $locked;
        });
    }
}
