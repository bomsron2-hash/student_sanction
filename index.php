<?php
require __DIR__ . '/config.php';
require_login();

$pdo = db();
$stats = $pdo->query("SELECT
    (SELECT COUNT(*) FROM students) AS students,
    (SELECT COUNT(*) FROM sanctions WHERE status = 'active')    AS active,
    (SELECT COUNT(*) FROM sanctions WHERE status = 'completed') AS completed,
    (SELECT COUNT(*) FROM sanctions WHERE status = 'lifted')    AS lifted")->fetch();

$recent = $pdo->query("SELECT s.id, st.student_no,
        CONCAT(st.last_name, ', ', st.first_name) AS name,
        s.violation, s.status, s.start_date
    FROM sanctions s JOIN students st ON st.id = s.student_id
    ORDER BY s.created_at DESC LIMIT 8")->fetchAll();

page_top('Dashboard');
?>
<h2>Welcome, <?= e($_SESSION['user']['full_name']) ?></h2>

<div class="row">
  <?php foreach (['Students' => $stats['students'], 'Active sanctions' => $stats['active'],
                  'Completed' => $stats['completed'], 'Lifted' => $stats['lifted']] as $label => $val): ?>
    <div class="card">
      <div style="font-size:13px;color:#666"><?= e($label) ?></div>
      <div class="stat"><?= (int)$val ?></div>
    </div>
  <?php endforeach; ?>
</div>

<div class="card">
  <h3>Recent sanctions</h3>
  <table>
    <tr><th>Student no.</th><th>Name</th><th>Violation</th><th>Status</th><th>Start</th></tr>
    <?php foreach ($recent as $r): ?>
      <tr>
        <td><?= e($r['student_no']) ?></td>
        <td><a href="student.php?q=<?= urlencode($r['student_no']) ?>"><?= e($r['name']) ?></a></td>
        <td><?= e($r['violation']) ?></td>
        <td><span class="badge <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
        <td><?= e($r['start_date']) ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<?php page_bottom();