<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/platform.php';

try {
    submit_expired_compositions(database());
} catch (Throwable $exception) {
    error_log((string) $exception);
    exit(1);
}
