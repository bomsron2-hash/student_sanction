<?php
require __DIR__ . '/config.php';

$exists = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
$msg = '';
$created = false;

if (!$exists && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $username = trim($_POST['username'] ?? '');
    $name     = trim($_POST['full_name'] ?? '');
    $pass     = $_POST['password'] ?? '';

    if ($username === '' || $name === '' || strlen($pass) < 8) {
        $msg = 'Fill in all fields. The password must be at least 8 characters.';
    } else {
        db()->prepare("INSERT INTO users (username, password_hash, full_name, role) VALUES (?, ?, ?, 'admin')")
            ->execute([$username, password_hash($pass, PASSWORD_DEFAULT), $name]);
        $created = true;
    }
}
?>
<!doctype html>
<html><head><meta charset="utf-8"><title>Create admin</title>
<style>body{font-family:system-ui,Arial;max-width:420px;margin:60px auto}input{width:100%;padding:8px;margin:4px 0 12px;box-sizing:border-box}button{padding:9px 16px}</style>
</head><body>
<h2>Create admin account</h2>
<?php if ($exists): ?>
  <p>An admin account already exists. <strong>Delete create_admin.php</strong> for security.</p>
<?php elseif ($created): ?>
  <p>Admin created. <strong>Delete create_admin.php now</strong>, then <a href="login.php">log in</a>.</p>
<?php else: ?>
  <?php if ($msg): ?><p style="color:#b3261e"><?= e($msg) ?></p><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label>Full name<input name="full_name" required></label>
    <label>Username<input name="username" required></label>
    <label>Password (min 8 characters)<input type="password" name="password" required></label>
    <button>Create admin</button>
  </form>
<?php endif; ?>
</body></html>