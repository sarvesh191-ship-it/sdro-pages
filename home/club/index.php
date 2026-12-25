<?php
require __DIR__ . '/lib.php';
start_session();
if (current_parent() || current_student()) { redirect('dashboard.php'); }

$sent = false; $err = ''; $kerr = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['who'] ?? '') === 'student') {
    check_csrf();
    $u = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)($_POST['username'] ?? '')));
    $code = norm_login((string)($_POST['code'] ?? ''));
    if ($u === '' || $code === '') {
        $kerr = 'Please type your username and secret code.';
    } elseif (rate_limited('kid-ip:' . client_ip(), 20, 900) || rate_limited('kid-u:' . $u, 6, 900)) {
        $kerr = 'Too many tries. Please wait 15 minutes, or ask your parent for your login.';
    } else {
        $q = db()->prepare('SELECT id, code FROM children WHERE username = ?'); $q->execute([$u]);
        $c = $q->fetch();
        if ($c && $c['code'] !== '' && hash_equals(norm_login($c['code']), $code)) {
            session_regenerate_id(true);
            unset($_SESSION['pid']);
            $_SESSION['kid'] = (int)$c['id'];
            redirect('dashboard.php');
        }
        $kerr = 'That username or secret code doesn’t match. Check with your parent and try again.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email = strtolower(clean_text((string)($_POST['email'] ?? ''), 160));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Please enter a valid email address.';
    } elseif (rate_limited('login-ip:' . client_ip(), 8, 900) || rate_limited('login-em:' . $email, 4, 900)) {
        $err = 'Too many attempts. Please wait 15 minutes and try again.';
    } else {
        $q = db()->prepare('SELECT id, name FROM parents WHERE email = ?'); $q->execute([$email]);
        if ($p = $q->fetch()) {
            $link = new_login_link((int)$p['id'], 20 * 60);
            send_mail($email, 'Your 1% Space Club login link', email_shell(
                '<p>' . ($p['name'] !== '' ? 'Hi ' . h($p['name']) . ',' : 'Hi,') . '</p><p>Tap the button to open your mission dashboard.</p>'
                . email_button($link, 'Log in to the dashboard')
                . '<p style="font-size:13px;color:#5B6580">This link works once and expires in 20 minutes. If you didn’t ask for it, you can ignore this email.</p>'));
        }
        $sent = true;   // same message either way, so nobody can test which emails are members
    }
}

page_top('Log in');
?>
<section class="auth">
  <div class="authcard">
    <p class="kick">Members</p>
    <h1>Your mission <span class="hl">dashboard</span></h1>
    <?php if ($sent): ?>
      <div class="note ok"><b>Check your email.</b> If this address belongs to a 1% Space Club membership, we’ve sent a login link. It expires in 20 minutes. Don’t forget to check spam or promotions.</div>
      <p class="muted"><a href="./">Use a different email</a></p>
    <?php else: ?>
      <h2 class="sub">🚀 Student login</h2>
      <p class="lead">Type the username and secret code your parent gave you.</p>
      <?php if ($kerr): ?><div class="note bad"><?= h($kerr) ?></div><?php endif; ?>
      <form method="post" class="stack">
        <?= csrf_field() ?><input type="hidden" name="who" value="student">
        <label for="un">Username</label>
        <input id="un" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" required placeholder="e.g. aarav427">
        <label for="code">Secret code</label>
        <input id="code" name="code" type="password" autocomplete="current-password" autocapitalize="characters" required placeholder="e.g. COMET-4821">
        <button class="btn" type="submit">Enter mission control</button>
      </form>
      <hr class="or">
      <h2 class="sub">Parent login</h2>
      <p class="lead">Enter the email you used when you paid. We’ll send you a one-tap login link. No password needed.</p>
      <?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
      <form method="post" class="stack">
        <?= csrf_field() ?><input type="hidden" name="who" value="parent">
        <label for="email">Parent’s email</label>
        <input id="email" name="email" type="email" autocomplete="email" required placeholder="you@example.com">
        <button class="btn ghost" type="submit">Send my login link</button>
      </form>
      <p class="muted">Not a member yet? <a href="/space-club/">Join the 1% Space Club</a></p>
    <?php endif; ?>
  </div>
</section>
<?php page_bottom();
