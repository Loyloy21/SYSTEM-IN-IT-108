<?php
include __DIR__ . '/includes/header.php';

$user_id = intval($_SESSION['user_id']);
$user_role = $_SESSION['user_role'] ?? 'user';

// Run automated checks
run_automated_checks($conn);

// Run automation (auto-generate calendar events, tasks)
run_automation($conn);

// User account selection for admin (if viewing specific user)
$selected_user_id = 0;
$viewing_user = null;
if ($user_role === 'admin' && isset($_GET['user_id'])) {
	$selected_user_id = intval($_GET['user_id']);
	if ($selected_user_id > 0) {
		$viewing_user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id, name, email, role FROM users WHERE id=$selected_user_id AND role='user'"));
		if (!$viewing_user) {
			$selected_user_id = 0;
		}
	}
}

// Role-based queries
if ($user_role === 'admin') {
	// Admin sees all data (or filtered by selected user)
	$admin_user_filter = $selected_user_id > 0 ? "WHERE created_by = $selected_user_id" : "";
	$admin_user_filter_and = $selected_user_id > 0 ? "AND created_by = $selected_user_id" : "";
	
	$q1 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM farm_records $admin_user_filter");
	$q2 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM inventory $admin_user_filter");
	$q3 = mysqli_query($conn, "
		SELECT 
			SUM(s.quantity*s.price_per_unit) AS revenue, 
			COALESCE(SUM(s.total_cost), 0) + COALESCE(SUM(CASE WHEN s.crop_id > 0 THEN c.total_cost * (s.quantity / NULLIF(c.yield_kg, 0)) ELSE 0 END), 0) + COALESCE(SUM(CASE WHEN s.livestock_id > 0 THEN l.total_cost * (s.quantity / NULLIF(l.quantity, 0)) ELSE 0 END), 0) AS costs,
			COUNT(*) AS tx 
		FROM sales s
		LEFT JOIN crops c ON s.crop_id = c.id
		LEFT JOIN livestock l ON s.livestock_id = l.id
		" . ($selected_user_id > 0 ? "WHERE s.created_by = $selected_user_id" : "") . "
	");
	$q4 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM users WHERE role='user'");
	$q5 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM crops $admin_user_filter");
	$q6 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM livestock $admin_user_filter");
	$q7 = mysqli_query($conn, "SELECT SUM(amount) AS total FROM expenses $admin_user_filter");
	$q8 = mysqli_query($conn, "SELECT AVG(yield_kg/area_hectares) AS avg_yield FROM crops WHERE yield_kg > 0 AND area_hectares > 0 $admin_user_filter_and");
	$recent = mysqli_query($conn, "
		SELECT 'crop' AS type, crop_name AS name, created_at FROM crops $admin_user_filter
		UNION ALL 
		SELECT 'livestock', livestock_type, created_at FROM livestock $admin_user_filter
		ORDER BY created_at DESC LIMIT 5
	");
} else {
	// Farmer sees only their data
	$q1 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM farm_records WHERE created_by=$user_id");
	$q2 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM inventory WHERE created_by=$user_id");
	$q3 = mysqli_query($conn, "
		SELECT 
			SUM(s.quantity*s.price_per_unit) AS revenue, 
			COALESCE(SUM(s.total_cost), 0) + COALESCE(SUM(CASE WHEN s.crop_id > 0 THEN c.total_cost * (s.quantity / NULLIF(c.yield_kg, 0)) ELSE 0 END), 0) + COALESCE(SUM(CASE WHEN s.livestock_id > 0 THEN l.total_cost * (s.quantity / NULLIF(l.quantity, 0)) ELSE 0 END), 0) AS costs,
			COUNT(*) AS tx 
		FROM sales s
		LEFT JOIN crops c ON s.crop_id = c.id AND c.created_by = $user_id
		LEFT JOIN livestock l ON s.livestock_id = l.id AND l.created_by = $user_id
		WHERE s.created_by=$user_id
	");
	$q4 = null;
	$q5 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM crops WHERE created_by=$user_id");
	$q6 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM livestock WHERE created_by=$user_id");
	$q7 = mysqli_query($conn, "SELECT SUM(amount) AS total FROM expenses WHERE created_by=$user_id");
	$q8 = mysqli_query($conn, "SELECT AVG(yield_kg/area_hectares) AS avg_yield FROM crops WHERE created_by=$user_id AND yield_kg > 0 AND area_hectares > 0");
	$recent = mysqli_query($conn, "SELECT 'crop' AS type, crop_name AS name, created_at FROM crops WHERE created_by=$user_id UNION ALL SELECT 'livestock', livestock_type, created_at FROM livestock WHERE created_by=$user_id ORDER BY created_at DESC LIMIT 5");
}

$total_farm_records = 0;
$total_inventory_items = 0;
$sales_summary = ['revenue' => 0, 'costs' => 0, 'transactions' => 0];
$total_farmers = 0;
$total_crops = 0;
$total_livestock = 0;
$total_expenses = 0;
$avg_yield = 0;

if ($q1) { $total_farm_records = intval(mysqli_fetch_assoc($q1)['c']); }
if ($q2) { $total_inventory_items = intval(mysqli_fetch_assoc($q2)['c']); }
if ($q3) { $r = mysqli_fetch_assoc($q3); $sales_summary = ['revenue'=>floatval($r['revenue']??0), 'costs'=>floatval($r['costs']??0), 'transactions'=>intval($r['tx']??0)]; }
if ($q4) { $total_farmers = intval(mysqli_fetch_assoc($q4)['c']); }
if ($q5) { $total_crops = intval(mysqli_fetch_assoc($q5)['c']); }
if ($q6) { $total_livestock = intval(mysqli_fetch_assoc($q6)['c']); }
if ($q7) { $r = mysqli_fetch_assoc($q7); $total_expenses = floatval($r['total'] ?? 0); }
if ($q8) { $r = mysqli_fetch_assoc($q8); $avg_yield = floatval($r['avg_yield'] ?? 0); }

// Get inventory-related expenses (costs from inventory purchases)
$inventory_expenses_q = mysqli_query($conn, "
	SELECT SUM(amount) AS total 
	FROM expenses 
	WHERE category = 'inventory' " . ($user_role !== 'admin' ? "AND created_by=$user_id" : '') . "
");
$inventory_expenses = 0;
if ($inventory_expenses_q && ($ie_row = mysqli_fetch_assoc($inventory_expenses_q))) {
	$inventory_expenses = floatval($ie_row['total'] ?? 0);
}

// Total Costs = Sales costs + Inventory purchase costs
$total_costs = $sales_summary['costs'] + $inventory_expenses;

// Other Expenses = Total Expenses - Inventory Expenses (to avoid double counting)
$other_expenses = $total_expenses - $inventory_expenses;

// Calculate net profit: Revenue - Total Costs - Other Expenses
$net_profit = $sales_summary['revenue'] - $total_costs - $other_expenses;

// Low inventory alerts
$low_inventory_where = ($user_role === 'admin') 
	? "WHERE quantity <= reorder_level"
	: "WHERE created_by = $user_id AND quantity <= reorder_level";
$low_inventory = mysqli_query($conn, "SELECT COUNT(*) AS c FROM inventory $low_inventory_where");
$low_inventory_count = 0;
if ($low_inventory) { $r = mysqli_fetch_assoc($low_inventory); $low_inventory_count = intval($r['c']); }

// Total animals (livestock count)
$total_animals = $total_livestock;

// Get data for charts
// Expenses vs Profit (last 6 months)
$expenses_profit_data = [];
$expenses_q = mysqli_query($conn, "
	SELECT DATE_FORMAT(expense_date, '%Y-%m') AS ym, SUM(amount) AS total_expenses
	FROM expenses " . ($user_role !== 'admin' ? "WHERE created_by=$user_id" : '') . "
	GROUP BY ym ORDER BY ym DESC LIMIT 6
");
if ($expenses_q) {
	while ($e = mysqli_fetch_assoc($expenses_q)) {
		$expenses_profit_data[$e['ym']] = floatval($e['total_expenses']);
	}
}

// Crop Yield data (top crops by yield)
$crop_yield_data = [];
$crop_yield_q = mysqli_query($conn, "
	SELECT crop_name, (yield_kg/area_hectares) AS yield_per_ha
	FROM crops 
	WHERE created_by=$user_id AND yield_kg > 0 AND area_hectares > 0 
	ORDER BY yield_per_ha DESC LIMIT 6
");
if ($crop_yield_q) {
	while ($c = mysqli_fetch_assoc($crop_yield_q)) {
		$crop_yield_data[] = ['name' => $c['crop_name'], 'yield' => floatval($c['yield_per_ha'])];
	}
}

// Livestock Growth (if we have weight tracking - placeholder for now)
$livestock_growth_data = [];
$livestock_q = mysqli_query($conn, "
	SELECT livestock_type, COUNT(*) AS count
	FROM livestock 
	WHERE created_by=$user_id 
	GROUP BY livestock_type 
	ORDER BY count DESC LIMIT 5
");
if ($livestock_q) {
	while ($l = mysqli_fetch_assoc($livestock_q)) {
		$livestock_growth_data[] = ['type' => $l['livestock_type'], 'count' => intval($l['count'])];
	}
}

// Monthly Production (crops + livestock added per month)
$monthly_production = [];
$prod_q = mysqli_query($conn, "
	SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS items_count
	FROM (
		SELECT created_at FROM crops " . ($user_role !== 'admin' ? "WHERE created_by=$user_id" : '') . "
		UNION ALL
		SELECT created_at FROM livestock " . ($user_role !== 'admin' ? "WHERE created_by=$user_id" : '') . "
	) AS combined
	GROUP BY ym ORDER BY ym DESC LIMIT 6
");
if ($prod_q) {
	while ($p = mysqli_fetch_assoc($prod_q)) {
		$monthly_production[$p['ym']] = intval($p['items_count']);
	}
}

// ENHANCED ANALYTICS: ROI, Inventory Value, Cost Analysis
// Calculate ROI (Return on Investment)
// Total Investment = Total Costs (sales + inventory) + Other Expenses
$total_investment = $total_costs + $other_expenses;
$roi_percentage = ($total_investment > 0) ? (($net_profit / $total_investment) * 100) : 0;

// Inventory Value (total value of all inventory items)
$inventory_value_q = mysqli_query($conn, "
	SELECT SUM(quantity * COALESCE(cost_per_unit, 0)) AS total_value, COUNT(*) AS item_count
	FROM inventory " . ($user_role !== 'admin' ? "WHERE created_by=$user_id" : '') . "
");
$inventory_value = 0;
$inventory_item_count = 0;
if ($inventory_value_q && ($iv_row = mysqli_fetch_assoc($inventory_value_q))) {
	$inventory_value = floatval($iv_row['total_value'] ?? 0);
	$inventory_item_count = intval($iv_row['item_count'] ?? 0);
}

// Cost per Unit Analysis (for crops)
$cost_per_unit_data = [];
$cost_analysis_q = mysqli_query($conn, "
	SELECT c.crop_name, c.total_cost, c.yield_kg, 
		(c.total_cost / NULLIF(c.yield_kg, 0)) AS cost_per_kg
	FROM crops c
	WHERE c.created_by=$user_id AND c.total_cost > 0 AND c.yield_kg > 0
	ORDER BY cost_per_kg DESC LIMIT 5
");
if ($cost_analysis_q) {
	while ($ca = mysqli_fetch_assoc($cost_analysis_q)) {
		$cost_per_unit_data[] = [
			'name' => $ca['crop_name'],
			'cost_per_kg' => floatval($ca['cost_per_kg'] ?? 0),
			'total_cost' => floatval($ca['total_cost'] ?? 0),
			'yield' => floatval($ca['yield_kg'] ?? 0)
		];
	}
}

// Expense Category Breakdown
$expense_categories = [];
$exp_cat_q = mysqli_query($conn, "
	SELECT category, SUM(amount) AS total
	FROM expenses " . ($user_role !== 'admin' ? "WHERE created_by=$user_id" : '') . "
	GROUP BY category
	ORDER BY total DESC
");
if ($exp_cat_q) {
	while ($ec = mysqli_fetch_assoc($exp_cat_q)) {
		$expense_categories[] = [
			'category' => $ec['category'],
			'total' => floatval($ec['total'] ?? 0)
		];
	}
}

// Inventory Value by Category
$inventory_by_category = [];
$inv_cat_q = mysqli_query($conn, "
	SELECT category, 
		SUM(quantity * COALESCE(cost_per_unit, 0)) AS category_value,
		SUM(quantity) AS total_quantity
	FROM inventory " . ($user_role !== 'admin' ? "WHERE created_by=$user_id" : '') . "
	GROUP BY category
	ORDER BY category_value DESC
");
if ($inv_cat_q) {
	while ($ic = mysqli_fetch_assoc($inv_cat_q)) {
		$inventory_by_category[] = [
			'category' => $ic['category'],
			'value' => floatval($ic['category_value'] ?? 0),
			'quantity' => floatval($ic['total_quantity'] ?? 0)
		];
	}
}
?>
<style>
.account-switch-card {
	background: linear-gradient(135deg, #eef6ff, #ffffff);
	border: 1px solid rgba(13, 110, 253, 0.18);
	border-radius: 1rem;
}
.account-switch-card .card-body {
	padding: 1.75rem;
}
.account-select-group .input-group-text {
	border: none;
	background: #fff;
	color: #0d6efd;
	font-size: 1.5rem;
}
.account-select {
	border: none;
	font-weight: 600;
	padding: 0.9rem 1.2rem;
	border-radius: 0.85rem;
	box-shadow: 0 12px 30px rgba(13, 110, 253, 0.15);
	transition: all 0.2s ease;
}
.account-select:focus {
	box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.2);
}
.account-hint {
	font-size: 0.85rem;
	color: #0d6efd;
	font-weight: 500;
}
.viewing-pill {
	background: #fff;
	border-radius: 1rem;
	padding: 1.25rem 1.5rem;
	box-shadow: 0 18px 40px rgba(15, 55, 95, 0.12);
	display: flex;
	justify-content: space-between;
	align-items: center;
	gap: 1.25rem;
}
.viewing-pill.neutral {
	background: rgba(255, 255, 255, 0.75);
	border: 1px dashed rgba(13, 110, 253, 0.35);
}
.btn-view-all {
	border-radius: 999px;
	padding: 0.6rem 1.5rem;
	font-weight: 600;
	background: #0d6efd;
	color: #fff;
	box-shadow: 0 12px 24px rgba(13, 110, 253, 0.25);
	border: none;
	transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.btn-view-all:hover {
	color: #fff;
	transform: translateY(-2px);
	box-shadow: 0 16px 28px rgba(13, 110, 253, 0.35);
}
@media (max-width: 767px) {
	.account-switch-card .card-body {
		padding: 1.25rem;
	}
	.viewing-pill {
		flex-direction: column;
		align-items: flex-start;
	}
}
</style>
<div class="d-flex justify-content-between align-items-center mb-3">
	<div class="d-flex justify-content-between align-items-center flex-wrap">
		<div>
			<h4 class="mb-1">
				<i class="bi bi-flower1 me-2"></i>
				<?php echo $user_role === 'admin' ? 'Admin Dashboard' : 'Farmer Dashboard'; ?>
			</h4>
			<p class="text-muted mb-0 small">
				<i class="bi bi-sunrise me-1"></i>
				Welcome back, <?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Farmer'); ?>! 
				<?php if ($user_role === 'admin'): ?>
					<?php if ($viewing_user): ?>
						<span class="badge bg-primary">ADMIN MODE - Viewing: <?php echo htmlspecialchars($viewing_user['name']); ?></span>
					<?php else: ?>
					<span class="badge bg-danger">ADMIN MODE - Viewing All Data</span>
					<?php endif; ?>
				<?php else: ?>
					<span class="text-success">Farm Management Productivity & Monitoring System</span>
				<?php endif; ?>
			</p>
		</div>
	</div>
	<span class="badge bg-<?php echo $user_role === 'admin' ? 'danger' : 'success'; ?>" style="padding: 0.5rem 1rem; font-size: 0.85rem; font-weight: 600;">
		<i class="bi bi-<?php echo $user_role === 'admin' ? 'shield-check' : 'person-badge'; ?> me-1"></i>
		<?php echo ucfirst($user_role); ?>
	</span>
</div>

<?php 
// Enhanced admin dashboard
if ($user_role === 'admin'): 
	$current_user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id, name, email, role FROM users WHERE id=$user_id"));
	
	// User account selection for viewing individual user data
	$selected_user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
	$viewing_user = null;
	if ($selected_user_id > 0) {
		$viewing_user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id, name, email, role FROM users WHERE id=$selected_user_id AND role='user'"));
		if (!$viewing_user) {
			$selected_user_id = 0;
		}
	}
	
	// Get all users for dropdown
	$all_users = mysqli_query($conn, "SELECT id, name, email FROM users WHERE role='user' ORDER BY name");
	
	// Get admin-specific statistics - Use last_login column (more accurate)
	$active_users_30d = mysqli_fetch_assoc(mysqli_query($conn, "
		SELECT COUNT(*) AS c FROM users 
		WHERE last_login IS NOT NULL 
		AND last_login >= DATE_SUB(NOW(), INTERVAL 30 DAY)
		AND role = 'user'
	"))['c'] ?? 0;
	
	$recent_registrations = mysqli_query($conn, "
		SELECT name, email, created_at FROM users 
		WHERE role='user' 
		ORDER BY created_at DESC LIMIT 5
	");
	
	// System alerts disabled for admin view (request: remove alerts panel for admin)
	$system_alerts = [];
	
	// If viewing specific user, filter by that user, otherwise show all
	$user_filter = $selected_user_id > 0 ? "AND created_by = $selected_user_id" : "";
	
	$total_sales_today = mysqli_fetch_assoc(mysqli_query($conn, "
		SELECT COUNT(*) AS c FROM sales WHERE DATE(date_sold) = CURDATE() $user_filter
	"))['c'] ?? 0;
	
	$total_expenses_today = mysqli_fetch_assoc(mysqli_query($conn, "
		SELECT SUM(amount) AS total FROM expenses WHERE DATE(expense_date) = CURDATE() $user_filter
	"))['total'] ?? 0;
	
	// Unread notifications (system-wide count for KPI)
	$unread_notifications = mysqli_fetch_assoc(mysqli_query($conn, "
		SELECT COUNT(*) AS c FROM notifications WHERE is_read = 0
	"))['c'] ?? 0;
?>
<div class="alert alert-info mb-3">
	<i class="bi bi-shield-check me-2"></i>
	<strong>Admin Dashboard:</strong> System-wide overview of all farmers and activities
</div>

<!-- User Account Selection -->
<div class="card account-switch-card mb-4 shadow-sm">
	<div class="card-body">
		<div class="row g-4 align-items-center">
			<div class="col-lg-5">
				<label class="form-label text-uppercase text-muted fw-bold small mb-2"><i class="bi bi-person-circle me-2"></i>View Account</label>
				<div class="input-group account-select-group">
					<span class="input-group-text"><i class="bi bi-people"></i></span>
					<select class="form-select form-select-lg account-select" id="userAccountSelect" onchange="viewUserAccount()">
						<option value="0" <?php echo $selected_user_id == 0 ? 'selected' : ''; ?>>All Users (System-wide)</option>
						<?php if ($all_users && mysqli_num_rows($all_users) > 0): 
							mysqli_data_seek($all_users, 0);
							while($u = mysqli_fetch_assoc($all_users)): 
						?>
						<option value="<?php echo $u['id']; ?>" <?php echo $selected_user_id == $u['id'] ? 'selected' : ''; ?>>
							<?php echo htmlspecialchars($u['name']); ?> (<?php echo htmlspecialchars($u['email']); ?>)
						</option>
						<?php 
							endwhile;
						endif; 
						?>
					</select>
				</div>
				<div class="account-hint mt-2">
					<i class="bi bi-info-circle me-1"></i>Preview dashboard metrics for any farmer account.
				</div>
			</div>
			<div class="col-lg-7">
				<?php if ($viewing_user): ?>
				<div class="viewing-pill">
					<div>
						<span class="text-muted text-uppercase small">Currently Viewing</span>
						<h5 class="mb-0"><?php echo htmlspecialchars($viewing_user['name']); ?></h5>
						<small class="text-muted"><?php echo htmlspecialchars($viewing_user['email']); ?></small>
					</div>
					<a href="dashboard.php" class="btn btn-view-all">
						<i class="bi bi-x-circle me-1"></i>View All
					</a>
				</div>
				<?php else: ?>
				<div class="viewing-pill neutral">
					<div>
						<span class="text-muted text-uppercase small">Mode</span>
						<h5 class="mb-0">System-wide Overview</h5>
						<small class="text-muted"><i class="bi bi-globe me-1"></i>Showing combined data from all users</small>
					</div>
				</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
</div>

<!-- Admin Quick Access Cards -->
<div class="row g-3 mb-4">
	<div class="col-md-3">
		<a href="manage_users.php" class="text-decoration-none">
			<div class="card shadow-sm border-primary h-100">
				<div class="card-body text-center">
					<i class="bi bi-people text-primary" style="font-size: 2.5rem;"></i>
					<h6 class="mt-2 mb-0">Manage Users</h6>
					<small class="text-muted">User Management</small>
				</div>
			</div>
		</a>
	</div>
	<div class="col-md-3">
		<a href="admin_reports.php" class="text-decoration-none">
			<div class="card shadow-sm border-success h-100">
				<div class="card-body text-center">
					<i class="bi bi-graph-up text-success" style="font-size: 2.5rem;"></i>
					<h6 class="mt-2 mb-0">System Reports</h6>
					<small class="text-muted">View Reports</small>
				</div>
			</div>
		</a>
	</div>
	<div class="col-md-3">
		<a href="admin_analytics.php" class="text-decoration-none">
			<div class="card shadow-sm border-warning h-100">
				<div class="card-body text-center">
					<i class="bi bi-pie-chart text-warning" style="font-size: 2.5rem;"></i>
					<h6 class="mt-2 mb-0">Analytics</h6>
					<small class="text-muted">View Analytics</small>
				</div>
			</div>
		</a>
	</div>
	<div class="col-md-3">
		<a href="admin_data_view.php" class="text-decoration-none">
			<div class="card shadow-sm border-info h-100">
				<div class="card-body text-center">
					<i class="bi bi-database text-info" style="font-size: 2.5rem;"></i>
					<h6 class="mt-2 mb-0">View All Data</h6>
					<small class="text-muted">Complete Data View</small>
				</div>
			</div>
		</a>
	</div>
	<div class="col-md-3">
		<a href="audit_trail.php" class="text-decoration-none">
			<div class="card shadow-sm border-danger h-100">
				<div class="card-body text-center">
					<i class="bi bi-clock-history text-danger" style="font-size: 2.5rem;"></i>
					<h6 class="mt-2 mb-0">Audit Trail</h6>
					<small class="text-muted">System Logs</small>
				</div>
			</div>
		</a>
	</div>
</div>

<!-- Admin System Statistics -->
<div class="row g-3 mb-4">
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm border-start border-primary border-4" style="cursor: pointer;" onclick="viewActiveUsersModal()" title="Click to view details">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-person-check me-1"></i>Active Users (30d)</h6>
				<h3 class="mb-0 text-primary"><?php echo $active_users_30d; ?></h3>
				<small class="text-muted">Users logged in last 30 days <i class="bi bi-arrow-right-circle ms-1"></i></small>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm border-start border-success border-4" style="cursor: pointer;" onclick="viewSalesTodayModal()" title="Click to view details">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-cart-check me-1"></i>Sales Today</h6>
				<h3 class="mb-0 text-success"><?php echo $total_sales_today; ?></h3>
				<small class="text-muted">Transactions today <i class="bi bi-arrow-right-circle ms-1"></i></small>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm border-start border-warning border-4" style="cursor: pointer;" onclick="viewExpensesTodayModal()" title="Click to view details">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-cash-stack me-1"></i>Expenses Today</h6>
				<h3 class="mb-0 text-warning">₱ <?php echo number_format($total_expenses_today, 2); ?></h3>
				<small class="text-muted">Total expenses today <i class="bi bi-arrow-right-circle ms-1"></i></small>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm border-start border-info border-4">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-bell me-1"></i>Unread Notifications</h6>
				<h3 class="mb-0 text-info"><?php echo $unread_notifications; ?></h3>
				<small class="text-muted">System-wide notifications</small>
			</div>
		</div>
	</div>
</div>

<!-- Selected User Account Details -->
<?php if ($viewing_user): 
	// Get selected user's statistics
	$user_crops = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM crops WHERE created_by = $selected_user_id"))['c'] ?? 0;
	$user_livestock = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM livestock WHERE created_by = $selected_user_id"))['c'] ?? 0;
	$user_sales_total = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COALESCE(SUM(quantity * price_per_unit), 0) AS total FROM sales WHERE created_by = $selected_user_id"))['total'] ?? 0;
	$user_expenses_total = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COALESCE(SUM(amount), 0) AS total FROM expenses WHERE created_by = $selected_user_id"))['total'] ?? 0;
	$user_inventory = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM inventory WHERE created_by = $selected_user_id"))['c'] ?? 0;
?>
<div class="card shadow-sm mb-4 border-success">
	<div class="card-header bg-success text-white">
		<h5 class="mb-0">
			<i class="bi bi-person-badge me-2"></i>Account Details: <?php echo htmlspecialchars($viewing_user['name']); ?>
		</h5>
	</div>
	<div class="card-body">
		<div class="row g-3 mb-3">
			<div class="col-md-3">
				<div class="card border-info">
					<div class="card-body text-center">
						<h3 class="text-info mb-0"><?php echo $user_crops; ?></h3>
						<small class="text-muted">Crops</small>
					</div>
				</div>
			</div>
			<div class="col-md-3">
				<div class="card border-primary">
					<div class="card-body text-center">
						<h3 class="text-primary mb-0"><?php echo $user_livestock; ?></h3>
						<small class="text-muted">Livestock</small>
					</div>
				</div>
			</div>
			<div class="col-md-3">
				<div class="card border-success">
					<div class="card-body text-center">
						<h3 class="text-success mb-0">₱ <?php echo number_format($user_sales_total, 2); ?></h3>
						<small class="text-muted">Total Sales</small>
					</div>
				</div>
			</div>
			<div class="col-md-3">
				<div class="card border-warning">
					<div class="card-body text-center">
						<h3 class="text-warning mb-0">₱ <?php echo number_format($user_expenses_total, 2); ?></h3>
						<small class="text-muted">Total Expenses</small>
					</div>
				</div>
			</div>
		</div>
		<div class="row">
			<div class="col-md-12">
				<div class="d-flex gap-2 flex-wrap">
					<a href="crops.php?user_id=<?php echo $selected_user_id; ?>" class="btn btn-outline-info">
						<i class="bi bi-flower1 me-1"></i>View Crops (<?php echo $user_crops; ?>)
					</a>
					<a href="livestock.php?user_id=<?php echo $selected_user_id; ?>" class="btn btn-outline-primary">
						<i class="bi bi-piggy-bank me-1"></i>View Livestock (<?php echo $user_livestock; ?>)
					</a>
					<a href="sales.php?user_id=<?php echo $selected_user_id; ?>" class="btn btn-outline-success">
						<i class="bi bi-cart-check me-1"></i>View Sales
					</a>
					<a href="expenses.php?user_id=<?php echo $selected_user_id; ?>" class="btn btn-outline-warning">
						<i class="bi bi-cash-stack me-1"></i>View Expenses
					</a>
					<a href="inventory.php?user_id=<?php echo $selected_user_id; ?>" class="btn btn-outline-secondary">
						<i class="bi bi-archive me-1"></i>View Inventory (<?php echo $user_inventory; ?>)
					</a>
				</div>
			</div>
		</div>
	</div>
</div>
<?php endif; ?>

<!-- System Alerts -->
<!-- System Alerts removed for admin view -->

<!-- Recent User Registrations -->
<div class="row mb-4">
	<div class="col-md-6">
		<div class="card shadow-sm">
			<div class="card-header bg-white">
				<h6 class="mb-0"><i class="bi bi-person-plus me-2"></i>Recent User Registrations</h6>
			</div>
			<div class="card-body">
				<?php if ($recent_registrations && mysqli_num_rows($recent_registrations) > 0): ?>
				<ul class="list-group list-group-flush">
					<?php 
					mysqli_data_seek($recent_registrations, 0);
					while($reg = mysqli_fetch_assoc($recent_registrations)): 
					?>
					<li class="list-group-item d-flex justify-content-between align-items-center">
						<div>
							<strong><?php echo htmlspecialchars($reg['name']); ?></strong><br>
							<small class="text-muted"><?php echo htmlspecialchars($reg['email']); ?></small>
						</div>
						<small class="text-muted"><?php echo date('M d, Y', strtotime($reg['created_at'])); ?></small>
					</li>
					<?php endwhile; ?>
				</ul>
				<?php else: ?>
				<p class="text-muted mb-0">No recent registrations</p>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<div class="col-md-6">
		<div class="card shadow-sm">
			<div class="card-header bg-white">
				<h6 class="mb-0"><i class="bi bi-speedometer2 me-2"></i>System Health</h6>
			</div>
			<div class="card-body">
				<div class="mb-3">
					<div class="d-flex justify-content-between mb-1">
						<span>Database Status</span>
						<span class="badge bg-success">Healthy</span>
					</div>
					<div class="progress" style="height: 8px;">
						<div class="progress-bar bg-success" style="width: 100%"></div>
					</div>
				</div>
				<div class="mb-3">
					<div class="d-flex justify-content-between mb-1">
						<span>System Performance</span>
						<span class="badge bg-success">Optimal</span>
					</div>
					<div class="progress" style="height: 8px;">
						<div class="progress-bar bg-success" style="width: 95%"></div>
					</div>
				</div>
				<div class="mb-0">
					<div class="d-flex justify-content-between mb-1">
						<span>User Activity</span>
						<span class="badge bg-<?php echo $active_users_30d > 0 ? 'success' : 'warning'; ?>">
							<?php echo $active_users_30d > 0 ? 'Active' : 'Low'; ?>
						</span>
					</div>
					<div class="progress" style="height: 8px;">
						<div class="progress-bar bg-<?php echo $active_users_30d > 0 ? 'success' : 'warning'; ?>" 
							style="width: <?php echo min(100, ($active_users_30d / max(1, $total_farmers)) * 100); ?>%"></div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
<?php endif; ?>

<div class="row g-3">
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-flower1 me-1"></i>Crops</h6>
				<h3 class="mb-0"><?php echo $total_crops; ?></h3>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-piggy-bank me-1"></i>Livestock</h6>
				<h3 class="mb-0"><?php echo $total_livestock; ?></h3>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-archive me-1"></i>Inventory</h6>
				<h3 class="mb-0"><?php echo $total_inventory_items; ?></h3>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-cash-coin me-1"></i>Revenue</h6>
				<h3 class="mb-0">₱ <?php echo number_format($sales_summary['revenue'], 2); ?></h3>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-<?php echo $net_profit >= 0 ? 'arrow-up-circle' : 'arrow-down-circle'; ?> me-1"></i>Net Profit</h6>
				<h3 class="mb-0 text-<?php echo $net_profit >= 0 ? 'success' : 'danger'; ?>">₱ <?php echo number_format($net_profit, 2); ?></h3>
			</div>
		</div>
	</div>
	<?php if ($user_role === 'admin'): 
		// Additional admin stats
		$total_admins = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM users WHERE role='admin'"))['c'] ?? 0;
		$total_sales_transactions = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM sales"))['c'] ?? 0;
	?>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-people me-1"></i>Total Farmers</h6>
				<h3 class="mb-0"><?php echo $total_farmers; ?></h3>
				<small class="text-muted"><?php echo $total_admins; ?> admin(s)</small>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-receipt me-1"></i>Total Transactions</h6>
				<h3 class="mb-0"><?php echo $total_sales_transactions; ?></h3>
				<small class="text-muted">All sales records</small>
			</div>
		</div>
	</div>
	<?php endif; ?>
	<?php if ($avg_yield > 0 && $user_role !== 'admin'): ?>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-graph-up me-1"></i>Avg Yield/ha</h6>
				<h3 class="mb-0"><?php echo number_format($avg_yield, 2); ?> kg</h3>
			</div>
		</div>
	</div>
	<?php endif; ?>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm card-animate">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-piggy-bank me-1"></i>Total Animals</h6>
				<h3 class="mb-0"><?php echo $total_animals; ?></h3>
			</div>
		</div>
	</div>
	<?php if ($low_inventory_count > 0): ?>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm card-alert">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-exclamation-triangle me-1"></i>Low Inventory</h6>
				<h3 class="mb-0 text-danger"><?php echo $low_inventory_count; ?> items</h3>
				<small class="text-muted">Items need reordering</small>
			</div>
		</div>
	</div>
	<?php endif; ?>
	<?php if ($user_role !== 'admin'): ?>
	<!-- Enhanced Analytics Cards -->
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm border-start border-info border-4">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-graph-up-arrow me-1"></i>ROI</h6>
				<h3 class="mb-0 text-<?php echo $roi_percentage >= 0 ? 'success' : 'danger'; ?>">
					<?php echo number_format($roi_percentage, 1); ?>%
				</h3>
				<small class="text-muted">Return on Investment</small>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm border-start border-warning border-4">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-box-seam me-1"></i>Inventory Value</h6>
				<h3 class="mb-0 text-warning">₱ <?php echo number_format($inventory_value, 2); ?></h3>
				<small class="text-muted"><?php echo $inventory_item_count; ?> items</small>
			</div>
		</div>
	</div>
	<?php endif; ?>
</div>

<div class="row mt-4 g-3">
	<?php if ($user_role !== 'admin'): ?>
	<div class="col-lg-6">
		<div class="card shadow-sm">
			<div class="card-header bg-white">Recent Activities</div>
			<div class="card-body">
				<ul class="list-group list-group-flush">
					<?php if ($recent && mysqli_num_rows($recent) > 0): 
						mysqli_data_seek($recent, 0);
						while($a = mysqli_fetch_assoc($recent)): 
					?>
					<li class="list-group-item d-flex justify-content-between">
						<span><i class="bi bi-<?php echo $a['type']==='crop'?'flower1':'piggy-bank'; ?> me-1"></i><?php echo htmlspecialchars($a['name']); ?> (<?php echo htmlspecialchars($a['type']); ?>)</span>
						<small class="text-muted"><?php echo htmlspecialchars($a['created_at']); ?></small>
					</li>
					<?php endwhile; else: ?>
					<li class="list-group-item text-muted">No recent activities.</li>
					<?php endif; ?>
				</ul>
			</div>
		</div>
	</div>
	<?php endif; ?>
	<div class="col-lg-<?php echo $user_role === 'admin' ? '12' : '6'; ?>">
		<div class="card shadow-sm card-chart">
			<div class="card-header bg-white">
				<h6 class="mb-0"><i class="bi bi-graph-up me-2"></i>Sales & Profit (Last 6 months)</h6>
			</div>
			<div class="card-body">
				<canvas id="salesChart" height="140"></canvas>
			</div>
		</div>
	</div>
	<div class="col-lg-6">
		<div class="card shadow-sm card-chart">
			<div class="card-header bg-white">
				<h6 class="mb-0"><i class="bi bi-cash-stack me-2"></i>Expenses vs Profit</h6>
			</div>
			<div class="card-body">
				<canvas id="expensesProfitChart" height="140"></canvas>
			</div>
		</div>
	</div>
</div>

<?php if ($user_role !== 'admin'): ?>
<div class="row mt-4 g-3">
	<div class="col-lg-6">
		<div class="card shadow-sm card-chart">
			<div class="card-header bg-white">
				<h6 class="mb-0"><i class="bi bi-flower1 me-2"></i>Crop Yield (kg/ha)</h6>
			</div>
			<div class="card-body">
				<canvas id="cropYieldChart" height="140"></canvas>
			</div>
		</div>
	</div>
	<div class="col-lg-6">
		<div class="card shadow-sm card-chart">
			<div class="card-header bg-white">
				<h6 class="mb-0"><i class="bi bi-piggy-bank me-2"></i>Livestock Distribution</h6>
			</div>
			<div class="card-body">
				<canvas id="livestockChart" height="140"></canvas>
			</div>
		</div>
	</div>
</div>
<?php endif; ?>

<div class="row mt-4 g-3">
	<div class="col-lg-12">
		<div class="card shadow-sm card-chart">
			<div class="card-header bg-white">
				<h6 class="mb-0"><i class="bi bi-calendar-month me-2"></i>Monthly Production</h6>
			</div>
			<div class="card-body">
				<canvas id="monthlyProductionChart" height="80"></canvas>
			</div>
		</div>
	</div>
</div>

<!-- Enhanced Analytics Section -->
<?php if ($user_role !== 'admin'): ?>
<div class="row mt-4 g-3">
	<div class="col-lg-6">
		<div class="card shadow-sm card-chart">
			<div class="card-header bg-white">
				<h6 class="mb-0"><i class="bi bi-pie-chart me-2"></i>Expense Categories</h6>
			</div>
			<div class="card-body">
				<canvas id="expenseCategoryChart" height="200"></canvas>
			</div>
		</div>
	</div>
	<div class="col-lg-6">
		<div class="card shadow-sm card-chart">
			<div class="card-header bg-white">
				<h6 class="mb-0"><i class="bi bi-box-seam me-2"></i>Inventory Value by Category</h6>
			</div>
			<div class="card-body">
				<canvas id="inventoryCategoryChart" height="200"></canvas>
			</div>
		</div>
	</div>
</div>

<?php if (count($cost_per_unit_data) > 0): ?>
<div class="row mt-4 g-3">
	<div class="col-lg-12">
		<div class="card shadow-sm card-chart">
			<div class="card-header bg-white">
				<h6 class="mb-0"><i class="bi bi-calculator me-2"></i>Cost per Unit Analysis (Top Crops)</h6>
			</div>
			<div class="card-body">
				<canvas id="costPerUnitChart" height="100"></canvas>
			</div>
		</div>
	</div>
</div>
<?php endif; ?>
<?php endif; ?>

<div class="row mt-4 g-3">
	<div class="col-lg-6">
		<div class="card shadow-sm">
			<div class="card-header bg-white">Financial Summary</div>
			<div class="card-body">
				<table class="table table-sm">
					<tr><td>Total Revenue:</td><td class="text-end"><strong>₱ <?php echo number_format($sales_summary['revenue'], 2); ?></strong></td></tr>
					<tr><td>Total Costs:</td><td class="text-end text-danger"><strong>₱ <?php echo number_format($total_costs, 2); ?></strong></td></tr>
					<tr><td>Total Expenses:</td><td class="text-end text-danger"><strong>₱ <?php echo number_format($total_expenses, 2); ?></strong></td></tr>
					<tr class="table-<?php echo $net_profit >= 0 ? 'success' : 'danger'; ?>"><td><strong>Net Profit:</strong></td><td class="text-end"><strong>₱ <?php echo number_format($net_profit, 2); ?></strong></td></tr>
					<?php if ($user_role !== 'admin'): ?>
					<tr><td>Total Investment:</td><td class="text-end"><strong>₱ <?php echo number_format($total_investment, 2); ?></strong></td></tr>
					<tr class="table-<?php echo $roi_percentage >= 0 ? 'success' : 'danger'; ?>"><td><strong>ROI:</strong></td><td class="text-end"><strong><?php echo number_format($roi_percentage, 2); ?>%</strong></td></tr>
					<tr><td>Inventory Value:</td><td class="text-end"><strong>₱ <?php echo number_format($inventory_value, 2); ?></strong></td></tr>
					<?php endif; ?>
				</table>
			</div>
		</div>
	</div>
	<?php if ($user_role !== 'admin'): ?>
	<div class="col-lg-6">
		<div class="card shadow-sm">
			<div class="card-header bg-white">Top Crops by Yield</div>
			<div class="card-body">
				<?php
				$top_crops = mysqli_query($conn, "SELECT crop_name, yield_kg, area_hectares, (yield_kg/area_hectares) AS yield_per_ha FROM crops WHERE created_by=$user_id AND yield_kg > 0 AND area_hectares > 0 ORDER BY yield_per_ha DESC LIMIT 5");
				if ($top_crops && mysqli_num_rows($top_crops) > 0):
				?>
				<ul class="list-group list-group-flush">
					<?php while($tc = mysqli_fetch_assoc($top_crops)): ?>
					<li class="list-group-item d-flex justify-content-between">
						<span><?php echo htmlspecialchars($tc['crop_name']); ?></span>
						<strong><?php echo number_format($tc['yield_per_ha'], 2); ?> kg/ha</strong>
					</li>
					<?php endwhile; ?>
				</ul>
				<?php else: ?>
				<p class="text-muted mb-0">No yield data available.</p>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php else: ?>
	<div class="col-lg-6">
		<div class="card shadow-sm">
			<div class="card-header bg-white">
				<h6 class="mb-0"><i class="bi bi-info-circle me-2"></i>Admin Note</h6>
			</div>
			<div class="card-body">
				<p class="text-muted mb-0">
					For detailed system-wide analytics and reports, please visit the 
					<a href="admin_reports.php">System Reports</a> and 
					<a href="admin_analytics.php">Analytics Dashboard</a> pages.
				</p>
			</div>
		</div>
	</div>
	<?php endif; ?>
</div>
<?php
// Sales & Profit Chart Data
$labels = []; $revenue_values = []; $profit_values = [];
$q = mysqli_query($conn, "
	SELECT DATE_FORMAT(date_sold, '%Y-%m') AS ym, 
	SUM(quantity*price_per_unit) AS revenue,
	SUM(total_cost) AS costs
	FROM sales " . ($user_role !== 'admin' ? "WHERE created_by=$user_id" : '') . " 
	GROUP BY ym ORDER BY ym DESC LIMIT 6
");
$data = [];
if ($q) { while ($r = mysqli_fetch_assoc($q)) { 
	$revenue = floatval($r['revenue']); 
	$costs = floatval($r['costs'] ?? 0);
	$data[$r['ym']] = ['revenue' => $revenue, 'profit' => $revenue - $costs]; 
} }
krsort($data);
foreach ($data as $k=>$v) { 
	$labels[] = $k; 
	$revenue_values[] = $v['revenue'];
	$profit_values[] = $v['profit'];
}

// Expenses vs Profit Chart Data
$exp_labels = []; $exp_values = []; $profit_exp_values = [];
$exp_profit_merged = [];
foreach ($labels as $ym) {
	$exp_profit_merged[$ym] = [
		'expenses' => $expenses_profit_data[$ym] ?? 0,
		'profit' => isset($data[$ym]) ? $data[$ym]['profit'] : 0
	];
}
krsort($exp_profit_merged);
foreach ($exp_profit_merged as $ym => $vals) {
	$exp_labels[] = $ym;
	$exp_values[] = $vals['expenses'];
	$profit_exp_values[] = $vals['profit'];
}

// Crop Yield Chart Data
$crop_labels = []; $crop_yield_values = [];
foreach ($crop_yield_data as $c) {
	$crop_labels[] = $c['name'];
	$crop_yield_values[] = $c['yield'];
}

// Livestock Chart Data
$livestock_labels = []; $livestock_values = [];
foreach ($livestock_growth_data as $l) {
	$livestock_labels[] = $l['type'];
	$livestock_values[] = $l['count'];
}

// Monthly Production Chart Data
$prod_labels = []; $prod_values = [];
krsort($monthly_production);
foreach ($monthly_production as $ym => $count) {
	$prod_labels[] = $ym;
	$prod_values[] = $count;
}
?>
<script>
document.addEventListener('DOMContentLoaded', () => {
	// Sales & Profit Chart
	const ctx1 = document.getElementById('salesChart');
	if (ctx1) {
		new Chart(ctx1, {
			type: 'line',
			data: { 
				labels: <?php echo json_encode($labels); ?>, 
				datasets: [
					{ label:'Revenue (₱)', data: <?php echo json_encode($revenue_values); ?>, borderColor:'#198754', backgroundColor:'rgba(25,135,84,.15)', tension:.3, fill:true },
					{ label:'Profit (₱)', data: <?php echo json_encode($profit_values); ?>, borderColor:'#0d6efd', backgroundColor:'rgba(13,110,253,.15)', tension:.3, fill:true }
				] 
			},
			options: { responsive:true, maintainAspectRatio:false, scales: { y: { beginAtZero: true } } }
		});
	}

	// Expenses vs Profit Chart
	const ctx2 = document.getElementById('expensesProfitChart');
	if (ctx2) {
		new Chart(ctx2, {
			type: 'bar',
			data: {
				labels: <?php echo json_encode($exp_labels); ?>,
				datasets: [
					{ 
						label:'Expenses (₱)', 
						data: <?php echo json_encode($exp_values); ?>, 
						backgroundColor:'rgba(220,53,69,0.9)', 
						borderColor:'#dc3545', 
						borderWidth:2
					},
					{ 
						label:'Profit (₱)', 
						data: <?php echo json_encode($profit_exp_values); ?>, 
						backgroundColor:'rgba(25,135,84,0.9)', 
						borderColor:'#198754', 
						borderWidth:2
					}
				]
			},
			options: { 
				responsive:true, 
				maintainAspectRatio:false,
				interaction: {
					mode: 'index',
					intersect: false
				},
				scales: { 
					y: { 
						beginAtZero: true,
						ticks: {
							callback: function(value) {
								return '₱' + value.toLocaleString();
							}
						}
					},
					x: {
						stacked: false
					}
				},
				plugins: {
					legend: {
						display: true,
						position: 'top'
					},
					tooltip: {
						callbacks: {
							label: function(context) {
								return context.dataset.label + ': ₱' + context.parsed.y.toLocaleString();
							}
						}
					}
				}
			}
		});
	}

	// Crop Yield Chart (User only)
	<?php if ($user_role !== 'admin'): ?>
	const ctx3 = document.getElementById('cropYieldChart');
	if (ctx3 && <?php echo count($crop_labels); ?> > 0) {
		new Chart(ctx3, {
			type: 'bar',
			data: {
				labels: <?php echo json_encode($crop_labels); ?>,
				datasets: [{
					label:'Yield (kg/ha)',
					data: <?php echo json_encode($crop_yield_values); ?>,
					backgroundColor:['rgba(25,135,84,.7)','rgba(13,110,253,.7)','rgba(255,193,7,.7)','rgba(220,53,69,.7)','rgba(108,117,125,.7)','rgba(0,123,255,.7)'],
					borderColor:['#198754','#0d6efd','#ffc107','#dc3545','#6c757d','#007bff'],
					borderWidth:1
				}]
			},
			options: { responsive:true, maintainAspectRatio:false, scales: { y: { beginAtZero: true } } }
		});
	} else if (ctx3) {
		ctx3.parentElement.innerHTML = '<p class="text-muted text-center p-4">No yield data available yet.</p>';
	}

	// Livestock Distribution Chart (User only)
	const ctx4 = document.getElementById('livestockChart');
	if (ctx4 && <?php echo count($livestock_labels); ?> > 0) {
		new Chart(ctx4, {
			type: 'doughnut',
			data: {
				labels: <?php echo json_encode($livestock_labels); ?>,
				datasets: [{
					data: <?php echo json_encode($livestock_values); ?>,
					backgroundColor:['rgba(25,135,84,.7)','rgba(13,110,253,.7)','rgba(255,193,7,.7)','rgba(220,53,69,.7)','rgba(108,117,125,.7)']
				}]
			},
			options: { responsive:true, maintainAspectRatio:false }
		});
	} else if (ctx4) {
		ctx4.parentElement.innerHTML = '<p class="text-muted text-center p-4">No livestock data available yet.</p>';
	}
	<?php endif; ?>

	// Monthly Production Chart
	const ctx5 = document.getElementById('monthlyProductionChart');
	if (ctx5 && <?php echo count($prod_labels); ?> > 0) {
		new Chart(ctx5, {
			type: 'line',
			data: {
				labels: <?php echo json_encode($prod_labels); ?>,
				datasets: [{
					label:'Items Added',
					data: <?php echo json_encode($prod_values); ?>,
					borderColor:'#198754',
					backgroundColor:'rgba(25,135,84,.15)',
					tension:.4,
					fill:true,
					pointRadius:5,
					pointHoverRadius:7
				}]
			},
			options: { responsive:true, maintainAspectRatio:false, scales: { y: { beginAtZero: true } } }
		});
	} else if (ctx5) {
		ctx5.parentElement.innerHTML = '<p class="text-muted text-center p-4">No production data available yet.</p>';
	}

	<?php if ($user_role !== 'admin'): ?>
	// Expense Category Chart
	const ctx6 = document.getElementById('expenseCategoryChart');
	if (ctx6 && <?php echo count($expense_categories); ?> > 0) {
		const expCatLabels = <?php echo json_encode(array_column($expense_categories, 'category')); ?>;
		const expCatValues = <?php echo json_encode(array_column($expense_categories, 'total')); ?>;
		new Chart(ctx6, {
			type: 'doughnut',
			data: {
				labels: expCatLabels,
				datasets: [{
					data: expCatValues,
					backgroundColor: [
						'rgba(220,53,69,.7)', 'rgba(255,193,7,.7)', 'rgba(13,110,253,.7)',
						'rgba(25,135,84,.7)', 'rgba(108,117,125,.7)', 'rgba(0,123,255,.7)',
						'rgba(23,162,184,.7)'
					],
					borderWidth: 2,
					borderColor: '#fff'
				}]
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				plugins: {
					legend: { position: 'bottom' },
					tooltip: {
						callbacks: {
							label: function(context) {
								return context.label + ': ₱' + context.parsed.toLocaleString();
							}
						}
					}
				}
			}
		});
	} else if (ctx6) {
		ctx6.parentElement.innerHTML = '<p class="text-muted text-center p-4">No expense data available yet.</p>';
	}

	// Inventory Category Chart
	const ctx7 = document.getElementById('inventoryCategoryChart');
	if (ctx7 && <?php echo count($inventory_by_category); ?> > 0) {
		const invCatLabels = <?php echo json_encode(array_column($inventory_by_category, 'category')); ?>;
		const invCatValues = <?php echo json_encode(array_column($inventory_by_category, 'value')); ?>;
		new Chart(ctx7, {
			type: 'bar',
			data: {
				labels: invCatLabels,
				datasets: [{
					label: 'Value (₱)',
					data: invCatValues,
					backgroundColor: 'rgba(255,193,7,0.7)',
					borderColor: '#ffc107',
					borderWidth: 2
				}]
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				scales: {
					y: {
						beginAtZero: true,
						ticks: {
							callback: function(value) {
								return '₱' + value.toLocaleString();
							}
						}
					}
				},
				plugins: {
					legend: { display: false },
					tooltip: {
						callbacks: {
							label: function(context) {
								return 'Value: ₱' + context.parsed.y.toLocaleString();
							}
						}
					}
				}
			}
		});
	} else if (ctx7) {
		ctx7.parentElement.innerHTML = '<p class="text-muted text-center p-4">No inventory data available yet.</p>';
	}

	// Cost per Unit Chart
	const ctx8 = document.getElementById('costPerUnitChart');
	if (ctx8 && <?php echo count($cost_per_unit_data); ?> > 0) {
		const costLabels = <?php echo json_encode(array_column($cost_per_unit_data, 'name')); ?>;
		const costValues = <?php echo json_encode(array_column($cost_per_unit_data, 'cost_per_kg')); ?>;
		new Chart(ctx8, {
			type: 'bar',
			data: {
				labels: costLabels,
				datasets: [{
					label: 'Cost per kg (₱)',
					data: costValues,
					backgroundColor: 'rgba(220,53,69,0.7)',
					borderColor: '#dc3545',
					borderWidth: 2
				}]
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				indexAxis: 'y',
				scales: {
					x: {
						beginAtZero: true,
						ticks: {
							callback: function(value) {
								return '₱' + value.toLocaleString();
							}
						}
					}
				},
				plugins: {
					legend: { display: false },
					tooltip: {
						callbacks: {
							label: function(context) {
								return 'Cost per kg: ₱' + context.parsed.x.toLocaleString();
							}
						}
					}
				}
			}
		});
	} else if (ctx8) {
		ctx8.parentElement.innerHTML = '<p class="text-muted text-center p-4">No cost data available yet.</p>';
	}
	<?php endif; ?>
});

// Functions to view details modals
function viewSalesTodayModal() {
	const modal = new bootstrap.Modal(document.getElementById('salesTodayModal'));
	modal.show();
}

function viewExpensesTodayModal() {
	const modal = new bootstrap.Modal(document.getElementById('expensesTodayModal'));
	modal.show();
}

function viewActiveUsersModal() {
	const modal = new bootstrap.Modal(document.getElementById('activeUsersModal'));
	modal.show();
}

// User account selection
function viewUserAccount() {
	const userId = document.getElementById('userAccountSelect').value;
	if (userId === '0') {
		window.location.href = 'dashboard.php';
	} else {
		window.location.href = 'dashboard.php?user_id=' + userId;
	}
}
</script>

<!-- Sales Today Modal -->
<div class="modal fade" id="salesTodayModal" tabindex="-1">
	<div class="modal-dialog modal-xl">
		<div class="modal-content">
			<div class="modal-header bg-success text-white">
				<h5 class="modal-title">
					<i class="bi bi-cart-check me-2"></i>Sales Today - <?php echo date('M d, Y'); ?>
					<?php if ($viewing_user): ?>
						<small class="d-block mt-1"><?php echo htmlspecialchars($viewing_user['name']); ?></small>
					<?php endif; ?>
				</h5>
				<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
			</div>
			<div class="modal-body">
				<?php
				$sales_modal_filter = $selected_user_id > 0 ? "AND s.created_by = $selected_user_id" : "";
				$sales_today_query = mysqli_query($conn, "
					SELECT s.*, u.name AS farmer_name, c.crop_name AS linked_crop, l.livestock_type AS linked_livestock, i.item_name AS linked_inventory
					FROM sales s
					LEFT JOIN users u ON s.created_by = u.id
					LEFT JOIN crops c ON s.crop_id = c.id
					LEFT JOIN livestock l ON s.livestock_id = l.id
					LEFT JOIN inventory i ON s.inventory_id = i.id
					WHERE DATE(s.date_sold) = CURDATE() $sales_modal_filter
					ORDER BY s.date_sold DESC, s.id DESC
				");
				$sales_today_total = 0;
				?>
				<?php if ($sales_today_query && mysqli_num_rows($sales_today_query) > 0): ?>
				<div class="table-responsive">
					<table class="table table-hover">
						<thead>
							<tr>
								<th>ID</th>
								<th>Product</th>
								<th>Quantity</th>
								<th>Price/Unit</th>
								<th>Total</th>
								<th>Buyer</th>
								<?php if ($user_role === 'admin'): ?><th>Farmer</th><?php endif; ?>
								<th>Time</th>
							</tr>
						</thead>
						<tbody>
							<?php 
							mysqli_data_seek($sales_today_query, 0);
							while($st = mysqli_fetch_assoc($sales_today_query)): 
								$total = floatval($st['quantity']) * floatval($st['price_per_unit']);
								$sales_today_total += $total;
							?>
							<tr>
								<td><?php echo $st['id']; ?></td>
								<td>
									<strong><?php echo htmlspecialchars($st['product_name']); ?></strong>
									<?php if ($st['linked_crop']): ?>
										<br><small class="text-muted">Crop: <?php echo htmlspecialchars($st['linked_crop']); ?></small>
									<?php elseif ($st['linked_livestock']): ?>
										<br><small class="text-muted">Livestock: <?php echo htmlspecialchars($st['linked_livestock']); ?></small>
									<?php elseif ($st['linked_inventory']): ?>
										<br><small class="text-muted">Inventory: <?php echo htmlspecialchars($st['linked_inventory']); ?></small>
									<?php endif; ?>
								</td>
								<td><?php echo $st['quantity']; ?></td>
								<td>₱ <?php echo number_format($st['price_per_unit'], 2); ?></td>
								<td><strong class="text-success">₱ <?php echo number_format($total, 2); ?></strong></td>
								<td><?php echo htmlspecialchars($st['buyer'] ?? '-'); ?></td>
								<?php if ($user_role === 'admin'): ?><td><?php echo htmlspecialchars($st['farmer_name'] ?? '-'); ?></td><?php endif; ?>
								<td><small><?php echo date('h:i A', strtotime($st['created_at'])); ?></small></td>
							</tr>
							<?php endwhile; ?>
						</tbody>
						<tfoot>
							<tr class="table-success">
								<th colspan="<?php echo $user_role === 'admin' ? '4' : '3'; ?>">Total Sales Today</th>
								<th colspan="4" class="text-end">₱ <?php echo number_format($sales_today_total, 2); ?></th>
							</tr>
						</tfoot>
					</table>
				</div>
				<?php else: ?>
				<div class="alert alert-info text-center">
					<i class="bi bi-info-circle me-2"></i>No sales recorded today.
				</div>
				<?php endif; ?>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
				<a href="sales.php<?php echo $selected_user_id > 0 ? '?user_id=' . $selected_user_id : ''; ?>" class="btn btn-success">View All Sales</a>
			</div>
		</div>
	</div>
</div>

<!-- Expenses Today Modal -->
<div class="modal fade" id="expensesTodayModal" tabindex="-1">
	<div class="modal-dialog modal-xl">
		<div class="modal-content">
			<div class="modal-header bg-warning text-dark">
				<h5 class="modal-title">
					<i class="bi bi-cash-stack me-2"></i>Expenses Today - <?php echo date('M d, Y'); ?>
					<?php if ($viewing_user): ?>
						<small class="d-block mt-1"><?php echo htmlspecialchars($viewing_user['name']); ?></small>
					<?php endif; ?>
				</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
			</div>
			<div class="modal-body">
				<?php
				$expenses_modal_filter = $selected_user_id > 0 ? "AND e.created_by = $selected_user_id" : "";
				$expenses_today_query = mysqli_query($conn, "
					SELECT e.*, u.name AS farmer_name, c.crop_name, l.livestock_type, i.item_name AS inventory_item
					FROM expenses e
					LEFT JOIN users u ON e.created_by = u.id
					LEFT JOIN crops c ON e.crop_id = c.id
					LEFT JOIN livestock l ON e.livestock_id = l.id
					LEFT JOIN inventory i ON e.inventory_id = i.id
					WHERE DATE(e.expense_date) = CURDATE() $expenses_modal_filter
					ORDER BY e.expense_date DESC, e.id DESC
				");
				$expenses_today_total = 0;
				?>
				<?php if ($expenses_today_query && mysqli_num_rows($expenses_today_query) > 0): ?>
				<div class="table-responsive">
					<table class="table table-hover">
						<thead>
							<tr>
								<th>ID</th>
								<th>Expense Name</th>
								<th>Category</th>
								<th>Amount</th>
								<th>Linked To</th>
								<?php if ($user_role === 'admin'): ?><th>Farmer</th><?php endif; ?>
								<th>Time</th>
							</tr>
						</thead>
						<tbody>
							<?php 
							mysqli_data_seek($expenses_today_query, 0);
							while($et = mysqli_fetch_assoc($expenses_today_query)): 
								$expenses_today_total += floatval($et['amount']);
								$linked_to = [];
								if ($et['crop_name']) $linked_to[] = 'Crop: ' . htmlspecialchars($et['crop_name']);
								if ($et['livestock_type']) $linked_to[] = 'Livestock: ' . htmlspecialchars($et['livestock_type']);
								if ($et['inventory_item']) $linked_to[] = 'Inventory: ' . htmlspecialchars($et['inventory_item']);
							?>
							<tr>
								<td><?php echo $et['id']; ?></td>
								<td><strong><?php echo htmlspecialchars($et['expense_name']); ?></strong></td>
								<td><span class="badge bg-secondary"><?php echo ucfirst($et['category']); ?></span></td>
								<td><strong class="text-danger">₱ <?php echo number_format($et['amount'], 2); ?></strong></td>
								<td><?php echo !empty($linked_to) ? implode(', ', $linked_to) : '-'; ?></td>
								<?php if ($user_role === 'admin'): ?><td><?php echo htmlspecialchars($et['farmer_name'] ?? '-'); ?></td><?php endif; ?>
								<td><small><?php echo date('h:i A', strtotime($et['created_at'])); ?></small></td>
							</tr>
							<?php endwhile; ?>
						</tbody>
						<tfoot>
							<tr class="table-warning">
								<th colspan="<?php echo $user_role === 'admin' ? '3' : '2'; ?>">Total Expenses Today</th>
								<th colspan="4" class="text-end">₱ <?php echo number_format($expenses_today_total, 2); ?></th>
							</tr>
						</tfoot>
					</table>
				</div>
				<?php else: ?>
				<div class="alert alert-info text-center">
					<i class="bi bi-info-circle me-2"></i>No expenses recorded today.
				</div>
				<?php endif; ?>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
				<a href="expenses.php<?php echo $selected_user_id > 0 ? '?user_id=' . $selected_user_id : ''; ?>" class="btn btn-warning">View All Expenses</a>
			</div>
		</div>
	</div>
</div>

<!-- Active Users Modal -->
<div class="modal fade" id="activeUsersModal" tabindex="-1">
	<div class="modal-dialog modal-xl">
		<div class="modal-content">
			<div class="modal-header bg-primary text-white">
				<h5 class="modal-title"><i class="bi bi-person-check me-2"></i>Active Users (Last 30 Days)</h5>
				<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
			</div>
			<div class="modal-body">
				<?php
				$active_users_query = mysqli_query($conn, "
					SELECT 
						u.id, u.name, u.email, u.role, u.last_login, u.created_at,
						(SELECT COUNT(*) FROM crops WHERE created_by = u.id) as crop_count,
						(SELECT COUNT(*) FROM livestock WHERE created_by = u.id) as livestock_count,
						(SELECT COALESCE(SUM(quantity * price_per_unit), 0) FROM sales WHERE created_by = u.id) as total_sales
					FROM users u
					WHERE u.last_login IS NOT NULL 
					AND u.last_login >= DATE_SUB(NOW(), INTERVAL 30 DAY)
					AND u.role = 'user'
					ORDER BY u.last_login DESC
				");
				?>
				<?php if ($active_users_query && mysqli_num_rows($active_users_query) > 0): ?>
				<div class="table-responsive">
					<table class="table table-hover">
						<thead>
							<tr>
								<th>ID</th>
								<th>Name</th>
								<th>Email</th>
								<th>Last Login</th>
								<th>Statistics</th>
								<th>Actions</th>
							</tr>
						</thead>
						<tbody>
							<?php 
							mysqli_data_seek($active_users_query, 0);
							while($au = mysqli_fetch_assoc($active_users_query)): 
								$days_ago = floor((time() - strtotime($au['last_login'])) / 86400);
							?>
							<tr>
								<td><?php echo $au['id']; ?></td>
								<td><strong><?php echo htmlspecialchars($au['name']); ?></strong></td>
								<td><?php echo htmlspecialchars($au['email']); ?></td>
								<td>
									<?php echo date('M d, Y h:i A', strtotime($au['last_login'])); ?>
									<br><small class="text-muted">
										<?php 
										if ($days_ago == 0) echo 'Today';
										elseif ($days_ago == 1) echo 'Yesterday';
										else echo $days_ago . ' days ago';
										?>
									</small>
								</td>
								<td>
									<div class="d-flex gap-2 flex-wrap">
										<span class="badge bg-info"><?php echo $au['crop_count']; ?> Crops</span>
										<span class="badge bg-primary"><?php echo $au['livestock_count']; ?> Livestock</span>
										<span class="badge bg-success">₱<?php echo number_format($au['total_sales'], 0); ?></span>
									</div>
								</td>
								<td>
									<a href="manage_users.php" class="btn btn-sm btn-outline-primary">View Details</a>
								</td>
							</tr>
							<?php endwhile; ?>
						</tbody>
					</table>
				</div>
				<?php else: ?>
				<div class="alert alert-info text-center">
					<i class="bi bi-info-circle me-2"></i>No active users in the last 30 days.
				</div>
				<?php endif; ?>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
				<a href="manage_users.php" class="btn btn-primary">Manage All Users</a>
			</div>
		</div>
	</div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>


