<?php
declare(strict_types=1);

// ---- Database settings (XAMPP defaults) ----
const DB_HOST = '127.0.0.1';
const DB_NAME = 'student_sanctions';
const DB_USER = 'root';
const DB_PASS = '';   // XAMPP default is empty

const SANCTION_TYPES    = ['warning', 'community_service', 'suspension', 'fine', 'expulsion', 'other'];
const SANCTION_STATUSES = ['active', 'completed', 'lifted'];

session_start();

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }
    return $pdo;
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function label_case(string $s): string
{
    return ucwords(str_replace('_', ' ', $s));
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function require_login(): void
{
    if (empty($_SESSION['user'])) {
        redirect('login.php');
    }
}

function is_admin(): bool
{
    return ($_SESSION['user']['role'] ?? '') === 'admin';
}

function require_admin(): void
{
    if (!is_admin()) {
        set_flash('Only administrators can do that.', 'err');
        redirect('index.php');
    }
}

function csrf_field(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Invalid or missing security token. Reload the page and try again.');
    }
}

function set_flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
}

function get_flash(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/** Builds a WHERE clause for sanctions from request parameters (shared by list and report). */
function sanction_filters(array $src): array
{
    $where  = [];
    $params = [];

    $q = trim($src['q'] ?? '');
    if ($q !== '') {
        $where[]  = '(st.student_no LIKE ? OR st.last_name LIKE ? OR st.first_name LIKE ?)';
        $params[] = "%$q%";
        $params[] = "%$q%";
        $params[] = "%$q%";
    }
    if (in_array($src['status'] ?? '', SANCTION_STATUSES, true)) {
        $where[]  = 's.status = ?';
        $params[] = $src['status'];
    }
    if (in_array($src['type'] ?? '', SANCTION_TYPES, true)) {
        $where[]  = 's.sanction_type = ?';
        $params[] = $src['type'];
    }
    foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
        $d = $src[$key] ?? '';
        if ($d !== '' && DateTime::createFromFormat('Y-m-d', $d)) {
            $where[]  = "s.start_date $op ?";
            $params[] = $d;
        }
    }
    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
}

function page_top(string $title): void
{
    $user    = $_SESSION['user'] ?? ['full_name' => ''];
    $nav     = ['index.php' => 'Dashboard', 'student.php' => 'Students', 'sanctions.php' => 'Sanctions', 'report.php' => 'Reports'];
    $current = basename($_SERVER['PHP_SELF']);
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · Student Sanctions</title>
<style>
  body{font-family:system-ui,Segoe UI,Arial,sans-serif;margin:0;background:#f4f6f8;color:#222}
  header{background:#1f3a5f;color:#fff;padding:12px 20px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px}
  header a{color:#fff;margin-left:14px;text-decoration:none}
  header a.active{text-decoration:underline;font-weight:bold}
  main{padding:20px;max-width:1150px;margin:auto}
  table{width:100%;border-collapse:collapse;background:#fff}
  th,td{padding:8px 10px;border-bottom:1px solid #ddd;text-align:left;vertical-align:top;font-size:14px}
  th{background:#eef2f7}
  .card{background:#fff;padding:18px;border-radius:6px;box-shadow:0 1px 3px rgba(0,0,0,.08);margin-bottom:18px}
  label{display:block;font-size:14px;margin-bottom:10px}
  input,select,textarea{width:100%;padding:7px;border:1px solid #bbb;border-radius:4px;box-sizing:border-box;margin-top:4px;font:inherit}
  .row{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px}
  .btn{display:inline-block;padding:7px 12px;border:0;border-radius:4px;background:#1f3a5f;color:#fff;text-decoration:none;cursor:pointer;font-size:14px}
  .btn.danger{background:#b3261e}
  .btn.light{background:#6b7785}
  .flash{padding:10px;border-radius:4px;margin-bottom:14px}
  .flash.ok{background:#e6f4ea;color:#1e6b34}
  .flash.err{background:#fde8e7;color:#8a1c14}
  .badge{padding:2px 8px;border-radius:10px;font-size:12px;background:#eee}
  .badge.active{background:#fde9c8}
  .badge.lifted{background:#d6f0dd}
  .badge.completed{background:#dde6f5}
  .stat{font-size:28px;font-weight:bold}
  .actions a,.actions button{margin-right:6px}
  .inline{display:inline}
  @media print{header,.noprint{display:none} main{padding:0} .card{box-shadow:none}}
</style>
</head>
<body>
<header>
  <strong>Student Sanctions</strong>
  <nav>
    <?php foreach ($nav as $file => $label): ?>
      <a href="<?= $file ?>" class="<?= $current === $file ? 'active' : '' ?>"><?= $label ?></a>
    <?php endforeach; ?>
    <a href="logout.php">Logout (<?= e($user['full_name']) ?>)</a>
  </nav>
</header>
<main>
<?php if ($f = get_flash()): ?>
  <div class="flash <?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
<?php endif; ?>
<?php }

function page_bottom(): void
{
    echo '</main></body></html>';
}