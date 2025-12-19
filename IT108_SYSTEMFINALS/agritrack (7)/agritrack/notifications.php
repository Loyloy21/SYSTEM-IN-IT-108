<?php
// Handle actions before any output
if (session_status() === PHP_SESSION_NONE) {
	session_start();
}
require_once __DIR__ . '/includes/db_connect.php';

$user_id = intval($_SESSION['user_id'] ?? 0);
$user_role = $_SESSION['user_role'] ?? 'user';

// Admin view mode support
$view_user_id = 0;
$view_mode = false;
if ($user_role === 'admin' && isset($_GET['user_id'])) {
	$view_user_id = intval($_GET['user_id']);
	if ($view_user_id > 0 && $view_user_id !== $user_id) {
		$view_mode = true;
	}
}

// Get farmer name for view mode
$farmer_name = '';
if ($view_mode && $view_user_id > 0) {
	$farmer_query = mysqli_query($conn, "SELECT name FROM users WHERE id = $view_user_id LIMIT 1");
	if ($farmer_query && ($farmer_row = mysqli_fetch_assoc($farmer_query))) {
		$farmer_name = htmlspecialchars($farmer_row['name']);
	}
}

// Determine which user's notifications to show
$target_user_id = $view_mode ? $view_user_id : $user_id;

if (isset($_GET['mark_all'])) {
	$stmt = mysqli_prepare($conn, "UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0");
	if ($stmt) {
		mysqli_stmt_bind_param($stmt, 'i', $target_user_id);
		mysqli_stmt_execute($stmt);
		mysqli_stmt_close($stmt);
	}
	$redirect_url = $view_mode ? "notifications.php?user_id=$view_user_id" : "notifications.php";
	header("Location: $redirect_url"); exit;
}

// Send notification (admin only, when viewing a farmer)
if ($view_mode && $user_role === 'admin' && isset($_POST['action']) && $_POST['action'] === 'send_notification') {
	$message = trim($_POST['message'] ?? '');
	if (!empty($message) && $view_user_id > 0) {
		require_once __DIR__ . '/includes/functions.php';
		create_notification($conn, $view_user_id, $message);
		log_audit($conn, $user_id, 'SEND_NOTIFICATION', 'notifications', null, "Sent notification to user ID: $view_user_id");
		$success_msg = "Notification sent successfully to $farmer_name!";
	}
}

include __DIR__ . '/includes/header.php';
$rows = mysqli_query($conn, "SELECT * FROM notifications WHERE user_id=$target_user_id ORDER BY created_at DESC");
$unread_count = mysqli_query($conn, "SELECT COUNT(*) AS c FROM notifications WHERE user_id=$target_user_id AND is_read=0");
$unread = 0;
if ($unread_count) { $unread = intval(mysqli_fetch_assoc($unread_count)['c']); }
?>
<?php if ($view_mode): ?>
<div class="alert alert-info shadow-sm border border-info mb-3">
	<div class="d-flex justify-content-between align-items-center">
		<div>
			<i class="bi bi-eye me-2"></i>
			<strong>View Mode:</strong> Viewing notifications for <strong class="text-primary"><?php echo $farmer_name ?: 'this farmer'; ?></strong>
		</div>
		<a href="dashboard.php" class="btn btn-sm btn-outline-info">
			<i class="bi bi-arrow-left me-1"></i>Back to Dashboard
		</a>
	</div>
</div>
<?php endif; ?>

<?php if (isset($success_msg)): ?>
<div class="alert alert-success alert-dismissible fade show">
	<i class="bi bi-check-circle me-2"></i><?php echo htmlspecialchars($success_msg); ?>
	<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<div class="card shadow-sm"><div class="card-body">
	<div class="d-flex justify-content-between align-items-center mb-2">
		<h5 class="mb-0">
			<i class="bi bi-bell me-2"></i><?php echo $view_mode ? "Notifications - $farmer_name" : 'Notifications'; ?>
			<?php if ($unread > 0): ?>
				<span class="badge bg-danger"><?php echo $unread; ?> new</span>
			<?php endif; ?>
		</h5>
		<div class="d-flex gap-2">
			<?php if ($view_mode && $user_role === 'admin'): ?>
			<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#sendNotificationModal">
				<i class="bi bi-send me-1"></i>Send Notification
			</button>
			<?php endif; ?>
			<a class="btn btn-sm btn-outline-success" href="?mark_all=1<?php echo $view_mode ? "&user_id=$view_user_id" : ''; ?>">Mark all as read</a>
		</div>
	</div>
	<ul class="list-group list-group-flush">
		<?php if ($rows && mysqli_num_rows($rows)>0): 
			mysqli_data_seek($rows, 0);
			while($n=mysqli_fetch_assoc($rows)): 
				$is_calendar = (strpos($n['message'], 'TODAY') !== false || strpos($n['message'], 'TOMORROW') !== false || strpos($n['message'], 'Reminder') !== false);
				$alert_class = $is_calendar && !$n['is_read'] ? 'list-group-item-warning' : '';
		?>
		<li class="list-group-item d-flex justify-content-between align-items-center <?php echo $alert_class; ?>">
			<div class="flex-grow-1">
				<div class="<?php echo $n['is_read']?'text-muted':'fw-medium'; ?>">
					<?php if ($is_calendar && !$n['is_read']): ?>
						<i class="bi bi-calendar-event me-2 text-warning"></i>
					<?php endif; ?>
					<?php echo htmlspecialchars($n['message']); ?>
				</div>
				<small class="text-muted"><?php echo date('M d, Y g:i A', strtotime($n['created_at'])); ?></small>
			</div>
			<?php if(!$n['is_read']): ?><span class="badge bg-danger">New</span><?php endif; ?>
		</li>
		<?php endwhile; else: ?>
		<li class="list-group-item text-muted">No notifications.</li>
		<?php endif; ?>
	</ul>
</div></div>

<?php if ($view_mode && $user_role === 'admin'): ?>
<!-- Send Notification Modal -->
<div class="modal fade" id="sendNotificationModal" tabindex="-1">
	<div class="modal-dialog">
		<div class="modal-content">
			<form method="post" action="">
				<div class="modal-header bg-primary text-white">
					<h5 class="modal-title"><i class="bi bi-send me-2"></i>Send Notification to <?php echo $farmer_name; ?></h5>
					<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="action" value="send_notification">
					<div class="mb-3">
						<label class="form-label">Message <span class="text-danger">*</span></label>
						<textarea name="message" class="form-control" rows="4" required placeholder="Enter notification message..."></textarea>
						<small class="text-muted">This notification will be sent to <?php echo $farmer_name; ?>.</small>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
					<button type="submit" class="btn btn-primary">
						<i class="bi bi-send me-1"></i>Send Notification
					</button>
				</div>
			</form>
		</div>
	</div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>


