<?php

declare(strict_types=1);

return [
    'host' => (string) env('IMAP_HOST', ''),
    'port' => (int) env('IMAP_PORT', 993),
    'encryption' => (string) env('IMAP_ENCRYPTION', 'ssl'),
    'timeout' => (int) env('IMAP_TIMEOUT', 30),
    /** How far back the inbox is listed, in days. */
    'days' => (int) env('IMAP_DAYS', 7),
];
