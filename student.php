<?php
require __DIR__ . '/config.php';
require_login();

$pdo    = db();
$view   = 'list';
$errors = [];
$q      = trim($_GET['q'] ?? '');
$courses = ['BSIT', 'BSED', 'BSBA'];
$yearLevels = [1, 2, 3, 4];
$form   = ['id' => 0, 'student_no' => '', 'first_name' => '', 'last_name' => '',
           'course' => '', 'year_level' => 1 ];

// ---------- POST: save / delete ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $op = $_POST['op'] ?? '';

    if ($op === 'save') {
        $form = [
            'id'         => (int)($_POST['id'] ?? 0),
            'student_no' => trim($_POST['student_no'] ?? ''),
            'first_name' => trim($_POST['first_name'] ?? ''),
            'last_name'  => trim($_POST['last_name'] ?? ''),
            'course'     => trim($_POST['course'] ?? ''),
            'year_level' => (int)($_POST['year_level'] ?? 0),
        ];

        if ($form['student_no'] === '')                                  $errors[] = 'Student number is required.';
        if ($form['first_name'] === '' || $form['last_name'] === '')     $errors[] = 'First and last name are required.';
        if ($form['course'] !== 'BSIT' && $form['course'] !== 'BSED' && $form['course'] !== 'BSBA') $errors[] = 'Course is required.';
        if ($form['year_level'] < 1 || $form['year_level'] > 4)          $errors[] = 'Year level must be between 1 and 4.';

        if (!$errors) {
            $values = [$form['student_no'], $form['first_name'], $form['last_name'],
                       $form['course'], $form['year_level'] ?: null];
            try {
                if ($form['id']) {
                    $values[] = $form['id'];
                    $pdo->prepare('UPDATE students SET student_no=?, first_name=?, last_name=?, course=?, year_level=? WHERE id=?')
                        ->execute($values);
                    set_flash('Student updated.');
                } else {
                    $pdo->prepare('INSERT INTO students (student_no, first_name, last_name, course, year_level) VALUES (?,?,?,?,?)')
                        ->execute($values);
                    set_flash('Student added.');
                }
                redirect('student.php');
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $errors[] = 'That student number already exists.';
                } else {
                    throw $ex;
                }
            }
        }
        $view = 'form';
    }

    if ($op === 'delete') {
        require_admin();
        $id = (int)($_POST['id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $chk = $pdo->prepare("SELECT COUNT(*) FROM sanctions WHERE student_id = ? AND status = 'active'");
            $chk->execute([$id]);
            if ((int)$chk->fetchColumn() > 0) {
                throw new RuntimeException('Cannot delete: this student has active sanctions. Lift them first.');
            }
            $pdo->prepare('DELETE FROM students WHERE id = ?')->execute([$id]);   // cascades to sanctions and logs
            $pdo->commit();
            set_flash('Student deleted.');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash($ex instanceof RuntimeException ? $ex->getMessage() : 'Database error: ' . $ex->getMessage(), 'err');
        }
        redirect('student.php');
    }
}

// ---------- GET: new / edit ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? 'list';
    if ($action === 'new') {
        $view = 'form';
    }
    if ($action === 'edit') {
        $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
        $stmt->execute([(int)($_GET['id'] ?? 0)]);
        $found = $stmt->fetch();
        if (!$found) {
            set_flash('Student not found.', 'err');
            redirect('student.php');
        }
        $form = $found;
        $view = 'form';
    }
}

// ---------- List ----------
if ($view === 'list') {
    $sql    = 'SELECT * FROM students';
    $params = [];
    if ($q !== '') {
        $sql   .= ' WHERE student_no LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR course LIKE ?';
        $params = array_fill(0, 4, "%$q%");
    }
    $sql .= ' ORDER BY last_name, first_name';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();
}

page_top($view === 'form' ? ($form['id'] ? 'Edit student' : 'New student') : 'Students');

if ($view === 'form'): ?>
  <div class="card">
    <h2><?= $form['id'] ? 'Edit student' : 'New student' ?></h2>
    <?php foreach ($errors as $err): ?><div class="flash err"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="save">
      <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
      <div class="row">
        <label>Student number *<input name="student_no" required value="<?= e((string)$form['student_no']) ?>"></label>
        <label>First name *<input name="first_name" required value="<?= e((string)$form['first_name']) ?>"></label>
        <label>Last name *<input name="last_name" required value="<?= e((string)$form['last_name']) ?>"></label>
        <label>Course *
          <select name="course" required>
            <option value="">Course</option>
            <?php foreach ($courses as $course): ?>
              <option value="<?= e($course) ?>" <?= $form['course'] === $course ? 'selected' : '' ?>><?= e($course) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Year level *
          <select name="year_level" required>
            <?php foreach ($yearLevels as $yearLevel): ?>
              <option value="<?= $yearLevel ?>" <?= (int)$form['year_level'] === $yearLevel ? 'selected' : '' ?>><?= $yearLevel ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <p><button class="btn">Save</button> <a class="btn light" href="student.php">Cancel</a></p>
    </form>
  </div>
<?php else: ?>
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
      <h2 class="btn"style="margin:0">Students</h2>
      <a  href="student.php?action=new">+ Add student</a>
    </div>
    <form method="get" style="margin:14px 0">
      <input name="q" placeholder="Search number, name or course" value="<?= e($q) ?>" style="width:300px;display:inline-block">
      <button class="btn light">Search</button>
    </form>
    <table>
      <tr><th>Student no.</th><th>Name</th><th>Course</th><th>Year</th><th>Actions</th></tr>
      <?php foreach ($students as $s): ?>
        <tr>
          <td><?= e($s['student_no']) ?></td>
          <td><?= e($s['last_name'] . ', ' . $s['first_name']) ?></td>
          <td><?= e($s['course']) ?></td>
          <td><?= (int)$s['year_level'] ?></td>
          <td class="actions">
            <a class="btn light" href="student.php?action=edit&id=<?= (int)$s['id'] ?>">Edit</a>
            <a class="btn light" href="sanctions.php?q=<?= urlencode($s['student_no']) ?>">Sanctions</a>
            <?php if (is_admin()): ?>
              <form method="post" class="inline" onsubmit="return confirm('Delete this student and all their sanction records?');">
                <?= csrf_field() ?>
                <input type="hidden" name="op" value="delete">
                <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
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