<?php
include __DIR__ . '/includes/header.php';

$user_id = intval($_SESSION['user_id']);
$user_role = $_SESSION['user_role'] ?? 'user';

// Only admin can access
if ($user_role !== 'admin') {
	header('Location: dashboard.php');
	exit;
}

$action = $_POST['action'] ?? '';
$success = '';
$error = '';

// Get all users for selection
$all_users = mysqli_query($conn, "SELECT id, name, email, role FROM users WHERE role='user' ORDER BY name");

// Notification templates
$templates = [
	'welcome' => 'Welcome to AgriTrack! Your account has been created. Start managing your farm today!',
	'reminder' => 'Reminder: Please update your farm records regularly to track your progress.',
	'low_stock' => 'Alert: Some of your inventory items are running low. Please check your inventory.',
	'upcoming_event' => 'You have upcoming calendar events. Please check your calendar for details.',
	'custom' => ''
];

// Send notification
if ($action === 'send_notification' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$message = trim($_POST['message'] ?? '');
	$recipients = $_POST['recipients'] ?? [];
	$send_to_all = isset($_POST['send_to_all']) && $_POST['send_to_all'] == '1';
	
	if (empty($message)) {
		$error = 'Please enter a message.';
	} else {
		$sent_count = 0;
		
		if ($send_to_all) {
			// Send to all users
			$users_q = mysqli_query($conn, "SELECT id FROM users WHERE role='user'");
			if ($users_q) {
				while($u = mysqli_fetch_assoc($users_q)) {
					create_notification($conn, intval($u['id']), $message);
					$sent_count++;
				}
			}
		} else {
			// Send to selected users
			if (!empty($recipients) && is_array($recipients)) {
				foreach($recipients as $recipient_id) {
					$recipient_id = intval($recipient_id);
					if ($recipient_id > 0) {
						create_notification($conn, $recipient_id, $message);
						$sent_count++;
					}
				}
			} else {
				$error = 'Please select at least one recipient.';
			}
		}
		
		if ($sent_count > 0) {
			log_audit($conn, $user_id, 'SEND_NOTIFICATION', 'notifications', null, "Sent notification to $sent_count user(s)");
			$success = "Notification sent successfully to $sent_count user(s)!";
		}
	}
}

// Get recent notifications sent
$recent_notifications = mysqli_query($conn, "
	SELECT n.*, u.name AS user_name, u.email
	FROM notifications n
	LEFT JOIN users u ON n.user_id = u.id
	ORDER BY n.created_at DESC
	LIMIT 50
");
?>
<div class="d-flex justify-content-between align-items-center mb-4">
	<h4 class="mb-0"><i class="bi bi-bell me-2"></i>Notification Management - Admin Only</h4>
</div>

<?php if ($success): ?>
<div class="alert alert-success alert-dismissible fade show">
	<i class="bi bi-check-circle me-2"></i><?php echo htmlspecialchars($success); ?>
	<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert alert-danger alert-dismissible fade show">
	<i class="bi bi-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error); ?>
	<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<div class="row g-3">
	<!-- Send Notification Form -->
	<div class="col-lg-5">
		<div class="card shadow-sm">
			<div class="card-header bg-primary text-white">
				<h5 class="mb-0"><i class="bi bi-send me-2"></i>Send Notification</h5>
			</div>
			<div class="card-body">
				<form method="post" action="">
					<input type="hidden" name="action" value="send_notification">
					
					<!-- Notification Templates -->
					<div class="mb-3">
						<label class="form-label">Quick Templates</label>
						<select class="form-select" id="templateSelect" onchange="loadTemplate()">
							<option value="">Select a template...</option>
							<option value="welcome">Welcome Message</option>
							<option value="reminder">Reminder Message</option>
							<option value="low_stock">Low Stock Alert</option>
							<option value="upcoming_event">Upcoming Event</option>
							<option value="custom">Custom Message</option>
						</select>
					</div>
					
					<!-- Message -->
					<div class="mb-3">
						<label class="form-label">Message <span class="text-danger">*</span></label>
						<textarea name="message" id="messageInput" class="form-control" rows="5" required placeholder="Enter your notification message here..."><?php echo htmlspecialchars($_POST['message'] ?? ''); ?></textarea>
						<small class="text-muted">Maximum 500 characters</small>
					</div>
					
					<!-- Recipients -->
					<div class="mb-3">
						<label class="form-label">Recipients <span class="text-danger">*</span></label>
						<div class="form-check mb-2">
							<input class="form-check-input" type="checkbox" name="send_to_all" value="1" id="sendToAll" onchange="toggleUserSelection()">
							<label class="form-check-label" for="sendToAll">
								<strong>Send to All Users</strong>
							</label>
						</div>
						<div id="userSelection" style="max-height: 200px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 0.375rem; padding: 10px;">
							<?php if ($all_users && mysqli_num_rows($all_users) > 0): 
								mysqli_data_seek($all_users, 0);
								while($u = mysqli_fetch_assoc($all_users)): 
							?>
							<div class="form-check">
								<input class="form-check-input" type="checkbox" name="recipients[]" value="<?php echo $u['id']; ?>" id="user<?php echo $u['id']; ?>">
								<label class="form-check-label" for="user<?php echo $u['id']; ?>">
									<?php echo htmlspecialchars($u['name']); ?> (<?php echo htmlspecialchars($u['email']); ?>)
								</label>
							</div>
							<?php 
								endwhile;
							else: 
							?>
							<p class="text-muted mb-0">No users found.</p>
							<?php endif; ?>
						</div>
					</div>
					
					<button type="submit" class="btn btn-primary w-100">
						<i class="bi bi-send me-1"></i>Send Notification
					</button>
				</form>
			</div>
		</div>
	</div>
	
	<!-- Recent Notifications -->
	<div class="col-lg-7">
		<div class="card shadow-sm">
			<div class="card-header">
				<h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>Recent Notifications</h5>
			</div>
			<div class="card-body">
				<div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
					<table class="table table-hover">
						<thead class="sticky-top bg-white">
							<tr>
								<th>User</th>
								<th>Message</th>
								<th>Date</th>
								<th>Read</th>
							</tr>
						</thead>
						<tbody>
							<?php if ($recent_notifications && mysqli_num_rows($recent_notifications) > 0): 
								mysqli_data_seek($recent_notifications, 0);
								while($notif = mysqli_fetch_assoc($recent_notifications)): 
							?>
							<tr>
								<td>
									<strong><?php echo htmlspecialchars($notif['user_name'] ?? 'Unknown'); ?></strong><br>
									<small class="text-muted"><?php echo htmlspecialchars($notif['email'] ?? ''); ?></small>
								</td>
								<td>
									<?php echo htmlspecialchars(substr($notif['message'], 0, 80)); ?>
									<?php if (strlen($notif['message']) > 80): ?>...<?php endif; ?>
								</td>
								<td>
									<small><?php echo date('M d, Y H:i', strtotime($notif['created_at'])); ?></small>
								</td>
								<td>
									<?php if ($notif['is_read']): ?>
									<span class="badge bg-success"><i class="bi bi-check-circle"></i> Read</span>
									<?php else: ?>
									<span class="badge bg-warning"><i class="bi bi-circle"></i> Unread</span>
									<?php endif; ?>
								</td>
							</tr>
							<?php 
								endwhile;
							else: 
							?>
							<tr>
								<td colspan="4" class="text-center text-muted">No notifications sent yet.</td>
							</tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
</div>

<script>
const templates = {
	'welcome': '<?php echo addslashes($templates['welcome']); ?>',
	'reminder': '<?php echo addslashes($templates['reminder']); ?>',
	'low_stock': '<?php echo addslashes($templates['low_stock']); ?>',
	'upcoming_event': '<?php echo addslashes($templates['upcoming_event']); ?>',
	'custom': ''
};

function loadTemplate() {
	const template = document.getElementById('templateSelect').value;
	const messageInput = document.getElementById('messageInput');
	if (templates[template]) {
		messageInput.value = templates[template];
	} else if (template === 'custom') {
		messageInput.value = '';
		messageInput.focus();
	}
}

function toggleUserSelection() {
	const sendToAll = document.getElementById('sendToAll').checked;
	const userSelection = document.getElementById('userSelection');
	const checkboxes = userSelection.querySelectorAll('input[type="checkbox"]');
	
	if (sendToAll) {
		userSelection.style.opacity = '0.5';
		checkboxes.forEach(cb => cb.disabled = true);
	} else {
		userSelection.style.opacity = '1';
		checkboxes.forEach(cb => cb.disabled = false);
	}
}

// Character counter
document.getElementById('messageInput').addEventListener('input', function() {
	const maxLength = 500;
	const currentLength = this.value.length;
	const counter = document.querySelector('.text-muted');
	if (counter) {
		counter.textContent = currentLength + ' / ' + maxLength + ' characters';
		if (currentLength > maxLength) {
			counter.classList.add('text-danger');
		} else {
			counter.classList.remove('text-danger');
		}
	}
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

