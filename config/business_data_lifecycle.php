<?php

return [
    // Opt-in only after the additive local migration and explicit role grants are activated.
    'enabled' => (bool) env('BUSINESS_DATA_LIFECYCLE_ENABLED', false),
    // Opt-in only after the additive Quotation Department ownership migration is activated.
    'quotation_department_ownership_enabled' => (bool) env('QUOTATION_DEPARTMENT_OWNERSHIP_ENABLED', false),
];
