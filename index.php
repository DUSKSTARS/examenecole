<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/platform.php';

try {
    $db = database();
    $user = current_user($db);
    $page = (string) ($_GET['page'] ?? ($user ? 'dashboard' : 'login'));
    submit_expired_compositions($db);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        handle_post($db, $user);
        exit;
    }

    handle_download($db, $user, $page);
    render_page($db, $user, $page);
} catch (Throwable $exception) {
    http_response_code($exception instanceof HttpException ? $exception->status : 500);
    error_log((string) $exception);
    $message = $exception instanceof HttpException
        ? $exception->getMessage()
        : 'Une erreur inattendue est survenue.';
    if ($exception instanceof HttpException && isset($db) && $db instanceof PDO) {
        $currentUser = $user ?? null;
        render_page($db, $currentUser, $currentUser ? 'dashboard' : 'login', ['error' => $message]);
    } else {
        $databaseConnected = isset($db) && $db instanceof PDO;
        $title = $databaseConnected ? 'Erreur de l’application' : 'Connexion MySQL indisponible';
        $hint = $databaseConnected
            ? 'Une erreur technique est survenue. Consulte les journaux PHP.'
            : 'Vérifie <code>config/database.php</code> et l’état du serveur MySQL.';
        echo '<!doctype html><html lang="fr"><meta charset="utf-8"><title>CFRII</title><body><h1>' . $title . '</h1><p>' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p><p>' . $hint . '</p></body></html>';
    }
}
