<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

final class HttpException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 400)
    {
        parent::__construct($message);
    }
}

function database(): PDO
{
    static $connection;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $config = require dirname(__DIR__) . '/config/database.php';
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $config['host'],
        $config['port'],
        $config['database'],
        $config['charset']
    );
    $connection = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $connection;
}

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $page, array $parameters = []): string
{
    return '?' . http_build_query(['page' => $page] + $parameters);
}

function asset_url(string $path): string
{
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $lastSlash = strrpos($scriptName, '/');
    $basePath = $lastSlash === false ? '' : substr($scriptName, 0, $lastSlash);

    return rtrim($basePath, '/') . '/' . ltrim($path, '/');
}

function redirect(string $target): never
{
    if (!str_starts_with($target, '?')) {
        $target = url('dashboard');
    }
    header('Location: ' . $target, true, 303);
    exit;
}

function back_url(string $fallback = 'dashboard'): string
{
    $target = (string) ($_POST['return_to'] ?? '');
    return str_starts_with($target, '?') ? $target : url($fallback);
}

function csrf_token(): string
{
    if (empty($_SESSION['_token'])) {
        $_SESSION['_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $submitted = (string) ($_POST['_token'] ?? '');
    if ($submitted === '' || !hash_equals(csrf_token(), $submitted)) {
        throw new HttpException('La session du formulaire a expiré. Recharge la page et réessaie.', 419);
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $messages;
}

function require_user(?array $user): array
{
    if (!$user) {
        throw new HttpException('Connecte-toi pour accéder à cette page.', 401);
    }
    return $user;
}

function require_role(?array $user, array $roles): array
{
    $user = require_user($user);
    if (!in_array($user['role'], $roles, true)) {
        throw new HttpException('Accès non autorisé.', 403);
    }
    return $user;
}

function current_user(PDO $db): ?array
{
    $id = (int) ($_SESSION['user_id'] ?? 0);
    if ($id < 1) {
        return null;
    }
    $statement = $db->prepare(
        'SELECT u.*, i.statut AS inscrit_statut FROM users u
         LEFT JOIN inscrits i ON i.id = u.inscrit_id WHERE u.id = ?'
    );
    $statement->execute([$id]);
    $user = $statement->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }
    if ($user['role'] === 'etudiant' && $user['inscrit_statut'] !== 'actif') {
        unset($_SESSION['user_id']);
        return null;
    }
    return $user;
}

function one(PDO $db, string $sql, array $parameters = []): ?array
{
    $statement = $db->prepare($sql);
    $statement->execute($parameters);
    $result = $statement->fetch();
    return $result === false ? null : $result;
}

function all(PDO $db, string $sql, array $parameters = []): array
{
    $statement = $db->prepare($sql);
    $statement->execute($parameters);
    return $statement->fetchAll();
}

function execute(PDO $db, string $sql, array $parameters = []): int
{
    $statement = $db->prepare($sql);
    $statement->execute($parameters);
    return $statement->rowCount();
}

function required_string(string $key, int $max = 255): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    if ($value === '' || mb_strlen($value) > $max) {
        throw new HttpException("Le champ « {$key} » est obligatoire ou trop long.");
    }
    return $value;
}

function positive_int(string $key, bool $allowZero = false): int
{
    $value = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT);
    if ($value === false || $value < ($allowZero ? 0 : 1)) {
        throw new HttpException("La valeur du champ « {$key} » est invalide.");
    }
    return $value;
}

function ensure_unique(PDO $db, string $table, string $column, string $value, ?int $except = null): void
{
    $allowed = [
        'users' => ['email'],
        'inscrits' => ['email', 'matricule'],
        'filieres' => ['nom'],
    ];
    if (!isset($allowed[$table]) || !in_array($column, $allowed[$table], true)) {
        throw new LogicException('Invalid uniqueness check.');
    }
    $sql = "SELECT id FROM {$table} WHERE {$column} = ?";
    $parameters = [$value];
    if ($except !== null) {
        $sql .= ' AND id <> ?';
        $parameters[] = $except;
    }
    if (one($db, $sql, $parameters)) {
        throw new HttpException('Cette valeur est déjà utilisée : ' . $value);
    }
}

function render_page(PDO $db, ?array $user, string $page, array $state = []): void
{
    $flashes = take_flashes();
    extract($state, EXTR_SKIP);
    require dirname(__DIR__) . '/src/views/layout.php';
}
