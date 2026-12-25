<?php
// Opening the emailed link shows a button; the login happens on the button's POST,
// so email scanners that pre-open links can't use up the one-time link.
require __DIR__ . '/lib.php';
start_session();
$tok = preg_replace('/[^a-f0-9]/', '', (string)($_REQUEST['t'] ?? ''));
$bad = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $d = db();
    $q = $d->prepare('SELECT parent_id FROM login_tokens WHERE token_hash = ? AND used = 0 AND expires_at > ?');
    $q->execute([hash('sha256', $tok), now()]);
    $pid = (int)($q->fetchColumn() ?: 0);
    if ($pid) {
        $d->prepare('UPDATE login_tokens SET used = 1 WHERE token_hash = ?')->execute([hash('sha256', $tok)]);
        session_regenerate_id(true);
        unset($_SESSION['kid']); $_SESSION['pid'] = $pid;
        redirect('dashboard.php');
    }
    $bad = true;
} elseif ($tok === '') {
    redirect('./');
}

page_top('Log in');
?>
<section class="auth"><div class="authcard">
  <p class="kick">Members</p>
  <?php if ($bad): ?>
    <h1>This link has <span class="hl">expired</span></h1>
    <p class="lead">Login links work once and only for a short time. Ask for a fresh one below.</p>
    <a class="btn" href="./">Send me a new link</a>
  <?php else: ?>
    <h1>Welcome <span class="hl">aboard</span></h1>
    <p class="lead">Tap below to open your mission dashboard.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="t" value="<?= h($tok) ?>"><button class="btn" type="submit">Open my dashboard</button></form>
  <?php endif; ?>
</div></section>
<?php page_bottom();
