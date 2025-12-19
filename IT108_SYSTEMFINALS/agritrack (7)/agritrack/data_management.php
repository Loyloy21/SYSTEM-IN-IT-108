<?php
include __DIR__ . '/includes/header.php';

$user_role = $_SESSION['user_role'] ?? 'user';
if ($user_role !== 'admin') {
	header('Location: dashboard.php');
	exit;
}

$action = $_GET['action'] ?? '';

// Export to Excel
if ($action === 'export_excel') {
	$table = $_GET['table'] ?? 'all';
	
	header('Content-Type: application/vnd.ms-excel');
	header('Content-Disposition: attachment; filename="agritrack_export_' . date('Y-m-d') . '.xls"');
	
	echo "<table border='1'>";
	
	if ($table === 'all' || $table === 'crops') {
		echo "<tr><th colspan='10'><strong>CROPS</strong></th></tr>";
		echo "<tr><th>ID</th><th>Crop Name</th><th>Variety</th><th>Planting Date</th><th>Harvest Date</th><th>Area (ha)</th><th>Yield (kg)</th><th>Status</th><th>Farmer</th><th>Created</th></tr>";
		$q = mysqli_query($conn, "SELECT c.*, u.name AS farmer_name FROM crops c LEFT JOIN users u ON c.created_by = u.id ORDER BY c.id");
		while($r = mysqli_fetch_assoc($q)) {
			echo "<tr>";
			echo "<td>" . htmlspecialchars($r['id']) . "</td>";
			echo "<td>" . htmlspecialchars($r['crop_name']) . "</td>";
			echo "<td>" . htmlspecialchars($r['variety'] ?? '') . "</td>";
			echo "<td>" . htmlspecialchars($r['planting_date']) . "</td>";
			echo "<td>" . htmlspecialchars($r['harvest_date'] ?? '') . "</td>";
			echo "<td>" . htmlspecialchars($r['area_hectares'] ?? '0') . "</td>";
			echo "<td>" . htmlspecialchars($r['yield_kg'] ?? '0') . "</td>";
			echo "<td>" . htmlspecialchars($r['status']) . "</td>";
			echo "<td>" . htmlspecialchars($r['farmer_name'] ?? '') . "</td>";
			echo "<td>" . htmlspecialchars($r['created_at']) . "</td>";
			echo "</tr>";
		}
		echo "<tr><td colspan='10'></td></tr>";
	}
	
	if ($table === 'all' || $table === 'sales') {
		echo "<tr><th colspan='11'><strong>SALES</strong></th></tr>";
		echo "<tr><th>ID</th><th>Product</th><th>Date</th><th>Quantity</th><th>Price/Unit</th><th>Total</th><th>Cost</th><th>Profit</th><th>Buyer</th><th>Farmer</th><th>Created</th></tr>";
		$q = mysqli_query($conn, "SELECT s.*, u.name AS farmer_name FROM sales s LEFT JOIN users u ON s.created_by = u.id ORDER BY s.id");
		while($r = mysqli_fetch_assoc($q)) {
			$total = floatval($r['quantity']) * floatval($r['price_per_unit']);
			$cost = floatval($r['total_cost'] ?? 0);
			$profit = $total - $cost;
			echo "<tr>";
			echo "<td>" . htmlspecialchars($r['id']) . "</td>";
			echo "<td>" . htmlspecialchars($r['product_name']) . "</td>";
			echo "<td>" . htmlspecialchars($r['date_sold']) . "</td>";
			echo "<td>" . htmlspecialchars($r['quantity']) . "</td>";
			echo "<td>" . number_format($r['price_per_unit'], 2) . "</td>";
			echo "<td>" . number_format($total, 2) . "</td>";
			echo "<td>" . number_format($cost, 2) . "</td>";
			echo "<td>" . number_format($profit, 2) . "</td>";
			echo "<td>" . htmlspecialchars($r['buyer'] ?? '') . "</td>";
			echo "<td>" . htmlspecialchars($r['farmer_name'] ?? '') . "</td>";
			echo "<td>" . htmlspecialchars($r['created_at']) . "</td>";
			echo "</tr>";
		}
		echo "<tr><td colspan='11'></td></tr>";
	}
	
	if ($table === 'all' || $table === 'expenses') {
		echo "<tr><th colspan='7'><strong>EXPENSES</strong></th></tr>";
		echo "<tr><th>ID</th><th>Expense Name</th><th>Category</th><th>Amount</th><th>Date</th><th>Farmer</th><th>Created</th></tr>";
		$q = mysqli_query($conn, "SELECT e.*, u.name AS farmer_name FROM expenses e LEFT JOIN users u ON e.created_by = u.id ORDER BY e.id");
		while($r = mysqli_fetch_assoc($q)) {
			echo "<tr>";
			echo "<td>" . htmlspecialchars($r['id']) . "</td>";
			echo "<td>" . htmlspecialchars($r['expense_name']) . "</td>";
			echo "<td>" . htmlspecialchars($r['category']) . "</td>";
			echo "<td>" . number_format($r['amount'], 2) . "</td>";
			echo "<td>" . htmlspecialchars($r['expense_date']) . "</td>";
			echo "<td>" . htmlspecialchars($r['farmer_name'] ?? '') . "</td>";
			echo "<td>" . htmlspecialchars($r['created_at']) . "</td>";
			echo "</tr>";
		}
	}
	
	echo "</table>";
	exit;
}

// Database Backup
if ($action === 'backup') {
	$backup_file = 'backup_' . date('Y-m-d_His') . '.sql';
	header('Content-Type: application/octet-stream');
	header('Content-Disposition: attachment; filename="' . $backup_file . '"');
	
	$tables = ['users', 'crops', 'livestock', 'farm_inputs', 'inventory', 'sales', 'expenses', 'calendar_events', 'notifications', 'audit_trail'];
	
	echo "-- AgriTrack Database Backup\n";
	echo "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
	
	foreach ($tables as $table) {
		$result = mysqli_query($conn, "SELECT * FROM $table");
		if ($result && mysqli_num_rows($result) > 0) {
			echo "-- Table: $table\n";
			echo "TRUNCATE TABLE `$table`;\n";
			while ($row = mysqli_fetch_assoc($result)) {
				$columns = array_keys($row);
				$values = array_map(function($val) use ($conn) {
					return $val === null ? 'NULL' : "'" . mysqli_real_escape_string($conn, $val) . "'";
				}, array_values($row));
				echo "INSERT INTO `$table` (`" . implode('`, `', $columns) . "`) VALUES (" . implode(', ', $values) . ");\n";
			}
			echo "\n";
		}
	}
	exit;
}
?>
<div class="row g-3">
	<div class="col-lg-6">
		<div class="card shadow-sm">
			<div class="card-header bg-white"><h5 class="mb-0"><i class="bi bi-download me-1"></i>Export Data</h5></div>
			<div class="card-body">
				<p class="text-muted">Export data to Excel format for analysis or backup.</p>
				<div class="d-grid gap-2">
					<a href="?action=export_excel&table=all" class="btn btn-success">Export All Data</a>
					<a href="?action=export_excel&table=crops" class="btn btn-outline-success">Export Crops Only</a>
					<a href="?action=export_excel&table=sales" class="btn btn-outline-success">Export Sales Only</a>
					<a href="?action=export_excel&table=expenses" class="btn btn-outline-success">Export Expenses Only</a>
				</div>
			</div>
		</div>
	</div>
	<div class="col-lg-6">
		<div class="card shadow-sm">
			<div class="card-header bg-white"><h5 class="mb-0"><i class="bi bi-database me-1"></i>Database Backup</h5></div>
			<div class="card-body">
				<p class="text-muted">Create a complete database backup in SQL format. This includes all tables and data.</p>
				<div class="alert alert-warning">
					<small><i class="bi bi-exclamation-triangle me-1"></i>Large databases may take time to backup.</small>
				</div>
				<div class="d-grid">
					<a href="?action=backup" class="btn btn-primary">Create Backup</a>
				</div>
			</div>
		</div>
	</div>
</div>

<div class="row mt-4">
	<div class="col-12">
		<div class="card shadow-sm">
			<div class="card-header bg-white"><h5 class="mb-0"><i class="bi bi-info-circle me-1"></i>Data Management Information</h5></div>
			<div class="card-body">
				<h6>Export Features:</h6>
				<ul>
					<li><strong>Excel Export:</strong> Export data in Excel-compatible format (.xls)</li>
					<li><strong>Selective Export:</strong> Choose specific tables to export</li>
					<li><strong>All Data:</strong> Export everything in one file</li>
				</ul>
				<h6 class="mt-3">Backup Features:</h6>
				<ul>
					<li><strong>SQL Backup:</strong> Complete database backup in SQL format</li>
					<li><strong>Restore:</strong> Use the SQL file to restore data via phpMyAdmin</li>
					<li><strong>Automatic:</strong> Includes all tables and relationships</li>
				</ul>
				<div class="alert alert-info mt-3">
					<strong>Note:</strong> For data import, use phpMyAdmin to import the SQL backup file.
				</div>
			</div>
		</div>
	</div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>

