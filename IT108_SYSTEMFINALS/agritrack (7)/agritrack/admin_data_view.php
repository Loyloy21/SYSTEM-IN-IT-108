<?php
include __DIR__ . '/includes/header.php';

$user_id = intval($_SESSION['user_id']);
$user_role = $_SESSION['user_role'] ?? 'user';

// Only admin can access
if ($user_role !== 'admin') {
	header('Location: dashboard.php');
	exit;
}

// Get filter parameters
$filter_user = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
$filter_date_from = $_GET['date_from'] ?? '';
$filter_date_to = $_GET['date_to'] ?? '';
$active_tab = $_GET['tab'] ?? 'users';

// Build filter conditions
$user_filter = $filter_user > 0 ? "WHERE created_by = $filter_user" : "";
$user_filter_and = $filter_user > 0 ? "AND created_by = $filter_user" : "";

if ($filter_date_from && $filter_date_to) {
	$date_from_escaped = mysqli_real_escape_string($conn, $filter_date_from);
	$date_to_escaped = mysqli_real_escape_string($conn, $filter_date_to);
	$date_filter = $user_filter ? "AND DATE(created_at) BETWEEN '$date_from_escaped' AND '$date_to_escaped'" : "WHERE DATE(created_at) BETWEEN '$date_from_escaped' AND '$date_to_escaped'";
} else {
	$date_filter = "";
}

// Get all users for filter dropdown (order by ID ascending, show only 1 admin)
$users_query = mysqli_query($conn, "
	SELECT id, name, email, role, created_at 
	FROM users 
	WHERE role = 'user' OR (role = 'admin' AND id = (SELECT MIN(id) FROM users WHERE role = 'admin'))
	ORDER BY id ASC
");
$all_users = [];
while ($u = mysqli_fetch_assoc($users_query)) {
	$all_users[] = $u;
}

// Get statistics (count only regular users + 1 admin)
$stats = [
	'total_users' => mysqli_fetch_assoc(mysqli_query($conn, "
		SELECT COUNT(*) AS c 
		FROM users 
		WHERE role = 'user' OR (role = 'admin' AND id = (SELECT MIN(id) FROM users WHERE role = 'admin'))
	"))['c'],
	'total_crops' => mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM crops $user_filter"))['c'],
	'total_livestock' => mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM livestock $user_filter"))['c'],
	'total_sales' => mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM sales $user_filter"))['c'],
	'total_expenses' => mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM expenses $user_filter"))['c'],
	'total_inventory' => mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM inventory $user_filter"))['c'],
	'total_suppliers' => mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM suppliers"))['c'],
	'total_calendar_events' => mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM calendar_events $user_filter"))['c'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>View All Data - Admin | AgriTrack</title>
	<style>
		* {
			transition: all 0.3s ease;
		}
		
		body {
			background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
			min-height: 100vh;
		}
		
		.page-header {
			background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
			color: white;
			padding: 30px;
			border-radius: 15px;
			margin-bottom: 30px;
			box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
		}
		
		.page-header h2 {
			margin: 0;
			font-weight: 700;
			font-size: 2rem;
		}
		
		.stats-card {
			background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
			color: white;
			border-radius: 20px;
			padding: 30px;
			margin-bottom: 20px;
			box-shadow: 0 10px 30px rgba(0,0,0,0.15);
			cursor: pointer;
			transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
			position: relative;
			overflow: hidden;
			border: 2px solid transparent;
		}
		
		.stats-card::before {
			content: '';
			position: absolute;
			top: -50%;
			left: -50%;
			width: 200%;
			height: 200%;
			background: radial-gradient(circle, rgba(255,255,255,0.3) 0%, transparent 70%);
			opacity: 0;
			transition: opacity 0.4s ease;
		}
		
		.stats-card:hover::before {
			opacity: 1;
		}
		
		.stats-card::after {
			content: '';
			position: absolute;
			top: 0;
			left: -100%;
			width: 100%;
			height: 100%;
			background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
			transition: left 0.5s ease;
		}
		
		.stats-card:hover::after {
			left: 100%;
		}
		
		.stats-card:hover {
			transform: translateY(-10px) scale(1.02);
			box-shadow: 0 20px 40px rgba(0,0,0,0.25);
			border-color: rgba(255,255,255,0.3);
		}
		
		.stats-card:active {
			transform: translateY(-5px) scale(0.98);
		}
		
		.stats-card .icon-wrapper {
			position: absolute;
			top: 20px;
			right: 20px;
			width: 60px;
			height: 60px;
			background: rgba(255,255,255,0.2);
			border-radius: 15px;
			display: flex;
			align-items: center;
			justify-content: center;
			font-size: 2rem;
			backdrop-filter: blur(10px);
		}
		
		.stats-card h3 {
			font-size: 3rem;
			margin: 0 0 10px 0;
			font-weight: 800;
			position: relative;
			z-index: 1;
			text-shadow: 0 2px 10px rgba(0,0,0,0.2);
		}
		
		.stats-card p {
			margin: 0;
			opacity: 0.95;
			position: relative;
			z-index: 1;
			font-size: 1.1rem;
			font-weight: 500;
		}
		
		.stats-card .click-hint {
			position: absolute;
			bottom: 15px;
			right: 20px;
			font-size: 0.8rem;
			opacity: 0.8;
			z-index: 1;
			background: rgba(255,255,255,0.2);
			padding: 5px 12px;
			border-radius: 20px;
			backdrop-filter: blur(10px);
		}
		
		.data-table {
			background: white;
			border-radius: 15px;
			overflow: hidden;
			box-shadow: 0 5px 20px rgba(0,0,0,0.1);
			border: 1px solid rgba(0,0,0,0.05);
		}
		
		.data-table .table {
			margin: 0;
		}
		
		.data-table .table thead {
			background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
			color: white;
		}
		
		.data-table .table thead th {
			border: none;
			padding: 15px;
			font-weight: 600;
			text-transform: uppercase;
			font-size: 0.85rem;
			letter-spacing: 0.5px;
		}
		
		.data-table .table tbody tr {
			transition: all 0.2s ease;
		}
		
		.data-table .table tbody tr:hover {
			background: #f8f9ff;
			transform: scale(1.01);
			box-shadow: 0 2px 10px rgba(102, 126, 234, 0.1);
		}
		
		.data-table .table tbody td {
			padding: 15px;
			vertical-align: middle;
		}
		
		.filter-section {
			background: white;
			padding: 25px;
			border-radius: 15px;
			margin-bottom: 30px;
			box-shadow: 0 5px 20px rgba(0,0,0,0.08);
			border: 1px solid rgba(0,0,0,0.05);
		}
		
		.filter-section .form-label {
			font-weight: 600;
			color: #495057;
			margin-bottom: 8px;
		}
		
		.filter-section .form-select,
		.filter-section .form-control {
			border-radius: 10px;
			border: 2px solid #e9ecef;
			padding: 10px 15px;
			transition: all 0.3s ease;
		}
		
		.filter-section .form-select:focus,
		.filter-section .form-control:focus {
			border-color: #667eea;
			box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
		}
		
		.filter-section .btn {
			border-radius: 10px;
			padding: 10px 25px;
			font-weight: 600;
			box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
			transition: all 0.3s ease;
		}
		
		.filter-section .btn:hover {
			transform: translateY(-2px);
			box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
		}
		
		.tab-content {
			padding: 30px 0;
		}
		
		.nav-tabs {
			border: none;
			margin-bottom: 25px;
		}
		
		.nav-tabs .nav-link {
			border: none;
			border-radius: 10px 10px 0 0;
			padding: 15px 25px;
			margin-right: 5px;
			color: #6c757d;
			font-weight: 600;
			transition: all 0.3s ease;
			background: #f8f9fa;
		}
		
		.nav-tabs .nav-link:hover {
			background: #e9ecef;
			color: #667eea;
		}
		
		.nav-tabs .nav-link.active {
			background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
			color: white;
			box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
		}
		
		.badge-custom {
			padding: 6px 12px;
			border-radius: 8px;
			font-size: 0.85rem;
			font-weight: 600;
		}
		
		.container-fluid {
			animation: fadeIn 0.5s ease-in;
		}
		
		@keyframes fadeIn {
			from {
				opacity: 0;
				transform: translateY(20px);
			}
			to {
				opacity: 1;
				transform: translateY(0);
			}
		}
		
		.stats-card {
			animation: slideUp 0.5s ease-out;
			animation-fill-mode: both;
		}
		
		.stats-card:nth-child(1) { animation-delay: 0.1s; }
		.stats-card:nth-child(2) { animation-delay: 0.2s; }
		.stats-card:nth-child(3) { animation-delay: 0.3s; }
		.stats-card:nth-child(4) { animation-delay: 0.4s; }
		.stats-card:nth-child(5) { animation-delay: 0.5s; }
		.stats-card:nth-child(6) { animation-delay: 0.6s; }
		.stats-card:nth-child(7) { animation-delay: 0.7s; }
		.stats-card:nth-child(8) { animation-delay: 0.8s; }
		
		@keyframes slideUp {
			from {
				opacity: 0;
				transform: translateY(30px);
			}
			to {
				opacity: 1;
				transform: translateY(0);
			}
		}
		
		.table-responsive {
			border-radius: 15px;
		}
	</style>
</head>
<body>
	<div class="container-fluid py-4">
		<div class="row mb-4">
			<div class="col-12">
				<div class="page-header">
					<h2><i class="bi bi-database me-2"></i>View All System Data</h2>
					<p class="mb-0 mt-2 opacity-75">Comprehensive overview of all system data and records</p>
				</div>
				
				<!-- Statistics Cards -->
				<div class="row g-4 mb-4">
					<div class="col-md-3 col-sm-6">
						<div class="stats-card" onclick="showTab('users')" title="Click to view Users data">
							<div class="icon-wrapper">
								<i class="bi bi-people"></i>
							</div>
							<h3><?php echo number_format($stats['total_users']); ?></h3>
							<p><i class="bi bi-people me-1"></i>Total Users</p>
							<span class="click-hint"><i class="bi bi-cursor me-1"></i>Click to view</span>
						</div>
					</div>
					<div class="col-md-3 col-sm-6">
						<div class="stats-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);" onclick="showTab('crops')" title="Click to view Crops data">
							<div class="icon-wrapper">
								<i class="bi bi-flower1"></i>
							</div>
							<h3><?php echo number_format($stats['total_crops']); ?></h3>
							<p><i class="bi bi-flower1 me-1"></i>Total Crops</p>
							<span class="click-hint"><i class="bi bi-cursor me-1"></i>Click to view</span>
						</div>
					</div>
					<div class="col-md-3 col-sm-6">
						<div class="stats-card" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);" onclick="showTab('livestock')" title="Click to view Livestock data">
							<div class="icon-wrapper">
								<i class="bi bi-piggy-bank"></i>
							</div>
							<h3><?php echo number_format($stats['total_livestock']); ?></h3>
							<p><i class="bi bi-piggy-bank me-1"></i>Total Livestock</p>
							<span class="click-hint"><i class="bi bi-cursor me-1"></i>Click to view</span>
						</div>
					</div>
					<div class="col-md-3 col-sm-6">
						<div class="stats-card" style="background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);" onclick="showTab('sales')" title="Click to view Sales data">
							<div class="icon-wrapper">
								<i class="bi bi-cash-coin"></i>
							</div>
							<h3><?php echo number_format($stats['total_sales']); ?></h3>
							<p><i class="bi bi-cash-coin me-1"></i>Total Sales</p>
							<span class="click-hint"><i class="bi bi-cursor me-1"></i>Click to view</span>
						</div>
					</div>
					<div class="col-md-3 col-sm-6">
						<div class="stats-card" style="background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);" onclick="showTab('expenses')" title="Click to view Expenses data">
							<div class="icon-wrapper">
								<i class="bi bi-cash-stack"></i>
							</div>
							<h3><?php echo number_format($stats['total_expenses']); ?></h3>
							<p><i class="bi bi-cash-stack me-1"></i>Total Expenses</p>
							<span class="click-hint"><i class="bi bi-cursor me-1"></i>Click to view</span>
						</div>
					</div>
					<div class="col-md-3 col-sm-6">
						<div class="stats-card" style="background: linear-gradient(135deg, #30cfd0 0%, #330867 100%);" onclick="showTab('inventory')" title="Click to view Inventory data">
							<div class="icon-wrapper">
								<i class="bi bi-archive"></i>
							</div>
							<h3><?php echo number_format($stats['total_inventory']); ?></h3>
							<p><i class="bi bi-archive me-1"></i>Inventory Items</p>
							<span class="click-hint"><i class="bi bi-cursor me-1"></i>Click to view</span>
						</div>
					</div>
					<div class="col-md-3 col-sm-6">
						<div class="stats-card" style="background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%); color: #333;" onclick="showTab('suppliers')" title="Click to view Suppliers data">
							<div class="icon-wrapper" style="background: rgba(0,0,0,0.1);">
								<i class="bi bi-building"></i>
							</div>
							<h3 style="color: #333;"><?php echo number_format($stats['total_suppliers']); ?></h3>
							<p style="color: #333;"><i class="bi bi-building me-1"></i>Suppliers</p>
							<span class="click-hint" style="color: #333; background: rgba(0,0,0,0.1);"><i class="bi bi-cursor me-1"></i>Click to view</span>
						</div>
					</div>
					<div class="col-md-3 col-sm-6">
						<div class="stats-card" style="background: linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%); color: #333;" onclick="showTab('calendar')" title="Click to view Calendar Events data">
							<div class="icon-wrapper" style="background: rgba(0,0,0,0.1);">
								<i class="bi bi-calendar-event"></i>
							</div>
							<h3 style="color: #333;"><?php echo number_format($stats['total_calendar_events']); ?></h3>
							<p style="color: #333;"><i class="bi bi-calendar-event me-1"></i>Calendar Events</p>
							<span class="click-hint" style="color: #333; background: rgba(0,0,0,0.1);"><i class="bi bi-cursor me-1"></i>Click to view</span>
						</div>
					</div>
				</div>

				<!-- Filters -->
				<div class="filter-section">
					<form method="GET" class="row g-3">
						<input type="hidden" name="tab" value="<?php echo htmlspecialchars($active_tab); ?>">
						<div class="col-md-4">
							<label class="form-label"><i class="bi bi-person me-1"></i>Filter by User</label>
							<select name="user_id" class="form-select">
								<option value="0">All Users</option>
								<?php foreach ($all_users as $u): ?>
									<option value="<?php echo $u['id']; ?>" <?php echo $filter_user == $u['id'] ? 'selected' : ''; ?>>
										<?php echo htmlspecialchars($u['name'] . ' (' . $u['email'] . ')'); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="col-md-3">
							<label class="form-label"><i class="bi bi-calendar me-1"></i>Date From</label>
							<input type="date" name="date_from" class="form-control" value="<?php echo htmlspecialchars($filter_date_from); ?>">
						</div>
						<div class="col-md-3">
							<label class="form-label"><i class="bi bi-calendar-check me-1"></i>Date To</label>
							<input type="date" name="date_to" class="form-control" value="<?php echo htmlspecialchars($filter_date_to); ?>">
						</div>
						<div class="col-md-2">
							<label class="form-label">&nbsp;</label>
							<button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel me-1"></i>Filter</button>
						</div>
					</form>
				</div>

				<!-- Tabs -->
				<ul class="nav nav-tabs mb-3" id="dataTabs" role="tablist">
					<li class="nav-item" role="presentation">
						<button class="nav-link <?php echo $active_tab == 'users' ? 'active' : ''; ?>" data-bs-toggle="tab" data-bs-target="#users" type="button">
							<i class="bi bi-people me-1"></i>Users
						</button>
					</li>
					<li class="nav-item" role="presentation">
						<button class="nav-link <?php echo $active_tab == 'crops' ? 'active' : ''; ?>" data-bs-toggle="tab" data-bs-target="#crops" type="button">
							<i class="bi bi-flower1 me-1"></i>Crops
						</button>
					</li>
					<li class="nav-item" role="presentation">
						<button class="nav-link <?php echo $active_tab == 'livestock' ? 'active' : ''; ?>" data-bs-toggle="tab" data-bs-target="#livestock" type="button">
							<i class="bi bi-piggy-bank me-1"></i>Livestock
						</button>
					</li>
					<li class="nav-item" role="presentation">
						<button class="nav-link <?php echo $active_tab == 'sales' ? 'active' : ''; ?>" data-bs-toggle="tab" data-bs-target="#sales" type="button">
							<i class="bi bi-cash-coin me-1"></i>Sales
						</button>
					</li>
					<li class="nav-item" role="presentation">
						<button class="nav-link <?php echo $active_tab == 'expenses' ? 'active' : ''; ?>" data-bs-toggle="tab" data-bs-target="#expenses" type="button">
							<i class="bi bi-cash-stack me-1"></i>Expenses
						</button>
					</li>
					<li class="nav-item" role="presentation">
						<button class="nav-link <?php echo $active_tab == 'inventory' ? 'active' : ''; ?>" data-bs-toggle="tab" data-bs-target="#inventory" type="button">
							<i class="bi bi-archive me-1"></i>Inventory
						</button>
					</li>
					<li class="nav-item" role="presentation">
						<button class="nav-link <?php echo $active_tab == 'suppliers' ? 'active' : ''; ?>" data-bs-toggle="tab" data-bs-target="#suppliers" type="button">
							<i class="bi bi-building me-1"></i>Suppliers
						</button>
					</li>
					<li class="nav-item" role="presentation">
						<button class="nav-link <?php echo $active_tab == 'calendar' ? 'active' : ''; ?>" data-bs-toggle="tab" data-bs-target="#calendar" type="button">
							<i class="bi bi-calendar-event me-1"></i>Calendar
						</button>
					</li>
				</ul>

				<div class="tab-content" id="dataTabContent">
					<!-- Users Tab -->
					<div class="tab-pane fade <?php echo $active_tab == 'users' ? 'show active' : ''; ?>" id="users">
						<div class="data-table">
							<div class="table-responsive">
								<table class="table table-hover" id="usersTable">
									<thead class="table-light">
										<tr>
											<th>ID</th>
											<th>Name</th>
											<th>Email</th>
											<th>Role</th>
											<th>Created At</th>
											<th>Last Login</th>
										</tr>
									</thead>
									<tbody>
										<?php
										// Show users ordered by ID (1, 2, 3...), only 1 admin
										$users_data = mysqli_query($conn, "
											SELECT id, name, email, role, created_at, last_login 
											FROM users 
											WHERE role = 'user' OR (role = 'admin' AND id = (SELECT MIN(id) FROM users WHERE role = 'admin'))
											ORDER BY id ASC
										");
										while ($user = mysqli_fetch_assoc($users_data)):
										?>
										<tr>
											<td><?php echo $user['id']; ?></td>
											<td><?php echo htmlspecialchars($user['name']); ?></td>
											<td><?php echo htmlspecialchars($user['email']); ?></td>
											<td><span class="badge bg-<?php echo $user['role'] == 'admin' ? 'danger' : 'primary'; ?>"><?php echo ucfirst($user['role']); ?></span></td>
											<td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
											<td><?php echo $user['last_login'] ? date('M d, Y H:i', strtotime($user['last_login'])) : 'Never'; ?></td>
										</tr>
										<?php endwhile; ?>
									</tbody>
								</table>
							</div>
						</div>
					</div>

					<!-- Crops Tab -->
					<div class="tab-pane fade <?php echo $active_tab == 'crops' ? 'show active' : ''; ?>" id="crops">
						<div class="data-table">
							<div class="table-responsive">
								<table class="table table-hover" id="cropsTable">
									<thead class="table-light">
										<tr>
											<th>ID</th>
											<th>Crop Name</th>
											<th>Variety</th>
											<th>Planting Date</th>
											<th>Harvest Date</th>
											<th>Area (ha)</th>
											<th>Yield (kg)</th>
											<th>Status</th>
											<th>Farmer</th>
											<th>Created</th>
										</tr>
									</thead>
									<tbody>
										<?php
										$crops_data = mysqli_query($conn, "
											SELECT c.*, u.name AS farmer_name 
											FROM crops c 
											LEFT JOIN users u ON c.created_by = u.id 
											$user_filter 
											ORDER BY c.created_at DESC
										");
										while ($crop = mysqli_fetch_assoc($crops_data)):
										?>
										<tr>
											<td><?php echo $crop['id']; ?></td>
											<td><?php echo htmlspecialchars($crop['crop_name']); ?></td>
											<td><?php echo htmlspecialchars($crop['variety'] ?? '-'); ?></td>
											<td><?php echo $crop['planting_date'] ? date('M d, Y', strtotime($crop['planting_date'])) : '-'; ?></td>
											<td><?php echo $crop['harvest_date'] ? date('M d, Y', strtotime($crop['harvest_date'])) : '-'; ?></td>
											<td><?php echo $crop['area_hectares'] ? number_format($crop['area_hectares'], 2) : '-'; ?></td>
											<td><?php echo $crop['yield_kg'] ? number_format($crop['yield_kg'], 2) : '-'; ?></td>
											<td><span class="badge bg-info"><?php echo ucfirst($crop['status']); ?></span></td>
											<td><?php echo htmlspecialchars($crop['farmer_name'] ?? '-'); ?></td>
											<td><?php echo date('M d, Y', strtotime($crop['created_at'])); ?></td>
										</tr>
										<?php endwhile; ?>
									</tbody>
								</table>
							</div>
						</div>
					</div>

					<!-- Livestock Tab -->
					<div class="tab-pane fade <?php echo $active_tab == 'livestock' ? 'show active' : ''; ?>" id="livestock">
						<div class="data-table">
							<div class="table-responsive">
								<table class="table table-hover" id="livestockTable">
									<thead class="table-light">
										<tr>
											<th>ID</th>
											<th>Type</th>
											<th>Breed</th>
											<th>Quantity</th>
											<th>Age (days)</th>
											<th>Weight (kg)</th>
											<th>Health Status</th>
											<th>Farmer</th>
											<th>Created</th>
										</tr>
									</thead>
									<tbody>
										<?php
										$livestock_data = mysqli_query($conn, "
											SELECT l.*, u.name AS farmer_name 
											FROM livestock l 
											LEFT JOIN users u ON l.created_by = u.id 
											$user_filter 
											ORDER BY l.created_at DESC
										");
										while ($livestock = mysqli_fetch_assoc($livestock_data)):
										?>
										<tr>
											<td><?php echo $livestock['id']; ?></td>
											<td><?php echo htmlspecialchars($livestock['livestock_type']); ?></td>
											<td><?php echo htmlspecialchars($livestock['breed'] ?? '-'); ?></td>
											<td><?php echo $livestock['quantity']; ?></td>
											<td><?php echo $livestock['age_days'] ?? '-'; ?></td>
											<td><?php echo $livestock['weight_kg'] ? number_format($livestock['weight_kg'], 2) : '-'; ?></td>
											<td><span class="badge bg-<?php echo $livestock['health_status'] == 'healthy' ? 'success' : ($livestock['health_status'] == 'sick' ? 'warning' : 'danger'); ?>"><?php echo ucfirst($livestock['health_status']); ?></span></td>
											<td><?php echo htmlspecialchars($livestock['farmer_name'] ?? '-'); ?></td>
											<td><?php echo date('M d, Y', strtotime($livestock['created_at'])); ?></td>
										</tr>
										<?php endwhile; ?>
									</tbody>
								</table>
							</div>
						</div>
					</div>

					<!-- Sales Tab -->
					<div class="tab-pane fade <?php echo $active_tab == 'sales' ? 'show active' : ''; ?>" id="sales">
						<div class="data-table">
							<div class="table-responsive">
								<table class="table table-hover" id="salesTable">
									<thead class="table-light">
										<tr>
											<th>ID</th>
											<th>Product</th>
											<th>Date Sold</th>
											<th>Quantity</th>
											<th>Price/Unit</th>
											<th>Total</th>
											<th>Buyer</th>
											<th>Payment Status</th>
											<th>Seller</th>
										</tr>
									</thead>
									<tbody>
										<?php
										$sales_data = mysqli_query($conn, "
											SELECT s.*, u.name AS seller_name 
											FROM sales s 
											LEFT JOIN users u ON s.created_by = u.id 
											$user_filter 
											ORDER BY s.date_sold DESC
										");
										while ($sale = mysqli_fetch_assoc($sales_data)):
										?>
										<tr>
											<td><?php echo $sale['id']; ?></td>
											<td><?php echo htmlspecialchars($sale['product_name']); ?></td>
											<td><?php echo date('M d, Y', strtotime($sale['date_sold'])); ?></td>
											<td><?php echo $sale['quantity']; ?></td>
											<td>₱<?php echo number_format($sale['price_per_unit'], 2); ?></td>
											<td><strong>₱<?php echo number_format($sale['total_cost'] > 0 ? $sale['total_cost'] : ($sale['quantity'] * $sale['price_per_unit']), 2); ?></strong></td>
											<td><?php echo htmlspecialchars($sale['buyer'] ?? '-'); ?></td>
											<td><span class="badge bg-<?php echo $sale['payment_status'] == 'paid' ? 'success' : ($sale['payment_status'] == 'pending' ? 'warning' : 'info'); ?>"><?php echo ucfirst($sale['payment_status'] ?? 'paid'); ?></span></td>
											<td><?php echo htmlspecialchars($sale['seller_name'] ?? '-'); ?></td>
										</tr>
										<?php endwhile; ?>
									</tbody>
								</table>
							</div>
						</div>
					</div>

					<!-- Expenses Tab -->
					<div class="tab-pane fade <?php echo $active_tab == 'expenses' ? 'show active' : ''; ?>" id="expenses">
						<div class="data-table">
							<div class="table-responsive">
								<table class="table table-hover" id="expensesTable">
									<thead class="table-light">
										<tr>
											<th>ID</th>
											<th>Expense Name</th>
											<th>Category</th>
											<th>Amount</th>
											<th>Date</th>
											<th>Description</th>
											<th>Created By</th>
										</tr>
									</thead>
									<tbody>
										<?php
										$expenses_data = mysqli_query($conn, "
											SELECT e.*, u.name AS creator_name 
											FROM expenses e 
											LEFT JOIN users u ON e.created_by = u.id 
											$user_filter 
											ORDER BY e.expense_date DESC
										");
										while ($expense = mysqli_fetch_assoc($expenses_data)):
										?>
										<tr>
											<td><?php echo $expense['id']; ?></td>
											<td><?php echo htmlspecialchars($expense['expense_name']); ?></td>
											<td><span class="badge bg-secondary"><?php echo ucfirst($expense['category']); ?></span></td>
											<td><strong>₱<?php echo number_format($expense['amount'], 2); ?></strong></td>
											<td><?php echo date('M d, Y', strtotime($expense['expense_date'])); ?></td>
											<td><?php echo htmlspecialchars(substr($expense['description'] ?? '', 0, 50)); ?><?php echo strlen($expense['description'] ?? '') > 50 ? '...' : ''; ?></td>
											<td><?php echo htmlspecialchars($expense['creator_name'] ?? '-'); ?></td>
										</tr>
										<?php endwhile; ?>
									</tbody>
								</table>
							</div>
						</div>
					</div>

					<!-- Inventory Tab -->
					<div class="tab-pane fade <?php echo $active_tab == 'inventory' ? 'show active' : ''; ?>" id="inventory">
						<div class="data-table">
							<div class="table-responsive">
								<table class="table table-hover" id="inventoryTable">
									<thead class="table-light">
										<tr>
											<th>ID</th>
											<th>Item Name</th>
											<th>Category</th>
											<th>Quantity</th>
											<th>Unit</th>
											<th>Reorder Level</th>
											<th>Cost/Unit</th>
											<th>Supplier</th>
											<th>Status</th>
											<th>Created By</th>
										</tr>
									</thead>
									<tbody>
										<?php
										$inventory_data = mysqli_query($conn, "
											SELECT i.*, u.name AS creator_name 
											FROM inventory i 
											LEFT JOIN users u ON i.created_by = u.id 
											$user_filter 
											ORDER BY i.updated_at DESC
										");
										while ($item = mysqli_fetch_assoc($inventory_data)):
											$status = $item['quantity'] <= $item['reorder_level'] ? 'Low Stock' : 'In Stock';
											$status_badge = $item['quantity'] <= $item['reorder_level'] ? 'danger' : 'success';
										?>
										<tr>
											<td><?php echo $item['id']; ?></td>
											<td><?php echo htmlspecialchars($item['item_name']); ?></td>
											<td><?php echo htmlspecialchars($item['category']); ?></td>
											<td><?php echo number_format($item['quantity'], 2); ?></td>
											<td><?php echo htmlspecialchars($item['unit']); ?></td>
											<td><?php echo $item['reorder_level']; ?></td>
											<td><?php echo $item['cost_per_unit'] ? '₱' . number_format($item['cost_per_unit'], 2) : '-'; ?></td>
											<td><?php echo htmlspecialchars($item['supplier_name'] ?? '-'); ?></td>
											<td><span class="badge bg-<?php echo $status_badge; ?>"><?php echo $status; ?></span></td>
											<td><?php echo htmlspecialchars($item['creator_name'] ?? '-'); ?></td>
										</tr>
										<?php endwhile; ?>
									</tbody>
								</table>
							</div>
						</div>
					</div>

					<!-- Suppliers Tab -->
					<div class="tab-pane fade <?php echo $active_tab == 'suppliers' ? 'show active' : ''; ?>" id="suppliers">
						<div class="data-table">
							<div class="table-responsive">
								<table class="table table-hover" id="suppliersTable">
									<thead class="table-light">
										<tr>
											<th>ID</th>
											<th>Supplier Name</th>
											<th>Contact Person</th>
											<th>Email</th>
											<th>Phone</th>
											<th>Category</th>
											<th>Rating</th>
											<th>Total Orders</th>
											<th>Total Spent</th>
											<th>Status</th>
										</tr>
									</thead>
									<tbody>
										<?php
										$suppliers_data = mysqli_query($conn, "SELECT * FROM suppliers ORDER BY created_at DESC");
										while ($supplier = mysqli_fetch_assoc($suppliers_data)):
										?>
										<tr>
											<td><?php echo $supplier['id']; ?></td>
											<td><?php echo htmlspecialchars($supplier['supplier_name']); ?></td>
											<td><?php echo htmlspecialchars($supplier['contact_person'] ?? '-'); ?></td>
											<td><?php echo htmlspecialchars($supplier['email'] ?? '-'); ?></td>
											<td><?php echo htmlspecialchars($supplier['phone'] ?? '-'); ?></td>
											<td><?php echo htmlspecialchars($supplier['category'] ?? '-'); ?></td>
											<td><?php echo $supplier['rating'] ? number_format($supplier['rating'], 1) . ' ⭐' : '-'; ?></td>
											<td><?php echo $supplier['total_orders']; ?></td>
											<td>₱<?php echo number_format($supplier['total_spent'], 2); ?></td>
											<td><span class="badge bg-<?php echo $supplier['is_active'] ? 'success' : 'secondary'; ?>"><?php echo $supplier['is_active'] ? 'Active' : 'Inactive'; ?></span></td>
										</tr>
										<?php endwhile; ?>
									</tbody>
								</table>
							</div>
						</div>
					</div>

					<!-- Calendar Tab -->
					<div class="tab-pane fade <?php echo $active_tab == 'calendar' ? 'show active' : ''; ?>" id="calendar">
						<div class="data-table">
							<div class="table-responsive">
								<table class="table table-hover" id="calendarTable">
									<thead class="table-light">
										<tr>
											<th>ID</th>
											<th>Title</th>
											<th>Event Type</th>
											<th>Event Date</th>
											<th>Event Time</th>
											<th>Status</th>
											<th>Related To</th>
											<th>Created By</th>
										</tr>
									</thead>
									<tbody>
										<?php
										$calendar_data = mysqli_query($conn, "
											SELECT ce.*, u.name AS creator_name,
												c.crop_name, l.livestock_type
											FROM calendar_events ce 
											LEFT JOIN users u ON ce.created_by = u.id 
											LEFT JOIN crops c ON ce.related_crop_id = c.id
											LEFT JOIN livestock l ON ce.related_livestock_id = l.id
											$user_filter 
											ORDER BY ce.event_date DESC
										");
										while ($event = mysqli_fetch_assoc($calendar_data)):
											$related = '';
											if ($event['crop_name']) $related = 'Crop: ' . $event['crop_name'];
											elseif ($event['livestock_type']) $related = 'Livestock: ' . $event['livestock_type'];
											else $related = '-';
											
											$event_status = $event['is_completed'] ? 'Completed' : ($event['event_date'] < date('Y-m-d') ? 'Past' : 'Upcoming');
										?>
										<tr>
											<td><?php echo $event['id']; ?></td>
											<td><?php echo htmlspecialchars($event['title']); ?></td>
											<td><span class="badge bg-info"><?php echo ucfirst($event['event_type']); ?></span></td>
											<td><?php echo date('M d, Y', strtotime($event['event_date'])); ?></td>
											<td><?php echo $event['event_time'] ? date('H:i', strtotime($event['event_time'])) : '-'; ?></td>
											<td><span class="badge bg-<?php echo $event['is_completed'] ? 'success' : ($event['event_date'] < date('Y-m-d') ? 'secondary' : 'primary'); ?>"><?php echo $event_status; ?></span></td>
											<td><?php echo htmlspecialchars($related); ?></td>
											<td><?php echo htmlspecialchars($event['creator_name'] ?? '-'); ?></td>
										</tr>
										<?php endwhile; ?>
									</tbody>
								</table>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>

	<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
	<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
	<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
	<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
	<script>
		$(document).ready(function() {
			// Initialize DataTables for users table (order by ID ascending: 1, 2, 3...)
			$('#usersTable').DataTable({
				pageLength: 25,
				order: [[0, 'asc']], // Order by ID ascending
				language: {
					search: "Search:",
					lengthMenu: "Show _MENU_ entries",
					info: "Showing _START_ to _END_ of _TOTAL_ entries",
					infoEmpty: "No entries found",
					infoFiltered: "(filtered from _MAX_ total entries)"
				}
			});
			
			// Initialize DataTables for other tables (order by ID descending)
			$('#cropsTable, #livestockTable, #salesTable, #expensesTable, #inventoryTable, #suppliersTable, #calendarTable').DataTable({
				pageLength: 25,
				order: [[0, 'desc']],
				language: {
					search: "Search:",
					lengthMenu: "Show _MENU_ entries",
					info: "Showing _START_ to _END_ of _TOTAL_ entries",
					infoEmpty: "No entries found",
					infoFiltered: "(filtered from _MAX_ total entries)"
				}
			});

			// Update URL when tab changes
			$('#dataTabs button').on('click', function() {
				const tabId = $(this).data('bs-target').replace('#', '');
				updateUrlTab(tabId);
			});

			// Show specific tab on page load based on URL parameter
			const urlParams = new URLSearchParams(window.location.search);
			const tabParam = urlParams.get('tab');
			if (tabParam) {
				showTab(tabParam, false);
			}
		});

		// Function to show specific tab when clicking on statistics card
		function showTab(tabName, scroll = true) {
			// Remove active class from all tabs
			$('#dataTabs button').removeClass('active');
			$('.tab-pane').removeClass('show active');
			
			// Add active class to selected tab button
			const tabButton = $(`#dataTabs button[data-bs-target="#${tabName}"]`);
			tabButton.addClass('active');
			
			// Show the corresponding tab content
			const tabPane = $(`#${tabName}`);
			tabPane.addClass('show active');
			
			// Update URL
			updateUrlTab(tabName);
			
			// Scroll to tabs section if needed
			if (scroll) {
				$('html, body').animate({
					scrollTop: $('#dataTabs').offset().top - 100
				}, 500);
			}
		}

		// Function to update URL with tab parameter
		function updateUrlTab(tabName) {
			const url = new URL(window.location);
			url.searchParams.set('tab', tabName);
			window.history.pushState({}, '', url);
		}
	</script>
</body>
</html>

