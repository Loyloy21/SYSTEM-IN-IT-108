<?php
if (session_status() === PHP_SESSION_NONE) {
	session_start();
}
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/functions.php';

$public_pages = ['index.php', 'register.php', 'home.php'];
$current_page = basename($_SERVER['PHP_SELF']);
if (!in_array($current_page, $public_pages)) {
	if (!isset($_SESSION['user_id'])) {
		header('Location: index.php');
		exit;
	}
}

$notif_count = 0;
if (isset($_SESSION['user_id'])) {
	$uid = intval($_SESSION['user_id']);
	$q = mysqli_query($conn, "SELECT COUNT(*) AS c FROM notifications WHERE user_id = $uid AND is_read = 0");
	if ($q) { $notif_count = intval(mysqli_fetch_assoc($q)['c']); }
	
	// Process scheduled inventory deductions (runs on every page load)
	process_scheduled_deductions($conn);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Farm Management Productivity & Monitoring System</title>
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@sweetalert2/theme-bootstrap-4@5/bootstrap-4.min.css">
	<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
	<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
	<nav class="navbar navbar-expand-lg navbar-modern">
		<div class="container-fluid px-4">
			<a class="navbar-brand" href="<?php echo isset($_SESSION['user_id']) ? 'dashboard.php' : 'home.php'; ?>">
				<i class="bi bi-flower1 me-2"></i>
				<span class="brand-text">AgriTrack</span>
			</a>
			<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
				<span class="navbar-toggler-icon"></span>
			</button>
			<div class="collapse navbar-collapse" id="navbarNav">
				<ul class="navbar-nav me-auto mb-2 mb-lg-0">
					<?php if (isset($_SESSION['user_id'])): 
						$user_role = $_SESSION['user_role'] ?? 'user';
						$current_page = basename($_SERVER['PHP_SELF']);
					?>
					<?php if ($user_role === 'admin'): ?>
					<li class="nav-item">
						<a class="nav-link <?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>" href="dashboard.php">
							<i class="bi bi-house me-2"></i>Home
						</a>
					</li>
					<li class="nav-item dropdown">
						<a class="nav-link dropdown-toggle <?php echo (strpos($current_page, 'admin') !== false || strpos($current_page, 'manage') !== false || strpos($current_page, 'audit') !== false || strpos($current_page, 'system') !== false || strpos($current_page, 'data_management') !== false) ? 'active' : ''; ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
							<i class="bi bi-shield-check me-2"></i>Admin Panel
						</a>
						<ul class="dropdown-menu dropdown-modern">
							<li><h6 class="dropdown-header"><i class="bi bi-people me-1"></i>User Management</h6></li>
							<li><a class="dropdown-item" href="manage_users.php"><i class="bi bi-person-gear me-1"></i>Manage Users</a></li>
							<li><a class="dropdown-item" href="user_activity.php"><i class="bi bi-activity me-1"></i>User Activity</a></li>
							<li><hr class="dropdown-divider"></li>
							<li><h6 class="dropdown-header"><i class="bi bi-bar-chart me-1"></i>Analytics & Reports</h6></li>
							<li><a class="dropdown-item" href="admin_reports.php"><i class="bi bi-graph-up me-1"></i>System Reports</a></li>
							<li><a class="dropdown-item" href="admin_analytics.php"><i class="bi bi-pie-chart me-1"></i>Analytics Dashboard</a></li>
							<li><a class="dropdown-item" href="admin_data_view.php"><i class="bi bi-database me-1"></i>View All Data</a></li>
							<li><hr class="dropdown-divider"></li>
							<li><h6 class="dropdown-header"><i class="bi bi-gear me-1"></i>System</h6></li>
							<li><a class="dropdown-item" href="audit_trail.php"><i class="bi bi-clock-history me-1"></i>Audit Trail</a></li>
							<li><a class="dropdown-item" href="admin_notifications.php"><i class="bi bi-bell me-1"></i>Notification Management</a></li>
							<li><a class="dropdown-item" href="data_management.php"><i class="bi bi-database me-1"></i>Data Management</a></li>
							<li><a class="dropdown-item" href="system_settings.php"><i class="bi bi-sliders me-1"></i>System Settings</a></li>
							<li><a class="dropdown-item" href="cloud_sync.php"><i class="bi bi-cloud-upload me-1"></i>Cloud Sync</a></li>
						</ul>
					</li>
					<li class="nav-item">
						<a class="nav-link position-relative <?php echo ($current_page == 'notifications.php') ? 'active' : ''; ?>" href="notifications.php">
							<i class="bi bi-bell me-2"></i>Notifications
							<?php if ($notif_count > 0): ?>
								<span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger notification-badge animate-pulse"><?php echo $notif_count; ?></span>
							<?php endif; ?>
						</a>
					</li>
					<?php else: ?>
					<li class="nav-item">
						<a class="nav-link <?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>" href="dashboard.php">
							<i class="bi bi-speedometer2 me-2"></i>Dashboard
						</a>
					</li>
					<li class="nav-item dropdown">
						<a class="nav-link dropdown-toggle <?php echo (in_array($current_page, ['crops.php', 'livestock.php', 'farm_inputs.php', 'growth_tracker.php', 'farm_records.php'])) ? 'active' : ''; ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
							<i class="bi bi-tree me-2"></i>Farm
						</a>
						<ul class="dropdown-menu dropdown-modern">
							<li><a class="dropdown-item" href="crops.php"><i class="bi bi-flower1 me-1"></i>Crop Management</a></li>
							<li><a class="dropdown-item" href="livestock.php"><i class="bi bi-piggy-bank me-1"></i>Livestock Management</a></li>
							<li><a class="dropdown-item" href="farm_inputs.php"><i class="bi bi-box-seam me-1"></i>Farm Inputs</a></li>
							<li><hr class="dropdown-divider"></li>
							<li><a class="dropdown-item" href="growth_tracker.php"><i class="bi bi-graph-up-arrow me-1"></i>Growth Tracker</a></li>
							<li><a class="dropdown-item" href="farm_records.php"><i class="bi bi-list-ul me-1"></i>All Records</a></li>
						</ul>
					</li>
					<li class="nav-item">
						<a class="nav-link <?php echo ($current_page == 'inventory.php') ? 'active' : ''; ?>" href="inventory.php">
							<i class="bi bi-archive me-2"></i>Inventory
						</a>
					</li>
					<li class="nav-item">
						<a class="nav-link <?php echo ($current_page == 'suppliers.php') ? 'active' : ''; ?>" href="suppliers.php">
							<i class="bi bi-building me-2"></i>Suppliers
						</a>
					</li>
					<li class="nav-item">
						<a class="nav-link <?php echo ($current_page == 'sales.php') ? 'active' : ''; ?>" href="sales.php">
							<i class="bi bi-cash-coin me-2"></i>Sales
						</a>
					</li>
					<li class="nav-item">
						<a class="nav-link <?php echo ($current_page == 'expenses.php') ? 'active' : ''; ?>" href="expenses.php">
							<i class="bi bi-cash-stack me-2"></i>Expenses
						</a>
					</li>
					<li class="nav-item">
						<a class="nav-link <?php echo ($current_page == 'calendar.php') ? 'active' : ''; ?>" href="calendar.php">
							<i class="bi bi-calendar-event me-2"></i>Calendar
						</a>
					</li>
					<li class="nav-item">
						<a class="nav-link <?php echo ($current_page == 'reports.php') ? 'active' : ''; ?>" href="reports.php">
							<i class="bi bi-file-earmark-text me-2"></i>Reports
						</a>
					</li>
					<li class="nav-item">
						<a class="nav-link position-relative <?php echo ($current_page == 'notifications.php') ? 'active' : ''; ?>" href="notifications.php">
							<i class="bi bi-bell me-2"></i>Notifications
							<?php if ($notif_count > 0): ?>
								<span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger notification-badge animate-pulse"><?php echo $notif_count; ?></span>
							<?php endif; ?>
						</a>
					</li>
					<?php endif; ?>
					<?php endif; ?>
				</ul>
				<ul class="navbar-nav ms-auto">
					<?php if (isset($_SESSION['user_id'])): ?>
					<li class="nav-item">
						<a class="nav-link <?php echo ($current_page == 'profile.php') ? 'active' : ''; ?>" href="profile.php">
							<i class="bi bi-person-circle me-2"></i>Profile
						</a>
					</li>
					<li class="nav-item">
						<a class="nav-link nav-link-logout" href="index.php?logout=1">
							<i class="bi bi-box-arrow-right me-2"></i>Logout
						</a>
					</li>
					<?php else: ?>
					<li class="nav-item">
						<a class="nav-link <?php echo ($current_page == 'home.php') ? 'active' : ''; ?>" href="home.php">
							<i class="bi bi-house me-2"></i>Home
						</a>
					</li>
					<li class="nav-item">
						<a class="nav-link <?php echo ($current_page == 'index.php') ? 'active' : ''; ?>" href="index.php">
							<i class="bi bi-box-arrow-in-right me-2"></i>Login
						</a>
					</li>
					<li class="nav-item">
						<a class="nav-link nav-link-register" href="register.php">
							<i class="bi bi-person-plus me-2"></i>Register
						</a>
					</li>
					<?php endif; ?>
				</ul>
			</div>
		</div>
	</nav>
	<!-- Toast Container for Notifications -->
	<div id="toast-container" class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 9999;"></div>
	<div class="container py-4">


