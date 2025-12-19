<?php
include __DIR__ . '/includes/header.php';

$user_id = intval($_SESSION['user_id']);
$user_role = $_SESSION['user_role'] ?? 'user';

// Only admin can access
if ($user_role !== 'admin') {
	header('Location: dashboard.php');
	exit;
}

// Get user activity from audit trail
$activities = mysqli_query($conn, "
	SELECT a.*, u.name AS user_name, u.email
	FROM audit_trail a
	LEFT JOIN users u ON a.user_id = u.id
	ORDER BY a.created_at DESC
	LIMIT 100
");

// Get active users (logged in last 7 days)
$active_users = mysqli_query($conn, "
	SELECT u.id, u.name, u.email, u.role,
		MAX(a.created_at) AS last_activity,
		COUNT(a.id) AS activity_count
	FROM users u
	LEFT JOIN audit_trail a ON u.id = a.user_id
	WHERE u.role = 'user'
	GROUP BY u.id
	ORDER BY last_activity DESC
");
?>
<div class="d-flex justify-content-between align-items-center mb-4">
	<h4 class="mb-0"><i class="bi bi-activity me-2"></i>User Activity Monitor - Admin Only</h4>
</div>

<div class="row g-3 mb-4">
	<div class="col-md-12">
		<div class="card shadow-sm">
			<div class="card-header">
				<h5 class="mb-0"><i class="bi bi-people me-2"></i>Active Users (Last 7 Days)</h5>
			</div>
			<div class="card-body">
				<div class="table-responsive">
					<table class="table table-hover">
						<thead>
							<tr>
								<th>User Name</th>
								<th>Email</th>
								<th>Last Activity</th>
								<th>Activity Count</th>
								<th>Status</th>
							</tr>
						</thead>
						<tbody>
							<?php 
							if ($active_users && mysqli_num_rows($active_users) > 0):
								mysqli_data_seek($active_users, 0);
								while($u = mysqli_fetch_assoc($active_users)): 
									$last_activity = $u['last_activity'] ? strtotime($u['last_activity']) : 0;
									$days_ago = $last_activity ? floor((time() - $last_activity) / 86400) : 999;
									$is_active = $days_ago <= 7;
							?>
							<tr>
								<td><strong><?php echo htmlspecialchars($u['name']); ?></strong></td>
								<td><?php echo htmlspecialchars($u['email']); ?></td>
								<td>
									<?php if ($u['last_activity']): ?>
										<?php echo date('M d, Y H:i', strtotime($u['last_activity'])); ?>
										<br><small class="text-muted"><?php echo $days_ago; ?> days ago</small>
									<?php else: ?>
										<span class="text-muted">Never</span>
									<?php endif; ?>
								</td>
								<td><span class="badge bg-info"><?php echo $u['activity_count']; ?></span></td>
								<td>
									<?php if ($is_active): ?>
										<span class="badge bg-success">Active</span>
									<?php else: ?>
										<span class="badge bg-secondary">Inactive</span>
									<?php endif; ?>
								</td>
							</tr>
							<?php endwhile; else: ?>
							<tr><td colspan="5" class="text-center text-muted">No users found</td></tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
</div>

<div class="row g-3">
	<div class="col-md-12">
		<div class="card shadow-sm">
			<div class="card-header">
				<h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>Recent System Activities</h5>
			</div>
			<div class="card-body">
				<div class="table-responsive">
					<table class="table table-hover">
						<thead>
							<tr>
								<th>Date & Time</th>
								<th>User</th>
								<th>Action</th>
								<th>Table</th>
								<th>Details</th>
								<th>IP Address</th>
							</tr>
						</thead>
						<tbody>
							<?php 
							if ($activities && mysqli_num_rows($activities) > 0):
								mysqli_data_seek($activities, 0);
								while($a = mysqli_fetch_assoc($activities)): 
							?>
							<tr>
								<td><?php echo date('M d, Y H:i:s', strtotime($a['created_at'])); ?></td>
								<td><strong><?php echo htmlspecialchars($a['user_name'] ?? 'Unknown'); ?></strong><br><small class="text-muted"><?php echo htmlspecialchars($a['email'] ?? ''); ?></small></td>
								<td><span class="badge bg-primary"><?php echo htmlspecialchars($a['action']); ?></span></td>
								<td><?php echo htmlspecialchars($a['table_name'] ?? '-'); ?></td>
								<td><small><?php echo htmlspecialchars(substr($a['details'] ?? '', 0, 50)); ?>...</small></td>
								<td><small class="text-muted"><?php echo htmlspecialchars($a['ip_address'] ?? '-'); ?></small></td>
							</tr>
							<?php endwhile; else: ?>
							<tr><td colspan="6" class="text-center text-muted">No activities found</td></tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>

