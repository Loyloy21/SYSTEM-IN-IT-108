<?php
// Start session and get user info BEFORE any output
session_start();
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/functions.php';

$user_id = intval($_SESSION['user_id'] ?? 0);
$user_role = $_SESSION['user_role'] ?? 'user';
$view_user_id = 0;
$view_mode = false;
if ($user_role === 'admin' && isset($_GET['user_id'])) {
	$view_user_id = intval($_GET['user_id']);
	if ($view_user_id > 0 && $view_user_id !== $user_id) {
		$view_mode = true;
	}
}
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// DELETE EXPENSE - Must be BEFORE header.php
if ($action === 'delete') {
	if ($view_mode) {
		header('Location: expenses.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_GET['id'] ?? 0);
	if ($id > 0) {
		$check = mysqli_query($conn, "SELECT expense_name, created_by, crop_id, livestock_id FROM expenses WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				$expense_name = $row['expense_name'];
				mysqli_query($conn, "DELETE FROM expenses WHERE id=$id");
				log_audit($conn, $user_id, 'DELETE', 'expenses', $id, "Deleted expense: $expense_name");
				
				// Update total_cost for linked crop/livestock
				if ($row['crop_id']) {
					mysqli_query($conn, "UPDATE crops SET total_cost = (SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE crop_id = {$row['crop_id']}) WHERE id = {$row['crop_id']}");
				}
				if ($row['livestock_id']) {
					// Total cost = purchase_price + expenses
					mysqli_query($conn, "UPDATE livestock SET total_cost = COALESCE(purchase_price, 0) + (SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE livestock_id = {$row['livestock_id']}) WHERE id = {$row['livestock_id']}");
				}
			}
		}
	}
	header('Location: expenses.php?deleted=1'); exit;
}

if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if ($view_mode) {
		header('Location: expenses.php?user_id=' . $view_user_id);
		exit;
	}
	$expense_name = mysqli_real_escape_string($conn, trim($_POST['expense_name'] ?? ''));
	$category = mysqli_real_escape_string($conn, $_POST['category'] ?? 'other');
	$amount = floatval($_POST['amount'] ?? 0);
	$expense_date = mysqli_real_escape_string($conn, $_POST['expense_date'] ?? date('Y-m-d'));
	$description = mysqli_real_escape_string($conn, trim($_POST['description'] ?? ''));
	$crop_id = !empty($_POST['crop_id']) ? intval($_POST['crop_id']) : null;
	$livestock_id = !empty($_POST['livestock_id']) ? intval($_POST['livestock_id']) : null;
	$inventory_id = !empty($_POST['inventory_id']) ? intval($_POST['inventory_id']) : null;
	$sale_id = !empty($_POST['sale_id']) ? intval($_POST['sale_id']) : null;
	
	if ($expense_name !== '' && $amount > 0) {
		$crop_id_sql = ($crop_id !== null) ? $crop_id : 'NULL';
		$livestock_id_sql = ($livestock_id !== null) ? $livestock_id : 'NULL';
		$inventory_id_sql = ($inventory_id !== null) ? $inventory_id : 'NULL';
		$sale_id_sql = ($sale_id !== null) ? $sale_id : 'NULL';
		
		$sql = "INSERT INTO expenses (expense_name, category, amount, expense_date, description, crop_id, livestock_id, inventory_id, sale_id, created_by, created_at) VALUES (
			'$expense_name',
			'$category',
			$amount,
			'$expense_date',
			'$description',
			$crop_id_sql,
			$livestock_id_sql,
			$inventory_id_sql,
			$sale_id_sql,
			$user_id,
			NOW()
		)";
		
		if (mysqli_query($conn, $sql)) {
			$expense_id = mysqli_insert_id($conn);
			log_audit($conn, $user_id, 'CREATE', 'expenses', $expense_id, "Created expense: $expense_name");
			
			// Create notification - especially important if linked to sale
			if ($sale_id) {
				create_notification($conn, $user_id, "💸 Expense added (linked to sale): $expense_name - ₱" . number_format($amount, 2));
			} else {
				create_notification($conn, $user_id, "💸 Expense added: $expense_name - ₱" . number_format($amount, 2));
			}
			
			// Auto-update crop/livestock total_cost
			if ($crop_id) {
				mysqli_query($conn, "UPDATE crops SET total_cost = (SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE crop_id = $crop_id) WHERE id = $crop_id");
			}
			if ($livestock_id) {
				// Total cost = purchase_price + expenses
				mysqli_query($conn, "UPDATE livestock SET total_cost = COALESCE(purchase_price, 0) + (SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE livestock_id = $livestock_id) WHERE id = $livestock_id");
			}
		}
	}
	header('Location: expenses.php');
	exit;
}

if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if ($view_mode) {
		header('Location: expenses.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_POST['id'] ?? 0);
	$expense_name = mysqli_real_escape_string($conn, trim($_POST['expense_name'] ?? ''));
	$category = mysqli_real_escape_string($conn, $_POST['category'] ?? 'other');
	$amount = floatval($_POST['amount'] ?? 0);
	$expense_date = mysqli_real_escape_string($conn, $_POST['expense_date'] ?? '');
	$description = mysqli_real_escape_string($conn, trim($_POST['description'] ?? ''));
	$crop_id = !empty($_POST['crop_id']) ? intval($_POST['crop_id']) : null;
	$livestock_id = !empty($_POST['livestock_id']) ? intval($_POST['livestock_id']) : null;
	$inventory_id = !empty($_POST['inventory_id']) ? intval($_POST['inventory_id']) : null;
	$sale_id = !empty($_POST['sale_id']) ? intval($_POST['sale_id']) : null;
	
	if ($id > 0 && $expense_name !== '' && $amount > 0) {
		$check = mysqli_query($conn, "SELECT created_by, crop_id, livestock_id, inventory_id, sale_id FROM expenses WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				$old_crop_id = $row['crop_id'];
				$old_livestock_id = $row['livestock_id'];
				
				$crop_id_sql = ($crop_id !== null) ? $crop_id : 'NULL';
				$livestock_id_sql = ($livestock_id !== null) ? $livestock_id : 'NULL';
				$inventory_id_sql = ($inventory_id !== null) ? $inventory_id : 'NULL';
				$sale_id_sql = ($sale_id !== null) ? $sale_id : 'NULL';
				
				$sql = "UPDATE expenses SET expense_name='$expense_name', category='$category', amount=$amount, expense_date='$expense_date', description='$description', crop_id=$crop_id_sql, livestock_id=$livestock_id_sql, inventory_id=$inventory_id_sql, sale_id=$sale_id_sql WHERE id=$id";
				$update_result = mysqli_query($conn, $sql);
				if (!$update_result) {
					// Log the error for debugging
					error_log("Expense update error: " . mysqli_error($conn) . " | Category: $category");
				}
				log_audit($conn, $user_id, 'UPDATE', 'expenses', $id, "Updated expense: $expense_name");
				create_notification($conn, $user_id, "✏️ Expense updated: $expense_name");
				
				// Update total_cost for old and new crop/livestock
				if ($old_crop_id) {
					mysqli_query($conn, "UPDATE crops SET total_cost = (SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE crop_id = $old_crop_id) WHERE id = $old_crop_id");
				}
				if ($old_livestock_id) {
					// Total cost = purchase_price + expenses
					mysqli_query($conn, "UPDATE livestock SET total_cost = COALESCE(purchase_price, 0) + (SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE livestock_id = $old_livestock_id) WHERE id = $old_livestock_id");
				}
				if ($crop_id) {
					mysqli_query($conn, "UPDATE crops SET total_cost = (SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE crop_id = $crop_id) WHERE id = $crop_id");
				}
				if ($livestock_id) {
					// Total cost = purchase_price + expenses
					mysqli_query($conn, "UPDATE livestock SET total_cost = COALESCE(purchase_price, 0) + (SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE livestock_id = $livestock_id) WHERE id = $livestock_id");
				}
			}
		}
	}
	header('Location: expenses.php');
	exit;
}

// Now include header.php after all redirects are handled
include __DIR__ . '/includes/header.php';

// Get farmer name for view mode display
$farmer_name = '';
if ($view_mode && $view_user_id > 0) {
	$farmer_query = mysqli_query($conn, "SELECT name FROM users WHERE id = $view_user_id LIMIT 1");
	if ($farmer_query && ($farmer_row = mysqli_fetch_assoc($farmer_query))) {
		$farmer_name = htmlspecialchars($farmer_row['name']);
	}
}

// Fetch expenses with crop/livestock/inventory info
if ($user_role === 'admin') {
	$where = '';
	if ($view_mode && $view_user_id > 0) {
		$where = "WHERE e.created_by = $view_user_id";
	}
	$rows = mysqli_query($conn, "
		SELECT e.*, u.name AS farmer_name, c.crop_name, l.livestock_type, i.item_name AS inventory_item
		FROM expenses e 
		LEFT JOIN users u ON e.created_by = u.id
		LEFT JOIN crops c ON e.crop_id = c.id
		LEFT JOIN livestock l ON e.livestock_id = l.id
		LEFT JOIN inventory i ON e.inventory_id = i.id
		$where
		ORDER BY e.expense_date DESC, e.id DESC
	");
} else {
	$rows = mysqli_query($conn, "
		SELECT e.*, c.crop_name, l.livestock_type, i.item_name AS inventory_item
		FROM expenses e
		LEFT JOIN crops c ON e.crop_id = c.id
		LEFT JOIN livestock l ON e.livestock_id = l.id
		LEFT JOIN inventory i ON e.inventory_id = i.id
		WHERE e.created_by=$user_id
		ORDER BY e.expense_date DESC, e.id DESC
	");
}

// Fetch crops, livestock, inventory, and sales for dropdowns
$crops_list = mysqli_query($conn, "SELECT id, crop_name FROM crops WHERE created_by=$user_id ORDER BY crop_name");
$livestock_list = mysqli_query($conn, "SELECT id, livestock_type FROM livestock WHERE created_by=$user_id ORDER BY livestock_type");
$inventory_list = mysqli_query($conn, "SELECT id, item_name FROM inventory WHERE created_by=$user_id ORDER BY item_name");
$sales_list = mysqli_query($conn, "SELECT id, product_name, date_sold FROM sales WHERE created_by=$user_id ORDER BY date_sold DESC");

// Calculate totals
$total_expenses = 0;
$monthly_expenses = 0;
$current_month = date('Y-m');
if ($rows) {
	mysqli_data_seek($rows, 0);
	while($r = mysqli_fetch_assoc($rows)) {
		$total_expenses += floatval($r['amount']);
		if (substr($r['expense_date'], 0, 7) === $current_month) {
			$monthly_expenses += floatval($r['amount']);
		}
	}
	mysqli_data_seek($rows, 0);
}
?>
<div class="row g-3">
	<div class="col-lg-4">
		<?php if ($view_mode): ?>
		<div class="alert alert-info shadow-sm border border-info">
			<div class="d-flex justify-content-between align-items-center">
				<div>
					<i class="bi bi-eye me-2"></i>
					<strong>View Only Mode:</strong> You are viewing <strong class="text-primary"><?php echo $farmer_name ?: 'this farmer'; ?>'s</strong> expenses. Adding or editing records is disabled.
				</div>
				<div class="d-flex gap-2">
					<a href="notifications.php?user_id=<?php echo $view_user_id; ?>" class="btn btn-sm btn-outline-warning" title="View notifications">
						<i class="bi bi-bell me-1"></i>Notifications
					</a>
					<a href="dashboard.php" class="btn btn-sm btn-outline-info">
						<i class="bi bi-arrow-left me-1"></i>Back to Dashboard
					</a>
				</div>
			</div>
		</div>
		<?php else: ?>
		<div class="form-section shadow-sm">
			<h5 class="mb-3"><i class="bi bi-cash-stack me-1"></i>Add Expense</h5>
			<form method="post" action="">
				<input type="hidden" name="action" value="create">
				<div class="mb-2">
					<label class="form-label">Expense Name *</label>
					<input type="text" name="expense_name" class="form-control" required placeholder="e.g., Labor Payment, Electricity Bill">
				</div>
				<div class="mb-2">
					<label class="form-label">Category *</label>
					<select class="form-select" name="category" required>
						<option value="labor">Labor</option>
						<option value="utilities">Utilities</option>
						<option value="equipment">Equipment</option>
						<option value="transport">Transport</option>
						<option value="maintenance">Maintenance</option>
						<option value="livestock">Livestock</option>
						<option value="crop">Crop</option>
						<option value="inventory">Inventory</option>
						<option value="other">Other</option>
					</select>
				</div>
				<div class="mb-2">
					<label class="form-label">Link to Crop (Optional)</label>
					<select class="form-select" name="crop_id" id="crop_id">
						<option value="">-- None --</option>
						<?php if ($crops_list && mysqli_num_rows($crops_list) > 0): 
							mysqli_data_seek($crops_list, 0);
							while($c = mysqli_fetch_assoc($crops_list)): ?>
						<option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['crop_name']); ?></option>
						<?php endwhile; endif; ?>
					</select>
				</div>
				<div class="mb-2">
					<label class="form-label">Link to Livestock (Optional)</label>
					<select class="form-select" name="livestock_id" id="livestock_id">
						<option value="">-- None --</option>
						<?php if ($livestock_list && mysqli_num_rows($livestock_list) > 0): 
							mysqli_data_seek($livestock_list, 0);
							while($l = mysqli_fetch_assoc($livestock_list)): ?>
						<option value="<?php echo $l['id']; ?>"><?php echo htmlspecialchars($l['livestock_type']); ?></option>
						<?php endwhile; endif; ?>
					</select>
					<small class="text-muted">Note: You can only link to either Crop OR Livestock, not both.</small>
				</div>
				<div class="mb-2">
					<label class="form-label">Link to Inventory Item (Optional)</label>
					<select class="form-select" name="inventory_id" id="inventory_id">
						<option value="">-- None --</option>
						<?php if ($inventory_list && mysqli_num_rows($inventory_list) > 0): 
							mysqli_data_seek($inventory_list, 0);
							while($inv = mysqli_fetch_assoc($inventory_list)): ?>
						<option value="<?php echo $inv['id']; ?>"><?php echo htmlspecialchars($inv['item_name']); ?></option>
						<?php endwhile; endif; ?>
					</select>
				</div>
				<div class="mb-2">
					<label class="form-label">Link to Sale (Optional)</label>
					<select class="form-select" name="sale_id" id="sale_id">
						<option value="">-- None --</option>
						<?php if ($sales_list && mysqli_num_rows($sales_list) > 0): 
							mysqli_data_seek($sales_list, 0);
							while($s = mysqli_fetch_assoc($sales_list)): ?>
						<option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['product_name']); ?> - <?php echo date('M d, Y', strtotime($s['date_sold'])); ?></option>
						<?php endwhile; endif; ?>
					</select>
				</div>
				<div class="row">
					<div class="col-md-6 mb-2">
						<label class="form-label">Amount (₱) *</label>
						<input type="number" step="0.01" name="amount" class="form-control" required min="0.01">
					</div>
					<div class="col-md-6 mb-2">
						<label class="form-label">Date *</label>
						<input type="date" name="expense_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
					</div>
				</div>
				<div class="mb-3">
					<label class="form-label">Description</label>
					<textarea name="description" class="form-control" rows="2"></textarea>
				</div>
				<button class="btn btn-success w-100">Add Expense</button>
			</form>
		</div>
		<?php endif; ?>
	</div>
	<div class="col-lg-<?php echo $view_mode ? '12' : '8'; ?>">
		<div class="card shadow-sm">
			<div class="card-body">
				<div class="d-flex justify-content-between align-items-center mb-2">
					<h5 class="mb-0">Expenses</h5>
					<div>
						<button class="btn btn-outline-secondary btn-sm" onclick="exportTableToCSV('expensesTable','expenses.csv')">CSV</button>
						<button class="btn btn-outline-secondary btn-sm" onclick="exportTableToPDF('expensesTable','expenses.pdf','Expenses')">PDF</button>
					</div>
				</div>
				<div class="table-responsive">
					<table id="expensesTable" class="table table-striped align-middle">
						<thead>
							<tr>
								<th>Date</th><th>Expense</th><th>Category</th><th>Linked To</th><th>Amount</th>
								<?php if ($user_role === 'admin'): ?><th>Farmer</th><?php endif; ?>
								<th><?php echo $view_mode ? 'View' : 'Actions'; ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ($rows && mysqli_num_rows($rows) > 0): 
								while($r = mysqli_fetch_assoc($rows)): ?>
							<tr>
								<td><?php echo htmlspecialchars($r['expense_date']); ?></td>
								<td><?php echo htmlspecialchars($r['expense_name']); ?></td>
								<td>
									<?php
									// Color mapping for expense categories - maintenance is yellow
									$category_colors = [
										'labor' => 'warning',
										'utilities' => 'info',
										'equipment' => 'primary',
										'transport' => 'secondary',
										'maintenance' => 'warning', // Yellow for maintenance
										'livestock' => 'success',
										'crop' => 'success',
										'inventory' => 'info',
										'other' => 'dark'
									];
									// Get category value, handle empty/null cases
									$category_value = trim(strtolower($r['category'] ?? ''));
									if (empty($category_value) || !isset($category_colors[$category_value])) {
										$category_value = 'other';
									}
									$cat_color = $category_colors[$category_value] ?? 'info';
									$category_display = ucfirst($category_value);
									?>
									<span class="badge bg-<?php echo $cat_color; ?>" style="font-weight: 600; padding: 0.4rem 0.7rem; color: white !important; text-transform: capitalize;">
										<?php echo htmlspecialchars($category_display); ?>
									</span>
								</td>
								<td>
									<?php if ($r['crop_name']): ?>
										<span class="badge bg-success"><i class="bi bi-flower1 me-1"></i><?php echo htmlspecialchars($r['crop_name']); ?></span>
									<?php elseif ($r['livestock_type']): ?>
										<span class="badge bg-primary"><i class="bi bi-piggy-bank me-1"></i><?php echo htmlspecialchars($r['livestock_type']); ?></span>
									<?php elseif ($r['inventory_item']): ?>
										<span class="badge bg-info"><i class="bi bi-box-seam me-1"></i><?php echo htmlspecialchars($r['inventory_item']); ?></span>
									<?php else: ?>
										<span class="text-muted">-</span>
									<?php endif; ?>
								</td>
								<td>₱ <?php echo number_format($r['amount'], 2); ?></td>
								<?php if ($user_role === 'admin'): ?><td><?php echo htmlspecialchars($r['farmer_name'] ?? '-'); ?></td><?php endif; ?>
								<td>
									<?php if ($view_mode): ?>
										<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $r['id']; ?>">View</button>
									<?php else: ?>
										<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $r['id']; ?>">Edit</button>
										<a class="btn btn-sm btn-outline-danger" href="?action=delete&id=<?php echo $r['id']; ?>" onclick="return confirm('Delete this expense?')">Delete</a>
									<?php endif; ?>
								</td>
							</tr>
							<?php endwhile; else: ?>
							<tr><td colspan="<?php echo $user_role === 'admin' ? '7' : '6'; ?>" class="text-center text-muted">No expenses found.</td></tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
				<div class="row mt-3">
					<div class="col-md-6">
						<div class="alert alert-danger py-2 mb-2 mb-md-0">
							Total Expenses: <strong>₱ <?php echo number_format($total_expenses, 2); ?></strong>
						</div>
					</div>
					<div class="col-md-6">
						<div class="alert alert-warning py-2">
							This Month: <strong>₱ <?php echo number_format($monthly_expenses, 2); ?></strong>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<?php
// Move modals outside the table
if ($rows && mysqli_num_rows($rows) > 0) {
	mysqli_data_seek($rows, 0);
	while($r = mysqli_fetch_assoc($rows)):
?>
<div class="modal fade modern-edit-modal" id="editModal<?php echo $r['id']; ?>" tabindex="-1" aria-labelledby="editModalLabel<?php echo $r['id']; ?>" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered">
		<div class="modal-content modern-modal-content">
			<form method="post" action="" class="modern-edit-form" data-item-id="<?php echo $r['id']; ?>" <?php echo $view_mode ? 'data-view-mode="1"' : ''; ?>>
				<div class="modal-header modern-modal-header">
					<div class="modal-title-wrapper">
						<i class="bi bi-pencil-square modal-icon"></i>
						<h5 class="modal-title" id="editModalLabel<?php echo $r['id']; ?>"><?php echo $view_mode ? 'View Expense' : 'Edit Expense'; ?></h5>
					</div>
					<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
				</div>
				<div class="modal-body">
					<?php if (!$view_mode): ?>
					<input type="hidden" name="action" value="update">
					<?php endif; ?>
					<input type="hidden" name="id" value="<?php echo $r['id']; ?>">
					<div class="mb-2"><label class="form-label">Expense Name</label><input type="text" name="expense_name" class="form-control" value="<?php echo htmlspecialchars($r['expense_name']); ?>" required></div>
					<div class="mb-2"><label class="form-label">Category</label><select class="form-select" name="category">
						<?php 
						$current_category = trim(strtolower($r['category'] ?? 'other'));
						?>
						<option value="labor" <?php echo $current_category==='labor'?'selected':''; ?>>Labor</option>
						<option value="utilities" <?php echo $current_category==='utilities'?'selected':''; ?>>Utilities</option>
						<option value="equipment" <?php echo $current_category==='equipment'?'selected':''; ?>>Equipment</option>
						<option value="transport" <?php echo $current_category==='transport'?'selected':''; ?>>Transport</option>
						<option value="maintenance" <?php echo $current_category==='maintenance'?'selected':''; ?>>Maintenance</option>
						<option value="livestock" <?php echo $current_category==='livestock'?'selected':''; ?>>Livestock</option>
						<option value="crop" <?php echo $current_category==='crop'?'selected':''; ?>>Crop</option>
						<option value="inventory" <?php echo $current_category==='inventory'?'selected':''; ?>>Inventory</option>
						<option value="other" <?php echo $current_category==='other'?'selected':''; ?>>Other</option>
					</select></div>
					<div class="mb-2"><label class="form-label">Link to Crop (Optional)</label>
						<select class="form-select" name="crop_id">
							<option value="">-- None --</option>
							<?php 
							$exp_owner = $user_role === 'admin' ? ($r['created_by'] ?? $user_id) : $user_id;
							$crops_edit = mysqli_query($conn, "SELECT id, crop_name FROM crops WHERE created_by=$exp_owner ORDER BY crop_name");
							if ($crops_edit && mysqli_num_rows($crops_edit) > 0): 
								mysqli_data_seek($crops_edit, 0);
								while($c = mysqli_fetch_assoc($crops_edit)): ?>
							<option value="<?php echo $c['id']; ?>" <?php echo ($r['crop_id'] ?? null) == $c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['crop_name']); ?></option>
							<?php endwhile; endif; ?>
						</select>
					</div>
					<div class="mb-2"><label class="form-label">Link to Livestock (Optional)</label>
						<select class="form-select" name="livestock_id">
							<option value="">-- None --</option>
							<?php 
							$exp_owner = $user_role === 'admin' ? ($r['created_by'] ?? $user_id) : $user_id;
							$livestock_edit = mysqli_query($conn, "SELECT id, livestock_type FROM livestock WHERE created_by=$exp_owner ORDER BY livestock_type");
							if ($livestock_edit && mysqli_num_rows($livestock_edit) > 0): 
								mysqli_data_seek($livestock_edit, 0);
								while($l = mysqli_fetch_assoc($livestock_edit)): ?>
							<option value="<?php echo $l['id']; ?>" <?php echo ($r['livestock_id'] ?? null) == $l['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($l['livestock_type']); ?></option>
							<?php endwhile; endif; ?>
						</select>
						<small class="text-muted">Note: You can only link to either Crop OR Livestock, not both.</small>
					</div>
					<div class="mb-2"><label class="form-label">Link to Inventory Item (Optional)</label>
						<select class="form-select" name="inventory_id">
							<option value="">-- None --</option>
							<?php 
							$inventory_edit = mysqli_query($conn, "SELECT id, item_name FROM inventory WHERE created_by=$exp_owner ORDER BY item_name");
							if ($inventory_edit && mysqli_num_rows($inventory_edit) > 0): 
								mysqli_data_seek($inventory_edit, 0);
								while($inv = mysqli_fetch_assoc($inventory_edit)): ?>
							<option value="<?php echo $inv['id']; ?>" <?php echo ($r['inventory_id'] ?? null) == $inv['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($inv['item_name']); ?></option>
							<?php endwhile; endif; ?>
						</select>
					</div>
					<div class="mb-2"><label class="form-label">Link to Sale (Optional)</label>
						<select class="form-select" name="sale_id">
							<option value="">-- None --</option>
							<?php 
							$sales_edit = mysqli_query($conn, "SELECT id, product_name, date_sold FROM sales WHERE created_by=$exp_owner ORDER BY date_sold DESC");
							if ($sales_edit && mysqli_num_rows($sales_edit) > 0): 
								mysqli_data_seek($sales_edit, 0);
								while($s = mysqli_fetch_assoc($sales_edit)): ?>
							<option value="<?php echo $s['id']; ?>" <?php echo ($r['sale_id'] ?? null) == $s['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($s['product_name']); ?> - <?php echo date('M d, Y', strtotime($s['date_sold'])); ?></option>
							<?php endwhile; endif; ?>
						</select>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2"><label class="form-label">Amount (₱)</label><input type="number" step="0.01" name="amount" class="form-control" value="<?php echo htmlspecialchars($r['amount']); ?>" required></div>
						<div class="col-md-6 mb-2"><label class="form-label">Date</label><input type="date" name="expense_date" class="form-control" value="<?php echo htmlspecialchars($r['expense_date']); ?>" required></div>
					</div>
					<div class="mb-2"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"><?php echo htmlspecialchars($r['description'] ?? ''); ?></textarea></div>
				</div>
				<div class="modal-footer modern-modal-footer">
					<button type="button" class="btn btn-outline-secondary modern-cancel-btn" data-bs-dismiss="modal">
						<i class="bi bi-x-circle me-2"></i>Cancel
					</button>
					<?php if (!$view_mode): ?>
					<button type="submit" class="btn btn-success modern-save-btn">
						<i class="bi bi-check-circle me-2"></i>Save Changes
					</button>
					<?php endif; ?>
				</div>
			</form>
		</div>
	</div>
</div>
<?php
	endwhile;
}
?>
<?php if ($view_mode): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll('.modern-edit-form[data-view-mode="1"]').forEach(form => {
		form.querySelectorAll('input, select, textarea').forEach(el => {
			el.setAttribute('disabled', 'disabled');
		});
	});
});
</script>
<?php endif; ?>
<script>
document.addEventListener('DOMContentLoaded',()=>{
	initDataTable('#expensesTable');
	// Ensure newest expenses appear first (date column desc)
	if (typeof $ !== 'undefined' && $.fn.DataTable) {
		const tbl = $('#expensesTable').DataTable();
		tbl.order([[0, 'desc']]).draw();
	}
	
	// Prevent selecting both crop and livestock
	const cropSelect = document.getElementById('crop_id');
	const livestockSelect = document.getElementById('livestock_id');
	
	if (cropSelect && livestockSelect) {
		cropSelect.addEventListener('change', function() {
			if (this.value) {
				livestockSelect.value = '';
			}
		});
		
		livestockSelect.addEventListener('change', function() {
			if (this.value) {
				cropSelect.value = '';
			}
		});
	}
	
	// Modern Edit Button Handler
	document.querySelectorAll('.edit-btn').forEach(btn => {
		btn.addEventListener('click', function(e) {
			e.preventDefault();
			e.stopPropagation();
			const itemId = this.getAttribute('data-edit-id');
			const modal = document.getElementById('editModal' + itemId);
			if (modal && typeof bootstrap !== 'undefined') {
				modal.classList.add('modal-opening');
				const bsModal = new bootstrap.Modal(modal, { backdrop: true, keyboard: true, focus: true });
				bsModal.show();
				setTimeout(() => modal.classList.remove('modal-opening'), 400);
				modal.addEventListener('shown.bs.modal', function() {
					const categorySelect = this.querySelector('select[name="category"]');
					if (categorySelect) setTimeout(() => updateExpenseCategory(categorySelect), 100);
					const firstInput = this.querySelector('input[type="text"], input[type="number"], select');
					if (firstInput) setTimeout(() => firstInput.focus(), 100);
				}, { once: true });
			}
		});
	});
	
	document.querySelectorAll('.modern-edit-form input, .modern-edit-form select, .modern-edit-form textarea').forEach(input => {
		input.addEventListener('focus', function() { this.parentElement.classList.add('input-focused'); });
		input.addEventListener('blur', function() { this.parentElement.classList.remove('input-focused'); });
	});
	
	document.querySelectorAll('.modern-edit-form').forEach(form => {
		form.addEventListener('submit', function(e) {
			const saveBtn = this.querySelector('.modern-save-btn');
			if (saveBtn) {
				this.classList.add('submitting');
				saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving...';
			}
		});
	});
	
	// Same for edit modals
	document.querySelectorAll('select[name="crop_id"]').forEach(function(select) {
		const modal = select.closest('.modal');
		if (modal) {
			const livestockSelect = modal.querySelector('select[name="livestock_id"]');
			if (livestockSelect) {
				select.addEventListener('change', function() {
					if (this.value) {
						livestockSelect.value = '';
					}
				});
				livestockSelect.addEventListener('change', function() {
					if (this.value) {
						select.value = '';
					}
				});
			}
		}
	});
});
</script>
<style>
/* Enhanced Edit Button */
.btn-outline-primary {
	border: 2px solid #0d6efd;
	color: #0d6efd;
	font-weight: 600;
	padding: 0.4rem 1rem;
	border-radius: 6px;
	transition: all 0.3s ease;
	box-shadow: 0 2px 5px rgba(13, 110, 253, 0.2);
}

.btn-outline-primary:hover {
	background: linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%);
	color: white;
	border-color: #0d6efd;
	box-shadow: 0 4px 12px rgba(13, 110, 253, 0.4);
	transform: translateY(-1px);
}

.btn-outline-primary:active {
	transform: translateY(0);
	box-shadow: 0 2px 5px rgba(13, 110, 253, 0.3);
}

/* Enhanced Delete Button */
.btn-outline-danger {
	border: 2px solid #dc3545;
	color: #dc3545;
	font-weight: 600;
	padding: 0.4rem 1rem;
	border-radius: 6px;
	transition: all 0.3s ease;
	box-shadow: 0 2px 5px rgba(220, 53, 69, 0.2);
}

.btn-outline-danger:hover {
	background: linear-gradient(135deg, #dc3545 0%, #bb2d3b 100%);
	color: white;
	border-color: #dc3545;
	box-shadow: 0 4px 12px rgba(220, 53, 69, 0.4);
	transform: translateY(-1px);
}

.btn-outline-danger:active {
	transform: translateY(0);
	box-shadow: 0 2px 5px rgba(220, 53, 69, 0.3);
}

/* Enhanced CSV and PDF Buttons */
.btn-outline-secondary {
	border: 2px solid #6c757d;
	color: #6c757d;
	font-weight: 600;
	padding: 0.5rem 1.2rem;
	border-radius: 6px;
	transition: all 0.3s ease;
	box-shadow: 0 2px 5px rgba(108, 117, 125, 0.2);
}

.btn-outline-secondary:hover {
	background: linear-gradient(135deg, #6c757d 0%, #5a6268 100%);
	color: white;
	border-color: #6c757d;
	box-shadow: 0 4px 12px rgba(108, 117, 125, 0.4);
	transform: translateY(-1px);
}

.btn-outline-secondary:active {
	transform: translateY(0);
	box-shadow: 0 2px 5px rgba(108, 117, 125, 0.3);
}
</style>
<?php include __DIR__ . '/includes/footer.php'; ?>

