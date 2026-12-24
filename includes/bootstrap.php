<?php
declare(strict_types=1);

/**
 * CyberSafe Classroom - shared bootstrap.
 * Session handling, database connection, CSRF, validation and small helpers.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

define('CSC_ROOT', dirname(__DIR__));
define('CSC_LESSONS', [
    1 => 'Spot the phishing message',
    2 => 'Strong passwords & the second lock',
    3 => 'Too good to be true? (fake giveaways)',
    4 => 'Who can see you online? (privacy)',
    5 => 'When something goes wrong',
]);
define('CSC_LANGUAGES', ['en' => 'English', 'fr' => 'Français', 'ar' => 'العربية']);

/** Load config.php if present. Returns null when setup is not done yet. */
function app_config(): ?array
{
    static $config = false;
    if ($config !== false) {
        return $config;
    }
    $file = CSC_ROOT . '/config.php';
    if (!is_file($file)) {
        $config = null;
        return null;
    }
    $loaded = require $file;
    $config = is_array($loaded) ? $loaded : null;
    if ($config !== null && !empty($config['timezone'])) {
        date_default_timezone_set((string) $config['timezone']);
    }
    return $config;
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    $config = app_config();
    if (!empty($config['trust_proxy']) && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
        return true;
    }
    return false;
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('CSCSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

start_session();

/** Friendly setup page used when config.php is missing or the DB is unreachable. */
function setup_error_page(string $detail = ''): void
{
    http_response_code(503);
    // API callers get JSON, browsers get a friendly page. Standalone markup
    // (no layout) so paths are correct from any subfolder.
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Server setup is not complete.']);
        exit;
    }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>Setup needed · CyberSafe Classroom</title></head>';
    echo '<body style="font-family:system-ui,sans-serif;max-width:560px;margin:3rem auto;padding:0 1rem;line-height:1.5">';
    echo '<h1>Almost there — setup needed</h1>';
    echo '<p>CyberSafe Classroom cannot connect to its database yet.</p>';
    echo '<ol>';
    echo '<li>Copy <code>config.example.php</code> to <code>config.php</code>.</li>';
    echo '<li>Fill in your MySQL/MariaDB host, database name, username and password.</li>';
    echo '<li>Import <code>schema.sql</code> into that database.</li>';
    echo '<li>Reload this page. Full steps are in <code>README.md</code>.</li>';
    echo '</ol>';
    if ($detail !== '') {
        echo '<p style="color:#5b6b85">Technical detail: ' . e($detail) . '</p>';
    }
    echo '</body></html>';
    exit;
}

/** Shared PDO connection (prepared statements, utf8mb4). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $config = app_config();
    if ($config === null || empty($config['db'])) {
        setup_error_page('config.php is missing.');
    }
    $db = $config['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $db['host'] ?? '127.0.0.1',
        (int) ($db['port'] ?? 3306),
        $db['name'] ?? ''
    );
    try {
        $pdo = new PDO($dsn, (string) ($db['user'] ?? ''), (string) ($db['pass'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $ex) {
        error_log('CyberSafe DB connection failed: ' . $ex->getMessage());
        setup_error_page('Database connection failed. Check config.php and that schema.sql was imported.');
    }
    return $pdo;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function require_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('Invalid or expired form token. Please go back and try again.');
    }
}

function rotate_csrf(): void
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function current_teacher_id(): ?int
{
    return isset($_SESSION['teacher_id']) ? (int) $_SESSION['teacher_id'] : null;
}

function require_teacher(string $base = '../'): int
{
    $id = current_teacher_id();
    if ($id === null) {
        flash('error', 'Please log in as a teacher first.');
        redirect($base . 'teacher/login.php');
    }
    return $id;
}

function str_len(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function str_lower(string $value): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

/** Human-friendly class codes: no I, L, O, 0 or 1. Stored as 8 chars, shown as XXXX-XXXX. */
function generate_class_code(PDO $pdo): string
{
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $stmt = $pdo->prepare('SELECT id FROM classes WHERE class_code = ? LIMIT 1');
    for ($try = 0; $try < 50; $try++) {
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $stmt->execute([$code]);
        if ($stmt->fetch() === false) {
            return $code;
        }
    }
    throw new RuntimeException('Could not generate a unique class code. Please try again.');
}

function format_class_code(string $code): string
{
    return substr($code, 0, 4) . '-' . substr($code, 4);
}

function normalize_class_code(string $code): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
}

/** Returns [nickname, error]. Nickname only: no email, no real name needed. */
function validate_nickname(string $raw): array
{
    $nickname = trim(preg_replace('/\s+/u', ' ', $raw) ?? '');
    $len = str_len($nickname);
    if ($len < 2 || $len > 32) {
        return ['', 'Nickname must be between 2 and 32 characters.'];
    }
    if (!preg_match("/^[\p{L}\p{N} _.\-']+$/u", $nickname)) {
        return ['', 'Nickname may only contain letters, numbers, spaces, dots, dashes, underscores and apostrophes.'];
    }
    return [$nickname, ''];
}

function find_active_class(PDO $pdo, string $code): ?array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM classes WHERE class_code = ? AND code_enabled = 1 AND archived_at IS NULL LIMIT 1'
    );
    $stmt->execute([$code]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * Web join flow: nickname must be unique inside the class so two students
 * do not silently share one identity. Returns the new student row, or null
 * when the nickname is already taken in this class.
 */
function join_student(PDO $pdo, array $class, string $nickname): ?array
{
    try {
        $stmt = $pdo->prepare('INSERT INTO students (class_id, nickname, nickname_key) VALUES (?, ?, ?)');
        $stmt->execute([(int) $class['id'], $nickname, str_lower($nickname)]);
    } catch (PDOException $ex) {
        if ((string) $ex->getCode() === '23000') {
            return null;
        }
        throw $ex;
    }
    return [
        'id' => (int) $pdo->lastInsertId(),
        'class_id' => (int) $class['id'],
        'nickname' => $nickname,
    ];
}

/**
 * API flow: the lesson pages submit once per lesson with the same nickname,
 * so an existing nickname in the class is reused instead of rejected.
 */
function api_student(PDO $pdo, array $class, string $nickname): array
{
    $stmt = $pdo->prepare('SELECT * FROM students WHERE class_id = ? AND nickname_key = ? LIMIT 1');
    $stmt->execute([(int) $class['id'], str_lower($nickname)]);
    $row = $stmt->fetch();
    if ($row !== false) {
        return $row;
    }
    $created = join_student($pdo, $class, $nickname);
    if ($created !== null) {
        return $created;
    }
    // Lost a race with a parallel request: fetch the row that was created.
    $stmt->execute([(int) $class['id'], str_lower($nickname)]);
    return $stmt->fetch();
}

/** Returns [data, error] for a score submission. */
function validate_attempt_input(array $input): array
{
    $lesson = filter_var($input['lesson'] ?? null, FILTER_VALIDATE_INT);
    $score = filter_var($input['score'] ?? null, FILTER_VALIDATE_INT);
    $maxScore = filter_var($input['max_score'] ?? null, FILTER_VALIDATE_INT);
    $language = strtolower(trim((string) ($input['language'] ?? 'en')));

    if ($lesson === false || $lesson < 1 || $lesson > 5) {
        return [null, 'Lesson must be a number from 1 to 5.'];
    }
    if ($maxScore === false || $maxScore < 1 || $maxScore > 10000) {
        return [null, 'max_score must be between 1 and 10000.'];
    }
    if ($score === false || $score < 0 || $score > $maxScore) {
        return [null, 'Score must be between 0 and max_score.'];
    }
    if (!isset(CSC_LANGUAGES[$language])) {
        return [null, 'Language must be one of: en, fr, ar.'];
    }
    return [[
        'lesson' => $lesson,
        'score' => $score,
        'max_score' => $maxScore,
        'language' => $language,
    ], ''];
}

/**
 * Store one attempt. Includes a simple abuse limit: at most 20 submissions
 * per student per minute. Throws DomainException('rate_limited') beyond that.
 */
function record_attempt(PDO $pdo, array $student, array $class, array $data): int
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS c FROM attempts WHERE student_id = ? AND created_at >= (NOW() - INTERVAL 60 SECOND)'
    );
    $stmt->execute([(int) $student['id']]);
    if ((int) $stmt->fetch()['c'] >= 20) {
        throw new DomainException('rate_limited');
    }
    $stmt = $pdo->prepare(
        'INSERT INTO attempts (student_id, class_id, lesson, score, max_score, language)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        (int) $student['id'],
        (int) $class['id'],
        $data['lesson'],
        $data['score'],
        $data['max_score'],
        $data['language'],
    ]);
    return (int) $pdo->lastInsertId();
}

function percent(int $score, int $maxScore): float
{
    return $maxScore > 0 ? round($score / $maxScore * 100, 1) : 0.0;
}
