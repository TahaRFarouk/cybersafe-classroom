<?php
declare(strict_types=1);

// JSON API: submit a lesson score from the CyberSafe Classroom lesson pages.
// Accepts a JSON or form-encoded POST with class_code, nickname, lesson,
// score, max_score and language. See README.md for the full example.
// No authentication: students are identified only by class code + nickname,
// so scores can be spoofed. Use for classroom feedback, not high-stakes grading.

require __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
// Lesson pages may be hosted on a different origin than this dashboard.
// No cookies/credentials are used by this endpoint, so a wildcard is safe here.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

function api_reply(int $status, array $payload): void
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
    api_reply(405, ['ok' => false, 'error' => 'Use POST to submit a score.']);
}
if (app_config() === null) {
    api_reply(503, ['ok' => false, 'error' => 'Server setup is not complete (config.php missing).']);
}

$raw = file_get_contents('php://input');
if ($raw === false) {
    $raw = '';
}
if (strlen($raw) > 8192) {
    api_reply(413, ['ok' => false, 'error' => 'Request body too large.']);
}

$input = [];
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (str_contains($contentType, 'application/json')) {
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        api_reply(400, ['ok' => false, 'error' => 'Request body must be a JSON object.']);
    }
    $input = $decoded;
} else {
    $input = $_POST;
}

$code = normalize_class_code((string) ($input['class_code'] ?? ''));
[$nickname, $nicknameError] = validate_nickname((string) ($input['nickname'] ?? ''));
[$data, $attemptError] = validate_attempt_input($input);

if (strlen($code) !== 8) {
    api_reply(400, ['ok' => false, 'error' => 'class_code must look like ABCD-2345.']);
}
if ($nicknameError !== '') {
    api_reply(400, ['ok' => false, 'error' => $nicknameError]);
}
if ($attemptError !== '') {
    api_reply(400, ['ok' => false, 'error' => $attemptError]);
}

try {
    $pdo = db();
} catch (Throwable $ex) {
    api_reply(503, ['ok' => false, 'error' => 'Database is unavailable.']);
}

$class = find_active_class($pdo, $code);
if ($class === null) {
    api_reply(404, ['ok' => false, 'error' => 'Class code not found, or the class is closed.']);
}

try {
    $student = api_student($pdo, $class, $nickname);
    $attemptId = record_attempt($pdo, $student, $class, $data);
} catch (DomainException $ex) {
    api_reply(429, ['ok' => false, 'error' => 'Too many submissions. Wait a minute and try again.']);
} catch (Throwable $ex) {
    error_log('CyberSafe API submit failed: ' . $ex->getMessage());
    api_reply(500, ['ok' => false, 'error' => 'Could not save the score. Please try again.']);
}

api_reply(201, [
    'ok' => true,
    'attempt_id' => $attemptId,
    'class_name' => $class['name'],
    'nickname' => $student['nickname'],
    'lesson' => $data['lesson'],
    'score' => $data['score'],
    'max_score' => $data['max_score'],
    'percent' => percent($data['score'], $data['max_score']),
    'language' => $data['language'],
]);
