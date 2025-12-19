<?php
// Start session and get user info BEFORE any output
session_start();
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/functions.php';

$user_id = intval($_SESSION['user_id'] ?? 0);
$user_role = $_SESSION['user_role'] ?? 'user';
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Ensure table has all expected columns before any operations
ensure_livestock_columns($conn);

// Admin \"view-only\" mode when inspecting a specific farmer account
$view_user_id = 0;
$view_mode = false;
if ($user_role === 'admin' && isset($_GET['user_id'])) {
	$view_user_id = intval($_GET['user_id']);
	if ($view_user_id > 0 && $view_user_id !== $user_id) {
		$view_mode = true; // Admin is viewing another user's data only
	}
}
$success_msg = $_SESSION['livestock_success'] ?? '';
$error_msg = $_SESSION['livestock_error'] ?? '';
unset($_SESSION['livestock_success'], $_SESSION['livestock_error']);

// DELETE LIVESTOCK - Must be BEFORE header.php
if ($action === 'delete') {
	// Block delete when admin is in view-only mode for another user
	if ($view_mode) {
		header('Location: livestock.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_GET['id'] ?? 0);
	if ($id > 0) {
		$check = mysqli_query($conn, "SELECT livestock_type, created_by FROM livestock WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				$livestock_type = $row['livestock_type'];
				mysqli_query($conn, "DELETE FROM livestock WHERE id=$id");
				log_audit($conn, $user_id, 'DELETE', 'livestock', $id, "Deleted livestock: $livestock_type");
			}
		}
	}
	header('Location: livestock.php?deleted=1'); exit;
}

$feed_inventory_items = [];
$feed_result = fetch_inventory_options($conn, $user_id, $user_role, ['feed']);
if ($feed_result && mysqli_num_rows($feed_result) > 0) {
	while ($row = mysqli_fetch_assoc($feed_result)) {
		$feed_inventory_items[] = $row;
	}
}

$vaccine_inventory_items = [];
$vaccine_result = fetch_inventory_options($conn, $user_id, $user_role, ['vaccine', 'medicine', 'veterinary']);
if ($vaccine_result && mysqli_num_rows($vaccine_result) > 0) {
	while ($row = mysqli_fetch_assoc($vaccine_result)) {
		$vaccine_inventory_items[] = $row;
	}
}

// Ensure new livestock columns exist to avoid prepare/insert failures
function ensure_livestock_columns(mysqli $conn): void {
	$cols = [
		'feed_inventory_id'   => 'INT NULL',
		'feed_qty_used'       => 'DECIMAL(10,2) NULL DEFAULT NULL',
		'vaccine_inventory_id'=> 'INT NULL',
		'vaccine_qty_used'    => 'DECIMAL(10,2) NULL DEFAULT NULL',
		'purchase_price'      => 'DECIMAL(12,2) DEFAULT 0',
		'gender'              => "ENUM('male','female','unknown') DEFAULT 'unknown'",
		'tag_id'              => 'VARCHAR(50) NULL',
		'location'            => 'VARCHAR(150) NULL',
		'source'              => 'VARCHAR(50) NULL',
		'housing_type'        => 'VARCHAR(50) NULL',
		'breeding_date'       => 'DATE NULL',
		'slaughter_date'      => 'DATE NULL'
	];
	foreach ($cols as $col => $def) {
		$check = mysqli_query($conn, "SHOW COLUMNS FROM livestock LIKE '$col'");
		if (!$check || mysqli_num_rows($check) === 0) {
			mysqli_query($conn, "ALTER TABLE livestock ADD COLUMN $col $def");
		}
	}
}

// Create or update an expense entry for livestock purchase
function upsert_livestock_purchase_expense(mysqli $conn, int $livestock_id, float $amount, int $user_id, string $livestock_type, ?string $expense_date = null, ?string $breed = null, ?int $quantity = null): void {
	if ($amount <= 0) { return; }
	$livestock_id = intval($livestock_id);
	$amount = floatval($amount);
	$date = $expense_date ?: date('Y-m-d');
	
	// Create descriptive expense name with livestock type, breed, and quantity
	$name_parts = [];
	$name_parts[] = $livestock_type;
	if (!empty($breed)) {
		$name_parts[] = $breed;
	}
	if (!empty($quantity) && $quantity > 0) {
		$name_parts[] = "($quantity " . ($quantity == 1 ? 'head' : 'heads') . ")";
	}
	$name = mysqli_real_escape_string($conn, implode(' - ', $name_parts));
	
	$category = 'livestock';
	$desc = mysqli_real_escape_string($conn, "Purchase of $livestock_type" . (!empty($breed) ? " ($breed)" : "") . (!empty($quantity) && $quantity > 0 ? " - Quantity: $quantity" : ""));
	
	$existing = mysqli_query($conn, "SELECT id FROM expenses WHERE livestock_id = $livestock_id AND category = 'livestock' LIMIT 1");
	if ($existing && mysqli_num_rows($existing) > 0) {
		$row = mysqli_fetch_assoc($existing);
		$expId = intval($row['id']);
		mysqli_query($conn, "
			UPDATE expenses 
			SET expense_name = '$name', amount = $amount, expense_date = '$date', category = '$category', description = '$desc', created_by = $user_id 
			WHERE id = $expId
		");
	} else {
		mysqli_query($conn, "
			INSERT INTO expenses (expense_name, category, amount, expense_date, description, livestock_id, created_by, created_at)
			VALUES ('$name', '$category', $amount, '$date', '$desc', $livestock_id, $user_id, NOW())
		");
	}
}

if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	// Block create when admin is in view-only mode
	if ($view_mode) {
		header('Location: livestock.php?user_id=' . $view_user_id);
		exit;
	}
	
	// Make sure required columns exist before inserting
	ensure_livestock_columns($conn);
	$livestock_type = mysqli_real_escape_string($conn, trim($_POST['livestock_type'] ?? ''));
	$breed = mysqli_real_escape_string($conn, trim($_POST['breed'] ?? ''));
	$quantity = intval($_POST['quantity'] ?? 1);
	$birth_date = !empty($_POST['birth_date']) ? mysqli_real_escape_string($conn, $_POST['birth_date']) : null;
	$age_days = !empty($_POST['age_days']) ? intval($_POST['age_days']) : null;
	
	// Auto-calculate age from birth_date if age_days is not provided but birth_date is
	if (empty($age_days) && !empty($birth_date)) {
		$birth = new DateTime($birth_date);
		$today = new DateTime();
		$diff = $today->diff($birth);
		$age_days = $diff->days;
	}
	
	$weight_kg = !empty($_POST['weight_kg']) ? floatval($_POST['weight_kg']) : null;
	$health_status = mysqli_real_escape_string($conn, $_POST['health_status'] ?? 'healthy');
	$feed_type = mysqli_real_escape_string($conn, trim($_POST['feed_type'] ?? ''));
	$vaccination_date = !empty($_POST['vaccination_date']) ? mysqli_real_escape_string($conn, $_POST['vaccination_date']) : null;
	$notes = mysqli_real_escape_string($conn, trim($_POST['notes'] ?? ''));
	$feed_inventory_raw = intval($_POST['feed_inventory_id'] ?? 0);
	$feed_qty_raw = floatval($_POST['feed_qty_used'] ?? 0);
	$vaccine_inventory_raw = intval($_POST['vaccine_inventory_id'] ?? 0);
	$vaccine_qty_raw = floatval($_POST['vaccine_qty_used'] ?? 0);
	$purchase_price = floatval($_POST['purchase_price'] ?? 0);
	$gender = mysqli_real_escape_string($conn, $_POST['gender'] ?? 'unknown');
	$tag_id = ''; // Removed from form, keep for backward compatibility
	$location = !empty(trim($_POST['location'] ?? '')) ? mysqli_real_escape_string($conn, trim($_POST['location'])) : null;
	$source = !empty(trim($_POST['source'] ?? '')) ? mysqli_real_escape_string($conn, trim($_POST['source'])) : null;
	$housing_type = !empty(trim($_POST['housing_type'] ?? '')) ? mysqli_real_escape_string($conn, trim($_POST['housing_type'])) : null;
	$breeding_date = !empty($_POST['breeding_date']) ? mysqli_real_escape_string($conn, $_POST['breeding_date']) : null;
	$slaughter_date = !empty($_POST['slaughter_date']) ? mysqli_real_escape_string($conn, $_POST['slaughter_date']) : null;
	$calendar_event_type = mysqli_real_escape_string($conn, trim($_POST['calendar_event_type'] ?? ''));
	$calendar_event_date = !empty($_POST['calendar_event_date']) ? mysqli_real_escape_string($conn, $_POST['calendar_event_date']) : null;
	$auto_feed_schedule = isset($_POST['auto_feed_schedule']) ? 1 : 0;
	$feed_schedule_frequency = 1; // Always daily feeding
	$feed_schedule_months = intval($_POST['feed_schedule_months'] ?? 1);
	if ($feed_schedule_months < 1) { $feed_schedule_months = 1; }
	$feed_schedule_duration = $feed_schedule_months * 4; // convert months to approx weeks
	$feed_schedule_start = !empty($_POST['feed_schedule_start']) ? mysqli_real_escape_string($conn, $_POST['feed_schedule_start']) : null;
	$inventory_errors = [];
	if ($feed_inventory_raw > 0 && $feed_qty_raw > 0) {
		$validation = validate_inventory_link($conn, $feed_inventory_raw, $feed_qty_raw, $user_id, $user_role);
		if (!$validation['valid']) {
			$inventory_errors[] = $validation['message'];
		}
	}
	if ($vaccine_inventory_raw > 0 && $vaccine_qty_raw > 0) {
		$validation = validate_inventory_link($conn, $vaccine_inventory_raw, $vaccine_qty_raw, $user_id, $user_role);
		if (!$validation['valid']) {
			$inventory_errors[] = $validation['message'];
		}
	}
	if (!empty($inventory_errors)) {
		$_SESSION['livestock_error'] = implode(' ', array_unique($inventory_errors));
		header('Location: livestock.php');
		exit;
	}
	
	if ($livestock_type !== '') {
		$feed_inventory_id = $feed_inventory_raw > 0 ? $feed_inventory_raw : null;
		$feed_qty_used = $feed_qty_raw > 0 ? $feed_qty_raw : null;
		$vaccine_inventory_id = $vaccine_inventory_raw > 0 ? $vaccine_inventory_raw : null;
		$vaccine_qty_used = $vaccine_qty_raw > 0 ? $vaccine_qty_raw : null;
		$stmt = mysqli_prepare($conn, "INSERT INTO livestock (livestock_type, breed, quantity, birth_date, age_days, weight_kg, health_status, feed_type, vaccination_date, notes, feed_inventory_id, feed_qty_used, vaccine_inventory_id, vaccine_qty_used, purchase_price, gender, tag_id, location, source, housing_type, breeding_date, slaughter_date, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
		if ($stmt) {
			// Type string: ssisidssssididdsssssssi (23 params)
			$bind_result = mysqli_stmt_bind_param(
				$stmt,
				'ssisidssssididdsssssssi',
				$livestock_type,
				$breed,
				$quantity,
				$birth_date,
				$age_days,
				$weight_kg,
				$health_status,
				$feed_type,
				$vaccination_date,
				$notes,
				$feed_inventory_id,
				$feed_qty_used,
				$vaccine_inventory_id,
				$vaccine_qty_used,
				$purchase_price,
				$gender,
				$tag_id,
				$location,
				$source,
				$housing_type,
				$breeding_date,
				$slaughter_date,
				$user_id
			);
			if ($bind_result) {
				mysqli_stmt_execute($stmt);
				$new_id = mysqli_insert_id($conn);
				mysqli_stmt_close($stmt);
			} else {
				$_SESSION['livestock_error'] = 'Error binding parameters: ' . mysqli_error($conn);
				header('Location: livestock.php');
				exit;
			}
		} else {
			// If prepare failed, log the error and try direct insert
			$prepare_error = mysqli_error($conn);
			error_log("Livestock INSERT prepare failed: $prepare_error");
			
			// Try direct SQL insert as last resort (with all fields)
			$location_sql = $location !== null ? "'" . mysqli_real_escape_string($conn, $location) . "'" : 'NULL';
			$source_sql = $source !== null ? "'" . mysqli_real_escape_string($conn, $source) . "'" : 'NULL';
			$housing_type_sql = $housing_type !== null ? "'" . mysqli_real_escape_string($conn, $housing_type) . "'" : 'NULL';
			$birth_date_sql = $birth_date !== null ? "'" . mysqli_real_escape_string($conn, $birth_date) . "'" : 'NULL';
			$age_days_sql = $age_days !== null ? $age_days : 'NULL';
			$weight_kg_sql = $weight_kg !== null ? $weight_kg : 'NULL';
			$vaccination_date_sql = $vaccination_date !== null ? "'" . mysqli_real_escape_string($conn, $vaccination_date) . "'" : 'NULL';
			$breeding_date_sql = $breeding_date !== null ? "'" . mysqli_real_escape_string($conn, $breeding_date) . "'" : 'NULL';
			$slaughter_date_sql = $slaughter_date !== null ? "'" . mysqli_real_escape_string($conn, $slaughter_date) . "'" : 'NULL';
			$feed_inventory_id_sql = $feed_inventory_id !== null ? $feed_inventory_id : 'NULL';
			$feed_qty_used_sql = $feed_qty_used !== null ? $feed_qty_used : 'NULL';
			$vaccine_inventory_id_sql = $vaccine_inventory_id !== null ? $vaccine_inventory_id : 'NULL';
			$vaccine_qty_used_sql = $vaccine_qty_used !== null ? $vaccine_qty_used : 'NULL';
			
			$sql = "INSERT INTO livestock (livestock_type, breed, quantity, birth_date, age_days, weight_kg, health_status, feed_type, vaccination_date, notes, feed_inventory_id, feed_qty_used, vaccine_inventory_id, vaccine_qty_used, purchase_price, gender, tag_id, location, source, housing_type, breeding_date, slaughter_date, created_by, created_at) VALUES (
				'" . mysqli_real_escape_string($conn, $livestock_type) . "',
				'" . mysqli_real_escape_string($conn, $breed) . "',
				$quantity,
				$birth_date_sql,
				$age_days_sql,
				$weight_kg_sql,
				'" . mysqli_real_escape_string($conn, $health_status) . "',
				'" . mysqli_real_escape_string($conn, $feed_type) . "',
				$vaccination_date_sql,
				'" . mysqli_real_escape_string($conn, $notes) . "',
				$feed_inventory_id_sql,
				$feed_qty_used_sql,
				$vaccine_inventory_id_sql,
				$vaccine_qty_used_sql,
				$purchase_price,
				'" . mysqli_real_escape_string($conn, $gender) . "',
				'" . mysqli_real_escape_string($conn, $tag_id) . "',
				$location_sql,
				$source_sql,
				$housing_type_sql,
				$breeding_date_sql,
				$slaughter_date_sql,
				$user_id,
				NOW()
			)";
			
			if (mysqli_query($conn, $sql)) {
				$new_id = mysqli_insert_id($conn);
			} else {
				$_SESSION['livestock_error'] = 'Database error while adding livestock: ' . mysqli_error($conn);
				header('Location: livestock.php');
				exit;
			}
		}
		
		log_audit($conn, $user_id, 'CREATE', 'livestock', $new_id, "Created livestock: $livestock_type");
		log_cloud_sync($conn, 'insert', 'livestock', $new_id, 'pending');
		create_notification($conn, $user_id, "Livestock record added: $livestock_type");
		
		// Record purchase expense if applicable (any price > 0)
		// Always use today's date for expense_date (when purchase is made), not birth_date
		if ($purchase_price > 0) {
			upsert_livestock_purchase_expense($conn, $new_id, $purchase_price, $user_id, $livestock_type, date('Y-m-d'), $breed, $quantity);
		}
		
		// Auto-generate calendar events
		auto_generate_livestock_events($conn, $new_id);
		
		// Create calendar event from quick selection
		if (!empty($calendar_event_type) && !empty($calendar_event_date)) {
			// Normalize event type to ensure consistency
			$normalized_event_type = strtolower(trim($calendar_event_type));
			// Normalize health check variants
			if (strpos($normalized_event_type, 'health') !== false) {
				$normalized_event_type = 'health_check';
			}
			// Normalize sale/slaughter variants
			if (strpos($normalized_event_type, 'sale') !== false || strpos($normalized_event_type, 'slaughter') !== false) {
				$normalized_event_type = 'sale';
			}
			
			$event_titles = [
				'breeding' => "Breeding: $livestock_type",
				'weight_check' => "Weight Check: $livestock_type",
				'health_check' => "Health Check: $livestock_type",
				'sale' => "Slaughter/Sale: $livestock_type",
				'other' => "Livestock Event: $livestock_type"
			];
			$event_title = $event_titles[$normalized_event_type] ?? "Livestock Event: $livestock_type";
			$event_desc = "Scheduled event for $livestock_type" . ($breed ? " ($breed)" : "");
			
			// Check if event already exists
			$check = mysqli_query($conn, "
				SELECT id FROM calendar_events 
				WHERE related_livestock_id = $new_id 
				AND event_type = '$normalized_event_type' 
				AND event_date = '$calendar_event_date'
			");
			
			if (!$check || mysqli_num_rows($check) === 0) {
				mysqli_query($conn, "
					INSERT INTO calendar_events (title, description, event_date, event_type, related_livestock_id, created_by, created_at)
					VALUES ('$event_title', '$event_desc', '$calendar_event_date', '$normalized_event_type', $new_id, $user_id, NOW())
				");
			}
		}
		
		if ($auto_feed_schedule && $feed_schedule_frequency > 0) {
			$duration_weeks = $feed_schedule_duration > 0 ? $feed_schedule_duration : 4;
			create_auto_feed_schedule($conn, $new_id, $feed_schedule_frequency, $duration_weeks, $feed_schedule_start, $user_id);
		}
		
		// Update total_cost: purchase_price + expenses (if any)
		mysqli_query($conn, "UPDATE livestock SET total_cost = COALESCE(purchase_price, 0) + (SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE livestock_id = $new_id) WHERE id = $new_id");
		
		$has_manual_inventory = ($feed_inventory_raw > 0 && $feed_qty_raw > 0);
		if ($has_manual_inventory) {
			link_livestock_inventory($conn, $new_id, $user_id, [
				'feed_inventory_id' => $feed_inventory_raw,
				'feed_qty_used' => $feed_qty_raw
			]);
		} else {
			auto_deduct_feed($conn, $feed_type, $quantity, $user_id, $new_id);
		}
		
		// Link vaccine inventory if selected
		if ($vaccine_inventory_raw > 0 && $vaccine_qty_raw > 0) {
			link_inventory_usage($conn, $vaccine_inventory_raw, $vaccine_qty_raw, 'livestock', $new_id, $user_id, "Vaccine for $livestock_type");
		}
	}
	$_SESSION['livestock_success'] = 'Livestock record added successfully.';
	header('Location: livestock.php');
	exit;
}

if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	// Block update when admin is in view-only mode
	if ($view_mode) {
		header('Location: livestock.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_POST['id'] ?? 0);
	
	// Ensure columns exist for update path
	ensure_livestock_columns($conn);
	$livestock_type = mysqli_real_escape_string($conn, trim($_POST['livestock_type'] ?? ''));
	$breed = mysqli_real_escape_string($conn, trim($_POST['breed'] ?? ''));
	$quantity = intval($_POST['quantity'] ?? 1);
	$birth_date = !empty($_POST['birth_date']) ? mysqli_real_escape_string($conn, $_POST['birth_date']) : null;
	$age_days = !empty($_POST['age_days']) ? intval($_POST['age_days']) : null;
	
	// Auto-calculate age from birth_date if age_days is not provided but birth_date is
	if (empty($age_days) && !empty($birth_date)) {
		$birth = new DateTime($birth_date);
		$today = new DateTime();
		$diff = $today->diff($birth);
		$age_days = $diff->days;
	}
	
	$weight_kg = !empty($_POST['weight_kg']) ? floatval($_POST['weight_kg']) : null;
	$health_status = mysqli_real_escape_string($conn, $_POST['health_status'] ?? 'healthy');
	$feed_type = mysqli_real_escape_string($conn, trim($_POST['feed_type'] ?? ''));
	$vaccination_date = !empty($_POST['vaccination_date']) ? mysqli_real_escape_string($conn, $_POST['vaccination_date']) : null;
	$notes = mysqli_real_escape_string($conn, trim($_POST['notes'] ?? ''));
	$feed_inventory_raw = intval($_POST['feed_inventory_id'] ?? 0);
	$feed_qty_raw = floatval($_POST['feed_qty_used'] ?? 0);
	$vaccine_inventory_raw = intval($_POST['vaccine_inventory_id'] ?? 0);
	$vaccine_qty_raw = floatval($_POST['vaccine_qty_used'] ?? 0);
	$purchase_price = floatval($_POST['purchase_price'] ?? 0);
	$gender = mysqli_real_escape_string($conn, $_POST['gender'] ?? 'unknown');
	$tag_id = ''; // Removed from form, keep for backward compatibility
	$location = !empty(trim($_POST['location'] ?? '')) ? mysqli_real_escape_string($conn, trim($_POST['location'])) : null;
	$source = !empty(trim($_POST['source'] ?? '')) ? mysqli_real_escape_string($conn, trim($_POST['source'])) : null;
	$housing_type = !empty(trim($_POST['housing_type'] ?? '')) ? mysqli_real_escape_string($conn, trim($_POST['housing_type'])) : null;
	$breeding_date = !empty($_POST['breeding_date']) ? mysqli_real_escape_string($conn, $_POST['breeding_date']) : null;
	$slaughter_date = !empty($_POST['slaughter_date']) ? mysqli_real_escape_string($conn, $_POST['slaughter_date']) : null;
	$auto_feed_schedule = isset($_POST['auto_feed_schedule']) ? 1 : 0;
	$feed_schedule_months = intval($_POST['feed_schedule_months'] ?? 1);
	if ($feed_schedule_months < 1) { $feed_schedule_months = 1; }
	$feed_schedule_frequency = 1;
	$feed_schedule_duration = $feed_schedule_months * 4;
	$feed_schedule_start = !empty($_POST['feed_schedule_start']) ? mysqli_real_escape_string($conn, $_POST['feed_schedule_start']) : null;
	$inventory_errors = [];
	if ($feed_inventory_raw > 0 && $feed_qty_raw > 0) {
		$validation = validate_inventory_link($conn, $feed_inventory_raw, $feed_qty_raw, $user_id, $user_role);
		if (!$validation['valid']) {
			$inventory_errors[] = $validation['message'];
		}
	}
	if ($vaccine_inventory_raw > 0 && $vaccine_qty_raw > 0) {
		$validation = validate_inventory_link($conn, $vaccine_inventory_raw, $vaccine_qty_raw, $user_id, $user_role);
		if (!$validation['valid']) {
			$inventory_errors[] = $validation['message'];
		}
	}
	if (!empty($inventory_errors)) {
		$_SESSION['livestock_error'] = implode(' ', array_unique($inventory_errors));
		header('Location: livestock.php');
		exit;
	}
	
	if ($id > 0 && $livestock_type !== '') {
		$check = mysqli_query($conn, "SELECT created_by FROM livestock WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				$feed_inventory_id = $feed_inventory_raw > 0 ? $feed_inventory_raw : null;
				$feed_qty_used = $feed_qty_raw > 0 ? $feed_qty_raw : null;
				$stmt = mysqli_prepare($conn, "UPDATE livestock SET livestock_type=?, breed=?, quantity=?, birth_date=?, age_days=?, weight_kg=?, health_status=?, feed_type=?, vaccination_date=?, notes=?, feed_inventory_id=?, feed_qty_used=?, vaccine_inventory_id=?, vaccine_qty_used=?, purchase_price=?, gender=?, tag_id=?, location=?, source=?, housing_type=?, breeding_date=?, slaughter_date=?, updated_at=NOW() WHERE id=?");
			// Type string: ssisidssssididdsssssssi (23 params)
				mysqli_stmt_bind_param(
					$stmt,
				'ssisidssssididdsssssssi',
					$livestock_type,
					$breed,
					$quantity,
					$birth_date,
					$age_days,
					$weight_kg,
					$health_status,
					$feed_type,
					$vaccination_date,
					$notes,
					$feed_inventory_id,
					$feed_qty_used,
					$vaccine_inventory_id,
					$vaccine_qty_used,
					$purchase_price,
					$gender,
					$tag_id,
					$location,
					$source,
					$housing_type,
					$breeding_date,
					$slaughter_date,
					$id
				);
				mysqli_stmt_execute($stmt);
				mysqli_stmt_close($stmt);
				
				log_audit($conn, $user_id, 'UPDATE', 'livestock', $id, "Updated livestock: $livestock_type");
				log_cloud_sync($conn, 'update', 'livestock', $id, 'pending');
				create_notification($conn, $user_id, "✏️ Livestock record updated: $livestock_type");
				
				// Record purchase expense if applicable
				// Always use today's date for expense_date (when purchase is made), not birth_date
				if ($purchase_price > 0) {
					upsert_livestock_purchase_expense($conn, $id, $purchase_price, $user_id, $livestock_type, date('Y-m-d'), $breed, $quantity);
				}
				
				// Auto-generate calendar events and record weight if updated
				if (!empty($_POST['weight_kg']) && floatval($_POST['weight_kg']) > 0) {
					record_livestock_weight($conn, $id, floatval($_POST['weight_kg']), $user_id);
				}
				auto_generate_livestock_events($conn, $id);
				
				if ($auto_feed_schedule && $feed_schedule_frequency > 0) {
					$duration_weeks = $feed_schedule_duration > 0 ? $feed_schedule_duration : 4;
					create_auto_feed_schedule($conn, $id, $feed_schedule_frequency, $duration_weeks, $feed_schedule_start, $user_id);
				}
				
				// Update total_cost: purchase_price + expenses
				mysqli_query($conn, "UPDATE livestock SET total_cost = COALESCE(purchase_price, 0) + (SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE livestock_id = $id) WHERE id = $id");
				
				restore_inventory_usage($conn, 'livestock', $id);
				$has_manual_inventory = ($feed_inventory_raw > 0 && $feed_qty_raw > 0);
				if ($has_manual_inventory) {
					link_livestock_inventory($conn, $id, $user_id, [
						'feed_inventory_id' => $feed_inventory_raw,
						'feed_qty_used' => $feed_qty_raw
					]);
				} elseif (!empty($feed_type)) {
					auto_deduct_feed($conn, $feed_type, $quantity, $user_id, $id);
				}
				
				// Link vaccine inventory if selected
				if ($vaccine_inventory_raw > 0 && $vaccine_qty_raw > 0) {
					link_inventory_usage($conn, $vaccine_inventory_raw, $vaccine_qty_raw, 'livestock', $id, $user_id, "Vaccine for $livestock_type");
				}
				$_SESSION['livestock_success'] = 'Livestock record updated successfully.';
			}
		}
	}
	header('Location: livestock.php');
	exit;
}

if ($action === 'update_weight') {
	// Block inline weight update when in view-only mode
	if ($view_mode) {
		header('Location: livestock.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_POST['id'] ?? 0);
	$weight_kg = !empty($_POST['weight_kg']) ? floatval($_POST['weight_kg']) : null;
	
	if ($id > 0 && $weight_kg !== null && $weight_kg > 0) {
		$check = mysqli_query($conn, "SELECT created_by, livestock_type FROM livestock WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				// Update weight
				mysqli_query($conn, "UPDATE livestock SET weight_kg = $weight_kg, updated_at = NOW() WHERE id = $id");
				
				// Record weight history and create reminder
				record_livestock_weight($conn, $id, $weight_kg, $user_id);
				
				log_audit($conn, $user_id, 'UPDATE', 'livestock', $id, "Updated weight: {$row['livestock_type']} to {$weight_kg} kg");
				$_SESSION['livestock_success'] = "Weight updated successfully: {$weight_kg} kg";
			}
		}
	}
	header('Location: livestock.php');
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

if ($user_role === 'admin') {
	// Admin view: either system-wide or view-only for a specific farmer
	if ($view_mode && $view_user_id > 0) {
		$rows = mysqli_query($conn, "SELECT l.*, u.name AS farmer_name FROM livestock l LEFT JOIN users u ON l.created_by = u.id WHERE l.created_by = $view_user_id ORDER BY l.id DESC");
	} else {
		$rows = mysqli_query($conn, "SELECT l.*, u.name AS farmer_name FROM livestock l LEFT JOIN users u ON l.created_by = u.id ORDER BY l.id DESC");
	}
} else {
	$rows = mysqli_query($conn, "SELECT * FROM livestock WHERE created_by=$user_id ORDER BY id DESC");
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
	<i class="bi bi-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error_msg); ?>
	<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>
<div class="row g-3">
	<div class="col-lg-4">
		<?php if ($view_mode): ?>
		<!-- View-only notice for admin when inspecting a farmer account -->
		<div class="alert alert-info shadow-sm border border-info">
			<div class="d-flex justify-content-between align-items-center">
				<div>
					<i class="bi bi-eye me-2"></i>
					<strong>View Only Mode:</strong> You are viewing <strong class="text-primary"><?php echo $farmer_name ?: 'this farmer'; ?>'s</strong> livestock records. Adding or editing records is disabled.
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
			<h5 class="mb-3"><i class="bi bi-piggy-bank me-1"></i>Add Livestock Record</h5>
			<form method="post" action="">
				<input type="hidden" name="action" value="create">
				
				<!-- Essential Fields (Always Visible) -->
				<div class="mb-3">
					<label class="form-label">Livestock Type *</label>
					<input type="text" name="livestock_type" class="form-control" required placeholder="e.g., Chicken, Pig, Goat, Cow, Duck">
				</div>
				<div class="row">
					<div class="col-md-6 mb-3">
						<label class="form-label">Quantity *</label>
						<input type="number" name="quantity" class="form-control" value="1" min="1" required>
					</div>
					<div class="col-md-6 mb-3" id="purchase_price_container" style="display: none;">
						<label class="form-label">Purchase Price (₱) *</label>
						<input type="number" step="0.01" name="purchase_price" id="purchase_price" class="form-control" placeholder="0.00" min="0" value="0">
						<small class="text-muted">Required when source is "Purchased"</small>
					</div>
				</div>
				
				<!-- Quick Calendar Event Selection -->
				<div class="card mb-3 border-info">
					<div class="card-header bg-info text-white">
						<i class="bi bi-calendar-plus me-2"></i>Quick Schedule Event (Optional)
					</div>
					<div class="card-body">
						<div class="row">
							<div class="col-md-6 mb-2">
								<label class="form-label">Event Type</label>
								<select class="form-select" name="calendar_event_type" id="calendar_event_type" onchange="toggleEventDate()">
									<option value="">-- None --</option>
									<option value="breeding">Breeding</option>
									<option value="weight_check">Weight Check</option>
									<option value="health_check">Health Check</option>
									<option value="sale">Slaughter/Sale</option>
									<option value="other">Other</option>
								</select>
								<small class="text-muted">Select to automatically create calendar event</small>
					</div>
					<div class="col-md-6 mb-2">
								<label class="form-label" id="event_date_label" style="display:none;">Event Date</label>
								<input type="date" name="calendar_event_date" id="calendar_event_date" class="form-control" style="display:none;" required>
								<div id="event_date_placeholder" class="text-muted small">Select event type first</div>
							</div>
						</div>
					</div>
				</div>
				
				<!-- Optional Details (Collapsible) -->
				<div class="accordion mb-3" id="livestockDetailsAccordion">
					<div class="accordion-item">
						<h2 class="accordion-header">
							<button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#basicDetails" aria-expanded="false">
								<i class="bi bi-info-circle me-2"></i>Basic Details (Optional)
							</button>
						</h2>
						<div id="basicDetails" class="accordion-collapse collapse" data-bs-parent="#livestockDetailsAccordion">
							<div class="accordion-body">
								<div class="row">
									<div class="col-md-6 mb-2">
										<label class="form-label">Breed</label>
										<input type="text" name="breed" class="form-control" placeholder="e.g., Broiler, Native">
									</div>
									<div class="col-md-6 mb-2">
										<label class="form-label">Birth Date</label>
										<input type="date" name="birth_date" id="birth_date" class="form-control" onchange="calculateAge()">
					</div>
				</div>
				<div class="row">
					<div class="col-md-6 mb-2">
						<label class="form-label">Age (days)</label>
										<input type="number" name="age_days" id="age_days" class="form-control" readonly>
										<small class="text-muted" id="age_display">Auto-calculated</small>
					</div>
					<div class="col-md-6 mb-2">
						<label class="form-label">Weight (kg)</label>
										<input type="number" step="0.01" name="weight_kg" class="form-control" placeholder="0.00">
					</div>
				</div>
								<div class="row">
									<div class="col-md-6 mb-2">
										<label class="form-label">Health Status</label>
										<select class="form-select" name="health_status">
											<option value="healthy">Healthy</option>
											<option value="sick">Sick</option>
											<option value="recovered">Recovered</option>
											<option value="deceased">Deceased</option>
										</select>
									</div>
									<div class="col-md-6 mb-2">
										<label class="form-label">Gender</label>
										<select class="form-select" name="gender">
											<option value="unknown">Unknown</option>
											<option value="male">Male</option>
											<option value="female">Female</option>
										</select>
									</div>
								</div>
								<div class="row">
									<div class="col-md-6 mb-2">
										<label class="form-label">Location/Pen</label>
										<input type="text" name="location" class="form-control" placeholder="e.g., Pen A, Cage 3, Pasture 1">
										<small class="text-muted">Where the livestock is kept</small>
									</div>
								</div>
								<div class="row">
									<div class="col-md-6 mb-2">
										<label class="form-label">Source</label>
										<select class="form-select" name="source" id="source" onchange="togglePurchasePrice()">
											<option value="">-- Select Source --</option>
											<option value="purchased">Purchased</option>
											<option value="bred">Bred on Farm</option>
											<option value="received">Received/Gift</option>
											<option value="transferred">Transferred</option>
											<option value="other">Other</option>
										</select>
									</div>
									<div class="col-md-6 mb-2">
										<label class="form-label">Housing Type</label>
										<select class="form-select" name="housing_type">
											<option value="">-- Select Housing --</option>
											<option value="pen">Pen</option>
											<option value="cage">Cage</option>
											<option value="free_range">Free Range</option>
											<option value="pasture">Pasture</option>
											<option value="barn">Barn</option>
											<option value="coop">Coop</option>
											<option value="other">Other</option>
										</select>
									</div>
								</div>
							</div>
						</div>
					</div>
					
					<div class="accordion-item">
						<h2 class="accordion-header">
							<button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#feedDetails" aria-expanded="false">
								<i class="bi bi-link-45deg me-2"></i>Feed & Inventory (Optional)
							</button>
						</h2>
						<div id="feedDetails" class="accordion-collapse collapse" data-bs-parent="#livestockDetailsAccordion">
							<div class="accordion-body">
				<div class="mb-2">
					<label class="form-label">Feed Type</label>
					<input type="text" name="feed_type" class="form-control" placeholder="e.g., Commercial feed, Corn">
				</div>
					<div class="mb-2">
									<label class="form-label">Link Feed Inventory</label>
						<select name="feed_inventory_id" class="form-select">
							<option value="">-- Select Feed --</option>
							<?php foreach ($feed_inventory_items as $item): ?>
							<option value="<?php echo $item['id']; ?>">
											<?php echo htmlspecialchars($item['item_name']); ?> (<?php echo htmlspecialchars($item['quantity']); ?> <?php echo htmlspecialchars($item['unit']); ?>)
							</option>
							<?php endforeach; ?>
						</select>
					</div>
								<div class="mb-2">
						<label class="form-label">Feed Used (Qty)</label>
						<input type="number" step="0.01" name="feed_qty_used" class="form-control" placeholder="e.g., 10">
									<small class="text-muted">Deducts from inventory</small>
								</div>
								<div class="card border-success mt-3">
									<div class="card-header bg-success text-white">
										<i class="bi bi-alarm me-2"></i>Auto Feed Schedule
									</div>
									<div class="card-body">
										<div class="form-check form-switch mb-3">
											<input class="form-check-input feed-schedule-toggle" type="checkbox" role="switch" id="auto_feed_schedule" name="auto_feed_schedule" data-feed-toggle-target="feed_schedule_options">
											<label class="form-check-label fw-semibold" for="auto_feed_schedule">Enable automatic feeding reminders</label>
											<div class="form-text">Daily feeding reminders will be created automatically.</div>
										</div>
										<div id="feed_schedule_options" class="feed-schedule-options d-none">
											<div class="row">
												<div class="col-md-6 mb-3">
													<label class="form-label">Duration (months)</label>
													<select class="form-select" name="feed_schedule_months">
														<option value="1" selected>1 month</option>
														<option value="2">2 months</option>
														<option value="3">3 months</option>
														<option value="4">4 months</option>
														<option value="6">6 months</option>
													</select>
												</div>
												<div class="col-md-6 mb-3">
													<label class="form-label">Start Date</label>
													<input type="date" class="form-control" name="feed_schedule_start" value="<?php echo date('Y-m-d'); ?>">
												</div>
											</div>
											<div class="alert alert-success mb-0">
												<i class="bi bi-info-circle me-2"></i>Feeds are scheduled daily for the selected number of months.
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
					
					<div class="accordion-item">
						<h2 class="accordion-header">
							<button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#vaccineDetails" aria-expanded="false">
								<i class="bi bi-shield-check me-2"></i>Vaccination & Vaccine Inventory (Optional)
							</button>
						</h2>
						<div id="vaccineDetails" class="accordion-collapse collapse" data-bs-parent="#livestockDetailsAccordion">
							<div class="accordion-body">
								<div class="mb-2">
									<label class="form-label">Vaccination Date</label>
									<input type="date" name="vaccination_date" class="form-control">
									<small class="text-muted">Date when livestock was vaccinated</small>
								</div>
								<div class="mb-2">
									<label class="form-label">Link Vaccine Inventory</label>
									<select name="vaccine_inventory_id" class="form-select">
										<option value="">-- Select Vaccine --</option>
										<?php foreach ($vaccine_inventory_items as $item): ?>
										<option value="<?php echo $item['id']; ?>">
											<?php echo htmlspecialchars($item['item_name']); ?> (<?php echo htmlspecialchars($item['quantity']); ?> <?php echo htmlspecialchars($item['unit']); ?>)
										</option>
										<?php endforeach; ?>
									</select>
									<small class="text-muted">Automatically deducts from inventory when saved</small>
								</div>
								<div class="mb-2">
									<label class="form-label">Vaccine Used (Qty)</label>
									<input type="number" step="0.01" name="vaccine_qty_used" class="form-control" placeholder="e.g., 1">
									<small class="text-muted">Quantity of vaccine used</small>
								</div>
							</div>
						</div>
					</div>
					
				</div>
				
				<button type="submit" class="btn btn-add-livestock w-100 btn-lg">
					<i class="bi bi-plus-circle-fill me-2"></i><strong>Add Livestock</strong>
				</button>
			</form>
		</div>
		<?php endif; ?>
	</div>
	<div class="col-lg-<?php echo $view_mode ? '12' : '8'; ?>">
		<div class="card shadow-sm">
			<div class="card-body">
				<h5 class="mb-3">Livestock Records</h5>
				<div class="table-responsive">
					<table id="livestockTable" class="table table-striped align-middle">
						<thead>
							<tr>
								<th>ID</th><th>Type</th><th>Breed</th><th>Qty</th><th>Age</th><th>Weight(kg)</th><th>Health</th><th>Gender</th><th>Location</th><th>Source</th><th>Housing</th><th>Feed Type</th><th>Vaccination</th>
								<?php if ($user_role === 'admin'): ?><th>Farmer</th><?php endif; ?>
								<th><?php echo $view_mode ? 'View' : 'Actions'; ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ($rows && mysqli_num_rows($rows) > 0): 
								while($r = mysqli_fetch_assoc($rows)): ?>
							<tr>
								<td><?php echo $r['id']; ?></td>
								<td>
									<a href="#" class="text-decoration-none fw-semibold" data-bs-toggle="modal" data-bs-target="#view<?php echo $r['id']; ?>" title="Click to view details">
										<?php echo htmlspecialchars($r['livestock_type']); ?>
									</a>
								</td>
								<td><?php echo htmlspecialchars($r['breed'] ?? '-'); ?></td>
								<td>
									<?php 
									$qty = intval($r['quantity'] ?? 0);
									$qty_status = '';
									$qty_badge = '';
									if ($qty >= 50) {
										$qty_status = 'Daghan';
										$qty_badge = 'success';
									} elseif ($qty >= 20) {
										$qty_status = 'Medyo Daghan';
										$qty_badge = 'info';
									} elseif ($qty >= 10) {
										$qty_status = 'Medyo Gamay';
										$qty_badge = 'warning';
									} else {
										$qty_status = 'Gamay';
										$qty_badge = 'danger';
									}
									?>
									<div class="d-flex align-items-center gap-2">
										<strong class="fs-5 text-primary"><?php echo $qty; ?></strong>
										<span class="badge bg-<?php echo $qty_badge; ?>" title="<?php echo $qty_status; ?>">
											<i class="bi bi-<?php echo $qty >= 50 ? 'arrow-up-circle' : ($qty >= 20 ? 'arrow-up' : ($qty >= 10 ? 'arrow-down' : 'arrow-down-circle')); ?> me-1"></i>
											<?php echo $qty_status; ?>
										</span>
									</div>
									<small class="text-muted d-block">Remaining: <strong><?php echo $qty; ?></strong></small>
								</td>
								<td>
									<?php 
									$age_days = $r['age_days'] ?? null;
									if ($age_days !== null && $age_days > 0) {
										$age_weeks = floor($age_days / 7);
										$age_months = floor($age_days / 30);
										if ($age_months > 0) {
											echo '<strong>' . $age_months . '</strong> month' . ($age_months > 1 ? 's' : '') . '<br>';
											echo '<small class="text-muted">(' . $age_days . ' days)</small>';
										} elseif ($age_weeks > 0) {
											echo '<strong>' . $age_weeks . '</strong> week' . ($age_weeks > 1 ? 's' : '') . '<br>';
											echo '<small class="text-muted">(' . $age_days . ' days)</small>';
										} else {
											echo '<strong>' . $age_days . '</strong> day' . ($age_days > 1 ? 's' : '');
										}
									} else {
										// Try to calculate from birth_date if available
										if (!empty($r['birth_date'])) {
											$birth = new DateTime($r['birth_date']);
											$today = new DateTime();
											$diff = $today->diff($birth);
											$calculated_age = $diff->days;
											if ($calculated_age > 0) {
												$age_weeks = floor($calculated_age / 7);
												$age_months = floor($calculated_age / 30);
												if ($age_months > 0) {
													echo '<strong class="text-info">' . $age_months . '</strong> month' . ($age_months > 1 ? 's' : '') . '<br>';
													echo '<small class="text-muted">(' . $calculated_age . ' days)</small>';
												} elseif ($age_weeks > 0) {
													echo '<strong class="text-info">' . $age_weeks . '</strong> week' . ($age_weeks > 1 ? 's' : '') . '<br>';
													echo '<small class="text-muted">(' . $calculated_age . ' days)</small>';
												} else {
													echo '<strong class="text-info">' . $calculated_age . '</strong> day' . ($calculated_age > 1 ? 's' : '');
												}
											} else {
												echo '<span class="text-muted">-</span>';
											}
										} else {
											echo '<span class="text-muted">-</span>';
										}
									}
									?>
								</td>
								<td>
									<?php 
									$weight = $r['weight_kg'] ?? null;
									if ($weight !== null && $weight > 0) {
										echo '<strong class="text-success">' . number_format($weight, 2) . '</strong> kg';
									} else {
										echo '<span class="text-muted">-</span>';
									}
									?>
								</td>
								<td><span class="badge bg-<?php echo $r['health_status']==='healthy'?'success':($r['health_status']==='sick'?'danger':'warning'); ?>"><?php echo ucfirst($r['health_status']); ?></span></td>
								<td>
									<?php 
									$gender = $r['gender'] ?? 'unknown';
									if ($gender !== 'unknown') {
										$gender_badge = $gender === 'male' ? 'primary' : 'danger';
										echo '<span class="badge bg-' . $gender_badge . '">' . ucfirst($gender) . '</span>';
									} else {
										echo '<span class="badge bg-secondary">Unknown</span>';
									}
									?>
								</td>
								<td>
									<?php echo !empty($r['location']) ? htmlspecialchars($r['location']) : '<span class="text-muted">N/A</span>'; ?>
								</td>
								<td>
									<?php 
									if (!empty($r['source'])) {
										$source_badge = $r['source'] === 'purchased' ? 'success' : ($r['source'] === 'bred' ? 'info' : 'secondary');
										echo '<span class="badge bg-' . $source_badge . '">' . ucfirst(str_replace('_', ' ', $r['source'])) . '</span>';
									} else {
										echo '<span class="text-muted">N/A</span>';
									}
									?>
								</td>
								<td>
									<?php 
									if (!empty($r['housing_type'])) {
										$housing_badge = 'secondary';
										echo '<span class="badge bg-' . $housing_badge . '">' . ucfirst(str_replace('_', ' ', $r['housing_type'])) . '</span>';
									} else {
										echo '<span class="text-muted">N/A</span>';
									}
									?>
								</td>
								<td>
									<?php echo !empty($r['feed_type']) ? htmlspecialchars($r['feed_type']) : '<span class="text-muted">N/A</span>'; ?>
								</td>
								<td>
									<?php
									if (!empty($r['vaccination_date'])) {
										echo '<span class="badge bg-info">' . date('M d, Y', strtotime($r['vaccination_date'])) . '</span>';
									} else {
										echo '<span class="text-muted">-</span>';
									}
									?>
								</td>
								<?php if ($user_role === 'admin'): ?><td><?php echo htmlspecialchars($r['farmer_name'] ?? '-'); ?></td><?php endif; ?>
								<td>
									<?php if ($view_mode): ?>
										<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#view<?php echo $r['id']; ?>">View</button>
									<?php else: ?>
										<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#edit<?php echo $r['id']; ?>">Edit</button>
										<a class="btn btn-sm btn-outline-danger" href="?action=delete&id=<?php echo $r['id']; ?>" onclick="return confirm('Delete this livestock record?')">Delete</a>
									<?php endif; ?>
								</td>
							</tr>
							<?php endwhile; else: ?>
							<tr><td colspan="<?php echo $user_role === 'admin' ? '16' : '15'; ?>" class="text-center text-muted">No livestock records found.</td></tr>
							<?php endif; ?>
						</tbody>
					</table>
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
		$current_qty = intval($r['quantity'] ?? 0);
?>
<!-- View Details Modal -->
<div class="modal fade" id="view<?php echo $r['id']; ?>" tabindex="-1">
	<div class="modal-dialog modal-lg">
		<div class="modal-content">
			<div class="modal-header bg-success text-white">
				<h5 class="modal-title"><i class="bi bi-piggy-bank me-2"></i>Livestock Details</h5>
				<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
			</div>
			<div class="modal-body">
				<div class="row mb-3">
					<div class="col-md-12">
						<div class="alert alert-info d-flex align-items-center">
							<div class="me-3">
								<i class="bi bi-info-circle fs-1"></i>
							</div>
							<div>
								<h6 class="mb-1">Current Quantity</h6>
								<h2 class="mb-0 text-primary"><?php echo $current_qty; ?> <small class="fs-6 text-muted">heads</small></h2>
								<small class="text-muted">This is the remaining quantity available for sale.</small>
							</div>
						</div>
					</div>
				</div>
				<div class="row">
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Livestock Type</label>
						<p class="fs-5 mb-0"><?php echo htmlspecialchars($r['livestock_type']); ?></p>
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Breed</label>
						<p class="fs-5 mb-0"><?php echo htmlspecialchars($r['breed'] ?? '-'); ?></p>
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Quantity (Remaining)</label>
						<p class="fs-4 mb-0">
							<span class="badge bg-<?php echo $current_qty >= 50 ? 'success' : ($current_qty >= 20 ? 'info' : ($current_qty >= 10 ? 'warning' : 'danger')); ?> fs-6">
								<?php echo $current_qty; ?> heads
							</span>
						</p>
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Age</label>
						<p class="fs-5 mb-0">
							<?php 
							$age_days = $r['age_days'] ?? null;
							if ($age_days !== null && $age_days > 0) {
								$age_weeks = floor($age_days / 7);
								$age_months = floor($age_days / 30);
								if ($age_months > 0) {
									echo '<strong class="text-primary">' . $age_months . '</strong> month' . ($age_months > 1 ? 's' : '') . ' <small class="text-muted">(' . $age_days . ' days)</small>';
								} elseif ($age_weeks > 0) {
									echo '<strong class="text-primary">' . $age_weeks . '</strong> week' . ($age_weeks > 1 ? 's' : '') . ' <small class="text-muted">(' . $age_days . ' days)</small>';
								} else {
									echo '<strong class="text-primary">' . $age_days . '</strong> day' . ($age_days > 1 ? 's' : '');
								}
							} else {
								// Try to calculate from birth_date
								if (!empty($r['birth_date'])) {
									$birth = new DateTime($r['birth_date']);
									$today = new DateTime();
									$diff = $today->diff($birth);
									$calculated_age = $diff->days;
									if ($calculated_age > 0) {
										$age_weeks = floor($calculated_age / 7);
										$age_months = floor($calculated_age / 30);
										if ($age_months > 0) {
											echo '<strong class="text-info">' . $age_months . '</strong> month' . ($age_months > 1 ? 's' : '') . ' <small class="text-muted">(' . $calculated_age . ' days, calculated)</small>';
										} elseif ($age_weeks > 0) {
											echo '<strong class="text-info">' . $age_weeks . '</strong> week' . ($age_weeks > 1 ? 's' : '') . ' <small class="text-muted">(' . $calculated_age . ' days, calculated)</small>';
										} else {
											echo '<strong class="text-info">' . $calculated_age . '</strong> day' . ($calculated_age > 1 ? 's' : '') . ' <small class="text-muted">(calculated)</small>';
										}
									} else {
										echo '<span class="text-muted">-</span>';
									}
								} else {
									echo '<span class="text-muted">-</span>';
								}
							}
							?>
						</p>
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Weight (kg)</label>
						<div class="d-flex align-items-center gap-2">
							<p class="fs-5 mb-0">
								<?php 
								$weight = $r['weight_kg'] ?? null;
								if ($weight !== null && $weight > 0) {
									echo '<strong class="text-success">' . number_format($weight, 2) . '</strong> kg';
								} else {
									echo '<span class="text-muted">Not recorded</span>';
								}
								?>
							</p>
							<?php if (!$view_mode): ?>
							<button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#updateWeight<?php echo $r['id']; ?>" title="Quick Update Weight">
								<i class="bi bi-pencil-square"></i> Update
							</button>
							<?php endif; ?>
						</div>
						<?php if ($weight !== null && $weight > 0): ?>
						<small class="text-muted">
							<i class="bi bi-info-circle"></i> Next weight check reminder will be created automatically
						</small>
						<?php endif; ?>
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Health Status</label>
						<p class="mb-0">
							<span class="badge bg-<?php echo $r['health_status']==='healthy'?'success':($r['health_status']==='sick'?'danger':'warning'); ?> fs-6">
								<?php echo ucfirst($r['health_status']); ?>
							</span>
						</p>
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Gender</label>
						<p class="mb-0">
							<?php 
							$gender = $r['gender'] ?? 'unknown';
							if ($gender !== 'unknown') {
								$gender_badge = $gender === 'male' ? 'primary' : 'danger';
								echo '<span class="badge bg-' . $gender_badge . ' fs-6">' . ucfirst($gender) . '</span>';
							} else {
								echo '<span class="text-muted">-</span>';
							}
							?>
						</p>
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Location/Pen</label>
						<p class="fs-5 mb-0"><?php echo !empty($r['location']) ? htmlspecialchars($r['location']) : '-'; ?></p>
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Source</label>
						<p class="mb-0">
							<?php 
							if (!empty($r['source'])) {
								$source_badge = $r['source'] === 'purchased' ? 'success' : ($r['source'] === 'bred' ? 'info' : 'secondary');
								echo '<span class="badge bg-' . $source_badge . ' fs-6">' . ucfirst(str_replace('_', ' ', $r['source'])) . '</span>';
							} else {
								echo '<span class="text-muted">-</span>';
							}
							?>
						</p>
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Housing Type</label>
						<p class="mb-0">
							<?php 
							if (!empty($r['housing_type'])) {
								echo '<span class="badge bg-secondary fs-6">' . ucfirst(str_replace('_', ' ', $r['housing_type'])) . '</span>';
							} else {
								echo '<span class="text-muted">-</span>';
							}
							?>
						</p>
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Feed Type</label>
						<p class="fs-5 mb-0"><?php echo htmlspecialchars($r['feed_type'] ?? '-'); ?></p>
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Feed Used (Qty)</label>
						<p class="fs-5 mb-0">
							<?php 
							if (!empty($r['feed_qty_used']) && floatval($r['feed_qty_used']) > 0) {
								echo '<strong class="text-primary">' . number_format($r['feed_qty_used'], 2) . '</strong> kg';
							} else {
								echo '<span class="text-muted">-</span>';
							}
							?>
						</p>
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Vaccination Date</label>
						<p class="mb-0">
							<?php 
							if (!empty($r['vaccination_date'])) {
								$vacc_date = date('M d, Y', strtotime($r['vaccination_date']));
								$days_ago = floor((time() - strtotime($r['vaccination_date'])) / 86400);
								if ($days_ago <= 30) {
									echo '<span class="badge bg-success fs-6" title="Vaccinated ' . $days_ago . ' days ago">' . $vacc_date . '</span>';
								} elseif ($days_ago <= 90) {
									echo '<span class="badge bg-warning fs-6" title="Vaccinated ' . $days_ago . ' days ago">' . $vacc_date . '</span>';
								} else {
									echo '<span class="badge bg-danger fs-6" title="Vaccinated ' . $days_ago . ' days ago">' . $vacc_date . '</span>';
								}
							} else {
								echo '<span class="text-muted">-</span>';
							}
							?>
						</p>
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Birth Date</label>
						<p class="fs-5 mb-0"><?php echo $r['birth_date'] ? date('M d, Y', strtotime($r['birth_date'])) : '-'; ?></p>
					</div>
					<?php if (!empty($r['purchase_price']) && floatval($r['purchase_price']) > 0): ?>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Purchase Price</label>
						<p class="fs-5 mb-0"><strong class="text-success">₱<?php echo number_format($r['purchase_price'], 2); ?></strong></p>
					</div>
					<?php endif; ?>
					<?php if (!empty($r['breeding_date'])): ?>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Breeding Date</label>
						<p class="fs-5 mb-0"><span class="badge bg-info"><?php echo date('M d, Y', strtotime($r['breeding_date'])); ?></span></p>
					</div>
					<?php endif; ?>
					<?php if (!empty($r['slaughter_date'])): ?>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold text-muted">Slaughter Date</label>
						<p class="fs-5 mb-0"><span class="badge bg-danger"><?php echo date('M d, Y', strtotime($r['slaughter_date'])); ?></span></p>
					</div>
					<?php endif; ?>
					<?php if ($r['notes']): ?>
					<div class="col-md-12 mb-3">
						<label class="form-label fw-semibold text-muted">Notes</label>
						<p class="mb-0"><?php echo htmlspecialchars($r['notes']); ?></p>
					</div>
					<?php endif; ?>
				</div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
				<?php if (!$view_mode): ?>
				<a href="sales.php?livestock_id=<?php echo $r['id']; ?>" class="btn btn-success">
					<i class="bi bi-cart-plus me-1"></i>Create Sale
				</a>
				<?php endif; ?>
			</div>
		</div>
	</div>
</div>

<!-- Quick Update Weight Modal -->
<div class="modal fade" id="updateWeight<?php echo $r['id']; ?>" tabindex="-1">
	<div class="modal-dialog">
		<div class="modal-content">
			<form method="post" action="">
				<div class="modal-header bg-primary text-white">
					<h5 class="modal-title"><i class="bi bi-speedometer2 me-2"></i>Quick Update Weight</h5>
					<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="action" value="update_weight">
					<input type="hidden" name="id" value="<?php echo $r['id']; ?>">
					<div class="alert alert-info">
						<strong><?php echo htmlspecialchars($r['livestock_type']); ?></strong><br>
						<?php if ($r['weight_kg']): ?>
							Current Weight: <strong><?php echo number_format($r['weight_kg'], 2); ?> kg</strong>
						<?php else: ?>
							No weight recorded yet
						<?php endif; ?>
					</div>
					<div class="mb-3">
						<label class="form-label fw-semibold">New Weight (kg) <span class="text-danger">*</span></label>
						<div class="input-group input-group-lg">
							<input type="number" step="0.01" name="weight_kg" class="form-control" placeholder="0.00" min="0.01" required autofocus>
							<span class="input-group-text">kg</span>
						</div>
						<small class="text-muted">
							<i class="bi bi-info-circle"></i> A calendar reminder for next weight check (30 days) will be created automatically.
						</small>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
					<button type="submit" class="btn btn-success">
						<i class="bi bi-check-circle me-1"></i>Update Weight
					</button>
				</div>
			</form>
		</div>
	</div>
</div>

<div class="modal fade" id="edit<?php echo $r['id']; ?>" tabindex="-1">
	<div class="modal-dialog modal-lg">
		<div class="modal-content">
			<form method="post" action="" <?php echo $view_mode ? 'data-view-mode="1"' : ''; ?>>
				<div class="modal-header"><h5 class="modal-title"><?php echo $view_mode ? 'View Livestock' : 'Edit Livestock'; ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
				<div class="modal-body">
					<?php if (!$view_mode): ?>
					<input type="hidden" name="action" value="update">
					<?php endif; ?>
					<input type="hidden" name="id" value="<?php echo $r['id']; ?>">
					<div class="row">
						<div class="col-md-6 mb-2"><label class="form-label">Type</label><input type="text" name="livestock_type" class="form-control" value="<?php echo htmlspecialchars($r['livestock_type']); ?>" required></div>
						<div class="col-md-6 mb-2"><label class="form-label">Breed</label><input type="text" name="breed" class="form-control" value="<?php echo htmlspecialchars($r['breed'] ?? ''); ?>"></div>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2">
							<label class="form-label">Quantity</label>
							<input type="number" name="quantity" class="form-control" value="<?php echo htmlspecialchars($r['quantity']); ?>">
						</div>
						<div class="col-md-6 mb-2" id="edit_purchase_price_container_<?php echo $r['id']; ?>" style="display: <?php echo ($r['source'] ?? '') === 'purchased' ? 'block' : 'none'; ?>;">
							<label class="form-label">Purchase Price (₱) *</label>
							<input type="number" step="0.01" name="purchase_price" id="edit_purchase_price_<?php echo $r['id']; ?>" class="form-control" value="<?php echo htmlspecialchars($r['purchase_price'] ?? '0.00'); ?>" min="0">
							<small class="text-muted">Required when source is "Purchased"</small>
						</div>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2">
							<label class="form-label">Gender</label>
							<select class="form-select" name="gender">
								<option value="unknown" <?php echo ($r['gender'] ?? 'unknown')==='unknown'?'selected':''; ?>>Unknown</option>
								<option value="male" <?php echo ($r['gender'] ?? '')==='male'?'selected':''; ?>>Male</option>
								<option value="female" <?php echo ($r['gender'] ?? '')==='female'?'selected':''; ?>>Female</option>
							</select>
						</div>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2">
							<label class="form-label">Location/Pen</label>
							<input type="text" name="location" class="form-control" value="<?php echo htmlspecialchars($r['location'] ?? ''); ?>" placeholder="e.g., Pen A, Cage 3, Pasture 1">
						</div>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2">
							<label class="form-label">Source</label>
							<select class="form-select" name="source" id="edit_source_<?php echo $r['id']; ?>" onchange="toggleEditPurchasePrice(<?php echo $r['id']; ?>)">
								<option value="">-- Select Source --</option>
								<option value="purchased" <?php echo ($r['source'] ?? '')==='purchased'?'selected':''; ?>>Purchased</option>
								<option value="bred" <?php echo ($r['source'] ?? '')==='bred'?'selected':''; ?>>Bred on Farm</option>
								<option value="received" <?php echo ($r['source'] ?? '')==='received'?'selected':''; ?>>Received/Gift</option>
								<option value="transferred" <?php echo ($r['source'] ?? '')==='transferred'?'selected':''; ?>>Transferred</option>
								<option value="other" <?php echo ($r['source'] ?? '')==='other'?'selected':''; ?>>Other</option>
							</select>
						</div>
						<div class="col-md-6 mb-2">
							<label class="form-label">Housing Type</label>
							<select class="form-select" name="housing_type">
								<option value="">-- Select Housing --</option>
								<option value="pen" <?php echo ($r['housing_type'] ?? '')==='pen'?'selected':''; ?>>Pen</option>
								<option value="cage" <?php echo ($r['housing_type'] ?? '')==='cage'?'selected':''; ?>>Cage</option>
								<option value="free_range" <?php echo ($r['housing_type'] ?? '')==='free_range'?'selected':''; ?>>Free Range</option>
								<option value="pasture" <?php echo ($r['housing_type'] ?? '')==='pasture'?'selected':''; ?>>Pasture</option>
								<option value="barn" <?php echo ($r['housing_type'] ?? '')==='barn'?'selected':''; ?>>Barn</option>
								<option value="coop" <?php echo ($r['housing_type'] ?? '')==='coop'?'selected':''; ?>>Coop</option>
								<option value="other" <?php echo ($r['housing_type'] ?? '')==='other'?'selected':''; ?>>Other</option>
							</select>
						</div>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2">
							<label class="form-label">Birth Date</label>
							<input type="date" name="birth_date" id="edit_birth_date_<?php echo $r['id']; ?>" class="form-control" value="<?php echo htmlspecialchars($r['birth_date'] ?? ''); ?>" onchange="calculateEditAge(<?php echo $r['id']; ?>)">
							<small class="text-muted" id="edit_age_display_<?php echo $r['id']; ?>">Age will be auto-calculated</small>
							<input type="hidden" name="age_days" id="edit_age_days_<?php echo $r['id']; ?>" value="<?php echo htmlspecialchars($r['age_days'] ?? ''); ?>">
						</div>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2"><label class="form-label">Weight (kg)</label><input type="number" step="0.01" name="weight_kg" class="form-control" value="<?php echo htmlspecialchars($r['weight_kg'] ?? ''); ?>"></div>
						<div class="col-md-6 mb-2"><label class="form-label">Health Status</label><select class="form-select" name="health_status">
							<option value="healthy" <?php echo $r['health_status']==='healthy'?'selected':''; ?>>Healthy</option>
							<option value="sick" <?php echo $r['health_status']==='sick'?'selected':''; ?>>Sick</option>
							<option value="recovered" <?php echo $r['health_status']==='recovered'?'selected':''; ?>>Recovered</option>
							<option value="deceased" <?php echo $r['health_status']==='deceased'?'selected':''; ?>>Deceased</option>
						</select></div>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2"><label class="form-label">Feed Type</label><input type="text" name="feed_type" class="form-control" value="<?php echo htmlspecialchars($r['feed_type'] ?? ''); ?>"></div>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2">
							<label class="form-label">Breeding Date</label>
							<input type="date" name="breeding_date" class="form-control" value="<?php echo htmlspecialchars($r['breeding_date'] ?? ''); ?>">
							<small class="text-muted">Date when livestock reproduces</small>
						</div>
						<div class="col-md-6 mb-2">
							<label class="form-label">Vaccination Date</label>
							<input type="date" name="vaccination_date" class="form-control" value="<?php echo htmlspecialchars($r['vaccination_date'] ?? ''); ?>">
							<small class="text-muted">Date when livestock was vaccinated</small>
						</div>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2">
							<label class="form-label">Slaughter Date (Optional)</label>
							<input type="date" name="slaughter_date" class="form-control" value="<?php echo htmlspecialchars($r['slaughter_date'] ?? ''); ?>">
							<small class="text-muted">Date when livestock is sold or butchered</small>
						</div>
					</div>
					<div class="border rounded p-3 mb-3 bg-light">
						<label class="form-label fw-semibold text-success"><i class="bi bi-link-45deg me-1"></i>Linked Feed Inventory</label>
						<div class="row">
							<div class="col-md-6 mb-2">
								<label class="form-label">Feed Inventory Item</label>
								<select name="feed_inventory_id" class="form-select">
									<option value="">-- Select Feed --</option>
									<?php foreach ($feed_inventory_items as $item): ?>
									<option value="<?php echo $item['id']; ?>" <?php echo intval($r['feed_inventory_id']) === intval($item['id']) ? 'selected' : ''; ?>>
										<?php echo htmlspecialchars($item['item_name']); ?> (<?php echo htmlspecialchars($item['quantity']); ?> <?php echo htmlspecialchars($item['unit']); ?>)
									</option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="col-md-6 mb-2">
								<label class="form-label">Feed Used (Qty)</label>
								<input type="number" step="0.01" name="feed_qty_used" class="form-control" value="<?php echo htmlspecialchars($r['feed_qty_used'] ?? ''); ?>">
							</div>
						</div>
						<div class="card border-success mt-3">
							<div class="card-header bg-success text-white">
								<i class="bi bi-alarm me-2"></i>Auto Feed Schedule
							</div>
							<div class="card-body">
								<div class="form-check form-switch mb-3">
									<?php $scheduleCheckboxId = 'auto_feed_schedule_' . $r['id']; $scheduleOptionsId = 'feed_schedule_options_' . $r['id']; ?>
									<input class="form-check-input feed-schedule-toggle" type="checkbox" role="switch" id="<?php echo $scheduleCheckboxId; ?>" name="auto_feed_schedule" data-feed-toggle-target="<?php echo $scheduleOptionsId; ?>">
									<label class="form-check-label fw-semibold" for="<?php echo $scheduleCheckboxId; ?>">Enable / refresh auto feeding reminders</label>
									<div class="form-text">Daily feeding reminders will be recreated for the duration you set.</div>
								</div>
								<div id="<?php echo $scheduleOptionsId; ?>" class="feed-schedule-options d-none">
									<div class="row">
										<div class="col-md-6 mb-3">
											<label class="form-label">Duration (months)</label>
											<select class="form-select" name="feed_schedule_months">
												<option value="1" selected>1 month</option>
												<option value="2">2 months</option>
												<option value="3">3 months</option>
												<option value="4">4 months</option>
												<option value="6">6 months</option>
											</select>
										</div>
										<div class="col-md-6 mb-3">
											<label class="form-label">Start Date</label>
											<input type="date" class="form-control" name="feed_schedule_start" value="<?php echo date('Y-m-d'); ?>">
										</div>
									</div>
									<div class="alert alert-success mb-0">
										<i class="bi bi-calendar-check me-2"></i>Existing auto-feed reminders will be refreshed with daily events for the selected months.
									</div>
								</div>
							</div>
						</div>
					</div>
					<div class="border rounded p-3 mb-3 bg-light">
						<label class="form-label fw-semibold text-success"><i class="bi bi-shield-check me-1"></i>Linked Vaccine Inventory</label>
						<div class="row">
							<div class="col-md-6 mb-2">
								<label class="form-label">Vaccine Inventory Item</label>
								<select name="vaccine_inventory_id" class="form-select">
									<option value="">-- Select Vaccine --</option>
									<?php foreach ($vaccine_inventory_items as $item): ?>
									<option value="<?php echo $item['id']; ?>" <?php echo intval($r['vaccine_inventory_id'] ?? 0) === intval($item['id']) ? 'selected' : ''; ?>>
										<?php echo htmlspecialchars($item['item_name']); ?> (<?php echo htmlspecialchars($item['quantity']); ?> <?php echo htmlspecialchars($item['unit']); ?>)
									</option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="col-md-6 mb-2">
								<label class="form-label">Vaccine Used (Qty)</label>
								<input type="number" step="0.01" name="vaccine_qty_used" class="form-control" value="<?php echo htmlspecialchars($r['vaccine_qty_used'] ?? ''); ?>">
							</div>
						</div>
					</div>
				</div>
				<div class="modal-footer">
					<?php if ($view_mode): ?>
						<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
					<?php else: ?>
						<button class="btn btn-success">Save</button>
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
<script>
// Toggle event date field when event type is selected
function toggleEventDate() {
	const eventType = document.getElementById('calendar_event_type');
	const eventDate = document.getElementById('calendar_event_date');
	const eventDateLabel = document.getElementById('event_date_label');
	const placeholder = document.getElementById('event_date_placeholder');
	
	if (eventType && eventDate && eventDateLabel && placeholder) {
		if (eventType.value) {
			eventDate.style.display = 'block';
			eventDateLabel.style.display = 'block';
			placeholder.style.display = 'none';
			eventDate.required = true;
			// Set default date to today if empty
			if (!eventDate.value) {
				const today = new Date().toISOString().split('T')[0];
				eventDate.value = today;
			}
		} else {
			eventDate.style.display = 'none';
			eventDateLabel.style.display = 'none';
			placeholder.style.display = 'block';
			eventDate.required = false;
			eventDate.value = '';
		}
	}
}

// Toggle Purchase Price field based on Source selection
function togglePurchasePrice() {
	const source = document.getElementById('source');
	const purchasePriceContainer = document.getElementById('purchase_price_container');
	const purchasePriceInput = document.getElementById('purchase_price');
	
	if (source && purchasePriceContainer && purchasePriceInput) {
		if (source.value === 'purchased') {
			purchasePriceContainer.style.display = 'block';
			purchasePriceInput.required = true;
		} else {
			purchasePriceContainer.style.display = 'none';
			purchasePriceInput.required = false;
			purchasePriceInput.value = '0';
		}
	}
}

// Toggle Purchase Price field in edit modal
function toggleEditPurchasePrice(livestockId) {
	const source = document.getElementById('edit_source_' + livestockId);
	const purchasePriceContainer = document.getElementById('edit_purchase_price_container_' + livestockId);
	const purchasePriceInput = document.getElementById('edit_purchase_price_' + livestockId);
	
	if (source && purchasePriceContainer && purchasePriceInput) {
		if (source.value === 'purchased') {
			purchasePriceContainer.style.display = 'block';
			purchasePriceInput.required = true;
		} else {
			purchasePriceContainer.style.display = 'none';
			purchasePriceInput.required = false;
			purchasePriceInput.value = '0';
		}
	}
}

// Auto-calculate age from birth date
function calculateAge() {
	const birthDate = document.getElementById('birth_date');
	const ageDays = document.getElementById('age_days');
	const ageDisplay = document.getElementById('age_display');
	
	if (birthDate && birthDate.value) {
		const birth = new Date(birthDate.value);
		const today = new Date();
		const diffTime = Math.abs(today - birth);
		const diffDays = Math.floor(diffTime / (1000 * 60 * 60 * 24));
		
		if (ageDays) ageDays.value = diffDays;
		
		// Format age display
		const weeks = Math.floor(diffDays / 7);
		const months = Math.floor(diffDays / 30);
		
		if (ageDisplay) {
			if (months > 0) {
				ageDisplay.textContent = `Age: ≈ ${months} month${months > 1 ? 's' : ''} (${diffDays} days)`;
			} else if (weeks > 0) {
				ageDisplay.textContent = `Age: ≈ ${weeks} week${weeks > 1 ? 's' : ''} (${diffDays} days)`;
			} else {
				ageDisplay.textContent = `Age: ${diffDays} day${diffDays > 1 ? 's' : ''}`;
			}
			ageDisplay.classList.remove('text-muted');
			ageDisplay.classList.add('text-success', 'fw-semibold');
		}
	} else {
		if (ageDays) ageDays.value = '';
		if (ageDisplay) {
			ageDisplay.textContent = 'Age will be auto-calculated';
			ageDisplay.classList.remove('text-success', 'fw-semibold');
			ageDisplay.classList.add('text-muted');
		}
	}
}

// Auto-calculate age for edit modals
function calculateEditAge(id) {
	const birthDate = document.getElementById('edit_birth_date_' + id);
	const ageDays = document.getElementById('edit_age_days_' + id);
	const ageDisplay = document.getElementById('edit_age_display_' + id);
	
	if (birthDate && birthDate.value) {
		const birth = new Date(birthDate.value);
		const today = new Date();
		const diffTime = Math.abs(today - birth);
		const diffDays = Math.floor(diffTime / (1000 * 60 * 60 * 24));
		
		if (ageDays) ageDays.value = diffDays;
		
		// Format age display
		const weeks = Math.floor(diffDays / 7);
		const months = Math.floor(diffDays / 30);
		
		if (ageDisplay) {
			if (months > 0) {
				ageDisplay.textContent = `Age: ≈ ${months} month${months > 1 ? 's' : ''} (${diffDays} days)`;
			} else if (weeks > 0) {
				ageDisplay.textContent = `Age: ≈ ${weeks} week${weeks > 1 ? 's' : ''} (${diffDays} days)`;
			} else {
				ageDisplay.textContent = `Age: ${diffDays} day${diffDays > 1 ? 's' : ''}`;
			}
			ageDisplay.classList.remove('text-muted');
			ageDisplay.classList.add('text-success', 'fw-semibold');
		}
	} else {
		if (ageDays) ageDays.value = '';
		if (ageDisplay) {
			ageDisplay.textContent = 'Age will be auto-calculated';
			ageDisplay.classList.remove('text-success', 'fw-semibold');
			ageDisplay.classList.add('text-muted');
		}
	}
}

function handleFeedScheduleToggle(element) {
	if (!element) return;
	const targetId = element.getAttribute('data-feed-toggle-target');
	if (!targetId) return;
	const target = document.getElementById(targetId);
	if (!target) return;
	if (element.checked) {
		target.classList.remove('d-none');
	} else {
		target.classList.add('d-none');
	}
}

document.addEventListener('DOMContentLoaded', function() {
	document.querySelectorAll('.feed-schedule-toggle').forEach(function(toggle) {
		handleFeedScheduleToggle(toggle);
		toggle.addEventListener('change', function() {
			handleFeedScheduleToggle(toggle);
		});
	});
});

// Initialize age calculation on page load for edit modals
document.addEventListener('DOMContentLoaded', function() {
	initDataTable('#livestockTable');
	
	// Disable all form fields in edit modals when in view mode
	document.querySelectorAll('form[data-view-mode="1"]').forEach(function(form) {
		form.querySelectorAll('input, select, textarea').forEach(function(field) {
			field.setAttribute('disabled', 'disabled');
		});
	});
	
	// Also handle modals that might be opened dynamically
	document.querySelectorAll('[id^="edit"]').forEach(function(modal) {
		modal.addEventListener('shown.bs.modal', function() {
			var form = this.querySelector('form[data-view-mode="1"]');
			if (form) {
				form.querySelectorAll('input, select, textarea').forEach(function(field) {
					field.setAttribute('disabled', 'disabled');
				});
			}
		});
	});
	
	// Initialize purchase price toggle on page load
	togglePurchasePrice();
	
	// Calculate age for any existing birth dates in edit modals
	<?php if ($rows && mysqli_num_rows($rows) > 0): 
		mysqli_data_seek($rows, 0);
		while($r = mysqli_fetch_assoc($rows)): 
			if (!empty($r['birth_date'])): ?>
			calculateEditAge(<?php echo $r['id']; ?>);
			<?php endif; ?>
			// Initialize purchase price toggle for edit modal
			toggleEditPurchasePrice(<?php echo $r['id']; ?>);
			<?php
		endwhile;
		mysqli_data_seek($rows, 0);
	endif; ?>
});
</script>
<style>
.btn-add-livestock {
	background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
	border: none;
	color: white;
	font-size: 1.1rem;
	padding: 1rem 2rem;
	border-radius: 8px;
	box-shadow: 0 4px 15px rgba(40, 167, 69, 0.4);
	transition: all 0.3s ease;
	position: relative;
	overflow: hidden;
	font-weight: 600;
	letter-spacing: 0.5px;
}

.btn-add-livestock::before {
	content: '';
	position: absolute;
	top: 0;
	left: -100%;
	width: 100%;
	height: 100%;
	background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
	transition: left 0.5s;
}

.btn-add-livestock:hover::before {
	left: 100%;
}

.btn-add-livestock:hover {
	background: linear-gradient(135deg, #20c997 0%, #28a745 100%);
	box-shadow: 0 6px 20px rgba(40, 167, 69, 0.6);
	transform: translateY(-2px);
	color: white;
}

.btn-add-livestock:active {
	transform: translateY(0);
	box-shadow: 0 3px 10px rgba(40, 167, 69, 0.5);
}

.btn-add-livestock i {
	font-size: 1.2rem;
	animation: pulse 2s infinite;
}

@keyframes pulse {
	0%, 100% {
		transform: scale(1);
	}
	50% {
		transform: scale(1.1);
	}
}

.btn-add-livestock:focus {
	box-shadow: 0 0 0 0.25rem rgba(40, 167, 69, 0.5);
}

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

/* Allow table cells to wrap to reduce horizontal scrolling */
table.dataTable tbody td {
	white-space: normal !important;
	word-break: break-word;
	vertical-align: middle;
}
</style>
<?php include __DIR__ . '/includes/footer.php'; ?>

