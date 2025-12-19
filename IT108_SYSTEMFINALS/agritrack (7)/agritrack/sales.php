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
$inventory_owner_clause = ($user_role === 'admin') ? '' : " AND created_by = $user_id";
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// DELETE SALE - Must be BEFORE header.php
if ($action === 'delete') {
	if ($view_mode) {
		header('Location: sales.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_GET['id'] ?? 0);
	if ($id > 0) {
		$check = mysqli_query($conn, "SELECT product_name, created_by FROM sales WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				$product_name = $row['product_name'];
				mysqli_query($conn, "DELETE FROM sales WHERE id=$id");
				log_audit($conn, $user_id, 'DELETE', 'sales', $id, "Deleted sale: $product_name");
			}
		}
	}
	header('Location: sales.php?deleted=1'); exit;
}

if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if ($view_mode) {
		header('Location: sales.php?user_id=' . $view_user_id);
		exit;
	}
	$product_name = trim($_POST['product_name'] ?? '');
	$date_sold = trim($_POST['date_sold'] ?? date('Y-m-d'));
	$quantity = intval($_POST['quantity'] ?? 0);
	$price_per_unit = floatval($_POST['price_per_unit'] ?? 0);
	$buyer = trim($_POST['buyer'] ?? '');
	$notes = trim($_POST['notes'] ?? '');
	$crop_id = !empty($_POST['crop_id']) ? intval($_POST['crop_id']) : null;
	$livestock_id = !empty($_POST['livestock_id']) ? intval($_POST['livestock_id']) : null;
	$inventory_id = !empty($_POST['inventory_id']) ? intval($_POST['inventory_id']) : null;
	$payment_status = mysqli_real_escape_string($conn, $_POST['payment_status'] ?? 'paid');
	$total_cost = floatval($_POST['total_cost'] ?? 0);
	
	// Validate crop stock before creating sale
	if (!empty($crop_id) && $crop_id > 0) {
		$crop_stock_check = mysqli_query($conn, "
			SELECT c.yield_kg, COALESCE(SUM(s.quantity), 0) AS sold_qty
			FROM crops c
			LEFT JOIN sales s ON c.id = s.crop_id
			WHERE c.id = $crop_id
			GROUP BY c.id, c.yield_kg
		");
		if ($crop_stock_check && ($stock_row = mysqli_fetch_assoc($crop_stock_check))) {
			$crop_yield = floatval($stock_row['yield_kg'] ?? 0);
			$sold_qty = floatval($stock_row['sold_qty'] ?? 0);
			$remaining = $crop_yield - $sold_qty;
			
			if ($crop_yield > 0 && $quantity > $remaining) {
				header('Location: sales.php?error=' . urlencode("Cannot sell $quantity kg. Only $remaining kg remaining for this crop (Yield: $crop_yield kg, Sold: $sold_qty kg).")); exit;
			}
		}
	}
	
	// Validate livestock - check quantity availability
	// Note: slaughter_date will be auto-set when sale is created
	if (!empty($livestock_id) && $livestock_id > 0) {
		$livestock_check = mysqli_query($conn, "
			SELECT id, livestock_type, slaughter_date, quantity
			FROM livestock
			WHERE id = $livestock_id
			LIMIT 1
		");
		if ($livestock_check && ($livestock_row = mysqli_fetch_assoc($livestock_check))) {
			// Check if quantity is available
			$livestock_qty = intval($livestock_row['quantity'] ?? 0);
			if ($quantity > $livestock_qty) {
				header('Location: sales.php?error=' . urlencode("Cannot sell $quantity units. Only $livestock_qty units available for this livestock.")); exit;
			}
		} else {
			header('Location: sales.php?error=' . urlencode("Livestock record not found.")); exit;
		}
	}
	
	if ($product_name !== '' && $quantity > 0 && $price_per_unit >= 0) {
		$product_name_esc = mysqli_real_escape_string($conn, $product_name);
		$date_sold_esc = mysqli_real_escape_string($conn, $date_sold);
		$buyer_esc = mysqli_real_escape_string($conn, $buyer);
		$notes_esc = mysqli_real_escape_string($conn, $notes);
		$payment_status_esc = mysqli_real_escape_string($conn, $payment_status);
		
		$crop_id_val = (!empty($crop_id) && $crop_id > 0) ? intval($crop_id) : 'NULL';
		$livestock_id_val = (!empty($livestock_id) && $livestock_id > 0) ? intval($livestock_id) : 'NULL';
		$inventory_id_val = (!empty($inventory_id) && $inventory_id > 0) ? intval($inventory_id) : 'NULL';
		
		$sql = "INSERT INTO sales (product_name, date_sold, quantity, price_per_unit, buyer, notes, crop_id, livestock_id, inventory_id, payment_status, total_cost, created_by, created_at) 
				VALUES ('$product_name_esc', '$date_sold_esc', $quantity, $price_per_unit, '$buyer_esc', '$notes_esc', $crop_id_val, $livestock_id_val, $inventory_id_val, '$payment_status_esc', $total_cost, $user_id, NOW())";
		
		if (mysqli_query($conn, $sql)) {
			$sale_id = mysqli_insert_id($conn);
			
			// Direct inventory deduction
			if (!empty($inventory_id) && $inventory_id > 0) {
				$inv_check = mysqli_query($conn, "SELECT quantity, item_name FROM inventory WHERE id = $inventory_id $inventory_owner_clause LIMIT 1");
				if ($inv_check && ($inv_row = mysqli_fetch_assoc($inv_check))) {
					$current_qty = floatval($inv_row['quantity'] ?? 0);
					$new_qty = max(0, $current_qty - $quantity);
					mysqli_query($conn, "UPDATE inventory SET quantity = $new_qty, updated_at = NOW() WHERE id = $inventory_id");
					
					$today = date('Y-m-d');
					mysqli_query($conn, "
						INSERT INTO inventory_usage (inventory_id, quantity_used, usage_type, usage_date, usage_notes, created_by, created_at)
						VALUES ($inventory_id, $quantity, 'manual', '$today', 'Sold: $product_name_esc', $user_id, NOW())
					");
					
					$reorder_level = mysqli_query($conn, "SELECT reorder_level FROM inventory WHERE id = $inventory_id");
					if ($reorder_level && ($reorder_row = mysqli_fetch_assoc($reorder_level))) {
						if ($new_qty <= floatval($reorder_row['reorder_level'] ?? 10)) {
							create_notification($conn, $user_id, "⚠️ Low Stock: {$inv_row['item_name']} is now low ($new_qty remaining)");
						}
					}
				}
			}
			
			// Auto-update inventory if linked to crop/livestock (FALLBACK - only if no direct inventory_id)
			if (empty($inventory_id) || $inventory_id <= 0) {
				$crop_id_check = (!empty($crop_id) && $crop_id > 0) ? intval($crop_id) : 0;
				$livestock_id_check = (!empty($livestock_id) && $livestock_id > 0) ? intval($livestock_id) : 0;
				
				if ($crop_id_check > 0) {
					$inv_check = mysqli_query($conn, "SELECT id FROM inventory WHERE item_name LIKE '%" . mysqli_real_escape_string($conn, $product_name) . "%'$inventory_owner_clause LIMIT 1");
					if ($inv_check && mysqli_num_rows($inv_check) > 0) {
						mysqli_query($conn, "UPDATE inventory SET quantity = GREATEST(0, quantity - $quantity), updated_at = NOW() WHERE item_name LIKE '%" . mysqli_real_escape_string($conn, $product_name) . "%'$inventory_owner_clause LIMIT 1");
					}
				}
				if ($livestock_id_check > 0) {
					$livestock_qty_check = mysqli_query($conn, "SELECT quantity, slaughter_date FROM livestock WHERE id = $livestock_id_check");
					if ($livestock_qty_check && ($livestock_row = mysqli_fetch_assoc($livestock_qty_check))) {
						$current_qty = intval($livestock_row['quantity'] ?? 0);
						$new_qty = max(0, $current_qty - $quantity);
						
						// Auto-set slaughter_date if not already set (use sale date)
						$slaughter_date_update = '';
						if (empty($livestock_row['slaughter_date']) || $livestock_row['slaughter_date'] === null) {
							$slaughter_date_update = ", slaughter_date = '$date_sold_esc'";
						}
						
						mysqli_query($conn, "UPDATE livestock SET quantity = $new_qty$slaughter_date_update, updated_at = NOW() WHERE id = $livestock_id_check");
					}
					
					$inv_check = mysqli_query($conn, "SELECT id FROM inventory WHERE item_name LIKE '%" . mysqli_real_escape_string($conn, $product_name) . "%'$inventory_owner_clause LIMIT 1");
					if ($inv_check && mysqli_num_rows($inv_check) > 0) {
						mysqli_query($conn, "UPDATE inventory SET quantity = GREATEST(0, quantity - $quantity), updated_at = NOW() WHERE item_name LIKE '%" . mysqli_real_escape_string($conn, $product_name) . "%'$inventory_owner_clause LIMIT 1");
					}
				}
			}
			
			// Auto-update crop status if linked to crop
			if (!empty($crop_id) && $crop_id > 0) {
				updateCropStatusFromSales($conn, $crop_id, $user_id);
			}
			
			// Auto-create calendar event for payment due date if payment is pending
			if ($payment_status === 'pending' || $payment_status === 'partial') {
				$due_date = date('Y-m-d', strtotime($date_sold . ' +7 days'));
				$event_title = "Payment Due: $product_name_esc";
				$event_desc = "Payment due for sale: $product_name_esc (Quantity: $quantity, Amount: ₱" . number_format($quantity * $price_per_unit, 2) . ")";
				mysqli_query($conn, "INSERT INTO calendar_events (title, description, event_date, event_type, sale_id, reminder_days, created_by, created_at) VALUES ('" . mysqli_real_escape_string($conn, $event_title) . "', '" . mysqli_real_escape_string($conn, $event_desc) . "', '$due_date', 'other', $sale_id, 1, $user_id, NOW())");
			}
			
			log_audit($conn, $user_id, 'CREATE', 'sales', $sale_id, "Created sale: $product_name_esc");
			create_notification($conn, $user_id, "💰 Sale recorded: $product_name_esc - $quantity units at ₱" . number_format($price_per_unit, 2) . "/unit");
			header('Location: sales.php?success=1'); exit;
		} else {
			header('Location: sales.php?error=' . urlencode(mysqli_error($conn))); exit;
		}
	} else {
		header('Location: sales.php?error=' . urlencode('Please fill all required fields: Product name, Quantity (>0), and Price per unit')); exit;
	}
}

if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if ($view_mode) {
		header('Location: sales.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_POST['id'] ?? 0);
	$product_name = trim($_POST['product_name'] ?? '');
	$date_sold = trim($_POST['date_sold'] ?? '');
	$quantity = intval($_POST['quantity'] ?? 0);
	$price_per_unit = floatval($_POST['price_per_unit'] ?? 0);
	$buyer = trim($_POST['buyer'] ?? '');
	$notes = trim($_POST['notes'] ?? '');
	$crop_id = !empty($_POST['crop_id']) ? intval($_POST['crop_id']) : null;
	$livestock_id = !empty($_POST['livestock_id']) ? intval($_POST['livestock_id']) : null;
	$inventory_id = !empty($_POST['inventory_id']) ? intval($_POST['inventory_id']) : null;
	$payment_status = mysqli_real_escape_string($conn, $_POST['payment_status'] ?? 'paid');
	$total_cost = floatval($_POST['total_cost'] ?? 0);
	
	if ($id > 0 && $product_name !== '' && $quantity > 0) {
		$check = mysqli_query($conn, "SELECT created_by, crop_id FROM sales WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				$old_crop_id = intval($row['crop_id'] ?? 0);
				
				// Validate crop stock if linked to crop
				if (!empty($crop_id) && $crop_id > 0) {
					$crop_stock_check = mysqli_query($conn, "
						SELECT c.yield_kg, COALESCE(SUM(s.quantity), 0) AS sold_qty
						FROM crops c
						LEFT JOIN sales s ON c.id = s.crop_id AND s.id != $id
						WHERE c.id = $crop_id
						GROUP BY c.id, c.yield_kg
					");
					if ($crop_stock_check && ($stock_row = mysqli_fetch_assoc($crop_stock_check))) {
						$crop_yield = floatval($stock_row['yield_kg'] ?? 0);
						$sold_qty = floatval($stock_row['sold_qty'] ?? 0);
						$remaining = $crop_yield - $sold_qty;
						
						if ($crop_yield > 0 && $quantity > $remaining) {
							header('Location: sales.php?error=' . urlencode("Cannot update sale to $quantity kg. Only $remaining kg remaining for this crop (Yield: $crop_yield kg, Other sales: $sold_qty kg).")); exit;
						}
					}
				}
				
				$product_name_esc = mysqli_real_escape_string($conn, $product_name);
				$date_sold_esc = mysqli_real_escape_string($conn, $date_sold);
				$buyer_esc = mysqli_real_escape_string($conn, $buyer);
				$notes_esc = mysqli_real_escape_string($conn, $notes);
				$payment_status_esc = mysqli_real_escape_string($conn, $payment_status);
				
				$crop_id_val = (!empty($crop_id) && $crop_id > 0) ? intval($crop_id) : 'NULL';
				$livestock_id_val = (!empty($livestock_id) && $livestock_id > 0) ? intval($livestock_id) : 'NULL';
				$inventory_id_val = (!empty($inventory_id) && $inventory_id > 0) ? intval($inventory_id) : 'NULL';
				
				$sql = "UPDATE sales SET product_name='$product_name_esc', date_sold='$date_sold_esc', quantity=$quantity, price_per_unit=$price_per_unit, buyer='$buyer_esc', notes='$notes_esc', crop_id=$crop_id_val, livestock_id=$livestock_id_val, inventory_id=$inventory_id_val, payment_status='$payment_status_esc', total_cost=$total_cost WHERE id=$id";
				mysqli_query($conn, $sql);
				
				// Auto-set slaughter_date for livestock if linked and not already set
				if (!empty($livestock_id) && $livestock_id > 0) {
					$livestock_slaughter_check = mysqli_query($conn, "SELECT slaughter_date FROM livestock WHERE id = $livestock_id LIMIT 1");
					if ($livestock_slaughter_check && ($slaughter_row = mysqli_fetch_assoc($livestock_slaughter_check))) {
						if (empty($slaughter_row['slaughter_date']) || $slaughter_row['slaughter_date'] === null) {
							// Auto-set slaughter_date to the sale date
							mysqli_query($conn, "UPDATE livestock SET slaughter_date = '$date_sold_esc', updated_at = NOW() WHERE id = $livestock_id");
						}
					}
				}
				
				log_audit($conn, $user_id, 'UPDATE', 'sales', $id, "Updated sale: $product_name_esc");
				create_notification($conn, $user_id, "✏️ Sale updated: $product_name_esc");
				
				// Recalculate crop status for both old and new crop (if changed)
				if ($old_crop_id > 0) {
					updateCropStatusFromSales($conn, $old_crop_id, $user_id);
				}
				if (!empty($crop_id) && $crop_id > 0 && $crop_id != $old_crop_id) {
					updateCropStatusFromSales($conn, $crop_id, $user_id);
				} elseif (!empty($crop_id) && $crop_id > 0) {
					updateCropStatusFromSales($conn, $crop_id, $user_id);
				}
			}
		}
	}
	header('Location: sales.php'); exit;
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

// Fetch crops, livestock, and inventory for dropdowns (include both 'harvested' and 'sold' crops)
// Also calculate sold quantity and remaining stock for each crop
// Include inventory cost data for automatic cost calculation
$crops_list = mysqli_query($conn, "
	SELECT c.id, c.crop_name, c.variety, c.yield_kg, c.status, c.total_cost,
		c.seed_inventory_id, c.seed_qty_used,
		c.fertilizer_inventory_id, c.fertilizer_qty_used,
		c.pesticide_inventory_id, c.pesticide_qty_used,
		COALESCE(SUM(s.quantity), 0) AS sold_quantity,
		(c.yield_kg - COALESCE(SUM(s.quantity), 0)) AS remaining_stock,
		si.cost_per_unit AS seed_cost_per_unit,
		fi.cost_per_unit AS fertilizer_cost_per_unit,
		pi.cost_per_unit AS pesticide_cost_per_unit
	FROM crops c
	LEFT JOIN sales s ON c.id = s.crop_id
	LEFT JOIN inventory si ON c.seed_inventory_id = si.id
	LEFT JOIN inventory fi ON c.fertilizer_inventory_id = fi.id
	LEFT JOIN inventory pi ON c.pesticide_inventory_id = pi.id
	WHERE c.created_by=$user_id AND c.status IN ('harvested','sold')
	GROUP BY c.id, c.crop_name, c.variety, c.yield_kg, c.status, c.total_cost,
		c.seed_inventory_id, c.seed_qty_used,
		c.fertilizer_inventory_id, c.fertilizer_qty_used,
		c.pesticide_inventory_id, c.pesticide_qty_used,
		si.cost_per_unit, fi.cost_per_unit, pi.cost_per_unit
	ORDER BY c.crop_name
");
// Include feed inventory cost data and purchase price for automatic cost calculation
// Show all livestock (slaughter_date will be auto-set when sale is created)
$livestock_list = mysqli_query($conn, "
	SELECT l.id, l.livestock_type, l.breed, l.quantity, l.total_cost, l.purchase_price,
		l.feed_inventory_id, l.feed_qty_used, l.slaughter_date,
		fi.cost_per_unit AS feed_cost_per_unit
	FROM livestock l
	LEFT JOIN inventory fi ON l.feed_inventory_id = fi.id
	WHERE l.created_by=$user_id
	ORDER BY l.livestock_type
");
$inventory_list = mysqli_query($conn, "SELECT id, item_name, quantity, unit, category FROM inventory WHERE created_by=$user_id AND quantity > 0 ORDER BY item_name");

// Role-based query
if ($user_role === 'admin') {
	$where = '';
	if ($view_mode && $view_user_id > 0) {
		$where = "WHERE s.created_by = $view_user_id";
	}
	$rows = mysqli_query($conn, "SELECT s.*, u.name AS farmer_name, c.crop_name AS linked_crop, l.livestock_type AS linked_livestock, i.item_name AS linked_inventory FROM sales s LEFT JOIN users u ON s.created_by = u.id LEFT JOIN crops c ON s.crop_id = c.id LEFT JOIN livestock l ON s.livestock_id = l.id LEFT JOIN inventory i ON s.inventory_id = i.id $where ORDER BY s.date_sold DESC, s.id DESC");
} else {
	$rows = mysqli_query($conn, "SELECT s.*, c.crop_name AS linked_crop, l.livestock_type AS linked_livestock, i.item_name AS linked_inventory FROM sales s LEFT JOIN crops c ON s.crop_id = c.id LEFT JOIN livestock l ON s.livestock_id = l.id LEFT JOIN inventory i ON s.inventory_id = i.id WHERE s.created_by=$user_id ORDER BY s.date_sold DESC, s.id DESC");
}

// Calculate totals
$total_revenue = 0;
$monthly_revenue = 0;
$current_month = date('Y-m');
if ($rows) { 
	mysqli_data_seek($rows, 0); 
	while($r = mysqli_fetch_assoc($rows)){ 
		$revenue = floatval($r['quantity'])*floatval($r['price_per_unit']);
		$total_revenue += $revenue;
		if (substr($r['date_sold'], 0, 7) === $current_month) {
			$monthly_revenue += $revenue;
		}
	} 
	mysqli_data_seek($rows, 0); 
}

// Get total expenses for profit calculation
$expenses_q = mysqli_query($conn, "SELECT SUM(amount) AS total FROM expenses WHERE created_by=$user_id");
$expenses_total = 0;
if ($expenses_q && $row = mysqli_fetch_assoc($expenses_q)) {
	$expenses_total = floatval($row['total'] ?? 0);
}
$total_costs = 0;
if ($rows) {
	mysqli_data_seek($rows, 0);
	while($r = mysqli_fetch_assoc($rows)) {
		$total_costs += floatval($r['total_cost'] ?? 0);
	}
	mysqli_data_seek($rows, 0);
}
$net_profit = $total_revenue - $total_costs - $expenses_total;

// Display success/error messages
$success_msg = '';
$error_msg = '';
if (isset($_GET['success']) && $_GET['success'] == '1') {
	$success_msg = 'Sale recorded successfully!';
}
if (isset($_GET['error'])) {
	$error_msg = htmlspecialchars(urldecode($_GET['error']));
}
?>
<?php if ($success_msg): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
	<i class="bi bi-check-circle me-1"></i><?php echo $success_msg; ?>
	<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>
<?php if ($error_msg): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
	<i class="bi bi-exclamation-triangle me-1"></i>Error: <?php echo $error_msg; ?>
	<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>
<div class="row g-3">
	<div class="col-lg-4">
		<?php if ($view_mode): ?>
		<div class="alert alert-info shadow-sm border border-info">
			<div class="d-flex justify-content-between align-items-center">
				<div>
					<i class="bi bi-eye me-2"></i>
					<strong>View Only Mode:</strong> You are viewing <strong class="text-primary"><?php echo $farmer_name ?: 'this farmer'; ?>'s</strong> sales. Adding or editing records is disabled.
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
			<h5 class="mb-3"><i class="bi bi-cash-coin me-1"></i>Record Sale</h5>
			<form method="post" action="">
				<input type="hidden" name="action" value="create">
				<div class="mb-2">
					<label class="form-label">Product Name *</label>
					<input type="text" name="product_name" id="product_name" class="form-control" required placeholder="e.g., Corn, Rice, Chicken">
				</div>
				<div class="mb-2">
					<label class="form-label">Link to Crop (Optional)</label>
					<select class="form-select" name="crop_id" id="crop_select" onchange="updateProductFromCrop()">
						<option value="">-- None --</option>
						<?php if ($crops_list && mysqli_num_rows($crops_list) > 0): mysqli_data_seek($crops_list, 0); while($c = mysqli_fetch_assoc($crops_list)): 
							$yield = floatval($c['yield_kg'] ?? 0);
							$sold = floatval($c['sold_quantity'] ?? 0);
							$remaining = floatval($c['remaining_stock'] ?? 0);
							$crop_total_cost = floatval($c['total_cost'] ?? 0);
							
							// Calculate cost from inventory items
							$seed_cost = floatval($c['seed_cost_per_unit'] ?? 0);
							$seed_qty = floatval($c['seed_qty_used'] ?? 0);
							$fertilizer_cost = floatval($c['fertilizer_cost_per_unit'] ?? 0);
							$fertilizer_qty = floatval($c['fertilizer_qty_used'] ?? 0);
							$pesticide_cost = floatval($c['pesticide_cost_per_unit'] ?? 0);
							$pesticide_qty = floatval($c['pesticide_qty_used'] ?? 0);
							
							// Total cost from inventory (seeds, fertilizer, pesticide)
							$inventory_total_cost = ($seed_cost * $seed_qty) + ($fertilizer_cost * $fertilizer_qty) + ($pesticide_cost * $pesticide_qty);
							
							// Combine inventory costs + expenses (crop_total_cost includes expenses from expenses table)
							// Expenses are stored in c.total_cost (sum of all expenses linked to this crop)
							$final_total_cost = $inventory_total_cost + $crop_total_cost;
							$cost_per_unit = ($yield > 0 && $final_total_cost > 0) ? $final_total_cost / $yield : 0;
							
							$crop_display = htmlspecialchars($c['crop_name'] . ($c['variety'] ? ' (' . $c['variety'] . ')' : ''));
							if ($yield > 0) {
								$stock_info = " - Yield: " . number_format($yield, 2) . " kg | Sold: " . number_format($sold, 2) . " kg | Remaining: " . number_format($remaining, 2) . " kg";
								if ($cost_per_unit > 0) {
									$stock_info .= " | Cost: ₱" . number_format($cost_per_unit, 2) . "/kg";
									$cost_sources = [];
									if ($inventory_total_cost > 0) {
										$cost_sources[] = "Inventory: ₱" . number_format($inventory_total_cost, 2);
									}
									if ($crop_total_cost > 0) {
										$cost_sources[] = "Expenses: ₱" . number_format($crop_total_cost, 2);
									}
									if (count($cost_sources) > 0) {
										$stock_info .= " (" . implode(", ", $cost_sources) . ")";
									}
								}
							} else {
								$stock_info = " - Yield: Not set";
							}
						?>
						<option value="<?php echo $c['id']; ?>" 
							data-name="<?php echo htmlspecialchars($c['crop_name']); ?>" 
							data-yield="<?php echo $yield; ?>"
							data-sold="<?php echo $sold; ?>"
							data-remaining="<?php echo $remaining; ?>"
							data-total-cost="<?php echo $final_total_cost; ?>"
							data-cost-per-unit="<?php echo $cost_per_unit; ?>"
							data-cost-unit="kg"
							data-seed-cost="<?php echo $seed_cost; ?>"
							data-seed-qty="<?php echo $seed_qty; ?>"
							data-fertilizer-cost="<?php echo $fertilizer_cost; ?>"
							data-fertilizer-qty="<?php echo $fertilizer_qty; ?>"
							data-pesticide-cost="<?php echo $pesticide_cost; ?>"
							data-pesticide-qty="<?php echo $pesticide_qty; ?>"
							data-inventory-cost="<?php echo $inventory_total_cost; ?>"
							data-expenses-cost="<?php echo $crop_total_cost; ?>">
							<?php echo $crop_display . $stock_info; ?>
						</option>
						<?php endwhile; endif; ?>
					</select>
					<small class="text-muted">Shows yield, sold quantity, and remaining stock for each crop.</small>
					<div id="crop_stock_warning" class="alert alert-warning mt-2 d-none" role="alert">
						<i class="bi bi-exclamation-triangle me-2"></i>
						<span id="crop_stock_warning_msg"></span>
					</div>
				</div>
				<div class="mb-2">
					<label class="form-label">Link to Livestock (Optional)</label>
					<select class="form-select" name="livestock_id" id="livestock_select" onchange="updateProductFromLivestock()">
						<option value="">-- None --</option>
						<?php if ($livestock_list && mysqli_num_rows($livestock_list) > 0): 
							mysqli_data_seek($livestock_list, 0); 
							while($l = mysqli_fetch_assoc($livestock_list)): 
								$l_qty = intval($l['quantity'] ?? 0);
								$l_purchase_price = floatval($l['purchase_price'] ?? 0);
								
								// Get expenses cost (total_cost already includes purchase_price, so we need to subtract it)
								// Or we can query expenses separately, but for now let's use total_cost which already includes purchase_price + expenses
								$l_total_cost_from_db = floatval($l['total_cost'] ?? 0);
								
								// Calculate feed inventory cost
								$feed_cost = floatval($l['feed_cost_per_unit'] ?? 0);
								$feed_qty = floatval($l['feed_qty_used'] ?? 0);
								$feed_total_cost = $feed_cost * $feed_qty;
								
								// Calculate expenses (total_cost - purchase_price)
								$l_expenses_cost = $l_total_cost_from_db - $l_purchase_price;
								
								// Combine purchase_price + feed inventory costs + expenses
								$l_total_cost = $l_purchase_price + $feed_total_cost + $l_expenses_cost;
								$l_cost_per_head = ($l_qty > 0 && $l_total_cost > 0) ? $l_total_cost / $l_qty : 0;
								$l_display = htmlspecialchars($l['livestock_type'] . ($l['breed'] ? ' (' . $l['breed'] . ')' : ''));
						?>
						<option value="<?php echo $l['id']; ?>" 
							data-name="<?php echo htmlspecialchars($l['livestock_type']); ?>" 
							data-quantity="<?php echo $l_qty; ?>"
							data-total-cost="<?php echo $l_total_cost; ?>"
							data-cost-per-unit="<?php echo $l_cost_per_head; ?>"
							data-cost-unit="head"
							data-feed-cost="<?php echo $feed_cost; ?>"
							data-feed-qty="<?php echo $feed_qty; ?>"
							data-feed-inventory-cost="<?php echo $feed_total_cost; ?>"
							data-purchase-price="<?php echo $l_purchase_price; ?>"
							data-expenses-cost="<?php echo $l_expenses_cost; ?>">
							<?php 
								$slaughter_date_display = $l['slaughter_date'] ? ' - Slaughtered: ' . date('M d, Y', strtotime($l['slaughter_date'])) : '';
								$livestock_info = " - Available: " . number_format($l_qty) . $slaughter_date_display;
								if ($l_cost_per_head > 0) {
									$livestock_info .= " | Cost: ₱" . number_format($l_cost_per_head, 2) . "/head";
									$cost_sources = [];
									if ($l_purchase_price > 0) {
										$cost_sources[] = "Purchase: ₱" . number_format($l_purchase_price, 2);
									}
									if ($feed_total_cost > 0) {
										$cost_sources[] = "Feed: ₱" . number_format($feed_total_cost, 2);
									}
									if ($l_expenses_cost > 0) {
										$cost_sources[] = "Expenses: ₱" . number_format($l_expenses_cost, 2);
									}
									if (count($cost_sources) > 0) {
										$livestock_info .= " (" . implode(", ", $cost_sources) . ")";
									}
								}
								echo $l_display . $livestock_info;
							?>
						</option>
						<?php endwhile; endif; ?>
					</select>
					<small class="text-muted">Slaughter Date will be automatically set to the sale date when sale is recorded. Quantity will be automatically deducted.</small>
				</div>
				<div class="mb-2">
					<label class="form-label">Link to Inventory Item (Optional)</label>
					<select class="form-select" name="inventory_id" id="inventory_select" onchange="updateProductFromInventory()">
						<option value="">-- None --</option>
						<?php if ($inventory_list && mysqli_num_rows($inventory_list) > 0): 
							mysqli_data_seek($inventory_list, 0); 
							while($inv = mysqli_fetch_assoc($inventory_list)): 
								$inv_qty = floatval($inv['quantity'] ?? 0);
								$inv_display = htmlspecialchars($inv['item_name']);
						?>
						<option value="<?php echo $inv['id']; ?>" data-name="<?php echo htmlspecialchars($inv['item_name']); ?>" data-quantity="<?php echo $inv_qty; ?>" data-unit="<?php echo htmlspecialchars($inv['unit'] ?? ''); ?>" data-category="<?php echo htmlspecialchars($inv['category'] ?? ''); ?>">
							<?php echo $inv_display; ?> - Available: <?php echo number_format($inv_qty, 2); ?> <?php echo htmlspecialchars($inv['unit'] ?? ''); ?> (<?php echo htmlspecialchars($inv['category'] ?? ''); ?>)
						</option>
						<?php endwhile; endif; ?>
					</select>
					<small class="text-muted">Note: Quantity will be automatically deducted from inventory when sale is recorded.</small>
					<div id="inventory_qty_warning" class="alert alert-warning mt-2 d-none" role="alert">
						<i class="bi bi-exclamation-triangle me-2"></i>
						<span id="inventory_qty_warning_msg"></span>
					</div>
				</div>
					<div id="livestock_qty_warning" class="alert alert-warning mt-2 d-none" role="alert">
						<i class="bi bi-exclamation-triangle me-2"></i>
						<span id="livestock_qty_msg"></span>
				</div>
				<div class="row">
					<div class="col-md-6 mb-2">
						<label class="form-label">Quantity *</label>
						<input type="number" name="quantity" id="sale_quantity" class="form-control" value="1" min="1" required oninput="calculateRemaining(); recalcAutoCost();">
					</div>
					<div class="col-md-6 mb-2">
						<label class="form-label">Price/Unit (₱) *</label>
						<input type="number" step="0.01" name="price_per_unit" class="form-control" value="0.00" min="0" required>
					</div>
				</div>
				<div id="remaining_qty_display" class="alert alert-info d-none mb-2">
					<div class="d-flex align-items-center">
						<i class="bi bi-calculator me-2 fs-4"></i>
						<div>
							<strong>Remaining Quantity After Sale:</strong>
							<span id="remaining_qty_value" class="fs-4 text-primary ms-2">-</span>
							<small class="text-muted d-block">This will be the new quantity in your livestock record.</small>
						</div>
					</div>
				</div>
				<div class="row">
					<div class="col-md-6 mb-2">
						<label class="form-label">Date *</label>
						<input type="date" name="date_sold" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
					</div>
					<div class="col-md-6 mb-2">
						<label class="form-label">Buyer</label>
						<input type="text" name="buyer" class="form-control" placeholder="Buyer name">
					</div>
				</div>
				<div class="row">
					<div class="col-md-6 mb-2">
						<label class="form-label">Total Cost (₱)</label>
						<input type="number" step="0.01" name="total_cost" id="total_cost_input" class="form-control" value="0.00" min="0" placeholder="Production cost">
						<small id="auto_cost_hint" class="text-muted d-block mt-1">Link a crop or livestock with recorded expenses to auto-fill this cost.</small>
					</div>
					<div class="col-md-6 mb-2">
						<label class="form-label">Payment Status</label>
						<select class="form-select" name="payment_status">
							<option value="paid">Paid</option>
							<option value="pending">Pending</option>
							<option value="partial">Partial</option>
						</select>
					</div>
				</div>
				<button class="btn btn-success w-100">Add Sale</button>
			</form>
			</div>
		<?php endif; ?>
		</div>
	<div class="col-lg-<?php echo $view_mode ? '12' : '8'; ?>">
		<div class="card shadow-sm">
			<div class="card-body">
				<div class="d-flex justify-content-between align-items-center mb-2">
					<h5 class="mb-0">Sales</h5>
					<div>
						<button class="btn btn-outline-secondary btn-sm" onclick="exportTableToCSV('salesTable','sales.csv')">CSV</button>
						<button class="btn btn-outline-secondary btn-sm" onclick="exportTableToPDF('salesTable','sales.pdf','Sales')">PDF</button>
					</div>
				</div>
				<div class="table-responsive">
					<table id="salesTable" class="table table-striped align-middle">
						<thead>
							<tr>
								<th>Date</th><th>Product</th><th>Linked To</th><th>Quantity</th><th>Price/Unit</th><th>Total</th><th>Payment</th>
								<?php if ($user_role === 'admin'): ?><th>Farmer</th><?php endif; ?>
								<th><?php echo $view_mode ? 'View' : 'Actions'; ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ($rows && mysqli_num_rows($rows) > 0): 
								while($r = mysqli_fetch_assoc($rows)): 
									$total = floatval($r['quantity']) * floatval($r['price_per_unit']);
							?>
							<tr>
								<td><?php echo htmlspecialchars($r['date_sold']); ?></td>
								<td><?php echo htmlspecialchars($r['product_name']); ?></td>
								<td>
									<?php if ($r['linked_crop']): ?>
										<span class="badge bg-success"><i class="bi bi-flower1 me-1"></i><?php echo htmlspecialchars($r['linked_crop']); ?></span>
									<?php elseif ($r['linked_livestock']): ?>
										<span class="badge bg-primary"><i class="bi bi-piggy-bank me-1"></i><?php echo htmlspecialchars($r['linked_livestock']); ?></span>
									<?php elseif ($r['linked_inventory']): ?>
										<span class="badge bg-info"><i class="bi bi-box-seam me-1"></i><?php echo htmlspecialchars($r['linked_inventory']); ?></span>
									<?php else: ?>
										<span class="text-muted">-</span>
									<?php endif; ?>
								</td>
								<td><?php echo htmlspecialchars($r['quantity']); ?></td>
								<td>₱ <?php echo number_format($r['price_per_unit'], 2); ?></td>
								<td><strong>₱ <?php echo number_format($total, 2); ?></strong></td>
								<td>
									<?php
									$payment_colors = [
										'paid' => 'success',
										'pending' => 'warning',
										'partial' => 'info'
									];
									$pay_color = $payment_colors[$r['payment_status']] ?? 'secondary';
									?>
									<span class="badge bg-<?php echo $pay_color; ?>" style="font-weight: 600; padding: 0.4rem 0.7rem;">
										<?php echo ucfirst($r['payment_status']); ?>
									</span>
								</td>
								<?php if ($user_role === 'admin'): ?><td><?php echo htmlspecialchars($r['farmer_name'] ?? '-'); ?></td><?php endif; ?>
								<td>
									<?php if ($view_mode): ?>
										<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $r['id']; ?>">View</button>
									<?php else: ?>
										<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $r['id']; ?>">Edit</button>
										<a class="btn btn-sm btn-outline-danger" href="?action=delete&id=<?php echo $r['id']; ?>" onclick="return confirm('Delete this sale?')">Delete</a>
									<?php endif; ?>
								</td>
							</tr>
							<?php endwhile; else: ?>
							<tr><td colspan="<?php echo $user_role === 'admin' ? '9' : '8'; ?>" class="text-center text-muted">No sales found.</td></tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
				<div class="mt-3">
					<div class="row g-2">
						<div class="col-md-4">
							<div class="alert alert-success py-2 mb-0">
								<strong>Total Revenue:</strong><br>
								<span class="fs-5">₱ <?php echo number_format($total_revenue, 2); ?></span>
			</div>
		</div>
						<div class="col-md-4">
							<div class="alert alert-warning py-2 mb-0">
								<strong>This Month:</strong><br>
								<span class="fs-5">₱ <?php echo number_format($monthly_revenue, 2); ?></span>
	</div>
</div>
						<div class="col-md-4">
							<div class="alert alert-info py-2 mb-0">
								<strong>Net Profit:</strong><br>
								<span class="fs-5">₱ <?php echo number_format($net_profit, 2); ?></span>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<?php
// Edit modals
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
						<h5 class="modal-title" id="editModalLabel<?php echo $r['id']; ?>"><?php echo $view_mode ? 'View Sale' : 'Edit Sale'; ?></h5>
					</div>
					<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
				</div>
				<div class="modal-body">
					<?php if (!$view_mode): ?>
					<input type="hidden" name="action" value="update">
					<?php endif; ?>
					<input type="hidden" name="id" value="<?php echo $r['id']; ?>">
					<div class="mb-2"><label class="form-label">Product Name</label><input type="text" name="product_name" class="form-control" value="<?php echo htmlspecialchars($r['product_name']); ?>" required></div>
					<div class="mb-2"><label class="form-label">Link to Crop (Optional)</label>
						<select class="form-select" name="crop_id">
							<option value="">-- None --</option>
							<?php 
							$sale_owner = $user_role === 'admin' ? ($r['created_by'] ?? $user_id) : $user_id;
							$crops_edit = mysqli_query($conn, "SELECT id, crop_name, variety FROM crops WHERE created_by=$sale_owner AND status IN ('harvested','sold') ORDER BY crop_name");
							if ($crops_edit && mysqli_num_rows($crops_edit) > 0): 
								mysqli_data_seek($crops_edit, 0);
								while($c = mysqli_fetch_assoc($crops_edit)): ?>
							<option value="<?php echo $c['id']; ?>" <?php echo ($r['crop_id'] ?? null) == $c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['crop_name'] . ($c['variety'] ? ' (' . $c['variety'] . ')' : '')); ?></option>
							<?php endwhile; endif; ?>
						</select>
					</div>
					<div class="mb-2"><label class="form-label">Link to Livestock (Optional)</label>
						<select class="form-select" name="livestock_id">
							<option value="">-- None --</option>
							<?php 
							$sale_owner = $user_role === 'admin' ? ($r['created_by'] ?? $user_id) : $user_id;
							// Show all livestock (slaughter_date will be auto-set when sale is updated)
							$livestock_edit = mysqli_query($conn, "SELECT id, livestock_type, breed, slaughter_date FROM livestock WHERE created_by=$sale_owner ORDER BY livestock_type");
							if ($livestock_edit && mysqli_num_rows($livestock_edit) > 0): 
								mysqli_data_seek($livestock_edit, 0);
								while($l = mysqli_fetch_assoc($livestock_edit)): 
									$slaughter_date_display = $l['slaughter_date'] ? ' - Slaughtered: ' . date('M d, Y', strtotime($l['slaughter_date'])) : '';
							?>
							<option value="<?php echo $l['id']; ?>" <?php echo ($r['livestock_id'] ?? null) == $l['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($l['livestock_type'] . ($l['breed'] ? ' (' . $l['breed'] . ')' : '') . $slaughter_date_display); ?></option>
							<?php endwhile; endif; ?>
						</select>
						<small class="text-muted">Slaughter Date will be automatically set to the sale date when sale is updated.</small>
					</div>
					<div class="mb-2"><label class="form-label">Link to Inventory Item (Optional)</label>
						<select class="form-select" name="inventory_id">
							<option value="">-- None --</option>
							<?php 
							$sale_owner = $user_role === 'admin' ? ($r['created_by'] ?? $user_id) : $user_id;
							$inventory_edit = mysqli_query($conn, "SELECT id, item_name, unit, category FROM inventory WHERE created_by=$sale_owner ORDER BY item_name");
							if ($inventory_edit && mysqli_num_rows($inventory_edit) > 0): 
								mysqli_data_seek($inventory_edit, 0);
								while($inv = mysqli_fetch_assoc($inventory_edit)): ?>
							<option value="<?php echo $inv['id']; ?>" <?php echo ($r['inventory_id'] ?? null) == $inv['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($inv['item_name']); ?> (<?php echo htmlspecialchars($inv['category']); ?>)</option>
							<?php endwhile; endif; ?>
						</select>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2"><label class="form-label">Quantity</label><input type="number" name="quantity" class="form-control" value="<?php echo htmlspecialchars($r['quantity']); ?>" required min="1"></div>
						<div class="col-md-6 mb-2"><label class="form-label">Price/Unit (₱)</label><input type="number" step="0.01" name="price_per_unit" class="form-control" value="<?php echo htmlspecialchars($r['price_per_unit']); ?>" required min="0"></div>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2"><label class="form-label">Date</label><input type="date" name="date_sold" class="form-control" value="<?php echo htmlspecialchars($r['date_sold']); ?>" required></div>
						<div class="col-md-6 mb-2"><label class="form-label">Buyer</label><input type="text" name="buyer" class="form-control" value="<?php echo htmlspecialchars($r['buyer'] ?? ''); ?>"></div>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2"><label class="form-label">Total Cost (₱)</label><input type="number" step="0.01" name="total_cost" class="form-control" value="<?php echo htmlspecialchars($r['total_cost'] ?? 0); ?>" min="0"></div>
						<div class="col-md-6 mb-2"><label class="form-label">Payment Status</label>
							<select class="form-select" name="payment_status">
								<option value="paid" <?php echo ($r['payment_status'] ?? 'paid') === 'paid' ? 'selected' : ''; ?>>Paid</option>
								<option value="pending" <?php echo ($r['payment_status'] ?? 'paid') === 'pending' ? 'selected' : ''; ?>>Pending</option>
								<option value="partial" <?php echo ($r['payment_status'] ?? 'paid') === 'partial' ? 'selected' : ''; ?>>Partial</option>
							</select>
						</div>
					</div>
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
let autoCostContext = {
	source: '',
	perUnit: 0,
	unitLabel: 'unit',
	hasCost: false,
	detailedBreakdown: '',
	totalCost: 0,
	totalQuantity: 0
};

function setAutoCostContext(source, perUnit, unitLabel, hasCost, detailedBreakdown = '', totalCost = 0, totalQuantity = 0) {
	autoCostContext = {
		source: source || '',
		perUnit: perUnit > 0 ? perUnit : 0,
		unitLabel: unitLabel || 'unit',
		hasCost: !!hasCost,
		detailedBreakdown: detailedBreakdown || '',
		totalCost: totalCost > 0 ? totalCost : 0,
		totalQuantity: totalQuantity > 0 ? totalQuantity : 0
	};
	recalcAutoCost();
}

function clearAutoCostContext() {
	autoCostContext = {
		source: '',
		perUnit: 0,
		unitLabel: 'unit',
		hasCost: false,
		detailedBreakdown: '',
		totalCost: 0,
		totalQuantity: 0
	};
	recalcAutoCost();
}

function recalcAutoCost() {
	const totalCostInput = document.getElementById('total_cost_input');
	const hint = document.getElementById('auto_cost_hint');
	const quantityInput = document.getElementById('sale_quantity');
	if (!totalCostInput || !hint) return;
	
	hint.classList.remove('text-success', 'text-warning', 'text-muted');
	
	if (autoCostContext.source && autoCostContext.hasCost && autoCostContext.perUnit > 0) {
		const qty = parseFloat(quantityInput ? quantityInput.value : 0) || 0;
		const computed = autoCostContext.perUnit * qty;
		
		// Always set the cost, even if quantity is 0 (will show 0.00)
		totalCostInput.value = computed.toFixed(2);
		
		// Show proportional calculation if we have total cost and total quantity
		if (autoCostContext.totalCost > 0 && autoCostContext.totalQuantity > 0) {
			const proportion = qty > 0 ? (qty / autoCostContext.totalQuantity) * 100 : 0;
			const proportionalCost = qty > 0 ? (autoCostContext.totalCost / autoCostContext.totalQuantity) * qty : 0;
			
			hint.classList.add('text-success');
			let breakdownHtml = `Auto cost from ${autoCostContext.source}: ₱${autoCostContext.perUnit.toFixed(2)} per ${autoCostContext.unitLabel}.<br>`;
			breakdownHtml += `<strong>Total Cost:</strong> ₱${autoCostContext.totalCost.toFixed(2)} for ${autoCostContext.totalQuantity.toFixed(2)} ${autoCostContext.unitLabel}.<br>`;
			
			if (qty > 0) {
				breakdownHtml += `<strong>Selling ${qty.toFixed(2)} ${autoCostContext.unitLabel}:</strong> ₱${proportionalCost.toFixed(2)} (${qty.toFixed(2)}/${autoCostContext.totalQuantity.toFixed(2)} × ₱${autoCostContext.totalCost.toFixed(2)} = ${proportion.toFixed(1)}% of total cost)`;
			} else {
				breakdownHtml += `<strong>Enter quantity to calculate cost.</strong>`;
			}
			
			if (autoCostContext.detailedBreakdown) {
				breakdownHtml += `<br><small class="text-muted">${autoCostContext.detailedBreakdown}</small>`;
			}
			hint.innerHTML = breakdownHtml;
		} else {
			// Fallback to simple display
			hint.classList.add('text-success');
			if (autoCostContext.detailedBreakdown) {
				hint.innerHTML = `Auto cost from ${autoCostContext.source}: ₱${autoCostContext.perUnit.toFixed(2)} per ${autoCostContext.unitLabel}.<br>${autoCostContext.detailedBreakdown}`;
			} else {
				hint.textContent = `Auto cost from ${autoCostContext.source}: ₱${autoCostContext.perUnit.toFixed(2)} per ${autoCostContext.unitLabel}.`;
			}
		}
	} else if (autoCostContext.source) {
		hint.classList.add('text-warning');
		hint.textContent = `No expense data found for ${autoCostContext.source}. Add expenses to auto-calc cost.`;
	} else {
		hint.classList.add('text-muted');
		hint.textContent = 'Link a crop or livestock with recorded expenses to auto-fill this cost.';
	}
}

function updateProductFromCrop() {
	const select = document.getElementById('crop_select');
	if (!select) return;
	
	const productInput = document.getElementById('product_name');
	const livestockSelect = document.getElementById('livestock_select');
	const inventorySelect = document.getElementById('inventory_select');
	const quantityInput = document.getElementById('sale_quantity');
	const warningDiv = document.getElementById('crop_stock_warning');
	const warningMsg = document.getElementById('crop_stock_warning_msg');
	
	if (select.value && select.selectedIndex > 0) {
		productInput.value = select.options[select.selectedIndex].getAttribute('data-name');
		if (livestockSelect) livestockSelect.value = '';
		if (inventorySelect) inventorySelect.value = '';
		
		// Auto-calculate cost from inventory items + expenses used in crop
		const selectedOption = select.options[select.selectedIndex];
		const yield = parseFloat(selectedOption.getAttribute('data-yield') || 0);
		const sold = parseFloat(selectedOption.getAttribute('data-sold') || 0);
		const remaining = parseFloat(selectedOption.getAttribute('data-remaining') || 0);
		
		// Check crop stock
		if (yield > 0) {
			// Set max quantity to remaining stock
			if (quantityInput) {
				quantityInput.setAttribute('max', remaining);
				const currentQty = parseFloat(quantityInput.value || 1);
				if (currentQty > remaining) {
					quantityInput.value = Math.max(0, remaining);
				}
			}
			
			// Show warning if stock is low or out
			if (warningDiv && warningMsg) {
				if (remaining <= 0) {
					warningMsg.textContent = `⚠️ No stock available! This crop has been fully sold (${sold.toFixed(2)} kg sold out of ${yield.toFixed(2)} kg yield).`;
					warningDiv.classList.remove('d-none');
					warningDiv.classList.remove('alert-warning');
					warningDiv.classList.add('alert-danger');
				} else if (remaining < (yield * 0.1)) {
					warningMsg.textContent = `⚠️ Low stock! Only ${remaining.toFixed(2)} kg remaining (${sold.toFixed(2)} kg sold out of ${yield.toFixed(2)} kg yield).`;
					warningDiv.classList.remove('d-none');
					warningDiv.classList.remove('alert-danger');
					warningDiv.classList.add('alert-warning');
				} else {
					warningDiv.classList.add('d-none');
				}
			}
		} else {
			// No yield set
			if (warningDiv && warningMsg) {
				warningMsg.textContent = 'ℹ️ Yield not set for this crop. Stock tracking unavailable.';
				warningDiv.classList.remove('d-none');
				warningDiv.classList.remove('alert-danger');
				warningDiv.classList.add('alert-info');
			}
			if (quantityInput) {
				quantityInput.removeAttribute('max');
			}
		}
		const seedCost = parseFloat(selectedOption.getAttribute('data-seed-cost') || 0);
		const seedQty = parseFloat(selectedOption.getAttribute('data-seed-qty') || 0);
		const fertilizerCost = parseFloat(selectedOption.getAttribute('data-fertilizer-cost') || 0);
		const fertilizerQty = parseFloat(selectedOption.getAttribute('data-fertilizer-qty') || 0);
		const pesticideCost = parseFloat(selectedOption.getAttribute('data-pesticide-cost') || 0);
		const pesticideQty = parseFloat(selectedOption.getAttribute('data-pesticide-qty') || 0);
		const inventoryTotalCost = parseFloat(selectedOption.getAttribute('data-inventory-cost') || 0);
		const expensesCost = parseFloat(selectedOption.getAttribute('data-expenses-cost') || 0);
		const totalCostAttr = parseFloat(selectedOption.getAttribute('data-total-cost') || 0);
		const costPerUnitAttr = parseFloat(selectedOption.getAttribute('data-cost-per-unit') || 0);
		
		// Debug logging (can be removed later)
		console.log('Crop Cost Calculation:', {
			yield: yield,
			inventoryTotalCost: inventoryTotalCost,
			expensesCost: expensesCost,
			totalCostAttr: totalCostAttr,
			costPerUnitAttr: costPerUnitAttr
		});
		
		// Combine inventory costs + expenses
		let totalCost = inventoryTotalCost + expensesCost;
		
		// If no combined cost but we have total_cost attribute, use that
		if (totalCost === 0 && totalCostAttr > 0) {
			totalCost = totalCostAttr;
		}
		
		// Calculate cost per kg from combined costs
		let costPerUnit = 0;
		if (yield > 0 && totalCost > 0) {
			costPerUnit = totalCost / yield;
		} else if (yield > 0 && totalCostAttr > 0) {
			// Fallback: use total_cost attribute if available
			costPerUnit = totalCostAttr / yield;
			totalCost = totalCostAttr;
		} else if (costPerUnitAttr > 0) {
			// Use pre-calculated cost per unit
			costPerUnit = costPerUnitAttr;
			if (yield > 0) {
				totalCost = costPerUnit * yield;
			}
		}
		
		const costUnit = selectedOption.getAttribute('data-cost-unit') || 'kg';
		const name = selectedOption.getAttribute('data-name') || 'crop';
		
		console.log('Calculated Cost:', {
			costPerUnit: costPerUnit,
			totalCost: totalCost,
			yield: yield
		});
		
		if (costPerUnit > 0 && yield > 0) {
			// Build detailed breakdown
			let breakdown = [];
			if (inventoryTotalCost > 0) {
				let invBreakdown = [];
				if (seedCost > 0 && seedQty > 0) {
					invBreakdown.push(`Seeds: ₱${(seedCost * seedQty).toFixed(2)}`);
				}
				if (fertilizerCost > 0 && fertilizerQty > 0) {
					invBreakdown.push(`Fertilizer: ₱${(fertilizerCost * fertilizerQty).toFixed(2)}`);
				}
				if (pesticideCost > 0 && pesticideQty > 0) {
					invBreakdown.push(`Pesticide: ₱${(pesticideCost * pesticideQty).toFixed(2)}`);
				}
				if (invBreakdown.length > 0) {
					breakdown.push(`Inventory (${invBreakdown.join(', ')}): ₱${inventoryTotalCost.toFixed(2)}`);
				} else {
					breakdown.push(`Inventory: ₱${inventoryTotalCost.toFixed(2)}`);
				}
			}
			if (expensesCost > 0) {
				breakdown.push(`Expenses: ₱${expensesCost.toFixed(2)}`);
			}
			const detailedBreakdown = breakdown.length > 0 
				? `Breakdown: ${breakdown.join(' + ')} = ₱${totalCost.toFixed(2)} ÷ ${yield.toFixed(2)} kg = ₱${costPerUnit.toFixed(2)}/kg`
				: '';
			
			setAutoCostContext(`${name} (inventory + expenses)`, costPerUnit, costUnit, true, detailedBreakdown, totalCost, yield);
		} else {
			// No cost data available - show helpful message
			const hint = document.getElementById('auto_cost_hint');
			if (hint) {
				hint.classList.remove('text-success', 'text-muted');
				hint.classList.add('text-warning');
				let message = `No cost data found for ${name}. `;
				if (yield > 0) {
					message += `To auto-calculate cost, please:`;
					message += `<br>1. Link inventory items (seeds, fertilizer, pesticide) to this crop in the CROPS module, OR`;
					message += `<br>2. Add expenses linked to this crop in the EXPENSES module.`;
				} else {
					message += `Please set the yield (kg) for this crop first.`;
				}
				hint.innerHTML = message;
			}
			setAutoCostContext(`${name}`, 0, costUnit, false);
		}
	} else {
		if (warningDiv) warningDiv.classList.add('d-none');
		if (quantityInput) quantityInput.removeAttribute('max');
		clearAutoCostContext();
	}
}
function updateProductFromInventory() {
	const select = document.getElementById('inventory_select');
	const productInput = document.getElementById('product_name');
	const cropSelect = document.getElementById('crop_select');
	const livestockSelect = document.getElementById('livestock_select');
	const quantityInput = document.getElementById('sale_quantity');
	const warningDiv = document.getElementById('inventory_qty_warning');
	const warningMsg = document.getElementById('inventory_qty_warning_msg');
	
	if (select.value) {
		productInput.value = select.options[select.selectedIndex].getAttribute('data-name');
		cropSelect.value = '';
		livestockSelect.value = '';
		
		const availableQty = parseFloat(select.options[select.selectedIndex].getAttribute('data-quantity') || 0);
		const unit = select.options[select.selectedIndex].getAttribute('data-unit') || '';
		
		if (availableQty > 0) {
			if (quantityInput) {
				quantityInput.setAttribute('max', availableQty);
				quantityInput.setAttribute('step', '0.01');
				const currentQty = parseFloat(quantityInput.value || 1);
				quantityInput.value = Math.min(currentQty, availableQty);
			}
			if (warningDiv) warningDiv.classList.add('d-none');
		} else {
			if (warningDiv && warningMsg) {
				warningMsg.textContent = 'This inventory item has no available stock.';
				warningDiv.classList.remove('d-none');
			}
		}
		clearAutoCostContext();
	} else {
		if (warningDiv) warningDiv.classList.add('d-none');
	}
}

function updateProductFromLivestock() {
	const select = document.getElementById('livestock_select');
	const productInput = document.getElementById('product_name');
	const cropSelect = document.getElementById('crop_select');
	const inventorySelect = document.getElementById('inventory_select');
	const quantityInput = document.getElementById('sale_quantity');
	const warningDiv = document.getElementById('livestock_qty_warning');
	const warningMsg = document.getElementById('livestock_qty_msg');
	const remainingDiv = document.getElementById('remaining_qty_display');
	
	if (select.value) {
		productInput.value = select.options[select.selectedIndex].getAttribute('data-name');
		cropSelect.value = '';
		if (inventorySelect) inventorySelect.value = '';
		
		const availableQty = parseInt(select.options[select.selectedIndex].getAttribute('data-quantity') || 0);
		if (availableQty > 0) {
			if (quantityInput) {
				quantityInput.setAttribute('max', availableQty);
				quantityInput.value = Math.min(parseInt(quantityInput.value || 1), availableQty);
			}
			if (remainingDiv) {
				remainingDiv.classList.remove('d-none');
				calculateRemaining();
			}
			if (availableQty < 10) {
				warningDiv.classList.remove('d-none');
				warningMsg.textContent = `Warning: Only ${availableQty} available. Make sure sale quantity doesn't exceed this.`;
			} else {
				warningDiv.classList.add('d-none');
			}
		} else {
			warningDiv.classList.remove('d-none');
			warningMsg.textContent = 'Warning: No livestock available for this record.';
			if (remainingDiv) remainingDiv.classList.add('d-none');
		}
		
		// Auto-calculate cost from purchase_price + feed inventory + expenses used in livestock
		const purchasePrice = parseFloat(select.options[select.selectedIndex].getAttribute('data-purchase-price') || 0);
		const feedCost = parseFloat(select.options[select.selectedIndex].getAttribute('data-feed-cost') || 0);
		const feedQty = parseFloat(select.options[select.selectedIndex].getAttribute('data-feed-qty') || 0);
		const feedInventoryCost = parseFloat(select.options[select.selectedIndex].getAttribute('data-feed-inventory-cost') || 0);
		const expensesCost = parseFloat(select.options[select.selectedIndex].getAttribute('data-expenses-cost') || 0);
		
		// Combine purchase_price + feed inventory costs + expenses
		const totalCost = purchasePrice + feedInventoryCost + expensesCost;
		// availableQty already declared above, reuse it
		
		// Calculate cost per head from combined costs
		let costPerUnit = 0;
		if (availableQty > 0 && totalCost > 0) {
			costPerUnit = totalCost / availableQty;
		} else {
			// Fallback to pre-calculated cost per unit
			costPerUnit = parseFloat(select.options[select.selectedIndex].getAttribute('data-cost-per-unit') || 0);
		}
		
		const costUnit = select.options[select.selectedIndex].getAttribute('data-cost-unit') || 'head';
		const name = select.options[select.selectedIndex].getAttribute('data-name') || 'livestock';
		
		if (costPerUnit > 0) {
			// Build detailed breakdown
			let breakdown = [];
			if (purchasePrice > 0) {
				breakdown.push(`Purchase: ₱${purchasePrice.toFixed(2)}`);
			}
			if (feedInventoryCost > 0) {
				breakdown.push(`Feed: ₱${feedInventoryCost.toFixed(2)}`);
			}
			if (expensesCost > 0) {
				breakdown.push(`Expenses: ₱${expensesCost.toFixed(2)}`);
			}
			const detailedBreakdown = breakdown.length > 0 
				? `Breakdown: ${breakdown.join(' + ')} = ₱${totalCost.toFixed(2)} ÷ ${availableQty} heads = ₱${costPerUnit.toFixed(2)}/head`
				: '';
			
			setAutoCostContext(`${name} (purchase + feed + expenses)`, costPerUnit, costUnit, true, detailedBreakdown, totalCost, availableQty);
		} else {
			setAutoCostContext(`${name}`, 0, costUnit, false);
		}
	} else {
		warningDiv.classList.add('d-none');
		if (remainingDiv) remainingDiv.classList.add('d-none');
		if (quantityInput) {
			quantityInput.removeAttribute('max');
		}
		clearAutoCostContext();
	}
}

function calculateRemaining() {
	const select = document.getElementById('livestock_select');
	const quantityInput = document.getElementById('sale_quantity');
	const remainingDiv = document.getElementById('remaining_qty_display');
	const remainingValue = document.getElementById('remaining_qty_value');
	
	if (select && select.value && quantityInput && remainingValue) {
		const availableQty = parseInt(select.options[select.selectedIndex].getAttribute('data-quantity') || 0);
		const saleQty = parseInt(quantityInput.value || 0);
		
		if (availableQty > 0 && saleQty > 0) {
			const remaining = Math.max(0, availableQty - saleQty);
			remainingValue.textContent = remaining + ' heads';
			
			if (remaining === 0) {
				remainingValue.className = 'fs-4 text-danger ms-2';
			} else if (remaining < 10) {
				remainingValue.className = 'fs-4 text-warning ms-2';
			} else {
				remainingValue.className = 'fs-4 text-success ms-2';
			}
			
			if (remainingDiv) remainingDiv.classList.remove('d-none');
		} else {
			if (remainingDiv) remainingDiv.classList.add('d-none');
		}
	}
}

document.addEventListener('DOMContentLoaded', function() {
	initDataTable('#salesTable');
	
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
	
	const urlParams = new URLSearchParams(window.location.search);
	const livestockId = urlParams.get('livestock_id');
	if (livestockId) {
		const select = document.getElementById('livestock_select');
		if (select) {
			select.value = livestockId;
			updateProductFromLivestock();
		}
	}
	
	const quantityInput = document.getElementById('sale_quantity');
	if (quantityInput) {
		quantityInput.addEventListener('input', function() {
			calculateRemaining();
			checkCropStock();
			recalcAutoCost();
		});
		// Also trigger on change event
		quantityInput.addEventListener('change', function() {
			recalcAutoCost();
		});
	}
	
	// Add event listener for crop select (in addition to onchange attribute)
	const cropSelect = document.getElementById('crop_select');
	if (cropSelect) {
		cropSelect.addEventListener('change', function() {
			updateProductFromCrop();
		});
		// Trigger calculation if crop is already selected on page load
		if (cropSelect.value) {
			setTimeout(function() {
				updateProductFromCrop();
			}, 100);
		}
	}
	
	// Add event listener for livestock select
	const livestockSelect = document.getElementById('livestock_select');
	if (livestockSelect) {
		livestockSelect.addEventListener('change', function() {
			updateProductFromLivestock();
		});
		// Trigger calculation if livestock is already selected on page load
		if (livestockSelect.value) {
			setTimeout(function() {
				updateProductFromLivestock();
			}, 100);
		}
	}
	
	recalcAutoCost();
});

function checkCropStock() {
	const cropSelect = document.getElementById('crop_select');
	const quantityInput = document.getElementById('sale_quantity');
	const warningDiv = document.getElementById('crop_stock_warning');
	const warningMsg = document.getElementById('crop_stock_warning_msg');
	
	if (cropSelect && cropSelect.value && quantityInput && warningDiv && warningMsg) {
		const yield = parseFloat(cropSelect.options[cropSelect.selectedIndex].getAttribute('data-yield') || 0);
		const remaining = parseFloat(cropSelect.options[cropSelect.selectedIndex].getAttribute('data-remaining') || 0);
		const saleQty = parseFloat(quantityInput.value || 0);
		
		if (yield > 0 && saleQty > remaining) {
			warningMsg.textContent = `⚠️ Warning: Trying to sell ${saleQty.toFixed(2)} kg but only ${remaining.toFixed(2)} kg available!`;
			warningDiv.classList.remove('d-none');
			warningDiv.classList.remove('alert-info');
			warningDiv.classList.remove('alert-warning');
			warningDiv.classList.add('alert-danger');
		} else if (yield > 0) {
			// Stock is OK, but keep existing warning if any
			if (remaining <= 0 || remaining < (yield * 0.1)) {
				// Keep the existing warning
			} else {
				warningDiv.classList.add('d-none');
	}
		}
	}
}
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


