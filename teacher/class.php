<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';

$teacherId = require_teacher();
$pdo = db();
$classId = filter_var($_GET['id'] ?? $_POST['id'] ?? null, FILTER_VALIDATE_INT);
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'rename') {
        $name = trim((string) ($_POST['name'] ?? ''));
        if (str_len($name) < 2 || str_len($name) > 120) {
            flash('error', 'Class name must be between 2 and 120 characters.');
        } else {
            $upd = $pdo->prepare('UPDATE classes SET name = ? WHERE id = ? AND teacher_id = ?');
            $upd->execute([$name, $classId, $teacherId]);
            flash('success', 'Class renamed.');
        }
    } elseif ($action === 'regenerate_code') {
        $code = generate_class_code($pdo);
        $upd = $pdo->prepare('UPDATE classes SET class_code = ? WHERE id = ? AND teacher_id = ?');
        $upd->execute([$code, $classId, $teacherId]);
        flash('success', 'New class code: ' . format_class_code($code) . ' (the old code no longer works)');
    } elseif ($action === 'toggle_code') {
        $enabled = (int) $class['code_enabled'] === 1 ? 0 : 1;
        $upd = $pdo->prepare('UPDATE classes SET code_enabled = ? WHERE id = ? AND teacher_id = ?');
        $upd->execute([$enabled, $classId, $teacherId]);
        flash('success', $enabled ? 'Class code enabled. Students can join again.'
                                   : 'Class code disabled. New joins and submissions are blocked.');
    } elseif ($action === 'archive') {
        $upd = $pdo->prepare('UPDATE classes SET archived_at = NOW() WHERE id = ? AND teacher_id = ?');
        $upd->execute([$classId, $teacherId]);
        flash('success', 'Class archived. Students can no longer join or submit.');
    } elseif ($action === 'unarchive') {
        $upd = $pdo->prepare('UPDATE classes SET archived_at = NULL WHERE id = ? AND teacher_id = ?');
        $upd->execute([$classId, $teacherId]);
        flash('success', 'Class restored from archive.');
    } elseif ($action === 'delete_student') {
        $studentId = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
        if ($studentId !== false) {
            $del = $pdo->prepare('DELETE FROM students WHERE id = ? AND class_id = ?');
            $del->execute([$studentId, $classId]);
            flash('success', 'Student and their attempts were deleted.');
        }
    } elseif ($action === 'delete_class') {
        if (($_POST['confirm'] ?? '') !== 'yes') {
            flash('error', 'Tick the confirmation box to delete this class.');
            redirect('class.php?id=' . $classId);
        }
        $del = $pdo->prepare('DELETE FROM classes WHERE id = ? AND teacher_id = ?');
        $del->execute([$classId, $teacherId]);
        flash('success', 'Class, its students and all attempts were deleted.');
        redirect('dashboard.php');
    }
    redirect('class.php?id=' . $classId);
}

// Students + all attempts, assembled into a best-score matrix in PHP
// (class sizes are small, so this stays simple and readable).
$stmt = $pdo->prepare('SELECT * FROM students WHERE class_id = ? ORDER BY nickname_key');
$stmt->execute([$classId]);
$students = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT * FROM attempts WHERE class_id = ? ORDER BY created_at, id');
$stmt->execute([$classId]);
$best = [];       // [student_id][lesson] = attempt row with highest percentage
$attemptCounts = [];
$lastSeen = [];
foreach ($stmt->fetchAll() as $attempt) {
    $sid = (int) $attempt['student_id'];
    $lesson = (int) $attempt['lesson'];
    $attemptCounts[$sid][$lesson] = ($attemptCounts[$sid][$lesson] ?? 0) + 1;
    $lastSeen[$sid] = $attempt['created_at'];
    $pct = percent((int) $attempt['score'], (int) $attempt['max_score']);
    if (!isset($best[$sid][$lesson]) ||
        $pct > percent((int) $best[$sid][$lesson]['score'], (int) $best[$sid][$lesson]['max_score'])) {
        $best[$sid][$lesson] = $attempt;
    }
}

$lessonAverages = [];
foreach (CSC_LESSONS as $number => $lessonName) {
    $pcts = [];
    foreach ($students as $student) {
        $row = $best[(int) $student['id']][$number] ?? null;
        if ($row !== null) {
            $pcts[] = percent((int) $row['score'], (int) $row['max_score']);
        }
    }
    $lessonAverages[$number] = [
        'done' => count($pcts),
        'avg' => $pcts === [] ? null : round(array_sum($pcts) / count($pcts), 1),
    ];
}

render_header($class['name'], '../');
?>
<p><a href="dashboard.php">← Back to dashboard</a></p>
<h1><?= e($class['name']) ?>
  <?php if ($class['archived_at'] !== null): ?><span class="badge archived">Archived</span><?php endif; ?>
  <?php if ((int) $class['code_enabled'] !== 1): ?><span class="badge off">Code disabled</span><?php endif; ?>
</h1>
<p>Share this code with your students:</p>
<p><span class="big-code"><?= e(format_class_code($class['class_code'])) ?></span></p>
<p class="muted">Students open <code>lessons.html</code> (or <code>student/join.php</code>),
   verify this code with a nickname, and go straight to the lessons.
   <?= count($students) ?> students joined.</p>

<section class="card">
  <h2>Student results (best score per lesson)</h2>
  <?php if ($students === []): ?>
    <p class="muted">No students yet. Share the class code to get started.</p>
  <?php else: ?>
  <div class="table-wrap">
  <table>
    <thead>
      <tr><th>Student</th>
      <?php foreach (CSC_LESSONS as $number => $lessonName): ?><th>L<?= (int) $number ?></th><?php endforeach; ?>
      <th>Last activity</th><th></th></tr>
    </thead>
    <tbody>
    <?php foreach ($students as $student): ?>
      <?php $sid = (int) $student['id']; ?>
      <tr>
        <td><strong><?= e($student['nickname']) ?></strong></td>
        <?php foreach (CSC_LESSONS as $number => $lessonName): ?>
          <?php $row = $best[$sid][$number] ?? null; ?>
          <td><?php if ($row !== null): ?>
                <?= (int) $row['score'] ?>/<?= (int) $row['max_score'] ?>
                (<?= e((string) percent((int) $row['score'], (int) $row['max_score'])) ?>%)
                <?php if (($attemptCounts[$sid][$number] ?? 0) > 1): ?>
                  <span class="muted">×<?= (int) $attemptCounts[$sid][$number] ?></span>
                <?php endif; ?>
              <?php else: ?>—<?php endif; ?>
          </td>
        <?php endforeach; ?>
        <td><?= e($lastSeen[$sid] ?? '—') ?></td>
        <td>
          <form method="post" action="class.php?id=<?= (int) $classId ?>"
                onsubmit="return confirm('Delete this student and all their attempts?');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_student">
            <input type="hidden" name="student_id" value="<?= $sid ?>">
            <button type="submit" class="small secondary">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr><th>Class average (best)</th>
      <?php foreach (CSC_LESSONS as $number => $lessonName): ?>
        <th><?= $lessonAverages[$number]['avg'] === null ? '—'
                : e((string) $lessonAverages[$number]['avg']) . '% (' . $lessonAverages[$number]['done'] . ' done)' ?></th>
      <?php endforeach; ?>
      <th colspan="2"></th></tr>
    </tfoot>
  </table>
  </div>
  <?php endif; ?>
  <p class="actions"><a class="button small" href="export.php?id=<?= (int) $classId ?>">Export all attempts as CSV</a></p>
</section>

<section class="card">
  <h2>Class settings</h2>
  <form method="post" action="class.php?id=<?= (int) $classId ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="rename">
    <label for="name">Class name</label>
    <input type="text" id="name" name="name" required maxlength="120" value="<?= e($class['name']) ?>">
    <button type="submit" class="secondary">Rename</button>
  </form>

  <div class="actions">
    <form method="post" action="class.php?id=<?= (int) $classId ?>"
          onsubmit="return confirm('Generate a new code? The old code will stop working.');">
      <?= csrf_field() ?><input type="hidden" name="action" value="regenerate_code">
      <button type="submit" class="secondary">Regenerate code</button>
    </form>
    <form method="post" action="class.php?id=<?= (int) $classId ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="toggle_code">
      <button type="submit" class="secondary">
        <?= (int) $class['code_enabled'] === 1 ? 'Disable code' : 'Enable code' ?>
      </button>
    </form>
    <?php if ($class['archived_at'] === null): ?>
    <form method="post" action="class.php?id=<?= (int) $classId ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="archive">
      <button type="submit" class="secondary">Archive class</button>
    </form>
    <?php else: ?>
    <form method="post" action="class.php?id=<?= (int) $classId ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="unarchive">
      <button type="submit" class="secondary">Restore class</button>
    </form>
    <?php endif; ?>
  </div>
</section>

<section class="card">
  <h2>Delete this class</h2>
  <p class="muted">Permanently deletes the class, its students and all attempts. This cannot be undone.
     Use it when a course ends or a student/parent asks for their data to be removed.</p>
  <form method="post" action="class.php?id=<?= (int) $classId ?>"
        onsubmit="return confirm('Permanently delete this class and all its data?');">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="delete_class">
    <label><input type="checkbox" name="confirm" value="yes" required>
      I understand this permanently deletes the class and all student data in it.</label>
    <button type="submit" class="danger">Delete class</button>
  </form>
</section>
<?php render_footer(); ?>
