<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';

$teacherId = require_teacher();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    if (str_len($name) < 2 || str_len($name) > 120) {
        flash('error', 'Class name must be between 2 and 120 characters.');
        redirect('dashboard.php');
    }
    $code = generate_class_code($pdo);
    $stmt = $pdo->prepare('INSERT INTO classes (teacher_id, name, class_code) VALUES (?, ?, ?)');
    $stmt->execute([$teacherId, $name, $code]);
    flash('success', 'Class created. Share this code with your students: ' . format_class_code($code));
    redirect('class.php?id=' . (int) $pdo->lastInsertId());
}

$stmt = $pdo->prepare(
    'SELECT c.*,
            COUNT(DISTINCT s.id) AS student_count,
            COUNT(DISTINCT a.id) AS attempt_count
       FROM classes c
       LEFT JOIN students s ON s.class_id = c.id
       LEFT JOIN attempts a ON a.class_id = c.id
      WHERE c.teacher_id = ?
      GROUP BY c.id
      ORDER BY c.archived_at IS NOT NULL, c.created_at DESC'
);
$stmt->execute([$teacherId]);
$classes = $stmt->fetchAll();

// Per-lesson completion + average percentage for every class.
$stmt = $pdo->prepare(
    'SELECT a.class_id, a.lesson,
            COUNT(DISTINCT a.student_id) AS students_done,
            AVG(a.score / a.max_score * 100) AS avg_pct
       FROM attempts a
       JOIN classes c ON c.id = a.class_id
      WHERE c.teacher_id = ?
      GROUP BY a.class_id, a.lesson'
);
$stmt->execute([$teacherId]);
$lessonStats = [];
foreach ($stmt->fetchAll() as $row) {
    $lessonStats[(int) $row['class_id']][(int) $row['lesson']] = $row;
}

$stmt = $pdo->prepare(
    'SELECT a.*, s.nickname, c.name AS class_name
       FROM attempts a
       JOIN students s ON s.id = a.student_id
       JOIN classes c ON c.id = a.class_id
      WHERE c.teacher_id = ?
      ORDER BY a.created_at DESC, a.id DESC
      LIMIT 10'
);
$stmt->execute([$teacherId]);
$recent = $stmt->fetchAll();

render_header('Teacher dashboard', '../');
?>
<h1>Teacher dashboard</h1>
<p>New here? Create a class below, copy its code, then use the
   <a href="../api-test.php">API test page</a> to send a practice score and refresh this dashboard.</p>

<section class="card">
  <h2>Create a class</h2>
  <form method="post" action="dashboard.php">
    <?= csrf_field() ?>
    <label for="name">Class name (for example: 2AS Computer Science)</label>
    <input type="text" id="name" name="name" required maxlength="120">
    <button type="submit">Create class &amp; generate code</button>
  </form>
</section>

<?php if ($classes === []): ?>
  <section class="card"><p>No classes yet. Create your first class above, then share its code with students.</p></section>
<?php endif; ?>

<?php foreach ($classes as $class): ?>
  <section class="card">
    <h2>
      <a href="class.php?id=<?= (int) $class['id'] ?>"><?= e($class['name']) ?></a>
      <?php if ($class['archived_at'] !== null): ?><span class="badge archived">Archived</span><?php endif; ?>
      <?php if ((int) $class['code_enabled'] !== 1): ?><span class="badge off">Code disabled</span><?php endif; ?>
    </h2>
    <p>Class code: <span class="big-code"><?= e(format_class_code($class['class_code'])) ?></span></p>
    <p class="muted"><?= (int) $class['student_count'] ?> students ·
       <?= (int) $class['attempt_count'] ?> attempts ·
       created <?= e(substr((string) $class['created_at'], 0, 10)) ?></p>
    <div class="table-wrap">
    <table>
      <thead><tr><th>Lesson</th><th>Students completed</th><th>Average score</th></tr></thead>
      <tbody>
      <?php foreach (CSC_LESSONS as $number => $lessonName): ?>
        <?php $stat = $lessonStats[(int) $class['id']][$number] ?? null; ?>
        <tr>
          <td><?= (int) $number ?>. <?= e($lessonName) ?></td>
          <td><?= $stat ? (int) $stat['students_done'] : 0 ?> / <?= (int) $class['student_count'] ?></td>
          <td><?= $stat ? e(number_format((float) $stat['avg_pct'], 1)) . '%' : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <p class="actions">
      <a class="button small" href="class.php?id=<?= (int) $class['id'] ?>">Open class</a>
      <a class="button small secondary" href="export.php?id=<?= (int) $class['id'] ?>">Export CSV</a>
    </p>
  </section>
<?php endforeach; ?>

<section class="card">
  <h2>Recent attempts</h2>
  <?php if ($recent === []): ?>
    <p class="muted">No attempts yet. When students submit scores, the latest ones appear here.</p>
  <?php else: ?>
    <div class="table-wrap">
    <table>
      <thead><tr><th>When</th><th>Class</th><th>Student</th><th>Lesson</th><th>Score</th><th>Language</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $attempt): ?>
        <tr>
          <td><?= e($attempt['created_at']) ?></td>
          <td><?= e($attempt['class_name']) ?></td>
          <td><?= e($attempt['nickname']) ?></td>
          <td><?= (int) $attempt['lesson'] ?></td>
          <td><?= (int) $attempt['score'] ?> / <?= (int) $attempt['max_score'] ?>
              (<?= e((string) percent((int) $attempt['score'], (int) $attempt['max_score'])) ?>%)</td>
          <td><?= e(CSC_LANGUAGES[$attempt['language']] ?? $attempt['language']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</section>
<?php render_footer(); ?>
