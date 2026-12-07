<?php

use App\Models\User;
use App\Services\QuotationDepartmentOwnership;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

uses(TestCase::class);

it('does not inspect ownership columns when the compatibility feature flag is off', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => false]);
    Schema::shouldReceive('hasColumn')->never();

    expect(app(QuotationDepartmentOwnership::class)->resolveCalculationForCreate(new User, [], null))->toBeNull();
});

it('fails closed when ownership is enabled but the required schema is missing', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    Schema::shouldReceive('hasColumn')->once()->with('quotations', 'department_id')->andReturnFalse();

    expect(fn () => app(QuotationDepartmentOwnership::class)->resolveCalculationForCreate(new User, [], null))
        ->toThrow(HttpException::class);
});
