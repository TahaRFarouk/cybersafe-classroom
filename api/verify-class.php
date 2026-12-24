<?php
declare(strict_types=1);

// JSON API: verify a class code and join/reuse the student nickname.
// The lesson page calls this before saving the identity in the browser, so a
// wrong or closed class code is rejected immediately instead of at score time.

require __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

function verify_reply(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    verify_reply(405, ['ok' => false, 'error' => 'Use POST to verify a class code.']);
}
if (app_config() === null) {
    verify_reply(503, ['ok' => false, 'error' => 'Server setup is not complete (config.php missing).']);
}

$raw = file_get_contents('php://input');
if ($raw === false) {
    $raw = '';
}
if (strlen($raw) > 8192) {
    verify_reply(413, ['ok' => false, 'error' => 'Request body too large.']);
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (str_contains($contentType, 'application/json')) {
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        verify_reply(400, ['ok' => false, 'error' => 'Request body must be a JSON object.']);
    }
    $input = $decoded;
} else {
    $input = $_POST;
}

$code = normalize_class_code((string) ($input['class_code'] ?? ''));
[$nickname, $nicknameError] = validate_nickname((string) ($input['nickname'] ?? ''));

if (strlen($code) !== 8) {
    verify_reply(400, ['ok' => false, 'error' => 'class_code must look like ABCD-2345.']);
}
if ($nicknameError !== '') {
    verify_reply(400, ['ok' => false, 'error' => $nicknameError]);
}

try {
    $pdo = db();
} catch (Throwable $ex) {
    verify_reply(503, ['ok' => false, 'error' => 'Database is unavailable.']);
}

$class = find_active_class($pdo, $code);
if ($class === null) {
    verify_reply(404, ['ok' => false, 'error' => 'Class code not found, or the class is closed.']);
}

try {
    $stmt = $pdo->prepare('SELECT id FROM students WHERE class_id = ? AND nickname_key = ? LIMIT 1');
    $stmt->execute([(int) $class['id'], str_lower($nickname)]);
    $existing = $stmt->fetch() !== false;
    $student = api_student($pdo, $class, $nickname);
} catch (Throwable $ex) {
    error_log('CyberSafe API verify failed: ' . $ex->getMessage());
    verify_reply(500, ['ok' => false, 'error' => 'Could not join the class. Please try again.']);
}

verify_reply(200, [
    'ok' => true,
    'class_name' => $class['name'],
    'class_code' => format_class_code($class['class_code']),
    'nickname' => $student['nickname'],
    'student_id' => (int) $student['id'],
    'existing_student' => $existing,
]);
