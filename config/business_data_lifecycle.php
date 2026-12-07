<?php

return [
    // Opt-in only after the additive local migration and explicit role grants are activated.
    'enabled' => (bool) env('BUSINESS_DATA_LIFECYCLE_ENABLED', false),
];
