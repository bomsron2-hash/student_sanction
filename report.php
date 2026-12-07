<?php
require __DIR__ . '/config.php';
require_login();

[$where, $params] = sanction_filters($_GET);
$stmt = db()->prepare("SELECT s.id, st.student_no, CONCAT(st.last_name, ', ', st.first_name) AS student_name,
                              st.course, st.year_level, s.violation, s.sanction_type, s.status,
                              s.start_date, s.end_date
                       FROM sanctions s JOIN students st ON st.id = s.student_id
                       $where ORDER BY s.start_date, st.last_name");
$stmt->execute($params);
$rows = $stmt->fetchAll();

// CSV export (must run before any HTML output)
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="sanction_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel opens it correctly
    fputcsv($out, ['Student No', 'Name', 'Course', 'Year', 'Violation', 'Sanction', 'Status', 'Start', 'End']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['student_no'], $r['student_name'], $r['course'], $r['year_level'],
                       $r['violation'], $r['sanction_type'], $r['status'], $r['start_date'], $r['end_date']]);
    }
    fclose($out);
    exit;
}

// Summaries
$byType = $byStatus = [];
foreach ($rows as $r) {
    $byType[$r['sanction_type']] = ($byType[$r['sanction_type']] ?? 0) + 1;
    $byStatus[$r['status']]      = ($byStatus[$r['status']] ?? 0) + 1;
}
$uniqueStudents = count(array_unique(array_column($rows, 'student_no')));
$qs = http_build_query(array_merge($_GET, ['export' => 'csv']));

page_top('Reports');
?>
<div class="card noprint">
  <form method="get" class="row" style="align-items:end">
    <label>From<input type="date" name="from" value="<?= e($_GET['from'] ?? '') ?>"></label>
    <label>To<input type="date" name="to" value="<?= e($_GET['to'] ?? '') ?>"></label>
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
    <div>
      <button class="btn">Apply</button>
      <button type="button" class="btn light" onclick="window.print()">Print</button>
      <a class="btn light" href="?<?= e($qs) ?>">Export CSV</a>
    </div>
  </form>
</div>

<h2>Sanction Report</h2>
<p style="color:#666">Generated: <?= date('F j, Y g:i A') ?></p>

<div class="row">
  <div class="card"><div>Records</div><div class="stat"><?= count($rows) ?></div></div>
  <div class="card"><div>Students involved</div><div class="stat"><?= $uniqueStudents ?></div></div>
  <div class="card"><div>Active</div><div class="stat"><?= $byStatus['active'] ?? 0 ?></div></div>
  <div class="card"><div>Lifted</div><div class="stat"><?= $byStatus['lifted'] ?? 0 ?></div></div>
</div>

<div class="card">
  <h3>By sanction type</h3>
  <table>
    <tr><th>Type</th><th>Count</th></tr>
    <?php foreach (SANCTION_TYPES as $t): if (!isset($byType[$t])) continue; ?>
      <tr><td><?= e(label_case($t)) ?></td><td><?= $byType[$t] ?></td></tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="card">
  <h3>Details</h3>
  <table>
    <tr><th>Student no.</th><th>Name</th><th>Course</th><th>Year</th><th>Violation</th><th>Sanction</th><th>Status</th><th>Period</th></tr>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= e($r['student_no']) ?></td>
        <td><?= e($r['student_name']) ?></td>
        <td><?= e($r['course']) ?></td>
        <td><?= (int)$r['year_level'] ?></td>
        <td><?= e($r['violation']) ?></td>
        <td><?= e(label_case($r['sanction_type'])) ?></td>
        <td><span class="badge <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
        <td><?= e($r['start_date']) ?> → <?= $r['end_date'] ? e($r['end_date']) : 'open' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8">No records match the selected filters.</td></tr><?php endif; ?>
  </table>
</div>
<?php page_bottom();