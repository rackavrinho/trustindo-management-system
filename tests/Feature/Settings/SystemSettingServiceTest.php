<?php

use App\Models\SystemSetting;
use App\Services\SystemSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('returns default when setting does not exist', function () {
    $service = app(SystemSettingService::class);

    expect($service->get('app.unknown', 'fallback'))
        ->toBe('fallback');
});

test('returns string setting', function () {
    SystemSetting::query()->create([
        'key' => 'app.company_name',
        'value' => 'PT Trustindo Abadi Makmur',
        'type' => 'string',
        'group' => 'general',
    ]);

    $service = app(SystemSettingService::class);

    expect($service->get('app.company_name'))
        ->toBe('PT Trustindo Abadi Makmur');
});

test('converts integer setting and handles invalid values', function () {
    $setting = SystemSetting::query()->create([
        'key' => 'ai.max_tokens',
        'value' => '2048',
        'type' => 'integer',
        'group' => 'ai',
    ]);

    $service = app(SystemSettingService::class);

    expect($service->get('ai.max_tokens'))
        ->toBe(2048);

    $setting->update(['value' => 'invalid']);

    expect($service->get('ai.max_tokens', 1024))
        ->toBe(1024);
});

test('converts boolean settings', function () {
    $setting = SystemSetting::query()->create([
        'key' => 'ai.enabled',
        'value' => 'true',
        'type' => 'boolean',
        'group' => 'ai',
    ]);

    $service = app(SystemSettingService::class);

    expect($service->get('ai.enabled'))
        ->toBeTrue();

    $setting->update(['value' => 'false']);

    expect($service->get('ai.enabled'))
        ->toBeFalse();

    $setting->update(['value' => 'invalid']);

    expect($service->get('ai.enabled', false))
        ->toBeFalse();
});

test('decodes JSON settings and handles invalid JSON', function () {
    $setting = SystemSetting::query()->create([
        'key' => 'app.preferences',
        'value' => '{"theme":"dark","language":"id"}',
        'type' => 'json',
        'group' => 'general',
    ]);

    $service = app(SystemSettingService::class);

    expect($service->get('app.preferences'))
        ->toBe([
            'theme' => 'dark',
            'language' => 'id',
        ]);

    $setting->update(['value' => '{invalid}']);

    expect($service->get('app.preferences', []))
        ->toBe([]);
});

test('returns fallback for null and unsupported setting types', function () {
    SystemSetting::query()->create([
        'key' => 'app.empty',
        'value' => null,
        'type' => 'string',
    ]);

    SystemSetting::query()->create([
        'key' => 'app.unsupported',
        'value' => 'example',
        'type' => 'unsupported',
    ]);

    $service = app(SystemSettingService::class);

    expect($service->get('app.empty', 'default'))
        ->toBe('default')
        ->and($service->get('app.unsupported', 'default'))
        ->toBe('default');
});
