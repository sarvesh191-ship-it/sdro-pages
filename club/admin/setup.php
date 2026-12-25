<?php
// First-run setup: choose the admin password and paste the Razorpay webhook secret.
// Works only until an admin password exists; after that it is locked.
require dirname(__DIR__) . '/lib.php';
start_session();
$c = cfg();
if ($c['admin_hash'] !== '') { redirect('./'); }

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $pw = (string)($_POST['password'] ?? '');
    $pw2 = (string)($_POST['password2'] ?? '');
    $secret = trim((string)($_POST['secret'] ?? ''));
    if (strlen($pw) < 10) { $err = 'Use at least 10 characters for the admin password.'; }
    elseif ($pw !== $pw2) { $err = 'The two passwords don’t match.'; }
    else {
        $c['admin_hash'] = password_hash($pw, PASSWORD_DEFAULT);
        $c['webhook_secret'] = $secret;
        $c['cron_key'] = bin2hex(random_bytes(16));
        save_cfg($c);
        session_regenerate_id(true);
        $_SESSION['admin'] = 1;
        redirect('./?tab=settings&saved=1');
    }
}
page_top('Admin setup');
?>
<section class="auth"><div class="authcard">
  <p class="kick">One-time setup</p>
  <h1>Set up the <span class="hl">admin</span></h1>
  <p class="lead">Choose the password you’ll use to manage missions, workshops, members and certificates. This page locks itself once it’s done.</p>
  <?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <label for="pw">Admin password (10+ characters)</label><input id="pw" name="password" type="password" autocomplete="new-password" required minlength="10">
    <label for="pw2">Type it again</label><input id="pw2" name="password2" type="password" autocomplete="new-password" required minlength="10">
    <label for="sec">Razorpay webhook secret (you can add it later in Settings)</label><input id="sec" name="secret" type="password" autocomplete="off">
    <button class="btn" type="submit">Save and continue</button>
  </form>
</div></section>
<?php page_bottom();
