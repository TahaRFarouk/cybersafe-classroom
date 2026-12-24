<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$teacherId = require_teacher();
$pdo = db();
$classId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($classId === false) {
    redirect('dashboard.php');
}

$stmt = $pdo->prepare('SELECT * FROM classes WHERE id = ? AND teacher_id = ? LIMIT 1');
$stmt->execute([$classId, $teacherId]);
$class = $stmt->fetch();
if ($class === false) {
    flash('error', 'Class not found.');
    redirect('dashboard.php');
}

$stmt = $pdo->prepare(
    'SELECT s.nickname, a.lesson, a.score, a.max_score, a.language, a.created_at
       FROM attempts a
       JOIN students s ON s.id = a.student_id
      WHERE a.class_id = ?
      ORDER BY s.nickname_key, a.lesson, a.created_at'
);
$stmt->execute([$classId]);

$filename = 'cybersafe-class-' . $classId . '-attempts.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
// UTF-8 BOM so Excel displays Arabic nicknames correctly.
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['nickname', 'lesson', 'lesson_name', 'score', 'max_score', 'percent', 'language', 'completed_at']);

foreach ($stmt->fetchAll() as $row) {
    $nickname = (string) $row['nickname'];
    // Guard against spreadsheet formula injection via nicknames.
    if ($nickname !== '' && str_contains('=+-@', $nickname[0])) {
        $nickname = "'" . $nickname;
    }
    fputcsv($out, [
        $nickname,
        (int) $row['lesson'],
        CSC_LESSONS[(int) $row['lesson']] ?? '',
        (int) $row['score'],
        (int) $row['max_score'],
        percent((int) $row['score'], (int) $row['max_score']),
        $row['language'],
        $row['created_at'],
    ]);
}
fclose($out);
