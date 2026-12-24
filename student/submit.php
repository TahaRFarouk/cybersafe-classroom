<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';

$pdo = db();
$studentId = isset($_SESSION['student_id']) ? (int) $_SESSION['student_id'] : 0;
$classId = isset($_SESSION['student_class_id']) ? (int) $_SESSION['student_class_id'] : 0;

$stmt = $pdo->prepare(
    'SELECT s.*, c.name AS class_name, c.class_code, c.code_enabled, c.archived_at
       FROM students s JOIN classes c ON c.id = s.class_id
      WHERE s.id = ? AND s.class_id = ? LIMIT 1'
);
$stmt->execute([$studentId, $classId]);
$student = $stmt->fetch();
if ($student === false) {
    flash('error', 'Join a class first with your class code and nickname.');
    redirect('join.php');
}
$classOpen = (int) $student['code_enabled'] === 1 && $student['archived_at'] === null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (($_POST['action'] ?? '') === 'leave') {
        unset($_SESSION['student_id'], $_SESSION['student_class_id']);
        flash('success', 'You left the class on this device.');
        redirect('../index.php');
    }
    if (!$classOpen) {
        flash('error', 'This class is closed, so scores cannot be submitted.');
        redirect('submit.php');
    }
    [$data, $error] = validate_attempt_input($_POST);
    if ($error !== '') {
        flash('error', $error);
        redirect('submit.php');
    }
    try {
        record_attempt($pdo, $student, ['id' => $classId], $data);
        flash('success', 'Score saved for Lesson ' . $data['lesson'] . ': '
            . $data['score'] . '/' . $data['max_score']
            . ' (' . percent($data['score'], $data['max_score']) . '%). Well done!');
    } catch (DomainException $ex) {
        flash('error', 'Too many submissions in a short time. Wait a minute and try again.');
    }
    redirect('submit.php');
}

$stmt = $pdo->prepare(
    'SELECT * FROM attempts WHERE student_id = ? ORDER BY created_at DESC, id DESC LIMIT 20'
);
$stmt->execute([$studentId]);
$attempts = $stmt->fetchAll();

$lessonQuery = http_build_query([
    'class' => format_class_code($student['class_code']),
    'nickname' => $student['nickname'],
]);
render_header('My class', '../');
?>
<section class="card narrow">
  <h1>Hello, <?= e($student['nickname']) ?> 👋</h1>
  <p class="muted">Class: <strong><?= e($student['class_name']) ?></strong>
     (<?= e(format_class_code($student['class_code'])) ?>)</p>

  <?php if (!$classOpen): ?>
    <p class="flash flash-warning">This class is currently closed by your teacher,
       so new scores cannot be submitted.</p>
  <?php else: ?>
  <p class="flash flash-success">Class verified. Start the lessons and your score
     will be sent to your teacher automatically when you finish.</p>
  <p><a class="button" href="../lessons.html?<?= e($lessonQuery) ?>">Start the lessons</a>
     <a class="button secondary" href="../index.php">Back to home</a></p>
  <details>
    <summary>Manual score entry (backup only)</summary>
    <p class="muted">Normally you do not need this form. Use it only if your teacher
       asks you to enter a score manually.</p>
  <form method="post" action="submit.php">
    <?= csrf_field() ?>
    <label for="lesson">Lesson</label>
    <select id="lesson" name="lesson" required>
      <?php foreach (CSC_LESSONS as $number => $name): ?>
        <option value="<?= (int) $number ?>"><?= (int) $number ?>. <?= e($name) ?></option>
      <?php endforeach; ?>
    </select>
    <label for="score">Your score (shield points)</label>
    <input type="number" id="score" name="score" required min="0" max="10000" step="1">
    <label for="max_score">Maximum score for the lesson</label>
    <input type="number" id="max_score" name="max_score" required min="1" max="10000" step="1" value="140">
    <label for="language">Language you used</label>
    <select id="language" name="language" required>
      <?php foreach (CSC_LANGUAGES as $code => $label): ?>
        <option value="<?= e($code) ?>"><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit">Save my score</button>
  </form>
  </details>
  <?php endif; ?>

  <form method="post" action="submit.php" style="margin-top:1rem">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="leave">
    <button type="submit" class="secondary">Leave class on this device</button>
  </form>
</section>

<section class="card narrow">
  <h2>My saved scores</h2>
  <?php if ($attempts === []): ?>
    <p class="muted">No scores saved yet.</p>
  <?php else: ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th>Lesson</th><th>Score</th><th>Language</th><th>When</th></tr></thead>
    <tbody>
    <?php foreach ($attempts as $attempt): ?>
      <tr>
        <td><?= (int) $attempt['lesson'] ?>. <?= e(CSC_LESSONS[(int) $attempt['lesson']] ?? '') ?></td>
        <td><?= (int) $attempt['score'] ?>/<?= (int) $attempt['max_score'] ?>
            (<?= e((string) percent((int) $attempt['score'], (int) $attempt['max_score'])) ?>%)</td>
        <td><?= e(CSC_LANGUAGES[$attempt['language']] ?? $attempt['language']) ?></td>
        <td><?= e($attempt['created_at']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</section>
<?php render_footer(); ?>
