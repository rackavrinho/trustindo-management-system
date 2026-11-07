<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CustomerService
{
    /**
     * Create a new class instance.
     */
    public function __construct(private readonly AuditLogService $auditLogService)
    {
        //
    }

    /**
     * Create a customer and record the audit event.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor, ?Request $request = null): Customer
    {
        Gate::forUser($actor)->authorize('create', Customer::class);

        return DB::transaction(function () use ($data, $actor, $request): Customer {
            $customer = new Customer;

            $customer->fill(Arr::only($data, [
                'customer_code',
                'name',
                'responsible_user_id',
                'notes',
            ]));

            $customer->created_by = $actor->getKey();
            $customer->save();

            $this->auditLogService->recordCustomerCreated(
                $customer,
                $actor,
                $request
            );

            return $customer;
        });
    }

    /**
     * Update a customer and record the changes.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(
        Customer $customer,
        array $data,
        User $actor,
        ?Request $request = null
    ): Customer {
        Gate::forUser($actor)->authorize('update', $customer);

        return DB::transaction(function () use (
            $customer,
            $data,
            $actor,
            $request
        ): Customer {
            $fields = [
                'customer_code',
                'name',
                'responsible_user_id',
                'notes',
            ];

            $customer->fill(Arr::only($data, $fields));

            $changes = Arr::only(
                $customer->getDirty(),
                $fields
            );

            if ($changes === []) {
                return $customer;
            }

            $changedKeys = array_keys($changes);

            $oldValues = Arr::only(
                $customer->getOriginal(),
                $changedKeys
            );

            $customer->save();

            $newValues = Arr::only(
                $customer->getAttributes(),
                $changedKeys
            );

            $this->auditLogService->recordCustomerUpdated(
                $customer,
                $actor,
                $oldValues,
                $newValues,
                $request
            );

            return $customer->refresh();
        });
    }
}
