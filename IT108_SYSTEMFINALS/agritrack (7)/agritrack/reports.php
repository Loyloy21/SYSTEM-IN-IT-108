<?php
include __DIR__ . '/includes/header.php';

$section = $_GET['section'] ?? 'production'; // production | inventory | sales | expenses | profit_loss | inventory_valuation
$allowed_sections = ['production','inventory','sales','expenses','profit_loss','inventory_valuation'];
if (!in_array($section, $allowed_sections, true)) { $section = 'production'; }

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-t');

$from_dt = DateTime::createFromFormat('Y-m-d', $from);
$to_dt = DateTime::createFromFormat('Y-m-d', $to);
if (!$from_dt) { $from_dt = new DateTime(date('Y-m-01')); }
if (!$to_dt) { $to_dt = new DateTime(date('Y-m-t')); }
$from = $from_dt->format('Y-m-d');
$to = $to_dt->format('Y-m-d');

function esc($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

// Summary cards rendered below the filters
$summary_cards = [];

if ($section === 'production') {
	$title = "Production Report";
	// Get data from both farm_records and crops tables
	$user_id = intval($_SESSION['user_id'] ?? 0);
	$user_role = $_SESSION['user_role'] ?? 'user';
	
	// Query for farm_records
	$stmt1 = mysqli_prepare($conn, "SELECT 'farm_record' AS source, record_type AS type, item_name, planting_date, harvest_date, yield_kg, survival_rate FROM farm_records WHERE (planting_date BETWEEN ? AND ?) OR (harvest_date BETWEEN ? AND ?) ORDER BY COALESCE(harvest_date, planting_date) ASC");
	$rows_farm = [];
	if ($stmt1) {
		mysqli_stmt_bind_param($stmt1, 'ssss', $from, $to, $from, $to);
		mysqli_stmt_execute($stmt1);
		$q1 = mysqli_stmt_get_result($stmt1);
		while($r = mysqli_fetch_assoc($q1)) {
			$rows_farm[] = $r;
		}
		mysqli_stmt_close($stmt1);
	}
	
	// Query for crops table (with exact harvest dates)
	$where_clause = $user_role === 'admin' ? '' : "AND c.created_by = $user_id";
	$stmt2 = mysqli_query($conn, "
		SELECT 'crop' AS source, 'crop' AS type, c.crop_name AS item_name, c.planting_date, c.harvest_date, c.yield_kg, NULL AS survival_rate
		FROM crops c
		WHERE ((c.planting_date BETWEEN '$from' AND '$to') OR (c.harvest_date BETWEEN '$from' AND '$to') OR c.harvest_date IS NOT NULL)
		$where_clause
		ORDER BY COALESCE(c.harvest_date, c.planting_date) ASC
	");
	$rows_crops = [];
	if ($stmt2) {
		while($r = mysqli_fetch_assoc($stmt2)) {
			$rows_crops[] = $r;
		}
	}
	
	// Combine both results
	$rows = array_merge($rows_farm, $rows_crops);
	// Sort by harvest_date or planting_date
	usort($rows, function($a, $b) {
		$a_date = $a['harvest_date'] ?? $a['planting_date'] ?? '';
		$b_date = $b['harvest_date'] ?? $b['planting_date'] ?? '';
		return strcmp($a_date, $b_date);
	});
	
	$q = true; // Set to true so the foreach loop works

	$total_records = count($rows);
	$total_yield = 0;
	$harvested = 0;
	$pending = 0;
	$total_survival = 0;
	$survival_entries = 0;
	foreach ($rows as $prod_row) {
		$total_yield += floatval($prod_row['yield_kg'] ?? 0);
		if (!empty($prod_row['harvest_date'])) {
			$harvested++;
		} else {
			$pending++;
		}
		if (!empty($prod_row['survival_rate'])) {
			$total_survival += floatval($prod_row['survival_rate']);
			$survival_entries++;
		}
	}
	$avg_survival = $survival_entries > 0 ? $total_survival / $survival_entries : 0;
	$summary_cards = [
		[
			'label' => 'Records',
			'value' => number_format($total_records),
			'sub' => 'Crops & farm logs in range',
		],
		[
			'label' => 'Total Yield',
			'value' => number_format($total_yield, 2) . ' kg',
			'sub' => 'Reported during the selected period',
		],
		[
			'label' => 'Harvested',
			'value' => number_format($harvested),
			'sub' => $pending . ' still growing',
		],
		[
			'label' => 'Avg. Survival',
			'value' => $avg_survival > 0 ? number_format($avg_survival, 1) . '%' : 'N/A',
			'sub' => 'Based on farm records',
		],
	];
} elseif ($section === 'inventory') {
	$title = "Inventory Summary";
	$user_id = intval($_SESSION['user_id'] ?? 0);
	$user_role = $_SESSION['user_role'] ?? 'user';
	$where_clause = ($user_role === 'admin') ? '' : "WHERE created_by = $user_id";
	$q = mysqli_query($conn, "
		SELECT item_name, category, quantity, unit, reorder_level, updated_at, cost_per_unit,
			(quantity * COALESCE(cost_per_unit, 0)) AS stock_value
		FROM inventory
		$where_clause
		ORDER BY category, item_name ASC
	");
} elseif ($section === 'expenses') {
	$title = "Expense Report";
	$user_id = intval($_SESSION['user_id'] ?? 0);
	$user_role = $_SESSION['user_role'] ?? 'user';
	if ($user_role === 'admin') {
		$stmt = mysqli_prepare($conn, "
			SELECT e.expense_date, e.expense_name, e.category, e.amount, e.description,
				c.crop_name, l.livestock_type, i.item_name AS inventory_item, u.name AS farmer_name
			FROM expenses e
			LEFT JOIN crops c ON e.crop_id = c.id
			LEFT JOIN livestock l ON e.livestock_id = l.id
			LEFT JOIN inventory i ON e.inventory_id = i.id
			LEFT JOIN users u ON e.created_by = u.id
			WHERE e.expense_date BETWEEN ? AND ?
			ORDER BY e.expense_date ASC, e.id ASC
		");
	} else {
		$stmt = mysqli_prepare($conn, "
			SELECT e.expense_date, e.expense_name, e.category, e.amount, e.description,
				c.crop_name, l.livestock_type, i.item_name AS inventory_item
			FROM expenses e
			LEFT JOIN crops c ON e.crop_id = c.id
			LEFT JOIN livestock l ON e.livestock_id = l.id
			LEFT JOIN inventory i ON e.inventory_id = i.id
			WHERE e.expense_date BETWEEN ? AND ? AND e.created_by = ?
			ORDER BY e.expense_date ASC, e.id ASC
		");
	}
	if ($stmt) {
		if ($user_role === 'admin') {
			mysqli_stmt_bind_param($stmt, 'ss', $from, $to);
		} else {
			mysqli_stmt_bind_param($stmt, 'ssi', $from, $to, $user_id);
		}
		mysqli_stmt_execute($stmt);
		$q = mysqli_stmt_get_result($stmt);
		mysqli_stmt_close($stmt);
	} else {
		$q = false;
	}
} else {
	$title = "Sales Report";
	$user_id = intval($_SESSION['user_id'] ?? 0);
	$user_role = $_SESSION['user_role'] ?? 'user';
	if ($user_role === 'admin') {
		$stmt = mysqli_prepare($conn, "
			SELECT s.date_sold, s.product_name, s.quantity, s.price_per_unit, s.total_cost, s.payment_status,
				s.buyer, c.crop_name, l.livestock_type, i.item_name AS inventory_item, u.name AS farmer_name
			FROM sales s
			LEFT JOIN crops c ON s.crop_id = c.id
			LEFT JOIN livestock l ON s.livestock_id = l.id
			LEFT JOIN inventory i ON s.inventory_id = i.id
			LEFT JOIN users u ON s.created_by = u.id
			WHERE s.date_sold BETWEEN ? AND ?
			ORDER BY s.date_sold ASC, s.id ASC
		");
	} else {
		$stmt = mysqli_prepare($conn, "
			SELECT s.date_sold, s.product_name, s.quantity, s.price_per_unit, s.total_cost, s.payment_status,
				s.buyer, c.crop_name, l.livestock_type, i.item_name AS inventory_item
			FROM sales s
			LEFT JOIN crops c ON s.crop_id = c.id
			LEFT JOIN livestock l ON s.livestock_id = l.id
			LEFT JOIN inventory i ON s.inventory_id = i.id
			WHERE s.date_sold BETWEEN ? AND ? AND s.created_by = ?
			ORDER BY s.date_sold ASC, s.id ASC
		");
	}
	if ($stmt) {
		if ($user_role === 'admin') {
			mysqli_stmt_bind_param($stmt, 'ss', $from, $to);
		} else {
			mysqli_stmt_bind_param($stmt, 'ssi', $from, $to, $user_id);
		}
		mysqli_stmt_execute($stmt);
		$q = mysqli_stmt_get_result($stmt);
		mysqli_stmt_close($stmt);
	} else {
		$q = false;
	}
}

if (!isset($rows)) {
$rows = [];
}
if ($section !== 'production' && $q) { 
	while($r = mysqli_fetch_assoc($q)) { 
		$rows[] = $r; 
	} 
}
// Build summary cards for non-production sections
if ($section === 'inventory') {
	$total_items = count($rows);
	$total_stock_value = 0;
	$low_stock = 0;
	$with_cost = 0;
	foreach ($rows as $inv_row) {
		$qty = floatval($inv_row['quantity'] ?? 0);
		$reorder = floatval($inv_row['reorder_level'] ?? 0);
		$cost_per_unit = floatval($inv_row['cost_per_unit'] ?? 0);
		$total_stock_value += floatval($inv_row['stock_value'] ?? 0);
		if ($reorder > 0 && $qty <= $reorder) {
			$low_stock++;
		}
		if ($cost_per_unit > 0) {
			$with_cost++;
		}
	}
	$summary_cards = [
		[
			'label' => 'Items Tracked',
			'value' => number_format($total_items),
			'sub' => $with_cost . ' with cost data',
		],
		[
			'label' => 'Stock Value',
			'value' => '₱ ' . number_format($total_stock_value, 2),
			'sub' => 'Quantity × unit cost',
		],
		[
			'label' => 'Low Stock',
			'value' => number_format($low_stock),
			'sub' => 'At/below reorder level',
		],
	];
} elseif ($section === 'expenses') {
	$total_expenses = 0;
	$category_totals = [];
	$linked_count = 0;
	foreach ($rows as $exp_row) {
		$amount = floatval($exp_row['amount'] ?? 0);
		$total_expenses += $amount;
		$cat = $exp_row['category'] ?? 'uncategorized';
		$category_totals[$cat] = ($category_totals[$cat] ?? 0) + $amount;
		if (!empty($exp_row['crop_name']) || !empty($exp_row['livestock_type']) || !empty($exp_row['inventory_item'])) {
			$linked_count++;
		}
	}
	arsort($category_totals);
	$top_category = key($category_totals);
	$top_category_amount = $category_totals ? current($category_totals) : 0;
	$summary_cards = [
		[
			'label' => 'Total Expenses',
			'value' => '₱ ' . number_format($total_expenses, 2),
			'sub' => "From $from to $to",
		],
		[
			'label' => 'Linked to Production',
			'value' => number_format($linked_count),
			'sub' => 'Connected to crop/livestock/inventory',
		],
		[
			'label' => 'Top Category',
			'value' => $top_category ? ucfirst($top_category) : 'N/A',
			'sub' => $top_category ? '₱ ' . number_format($top_category_amount, 2) : 'No data',
		],
	];
} elseif ($section === 'sales') {
	$total_revenue = 0;
	$total_cost = 0;
	$pending_amount = 0;
	$pending_count = 0;
	$link_breakdown = [
		'crop' => 0,
		'livestock' => 0,
		'inventory' => 0,
		'unlinked' => 0
	];
	foreach ($rows as $sale_row) {
		$total = floatval($sale_row['quantity'] ?? 0) * floatval($sale_row['price_per_unit'] ?? 0);
		$total_revenue += $total;
		$total_cost += floatval($sale_row['total_cost'] ?? 0);
		$status = strtolower($sale_row['payment_status'] ?? 'paid');
		if (in_array($status, ['pending','partial'], true)) {
			$pending_amount += $total;
			$pending_count++;
		}
		if (!empty($sale_row['crop_name'])) {
			$link_breakdown['crop']++;
		} elseif (!empty($sale_row['livestock_type'])) {
			$link_breakdown['livestock']++;
		} elseif (!empty($sale_row['inventory_item'])) {
			$link_breakdown['inventory']++;
		} else {
			$link_breakdown['unlinked']++;
		}
	}
	$net_profit = $total_revenue - $total_cost;
	$summary_cards = [
		[
			'label' => 'Revenue',
			'value' => '₱ ' . number_format($total_revenue, 2),
			'sub' => 'Gross sales for the period',
		],
		[
			'label' => 'Net Profit',
			'value' => '₱ ' . number_format($net_profit, 2),
			'sub' => 'After recorded sale costs',
		],
		[
			'label' => 'Pending Payments',
			'value' => $pending_count . ' / ₱ ' . number_format($pending_amount, 2),
			'sub' => 'Pending or partial status',
		],
	];
}
// For production, rows are already set above
?>
<div class="card shadow-sm">
	<div class="card-body">
		<div class="d-flex justify-content-between align-items-center">
			<h5 class="mb-0"><?php echo $title; ?></h5>
			<div>
				<button class="btn btn-outline-secondary btn-sm" onclick="exportTableToCSV('reportTable','report.csv')">CSV</button>
				<button class="btn btn-outline-secondary btn-sm" onclick="exportTableToPDF('reportTable','report.pdf','<?php echo $title; ?>')">PDF</button>
			</div>
		</div>
		<form class="row g-2 mt-2" method="get" action="">
			<div class="col-md-3">
				<select class="form-select" name="section" onchange="this.form.submit()">
					<option value="production" <?php echo $section==='production'?'selected':''; ?>>Production</option>
					<option value="inventory" <?php echo $section==='inventory'?'selected':''; ?>>Inventory</option>
					<option value="inventory_valuation" <?php echo $section==='inventory_valuation'?'selected':''; ?>>Inventory Valuation</option>
					<option value="sales" <?php echo $section==='sales'?'selected':''; ?>>Sales</option>
					<option value="expenses" <?php echo $section==='expenses'?'selected':''; ?>>Expenses</option>
					<option value="profit_loss" <?php echo $section==='profit_loss'?'selected':''; ?>>Profit & Loss</option>
				</select>
			</div>
			<div class="col-md-3"><input type="date" class="form-control" name="from" value="<?php echo esc($from); ?>" onchange="this.form.submit()"></div>
			<div class="col-md-3"><input type="date" class="form-control" name="to" value="<?php echo esc($to); ?>" onchange="this.form.submit()"></div>
		</form>
		<hr>
		<?php if (!empty($summary_cards)): ?>
		<div class="row g-3 mb-3">
			<?php foreach ($summary_cards as $card): ?>
			<div class="col-md-3 col-sm-6">
				<div class="border rounded p-3 bg-light h-100">
					<div class="text-muted text-uppercase small"><?php echo esc($card['label']); ?></div>
					<div class="fs-4 fw-semibold"><?php echo esc($card['value']); ?></div>
					<div class="text-muted small"><?php echo esc($card['sub'] ?? ''); ?></div>
				</div>
			</div>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
		<div class="table-responsive">
			<table id="reportTable" class="table table-striped align-middle">
				<thead>
					<tr>
						<?php if ($section==='production'): ?>
							<th>Type</th><th>Item</th><th>Planting</th><th>Harvest</th><th>Yield(kg)</th><th>Survival(%)</th>
						<?php elseif ($section==='inventory'): ?>
							<th>Item</th><th>Category</th><th>Qty</th><th>Unit Cost</th><th>Stock Value</th><th>Reorder</th><th>Status</th><th>Updated</th>
						<?php elseif ($section==='inventory_valuation'): ?>
							<th>Category</th><th>Items</th><th>Total Quantity</th><th>Avg Cost/Unit</th><th>Category Value</th>
						<?php elseif ($section==='profit_loss'): ?>
							<th>Item</th><th>Amount</th>
						<?php elseif ($section==='expenses'): ?>
							<th>Date</th><th>Expense</th><th>Category</th><th>Amount</th><th>Linked To</th><th>Notes</th>
							<?php if ($user_role === 'admin'): ?><th>Farmer</th><?php endif; ?>
						<?php else: ?>
							<th>Date</th><th>Product</th><th>Linked</th><th>Qty</th><th>Price</th><th>Total</th><th>Cost</th><th>Profit</th><th>Payment</th><th>Buyer</th>
							<?php if ($user_role === 'admin'): ?><th>Farmer</th><?php endif; ?>
						<?php endif; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach($rows as $r): ?>
					<tr>
						<?php if ($section==='production'): ?>
							<td><?php echo esc($r['type'] ?? $r['record_type'] ?? 'crop'); ?></td>
							<td><?php echo esc($r['item_name']); ?></td>
							<td><?php echo esc($r['planting_date'] ?? '-'); ?></td>
							<td>
								<?php if (!empty($r['harvest_date'])): ?>
									<span class="badge bg-info"><?php echo date('M d, Y', strtotime($r['harvest_date'])); ?></span>
								<?php else: ?>
									<span class="text-muted">-</span>
								<?php endif; ?>
							</td>
							<td><?php echo esc($r['yield_kg'] ?? '-'); ?></td>
							<td><?php echo esc($r['survival_rate'] ?? '-'); ?></td>
						<?php elseif ($section==='inventory'): ?>
							<?php 
								$qty = floatval($r['quantity'] ?? 0);
								$reorder = floatval($r['reorder_level'] ?? 0);
								$cost_unit = floatval($r['cost_per_unit'] ?? 0);
								$stock_value = floatval($r['stock_value'] ?? 0);
								if ($reorder > 0 && $qty <= $reorder) {
									$status_badge = '<span class="badge bg-warning text-dark">Low Stock</span>';
								} elseif ($reorder > 0 && $qty > $reorder) {
									$status_badge = '<span class="badge bg-success">Healthy</span>';
								} else {
									$status_badge = '<span class="badge bg-secondary">No Reorder Set</span>';
								}
							?>
							<td><?php echo esc($r['item_name']); ?></td>
							<td><?php echo esc($r['category']); ?></td>
							<td><?php echo esc(number_format($qty, 2)) . ' ' . esc($r['unit']); ?></td>
							<td><?php echo $cost_unit > 0 ? '₱ ' . number_format($cost_unit, 2) : '—'; ?></td>
							<td><?php echo $stock_value > 0 ? '₱ ' . number_format($stock_value, 2) : '—'; ?></td>
							<td><?php echo esc($r['reorder_level']); ?></td>
							<td><?php echo $status_badge; ?></td>
							<td><?php echo esc($r['updated_at']); ?></td>
						<?php elseif ($section==='inventory_valuation'): ?>
							<td><strong><?php echo esc($r['category']); ?></strong></td>
							<td><?php echo number_format(intval($r['item_count'] ?? 0)); ?></td>
							<td><?php echo number_format(floatval($r['total_quantity'] ?? 0), 2); ?></td>
							<td>₱ <?php echo number_format(floatval($r['avg_cost'] ?? 0), 2); ?></td>
							<td><strong class="text-primary">₱ <?php echo number_format(floatval($r['category_value'] ?? 0), 2); ?></strong></td>
						<?php elseif ($section==='profit_loss'): ?>
							<?php 
								$type = $r['type'] ?? '';
								$amount = floatval($r['amount'] ?? 0);
								$is_positive = in_array($type, ['revenue', 'gross', 'net']) && $amount >= 0;
								$is_negative = in_array($type, ['cost', 'expense', 'total_expense']) || ($type === 'net' && $amount < 0);
								$is_total = in_array($type, ['gross', 'total_expense', 'net']);
								$row_class = $is_total ? 'table-' . ($is_positive ? 'success' : 'danger') : '';
							?>
							<td class="<?php echo $row_class; ?>">
								<?php if ($is_total): ?><strong><?php endif; ?>
								<?php echo esc($r['label']); ?>
								<?php if ($is_total): ?></strong><?php endif; ?>
							</td>
							<td class="<?php echo $row_class; ?> text-end">
								<?php if ($is_total): ?><strong><?php endif; ?>
								<?php if ($is_negative): ?>
									<span class="text-danger">-₱ <?php echo number_format(abs($amount), 2); ?></span>
								<?php else: ?>
									<span class="text-success">₱ <?php echo number_format($amount, 2); ?></span>
								<?php endif; ?>
								<?php if ($is_total): ?></strong><?php endif; ?>
							</td>
						<?php elseif ($section==='expenses'): ?>
							<?php 
								$linked = [];
								if (!empty($r['crop_name'])) { $linked[] = 'Crop: ' . esc($r['crop_name']); }
								if (!empty($r['livestock_type'])) { $linked[] = 'Livestock: ' . esc($r['livestock_type']); }
								if (!empty($r['inventory_item'])) { $linked[] = 'Inventory: ' . esc($r['inventory_item']); }
								$linked_text = !empty($linked) ? implode('<br>', $linked) : '<span class="text-muted">—</span>';
								$notes = !empty($r['description']) ? esc($r['description']) : '—';
							?>
							<td><?php echo esc($r['expense_date']); ?></td>
							<td><?php echo esc($r['expense_name']); ?></td>
							<td><?php echo esc(ucfirst($r['category'] ?? '')); ?></td>
							<td>₱ <?php echo number_format($r['amount'], 2); ?></td>
							<td><?php echo $linked_text; ?></td>
							<td><?php echo $notes; ?></td>
							<?php if ($user_role === 'admin'): ?>
								<td><?php echo esc($r['farmer_name'] ?? '—'); ?></td>
							<?php endif; ?>
						<?php else: ?>
							<?php 
								$total = floatval($r['quantity'] ?? 0) * floatval($r['price_per_unit'] ?? 0);
								$cost = floatval($r['total_cost'] ?? 0);
								$profit = $total - $cost;
								if (!empty($r['crop_name'])) {
									$linked = '<span class="badge bg-success"><i class="bi bi-flower1 me-1"></i>' . esc($r['crop_name']) . '</span>';
								} elseif (!empty($r['livestock_type'])) {
									$linked = '<span class="badge bg-primary"><i class="bi bi-piggy-bank me-1"></i>' . esc($r['livestock_type']) . '</span>';
								} elseif (!empty($r['inventory_item'])) {
									$linked = '<span class="badge bg-info text-dark"><i class="bi bi-box me-1"></i>' . esc($r['inventory_item']) . '</span>';
								} else {
									$linked = '<span class="text-muted">—</span>';
								}
								$status = strtolower($r['payment_status'] ?? 'paid');
								if ($status === 'pending') {
									$status_badge = '<span class="badge bg-warning text-dark">Pending</span>';
								} elseif ($status === 'partial') {
									$status_badge = '<span class="badge bg-info text-dark">Partial</span>';
								} else {
									$status_badge = '<span class="badge bg-success">Paid</span>';
								}
							?>
							<td><?php echo esc($r['date_sold']); ?></td>
							<td><?php echo esc($r['product_name']); ?></td>
							<td><?php echo $linked; ?></td>
							<td><?php echo esc($r['quantity']); ?></td>
							<td>₱ <?php echo number_format($r['price_per_unit'],2); ?></td>
							<td>₱ <?php echo number_format($total,2); ?></td>
							<td><?php echo $cost > 0 ? '₱ ' . number_format($cost,2) : '—'; ?></td>
							<td><?php echo '₱ ' . number_format($profit,2); ?></td>
							<td><?php echo $status_badge; ?></td>
							<td><?php echo esc($r['buyer'] ?? ''); ?></td>
							<?php if ($user_role === 'admin'): ?>
								<td><?php echo esc($r['farmer_name'] ?? '—'); ?></td>
							<?php endif; ?>
						<?php endif; ?>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{initDataTable('#reportTable');});</script>
<?php include __DIR__ . '/includes/footer.php'; ?>


