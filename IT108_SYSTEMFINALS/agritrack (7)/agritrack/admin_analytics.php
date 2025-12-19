<?php
include __DIR__ . '/includes/header.php';

$user_id = intval($_SESSION['user_id']);
$user_role = $_SESSION['user_role'] ?? 'user';

// Only admin can access
if ($user_role !== 'admin') {
	header('Location: dashboard.php');
	exit;
}

// Date range filters
$date_from = $_GET['date_from'] ?? date('Y-m-01'); // First day of current month
$date_to = $_GET['date_to'] ?? date('Y-m-d'); // Today
$date_from_escaped = mysqli_real_escape_string($conn, $date_from);
$date_to_escaped = mysqli_real_escape_string($conn, $date_to);
$date_filter = "AND DATE(date_sold) BETWEEN '$date_from_escaped' AND '$date_to_escaped'";
$date_filter_expenses = "AND DATE(expense_date) BETWEEN '$date_from_escaped' AND '$date_to_escaped'";
$date_filter_crops = "AND DATE(created_at) BETWEEN '$date_from_escaped' AND '$date_to_escaped'";
$date_filter_livestock = "AND DATE(created_at) BETWEEN '$date_from_escaped' AND '$date_to_escaped'";

// Get analytics data with date filter
$revenue_q = mysqli_query($conn, "SELECT SUM(quantity*price_per_unit) AS total FROM sales WHERE 1=1 $date_filter");
$total_revenue = 0;
if ($revenue_q && ($revenue_row = mysqli_fetch_assoc($revenue_q))) {
	$total_revenue = floatval($revenue_row['total'] ?? 0);
}

$costs_q = mysqli_query($conn, "SELECT SUM(amount) AS total FROM expenses WHERE 1=1 $date_filter_expenses");
$total_costs = 0;
if ($costs_q && ($costs_row = mysqli_fetch_assoc($costs_q))) {
	$total_costs = floatval($costs_row['total'] ?? 0);
}
$profit_margin = $total_revenue > 0 ? (($total_revenue - $total_costs) / $total_revenue) * 100 : 0;

// Monthly revenue and expenses for line chart
$monthly_data = [];
$monthly_q = mysqli_query($conn, "
	SELECT DATE_FORMAT(date_sold, '%Y-%m') AS month,
		SUM(quantity*price_per_unit) AS revenue
	FROM sales WHERE DATE(date_sold) BETWEEN '$date_from_escaped' AND '$date_to_escaped'
	GROUP BY month ORDER BY month
");
if ($monthly_q) {
	while($m = mysqli_fetch_assoc($monthly_q)) {
		$monthly_data[$m['month']] = ['revenue' => floatval($m['revenue']), 'expenses' => 0];
	}
}

$monthly_expenses_q = mysqli_query($conn, "
	SELECT DATE_FORMAT(expense_date, '%Y-%m') AS month,
		SUM(amount) AS expenses
	FROM expenses WHERE DATE(expense_date) BETWEEN '$date_from_escaped' AND '$date_to_escaped'
	GROUP BY month ORDER BY month
");
if ($monthly_expenses_q) {
	while($me = mysqli_fetch_assoc($monthly_expenses_q)) {
		if (isset($monthly_data[$me['month']])) {
			$monthly_data[$me['month']]['expenses'] = floatval($me['expenses']);
		} else {
			$monthly_data[$me['month']] = ['revenue' => 0, 'expenses' => floatval($me['expenses'])];
		}
	}
}
ksort($monthly_data);

// Crop vs Livestock production (pie chart)
$crop_q = mysqli_query($conn, "SELECT COUNT(*) AS c FROM crops WHERE DATE(created_at) BETWEEN '$date_from_escaped' AND '$date_to_escaped'");
$crop_count = 0;
if ($crop_q && ($crop_row = mysqli_fetch_assoc($crop_q))) {
	$crop_count = intval($crop_row['c'] ?? 0);
}

$livestock_q = mysqli_query($conn, "SELECT COUNT(*) AS c FROM livestock WHERE DATE(created_at) BETWEEN '$date_from_escaped' AND '$date_to_escaped'");
$livestock_count = 0;
if ($livestock_q && ($livestock_row = mysqli_fetch_assoc($livestock_q))) {
	$livestock_count = intval($livestock_row['c'] ?? 0);
}

// Top performing farmers (bar chart)
$top_farmers = mysqli_query($conn, "
	SELECT u.name, u.email,
		COALESCE(SUM(s.quantity * s.price_per_unit), 0) AS total_sales,
		COUNT(DISTINCT c.id) AS crop_count,
		COUNT(DISTINCT l.id) AS livestock_count
	FROM users u
	LEFT JOIN sales s ON u.id = s.created_by AND DATE(s.date_sold) BETWEEN '$date_from_escaped' AND '$date_to_escaped'
	LEFT JOIN crops c ON u.id = c.created_by AND DATE(c.created_at) BETWEEN '$date_from_escaped' AND '$date_to_escaped'
	LEFT JOIN livestock l ON u.id = l.created_by AND DATE(l.created_at) BETWEEN '$date_from_escaped' AND '$date_to_escaped'
	WHERE u.role = 'user'
	GROUP BY u.id
	ORDER BY total_sales DESC
	LIMIT 10
");

// Sales by category
$sales_by_category = [];
$category_q = mysqli_query($conn, "
	SELECT 
		CASE 
			WHEN s.crop_id IS NOT NULL THEN 'Crops'
			WHEN s.livestock_id IS NOT NULL THEN 'Livestock'
			WHEN s.inventory_id IS NOT NULL THEN 'Inventory'
			ELSE 'Other'
		END AS category,
		SUM(s.quantity * s.price_per_unit) AS total
	FROM sales s
	WHERE DATE(s.date_sold) BETWEEN '$date_from_escaped' AND '$date_to_escaped'
	GROUP BY category
");
if ($category_q) {
	while($cat = mysqli_fetch_assoc($category_q)) {
		$sales_by_category[$cat['category']] = floatval($cat['total']);
	}
}
?>
<div class="d-flex justify-content-between align-items-center mb-4">
	<h4 class="mb-0"><i class="bi bi-pie-chart me-2"></i>Analytics Dashboard - Admin Only</h4>
	<div>
		<button class="btn btn-outline-success btn-sm" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
		<button class="btn btn-outline-primary btn-sm" onclick="exportAnalytics()"><i class="bi bi-download me-1"></i>Export</button>
	</div>
</div>

<!-- Date Range Filter -->
<div class="card shadow-sm mb-4">
	<div class="card-body">
		<form method="get" action="" class="row g-3 align-items-end">
			<div class="col-md-4">
				<label class="form-label">Date From</label>
				<input type="date" name="date_from" class="form-control" value="<?php echo htmlspecialchars($date_from); ?>" required>
			</div>
			<div class="col-md-4">
				<label class="form-label">Date To</label>
				<input type="date" name="date_to" class="form-control" value="<?php echo htmlspecialchars($date_to); ?>" required>
			</div>
			<div class="col-md-4">
				<button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel me-1"></i>Filter</button>
			</div>
		</form>
	</div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm border-start border-success border-4">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-cash-coin me-1"></i>Total Revenue</h6>
				<h3 class="mb-0 text-success">₱ <?php echo number_format($total_revenue, 2); ?></h3>
				<small class="text-muted"><?php echo date('M d', strtotime($date_from)); ?> - <?php echo date('M d, Y', strtotime($date_to)); ?></small>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm border-start border-warning border-4">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-cash-stack me-1"></i>Total Costs</h6>
				<h3 class="mb-0 text-warning">₱ <?php echo number_format($total_costs, 2); ?></h3>
				<small class="text-muted">Expenses in period</small>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm border-start border-info border-4">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-percent me-1"></i>Profit Margin</h6>
				<h3 class="mb-0 text-info"><?php echo number_format($profit_margin, 2); ?>%</h3>
				<small class="text-muted">Net profit percentage</small>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="card card-kpi shadow-sm border-start border-primary border-4">
			<div class="card-body">
				<h6 class="text-muted mb-1"><i class="bi bi-calculator me-1"></i>Net Profit</h6>
				<h3 class="mb-0 text-primary">₱ <?php echo number_format($total_revenue - $total_costs, 2); ?></h3>
				<small class="text-muted">Revenue - Costs</small>
			</div>
		</div>
	</div>
</div>

<!-- Charts Row -->
<div class="row g-3 mb-4">
	<!-- Revenue vs Expenses Line Chart -->
	<div class="col-md-8">
		<div class="card shadow-sm">
			<div class="card-header">
				<h5 class="mb-0"><i class="bi bi-graph-up me-2"></i>Revenue vs Expenses Trend</h5>
			</div>
			<div class="card-body">
				<canvas id="revenueExpensesChart" height="100"></canvas>
			</div>
		</div>
	</div>
	<!-- Crop vs Livestock Pie Chart -->
	<div class="col-md-4">
		<div class="card shadow-sm">
			<div class="card-header">
				<h5 class="mb-0"><i class="bi bi-pie-chart me-2"></i>Production Distribution</h5>
			</div>
			<div class="card-body">
				<canvas id="productionChart"></canvas>
			</div>
		</div>
	</div>
</div>

<div class="row g-3 mb-4">
	<!-- Top Farmers Bar Chart -->
	<div class="col-md-8">
		<div class="card shadow-sm">
			<div class="card-header">
				<h5 class="mb-0"><i class="bi bi-trophy me-2"></i>Top Performing Farmers</h5>
			</div>
			<div class="card-body">
				<canvas id="topFarmersChart" height="100"></canvas>
			</div>
		</div>
	</div>
	<!-- Sales by Category Pie Chart -->
	<div class="col-md-4">
		<div class="card shadow-sm">
			<div class="card-header">
				<h5 class="mb-0"><i class="bi bi-bar-chart me-2"></i>Sales by Category</h5>
			</div>
			<div class="card-body">
				<canvas id="salesCategoryChart"></canvas>
			</div>
		</div>
	</div>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
// Revenue vs Expenses Line Chart
const ctx1 = document.getElementById('revenueExpensesChart');
if (ctx1) {
	const monthlyLabels = <?php echo json_encode(array_keys($monthly_data)); ?>;
	const revenueData = <?php echo json_encode(array_column($monthly_data, 'revenue')); ?>;
	const expensesData = <?php echo json_encode(array_column($monthly_data, 'expenses')); ?>;
	
	new Chart(ctx1, {
		type: 'line',
		data: {
			labels: monthlyLabels,
			datasets: [{
				label: 'Revenue (₱)',
				data: revenueData,
				borderColor: 'rgb(25, 135, 84)',
				backgroundColor: 'rgba(25, 135, 84, 0.1)',
				tension: 0.4,
				fill: true
			}, {
				label: 'Expenses (₱)',
				data: expensesData,
				borderColor: 'rgb(255, 193, 7)',
				backgroundColor: 'rgba(255, 193, 7, 0.1)',
				tension: 0.4,
				fill: true
			}]
		},
		options: {
			responsive: true,
			maintainAspectRatio: false,
			plugins: {
				legend: { position: 'top' },
				tooltip: {
					callbacks: {
						label: function(context) {
							return context.dataset.label + ': ₱' + context.parsed.y.toLocaleString();
						}
					}
				}
			},
			scales: {
				y: {
					beginAtZero: true,
					ticks: {
						callback: function(value) {
							return '₱' + value.toLocaleString();
						}
					}
				}
			}
		}
	});
}

// Production Distribution Pie Chart
const ctx2 = document.getElementById('productionChart');
if (ctx2) {
	new Chart(ctx2, {
		type: 'pie',
		data: {
			labels: ['Crops', 'Livestock'],
			datasets: [{
				data: [<?php echo $crop_count; ?>, <?php echo $livestock_count; ?>],
				backgroundColor: ['rgba(25, 135, 84, 0.8)', 'rgba(13, 110, 253, 0.8)'],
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
							return context.label + ': ' + context.parsed + ' records';
						}
					}
				}
			}
		}
	});
}

// Top Farmers Bar Chart
const ctx3 = document.getElementById('topFarmersChart');
if (ctx3) {
	const farmerNames = [];
	const farmerSales = [];
	<?php 
	if ($top_farmers && mysqli_num_rows($top_farmers) > 0):
		mysqli_data_seek($top_farmers, 0);
		while($tf = mysqli_fetch_assoc($top_farmers)): 
	?>
	farmerNames.push('<?php echo addslashes($tf['name']); ?>');
	farmerSales.push(<?php echo floatval($tf['total_sales']); ?>);
	<?php 
		endwhile;
	endif; 
	?>
	
	new Chart(ctx3, {
		type: 'bar',
		data: {
			labels: farmerNames,
			datasets: [{
				label: 'Total Sales (₱)',
				data: farmerSales,
				backgroundColor: 'rgba(13, 110, 253, 0.8)',
				borderColor: 'rgb(13, 110, 253)',
				borderWidth: 2
			}]
		},
		options: {
			responsive: true,
			maintainAspectRatio: false,
			indexAxis: 'y',
			plugins: {
				legend: { display: false },
				tooltip: {
					callbacks: {
						label: function(context) {
							return '₱' + context.parsed.x.toLocaleString();
						}
					}
				}
			},
			scales: {
				x: {
					beginAtZero: true,
					ticks: {
						callback: function(value) {
							return '₱' + value.toLocaleString();
						}
					}
				}
			}
		}
	});
}

// Sales by Category Pie Chart
const ctx4 = document.getElementById('salesCategoryChart');
if (ctx4) {
	const categoryLabels = <?php echo json_encode(array_keys($sales_by_category)); ?>;
	const categoryValues = <?php echo json_encode(array_values($sales_by_category)); ?>;
	const colors = ['rgba(25, 135, 84, 0.8)', 'rgba(13, 110, 253, 0.8)', 'rgba(255, 193, 7, 0.8)', 'rgba(108, 117, 125, 0.8)'];
	
	new Chart(ctx4, {
		type: 'pie',
		data: {
			labels: categoryLabels,
			datasets: [{
				data: categoryValues,
				backgroundColor: colors.slice(0, categoryLabels.length),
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
}

function exportAnalytics() {
	window.location.href = 'data_management.php?action=export_excel&table=analytics&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>';
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
