<?php

$requestedMode = strtolower(trim((string) env('PASSWORD_RECOVERY_MODE', 'email')));

return [
    // Unknown values deliberately select the no-email recovery path.
    'mode' => in_array($requestedMode, ['admin_assisted', 'email'], true)
        ? $requestedMode
        : 'admin_assisted',
    'configuration_valid' => in_array($requestedMode, ['admin_assisted', 'email'], true),
];
