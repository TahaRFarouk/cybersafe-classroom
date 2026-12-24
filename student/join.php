<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';

$error = '';
$codeInput = (string) ($_GET['class'] ?? $_GET['class_code'] ?? '');
$nicknameInput = (string) ($_GET['nickname'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $codeInput = (string) ($_POST['class_code'] ?? '');
    $nicknameInput = (string) ($_POST['nickname'] ?? '');
    $code = normalize_class_code($codeInput);
    [$nickname, $nicknameError] = validate_nickname($nicknameInput);

    if (strlen($code) !== 8) {
        $error = 'Class code should look like ABCD-2345. Check it and try again.';
    } elseif ($nicknameError !== '') {
        $error = $nicknameError;
    } else {
        $pdo = db();
        $class = find_active_class($pdo, $code);
        if ($class === null) {
            $error = 'That class code was not found, or the class is closed. Ask your teacher to check the code.';
        } else {
            // Reuse the same nickname when a student returns on another day/device.
            $student = api_student($pdo, $class, $nickname);
            session_regenerate_id(true);
            $_SESSION['student_id'] = (int) $student['id'];
            $_SESSION['student_class_id'] = (int) $class['id'];
            rotate_csrf();
            $query = http_build_query([
                'class' => format_class_code($class['class_code']),
                'nickname' => $student['nickname'],
            ]);
            redirect('../lessons.html?' . $query);
        }
    }
}

render_header('Join a class', '../');
?>
<section class="card narrow">
  <h1>Verify your class</h1>
  <p class="muted">Enter the code from your teacher and choose a nickname.
     If the code is correct, you go straight to the lessons for that class.
     No email, no password — and never use a real password as your nickname.</p>
  <?php if ($error !== ''): ?>
    <p class="flash flash-error"><?= e($error) ?></p>
  <?php endif; ?>
  <form method="post" action="join.php">
    <?= csrf_field() ?>
    <label for="class_code">Class code</label>
    <input type="text" id="class_code" name="class_code" required maxlength="12"
           placeholder="ABCD-2345" autocomplete="off" autocapitalize="characters"
           value="<?= e($codeInput) ?>">
    <label for="nickname">Nickname</label>
    <input type="text" id="nickname" name="nickname" required maxlength="32"
           placeholder="For example: Amine2" autocomplete="off"
           value="<?= e($nicknameInput) ?>">
    <button type="submit">Verify code and start lessons</button>
  </form>
</section>
<?php render_footer(); ?>
