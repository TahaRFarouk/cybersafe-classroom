# CyberSafe Classroom — Lessons + Teacher Dashboard (PHP/MySQL)

A small, hostable CyberSafe Classroom package: the five trilingual lessons in
`lessons.html`, connected to a teacher class-code dashboard (five trilingual
online-safety lessons for Algerian high-school students: phishing, passwords &
2FA, fake giveaways, social-media privacy, incident response).

Teachers create classes and share a class code. Students join with the code and
a **nickname only** — no student email, no student password — and their lesson
scores appear in the teacher dashboard with per-lesson completion, averages, a
student-by-lesson best-score matrix, and CSV export.

Plain PHP + MySQL/MariaDB + plain CSS. No frameworks, no CDN, no build step.

![Lesson page](docs/lessons.png)

![Teacher view of class results](docs/class-results.png)

The class and students in the screenshots are invented.

## Requirements

- PHP **8.1+** with the `pdo_mysql` extension (and `mbstring` recommended)
- MySQL **8** or MariaDB **10.4+**
- A web server (Apache with `.htaccess` support, Nginx, or PHP's built-in
  server for local testing)
- HTTPS in production (see checklist below)

## Quick start (local, XAMPP)

1. Install [XAMPP](https://www.apachefriends.org/) and start **Apache** and **MySQL**.
2. Copy this folder into `C:\xampp\htdocs\cybersafe\` (Windows) or
   `/opt/lampp/htdocs/cybersafe/` (Linux), **or** keep it anywhere and use the
   PHP built-in server in step 6.
3. Open `http://localhost/phpmyadmin`, create a database named `cybersafe`
   (collation `utf8mb4_unicode_ci`).
4. In phpMyAdmin, select the `cybersafe` database → **Import** → choose
   `schema.sql` → Go. This creates `teachers`, `classes`, `students`, `attempts`.
5. Copy `config.example.php` to **`config.php`** and fill in your settings.
   For a default XAMPP install that is usually:

   ```php
   'db' => [
       'host' => '127.0.0.1',
       'port' => 3306,
       'name' => 'cybersafe',
       'user' => 'root',
       'pass' => '',          // XAMPP default; set a real password for anything beyond local testing
   ],
   ```

6. Open `http://localhost/cybersafe/` — or, without Apache, from this folder run:

   ```bash
   php -S localhost:8000
   ```

   then open `http://localhost:8000/`.
7. Register a teacher account, create a class, and share the class code
   (for example `ABCD-2345`) with students. There are **no default/demo
   credentials** — the first teacher registers normally.
8. Students open `http://localhost/cybersafe/lessons.html`, enter the class
   code and nickname, and play. Finished-lesson scores appear automatically
   in the teacher dashboard.

### Command-line alternative

```bash
mysql -u root -p -e "CREATE DATABASE cybersafe CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p cybersafe < schema.sql
cp config.example.php config.php   # then edit config.php
php -S localhost:8000
```

## How it works

### Teacher flow
1. **Register / log in** (`teacher/register.php`, `teacher/login.php`).
   Passwords are stored with `password_hash()` and checked with
   `password_verify()`; sessions use HttpOnly + SameSite=Lax cookies (Secure on
   HTTPS) and are regenerated on login. All state-changing forms carry CSRF tokens.
2. **Create a class** on the dashboard. Each class gets a unique 8-character
   code shown as `XXXX-XXXX`, avoiding ambiguous characters (no I, L, O, 0, 1).
3. **Dashboard** lists every class with its code, student count, attempt count,
   per-lesson completion (students done / total) and average score percentage,
   plus the 10 most recent attempts across your classes.
4. **Class page** shows the student-by-lesson matrix (best score per lesson,
   attempt counts, last activity), class averages, and settings: rename,
   regenerate code, enable/disable code, archive/restore, delete a student,
   or delete the whole class.
5. **Export CSV** downloads every attempt (nickname, lesson, score, percent,
   language, timestamp) for Excel/Sheets analysis.

Archiving a class or disabling its code immediately blocks new joins and score
submissions while keeping existing results visible to the teacher.

### Student flow
1. Open **`lessons.html`** (for example `http://localhost/cybersafe/lessons.html`).
2. Enter the class code and a nickname in the “Join your class” box, then click
   **Verify and play**. The server checks the code immediately: a correct code
   shows “Class verified” with the class name, while a wrong or closed code is
   rejected. The verified code and nickname are remembered on that browser;
   use **Change student** on a shared computer. The lesson page also has
   **Back to home** and **Teacher dashboard** buttons.
3. Play any of the five lessons in English, French or Arabic. When a lesson is
   finished, its score is sent automatically to `api/submit-score.php`, and the
   result screen confirms that the teacher can see it. If the student skipped
   the join box, the result screen asks for the code and nickname before sending.
4. Teachers can share a prefilled link such as
   `lessons.html?class=ABCD-2345` (add `&nickname=Amine2` only for a personal link).

Alternatively, `student/join.php` verifies code + nickname and redirects
straight to `lessons.html` for that class. `student/submit.php` is only a
backup page showing saved scores and a manual score form.

## API: submit scores from the lesson pages

> **Included:** `lessons.html` contains all five trilingual lessons and is
> already connected to this API. Keep it in the same folder as `api/` so its
> relative request to `api/submit-score.php` works on XAMPP and normal hosting.
>
> For troubleshooting, open **`api-test.php`**, paste a real class code from
> the teacher dashboard, send the test score, then refresh the dashboard.

The lesson pages can save scores automatically at the end of each lesson:

```
POST /api/submit-score.php
Content-Type: application/json

{
  "class_code": "ABCD-2345",
  "nickname": "Amine2",
  "lesson": 1,
  "score": 120,
  "max_score": 135,
  "language": "ar"
}
```

Success returns `201`:

```json
{ "ok": true, "attempt_id": 42, "class_name": "2AS Computer Science",
  "nickname": "Amine2", "lesson": 1, "score": 120, "max_score": 135,
  "percent": 88.9, "language": "ar" }
```

Errors return JSON with `ok: false` and an `error` message
(`400` invalid input, `404` unknown/closed class code, `413` body too large,
`429` rate limit, `503` server not set up). Form-encoded POST bodies with the
same field names are accepted too. Unlike the web join form, the API reuses an
existing nickname in the class, because the same student submits once per lesson.

### Integration snippet

Ask the student for class code + nickname once (for example on the course home
screen, stored in `localStorage`), then call this when a lesson finishes:

```js
async function saveCyberSafeScore({ lesson, score, maxScore, language }) {
  const classCode = localStorage.getItem('csc_class_code'); // e.g. "ABCD-2345"
  const nickname  = localStorage.getItem('csc_nickname');   // e.g. "Amine2"
  if (!classCode || !nickname) return; // student is practising without a class

  try {
    const res = await fetch('https://YOUR-DOMAIN.example/cybersafe/api/submit-score.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        class_code: classCode,
        nickname,
        lesson,                 // 1..5
        score,                  // shield points earned
        max_score: maxScore,    // shield points possible
        language,               // "en" | "fr" | "ar"
      }),
    });
    const data = await res.json();
    if (!data.ok) console.warn('Score not saved:', data.error);
  } catch (err) {
    console.warn('Score not saved (offline?):', err);
  }
}

// Example: end of Lesson 1
saveCyberSafeScore({ lesson: 1, score: 120, maxScore: 135, language: 'ar' });
```

Replace `YOUR-DOMAIN.example/cybersafe` with wherever you host this dashboard.
The endpoint sends CORS headers (`Access-Control-Allow-Origin: *`, no cookies),
so lesson pages hosted on a different domain can call it.

> **Honesty note:** because students have no passwords, anyone who knows a
> class code can submit a score under any nickname, and client-submitted
> scores can be spoofed by editing the request. Validation limits damage
> (lesson 1–5, score within range, active class only, 8 KB payload cap,
> max 20 submissions per student per minute), but treat results as
> **classroom feedback and motivation, not high-stakes grading**. Regenerate
> or disable the class code if it leaks beyond your class.

## Production hosting checklist

- [ ] **HTTPS everywhere** (free via Let's Encrypt on most hosts). Session
      cookies automatically get the `Secure` flag on HTTPS.
- [ ] Point the domain/subdomain document root at this folder, or a subfolder
      such as `public_html/cybersafe/`.
- [ ] Create a dedicated MySQL user with rights only on the `cybersafe`
      database and a strong password; put it in `config.php` (never commit
      `config.php` — it is already in `.gitignore`).
- [ ] Confirm `config.php`, `schema.sql` and `README.md` are **not** reachable
      in a browser. The included `.htaccess` blocks them on Apache. On Nginx add:

      ```nginx
      location ~* ^/(config\.php|config\.example\.php|schema\.sql|README\.md)$ { deny all; }
      location ^~ /includes/ { deny all; }
      ```

      (adjust paths if the app lives in a subfolder).
- [ ] Keep PHP updated (8.1+); disable `display_errors` in production
      `php.ini` (the app already turns it off and logs errors instead).
- [ ] Back up the database regularly (hosting panel backup or
      `mysqldump cybersafe > backup.sql`) and test restoring once.
- [ ] Only set `'trust_proxy' => true` in `config.php` if a trusted reverse
      proxy sets `X-Forwarded-Proto`; leave it `false` otherwise.
- [ ] After the course ends, archive classes; delete classes/students when
      data is no longer needed (see privacy notes).

## Security & privacy notes (minors)

- **Minimal data by design:** students are a nickname + scores. No email, no
  real name requirement, no password, no photos, no tracking cookies beyond
  the session cookie.
- Tell students to use a nickname, not their full name, and never a real
  password. Get school/parent permission according to your school's rules
  before a classroom pilot.
- Teacher passwords are hashed (`password_hash`), all SQL uses PDO prepared
  statements, output is escaped, and forms use CSRF tokens.
- **Deletion:** teachers can delete an individual student (with all attempts)
  or a whole class from the class page. Deleting a teacher row in the
  database cascades to their classes, students and attempts.
- Scores are self-reported by the browser (see honesty note above) — do not
  use them alone for official grades or discipline.

## Project layout

```
index.php                  Landing page
lessons.html               Five trilingual lessons, connected to the score API
api-test.php               Browser test page simulating a lesson score submission
config.example.php         Copy to config.php with your DB settings
schema.sql                 MySQL/MariaDB schema
assets/style.css           Plain responsive CSS (no CDN)
includes/bootstrap.php     Session, DB, CSRF, validation helpers
includes/layout.php        Header/footer
teacher/                   register, login, logout, dashboard, class, export (CSV)
student/                   verify code + nickname, backup manual score page
api/verify-class.php       JSON class-code verification and student join
api/submit-score.php       JSON score submission for the lesson pages
```

## Known limitations / future work

- Dashboard UI is English-only in v1 (student-facing lesson content is already
  trilingual; translating the dashboard, including Arabic RTL, is future work).
- No teacher password-reset email flow yet — reset manually in the database
  (`UPDATE teachers SET password_hash = ...`) or re-register. Add email reset
  before offering this to many teachers.
- No login rate-limiting beyond generic error messages; put the site behind
  HTTPS and consider host-level protection (e.g. fail2ban / WAF) for public use.
- Scores can be spoofed (see honesty note). Signed score tokens from the
  lesson pages would be needed for trustworthy results.
- One teacher owns each class; co-teaching/sharing a class is not supported yet.
