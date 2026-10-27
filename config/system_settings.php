<?php

return [
    'definitions' => [
        'app.company_name' => [
            'type' => 'string',
            'group' => 'general',
            'description' => 'Nama perusahaan yang ditampilkan pada aplikasi',
            'audit_values' => true,
            'expose_value' => true,
            'rules' => [
                'required',
                'string',
                'max:150',
            ],
        ],
    ],
];
