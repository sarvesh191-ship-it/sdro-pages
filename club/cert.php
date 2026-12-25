<?php
// Certificate page. Anyone with the link (its unguessable code) can view it, so families can share it.
require __DIR__ . '/lib.php';
$code = preg_replace('/[^A-Z0-9]/', '', strtoupper((string)($_GET['c'] ?? '')));
$q = db()->prepare('SELECT cf.*, ch.name AS child FROM certificates cf JOIN children ch ON ch.id = cf.child_id WHERE cf.code = ?');
$q->execute([$code]);
$c = $code !== '' ? $q->fetch() : false;
$me = current_parent();
page_top('Certificate', $me ? '<a href="dashboard.php">← Dashboard</a>' : '');
if (!$c) {
    http_response_code(404);
    echo '<div class="note bad">We couldn’t find a certificate with that ID. Please check the link.</div>';
    page_bottom(); exit;
}
?>
<section class="certpage">
  <p class="kick">Certificate · verified</p>
  <h1><?= h($c['title']) ?></h1>
  <p class="lead">Awarded to <b><?= h($c['child']) ?></b> on <?= date('j F Y', (int)$c['issued_at']) ?>. Certificate ID <?= h($c['code']) ?>.</p>
  <div id="certbox" data-name="<?= h($c['child']) ?>" data-title="<?= h($c['title']) ?>" data-desc="<?= h($c['description']) ?>"
       data-date="<?= h(date('j F Y', (int)$c['issued_at'])) ?>" data-year="<?= h(date('Y', (int)$c['issued_at'])) ?>" data-code="<?= h($c['code']) ?>">
    <p id="certwait" class="muted">Preparing the certificate…</p>
    <img id="certimg" alt="Certificate: <?= h($c['title']) ?> awarded to <?= h($c['child']) ?>" hidden>
  </div>
  <p><a id="certdl" class="btn" hidden>Download certificate (PNG)</a></p>
</section>
<script src="assets/cert.js?v=1"></script>
<?php page_bottom();
