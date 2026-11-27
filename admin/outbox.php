<?php
/** Shows the emails the site has "sent" (saved in storage/mail_outbox because XAMPP has no mail server). */
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$dir = ROOT_PATH . '/storage/mail_outbox';
$files = is_dir($dir) ? glob($dir . '/*.html') : [];
rsort($files); // newest first

$emails = [];
foreach (array_slice($files, 0, 100) as $file) {
    $first = fgets(fopen($file, 'r'));
    preg_match('/To: (.*?) \| Subject: (.*?) \| Sent: (.*?) -->/', (string) $first, $m);
    $emails[basename($file)] = ['to' => $m[1] ?? '?', 'subject' => $m[2] ?? basename($file), 'sent' => $m[3] ?? ''];
}

// basename() + the regex stop anyone reading files outside the outbox folder
$selected = basename((string) ($_GET['view'] ?? ''));
$body = null;
if ($selected && preg_match('/^[\w-]+\.html$/', $selected) && isset($emails[$selected])) {
    $body = file_get_contents($dir . '/' . $selected);
}

$pageTitle = 'Email outbox';
require __DIR__ . '/includes/header.php';
?>

<h1 class="h3">Email outbox</h1>
<p class="text-muted">Every email the shop sends (order confirmations, status updates, password resets, stock alerts) is saved here, so the site can be tested without a mail server.</p>

<div class="row g-4">
  <div class="col-xl-5">
    <div class="list-group" style="max-height: 600px; overflow-y: auto">
      <?php if (!$emails): ?><div class="list-group-item text-muted">No emails yet. Place an order or request a password reset.</div><?php endif; ?>
      <?php foreach ($emails as $file => $em): ?>
        <a href="<?= url('admin/outbox.php?view=' . urlencode($file)) ?>" class="list-group-item list-group-item-action <?= $file === $selected ? 'active' : '' ?>">
          <div class="d-flex justify-content-between"><strong class="text-truncate"><?= e($em['subject']) ?></strong><small class="text-nowrap ms-2"><?= e($em['sent'] ? date('j M H:i', strtotime($em['sent'])) : '') ?></small></div>
          <small>To: <?= e($em['to']) ?></small>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="col-xl-7">
    <?php if ($body !== null): ?>
      <!-- sandbox: the email is shown without running any scripts -->
      <iframe class="email-frame" sandbox="allow-popups allow-popups-to-escape-sandbox" srcdoc="<?= e($body) ?>" title="Email preview"></iframe>
    <?php else: ?>
      <div class="border rounded bg-white p-5 text-center text-muted">Choose an email to read it.</div>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
