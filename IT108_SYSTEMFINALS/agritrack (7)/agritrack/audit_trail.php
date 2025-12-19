<?php
include __DIR__ . '/includes/header.php';

$user_role = $_SESSION['user_role'] ?? 'user';

// Only admin can access
if ($user_role !== 'admin') {
	header('Location: dashboard.php');
	exit;
}

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-t');

$rows = mysqli_query($conn, "
	SELECT a.*, u.name AS user_name, u.email
	FROM audit_trail a
	LEFT JOIN users u ON a.user_id = u.id
	WHERE DATE(a.created_at) BETWEEN '$from' AND '$to'
	ORDER BY a.created_at DESC
	LIMIT 500
");
?>
<div class="card shadow-sm">
	<div class="card-body">
		<div class="d-flex justify-content-between align-items-center mb-3">
			<h5 class="mb-0"><i class="bi bi-clock-history me-1"></i>Audit Trail</h5>
			<div>
				<button class="btn btn-outline-secondary btn-sm" onclick="exportTableToCSV('auditTable','audit_trail.csv')">CSV</button>
				<button class="btn btn-outline-secondary btn-sm" onclick="exportTableToPDF('auditTable','audit_trail.pdf','Audit Trail')">PDF</button>
			</div>
		</div>
		<form class="row g-2 mb-3" method="get" action="">
			<div class="col-md-4"><input type="date" class="form-control" name="from" value="<?php echo htmlspecialchars($from); ?>"></div>
			<div class="col-md-4"><input type="date" class="form-control" name="to" value="<?php echo htmlspecialchars($to); ?>"></div>
			<div class="col-md-4"><button class="btn btn-success w-100">Filter</button></div>
		</form>
		<div class="table-responsive">
			<table id="auditTable" class="table table-striped align-middle">
				<thead>
					<tr><th>ID</th><th>Timestamp</th><th>User</th><th>Action</th><th>Table</th><th>Record ID</th><th>Details</th><th>IP Address</th></tr>
				</thead>
				<tbody>
					<?php if ($rows && mysqli_num_rows($rows) > 0): while($r = mysqli_fetch_assoc($rows)): ?>
					<tr>
						<td><?php echo $r['id']; ?></td>
						<td><?php echo htmlspecialchars($r['created_at']); ?></td>
						<td><?php echo htmlspecialchars($r['user_name'] ?? 'Unknown'); ?><br><small class="text-muted"><?php echo htmlspecialchars($r['email'] ?? ''); ?></small></td>
						<td><span class="badge bg-<?php echo strpos($r['action'], 'DELETE')!==false?'danger':(strpos($r['action'], 'CREATE')!==false?'success':'warning'); ?>"><?php echo htmlspecialchars($r['action']); ?></span></td>
						<td><?php echo htmlspecialchars($r['table_name'] ?? '-'); ?></td>
						<td><?php echo htmlspecialchars($r['record_id'] ?? '-'); ?></td>
						<td><small><?php echo htmlspecialchars($r['details'] ?? '-'); ?></small></td>
						<td><small class="text-muted"><?php echo htmlspecialchars($r['ip_address'] ?? '-'); ?></small></td>
					</tr>
					<?php endwhile; else: ?>
					<tr><td colspan="8" class="text-center text-muted">No audit records found for selected period.</td></tr>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{initDataTable('#auditTable');});</script>
<?php include __DIR__ . '/includes/footer.php'; ?>

