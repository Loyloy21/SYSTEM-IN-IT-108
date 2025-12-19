<?php
// Helper functions for AgriTrack

// Include specialized function files
require_once __DIR__ . '/crop_functions.php';
require_once __DIR__ . '/livestock_functions.php';

function log_audit($conn, $user_id, $action, $table_name = null, $record_id = null, $details = null) {
	$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
	$stmt = mysqli_prepare($conn, "INSERT INTO audit_trail (user_id, action, table_name, record_id, details, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
	if ($stmt) {
		mysqli_stmt_bind_param($stmt, 'ississ', $user_id, $action, $table_name, $record_id, $details, $ip);
		mysqli_stmt_execute($stmt);
		mysqli_stmt_close($stmt);
	}
}

function create_notification($conn, $user_id, $message) {
	$stmt = mysqli_prepare($conn, "INSERT INTO notifications (user_id, message, created_at) VALUES (?, ?, NOW())");
	if ($stmt) {
		mysqli_stmt_bind_param($stmt, 'is', $user_id, $message);
		mysqli_stmt_execute($stmt);
		mysqli_stmt_close($stmt);
	}
}

function notify_all_admins($conn, $message) {
	// Send notification to all admin users
	$admins = mysqli_query($conn, "SELECT id FROM users WHERE role = 'admin'");
	if ($admins && mysqli_num_rows($admins) > 0) {
		while ($admin = mysqli_fetch_assoc($admins)) {
			create_notification($conn, intval($admin['id']), $message);
		}
	}
}

function check_low_yield_alerts($conn) {
	// Check for crops with low yield (less than 50% of expected)
	$q = mysqli_query($conn, "
		SELECT c.id, c.crop_name, c.yield_kg, c.area_hectares, c.created_by, u.name
		FROM crops c
		JOIN users u ON c.created_by = u.id
		WHERE c.harvest_date IS NOT NULL 
		AND c.yield_kg > 0 
		AND c.area_hectares > 0
		AND (c.yield_kg / c.area_hectares) < 1000
		AND c.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
	");
	if ($q && mysqli_num_rows($q) > 0) {
		while ($row = mysqli_fetch_assoc($q)) {
			$yield_per_ha = $row['yield_kg'] / $row['area_hectares'];
			create_notification($conn, $row['created_by'], "Low yield alert: {$row['crop_name']} yielded only " . number_format($yield_per_ha, 2) . " kg/ha");
		}
	}
}

function check_missing_reports($conn) {
	// Check for farmers who haven't submitted reports in last 7 days.
	// Skip newly created accounts (less than 7 days old).
	$q = mysqli_query($conn, "
		SELECT 
			u.id, 
			u.name,
			u.created_at,
			MAX(COALESCE(c.created_at, l.created_at, fi.created_at, s.created_at)) AS last_activity
		FROM users u
		LEFT JOIN crops c ON u.id = c.created_by
		LEFT JOIN livestock l ON u.id = l.created_by
		LEFT JOIN farm_inputs fi ON u.id = fi.created_by
		LEFT JOIN sales s ON u.id = s.created_by
		WHERE u.role = 'user'
		GROUP BY u.id, u.name, u.created_at
		HAVING 
			(
				last_activity IS NULL 
				AND u.created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
			) 
			OR (
				last_activity IS NOT NULL 
				AND last_activity < DATE_SUB(NOW(), INTERVAL 7 DAY)
			)
	");
	if ($q && mysqli_num_rows($q) > 0) {
		while ($row = mysqli_fetch_assoc($q)) {
			// Avoid duplicate reminder within the last 3 days
			$check = mysqli_query($conn, "
				SELECT id FROM notifications 
				WHERE user_id = {$row['id']} 
					AND message = 'Reminder: Please submit your weekly farm report'
					AND created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY)
				LIMIT 1
			");
			if (!$check || mysqli_num_rows($check) === 0) {
				create_notification($conn, $row['id'], "Reminder: Please submit your weekly farm report");
			}
		}
	}
}

function check_livestock_health_alerts($conn) {
	// Check for sick livestock
	$q = mysqli_query($conn, "
		SELECT l.id, l.livestock_type, l.health_status, l.created_by, u.name
		FROM livestock l
		JOIN users u ON l.created_by = u.id
		WHERE l.health_status IN ('sick', 'deceased')
		AND l.updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
	");
	if ($q && mysqli_num_rows($q) > 0) {
		while ($row = mysqli_fetch_assoc($q)) {
			create_notification($conn, $row['created_by'], "Health alert: {$row['livestock_type']} status is {$row['health_status']}");
		}
	}
}

function log_cloud_sync($conn, $sync_type, $table_name = null, $record_id = null, $status = 'pending') {
	$stmt = mysqli_prepare($conn, "INSERT INTO cloud_sync_log (sync_type, table_name, record_id, status, created_at, synced_at) VALUES (?, ?, ?, ?, NOW(), " . ($status === 'synced' ? 'NOW()' : 'NULL') . ")");
	if ($stmt) {
		mysqli_stmt_bind_param($stmt, 'ssis', $sync_type, $table_name, $record_id, $status);
		mysqli_stmt_execute($stmt);
		mysqli_stmt_close($stmt);
	}
}

// CHECK CALENDAR REMINDERS AND CREATE NOTIFICATIONS
function check_calendar_reminders($conn) {
	$today = date('Y-m-d');
	$tomorrow = date('Y-m-d', strtotime('+1 day'));
	
	// Events happening TODAY (only create notification once per day)
	// Exclude feeding events - feeding is normal daily activity, no need for notifications
	$today_events = mysqli_query($conn, "
		SELECT e.*, u.id AS user_id
		FROM calendar_events e
		JOIN users u ON e.created_by = u.id
		WHERE e.event_date = '$today'
		AND e.is_completed = 0
		AND e.event_type != 'feeding'
		AND (e.title NOT LIKE '%Feeding%' AND e.title NOT LIKE '%feeding%')
	");
	
	if ($today_events && mysqli_num_rows($today_events) > 0) {
		while ($event = mysqli_fetch_assoc($today_events)) {
			$time_str = $event['event_time'] ? ' at ' . date('g:i A', strtotime($event['event_time'])) : '';
			$message = "⚠️ TODAY: {$event['title']}$time_str";
			
			// Check if notification already exists today
			$check = mysqli_query($conn, "
				SELECT id FROM notifications 
				WHERE user_id = {$event['user_id']} 
				AND message = '" . mysqli_real_escape_string($conn, $message) . "'
				AND DATE(created_at) = '$today'
				LIMIT 1
			");
			
			if (!$check || mysqli_num_rows($check) === 0) {
				create_notification($conn, $event['user_id'], $message);
			}
		}
	}
	
	// Events happening TOMORROW (only create notification once per day)
	// Exclude feeding events - feeding is normal daily activity, no need for notifications
	$tomorrow_events = mysqli_query($conn, "
		SELECT e.*, u.id AS user_id
		FROM calendar_events e
		JOIN users u ON e.created_by = u.id
		WHERE e.event_date = '$tomorrow'
		AND e.is_completed = 0
		AND e.event_type != 'feeding'
		AND (e.title NOT LIKE '%Feeding%' AND e.title NOT LIKE '%feeding%')
	");
	
	if ($tomorrow_events && mysqli_num_rows($tomorrow_events) > 0) {
		while ($event = mysqli_fetch_assoc($tomorrow_events)) {
			$time_str = $event['event_time'] ? ' at ' . date('g:i A', strtotime($event['event_time'])) : '';
			$message = "📅 TOMORROW: {$event['title']}$time_str";
			
			// Check if notification already exists today
			$check = mysqli_query($conn, "
				SELECT id FROM notifications 
				WHERE user_id = {$event['user_id']} 
				AND message = '" . mysqli_real_escape_string($conn, $message) . "'
				AND DATE(created_at) = '$today'
				LIMIT 1
			");
			
			if (!$check || mysqli_num_rows($check) === 0) {
				create_notification($conn, $event['user_id'], $message);
			}
		}
	}
	
	// Events within reminder days (create notification once per reminder day)
	// Exclude feeding events - feeding is normal daily activity, no need for notifications
	$reminder_events = mysqli_query($conn, "
		SELECT e.*, u.id AS user_id,
		DATEDIFF(e.event_date, '$today') AS days_until
		FROM calendar_events e
		JOIN users u ON e.created_by = u.id
		WHERE e.event_date > '$tomorrow'
		AND e.is_completed = 0
		AND e.reminder_days > 0
		AND DATEDIFF(e.event_date, '$today') <= e.reminder_days
		AND DATEDIFF(e.event_date, '$today') > 0
		AND e.event_type != 'feeding'
		AND (e.title NOT LIKE '%Feeding%' AND e.title NOT LIKE '%feeding%')
	");
	
	if ($reminder_events && mysqli_num_rows($reminder_events) > 0) {
		while ($event = mysqli_fetch_assoc($reminder_events)) {
			$days = $event['days_until'];
			$message = "📅 Reminder: {$event['title']} in $days day(s)";
			
			// Check if notification already exists today for this specific reminder
			$check = mysqli_query($conn, "
				SELECT id FROM notifications 
				WHERE user_id = {$event['user_id']} 
				AND message = '" . mysqli_real_escape_string($conn, $message) . "'
				AND DATE(created_at) = '$today'
				LIMIT 1
			");
			
			if (!$check || mysqli_num_rows($check) === 0) {
				create_notification($conn, $event['user_id'], $message);
			}
		}
	}
}

// Run automated checks (call this on dashboard load)
function run_automated_checks($conn) {
	check_low_yield_alerts($conn);
	check_missing_reports($conn);
	check_livestock_health_alerts($conn);
	check_reorder_alerts($conn);
	check_expiry_alerts($conn);
	check_calendar_reminders($conn);
}

// TASK AUTOMATION - Generate recurring tasks
function generate_recurring_tasks($conn) {
	// Weekly spraying schedule for crops
	$q = mysqli_query($conn, "
		SELECT c.id, c.crop_name, c.planting_date, c.created_by
		FROM crops c
		WHERE c.status IN ('planted', 'growing')
		AND c.planting_date <= CURDATE()
	");
	
	if ($q && mysqli_num_rows($q) > 0) {
		while ($row = mysqli_fetch_assoc($q)) {
			$next_spray = date('Y-m-d', strtotime('+7 days'));
			$check = mysqli_query($conn, "
				SELECT id FROM calendar_events 
				WHERE related_crop_id = {$row['id']} 
				AND event_type = 'maintenance' 
				AND event_date = '$next_spray'
				AND title LIKE '%Spraying%'
			");
			
			if (!$check || mysqli_num_rows($check) === 0) {
				$title = "Spraying Schedule: {$row['crop_name']}";
				$desc = "Weekly pesticide/fertilizer application for {$row['crop_name']}";
				mysqli_query($conn, "
					INSERT INTO calendar_events (title, description, event_date, event_type, related_crop_id, reminder_days, created_by, created_at)
					VALUES ('$title', '$desc', '$next_spray', 'maintenance', {$row['id']}, 1, {$row['created_by']}, NOW())
				");
			}
		}
	}
}

// Run all automation functions
function run_automation($conn) {
	auto_generate_crop_events($conn);
	auto_generate_livestock_events($conn);
	generate_recurring_tasks($conn);
	process_scheduled_deductions($conn);
	sync_existing_crop_harvest_events($conn); // Sync existing crops
}

// PROCESS SCHEDULED INVENTORY DEDUCTIONS (daily, weekly, monthly)
function process_scheduled_deductions($conn) {
	$today = date('Y-m-d');
	
	// Get active schedules that need to be processed today
	$schedules = mysqli_query($conn, "
		SELECT s.*, i.item_name, i.quantity AS current_qty, i.unit
		FROM inventory_schedules s
		JOIN inventory i ON s.inventory_id = i.id
		WHERE s.is_active = 1
		AND s.start_date <= '$today'
		AND (s.end_date IS NULL OR s.end_date >= '$today')
		AND (
			(s.schedule_type = 'daily' AND (s.last_deducted IS NULL OR s.last_deducted < '$today'))
			OR (s.schedule_type = 'weekly' AND (s.last_deducted IS NULL OR DATEDIFF('$today', s.last_deducted) >= 7))
			OR (s.schedule_type = 'monthly' AND (s.last_deducted IS NULL OR DATEDIFF('$today', s.last_deducted) >= 30))
		)
	");
	
	if ($schedules && mysqli_num_rows($schedules) > 0) {
		while ($schedule = mysqli_fetch_assoc($schedules)) {
			$inventory_id = $schedule['inventory_id'];
			$deduct_qty = floatval($schedule['deduct_quantity']);
			$current_qty = floatval($schedule['current_qty']);
			
			// Only deduct if there's enough quantity
			if ($current_qty >= $deduct_qty) {
				$new_qty = max(0, $current_qty - $deduct_qty);
				mysqli_query($conn, "UPDATE inventory SET quantity = $new_qty, updated_at = NOW() WHERE id = $inventory_id");
				mysqli_query($conn, "UPDATE inventory_schedules SET last_deducted = '$today' WHERE id = {$schedule['id']}");
				
				// Track usage
				$usage_notes = "Scheduled {$schedule['schedule_type']} deduction";
				if ($schedule['usage_notes']) {
					$usage_notes .= ": " . $schedule['usage_notes'];
				}
				mysqli_query($conn, "
					INSERT INTO inventory_usage (inventory_id, quantity_used, usage_type, usage_date, usage_notes, created_by, created_at)
					VALUES ($inventory_id, $deduct_qty, 'scheduled', '$today', '" . mysqli_real_escape_string($conn, $usage_notes) . "', {$schedule['created_by']}, NOW())
				");
				
				// Log the deduction
				$user_id = $schedule['created_by'];
				$log_note = "Scheduled deduction: $deduct_qty {$schedule['unit']} from {$schedule['item_name']} ({$schedule['schedule_type']})";
				if ($schedule['usage_notes']) {
					$log_note .= " - {$schedule['usage_notes']}";
				}
				log_audit($conn, $user_id, 'UPDATE', 'inventory', $inventory_id, $log_note);
				
				// Check if low stock after deduction
				$reorder_check = mysqli_query($conn, "SELECT reorder_level FROM inventory WHERE id = $inventory_id");
				if ($reorder_check && ($reorder = mysqli_fetch_assoc($reorder_check))) {
					if ($new_qty <= floatval($reorder['reorder_level'])) {
						create_notification($conn, $user_id, "⚠️ Low Stock Alert: {$schedule['item_name']} is now low ($new_qty remaining) after scheduled deduction");
					}
				}
			} else {
				// Not enough stock - notify user
				create_notification($conn, $schedule['created_by'], "⚠️ Scheduled deduction failed: {$schedule['item_name']} has insufficient stock ($current_qty available, need $deduct_qty)");
			}
		}
	}
}

function validate_inventory_link($conn, $inventory_id, $quantity, $user_id, $user_role = 'user') {
	$inventory_id = intval($inventory_id);
	$quantity = floatval($quantity);
	if ($inventory_id <= 0 || $quantity <= 0) {
		return ['valid' => true];
	}
	$where_clause = ($user_role === 'admin') ? '' : "AND created_by = $user_id";
	$check = mysqli_query($conn, "
		SELECT id, item_name, quantity, unit, created_by 
		FROM inventory 
		WHERE id = $inventory_id $where_clause
		LIMIT 1
	");
	if (!$check || mysqli_num_rows($check) === 0) {
		return ['valid' => false, 'message' => 'Inventory item cannot be accessed or no longer exists.'];
	}
	$item = mysqli_fetch_assoc($check);
	if ($quantity > floatval($item['quantity'])) {
		return ['valid' => false, 'message' => "{$item['item_name']} only has {$item['quantity']} {$item['unit']} available."];
	}
	return ['valid' => true, 'item' => $item];
}

function link_inventory_usage($conn, $inventory_id, $quantity, $usage_type, $context_id, $user_id, $notes = '') {
	$inventory_id = intval($inventory_id);
	$quantity = floatval($quantity);
	if ($inventory_id <= 0 || $quantity <= 0) {
		return ['success' => true];
	}
	$check = mysqli_query($conn, "SELECT id, item_name, quantity, unit FROM inventory WHERE id = $inventory_id LIMIT 1");
	if (!$check || mysqli_num_rows($check) === 0) {
		return ['success' => false, 'message' => 'Inventory item not found.'];
	}
	$item = mysqli_fetch_assoc($check);
	if ($quantity > floatval($item['quantity'])) {
		return ['success' => false, 'message' => "{$item['item_name']} only has {$item['quantity']} {$item['unit']} remaining."];
	}
	$new_qty = floatval($item['quantity']) - $quantity;
	mysqli_query($conn, "UPDATE inventory SET quantity = $new_qty, updated_at = NOW() WHERE id = $inventory_id");
	$notes_sql = mysqli_real_escape_string($conn, $notes);
	$today = date('Y-m-d');
	$columns = "inventory_id, quantity_used, usage_type, usage_date, usage_notes, created_by, created_at";
	$values = "$inventory_id, $quantity, '" . mysqli_real_escape_string($conn, $usage_type) . "', '$today', '$notes_sql', $user_id, NOW()";
	$related_column = '';
	if ($usage_type === 'crop') {
		$related_column = 'related_crop_id';
	} elseif ($usage_type === 'livestock') {
		$related_column = 'related_livestock_id';
	} elseif ($usage_type === 'farm_input') {
		$related_column = 'related_farm_input_id';
	}
	if ($related_column) {
		$columns .= ", $related_column";
		$values .= ", $context_id";
	}
	mysqli_query($conn, "INSERT INTO inventory_usage ($columns) VALUES ($values)");
	return ['success' => true];
}

function restore_inventory_usage($conn, $usage_type, $context_id) {
	$column_map = [
		'crop' => 'related_crop_id',
		'livestock' => 'related_livestock_id',
		'farm_input' => 'related_farm_input_id'
	];
	if (!isset($column_map[$usage_type])) {
		return;
	}
	$column = $column_map[$usage_type];
	$context_id = intval($context_id);
	$usages = mysqli_query($conn, "
		SELECT inventory_id, quantity_used 
		FROM inventory_usage 
		WHERE usage_type = '" . mysqli_real_escape_string($conn, $usage_type) . "' 
		AND $column = $context_id
	");
	if ($usages && mysqli_num_rows($usages) > 0) {
		while ($usage = mysqli_fetch_assoc($usages)) {
			$inventory_id = intval($usage['inventory_id']);
			$qty = floatval($usage['quantity_used']);
			mysqli_query($conn, "UPDATE inventory SET quantity = quantity + $qty WHERE id = $inventory_id");
		}
		mysqli_query($conn, "
			DELETE FROM inventory_usage 
			WHERE usage_type = '" . mysqli_real_escape_string($conn, $usage_type) . "' 
			AND $column = $context_id
		");
	}
}

function fetch_inventory_options($conn, $user_id, $user_role = 'user', $keywords = []) {
	$conditions = [];
	if ($user_role !== 'admin') {
		$conditions[] = "created_by = " . intval($user_id);
	}
	if (!empty($keywords)) {
		$keyword_clauses = [];
		foreach ($keywords as $keyword) {
			$safe = mysqli_real_escape_string($conn, $keyword);
			$keyword_clauses[] = "category LIKE '%$safe%'";
			$keyword_clauses[] = "item_name LIKE '%$safe%'";
		}
		$conditions[] = '(' . implode(' OR ', $keyword_clauses) . ')';
	}
	$where_sql = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';
	return mysqli_query($conn, "SELECT id, item_name, quantity, unit FROM inventory $where_sql ORDER BY item_name");
}

// CHECK RE-ORDER LEVEL ALERTS
function check_reorder_alerts($conn) {
	$low_stock = mysqli_query($conn, "
		SELECT id, item_name, quantity, reorder_level, created_by
		FROM inventory 
		WHERE quantity <= reorder_level
		AND updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
	");
	if ($low_stock && mysqli_num_rows($low_stock) > 0) {
		while ($item = mysqli_fetch_assoc($low_stock)) {
			// Notify only the user who owns this inventory item
			if ($item['created_by']) {
				create_notification($conn, intval($item['created_by']), "Low Stock Alert: {$item['item_name']} is low ({$item['quantity']} remaining, reorder at {$item['reorder_level']})");
			}
		}
	}
}

// CHECK EXPIRY ALERTS
function check_expiry_alerts($conn) {
	// Items expiring in next 30 days
	$expiring = mysqli_query($conn, "
		SELECT id, item_name, expiry_date, created_by,
		DATEDIFF(expiry_date, CURDATE()) AS days_until_expiry
		FROM inventory 
		WHERE expiry_date IS NOT NULL
		AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
		AND expiry_date >= CURDATE()
	");
	if ($expiring && mysqli_num_rows($expiring) > 0) {
		while ($item = mysqli_fetch_assoc($expiring)) {
			// Notify only the user who owns this inventory item
			if ($item['created_by']) {
				$days = $item['days_until_expiry'];
				$exp_date = date('M d, Y', strtotime($item['expiry_date']));
				if ($days <= 0) {
					create_notification($conn, intval($item['created_by']), "⚠️ EXPIRED: {$item['item_name']} expired on $exp_date");
				} else {
					create_notification($conn, intval($item['created_by']), "⚠️ Expiring Soon: {$item['item_name']} expires in $days days ($exp_date)");
				}
			}
		}
	}
}

// System Settings Functions
function get_setting($conn, $key, $default = null) {
	$key = mysqli_real_escape_string($conn, $key);
	$q = mysqli_query($conn, "SELECT setting_value, setting_type FROM system_settings WHERE setting_key='$key' LIMIT 1");
	if ($q && ($row = mysqli_fetch_assoc($q))) {
		$value = $row['setting_value'];
		if ($row['setting_type'] === 'boolean') {
			return $value === '1' || $value === 'true';
		} elseif ($row['setting_type'] === 'number') {
			return floatval($value);
		}
		return $value;
	}
	return $default;
}

function set_setting($conn, $key, $value, $user_id = null) {
	$key = mysqli_real_escape_string($conn, $key);
	$value = mysqli_real_escape_string($conn, $value);
	$user_id = $user_id ? intval($user_id) : 'NULL';
	
	$q = mysqli_query($conn, "SELECT id FROM system_settings WHERE setting_key='$key' LIMIT 1");
	if ($q && mysqli_num_rows($q) > 0) {
		mysqli_query($conn, "UPDATE system_settings SET setting_value='$value', updated_at=NOW(), updated_by=$user_id WHERE setting_key='$key'");
	} else {
		mysqli_query($conn, "INSERT INTO system_settings (setting_key, setting_value, updated_at, updated_by) VALUES ('$key', '$value', NOW(), $user_id)");
	}
}

function is_maintenance_mode($conn) {
	return get_setting($conn, 'maintenance_mode', false);
}
?>

