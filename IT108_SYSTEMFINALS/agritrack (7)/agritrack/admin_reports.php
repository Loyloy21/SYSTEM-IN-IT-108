<?php
include __DIR__ . '/includes/header.php';

$user_id = intval($_SESSION['user_id']);
$user_role = $_SESSION['user_role'] ?? 'user';

// Only admin can access
if ($user_role !== 'admin') {
	header('Location: dashboard.php');
	exit;
}

// Get comprehensive system reports
$total_users = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM users WHERE role='user'"))['c'] ?? 0;
$total_crops = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM crops"))['c'] ?? 0;
$total_livestock = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM livestock"))['c'] ?? 0;
$total_sales = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(quantity*price_per_unit) AS total FROM sales"))['total'] ?? 0;
$total_expenses = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(amount) AS total FROM expenses"))['total'] ?? 0;
$net_profit = $total_sales - $total_expenses;

// Top farmers by production
$top_farmers = mysqli_query($conn, "
	SELECT u.name, u.email, 
		COUNT(DISTINCT c.id) AS crop_count,
		COUNT(DISTINCT l.id) AS livestock_count,
		COALESCE(SUM(s.quantity * s.price_per_unit), 0) AS total_sales
	FROM users u
	LEFT JOIN crops c ON u.id = c.created_by
	LEFT JOIN livestock l ON u.id = l.created_by
	LEFT JOIN sales s ON (s.crop_id = c.id OR s.livestock_id = l.id)
	WHERE u.role = 'user'
	GROUP BY u.id
	ORDER BY total_sales DESC
	LIMIT 10
");

// Monthly production trend
$monthly_production = mysqli_query($conn, "
	SELECT DATE_FORMAT(created_at, '%Y-%m') AS month,
		COUNT(*) AS count
	FROM crops
	GROUP BY month
	ORDER BY month DESC
	LIMIT 12
");
?>
<div class="d-flex justify-content-between align-items-center mb-4">
	<h4 class="mb-0"><i class="bi bi-graph-up me-2"></i>System Reports - Admin Only</h4>
	<div>
		<button class="btn btn-outline-success btn-sm" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
		<button class="btn btn-outline-primary btn-sm" onclick="exportToCSV()"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV</button>
	</div>
</div>

<div class="row g-3 mb-4">
	<div class="col-md-3">
		<div class="card card-kpi">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-people me-1"></i>Total Farmers</h6>
				<h3 class="mb-0"><?php echo $total_users; ?></h3>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-flower1 me-1"></i>Total Crops</h6>
				<h3 class="mb-0"><?php echo $total_crops; ?></h3>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-piggy-bank me-1"></i>Total Livestock</h6>
				<h3 class="mb-0"><?php echo $total_livestock; ?></h3>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-cash-coin me-1"></i>Net Profit</h6>
				<h3 class="mb-0">₱ <?php echo number_format($net_profit, 2); ?></h3>
			</div>
		</div>
	</div>
</div>

<div class="row g-3">
	<div class="col-md-6">
		<div class="card shadow-sm">
			<div class="card-header">
				<h5 class="mb-0"><i class="bi bi-trophy me-2"></i>Top Farmers by Sales</h5>
			</div>
			<div class="card-body">
				<div class="table-responsive">
					<table class="table table-hover">
						<thead>
							<tr>
								<th>Rank</th>
								<th>Farmer Name</th>
								<th>Crops</th>
								<th>Livestock</th>
								<th>Total Sales</th>
							</tr>
						</thead>
						<tbody>
							<?php 
							$rank = 1;
							if ($top_farmers && mysqli_num_rows($top_farmers) > 0):
								mysqli_data_seek($top_farmers, 0);
								while($f = mysqli_fetch_assoc($top_farmers)): 
							?>
							<tr>
								<td><span class="badge bg-success">#<?php echo $rank++; ?></span></td>
								<td><strong><?php echo htmlspecialchars($f['name']); ?></strong><br><small class="text-muted"><?php echo htmlspecialchars($f['email']); ?></small></td>
								<td><?php echo $f['crop_count']; ?></td>
								<td><?php echo $f['livestock_count']; ?></td>
								<td><strong>₱ <?php echo number_format($f['total_sales'], 2); ?></strong></td>
							</tr>
							<?php endwhile; else: ?>
							<tr><td colspan="5" class="text-center text-muted">No data available</td></tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
	<div class="col-md-6">
		<div class="card shadow-sm">
			<div class="card-header">
				<h5 class="mb-0"><i class="bi bi-calendar-month me-2"></i>Monthly Production Trend</h5>
			</div>
			<div class="card-body">
				<div class="table-responsive">
					<table class="table table-hover">
						<thead>
							<tr>
								<th>Month</th>
								<th>Crops Added</th>
								<th>Trend</th>
							</tr>
						</thead>
						<tbody>
							<?php 
							if ($monthly_production && mysqli_num_rows($monthly_production) > 0):
								mysqli_data_seek($monthly_production, 0);
								while($m = mysqli_fetch_assoc($monthly_production)): 
							?>
							<tr>
								<td><?php echo date('F Y', strtotime($m['month'] . '-01')); ?></td>
								<td><strong><?php echo $m['count']; ?></strong></td>
								<td>
									<div class="progress" style="height: 20px;">
										<div class="progress-bar bg-success" style="width: <?php echo min(100, ($m['count'] / 50) * 100); ?>%"></div>
									</div>
								</td>
							</tr>
							<?php endwhile; else: ?>
							<tr><td colspan="3" class="text-center text-muted">No data available</td></tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
</div>

<script>
function exportToCSV() {
	alert('CSV export feature - Coming soon!');
}
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>

