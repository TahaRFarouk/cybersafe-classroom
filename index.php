<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

render_header('Home', '');
?>
<section class="card">
  <h1>🛡️ CyberSafe Classroom</h1>
  <p>Interactive online-safety lessons for Algerian high-school students, in English, French and Arabic:
     phishing, passwords &amp; two-factor authentication, fake giveaways, social-media privacy,
     and what to do when something goes wrong.</p>
  <?php if (app_config() === null): ?>
    <p class="flash flash-warning">Setup needed: copy <code>config.example.php</code> to
      <code>config.php</code>, import <code>schema.sql</code>, then reload. See <code>README.md</code>.</p>
  <?php endif; ?>
</section>

<div class="grid">
  <section class="card">
    <h2>👩‍🏫 Teachers</h2>
    <p>Create a class, share its class code with your students, then watch completion
       and average scores for every lesson.</p>
    <?php if (current_teacher_id() !== null): ?>
      <p><a class="button" href="teacher/dashboard.php">Open my dashboard</a></p>
    <?php else: ?>
      <p><a class="button" href="teacher/register.php">Create teacher account</a>
         <a class="button secondary" href="teacher/login.php">Log in</a></p>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>🎓 Students</h2>
    <p>Open the lessons, enter your teacher's class code and a nickname, and your
       score is sent to your teacher when you finish each lesson.
       No email and no password needed — never use your real password as a nickname.</p>
    <p><a class="button" href="lessons.html">Start the lessons</a>
       <a class="button secondary" href="student/join.php">Verify class code</a></p>
  </section>
</div>

<section class="card">
  <h2>Lessons connected</h2>
  <p>The five lessons are included in <code>lessons.html</code> and connected to this dashboard.
     Students enter their class code and nickname there; each finished lesson sends its score
     automatically. The API test page is still available for troubleshooting.</p>
  <p><a class="button" href="lessons.html">Open the five lessons</a>
     <a class="button secondary" href="api-test.php">Test the score API</a></p>
</section>

<section class="card">
  <h2>The five lessons</h2>
  <ol>
    <?php foreach (CSC_LESSONS as $number => $name): ?>
      <li><strong>Lesson <?= (int) $number ?>:</strong> <?= e($name) ?></li>
    <?php endforeach; ?>
  </ol>
</section>
<?php render_footer(); ?>
