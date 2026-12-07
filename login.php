<?php
require __DIR__ . '/config.php';

if (!empty($_SESSION['user'])) {
    redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $stmt = db()->prepare('SELECT id, username, full_name, role, password_hash FROM users WHERE username = ?');
    $stmt->execute([trim($_POST['username'] ?? '')]);
    $row = $stmt->fetch();

    if ($row && password_verify($_POST['password'] ?? '', $row['password_hash'])) {
        session_regenerate_id(true);
        unset($row['password_hash']);
        $_SESSION['user'] = $row;
        redirect('index.php');
    }
    $error = 'Invalid username or password.';
}
?>
<!doctype html>
<html><head><meta charset="utf-8"><title>Login · Student Sanctions</title>
<style>
body{font-family:system-ui,Arial;background:#1f3a5f;display:flex;height:100vh;align-items:center;justify-content:center;margin:0}
form{background:#fff;padding:28px;border-radius:8px;width:300px}
input{width:100%;padding:8px;margin:6px 0 14px;box-sizing:border-box;border:1px solid #bbb;border-radius:4px}
button{width:100%;padding:9px;background:#1f3a5f;color:#fff;border:0;border-radius:4px;cursor:pointer}
.err{color:#b3261e;font-size:14px}
</style></head>
<body>
<form method="post">
  <h2>Sign in</h2>
  <?php if ($error): ?><p class="err"><?= e($error) ?></p><?php endif; ?>
  <?= csrf_field() ?>
  <label>Username</label>
  <input name="username" required autofocus>
  <label>Password</label>
  <input type="password" name="password" required>
  <button>Login</button>
</form>
</body></html>