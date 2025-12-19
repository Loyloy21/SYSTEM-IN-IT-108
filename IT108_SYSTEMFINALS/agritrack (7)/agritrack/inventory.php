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

// DELETE INVENTORY ITEM - Must be BEFORE header.php
if ($action === 'delete') {
	if ($view_mode) {
		header('Location: inventory.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_GET['id'] ?? 0);
	if ($id > 0) {
		// Check ownership or admin
		$check = mysqli_query($conn, "SELECT item_name, created_by FROM inventory WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				$item_name = $row['item_name'];
				mysqli_query($conn, "DELETE FROM inventory WHERE id=$id");
				log_audit($conn, $user_id, 'DELETE', 'inventory', $id, "Deleted inventory item: $item_name");
			}
		}
	}
	header('Location: inventory.php?deleted=1'); exit;
}

// DELETE SCHEDULE - Must be BEFORE header.php
if ($action === 'delete_schedule') {
	if ($view_mode) {
		header('Location: inventory.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_GET['id'] ?? 0);
	$user_id = intval($_SESSION['user_id'] ?? 0);
	if ($id > 0) {
		mysqli_query($conn, "DELETE FROM inventory_schedules WHERE id=$id AND created_by=$user_id");
		log_audit($conn, $user_id, 'DELETE', 'inventory_schedules', $id, "Deleted scheduled deduction");
	}
	header('Location: inventory.php'); exit;
}

// Handle all other actions that require redirects BEFORE including header.php

// Check if item exists (for AJAX)
if ($action === 'check_item' && isset($_GET['item_name'])) {
	$item_name = mysqli_real_escape_string($conn, trim($_GET['item_name'] ?? ''));
	$where_clause = ($user_role === 'admin') 
		? "WHERE LOWER(item_name) = LOWER('$item_name')"
		: "WHERE LOWER(item_name) = LOWER('$item_name') AND created_by = $user_id";
	$check = mysqli_query($conn, "SELECT id, item_name, quantity, unit FROM inventory $where_clause LIMIT 1");
	
	header('Content-Type: application/json');
	if ($check && mysqli_num_rows($check) > 0) {
		$row = mysqli_fetch_assoc($check);
		echo json_encode([
			'exists' => true,
			'item_name' => $row['item_name'],
			'quantity' => $row['quantity'],
			'unit' => $row['unit']
		]);
	} else {
		echo json_encode(['exists' => false]);
	}
	exit;
}

// CREATE NEW ITEM
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if ($view_mode) {
		header('Location: inventory.php?user_id=' . $view_user_id);
		exit;
	}
	$item_name = trim($_POST['item_name'] ?? '');
	$category = trim($_POST['category'] ?? 'General');
	$quantity = floatval($_POST['quantity'] ?? 0);
	$reorder_level = intval($_POST['reorder_level'] ?? 10);
	$unit = trim($_POST['unit'] ?? 'pcs');
	$expiry_date = !empty($_POST['expiry_date']) ? mysqli_real_escape_string($conn, $_POST['expiry_date']) : null;
	
	// Cost and supplier fields
	$cost_per_unit_raw = isset($_POST['cost_per_unit']) ? trim($_POST['cost_per_unit']) : '';
	$cost_per_unit = null;
	if ($cost_per_unit_raw !== '' && $cost_per_unit_raw !== null) {
		$cost_val = floatval($cost_per_unit_raw);
		if ($cost_val > 0) {
			$cost_per_unit = $cost_val;
		}
	}
	
	$supplier_name_raw = isset($_POST['supplier_name']) ? trim($_POST['supplier_name']) : '';
	$supplier_name = ($supplier_name_raw !== '') ? mysqli_real_escape_string($conn, $supplier_name_raw) : null;
	
	// Get supplier_id and address from suppliers table
	$supplier_id = null;
	$supplier_address = null;
	if ($supplier_name) {
		$supplier_check = mysqli_query($conn, "SELECT id, address FROM suppliers WHERE supplier_name = '" . mysqli_real_escape_string($conn, $supplier_name) . "' " . ($user_role === 'admin' ? '' : "AND created_by = $user_id") . " LIMIT 1");
		if ($supplier_check && ($supplier_row = mysqli_fetch_assoc($supplier_check))) {
			$supplier_id = intval($supplier_row['id']);
			$supplier_address = $supplier_row['address'];
		}
	}
	
	$purchase_date_raw = isset($_POST['purchase_date']) ? trim($_POST['purchase_date']) : '';
	$purchase_date = ($purchase_date_raw !== '') ? mysqli_real_escape_string($conn, $purchase_date_raw) : null;
	
	$errors = [];
	
	if ($item_name === '') {
		$errors[] = 'Item name is required.';
	}
		
		if ($quantity <= 0) {
			$errors[] = 'Quantity must be greater than zero.';
		}
	
		if ($unit === '') {
			$errors[] = 'Unit is required.';
		}
		
	// Check if item already exists
		$where_clause = ($user_role === 'admin')
			? "WHERE LOWER(item_name) = LOWER('" . mysqli_real_escape_string($conn, $item_name) . "')"
			: "WHERE LOWER(item_name) = LOWER('" . mysqli_real_escape_string($conn, $item_name) . "') AND created_by = $user_id";
	$existing = mysqli_query($conn, "SELECT id FROM inventory $where_clause LIMIT 1");
	if ($existing && mysqli_num_rows($existing) > 0) {
		$errors[] = 'Item already exists. Please use a different name or edit the existing item.';
			}
			
	// CREATE NEW ITEM
	if (empty($errors)) {
		$expiry_sql = $expiry_date ? "'" . mysqli_real_escape_string($conn, $expiry_date) . "'" : 'NULL';
		$cost_sql = ($cost_per_unit !== null && $cost_per_unit > 0) ? $cost_per_unit : 'NULL';
		$supplier_sql = $supplier_name ? "'" . mysqli_real_escape_string($conn, $supplier_name) . "'" : 'NULL';
		$supplier_id_sql = $supplier_id ? $supplier_id : 'NULL';
		$purchase_sql = $purchase_date ? "'" . mysqli_real_escape_string($conn, $purchase_date) . "'" : 'NULL';
		
		$sql = "INSERT INTO inventory (item_name, category, quantity, reorder_level, unit, expiry_date, cost_per_unit, supplier_name, supplier_id, purchase_date, created_by, updated_at) VALUES ('" . mysqli_real_escape_string($conn, $item_name) . "', '" . mysqli_real_escape_string($conn, $category) . "', $quantity, $reorder_level, '" . mysqli_real_escape_string($conn, $unit) . "', $expiry_sql, $cost_sql, $supplier_sql, $supplier_id_sql, $purchase_sql, $user_id, NOW())";
		
			if (mysqli_query($conn, $sql)) {
				$inventory_id = mysqli_insert_id($conn);
				log_audit($conn, $user_id, 'CREATE', 'inventory', $inventory_id, "Created inventory item: $item_name");
				create_notification($conn, $user_id, "📦 Inventory item added: $item_name ($quantity $unit)");
				
				// Check if low stock when creating
				if ($quantity <= $reorder_level && $quantity > 0) {
					create_notification($conn, $user_id, "⚠️ Low Stock: $item_name is low ($quantity remaining, reorder level: $reorder_level)");
				}
				
				// Auto-create expense if cost_per_unit is provided
				if ($cost_per_unit !== null && $cost_per_unit > 0 && $quantity > 0) {
					$total_cost = $cost_per_unit * $quantity;
					$expense_date = $purchase_date ? $purchase_date : date('Y-m-d');
					$expense_name = "Purchase: " . $item_name . " (" . $quantity . " " . $unit . ")";
					$expense_desc = "Inventory purchase";
					if ($supplier_name) {
						$expense_desc .= " from " . $supplier_name;
					if ($supplier_address) {
						$expense_desc .= " (" . $supplier_address . ")";
					}
					}
					$expense_desc .= ". Cost: ₱" . number_format($cost_per_unit, 2) . " per " . $unit . " × " . $quantity . " = ₱" . number_format($total_cost, 2);
					
					$expense_sql = "INSERT INTO expenses (expense_name, category, amount, expense_date, description, inventory_id, created_by, created_at) VALUES (
						'" . mysqli_real_escape_string($conn, $expense_name) . "',
						'inventory',
						$total_cost,
						'$expense_date',
						'" . mysqli_real_escape_string($conn, $expense_desc) . "',
						$inventory_id,
						$user_id,
						NOW()
					)";
				
					mysqli_query($conn, $expense_sql);
				}
				
				$success_param = ($cost_per_unit !== null && $cost_per_unit > 0) ? 'success=1&expense=1' : 'success=1';
				header('Location: inventory.php?' . $success_param);
			} else {
				$error = urlencode('Failed to save inventory item: ' . mysqli_error($conn));
				header("Location: inventory.php?error=$error");
		}
		exit;
	}
	
	if (!empty($errors)) {
		$error = urlencode(implode(' ', $errors));
		header("Location: inventory.php?error=$error");
		exit;
	}
	header('Location: inventory.php'); exit;
}

// UPDATE ITEM
if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if ($view_mode) {
		header('Location: inventory.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_POST['id'] ?? 0);
	$item_name = trim($_POST['item_name'] ?? '');
	$category = trim($_POST['category'] ?? 'General');
	$quantity = floatval($_POST['quantity'] ?? 0);
	$reorder_level = intval($_POST['reorder_level'] ?? 10);
	$unit = trim($_POST['unit'] ?? 'pcs');
	$expiry_date = !empty($_POST['expiry_date']) ? mysqli_real_escape_string($conn, $_POST['expiry_date']) : null;
	$cost_per_unit = !empty($_POST['cost_per_unit']) ? floatval($_POST['cost_per_unit']) : null;
	$supplier_name = !empty($_POST['supplier_name']) ? mysqli_real_escape_string($conn, trim($_POST['supplier_name'])) : null;
	$purchase_date = !empty($_POST['purchase_date']) ? mysqli_real_escape_string($conn, $_POST['purchase_date']) : null;
	
	// Get supplier_id from suppliers table
	$supplier_id = null;
	if ($supplier_name) {
		$supplier_check = mysqli_query($conn, "SELECT id FROM suppliers WHERE supplier_name = '" . mysqli_real_escape_string($conn, $supplier_name) . "' " . ($user_role === 'admin' ? '' : "AND created_by = $user_id") . " LIMIT 1");
		if ($supplier_check && ($supplier_row = mysqli_fetch_assoc($supplier_check))) {
			$supplier_id = intval($supplier_row['id']);
		}
	}
	
	if ($id > 0 && $item_name !== '') {
		$where_clause = ($user_role === 'admin') ? "WHERE id=$id" : "WHERE id=$id AND created_by=$user_id";
		$expiry_sql = $expiry_date ? "'$expiry_date'" : 'NULL';
		$cost_sql = ($cost_per_unit !== null && $cost_per_unit > 0) ? $cost_per_unit : 'NULL';
		$supplier_sql = $supplier_name ? "'$supplier_name'" : 'NULL';
		$supplier_id_sql = $supplier_id ? $supplier_id : 'NULL';
		$purchase_sql = $purchase_date ? "'$purchase_date'" : 'NULL';
		
		// Check current quantity before update for low stock notification
		$current_check = mysqli_query($conn, "SELECT quantity, reorder_level FROM inventory WHERE id=$id");
		$current_qty = 0;
		if ($current_check && ($current_row = mysqli_fetch_assoc($current_check))) {
			$current_qty = floatval($current_row['quantity'] ?? 0);
		}
		
		$sql = "UPDATE inventory SET item_name='" . mysqli_real_escape_string($conn, $item_name) . "', category='" . mysqli_real_escape_string($conn, $category) . "', quantity=$quantity, reorder_level=$reorder_level, unit='" . mysqli_real_escape_string($conn, $unit) . "', expiry_date=$expiry_sql, cost_per_unit=$cost_sql, supplier_name=$supplier_sql, supplier_id=$supplier_id_sql, purchase_date=$purchase_sql, updated_at=NOW() $where_clause";
		mysqli_query($conn, $sql);
		log_audit($conn, $user_id, 'UPDATE', 'inventory', $id, "Updated inventory item: $item_name");
		create_notification($conn, $user_id, "✏️ Inventory item updated: $item_name");
		
		// Check if low stock after update
		if ($quantity <= $reorder_level && $quantity > 0) {
			create_notification($conn, $user_id, "⚠️ Low Stock: $item_name is now low ($quantity remaining, reorder level: $reorder_level)");
		}
	}
	header('Location: inventory.php?updated=1'); exit;
}

// DEDUCT/USE ITEM
if ($action === 'deduct' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if ($view_mode) {
		header('Location: inventory.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_POST['id'] ?? 0);
	$deduct_qty = floatval($_POST['deduct_quantity'] ?? 0);
	$usage_notes = mysqli_real_escape_string($conn, trim($_POST['usage_notes'] ?? ''));
	
	if ($id > 0 && $deduct_qty > 0) {
		$check = mysqli_query($conn, "SELECT quantity, item_name, unit, reorder_level FROM inventory WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			$current_qty = floatval($row['quantity']);
			$new_qty = max(0, $current_qty - $deduct_qty);
			
			mysqli_query($conn, "UPDATE inventory SET quantity = $new_qty, updated_at = NOW() WHERE id = $id");
			
			// Track usage
			$today = date('Y-m-d');
			mysqli_query($conn, "
				INSERT INTO inventory_usage (inventory_id, quantity_used, usage_type, usage_date, usage_notes, created_by, created_at)
				VALUES ($id, $deduct_qty, 'manual', '$today', '" . mysqli_real_escape_string($conn, $usage_notes) . "', $user_id, NOW())
			");
			
			log_audit($conn, $user_id, 'UPDATE', 'inventory', $id, "Deducted $deduct_qty from {$row['item_name']}");
			
			// Create notification if low stock
			if ($new_qty <= floatval($row['reorder_level'] ?? 10)) {
				create_notification($conn, $user_id, "⚠️ Low Stock: {$row['item_name']} is now low ($new_qty remaining)");
			}
		}
	}
	header('Location: inventory.php?deducted=1'); exit;
}


// ADD STOCK TO EXISTING ITEM
if ($action === 'add_stock' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if ($view_mode) {
		header('Location: inventory.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_POST['id'] ?? 0);
	$add_quantity = floatval($_POST['add_quantity'] ?? 0);
	$cost_per_unit = !empty($_POST['add_cost_per_unit']) ? floatval($_POST['add_cost_per_unit']) : null;
	$supplier_name = !empty($_POST['add_supplier_name']) ? mysqli_real_escape_string($conn, trim($_POST['add_supplier_name'])) : null;
	$purchase_date = !empty($_POST['add_purchase_date']) ? mysqli_real_escape_string($conn, $_POST['add_purchase_date']) : null;
	
	// Get supplier_id and address from suppliers table
	$supplier_id = null;
	$supplier_address = null;
				if ($supplier_name) {
		$supplier_check = mysqli_query($conn, "SELECT id, address FROM suppliers WHERE supplier_name = '" . mysqli_real_escape_string($conn, $supplier_name) . "' " . ($user_role === 'admin' ? '' : "AND created_by = $user_id") . " LIMIT 1");
		if ($supplier_check && ($supplier_row = mysqli_fetch_assoc($supplier_check))) {
			$supplier_id = intval($supplier_row['id']);
			$supplier_address = $supplier_row['address'];
		}
	}
	
	if ($id > 0 && $add_quantity > 0) {
		$check = mysqli_query($conn, "SELECT quantity, item_name, unit, cost_per_unit, reorder_level FROM inventory WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			$current_qty = floatval($row['quantity']);
			$reorder_level = floatval($row['reorder_level'] ?? 10);
			$new_qty = $current_qty + $add_quantity;
			$was_low_stock = $current_qty <= $reorder_level;
			$now_above_reorder = $new_qty > $reorder_level;
			
			// Update quantity
			mysqli_query($conn, "UPDATE inventory SET quantity = $new_qty, updated_at = NOW() WHERE id = $id");
			
			// If cost is provided, create expense record
			if ($cost_per_unit !== null && $cost_per_unit > 0) {
				$total_cost = $cost_per_unit * $add_quantity;
				$expense_date = $purchase_date ? $purchase_date : date('Y-m-d');
				$expense_name = "Restock: " . $row['item_name'] . " (+" . $add_quantity . " " . $row['unit'] . ")";
				$expense_desc = "Inventory restock";
				if ($supplier_name) {
					$expense_desc .= " from " . $supplier_name;
					if ($supplier_address) {
						$expense_desc .= " (" . $supplier_address . ")";
				}
				}
				$expense_desc .= ". Cost: ₱" . number_format($cost_per_unit, 2) . " per " . $row['unit'] . " × " . $add_quantity . " = ₱" . number_format($total_cost, 2);
				
				$expense_sql = "INSERT INTO expenses (expense_name, category, amount, expense_date, description, inventory_id, created_by, created_at) VALUES (
					'" . mysqli_real_escape_string($conn, $expense_name) . "',
					'inventory',
					$total_cost,
					'$expense_date',
					'" . mysqli_real_escape_string($conn, $expense_desc) . "',
					$id,
					$user_id,
					NOW()
				)";
				mysqli_query($conn, $expense_sql);
			}
			
			// Update cost_per_unit if provided (optional - only if different from current)
			if ($cost_per_unit !== null && $cost_per_unit > 0) {
				// Update cost_per_unit if current is NULL or 0, or if user wants to update
				$current_cost = floatval($row['cost_per_unit'] ?? 0);
				if ($current_cost == 0 || $current_cost != $cost_per_unit) {
					// Calculate weighted average or use new cost
					// For simplicity, if current cost exists, we keep it; otherwise update
					if ($current_cost == 0) {
						mysqli_query($conn, "UPDATE inventory SET cost_per_unit = $cost_per_unit WHERE id = $id");
					}
				}
			}
			
			// Update supplier and purchase date if provided
			if ($supplier_name) {
				$supplier_id_sql = $supplier_id ? $supplier_id : 'NULL';
				mysqli_query($conn, "UPDATE inventory SET supplier_name = '" . mysqli_real_escape_string($conn, $supplier_name) . "', supplier_id = $supplier_id_sql WHERE id = $id");
			}
			if ($purchase_date) {
				mysqli_query($conn, "UPDATE inventory SET purchase_date = '$purchase_date' WHERE id = $id");
			}
			
			// Check if stock was low and now above reorder level - create notification
			if ($was_low_stock && $now_above_reorder && $reorder_level > 0) {
				create_notification($conn, $user_id, "✅ Stock Restocked: {$row['item_name']} is now above reorder level ($new_qty available, reorder: $reorder_level)");
			}
			
			log_audit($conn, $user_id, 'UPDATE', 'inventory', $id, "Added $add_quantity to {$row['item_name']}" . ($cost_per_unit ? " (Cost: ₱" . number_format($cost_per_unit * $add_quantity, 2) . ")" : ""));
		}
	}
	$success_param = ($cost_per_unit !== null && $cost_per_unit > 0) ? 'stock_added=1&expense=1' : 'stock_added=1';
	header('Location: inventory.php?' . $success_param); exit;
}

// CREATE SCHEDULE
if ($action === 'create_schedule' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if ($view_mode) {
		header('Location: inventory.php?user_id=' . $view_user_id);
		exit;
	}
	$inventory_id = intval($_POST['inventory_id'] ?? 0);
	$deduct_quantity = floatval($_POST['deduct_quantity'] ?? 0);
	$schedule_type = mysqli_real_escape_string($conn, $_POST['schedule_type'] ?? 'daily');
	$start_date = mysqli_real_escape_string($conn, $_POST['start_date'] ?? date('Y-m-d'));
	$end_date = !empty($_POST['end_date']) ? mysqli_real_escape_string($conn, $_POST['end_date']) : null;
	$usage_notes = mysqli_real_escape_string($conn, trim($_POST['usage_notes'] ?? ''));
	
	if ($inventory_id > 0 && $deduct_quantity > 0) {
		$end_date_sql = $end_date ? "'$end_date'" : 'NULL';
		$sql = "INSERT INTO inventory_schedules (inventory_id, deduct_quantity, schedule_type, start_date, end_date, usage_notes, created_by, created_at) VALUES ($inventory_id, $deduct_quantity, '$schedule_type', '$start_date', $end_date_sql, '$usage_notes', $user_id, NOW())";
		mysqli_query($conn, $sql);
		log_audit($conn, $user_id, 'CREATE', 'inventory_schedules', mysqli_insert_id($conn), "Created scheduled deduction");
	}
	header('Location: inventory.php?schedule_created=1'); exit;
}

// TOGGLE SCHEDULE (Activate/Deactivate)
if ($action === 'toggle_schedule') {
	if ($view_mode) {
		header('Location: inventory.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_GET['id'] ?? 0);
	$user_id = intval($_SESSION['user_id'] ?? 0);
	if ($id > 0) {
		$check = mysqli_query($conn, "SELECT is_active FROM inventory_schedules WHERE id=$id AND created_by=$user_id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			$new_status = $row['is_active'] ? 0 : 1;
			mysqli_query($conn, "UPDATE inventory_schedules SET is_active=$new_status WHERE id=$id");
		}
	}
	header('Location: inventory.php'); exit;
}

// Now include header.php after all redirects are handled
include __DIR__ . '/includes/header.php';

// Fetch inventory items with supplier details
if ($user_role === 'admin') {
	$where_clause = ($view_mode && $view_user_id > 0) ? "WHERE i.created_by = $view_user_id" : '';
} else {
	$where_clause = "WHERE i.created_by = $user_id";
}
$rows = mysqli_query($conn, "SELECT i.*, 
	s.id AS supplier_table_id,
	s.supplier_name AS supplier_name_from_table,
	s.address AS supplier_address,
	s.phone AS supplier_phone,
	s.email AS supplier_email,
	CASE 
		WHEN i.expiry_date IS NOT NULL AND i.expiry_date < CURDATE() THEN 'expired'
		WHEN i.expiry_date IS NOT NULL AND i.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'expiring_soon'
		ELSE 'ok'
	END AS expiry_status
	FROM inventory i
	LEFT JOIN suppliers s ON i.supplier_id = s.id
	$where_clause ORDER BY i.id DESC");

$success_msg = '';
$error_msg = '';
if (isset($_GET['success']) && $_GET['success'] == '1') {
	if (isset($_GET['expense']) && $_GET['expense'] == '1') {
		$success_msg = 'Inventory item saved! Expense record automatically created.';
	} else {
		$success_msg = 'Inventory item saved!';
	}
}
if (isset($_GET['updated']) && $_GET['updated'] == '1') {
	$success_msg = 'Inventory item updated successfully!';
}
if (isset($_GET['deducted']) && $_GET['deducted'] == '1') {
		$success_msg = 'Inventory item deducted successfully!';
	}
if (isset($_GET['deleted']) && $_GET['deleted'] == '1') {
	$success_msg = 'Inventory item deleted successfully!';
}
	if (isset($_GET['schedule_created']) && $_GET['schedule_created'] == '1') {
		$success_msg = 'Scheduled deduction created successfully!';
	}
if (isset($_GET['stock_added']) && $_GET['stock_added'] == '1') {
		if (isset($_GET['expense']) && $_GET['expense'] == '1') {
		$success_msg = 'Stock added successfully! Expense record automatically created.';
		} else {
		$success_msg = 'Stock added successfully!';
		}
	}
	if (isset($_GET['error'])) {
		$error_msg = htmlspecialchars(urldecode($_GET['error']));
	}

// Get scheduled deductions for current user
$schedules = mysqli_query($conn, "
	SELECT s.*, i.item_name, i.quantity AS current_qty, i.unit
	FROM inventory_schedules s
	JOIN inventory i ON s.inventory_id = i.id
	WHERE s.created_by = $user_id
	ORDER BY s.is_active DESC, s.start_date DESC
");

// Get suppliers list for dropdowns
$suppliers_list = mysqli_query($conn, "
	SELECT id, supplier_name, category, phone, email
	FROM suppliers
	WHERE is_active = 1
	" . ($user_role === 'admin' ? '' : "AND created_by = $user_id") . "
	ORDER BY supplier_name ASC
");

// Get usage history for inventory items
$usage_history = [];
if ($rows && mysqli_num_rows($rows) > 0) {
	mysqli_data_seek($rows, 0);
	while($r = mysqli_fetch_assoc($rows)) {
		$inv_id = $r['id'];
		$usage = mysqli_query($conn, "
			SELECT u.*, 
				c.crop_name, 
				l.livestock_type,
				fi.input_name AS farm_input_name
			FROM inventory_usage u
			LEFT JOIN crops c ON u.related_crop_id = c.id
			LEFT JOIN livestock l ON u.related_livestock_id = l.id
			LEFT JOIN farm_inputs fi ON u.related_farm_input_id = fi.id
			WHERE u.inventory_id = $inv_id
			ORDER BY u.usage_date DESC, u.created_at DESC
			LIMIT 10
		");
		$usage_history[$inv_id] = $usage;
	}
	mysqli_data_seek($rows, 0);
}
?>

<?php if ($success_msg): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
	<i class="bi bi-check-circle me-2"></i><?php echo htmlspecialchars($success_msg); ?>
	<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>
<?php if ($error_msg): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
	<i class="bi bi-exclamation-triangle me-2"></i><?php echo $error_msg; ?>
	<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<div class="row g-4">
	<div class="<?php echo $view_mode ? 'col-12' : 'col-lg-4 col-xl-4'; ?>">
		<?php if ($view_mode): ?>
		<div class="alert alert-info shadow-sm">
			<i class="bi bi-eye me-2"></i>
			<strong>View Only Mode:</strong> You are viewing this farmer's inventory. Adding, editing, or scheduling deductions is disabled.
		</div>
		<?php else: ?>
		<div class="card shadow-sm">
			<div class="card-header bg-primary text-white">
				<h5 class="mb-0"><i class="bi bi-plus-circle me-2"></i>Add Inventory Item</h5>
			</div>
			<div class="card-body" style="padding: 1.5rem;">
			<form method="post" action="" id="addInventoryForm">
				<input type="hidden" name="action" value="create">
				
				<div class="mb-4">
					<label class="form-label fw-semibold mb-2">Item Name <span class="text-danger">*</span></label>
					<input type="text" name="item_name" id="item_name_input" class="form-control form-control-lg" required autocomplete="off" placeholder="Enter item name">
				</div>
				
				<div class="mb-4">
					<label class="form-label fw-semibold mb-2">Category <span class="text-danger">*</span></label>
					<select name="category" id="inventory_category" class="form-select form-select-lg" required onchange="filterSuppliersByCategory('supplier_name')">
								<option value="">-- Select Category --</option>
								<option value="Seed">Seed</option>
								<option value="Fertilizer">Fertilizer</option>
								<option value="Pesticide">Pesticide</option>
								<option value="Feed">Feed</option>
								<option value="Compost">Compost</option>
								<option value="Chemical">Chemical</option>
								<option value="Equipment">Equipment</option>
								<option value="Tool">Tool</option>
								<option value="Other">Other</option>
							</select>
						</div>
				
				<div class="row g-3 mb-4">
					<div class="col-6">
						<label class="form-label fw-semibold mb-2">Quantity <span class="text-danger">*</span></label>
						<input type="number" step="0.01" name="quantity" class="form-control form-control-lg" value="1" min="0.01" required>
						</div>
					<div class="col-6">
						<label class="form-label fw-semibold mb-2">Unit <span class="text-danger">*</span></label>
						<select name="unit" class="form-select form-select-lg" required>
								<option value="kg">kg</option>
								<option value="g">g</option>
								<option value="bags">bags</option>
								<option value="pcs">pcs</option>
								<option value="liters">liters</option>
								<option value="ml">ml</option>
								<option value="boxes">boxes</option>
								<option value="sacks">sacks</option>
							</select>
						</div>
					</div>
				
				<div class="mb-4">
					<label class="form-label fw-semibold mb-2">Price per Unit
								<span class="badge bg-success ms-1" style="font-size: 0.7rem;">Auto Expense</span>
							</label>
					<div class="input-group input-group-lg">
								<span class="input-group-text bg-success text-white">₱</span>
						<input type="number" step="0.01" name="cost_per_unit" id="cost_per_unit" class="form-control" placeholder="0.00" min="0" oninput="calculateTotalCost()">
							</div>
					<small class="text-muted d-block mt-2">
								<span id="total_cost_display" class="text-success fw-bold" style="display: none;">
									Total Cost: ₱<span id="total_cost_value">0.00</span> (will be added to expenses)
								</span>
								<span id="no_price_hint" class="text-muted">Enter price to auto-create expense</span>
							</small>
						</div>
				
				<div class="mb-4">
					<label class="form-label fw-semibold mb-2">Supplier Name</label>
					<select name="supplier_name" id="supplier_name" class="form-select form-select-lg">
								<option value="">-- Select Supplier --</option>
								<?php 
								if ($suppliers_list && mysqli_num_rows($suppliers_list) > 0) {
									mysqli_data_seek($suppliers_list, 0);
									while($sup = mysqli_fetch_assoc($suppliers_list)): 
									$sup_category = $sup['category'] ?? '';
								?>
								<option value="<?php echo htmlspecialchars($sup['supplier_name']); ?>" 
									data-category="<?php echo htmlspecialchars($sup_category); ?>">
									<?php echo htmlspecialchars($sup['supplier_name']); ?>
									<?php if ($sup_category): ?>
										(<?php echo htmlspecialchars($sup_category); ?>)
									<?php endif; ?>
								</option>
								<?php 
									endwhile;
									mysqli_data_seek($suppliers_list, 0);
								}
								?>
							</select>
					<small class="text-muted d-block mt-2">
						<a href="suppliers.php" target="_blank" class="text-decoration-none">
							<i class="bi bi-plus-circle"></i> Add New Supplier
						</a>
					</small>
						</div>
				
				<div class="mb-4">
					<label class="form-label fw-semibold mb-2">Purchase Date</label>
					<input type="date" name="purchase_date" class="form-control form-control-lg" value="<?php echo date('Y-m-d'); ?>">
						</div>
				
				<div class="row g-3 mb-4">
					<div class="col-6">
						<label class="form-label fw-semibold mb-2">Reorder Level</label>
						<input type="number" name="reorder_level" class="form-control form-control-lg" value="10" min="0">
						<small class="text-muted d-block mt-2">Alert when stock reaches this level</small>
					</div>
					<div class="col-6">
						<label class="form-label fw-semibold mb-2">Expiry Date (Optional)</label>
						<input type="date" name="expiry_date" class="form-control form-control-lg">
						<small class="text-muted d-block mt-2">For fertilizers, chemicals, feeds</small>
						</div>
						</div>
				
				<button type="submit" class="btn btn-success w-100 btn-lg py-3" style="font-size: 1.1rem; font-weight: 600;">
					<i class="bi bi-plus-circle me-2"></i>Add New Item
				</button>
			</form>
					</div>
				</div>
				
		<!-- Add Stock to Existing Item Card -->
		<div class="card shadow-sm mt-4">
			<div class="card-header bg-success text-white">
				<h5 class="mb-0"><i class="bi bi-plus-circle me-2"></i>Add Stock to Existing Item</h5>
					</div>
			<div class="card-body" style="padding: 1.5rem;">
			<form method="post" action="" id="addStockForm">
				<input type="hidden" name="action" value="add_stock">
				<input type="hidden" name="id" id="add_stock_item_id">
				
				<div class="mb-4">
					<label class="form-label fw-semibold mb-2">Select Item <span class="text-danger">*</span></label>
					<select name="item_select" id="item_select" class="form-select form-select-lg" required onchange="selectItemForAddStock()">
						<option value="">-- Select Item to Add Stock --</option>
						<?php 
						if ($rows && mysqli_num_rows($rows) > 0) {
							mysqli_data_seek($rows, 0);
							while($item = mysqli_fetch_assoc($rows)): 
						?>
						<option value="<?php echo $item['id']; ?>" 
							data-name="<?php echo htmlspecialchars($item['item_name']); ?>"
							data-qty="<?php echo $item['quantity']; ?>"
							data-unit="<?php echo htmlspecialchars($item['unit']); ?>">
							<?php echo htmlspecialchars($item['item_name']); ?> (Current: <?php echo $item['quantity']; ?> <?php echo htmlspecialchars($item['unit']); ?>)
						</option>
						<?php 
							endwhile;
							mysqli_data_seek($rows, 0);
						}
						?>
					</select>
				</div>
				
				<div id="addStockFields" style="display: none;">
					<div class="alert alert-info mb-4">
						<strong id="selected_item_name"></strong><br>
						<small>Current Quantity: <span id="selected_item_qty"></span> <span id="selected_item_unit"></span></small>
					</div>
					
					<div class="mb-4">
						<label class="form-label fw-semibold mb-2">Quantity to Add <span class="text-danger">*</span></label>
						<input type="number" step="0.01" name="add_quantity" id="add_quantity_input" class="form-control form-control-lg" required min="0.01" value="1" oninput="calculateAddStockTotal()">
						<small class="text-muted d-block mt-2">Amount to add to current stock</small>
					</div>
					
					<div class="mb-4">
						<label class="form-label fw-semibold mb-2">Price per Unit
							<span class="badge bg-success ms-1" style="font-size: 0.7rem;">Auto Expense</span>
						</label>
						<div class="input-group input-group-lg">
							<span class="input-group-text bg-success text-white">₱</span>
							<input type="number" step="0.01" name="add_cost_per_unit" id="add_cost_per_unit" class="form-control" placeholder="0.00" min="0" oninput="calculateAddStockTotal()">
						</div>
						<small class="text-muted d-block mt-2">
							<span id="add_total_display" class="text-success fw-bold" style="display: none;">
								Total Cost: ₱<span id="add_total_value">0.00</span> (will be added to expenses)
							</span>
							<span id="add_no_price_hint" class="text-muted">Enter price to auto-create expense</span>
						</small>
					</div>
					
					<div class="row g-3 mb-4">
						<div class="col-6">
							<label class="form-label fw-semibold mb-2">Supplier Name (Optional)</label>
							<select name="add_supplier_name" id="add_supplier_name" class="form-select form-select-lg">
								<option value="">-- Select Supplier --</option>
								<?php 
								if ($suppliers_list && mysqli_num_rows($suppliers_list) > 0) {
									mysqli_data_seek($suppliers_list, 0);
									while($sup = mysqli_fetch_assoc($suppliers_list)): 
									$sup_category = $sup['category'] ?? '';
								?>
								<option value="<?php echo htmlspecialchars($sup['supplier_name']); ?>" 
									data-category="<?php echo htmlspecialchars($sup_category); ?>">
									<?php echo htmlspecialchars($sup['supplier_name']); ?>
									<?php if ($sup_category): ?>
										(<?php echo htmlspecialchars($sup_category); ?>)
									<?php endif; ?>
								</option>
								<?php 
									endwhile;
									mysqli_data_seek($suppliers_list, 0);
								}
								?>
							</select>
							<small class="text-muted d-block mt-2">
								<a href="suppliers.php" target="_blank" class="text-decoration-none">
									<i class="bi bi-plus-circle"></i> Add New Supplier
								</a>
							</small>
						</div>
						<div class="col-6">
							<label class="form-label fw-semibold mb-2">Purchase Date (Optional)</label>
							<input type="date" name="add_purchase_date" class="form-control form-control-lg" value="<?php echo date('Y-m-d'); ?>">
						</div>
					</div>
					
					<div class="alert alert-success mb-4">
					<i class="bi bi-info-circle me-2"></i>
						After adding, new quantity will be: <strong id="new_qty_display">0</strong> <span id="new_qty_unit"></span>
				</div>
					
					<button type="submit" class="btn btn-success w-100 btn-lg py-3" style="font-size: 1.1rem; font-weight: 600;">
						<i class="bi bi-check-circle me-2"></i>Add Stock
				</button>
				</div>
			</form>
			</div>
		</div>
		
		<!-- Scheduled Deductions Card -->
		<div class="card shadow-sm mt-3">
			<div class="card-header bg-info text-white">
				<h6 class="mb-0"><i class="bi bi-clock-history me-2"></i>Scheduled Deductions</h6>
			</div>
			<div class="card-body">
			<?php if ($schedules && mysqli_num_rows($schedules) > 0): ?>
			<div class="list-group">
				<?php mysqli_data_seek($schedules, 0); while($s = mysqli_fetch_assoc($schedules)): ?>
				<div class="list-group-item">
					<div class="d-flex justify-content-between align-items-start">
						<div>
							<h6 class="mb-1"><?php echo htmlspecialchars($s['item_name']); ?></h6>
							<small class="text-muted">
								<?php echo $s['deduct_quantity']; ?> <?php echo htmlspecialchars($s['unit']); ?> 
								<?php echo ucfirst($s['schedule_type']); ?>ly
								<?php if ($s['usage_notes']): ?>
									- <?php echo htmlspecialchars($s['usage_notes']); ?>
								<?php endif; ?>
							</small>
							<br>
							<small class="text-muted">
								Start: <?php echo date('M d, Y', strtotime($s['start_date'])); ?>
								<?php if ($s['end_date']): ?>
									| End: <?php echo date('M d, Y', strtotime($s['end_date'])); ?>
								<?php endif; ?>
								<?php if ($s['last_deducted']): ?>
									| Last: <?php echo date('M d, Y', strtotime($s['last_deducted'])); ?>
								<?php endif; ?>
							</small>
						</div>
						<div>
							<?php if ($s['is_active']): ?>
								<span class="badge bg-success me-1">Active</span>
								<a href="?action=toggle_schedule&id=<?php echo $s['id']; ?>" class="btn btn-sm btn-outline-warning" title="Pause">Pause</a>
							<?php else: ?>
								<span class="badge bg-secondary me-1">Paused</span>
								<a href="?action=toggle_schedule&id=<?php echo $s['id']; ?>" class="btn btn-sm btn-outline-success" title="Resume">Resume</a>
							<?php endif; ?>
							<a href="?action=delete_schedule&id=<?php echo $s['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this schedule?')" title="Delete">Delete</a>
						</div>
					</div>
				</div>
				<?php endwhile; ?>
			</div>
			<?php else: ?>
			<p class="text-muted small mb-0">No scheduled deductions yet. Click "Schedule" button on an item to set up automatic daily/weekly/monthly deductions.</p>
			<?php endif; ?>
			</div>
		</div>
	</div>
	<?php endif; ?>
	<div class="<?php echo $view_mode ? 'col-12' : 'col-lg-8 col-xl-8'; ?>">
		<div class="card shadow-sm">
			<div class="card-body">
				<h5 class="mb-3">Inventory</h5>
				<div class="table-responsive">
					<table id="invTable" class="table table-striped table-hover align-middle">
						<thead class="table-light">
							<tr>
								<th class="text-center" style="width: 50px;">ID</th>
								<th style="min-width: 150px;">Item Name</th>
								<th class="text-center" style="width: 100px;">Category</th>
								<th class="text-end" style="width: 80px;">Quantity</th>
								<th class="text-center" style="width: 70px;">Unit</th>
								<th class="text-end" style="width: 100px;">Cost/Unit</th>
								<th class="text-end" style="width: 120px;">Total Value</th>
								<th style="min-width: 120px;">Supplier</th>
								<th class="text-center" style="width: 110px;">Purchase Date</th>
								<th class="text-center" style="min-width: 120px;">Used By</th>
								<th class="text-center" style="width: 100px;">Status</th>
								<th class="text-center" style="width: 150px;"><?php echo $view_mode ? 'View' : 'Actions'; ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ($rows && mysqli_num_rows($rows) > 0): 
								while ($r = mysqli_fetch_assoc($rows)): 
									$low = floatval($r['quantity']) <= floatval($r['reorder_level']);
							?>
							<tr>
								<td class="text-center fw-bold"><?php echo $r['id']; ?></td>
								<td><strong><?php echo htmlspecialchars($r['item_name']); ?></strong></td>
								<td class="text-center">
									<span class="badge bg-<?php 
										echo $r['category'] === 'Seed' ? 'success' : 
										($r['category'] === 'Fertilizer' ? 'info' : 
										($r['category'] === 'Pesticide' ? 'warning' : 
										($r['category'] === 'Feed' ? 'primary' : 'secondary'))); 
									?>"><?php echo htmlspecialchars($r['category']); ?></span>
								</td>
								<td class="text-end">
									<span class="fw-semibold"><?php echo number_format($r['quantity'], 2); ?></span>
								</td>
								<td class="text-center">
									<small class="text-muted"><?php echo htmlspecialchars($r['unit']); ?></small>
								</td>
								<td class="text-end">
									<?php if ($r['cost_per_unit']): ?>
										<span class="text-success fw-semibold">₱<?php echo number_format($r['cost_per_unit'], 2); ?></span>
									<?php else: ?>
										<span class="text-muted">-</span>
									<?php endif; ?>
								</td>
								<td class="text-end">
									<?php if ($r['cost_per_unit']): ?>
										<strong class="text-primary">₱<?php echo number_format($r['quantity'] * $r['cost_per_unit'], 2); ?></strong>
									<?php else: ?>
										<span class="text-muted">-</span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ($r['supplier_name']): ?>
										<small><strong><?php echo htmlspecialchars($r['supplier_name']); ?></strong></small>
										<?php if (!empty($r['supplier_address'])): ?>
											<br><small class="text-muted"><i class="bi bi-geo-alt"></i> <?php echo htmlspecialchars($r['supplier_address']); ?></small>
										<?php endif; ?>
										<?php if (!empty($r['supplier_phone'])): ?>
											<br><small class="text-muted"><i class="bi bi-telephone"></i> <?php echo htmlspecialchars($r['supplier_phone']); ?></small>
										<?php endif; ?>
									<?php else: ?>
										<span class="text-muted">-</span>
									<?php endif; ?>
								</td>
								<td class="text-center">
									<?php if ($r['purchase_date']): ?>
										<small><?php echo date('M d, Y', strtotime($r['purchase_date'])); ?></small>
									<?php else: ?>
										<span class="text-muted">-</span>
									<?php endif; ?>
								</td>
								<td class="text-center">
									<?php 
									// Show what this item is used by with clickable links
									$used_by = [];
									$crop_ids = [];
									$livestock_ids = [];
									$farm_input_ids = [];
									
									if (isset($usage_history[$r['id']]) && $usage_history[$r['id']] && mysqli_num_rows($usage_history[$r['id']]) > 0) {
										mysqli_data_seek($usage_history[$r['id']], 0);
										$seen = [];
										while($u = mysqli_fetch_assoc($usage_history[$r['id']])) {
											if ($u['related_crop_id'] && !in_array('crop', $seen)) {
												$crop_ids[] = $u['related_crop_id'];
												$seen[] = 'crop';
											}
											if ($u['related_livestock_id'] && !in_array('livestock', $seen)) {
												$livestock_ids[] = $u['related_livestock_id'];
												$seen[] = 'livestock';
											}
											if ($u['related_farm_input_id'] && !in_array('farm_input', $seen)) {
												$farm_input_ids[] = $u['related_farm_input_id'];
												$seen[] = 'farm_input';
											}
										}
									}
									
									// Show links
									if (!empty($crop_ids)) {
										$crop_count = count(array_unique($crop_ids));
										$used_by[] = '<a href="crops.php" class="badge bg-success text-decoration-none" title="View crops using this item"><i class="bi bi-flower1 me-1"></i>' . $crop_count . '</a>';
									}
									if (!empty($livestock_ids)) {
										$livestock_count = count(array_unique($livestock_ids));
										$used_by[] = '<a href="livestock.php" class="badge bg-info text-decoration-none" title="View livestock using this item"><i class="bi bi-piggy-bank me-1"></i>' . $livestock_count . '</a>';
									}
									if (!empty($farm_input_ids)) {
										$farm_input_count = count(array_unique($farm_input_ids));
										$used_by[] = '<a href="farm_inputs.php" class="badge bg-primary text-decoration-none" title="View farm inputs using this item"><i class="bi bi-box-seam me-1"></i>' . $farm_input_count . '</a>';
									}
									
									if (empty($used_by)) {
										echo '<span class="text-muted">-</span>';
									} else {
										echo '<div class="d-flex gap-1 justify-content-center flex-wrap">' . implode('', $used_by) . '</div>';
									}
									?>
								</td>
								<td class="text-center">
									<div class="d-flex flex-column gap-1 align-items-center">
										<?php if ($low): ?>
											<span class="badge bg-danger">Low Stock</span>
										<?php endif; ?>
										<?php 
										$expiry_status = $r['expiry_status'] ?? 'ok';
										$expired = $expiry_status === 'expired';
										$expiring_soon = $expiry_status === 'expiring_soon';
										if ($expired): ?>
											<span class="badge bg-danger">Expired</span>
										<?php elseif ($expiring_soon): ?>
											<span class="badge bg-warning">Expiring</span>
										<?php else: ?>
											<span class="badge bg-success">OK</span>
										<?php endif; ?>
									</div>
								</td>
								<td class="text-center">
									<?php if ($view_mode): ?>
									<div class="btn-group btn-group-sm" role="group">
										<button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $r['id']; ?>" title="View Details">
											<i class="bi bi-eye"></i>
										</button>
									</div>
									<?php else: ?>
									<div class="btn-group btn-group-sm" role="group">
										<button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#deduct<?php echo $r['id']; ?>" title="Deduct/Use Item">
											<i class="bi bi-dash-circle"></i>
										</button>
										<button class="btn btn-outline-info" data-bs-toggle="modal" data-bs-target="#schedule<?php echo $r['id']; ?>" title="Schedule Deduction">
											<i class="bi bi-clock-history"></i>
										</button>
										<button class="btn btn-outline-warning" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $r['id']; ?>" title="Edit">
											<i class="bi bi-pencil"></i>
										</button>
										<a class="btn btn-outline-danger" href="?action=delete&id=<?php echo $r['id']; ?>" onclick="return confirm('Delete this item?')" title="Delete">
											<i class="bi bi-trash"></i>
										</a>
									</div>
									<?php endif; ?>
								</td>
							</tr>
							<?php 
								endwhile; 
							else: ?>
							<tr><td colspan="12" class="text-center text-muted">No inventory items found.</td></tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
				</div>
				
				<!-- Usage History Section -->
				<?php if (!empty($usage_history)): ?>
		<div class="card shadow-sm mt-3">
			<div class="card-body">
					<h6 class="mb-3"><i class="bi bi-clock-history me-2"></i>Usage History</h6>
					<div class="accordion" id="usageAccordion">
						<?php foreach ($usage_history as $inv_id => $usage): 
							if ($usage && mysqli_num_rows($usage) > 0):
								$item_info = mysqli_fetch_assoc(mysqli_query($conn, "SELECT item_name FROM inventory WHERE id = $inv_id"));
						?>
						<div class="accordion-item">
							<h2 class="accordion-header">
								<button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#usage<?php echo $inv_id; ?>">
									<?php echo htmlspecialchars($item_info['item_name'] ?? 'Item'); ?> - Recent Usage
								</button>
							</h2>
							<div id="usage<?php echo $inv_id; ?>" class="accordion-collapse collapse" data-bs-parent="#usageAccordion">
								<div class="accordion-body">
									<div class="table-responsive">
										<table class="table table-sm">
											<thead>
												<tr>
													<th>Date</th><th>Quantity</th><th>Used By</th><th>Type</th><th>Notes</th>
												</tr>
											</thead>
											<tbody>
												<?php mysqli_data_seek($usage, 0); while($u = mysqli_fetch_assoc($usage)): ?>
												<tr>
													<td><?php echo date('M d, Y', strtotime($u['usage_date'])); ?></td>
													<td><?php echo $u['quantity_used']; ?></td>
													<td>
														<?php if ($u['crop_name'] && $u['related_crop_id']): ?>
															<a href="crops.php" class="badge bg-success text-decoration-none" title="Click to view crop"><i class="bi bi-flower1 me-1"></i><?php echo htmlspecialchars($u['crop_name']); ?></a>
														<?php elseif ($u['livestock_type'] && $u['related_livestock_id']): ?>
															<a href="livestock.php" class="badge bg-info text-decoration-none" title="Click to view livestock"><i class="bi bi-piggy-bank me-1"></i><?php echo htmlspecialchars($u['livestock_type']); ?></a>
														<?php elseif ($u['farm_input_name'] && $u['related_farm_input_id']): ?>
															<a href="farm_inputs.php" class="badge bg-primary text-decoration-none" title="Click to view farm input"><i class="bi bi-box-seam me-1"></i><?php echo htmlspecialchars($u['farm_input_name']); ?></a>
														<?php else: ?>
															<span class="text-muted">Manual</span>
														<?php endif; ?>
													</td>
													<td><span class="badge bg-secondary"><?php echo ucfirst($u['usage_type']); ?></span></td>
													<td><small class="text-muted"><?php echo htmlspecialchars($u['usage_notes'] ?? '-'); ?></small></td>
												</tr>
												<?php endwhile; ?>
											</tbody>
										</table>
									</div>
								</div>
							</div>
						</div>
						<?php endif; endforeach; ?>
				</div>
					</div>
				</div>
				<?php endif; ?>
	</div>
</div>

<?php
// Modals for Edit and Deduct
if ($rows && mysqli_num_rows($rows) > 0) {
	mysqli_data_seek($rows, 0);
	while($r = mysqli_fetch_assoc($rows)):
?>
<!-- Deduct/Use Modal -->
<div class="modal fade" id="deduct<?php echo $r['id']; ?>" tabindex="-1">
	<div class="modal-dialog">
		<div class="modal-content">
			<form method="post" action="">
				<div class="modal-header bg-primary text-white">
					<h5 class="modal-title"><i class="bi bi-dash-circle me-2"></i>Deduct/Use Item</h5>
					<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="action" value="deduct">
					<input type="hidden" name="id" value="<?php echo $r['id']; ?>">
					
					<div class="alert alert-info">
						<strong>Item:</strong> <?php echo htmlspecialchars($r['item_name']); ?><br>
						<strong>Current Quantity:</strong> <?php echo $r['quantity']; ?> <?php echo htmlspecialchars($r['unit']); ?>
					</div>
					
					<div class="mb-3">
						<label class="form-label">Quantity to Deduct/Use *</label>
						<input type="number" step="0.01" name="deduct_quantity" class="form-control" required min="0.01" max="<?php echo $r['quantity']; ?>" value="1">
						<small class="text-muted">Maximum: <?php echo $r['quantity']; ?> <?php echo htmlspecialchars($r['unit']); ?></small>
					</div>
					
					<div class="mb-3">
						<label class="form-label">Usage Notes (Optional)</label>
						<textarea name="usage_notes" class="form-control" rows="3" placeholder="e.g., Used for feeding pigs, Applied to rice field, etc."></textarea>
						<small class="text-muted">Describe where/how this item was used</small>
					</div>
					
					<div class="alert alert-warning">
						<i class="bi bi-exclamation-triangle me-2"></i>
						After deduction, remaining quantity will be: <strong id="remaining_<?php echo $r['id']; ?>"><?php echo $r['quantity'] - 1; ?></strong> <?php echo htmlspecialchars($r['unit']); ?>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
					<button type="submit" class="btn btn-primary">
						<i class="bi bi-check-circle me-1"></i>Confirm Deduct
					</button>
				</div>
			</form>
		</div>
	</div>
</div>

<!-- Schedule Deduction Modal -->
<div class="modal fade" id="schedule<?php echo $r['id']; ?>" tabindex="-1">
	<div class="modal-dialog">
		<div class="modal-content">
			<form method="post" action="">
				<div class="modal-header bg-info text-white">
					<h5 class="modal-title"><i class="bi bi-clock-history me-2"></i>Schedule Automatic Deduction</h5>
					<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="action" value="create_schedule">
					<input type="hidden" name="inventory_id" value="<?php echo $r['id']; ?>">
					
					<div class="alert alert-info">
						<strong>Item:</strong> <?php echo htmlspecialchars($r['item_name']); ?><br>
						<strong>Current Quantity:</strong> <?php echo $r['quantity']; ?> <?php echo htmlspecialchars($r['unit']); ?>
					</div>
					
					<div class="mb-3">
						<label class="form-label">Quantity to Deduct Per Schedule *</label>
						<input type="number" step="0.01" name="deduct_quantity" class="form-control" required min="0.01" max="<?php echo $r['quantity']; ?>" value="1">
						<small class="text-muted">Amount to deduct each time</small>
					</div>
					
					<div class="mb-3">
						<label class="form-label">Schedule Type *</label>
						<select name="schedule_type" class="form-select" required>
							<option value="daily">Daily (Every Day)</option>
							<option value="weekly">Weekly (Every 7 Days)</option>
							<option value="monthly">Monthly (Every 30 Days)</option>
						</select>
					</div>
					
					<div class="row">
						<div class="col-md-6 mb-3">
							<label class="form-label">Start Date *</label>
							<input type="date" name="start_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
						</div>
						<div class="col-md-6 mb-3">
							<label class="form-label">End Date (Optional)</label>
							<input type="date" name="end_date" class="form-control">
							<small class="text-muted">Leave empty for indefinite</small>
						</div>
					</div>
					
					<div class="mb-3">
						<label class="form-label">Usage Notes (Optional)</label>
						<textarea name="usage_notes" class="form-control" rows="2" placeholder="e.g., Daily feeding for pigs, Weekly spraying schedule"></textarea>
					</div>
					
					<div class="alert alert-warning">
						<i class="bi bi-info-circle me-2"></i>
						The system will automatically deduct this quantity on the scheduled frequency. Deductions happen when you visit the dashboard.
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
					<button type="submit" class="btn btn-info">
						<i class="bi bi-check-circle me-1"></i>Create Schedule
					</button>
				</div>
			</form>
		</div>
	</div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal<?php echo $r['id']; ?>" tabindex="-1">
	<div class="modal-dialog modal-lg">
		<div class="modal-content">
			<form method="post" action="" <?php echo $view_mode ? 'data-view-mode="1"' : ''; ?>>
				<div class="modal-header bg-primary text-white">
					<h5 class="modal-title"><i class="bi bi-<?php echo $view_mode ? 'eye' : 'pencil'; ?> me-2"></i><?php echo $view_mode ? 'View Inventory Item' : 'Edit Inventory Item'; ?></h5>
					<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body">
					<?php if (!$view_mode): ?>
					<input type="hidden" name="action" value="update">
					<?php endif; ?>
					<input type="hidden" name="id" value="<?php echo $r['id']; ?>">
					
					<div class="mb-3">
						<label class="form-label">Item Name <span class="text-danger">*</span></label>
						<input type="text" name="item_name" class="form-control" value="<?php echo htmlspecialchars($r['item_name']); ?>" required>
					</div>
					
					<div class="row">
						<div class="col-md-6 mb-3">
							<label class="form-label">Category <span class="text-danger">*</span></label>
							<select name="category" id="edit_category_<?php echo $r['id']; ?>" class="form-select" required onchange="filterSuppliersByCategoryInModal(<?php echo $r['id']; ?>)">
								<option value="">-- Select Category --</option>
								<option value="Seed" <?php echo ($r['category'] ?? '') === 'Seed' ? 'selected' : ''; ?>>Seed</option>
								<option value="Fertilizer" <?php echo ($r['category'] ?? '') === 'Fertilizer' ? 'selected' : ''; ?>>Fertilizer</option>
								<option value="Pesticide" <?php echo ($r['category'] ?? '') === 'Pesticide' ? 'selected' : ''; ?>>Pesticide</option>
								<option value="Feed" <?php echo ($r['category'] ?? '') === 'Feed' ? 'selected' : ''; ?>>Feed</option>
								<option value="Compost" <?php echo ($r['category'] ?? '') === 'Compost' ? 'selected' : ''; ?>>Compost</option>
								<option value="Chemical" <?php echo ($r['category'] ?? '') === 'Chemical' ? 'selected' : ''; ?>>Chemical</option>
								<option value="Equipment" <?php echo ($r['category'] ?? '') === 'Equipment' ? 'selected' : ''; ?>>Equipment</option>
								<option value="Tool" <?php echo ($r['category'] ?? '') === 'Tool' ? 'selected' : ''; ?>>Tool</option>
								<option value="Other" <?php echo ($r['category'] ?? '') === 'Other' ? 'selected' : ''; ?>>Other</option>
							</select>
						</div>
						<div class="col-md-3 mb-3">
							<label class="form-label">Quantity <span class="text-danger">*</span></label>
							<input type="number" step="0.01" name="quantity" class="form-control" value="<?php echo htmlspecialchars($r['quantity']); ?>" min="0" required>
						</div>
						<div class="col-md-3 mb-3">
							<label class="form-label">Unit <span class="text-danger">*</span></label>
							<select name="unit" class="form-select" required>
								<option value="kg" <?php echo ($r['unit'] ?? '') === 'kg' ? 'selected' : ''; ?>>kg</option>
								<option value="g" <?php echo ($r['unit'] ?? '') === 'g' ? 'selected' : ''; ?>>g</option>
								<option value="bags" <?php echo ($r['unit'] ?? '') === 'bags' ? 'selected' : ''; ?>>bags</option>
								<option value="pcs" <?php echo ($r['unit'] ?? '') === 'pcs' ? 'selected' : ''; ?>>pcs</option>
								<option value="liters" <?php echo ($r['unit'] ?? '') === 'liters' ? 'selected' : ''; ?>>liters</option>
								<option value="ml" <?php echo ($r['unit'] ?? '') === 'ml' ? 'selected' : ''; ?>>ml</option>
								<option value="boxes" <?php echo ($r['unit'] ?? '') === 'boxes' ? 'selected' : ''; ?>>boxes</option>
								<option value="sacks" <?php echo ($r['unit'] ?? '') === 'sacks' ? 'selected' : ''; ?>>sacks</option>
							</select>
						</div>
					</div>
					
					<div class="row">
						<div class="col-md-4 mb-3">
							<label class="form-label">Cost per Unit</label>
							<div class="input-group">
								<span class="input-group-text">₱</span>
								<input type="number" step="0.01" name="cost_per_unit" class="form-control" value="<?php echo htmlspecialchars($r['cost_per_unit'] ?? ''); ?>" min="0" placeholder="0.00">
							</div>
						</div>
						<div class="col-md-4 mb-3">
							<label class="form-label">Supplier Name</label>
							<select name="supplier_name" id="edit_supplier_<?php echo $r['id']; ?>" class="form-select">
								<option value="">-- Select Supplier --</option>
								<?php 
								if ($suppliers_list && mysqli_num_rows($suppliers_list) > 0) {
									mysqli_data_seek($suppliers_list, 0);
									$current_supplier = trim($r['supplier_name_from_table'] ?? $r['supplier_name'] ?? '');
									$current_supplier_id = intval($r['supplier_id'] ?? $r['supplier_table_id'] ?? 0);
									while($sup = mysqli_fetch_assoc($suppliers_list)): 
										$sup_name = trim($sup['supplier_name'] ?? '');
										$sup_id = intval($sup['id'] ?? 0);
										$sup_category = $sup['category'] ?? '';
										$selected = ($current_supplier && strtolower(trim($current_supplier)) === strtolower(trim($sup_name))) || 
												   ($current_supplier_id > 0 && $current_supplier_id === $sup_id) 
												   ? 'selected' : '';
								?>
								<option value="<?php echo htmlspecialchars($sup['supplier_name']); ?>" 
									data-category="<?php echo htmlspecialchars($sup_category); ?>"
									<?php echo $selected; ?>>
									<?php echo htmlspecialchars($sup['supplier_name']); ?>
									<?php if ($sup_category): ?>
										(<?php echo htmlspecialchars($sup_category); ?>)
									<?php endif; ?>
								</option>
								<?php 
									endwhile;
									mysqli_data_seek($suppliers_list, 0);
								}
								?>
							</select>
							<small class="text-muted d-block mt-1">
								<a href="suppliers.php" target="_blank" class="text-decoration-none">
									<i class="bi bi-plus-circle"></i> Add New Supplier
								</a>
							</small>
						</div>
						<div class="col-md-4 mb-3">
							<label class="form-label">Purchase Date</label>
							<input type="date" name="purchase_date" class="form-control" value="<?php echo $r['purchase_date'] ? htmlspecialchars($r['purchase_date']) : ''; ?>">
						</div>
					</div>
					
					<div class="row">
						<div class="col-md-6 mb-3">
							<label class="form-label">Reorder Level</label>
							<input type="number" name="reorder_level" class="form-control" value="<?php echo htmlspecialchars($r['reorder_level']); ?>" min="0">
							<small class="text-muted">Alert when stock reaches this level</small>
						</div>
						<div class="col-md-6 mb-3">
							<label class="form-label">Expiry Date (Optional)</label>
							<input type="date" name="expiry_date" class="form-control" value="<?php echo $r['expiry_date'] ? htmlspecialchars($r['expiry_date']) : ''; ?>">
							<small class="text-muted">For items with expiry dates</small>
						</div>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
					<?php if (!$view_mode): ?>
					<button type="submit" class="btn btn-primary">
						<i class="bi bi-check-circle me-1"></i>Save Changes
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
	document.querySelectorAll('form[data-view-mode="1"]').forEach(form => {
		form.querySelectorAll('input, select, textarea').forEach(el => {
			el.setAttribute('disabled', 'disabled');
		});
	});
});
</script>
<?php endif; ?>
<script>
function calculateTotalCost() {
	const costPerUnit = parseFloat(document.getElementById('cost_per_unit')?.value) || 0;
	const quantity = parseFloat(document.querySelector('input[name="quantity"]')?.value) || 0;
	const totalCostDisplay = document.getElementById('total_cost_display');
	const totalCostValue = document.getElementById('total_cost_value');
	const noPriceHint = document.getElementById('no_price_hint');
	
	if (costPerUnit > 0 && quantity > 0) {
		const totalCost = costPerUnit * quantity;
		if (totalCostDisplay && totalCostValue) {
			totalCostValue.textContent = totalCost.toFixed(2);
			totalCostDisplay.style.display = 'block';
			if (noPriceHint) noPriceHint.style.display = 'none';
		}
	} else {
		if (totalCostDisplay) totalCostDisplay.style.display = 'none';
		if (noPriceHint) noPriceHint.style.display = 'block';
	}
}

document.addEventListener('DOMContentLoaded', function() {
	initDataTable('#invTable');
	
	const quantityInput = document.querySelector('input[name="quantity"]');
	if (quantityInput) {
		quantityInput.addEventListener('input', calculateTotalCost);
	}
	
	const costInput = document.getElementById('cost_per_unit');
	if (costInput) {
		costInput.addEventListener('input', calculateTotalCost);
	}
	
	// Calculate remaining quantity when deduct quantity changes
	document.querySelectorAll('input[name="deduct_quantity"]').forEach(input => {
		input.addEventListener('input', function() {
			const modal = this.closest('.modal');
			const remainingEl = modal.querySelector('[id^="remaining_"]');
			if (remainingEl) {
				const qtyText = modal.querySelector('.alert-info strong').nextElementSibling.textContent;
				const currentQty = parseFloat(qtyText.match(/[\d.]+/)[0]) || 0;
				const deductQty = parseFloat(this.value) || 0;
				const remaining = Math.max(0, currentQty - deductQty);
				remainingEl.textContent = remaining.toFixed(2);
			}
		});
	});
	
});

function selectItemForAddStock() {
	const select = document.getElementById('item_select');
	const selectedOption = select.options[select.selectedIndex];
	const fieldsDiv = document.getElementById('addStockFields');
	const itemIdInput = document.getElementById('add_stock_item_id');
	
	if (select.value) {
		const itemId = select.value;
		const itemName = selectedOption.getAttribute('data-name');
		const currentQty = parseFloat(selectedOption.getAttribute('data-qty')) || 0;
		const unit = selectedOption.getAttribute('data-unit') || '';
		
		itemIdInput.value = itemId;
		document.getElementById('selected_item_name').textContent = itemName;
		document.getElementById('selected_item_qty').textContent = currentQty.toFixed(2);
		document.getElementById('selected_item_unit').textContent = unit;
		document.getElementById('new_qty_unit').textContent = unit;
		
		fieldsDiv.style.display = 'block';
		calculateAddStockTotal();
	} else {
		fieldsDiv.style.display = 'none';
		itemIdInput.value = '';
	}
}

function calculateAddStockTotal() {
	const costPerUnit = parseFloat(document.getElementById('add_cost_per_unit')?.value) || 0;
	const addQuantity = parseFloat(document.getElementById('add_quantity_input')?.value) || 0;
	const totalCostDisplay = document.getElementById('add_total_display');
	const totalCostValue = document.getElementById('add_total_value');
	const noPriceHint = document.getElementById('add_no_price_hint');
	const newQtyDisplay = document.getElementById('new_qty_display');
	
	// Calculate new quantity
	const currentQtyText = document.getElementById('selected_item_qty')?.textContent || '0';
	const currentQty = parseFloat(currentQtyText) || 0;
	const newQty = currentQty + addQuantity;
	if (newQtyDisplay) {
		newQtyDisplay.textContent = newQty.toFixed(2);
	}
	
	// Calculate total cost
	if (costPerUnit > 0 && addQuantity > 0) {
		const totalCost = costPerUnit * addQuantity;
		if (totalCostDisplay && totalCostValue) {
			totalCostValue.textContent = totalCost.toFixed(2);
			totalCostDisplay.style.display = 'block';
			if (noPriceHint) noPriceHint.style.display = 'none';
		}
	} else {
		if (totalCostDisplay) totalCostDisplay.style.display = 'none';
		if (noPriceHint) noPriceHint.style.display = 'block';
	}
}

// Filter suppliers based on selected inventory category
function filterSuppliersByCategory(supplierSelectId) {
	const categorySelect = document.getElementById('inventory_category');
	const supplierSelect = document.getElementById(supplierSelectId);
	
	if (!categorySelect || !supplierSelect) return;
	
	const selectedCategory = categorySelect.value;
	const allOptions = supplierSelect.querySelectorAll('option');
	const currentValue = supplierSelect.value;
	
	// Map inventory categories to supplier category keywords
	const categoryMap = {
		'Seed': ['Seed Supplier', 'Seed'],
		'Fertilizer': ['Fertilizer Supplier', 'Fertilizer'],
		'Feed': ['Feed Supplier', 'Feed'],
		'Pesticide': ['Chemical Supplier', 'Pesticide Supplier', 'Pesticide', 'Chemical'],
		'Chemical': ['Chemical Supplier', 'Chemical'],
		'Equipment': ['Equipment Supplier', 'Equipment'],
		'Tool': ['Equipment Supplier', 'Tool'],
		'Compost': ['Fertilizer Supplier', 'Compost'],
		'Other': ['General Supplier', 'Other']
	};
	
	// Get matching keywords for selected category
	const matchingKeywords = categoryMap[selectedCategory] || [];
	
	// Show/hide options based on category match
	let hasVisibleOptions = false;
	allOptions.forEach(option => {
		if (option.value === '') {
			// Always show the default "-- Select Supplier --" option
			option.style.display = '';
			return;
		}
		
		const supplierCategory = option.getAttribute('data-category') || '';
		
		if (!selectedCategory || selectedCategory === '') {
			// If no category selected, show all suppliers
			option.style.display = '';
			hasVisibleOptions = true;
		} else {
			// Check if supplier category matches any of the keywords
			const matches = matchingKeywords.some(keyword => 
				supplierCategory.toLowerCase().includes(keyword.toLowerCase())
			);
			
			if (matches) {
				option.style.display = '';
				hasVisibleOptions = true;
			} else {
				option.style.display = 'none';
			}
		}
	});
	
	// Reset selection if current value is now hidden
	if (currentValue) {
		const currentOption = supplierSelect.querySelector(`option[value="${currentValue}"]`);
		if (currentOption && currentOption.style.display === 'none') {
			supplierSelect.value = '';
		}
	}
	
	// Show message if no suppliers match
	const supplierContainer = supplierSelect.closest('.mb-4');
	if (supplierContainer) {
		let noMatchMsg = supplierContainer.querySelector('.no-supplier-match');
		if (!hasVisibleOptions && selectedCategory) {
			if (!noMatchMsg) {
				noMatchMsg = document.createElement('small');
				noMatchMsg.className = 'text-warning d-block mt-2 no-supplier-match';
				noMatchMsg.innerHTML = '<i class="bi bi-exclamation-triangle"></i> No suppliers found for this category.';
				supplierContainer.appendChild(noMatchMsg);
			}
		} else if (noMatchMsg) {
			noMatchMsg.remove();
		}
	}
}

// Filter suppliers in edit modal based on category
function filterSuppliersByCategoryInModal(itemId) {
	const categorySelect = document.getElementById('edit_category_' + itemId);
	const supplierSelect = document.getElementById('edit_supplier_' + itemId);
	
	if (!categorySelect || !supplierSelect) return;
	
	const selectedCategory = categorySelect.value;
	const allOptions = supplierSelect.querySelectorAll('option');
	const currentValue = supplierSelect.value;
	
	// Map inventory categories to supplier category keywords
	const categoryMap = {
		'Seed': ['Seed Supplier', 'Seed'],
		'Fertilizer': ['Fertilizer Supplier', 'Fertilizer'],
		'Feed': ['Feed Supplier', 'Feed'],
		'Pesticide': ['Chemical Supplier', 'Pesticide Supplier', 'Pesticide', 'Chemical'],
		'Chemical': ['Chemical Supplier', 'Chemical'],
		'Equipment': ['Equipment Supplier', 'Equipment'],
		'Tool': ['Equipment Supplier', 'Tool'],
		'Compost': ['Fertilizer Supplier', 'Compost'],
		'Other': ['General Supplier', 'Other']
	};
	
	// Get matching keywords for selected category
	const matchingKeywords = categoryMap[selectedCategory] || [];
	
	// Show/hide options based on category match
	let hasVisibleOptions = false;
	allOptions.forEach(option => {
		if (option.value === '') {
			// Always show the default "-- Select Supplier --" option
			option.style.display = '';
			return;
		}
		
		const supplierCategory = option.getAttribute('data-category') || '';
		
		if (!selectedCategory || selectedCategory === '') {
			// If no category selected, show all suppliers
			option.style.display = '';
			hasVisibleOptions = true;
		} else {
			// Check if supplier category matches any of the keywords
			const matches = matchingKeywords.some(keyword => 
				supplierCategory.toLowerCase().includes(keyword.toLowerCase())
			);
			
			if (matches) {
				option.style.display = '';
				hasVisibleOptions = true;
			} else {
				option.style.display = 'none';
			}
		}
	});
	
	// Reset selection if current value is now hidden (unless it's the selected one)
	if (currentValue) {
		const currentOption = supplierSelect.querySelector(`option[value="${currentValue}"]`);
		if (currentOption && currentOption.style.display === 'none') {
			// Don't reset if it's the currently selected supplier (preserve selection)
			// Only reset if it doesn't match the category
		}
	}
	
	// Show message if no suppliers match
	const supplierContainer = supplierSelect.closest('.mb-3');
	if (supplierContainer) {
		let noMatchMsg = supplierContainer.querySelector('.no-supplier-match');
		if (!hasVisibleOptions && selectedCategory) {
			if (!noMatchMsg) {
				noMatchMsg = document.createElement('small');
				noMatchMsg.className = 'text-warning d-block mt-2 no-supplier-match';
				noMatchMsg.innerHTML = '<i class="bi bi-exclamation-triangle"></i> No suppliers found for this category.';
				supplierContainer.appendChild(noMatchMsg);
			}
		} else if (noMatchMsg) {
			noMatchMsg.remove();
		}
	}
}

// Initialize filtering when modals are opened
document.addEventListener('DOMContentLoaded', function() {
	// Filter suppliers when edit modals are opened
	document.querySelectorAll('[id^="editModal"]').forEach(modal => {
		modal.addEventListener('shown.bs.modal', function() {
			const modalId = this.id.replace('editModal', '');
			const categorySelect = document.getElementById('edit_category_' + modalId);
			if (categorySelect && categorySelect.value) {
				filterSuppliersByCategoryInModal(modalId);
			}
		});
	});
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

