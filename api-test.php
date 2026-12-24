<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

render_header('API test', '');
?>
<section class="card narrow">
  <h1>Test the score API</h1>
  <p>This troubleshooting page simulates what <code>lessons.html</code> does at the end of a lesson:
     it sends the student's class code, nickname and score to the dashboard.</p>
  <ol>
    <li>Log in as a teacher and create a class in the dashboard.</li>
    <li>Copy the class code (for example <code>ABCD-2345</code>).</li>
    <li>Paste it below, keep or change the test nickname and score, then send.</li>
    <li>Refresh the teacher dashboard. The test attempt should appear.</li>
  </ol>

  <form id="api-test-form">
    <label for="class_code">Class code</label>
    <input type="text" id="class_code" name="class_code" required maxlength="9"
           placeholder="ABCD-2345" autocomplete="off">

    <label for="nickname">Student nickname</label>
    <input type="text" id="nickname" name="nickname" required maxlength="32" value="Amine2">

    <label for="lesson">Lesson</label>
    <select id="lesson" name="lesson">
      <?php foreach (CSC_LESSONS as $number => $name): ?>
        <option value="<?= (int) $number ?>">Lesson <?= (int) $number ?> — <?= e($name) ?></option>
      <?php endforeach; ?>
    </select>

    <label for="score">Score</label>
    <input type="number" id="score" name="score" required min="0" max="1000" value="120">

    <label for="max_score">Maximum score</label>
    <input type="number" id="max_score" name="max_score" required min="1" max="1000" value="135">

    <label for="language">Language</label>
    <select id="language" name="language">
      <option value="ar" selected>Arabic (ar)</option>
      <option value="fr">French (fr)</option>
      <option value="en">English (en)</option>
    </select>

    <button type="submit">Send test score to API</button>
  </form>

  <h2>API response</h2>
  <pre id="api-result" aria-live="polite">Nothing sent yet.</pre>
  <p><a href="teacher/dashboard.php">Open teacher dashboard</a> ·
     <a href="lessons.html">Open lessons</a> ·
     <a href="student/join.php">Verify a class code</a> ·
     <a href="api/submit-score.php" target="_blank" rel="noopener">Check API address</a></p>
  <p>The API address check should show a short JSON message saying to use POST.
     If it shows a 404 page, PHP code, or a warning instead, send a screenshot of that page.</p>
</section>

<script>
document.getElementById('api-test-form').addEventListener('submit', async function (event) {
  event.preventDefault();
  const result = document.getElementById('api-result');
  const payload = {
    class_code: document.getElementById('class_code').value.trim(),
    nickname: document.getElementById('nickname').value.trim(),
    lesson: Number(document.getElementById('lesson').value),
    score: Number(document.getElementById('score').value),
    max_score: Number(document.getElementById('max_score').value),
    language: document.getElementById('language').value
  };

  result.textContent = 'Sending...';
  try {
    const response = await fetch('api/submit-score.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const raw = await response.text();
    let data = null;
    try {
      data = JSON.parse(raw);
    } catch (parseError) {
      result.textContent = 'HTTP ' + response.status + ' from ' + response.url
        + '\nThe API did not return JSON. Raw response begins:\n\n'
        + raw.slice(0, 1000)
        + '\n\nSend a screenshot of this box for help.';
      return;
    }
    result.textContent = 'HTTP ' + response.status + '\n' + JSON.stringify(data, null, 2)
      + (data.ok ? '\n\nSuccess. Refresh the teacher dashboard to see this attempt.' : '');
  } catch (error) {
    result.textContent = 'Could not reach the API. Check that Apache/MySQL are running '
      + 'and that this page was opened through http://localhost/... (not as a file).\n' + error;
  }
});
</script>
<?php render_footer(); ?>
