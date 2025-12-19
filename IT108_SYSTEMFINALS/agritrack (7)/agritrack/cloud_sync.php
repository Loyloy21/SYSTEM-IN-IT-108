<?php
include __DIR__ . '/includes/header.php';

$user_role = $_SESSION['user_role'] ?? 'user';

// Only admin can access
if ($user_role !== 'admin') {
	header('Location: dashboard.php');
	exit;
}

// Manual sync trigger (simulated - in real app, this would call cloud API)
if (isset($_GET['sync_now'])) {
	$pending = mysqli_query($conn, "SELECT * FROM cloud_sync_log WHERE status='pending' LIMIT 50");
	$synced = 0;
	if ($pending && mysqli_num_rows($pending) > 0) {
		while ($row = mysqli_fetch_assoc($pending)) {
			// Simulate sync (in real app, call Firebase/cloud API here)
			mysqli_query($conn, "UPDATE cloud_sync_log SET status='synced', synced_at=NOW() WHERE id={$row['id']}");
			$synced++;
		}
	}
	header('Location: cloud_sync.php?msg=' . urlencode("Synced $synced records"));
	exit;
}

$msg = $_GET['msg'] ?? '';

// Stats
$stats = [];
$q1 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM cloud_sync_log WHERE status='pending'");
if ($q1) { $stats['pending'] = intval(mysqli_fetch_assoc($q1)['c']); }
$q2 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM cloud_sync_log WHERE status='synced'");
if ($q2) { $stats['synced'] = intval(mysqli_fetch_assoc($q2)['c']); }
$q3 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM cloud_sync_log WHERE status='failed'");
if ($q3) { $stats['failed'] = intval(mysqli_fetch_assoc($q3)['c']); }

$rows = mysqli_query($conn, "SELECT * FROM cloud_sync_log ORDER BY created_at DESC LIMIT 200");
?>
<?php if ($msg): ?><div class="alert alert-success"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
<div class="row g-3 mb-3">
	<div class="col-md-4">
		<div class="card card-kpi shadow-sm">
			<div class="card-body">
				<h6 class="text-muted mb-1">Pending Sync</h6>
				<h3 class="mb-0 text-warning"><?php echo $stats['pending'] ?? 0; ?></h3>
			</div>
		</div>
	</div>
	<div class="col-md-4">
		<div class="card card-kpi shadow-sm">
			<div class="card-body">
				<h6 class="text-muted mb-1">Synced</h6>
				<h3 class="mb-0 text-success"><?php echo $stats['synced'] ?? 0; ?></h3>
			</div>
		</div>
	</div>
	<div class="col-md-4">
		<div class="card card-kpi shadow-sm">
			<div class="card-body">
				<h6 class="text-muted mb-1">Failed</h6>
				<h3 class="mb-0 text-danger"><?php echo $stats['failed'] ?? 0; ?></h3>
			</div>
		</div>
	</div>
</div>

<div class="card shadow-sm">
	<div class="card-body">
		<div class="d-flex justify-content-between align-items-center mb-3">
			<h5 class="mb-0"><i class="bi bi-cloud-upload me-1"></i>Cloud Sync Log</h5>
			<a href="?sync_now=1" class="btn btn-success btn-sm"><i class="bi bi-arrow-repeat me-1"></i>Sync Now</a>
		</div>
		<div class="alert alert-info">
			<small><i class="bi bi-info-circle me-1"></i>Cloud sync is simulated. In production, this would connect to Firebase/MySQL Cloud for real-time data synchronization across devices.</small>
		</div>
		<div class="table-responsive">
			<table id="syncTable" class="table table-striped align-middle">
				<thead>
					<tr><th>ID</th><th>Sync Type</th><th>Table</th><th>Record ID</th><th>Status</th><th>Created</th><th>Synced At</th></tr>
				</thead>
				<tbody>
					<?php if ($rows && mysqli_num_rows($rows) > 0): while($r = mysqli_fetch_assoc($rows)): ?>
					<tr>
						<td><?php echo $r['id']; ?></td>
						<td><span class="badge bg-secondary"><?php echo htmlspecialchars($r['sync_type']); ?></span></td>
						<td><?php echo htmlspecialchars($r['table_name'] ?? '-'); ?></td>
						<td><?php echo htmlspecialchars($r['record_id'] ?? '-'); ?></td>
						<td>
							<span class="badge bg-<?php echo $r['status']==='synced'?'success':($r['status']==='failed'?'danger':'warning'); ?>">
								<?php echo ucfirst($r['status']); ?>
							</span>
						</td>
						<td><?php echo htmlspecialchars($r['created_at']); ?></td>
						<td><?php echo htmlspecialchars($r['synced_at'] ?? '-'); ?></td>
					</tr>
					<?php endwhile; else: ?>
					<tr><td colspan="7" class="text-center text-muted">No sync records found.</td></tr>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{initDataTable('#syncTable');});</script>
<?php include __DIR__ . '/includes/footer.php'; ?>

