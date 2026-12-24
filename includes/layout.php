<?php
declare(strict_types=1);

/** Page header/footer. $base is '' at the app root and '../' in subfolders. */

function render_header(string $title, string $base = ''): void
{
    $teacherId = function_exists('current_teacher_id') ? current_teacher_id() : null;
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · CyberSafe Classroom</title>
<link rel="stylesheet" href="<?= e($base) ?>assets/style.css">
</head>
<body>
<header class="site-header">
  <a class="brand" href="<?= e($base) ?>index.php">🛡️ CyberSafe Classroom</a>
  <nav aria-label="Main">
    <a href="<?= e($base) ?>lessons.html">Lessons</a>
    <a href="<?= e($base) ?>student/join.php">Verify class code</a>
    <?php if ($teacherId !== null): ?>
      <a href="<?= e($base) ?>teacher/dashboard.php">Teacher dashboard</a>
      <form class="inline-form" method="post" action="<?= e($base) ?>teacher/logout.php">
        <?= csrf_field() ?>
        <button type="submit" class="link-button">Log out</button>
      </form>
    <?php else: ?>
      <a href="<?= e($base) ?>teacher/login.php">Teacher login</a>
      <a href="<?= e($base) ?>teacher/register.php">Teacher register</a>
    <?php endif; ?>
  </nav>
</header>
<main class="container">
<?php foreach (take_flashes() as $flash): ?>
  <p class="flash flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></p>
<?php endforeach; ?>
<?php
}

function render_footer(): void
{
    ?>
</main>
<footer class="site-footer">
  <p>CyberSafe Classroom — online safety lessons for Algerian high-school students.
     Students join with a class code and nickname only; no student email or password is collected.</p>
</footer>
</body>
</html>
<?php
}
