<?php

namespace App\Services;

use App\Models\User;

class AuthorizedLandingPage
{
    public function routeName(User $user): string
    {
        if ($user->must_change_password_at !== null) {
            return 'account.initial-password.edit';
        }

        if ($user->hasModuleAccess('dashboard')) {
            return 'dashboard';
        }

        $routesByPermission = [
            'customers.view' => 'sales.customers.index',
            'trucking_calculations.view' => 'sales.trucking.index',
            'trading_calculations.view' => 'sales.trading.index',
            'quotations.view' => 'sales.quotations.index',
            'customer_pos.view' => 'sales.customer-pos.index',
            'delivery_notes.view' => 'sales.delivery-notes.index',
            'service_completions.view' => 'sales.service-completions.index',
            'purchase_requests.view' => 'accounting.purchase-requests.index',
            'payment_requests.view' => 'accounting.payment-requests.index',
            'operational_schedules.view' => 'operational.schedules.index',
            'employees.view' => 'hr-ga.employees.index',
            'suppliers.view' => 'purchasing.suppliers.index',
            'internal_audits.view' => 'qms.internal-audits.index',
            'problem_records.view' => 'qms.problem-records.index',
        ];

        foreach ($routesByPermission as $permission => $route) {
            if ($user->hasPermission($permission)) {
                return $route;
            }
        }

        return 'home';
    }
}
