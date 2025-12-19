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

// Load current settings
$maintenance_mode = get_setting($conn, 'maintenance_mode', '0');
$auto_calendar = get_setting($conn, 'auto_calendar', '1');
$low_stock_alerts = get_setting($conn, 'low_stock_alerts', '1');
$expiry_alerts = get_setting($conn, 'expiry_alerts', '1');
$calendar_reminders = get_setting($conn, 'calendar_reminders', '1');
$system_name = get_setting($conn, 'system_name', 'AgriTrack');
$default_seed_rate = get_setting($conn, 'default_seed_rate', '50');
$default_fertilizer_rate = get_setting($conn, 'default_fertilizer_rate', '200');
$email_enabled = get_setting($conn, 'email_enabled', '0');
$smtp_host = get_setting($conn, 'smtp_host', '');
$smtp_port = get_setting($conn, 'smtp_port', '587');
$smtp_username = get_setting($conn, 'smtp_username', '');
$smtp_password = get_setting($conn, 'smtp_password', '');
$smtp_from_email = get_setting($conn, 'smtp_from_email', '');
$backup_enabled = get_setting($conn, 'backup_enabled', '0');
$backup_frequency = get_setting($conn, 'backup_frequency', 'daily');

if ($action === 'update_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	set_setting($conn, 'maintenance_mode', $_POST['maintenance_mode'] ?? '0', $user_id);
	set_setting($conn, 'auto_calendar', $_POST['auto_calendar'] ?? '1', $user_id);
	set_setting($conn, 'system_name', $_POST['system_name'] ?? 'AgriTrack', $user_id);
	set_setting($conn, 'default_seed_rate', $_POST['default_seed_rate'] ?? '50', $user_id);
	set_setting($conn, 'default_fertilizer_rate', $_POST['default_fertilizer_rate'] ?? '200', $user_id);
	
	// Reload settings
	$maintenance_mode = get_setting($conn, 'maintenance_mode', '0');
	$auto_calendar = get_setting($conn, 'auto_calendar', '1');
	$system_name = get_setting($conn, 'system_name', 'AgriTrack');
	$default_seed_rate = get_setting($conn, 'default_seed_rate', '50');
	$default_fertilizer_rate = get_setting($conn, 'default_fertilizer_rate', '200');
	
	log_audit($conn, $user_id, 'UPDATE_SETTINGS', 'system_settings', null, 'Updated general settings');
	$success = 'General settings updated successfully!';
}

if ($action === 'update_notifications' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	set_setting($conn, 'low_stock_alerts', $_POST['low_stock_alerts'] ?? '1', $user_id);
	set_setting($conn, 'expiry_alerts', $_POST['expiry_alerts'] ?? '1', $user_id);
	set_setting($conn, 'calendar_reminders', $_POST['calendar_reminders'] ?? '1', $user_id);
	
	// Reload settings
	$low_stock_alerts = get_setting($conn, 'low_stock_alerts', '1');
	$expiry_alerts = get_setting($conn, 'expiry_alerts', '1');
	$calendar_reminders = get_setting($conn, 'calendar_reminders', '1');
	
	log_audit($conn, $user_id, 'UPDATE_SETTINGS', 'system_settings', null, 'Updated notification settings');
	$success = 'Notification settings updated successfully!';
}

if ($action === 'update_email' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	set_setting($conn, 'email_enabled', $_POST['email_enabled'] ?? '0', $user_id);
	set_setting($conn, 'smtp_host', $_POST['smtp_host'] ?? '', $user_id);
	set_setting($conn, 'smtp_port', $_POST['smtp_port'] ?? '587', $user_id);
	set_setting($conn, 'smtp_username', $_POST['smtp_username'] ?? '', $user_id);
	set_setting($conn, 'smtp_password', $_POST['smtp_password'] ?? '', $user_id);
	set_setting($conn, 'smtp_from_email', $_POST['smtp_from_email'] ?? '', $user_id);
	
	// Reload settings
	$email_enabled = get_setting($conn, 'email_enabled', '0');
	$smtp_host = get_setting($conn, 'smtp_host', '');
	$smtp_port = get_setting($conn, 'smtp_port', '587');
	$smtp_username = get_setting($conn, 'smtp_username', '');
	$smtp_password = get_setting($conn, 'smtp_password', '');
	$smtp_from_email = get_setting($conn, 'smtp_from_email', '');
	
	log_audit($conn, $user_id, 'UPDATE_SETTINGS', 'system_settings', null, 'Updated email settings');
	$success = 'Email settings updated successfully!';
}

if ($action === 'update_backup' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	set_setting($conn, 'backup_enabled', $_POST['backup_enabled'] ?? '0', $user_id);
	set_setting($conn, 'backup_frequency', $_POST['backup_frequency'] ?? 'daily', $user_id);
	
	// Reload settings
	$backup_enabled = get_setting($conn, 'backup_enabled', '0');
	$backup_frequency = get_setting($conn, 'backup_frequency', 'daily');
	
	log_audit($conn, $user_id, 'UPDATE_SETTINGS', 'system_settings', null, 'Updated backup settings');
	$success = 'Backup settings updated successfully!';
}
?>
<div class="d-flex justify-content-between align-items-center mb-4">
	<h4 class="mb-0"><i class="bi bi-sliders me-2"></i>System Settings - Admin Only</h4>
</div>

<?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

<div class="row g-3">
	<div class="col-md-6">
		<div class="card shadow-sm">
			<div class="card-header">
				<h5 class="mb-0"><i class="bi bi-gear me-2"></i>General Settings</h5>
			</div>
			<div class="card-body">
				<form method="post" action="">
					<input type="hidden" name="action" value="update_settings">
					<div class="mb-3">
						<label class="form-label">System Name</label>
						<input type="text" name="system_name" class="form-control" value="<?php echo htmlspecialchars($system_name); ?>">
					</div>
					<div class="mb-3">
						<label class="form-label">Maintenance Mode</label>
						<select name="maintenance_mode" class="form-select">
							<option value="0" <?php echo $maintenance_mode == '0' ? 'selected' : ''; ?>>Disabled</option>
							<option value="1" <?php echo $maintenance_mode == '1' ? 'selected' : ''; ?>>Enabled</option>
						</select>
						<small class="text-muted">When enabled, only admins can access the system</small>
					</div>
					<div class="mb-3">
						<label class="form-label">Auto-generate Calendar Events</label>
						<select name="auto_calendar" class="form-select">
							<option value="1" <?php echo $auto_calendar == '1' ? 'selected' : ''; ?>>Enabled</option>
							<option value="0" <?php echo $auto_calendar == '0' ? 'selected' : ''; ?>>Disabled</option>
						</select>
					</div>
					<div class="mb-3">
						<label class="form-label">Default Seed Rate (kg/ha)</label>
						<input type="number" name="default_seed_rate" class="form-control" value="<?php echo htmlspecialchars($default_seed_rate); ?>" step="0.1">
					</div>
					<div class="mb-3">
						<label class="form-label">Default Fertilizer Rate (kg/ha)</label>
						<input type="number" name="default_fertilizer_rate" class="form-control" value="<?php echo htmlspecialchars($default_fertilizer_rate); ?>" step="0.1">
					</div>
					<button type="submit" class="btn btn-success"><i class="bi bi-save me-1"></i>Save Settings</button>
				</form>
			</div>
		</div>
	</div>
	<div class="col-md-6">
		<div class="card shadow-sm">
			<div class="card-header">
				<h5 class="mb-0"><i class="bi bi-bell me-2"></i>Notification Settings</h5>
			</div>
			<div class="card-body">
				<form method="post" action="">
					<input type="hidden" name="action" value="update_notifications">
					<div class="mb-3">
						<label class="form-label">Low Stock Alerts</label>
						<select name="low_stock_alerts" class="form-select">
							<option value="1" <?php echo $low_stock_alerts == '1' ? 'selected' : ''; ?>>Enabled</option>
							<option value="0" <?php echo $low_stock_alerts == '0' ? 'selected' : ''; ?>>Disabled</option>
						</select>
					</div>
					<div class="mb-3">
						<label class="form-label">Expiry Alerts</label>
						<select name="expiry_alerts" class="form-select">
							<option value="1" <?php echo $expiry_alerts == '1' ? 'selected' : ''; ?>>Enabled</option>
							<option value="0" <?php echo $expiry_alerts == '0' ? 'selected' : ''; ?>>Disabled</option>
						</select>
					</div>
					<div class="mb-3">
						<label class="form-label">Calendar Reminders</label>
						<select name="calendar_reminders" class="form-select">
							<option value="1" <?php echo $calendar_reminders == '1' ? 'selected' : ''; ?>>Enabled</option>
							<option value="0" <?php echo $calendar_reminders == '0' ? 'selected' : ''; ?>>Disabled</option>
						</select>
					</div>
					<button type="submit" class="btn btn-success"><i class="bi bi-save me-1"></i>Save Settings</button>
				</form>
			</div>
		</div>
	</div>
</div>

<div class="row g-3 mt-3">
	<div class="col-md-6">
		<div class="card shadow-sm">
			<div class="card-header">
				<h5 class="mb-0"><i class="bi bi-envelope me-2"></i>Email Settings</h5>
			</div>
			<div class="card-body">
				<form method="post" action="">
					<input type="hidden" name="action" value="update_email">
					<div class="mb-3">
						<label class="form-label">Enable Email Notifications</label>
						<select name="email_enabled" class="form-select">
							<option value="0" <?php echo $email_enabled == '0' ? 'selected' : ''; ?>>Disabled</option>
							<option value="1" <?php echo $email_enabled == '1' ? 'selected' : ''; ?>>Enabled</option>
						</select>
					</div>
					<div class="mb-3">
						<label class="form-label">SMTP Host</label>
						<input type="text" name="smtp_host" class="form-control" value="<?php echo htmlspecialchars($smtp_host); ?>" placeholder="smtp.gmail.com">
					</div>
					<div class="mb-3">
						<label class="form-label">SMTP Port</label>
						<input type="text" name="smtp_port" class="form-control" value="<?php echo htmlspecialchars($smtp_port); ?>" placeholder="587">
					</div>
					<div class="mb-3">
						<label class="form-label">SMTP Username</label>
						<input type="text" name="smtp_username" class="form-control" value="<?php echo htmlspecialchars($smtp_username); ?>">
					</div>
					<div class="mb-3">
						<label class="form-label">SMTP Password</label>
						<input type="password" name="smtp_password" class="form-control" value="<?php echo htmlspecialchars($smtp_password); ?>" placeholder="Leave blank to keep current">
					</div>
					<div class="mb-3">
						<label class="form-label">From Email Address</label>
						<input type="email" name="smtp_from_email" class="form-control" value="<?php echo htmlspecialchars($smtp_from_email); ?>">
					</div>
					<button type="submit" class="btn btn-success"><i class="bi bi-save me-1"></i>Save Settings</button>
				</form>
			</div>
		</div>
	</div>
	<div class="col-md-6">
		<div class="card shadow-sm">
			<div class="card-header">
				<h5 class="mb-0"><i class="bi bi-cloud-upload me-2"></i>Backup Settings</h5>
			</div>
			<div class="card-body">
				<form method="post" action="">
					<input type="hidden" name="action" value="update_backup">
					<div class="mb-3">
						<label class="form-label">Enable Automatic Backups</label>
						<select name="backup_enabled" class="form-select">
							<option value="0" <?php echo $backup_enabled == '0' ? 'selected' : ''; ?>>Disabled</option>
							<option value="1" <?php echo $backup_enabled == '1' ? 'selected' : ''; ?>>Enabled</option>
						</select>
					</div>
					<div class="mb-3">
						<label class="form-label">Backup Frequency</label>
						<select name="backup_frequency" class="form-select">
							<option value="daily" <?php echo $backup_frequency == 'daily' ? 'selected' : ''; ?>>Daily</option>
							<option value="weekly" <?php echo $backup_frequency == 'weekly' ? 'selected' : ''; ?>>Weekly</option>
							<option value="monthly" <?php echo $backup_frequency == 'monthly' ? 'selected' : ''; ?>>Monthly</option>
						</select>
					</div>
					<button type="submit" class="btn btn-success"><i class="bi bi-save me-1"></i>Save Settings</button>
				</form>
			</div>
		</div>
	</div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>

