<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';

if (current_teacher_id() !== null) {
    redirect('dashboard.php');
}

$errors = [];
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    if (str_len($name) < 2 || str_len($name) > 100) {
        $errors[] = 'Please enter your name (2-100 characters).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (strlen($password) < 10) {
        $errors[] = 'Password must be at least 10 characters.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if ($errors === []) {
        $pdo = db();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO teachers (name, email, password_hash) VALUES (?, ?, ?)'
            );
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['teacher_id'] = (int) $pdo->lastInsertId();
            rotate_csrf();
            flash('success', 'Welcome! Your teacher account is ready. Create your first class below.');
            redirect('dashboard.php');
        } catch (PDOException $ex) {
            if ((string) $ex->getCode() === '23000') {
                $errors[] = 'An account with this email already exists. Try logging in instead.';
            } else {
                throw $ex;
            }
        }
    }
}

render_header('Teacher register', '../');
?>
<section class="card narrow">
  <h1>Create a teacher account</h1>
  <?php foreach ($errors as $error): ?>
    <p class="flash flash-error"><?= e($error) ?></p>
  <?php endforeach; ?>
  <form method="post" action="register.php" autocomplete="on">
    <?= csrf_field() ?>
    <label for="name">Your name</label>
    <input type="text" id="name" name="name" required maxlength="100"
           value="<?= e($name) ?>" autocomplete="name">
    <label for="email">Email</label>
    <input type="email" id="email" name="email" required maxlength="190"
           value="<?= e($email) ?>" autocomplete="email">
    <label for="password">Password (at least 10 characters)</label>
    <input type="password" id="password" name="password" required minlength="10"
           autocomplete="new-password">
    <label for="password_confirm">Repeat password</label>
    <input type="password" id="password_confirm" name="password_confirm" required
           autocomplete="new-password">
    <button type="submit">Create account</button>
  </form>
  <p class="muted">Already registered? <a href="login.php">Log in</a>.</p>
</section>
<?php render_footer(); ?>
