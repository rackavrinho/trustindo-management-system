<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use JsonException;

class SystemSettingService
{
    /**
     * Get a setting value by its unique key.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $setting = SystemSetting::query()
            ->where('key', $key)
            ->first();

        if ($setting === null || $setting->value === null) {
            return $default;
        }

        $value = $setting->value;

        return match ($setting->type) {
            'string' => $value,

            'integer' => filter_var(
                $value,
                FILTER_VALIDATE_INT
            ) !== false ? (int) $value : $default,

            'boolean' => match ($value) {
                'true', '1' => true,
                'false', '0' => false,
                default => $default,
            },

            'json' => $this->decodeJson($value, $default),

            default => $default,
        };
    }

    /**
     * Create or update an allowed system setting.
     */
    public function set(string $key, mixed $value, User $actor, ?Request $request = null): SystemSetting
    {
        if (
            ! $actor->exists ||
            ! $actor->is_active ||
            ! $actor->hasRole('super_admin') ||
            ! $actor->hasPermission('settings.update')
        ) {
            throw new AuthorizationException('Unauthorized to update system settings.');
        }

        $definitions = config('system_settings.definitions', []);

        $definition = is_array($definitions)
            ? ($definitions[$key] ?? null)
            : null;

        if (! is_array($definition)) {
            throw new InvalidArgumentException('Unknown system setting.');
        }

        if (
            ($definition['type'] ?? null) !== 'string' ||
            ! is_array($definition['rules'] ?? null) ||
            ! is_string($definition['group'] ?? null) ||
            ! is_string($definition['description'] ?? null)
        ) {
            throw new InvalidArgumentException('Invalid or unsupported setting definition.');
        }

        $validated = Validator::make(
            ['value' => $value],
            ['value' => $definition['rules']]
        )->validate();

        $newValue = $validated['value'];

        if (! is_string($newValue)) {
            throw new InvalidArgumentException('Setting value must be a string.');
        }

        return DB::transaction(function () use ($key, $newValue, $definition, $actor, $request) {
            $setting = SystemSetting::query()
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            if ($setting !== null && $setting->value === $newValue) {
                return $setting;
            }

            $action = $setting === null
                ? 'setting.created'
                : 'setting.updated';

            $oldValue = $setting?->value;

            if ($setting === null) {
                $setting = new SystemSetting;
                $setting->key = $key;
            }

            $setting->value = $newValue;
            $setting->type = 'string';
            $setting->group = $definition['group'];
            $setting->description = $definition['description'];
            $setting->updated_by = $actor->getKey();

            $setting->save();

            app(AuditLogService::class)->recordSettingChange(
                $setting,
                $actor,
                $action,
                $oldValue,
                $newValue,
                $request
            );

            return $setting;
        });
    }

    /**
     * Decode a JSON setting safely.
     */
    private function decodeJson(string $value, mixed $default): mixed
    {
        try {
            return json_decode(
                $value,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            return $default;
        }
    }

    /**
     * Create a new class instance.
     */
    public function __construct()
    {
        //
    }
}
