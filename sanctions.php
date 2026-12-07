<?php
require __DIR__ . '/config.php';
require_login();

$pdo    = db();
$uid    = (int)$_SESSION['user']['id'];
$view   = 'list';
$errors = [];
$logs   = [];
$form   = ['id' => 0, 'student_id' => '', 'violation' => '', 'description' => '',
           'sanction_type' => 'warning', 'start_date' => date('Y-m-d'), 'end_date' => '',
           'status' => 'active', 'remarks' => ''];

$isDate = fn(string $d): bool => (bool)DateTime::createFromFormat('Y-m-d', $d);

// ---------- POST: save / delete ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $op = $_POST['op'] ?? '';

    if ($op === 'save') {
        $form = [
            'id'            => (int)($_POST['id'] ?? 0),
            'student_id'    => (int)($_POST['student_id'] ?? 0),
            'violation'     => trim($_POST['violation'] ?? ''),
            'description'   => trim($_POST['description'] ?? ''),
            'sanction_type' => $_POST['sanction_type'] ?? '',
            'start_date'    => $_POST['start_date'] ?? '',
            'end_date'      => $_POST['end_date'] ?? '',
            'status'        => $_POST['status'] ?? 'active',
            'remarks'       => trim($_POST['remarks'] ?? ''),
        ];

        if ($form['student_id'] === 0)                                       $errors[] = 'Select a student.';
        if ($form['violation'] === '')                                       $errors[] = 'Violation is required.';
        if (!in_array($form['sanction_type'], SANCTION_TYPES, true))         $errors[] = 'Invalid sanction type.';
        if (!in_array($form['status'], SANCTION_STATUSES, true))             $errors[] = 'Invalid status.';
        if (!$isDate($form['start_date']))                                   $errors[] = 'A valid start date is required.';
        if ($form['end_date'] !== '' && !$isDate($form['end_date']))         $errors[] = 'End date is invalid.';
        elseif ($form['end_date'] !== '' && $form['end_date'] < $form['start_date']) $errors[] = 'End date cannot be before the start date.';

        if (!$errors) {
            $endDate = $form['end_date'] !== '' ? $form['end_date'] : null;
            $remarks = $form['remarks'] !== '' ? $form['remarks'] : null;
            try {
                // TRANSACTION: sanction change and its audit-log entry succeed or fail together
                $pdo->beginTransaction();

                if ($form['id']) {
                    $old = $pdo->prepare('SELECT status FROM sanctions WHERE id = ? FOR UPDATE');
                    $old->execute([$form['id']]);
                    $prev = $old->fetchColumn();
                    if ($prev === false) {
                        throw new RuntimeException('Sanction not found.');
                    }

                    $pdo->prepare('UPDATE sanctions SET student_id=?, violation=?, description=?, sanction_type=?,
                                   start_date=?, end_date=?, status=? WHERE id=?')
                        ->execute([$form['student_id'], $form['violation'], $form['description'] ?: null,
                                   $form['sanction_type'], $form['start_date'], $endDate, $form['status'], $form['id']]);

                    $sid = $form['id'];
                    if ($form['status'] !== $prev && $form['status'] === 'lifted')        $act = 'lifted';
                    elseif ($form['status'] !== $prev && $form['status'] === 'completed') $act = 'completed';
                    else                                                                  $act = 'updated';
                    $msg = 'Sanction updated.';
                } else {
                    $pdo->prepare('INSERT INTO sanctions (student_id, violation, description, sanction_type,
                                   start_date, end_date, status, issued_by) VALUES (?,?,?,?,?,?,?,?)')
                        ->execute([$form['student_id'], $form['violation'], $form['description'] ?: null,
                                   $form['sanction_type'], $form['start_date'], $endDate, $form['status'], $uid]);
                    $sid = (int)$pdo->lastInsertId();
                    $act = 'created';
                    $msg = 'Sanction issued.';
                }

                $pdo->prepare('INSERT INTO sanction_logs (sanction_id, action, remarks, user_id) VALUES (?,?,?,?)')
                    ->execute([$sid, $act, $remarks, $uid]);

                $pdo->commit();
                set_flash($msg);
                redirect('sanctions.php');
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = $ex instanceof RuntimeException ? $ex->getMessage() : 'Could not save: ' . $ex->getMessage();
            }
        }
        $view = 'form';
    }

    if ($op === 'delete') {
        require_admin();
        $pdo->prepare('DELETE FROM sanctions WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);  // logs cascade
        set_flash('Sanction deleted.');
        redirect('sanctions.php');
    }
}

// ---------- GET: new / edit ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? 'list';
    if ($action === 'new') {
        $view = 'form';
        $form['student_id'] = (int)($_GET['student_id'] ?? 0);
    }
    if ($action === 'edit') {
        $stmt = $pdo->prepare('SELECT * FROM sanctions WHERE id = ?');
        $stmt->execute([(int)($_GET['id'] ?? 0)]);
        $row = $stmt->fetch();
        if (!$row) {
            set_flash('Sanction not found.', 'err');
            redirect('sanctions.php');
        }
        $form = array_merge($form, $row, ['remarks' => '']);
        $view = 'form';

        $logStmt = $pdo->prepare('SELECT l.action, l.remarks, l.created_at, u.full_name
                                  FROM sanction_logs l JOIN users u ON u.id = l.user_id
                                  WHERE l.sanction_id = ? ORDER BY l.created_at DESC, l.id DESC');
        $logStmt->execute([$row['id']]);
        $logs = $logStmt->fetchAll();
    }
}

// Students for the dropdown (form) and list data
$students = $pdo->query('SELECT id, student_no, first_name, last_name FROM students ORDER BY last_name, first_name')->fetchAll();

if ($view === 'list') {
    [$where, $params] = sanction_filters($_GET);
    $stmt = $pdo->prepare("SELECT s.*, st.student_no, CONCAT(st.last_name, ', ', st.first_name) AS student_name
                           FROM sanctions s JOIN students st ON st.id = s.student_id
                           $where ORDER BY s.start_date DESC, s.id DESC");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}

page_top($view === 'form' ? ($form['id'] ? 'Edit sanction' : 'New sanction') : 'Sanctions');

if ($view === 'form'): ?>
  <div class="card">
    <h2><?= $form['id'] ? 'Edit sanction' : 'Issue sanction' ?></h2>
    <?php foreach ($errors as $err): ?><div class="flash err"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="save">
      <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
      <div class="row">
        <label>Student *
          <select name="student_id" required>
            <option value="">— choose —</option>
            <?php foreach ($students as $s): ?>
              <option value="<?= (int)$s['id'] ?>" <?= (int)$form['student_id'] === (int)$s['id'] ? 'selected' : '' ?>>
                <?= e($s['student_no'] . ' — ' . $s['last_name'] . ', ' . $s['first_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Violation *<input name="violation" required value="<?= e((string)$form['violation']) ?>"></label>
        <label>Sanction type *
          <select name="sanction_type">
            <?php foreach (SANCTION_TYPES as $t): ?>
              <option value="<?= $t ?>" <?= $form['sanction_type'] === $t ? 'selected' : '' ?>><?= e(label_case($t)) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Start date *<input type="date" name="start_date" required value="<?= e((string)$form['start_date']) ?>"></label>
        <label>End date<input type="date" name="end_date" value="<?= e((string)$form['end_date']) ?>"></label>
        <label>Status
          <select name="status">
            <?php foreach (SANCTION_STATUSES as $st): ?>
              <option value="<?= $st ?>" <?= $form['status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <label>Description<textarea name="description" rows="3"><?= e((string)$form['description']) ?></textarea></label>
      <label>Remarks for history log (optional)<input name="remarks" value="<?= e((string)$form['remarks']) ?>"></label>
      <p><button class="btn">Save</button> <a class="btn light" href="sanctions.php">Cancel</a></p>
    </form>
  </div>

  <?php if ($form['id']): ?>
    <div class="card">
      <h3>History</h3>
      <table>
        <tr><th>When</th><th>Action</th><th>By</th><th>Remarks</th></tr>
        <?php foreach ($logs as $l): ?>
          <tr>
            <td><?= e($l['created_at']) ?></td>
            <td><?= e($l['action']) ?></td>
            <td><?= e($l['full_name']) ?></td>
            <td><?= e((string)$l['remarks']) ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  <?php endif; ?>

<?php else: ?>
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
      <h2 style="margin:0">Sanctions</h2>
      <a class="btn" href="sanctions.php?action=new">+ Issue sanction</a>
    </div>
    <form method="get" class="row" style="margin:14px 0;align-items:end">
      <label>Search student<input name="q" value="<?= e($_GET['q'] ?? '') ?>"></label>
      <label>Status
        <select name="status">
          <option value="">All</option>
          <?php foreach (SANCTION_STATUSES as $st): ?>
            <option value="<?= $st ?>" <?= ($_GET['status'] ?? '') === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Type
        <select name="type">
          <option value="">All</option>
          <?php foreach (SANCTION_TYPES as $t): ?>
            <option value="<?= $t ?>" <?= ($_GET['type'] ?? '') === $t ? 'selected' : '' ?>><?= e(label_case($t)) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <div><button class="btn light">Filter</button></div>
    </form>
    <table>
      <tr><th>Student</th><th>Violation</th><th>Type</th><th>Period</th><th>Status</th><th>Actions</th></tr>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= e($r['student_no']) ?><br><small><?= e($r['student_name']) ?></small></td>
          <td><?= e($r['violation']) ?></td>
          <td><?= e(label_case($r['sanction_type'])) ?></td>
          <td><?= e($r['start_date']) ?> → <?= $r['end_date'] ? e($r['end_date']) : 'open' ?></td>
          <td><span class="badge <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
          <td class="actions">
            <a class="btn light" href="sanctions.php?action=edit&id=<?= (int)$r['id'] ?>">Edit</a>
            <?php if (is_admin()): ?>
              <form method="post" class="inline" onsubmit="return confirm('Delete this sanction and its history?');">
                <?= csrf_field() ?>
                <input type="hidden" name="op" value="delete">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="btn danger">Delete</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
<?php endif;

page_bottom();