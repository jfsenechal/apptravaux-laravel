<?php

declare(strict_types=1);

return [
    'enabled' => (bool) env('LDAP_ENABLED', true),
    'hosts' => array_filter([env('LDAP_HOST', '127.0.0.1')]),
    'port' => (int) env('LDAP_PORT', 389),
    'base_dn' => (string) env('LDAP_BASE_DN', ''),
    'username' => (string) env('LDAP_USERNAME', ''),
    'password' => (string) env('LDAP_PASSWORD', ''),
    'use_tls' => (bool) env('LDAP_TLS', false),
    'timeout' => (int) env('LDAP_TIMEOUT', 5),
];
