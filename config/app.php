<?php
declare(strict_types=1);

return [
    'name'            => 'TenantCare',
    'full_title'      => 'Sistem Informasi Complaint Tenant',
    'property_name'   => 'Grand Pamulang Residence & Commercial',
    'version'         => '1.0.0',
    'timezone'        => 'Asia/Jakarta',
    'session_name'    => 'TENANTCARE_SID',
    'session_ttl'     => 7200, // 2 jam
    'max_upload_size' => 2 * 1024 * 1024, // 2 MB
    'allowed_mimes'   => [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ],
    'per_page'        => 10,
    'debug'           => filter_var(getenv('APP_DEBUG') ?: false, FILTER_VALIDATE_BOOLEAN),
];
