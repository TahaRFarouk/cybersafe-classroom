<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';

if (current_teacher_id() !== null) {
    redirect('dashboard.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, password_hash FROM teachers WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $teacher = $stmt->fetch();

    // Verify against a dummy hash when the email is unknown so the response
    // does not reveal whether the account exists.
    $hash = $teacher !== false
        ? (string) $teacher['password_hash']
        : password_hash('dummy-password-for-timing', PASSWORD_DEFAULT);

    if ($teacher !== false && password_verify($password, $hash)) {
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $upd = $pdo->prepare('UPDATE teachers SET password_hash = ? WHERE id = ?');
            $upd->execute([password_hash($password, PASSWORD_DEFAULT), (int) $teacher['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['teacher_id'] = (int) $teacher['id'];
        rotate_csrf();
        flash('success', 'Welcome back!');
        redirect('dashboard.php');
    }
    $error = 'Email or password is incorrect.';
}

render_header('Teacher login', '../');
?>
<section class="card narrow">
  <h1>Teacher login</h1>
  <?php if ($error !== ''): ?>
    <p class="flash flash-error"><?= e($error) ?></p>
  <?php endif; ?>
  <form method="post" action="login.php">
    <?= csrf_field() ?>
    <label for="email">Email</label>
    <input type="email" id="email" name="email" required maxlength="190"
           value="<?= e($email) ?>" autocomplete="email">
    <label for="password">Password</label>
    <input type="password" id="password" name="password" required autocomplete="current-password">
    <button type="submit">Log in</button>
  </form>
  <p class="muted">New here? <a href="register.php">Create a teacher account</a>.</p>
</section>
<?php render_footer(); ?>
