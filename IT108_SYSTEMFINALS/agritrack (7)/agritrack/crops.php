<?php
// Start session and get user info BEFORE any output
session_start();
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/functions.php';

$user_id = intval($_SESSION['user_id'] ?? 0);
$user_role = $_SESSION['user_role'] ?? 'user';
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Admin \"view-only\" mode when inspecting a specific farmer account
$view_user_id = 0;
$view_mode = false;
if ($user_role === 'admin' && isset($_GET['user_id'])) {
	$view_user_id = intval($_GET['user_id']);
	if ($view_user_id > 0 && $view_user_id !== $user_id) {
		$view_mode = true; // Admin is viewing another user's data only
	}
}
$success_msg = $_SESSION['crop_success'] ?? '';
$error_msg = $_SESSION['crop_error'] ?? '';
unset($_SESSION['crop_success'], $_SESSION['crop_error']);

// DELETE CROP - Must be BEFORE header.php
if ($action === 'delete') {
	// Block delete when admin is in view-only mode for another user
	if ($view_mode) {
		header('Location: crops.php?user_id=' . $view_user_id);
		exit;
	}

	$id = intval($_GET['id'] ?? 0);
	if ($id > 0) {
		$check = mysqli_query($conn, "SELECT crop_name, created_by FROM crops WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				$crop_name = $row['crop_name'];
				mysqli_query($conn, "DELETE FROM crops WHERE id=$id");
				log_audit($conn, $user_id, 'DELETE', 'crops', $id, "Deleted crop: $crop_name");
			}
		}
	}
	header('Location: crops.php?deleted=1'); exit;
}

$seed_inventory_items = [];
$fert_inventory_items = [];
$pest_inventory_items = [];
$seed_result = fetch_inventory_options($conn, $user_id, $user_role, ['seed']);
if ($seed_result && mysqli_num_rows($seed_result) > 0) {
	while ($row = mysqli_fetch_assoc($seed_result)) {
		$seed_inventory_items[] = $row;
	}
}
$fert_result = fetch_inventory_options($conn, $user_id, $user_role, ['fertilizer', 'compost']);
if ($fert_result && mysqli_num_rows($fert_result) > 0) {
	while ($row = mysqli_fetch_assoc($fert_result)) {
		$fert_inventory_items[] = $row;
	}
}
$pest_result = fetch_inventory_options($conn, $user_id, $user_role, ['pesticide', 'chemical']);
if ($pest_result && mysqli_num_rows($pest_result) > 0) {
	while ($row = mysqli_fetch_assoc($pest_result)) {
		$pest_inventory_items[] = $row;
	}
}

if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	// Block create when admin is in view-only mode
	if ($view_mode) {
		header('Location: crops.php?user_id=' . $view_user_id);
		exit;
	}
	$crop_name = mysqli_real_escape_string($conn, trim($_POST['crop_name'] ?? ''));
	$variety = mysqli_real_escape_string($conn, trim($_POST['variety'] ?? ''));
	$crop_type = mysqli_real_escape_string($conn, trim($_POST['crop_type'] ?? ''));
	$location = mysqli_real_escape_string($conn, trim($_POST['location'] ?? ''));
	$planting_date = mysqli_real_escape_string($conn, $_POST['planting_date'] ?? date('Y-m-d'));
	$harvest_date = !empty($_POST['harvest_date']) ? mysqli_real_escape_string($conn, $_POST['harvest_date']) : null;
	// Optional time specifically for calendar events
	$harvest_time_input = !empty($_POST['harvest_time']) ? mysqli_real_escape_string($conn, $_POST['harvest_time']) : null;
	$land_prep_date = !empty($_POST['land_prep_date']) ? mysqli_real_escape_string($conn, $_POST['land_prep_date']) : null;
	$area_hectares = floatval($_POST['area_hectares'] ?? 0);
	$seed_rate_kg_per_ha = !empty($_POST['seed_rate_kg_per_ha']) ? floatval($_POST['seed_rate_kg_per_ha']) : null;
	$yield_kg = !empty($_POST['yield_kg']) ? floatval($_POST['yield_kg']) : null;
	$fertilizer_used = mysqli_real_escape_string($conn, trim($_POST['fertilizer_used'] ?? ''));
	$pesticide_used = mysqli_real_escape_string($conn, trim($_POST['pesticide_used'] ?? ''));
	$planting_method = !empty($_POST['planting_method']) ? mysqli_real_escape_string($conn, $_POST['planting_method']) : null;
	$irrigation_type = !empty($_POST['irrigation_type']) ? mysqli_real_escape_string($conn, $_POST['irrigation_type']) : null;
	$soil_type = !empty($_POST['soil_type']) ? mysqli_real_escape_string($conn, $_POST['soil_type']) : null;
	$season = !empty($_POST['season']) ? mysqli_real_escape_string($conn, $_POST['season']) : null;
	$expected_days_to_harvest = !empty($_POST['expected_days_to_harvest']) ? intval($_POST['expected_days_to_harvest']) : null;
	$status = mysqli_real_escape_string($conn, $_POST['status'] ?? 'planned');
	$notes = mysqli_real_escape_string($conn, trim($_POST['notes'] ?? ''));
	$seed_inventory_raw = intval($_POST['seed_inventory_id'] ?? 0);
	$seed_qty_raw = floatval($_POST['seed_qty_used'] ?? 0);
	$fert_inventory_raw = intval($_POST['fertilizer_inventory_id'] ?? 0);
	$fert_qty_raw = floatval($_POST['fertilizer_qty_used'] ?? 0);
	$pest_inventory_raw = intval($_POST['pesticide_inventory_id'] ?? 0);
	$pest_qty_raw = floatval($_POST['pesticide_qty_used'] ?? 0);
	
	// Auto-calculate seed quantity if seed_rate and area are provided
	if ($seed_rate_kg_per_ha > 0 && $area_hectares > 0 && $seed_qty_raw == 0) {
		$seed_qty_raw = $seed_rate_kg_per_ha * $area_hectares;
	}
	
	// Validation: harvest date must be after planting date
	if ($harvest_date && $planting_date && strtotime($harvest_date) <= strtotime($planting_date)) {
		$_SESSION['crop_error'] = 'Harvest date must be after planting date.';
		header('Location: crops.php');
		exit;
	}

	$inventory_checks = [
		['id' => $seed_inventory_raw, 'qty' => $seed_qty_raw],
		['id' => $fert_inventory_raw, 'qty' => $fert_qty_raw],
		['id' => $pest_inventory_raw, 'qty' => $pest_qty_raw],
	];
	$inventory_errors = [];
	foreach ($inventory_checks as $check) {
		if ($check['id'] > 0 && $check['qty'] > 0) {
			$validation = validate_inventory_link($conn, $check['id'], $check['qty'], $user_id, $user_role);
			if (!$validation['valid']) {
				$inventory_errors[] = $validation['message'];
			}
		}
	}
	if (!empty($inventory_errors)) {
		$_SESSION['crop_error'] = implode(' ', array_unique($inventory_errors));
		header('Location: crops.php');
		exit;
	}
	
	if ($crop_name !== '') {
		$seed_inventory_id = $seed_inventory_raw > 0 ? $seed_inventory_raw : null;
		$seed_qty_used = $seed_qty_raw > 0 ? $seed_qty_raw : null;
		$fert_inventory_id = $fert_inventory_raw > 0 ? $fert_inventory_raw : null;
		$fert_qty_used = $fert_qty_raw > 0 ? $fert_qty_raw : null;
		$pest_inventory_id = $pest_inventory_raw > 0 ? $pest_inventory_raw : null;
		$pest_qty_used = $pest_qty_raw > 0 ? $pest_qty_raw : null;
		$stmt = mysqli_prepare($conn, "INSERT INTO crops (crop_name, variety, crop_type, location, planting_date, harvest_date, land_prep_date, area_hectares, seed_rate_kg_per_ha, yield_kg, fertilizer_used, pesticide_used, planting_method, irrigation_type, soil_type, season, expected_days_to_harvest, status, notes, seed_inventory_id, seed_qty_used, fertilizer_inventory_id, fertilizer_qty_used, pesticide_inventory_id, pesticide_qty_used, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
		mysqli_stmt_bind_param($stmt, 'sssssssddsssssssissiddidii', $crop_name, $variety, $crop_type, $location, $planting_date, $harvest_date, $land_prep_date, $area_hectares, $seed_rate_kg_per_ha, $yield_kg, $fertilizer_used, $pesticide_used, $planting_method, $irrigation_type, $soil_type, $season, $expected_days_to_harvest, $status, $notes, $seed_inventory_id, $seed_qty_used, $fert_inventory_id, $fert_qty_used, $pest_inventory_id, $pest_qty_used, $user_id);
		mysqli_stmt_execute($stmt);
		$new_id = mysqli_insert_id($conn);
		mysqli_stmt_close($stmt);
		
		log_audit($conn, $user_id, 'CREATE', 'crops', $new_id, "Created crop: $crop_name");
		log_cloud_sync($conn, 'insert', 'crops', $new_id, 'pending');
		create_notification($conn, $user_id, "Crop record added: $crop_name");
		
		// Auto-generate calendar events (including harvest date event)
		auto_generate_crop_events($conn, $new_id);
		
		// DIRECTLY CREATE HARVEST EVENT - Simplified and more robust
		// Fetch from database immediately after insert to get actual saved value
		$crop_check = mysqli_query($conn, "SELECT harvest_date, status FROM crops WHERE id = $new_id LIMIT 1");
		if ($crop_check && ($crop_row = mysqli_fetch_assoc($crop_check))) {
			$db_harvest_date = $crop_row['harvest_date'];
			$db_status = $crop_row['status'];
			
			// Only proceed if harvest_date is set and status allows it
			if ($db_harvest_date && $db_harvest_date !== '0000-00-00' && $db_status !== 'harvested' && $db_status !== 'failed') {
				// Format date properly
				$harvest_date_clean = trim($db_harvest_date);
				if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $harvest_date_clean)) {
					$formatted_harvest_date = $harvest_date_clean;
				} else {
					$ts = strtotime($harvest_date_clean);
					$formatted_harvest_date = $ts ? date('Y-m-d', $ts) : null;
				}
				
				if ($formatted_harvest_date) {
					$escaped_harvest_date = mysqli_real_escape_string($conn, $formatted_harvest_date);
					$escaped_title = mysqli_real_escape_string($conn, "Harvest: $crop_name");
					$escaped_desc = mysqli_real_escape_string($conn, "Harvest date for $crop_name");
					
					// Check if event already exists
					$check_existing = mysqli_query($conn, "
						SELECT id FROM calendar_events 
						WHERE related_crop_id = $new_id 
						AND event_type = 'harvest' 
						AND event_date = '$escaped_harvest_date'
						AND reminder_days = 0
						LIMIT 1
					");
					
					if (!$check_existing || mysqli_num_rows($check_existing) === 0) {
						// Insert the event
						// If user provided a time in the crop form, also store it on the calendar event
						$event_time_sql = $harvest_time_input ? "'" . $harvest_time_input . "'" : "NULL";
						$insert_sql = "INSERT INTO calendar_events (title, description, event_date, event_time, event_type, related_crop_id, reminder_days, created_by, created_at) 
							VALUES ('$escaped_title', '$escaped_desc', '$escaped_harvest_date', $event_time_sql, 'harvest', $new_id, 0, $user_id, NOW())";
						
						$insert_result = mysqli_query($conn, $insert_sql);
						
						if ($insert_result) {
							// Success
							create_notification($conn, $user_id, "✓ Harvest calendar event created for $crop_name on " . date('M d, Y', strtotime($formatted_harvest_date)));
						} else {
							// Error - log and notify
							$error_msg = mysqli_error($conn);
							error_log("CALENDAR EVENT ERROR - Crop ID: $new_id, Harvest Date: $formatted_harvest_date, SQL Error: $error_msg");
							create_notification($conn, $user_id, "⚠ Calendar event creation failed for $crop_name. Error: $error_msg");
						}
					}
				}
			}
		}
		// Auto-calculate seed quantity if inventory is selected but quantity is missing
		if ($seed_inventory_raw > 0 && $seed_qty_raw == 0 && $area_hectares > 0 && $seed_rate_kg_per_ha > 0) {
			$seed_qty_raw = $area_hectares * $seed_rate_kg_per_ha;
		}
		
		// Check if any inventory items are linked
		$has_manual_inventory = ($seed_inventory_raw > 0 && $seed_qty_raw > 0) || ($fert_inventory_raw > 0 && $fert_qty_raw > 0) || ($pest_inventory_raw > 0 && $pest_qty_raw > 0);
		
		if ($has_manual_inventory) {
			// Use direct inventory linking (preferred method)
			$link_result = link_crop_inventory($conn, $new_id, $user_id, [
				'seed_inventory_id' => $seed_inventory_raw,
				'seed_qty_used' => $seed_qty_raw,
				'fertilizer_inventory_id' => $fert_inventory_raw,
				'fertilizer_qty_used' => $fert_qty_raw,
				'pesticide_inventory_id' => $pest_inventory_raw,
				'pesticide_qty_used' => $pest_qty_raw
			]);
			
			// Update crop record with calculated seed quantity if it was auto-calculated
			if ($seed_inventory_raw > 0 && $seed_qty_raw > 0) {
				mysqli_query($conn, "UPDATE crops SET seed_qty_used = $seed_qty_raw WHERE id = $new_id");
			}
		} else {
			// Fallback to old auto-deduct method (string matching)
		auto_deduct_inventory($conn, $crop_name, $fertilizer_used, $pesticide_used, $user_id, $new_id);
	}
	}
	$_SESSION['crop_success'] = 'Crop record added successfully.';
	header('Location: crops.php');
	exit;
}

if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	// Block update when admin is in view-only mode
	if ($view_mode) {
		header('Location: crops.php?user_id=' . $view_user_id);
		exit;
	}
	$id = intval($_POST['id'] ?? 0);
	$crop_name = mysqli_real_escape_string($conn, trim($_POST['crop_name'] ?? ''));
	$variety = mysqli_real_escape_string($conn, trim($_POST['variety'] ?? ''));
	$crop_type = mysqli_real_escape_string($conn, trim($_POST['crop_type'] ?? ''));
	$location = mysqli_real_escape_string($conn, trim($_POST['location'] ?? ''));
	$planting_date = mysqli_real_escape_string($conn, $_POST['planting_date'] ?? '');
	$harvest_date = !empty($_POST['harvest_date']) ? mysqli_real_escape_string($conn, $_POST['harvest_date']) : null;
	// Optional time specifically for calendar events (edit)
	$harvest_time_input = !empty($_POST['harvest_time']) ? mysqli_real_escape_string($conn, $_POST['harvest_time']) : null;
	$land_prep_date = !empty($_POST['land_prep_date']) ? mysqli_real_escape_string($conn, $_POST['land_prep_date']) : null;
	$area_hectares = floatval($_POST['area_hectares'] ?? 0);
	$seed_rate_kg_per_ha = !empty($_POST['seed_rate_kg_per_ha']) ? floatval($_POST['seed_rate_kg_per_ha']) : null;
	$yield_kg = !empty($_POST['yield_kg']) ? floatval($_POST['yield_kg']) : null;
	$fertilizer_used = mysqli_real_escape_string($conn, trim($_POST['fertilizer_used'] ?? ''));
	$pesticide_used = mysqli_real_escape_string($conn, trim($_POST['pesticide_used'] ?? ''));
	$planting_method = !empty($_POST['planting_method']) ? mysqli_real_escape_string($conn, $_POST['planting_method']) : null;
	$irrigation_type = !empty($_POST['irrigation_type']) ? mysqli_real_escape_string($conn, $_POST['irrigation_type']) : null;
	$soil_type = !empty($_POST['soil_type']) ? mysqli_real_escape_string($conn, $_POST['soil_type']) : null;
	$season = !empty($_POST['season']) ? mysqli_real_escape_string($conn, $_POST['season']) : null;
	$expected_days_to_harvest = !empty($_POST['expected_days_to_harvest']) ? intval($_POST['expected_days_to_harvest']) : null;
	$status = mysqli_real_escape_string($conn, $_POST['status'] ?? 'planned');
	$notes = mysqli_real_escape_string($conn, trim($_POST['notes'] ?? ''));
	$seed_inventory_raw = intval($_POST['seed_inventory_id'] ?? 0);
	$seed_qty_raw = floatval($_POST['seed_qty_used'] ?? 0);
	$fert_inventory_raw = intval($_POST['fertilizer_inventory_id'] ?? 0);
	$fert_qty_raw = floatval($_POST['fertilizer_qty_used'] ?? 0);
	$pest_inventory_raw = intval($_POST['pesticide_inventory_id'] ?? 0);
	$pest_qty_raw = floatval($_POST['pesticide_qty_used'] ?? 0);
	
	// Auto-calculate seed quantity if seed_rate and area are provided
	if ($seed_rate_kg_per_ha > 0 && $area_hectares > 0 && $seed_qty_raw == 0) {
		$seed_qty_raw = $seed_rate_kg_per_ha * $area_hectares;
	}
	
	// Validation: harvest date must be after planting date
	if ($harvest_date && $planting_date && strtotime($harvest_date) <= strtotime($planting_date)) {
		$_SESSION['crop_error'] = 'Harvest date must be after planting date.';
		header('Location: crops.php');
		exit;
	}
	$inventory_checks = [
		['id' => $seed_inventory_raw, 'qty' => $seed_qty_raw],
		['id' => $fert_inventory_raw, 'qty' => $fert_qty_raw],
		['id' => $pest_inventory_raw, 'qty' => $pest_qty_raw],
	];
	$inventory_errors = [];
	foreach ($inventory_checks as $check) {
		if ($check['id'] > 0 && $check['qty'] > 0) {
			$validation = validate_inventory_link($conn, $check['id'], $check['qty'], $user_id, $user_role);
			if (!$validation['valid']) {
				$inventory_errors[] = $validation['message'];
			}
		}
	}
	if (!empty($inventory_errors)) {
		$_SESSION['crop_error'] = implode(' ', array_unique($inventory_errors));
		header('Location: crops.php');
		exit;
	}
	
	$updated_record = false;
	if ($id > 0 && $crop_name !== '') {
		// Check ownership or admin
		$check = mysqli_query($conn, "SELECT created_by FROM crops WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				$seed_inventory_id = $seed_inventory_raw > 0 ? $seed_inventory_raw : null;
				$seed_qty_used = $seed_qty_raw > 0 ? $seed_qty_raw : null;
				$fert_inventory_id = $fert_inventory_raw > 0 ? $fert_inventory_raw : null;
				$fert_qty_used = $fert_qty_raw > 0 ? $fert_qty_raw : null;
				$pest_inventory_id = $pest_inventory_raw > 0 ? $pest_inventory_raw : null;
				$pest_qty_used = $pest_qty_raw > 0 ? $pest_qty_raw : null;
				$stmt = mysqli_prepare($conn, "UPDATE crops SET crop_name=?, variety=?, crop_type=?, location=?, planting_date=?, harvest_date=?, land_prep_date=?, area_hectares=?, seed_rate_kg_per_ha=?, yield_kg=?, fertilizer_used=?, pesticide_used=?, planting_method=?, irrigation_type=?, soil_type=?, season=?, expected_days_to_harvest=?, status=?, notes=?, seed_inventory_id=?, seed_qty_used=?, fertilizer_inventory_id=?, fertilizer_qty_used=?, pesticide_inventory_id=?, pesticide_qty_used=?, updated_at=NOW() WHERE id=?");
				mysqli_stmt_bind_param($stmt, 'sssssssddsssssssissiddidii', $crop_name, $variety, $crop_type, $location, $planting_date, $harvest_date, $land_prep_date, $area_hectares, $seed_rate_kg_per_ha, $yield_kg, $fertilizer_used, $pesticide_used, $planting_method, $irrigation_type, $soil_type, $season, $expected_days_to_harvest, $status, $notes, $seed_inventory_id, $seed_qty_used, $fert_inventory_id, $fert_qty_used, $pest_inventory_id, $pest_qty_used, $id);
				mysqli_stmt_execute($stmt);
				mysqli_stmt_close($stmt);
				
				log_audit($conn, $user_id, 'UPDATE', 'crops', $id, "Updated crop: $crop_name");
				log_cloud_sync($conn, 'update', 'crops', $id, 'pending');
				create_notification($conn, $user_id, "✏️ Crop record updated: $crop_name");
				
				// Auto-generate calendar events
				auto_generate_crop_events($conn, $id);
				
				// Also directly create harvest event if harvest_date is set (to ensure it's created immediately)
				if ($harvest_date !== null && $harvest_date !== '' && $harvest_date !== 'NULL' && strtolower($harvest_date) !== 'null' && $status !== 'harvested' && $status !== 'failed') {
					// Format the harvest date to ensure it's in Y-m-d format
					$harvest_timestamp = strtotime($harvest_date);
					if ($harvest_timestamp !== false) {
						$formatted_harvest_date = date('Y-m-d', $harvest_timestamp);
						$escaped_harvest_date = mysqli_real_escape_string($conn, $formatted_harvest_date);
						$escaped_title = mysqli_real_escape_string($conn, "Harvest: $crop_name");
						$escaped_desc = mysqli_real_escape_string($conn, "Harvest date for $crop_name");
						
						// Check if event already exists
						$check = mysqli_query($conn, "
							SELECT id FROM calendar_events 
							WHERE related_crop_id = $id 
							AND event_type = 'harvest' 
							AND event_date = '$escaped_harvest_date'
							AND reminder_days = 0
						");
						
						if (!$check || mysqli_num_rows($check) === 0) {
							$event_time_sql = $harvest_time_input ? "'" . $harvest_time_input . "'" : "NULL";
							$insert_result = mysqli_query($conn, "
								INSERT INTO calendar_events (title, description, event_date, event_time, event_type, related_crop_id, reminder_days, created_by, created_at)
								VALUES ('$escaped_title', '$escaped_desc', '$escaped_harvest_date', $event_time_sql, 'harvest', $id, 0, $user_id, NOW())
							");
							
							// Log if there was an error
							if (!$insert_result) {
								error_log("Failed to create harvest calendar event in crops.php update for crop ID $id: " . mysqli_error($conn));
							}
						}
					}
				}
				
				// Restore old inventory usage before linking new inventory (to prevent double deduction)
				restore_inventory_usage($conn, 'crop', $id);
				
				// Auto-calculate seed quantity if inventory is selected but quantity is missing
				if ($seed_inventory_raw > 0 && $seed_qty_raw == 0 && $area_hectares > 0 && $seed_rate_kg_per_ha > 0) {
					$seed_qty_raw = $area_hectares * $seed_rate_kg_per_ha;
					// Update the crop record with calculated quantity
					mysqli_query($conn, "UPDATE crops SET seed_qty_used = $seed_qty_raw WHERE id = $id");
				}
				
				$has_manual_inventory = ($seed_inventory_raw > 0 && $seed_qty_raw > 0) || ($fert_inventory_raw > 0 && $fert_qty_raw > 0) || ($pest_inventory_raw > 0 && $pest_qty_raw > 0);
				if ($has_manual_inventory) {
					link_crop_inventory($conn, $id, $user_id, [
						'seed_inventory_id' => $seed_inventory_raw,
						'seed_qty_used' => $seed_qty_raw,
						'fertilizer_inventory_id' => $fert_inventory_raw,
						'fertilizer_qty_used' => $fert_qty_raw,
						'pesticide_inventory_id' => $pest_inventory_raw,
						'pesticide_qty_used' => $pest_qty_raw
					]);
				}
				$updated_record = true;
			}
		}
	}
	if ($updated_record) {
		$_SESSION['crop_success'] = 'Crop record updated successfully.';
	}
	header('Location: crops.php');
	exit;
}


// Get last crop for duplicate function
if ($action === 'get_last_crop') {
	header('Content-Type: application/json');
	$last_crop_query = mysqli_query($conn, "
		SELECT location, soil_type, planting_method, irrigation_type, season
		FROM crops 
		WHERE created_by = $user_id 
		ORDER BY created_at DESC 
		LIMIT 1
	");
	if ($last_crop_query && mysqli_num_rows($last_crop_query) > 0) {
		$last_crop = mysqli_fetch_assoc($last_crop_query);
		echo json_encode(['success' => true, 'crop' => $last_crop]);
	} else {
		echo json_encode(['success' => false, 'message' => 'No previous crop found']);
	}
	exit;
}

// Manual sync for harvest events (for debugging/fixing missing events)
if ($action === 'sync_harvest_events') {
	$synced_count = 0;
	$error_count = 0;
	$crops = mysqli_query($conn, "
		SELECT c.id, c.crop_name, c.harvest_date, c.status, c.created_by
		FROM crops c
		WHERE c.harvest_date IS NOT NULL
		AND c.harvest_date != ''
		AND c.harvest_date != '0000-00-00'
		AND c.status NOT IN ('harvested', 'failed')
	");
	
	if ($crops && mysqli_num_rows($crops) > 0) {
		while ($crop = mysqli_fetch_assoc($crops)) {
			$harvest_date = trim($crop['harvest_date']);
			
			// Validate date format
			if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $harvest_date)) {
				$escaped_harvest_date = mysqli_real_escape_string($conn, $harvest_date);
				$escaped_title = mysqli_real_escape_string($conn, "Harvest: {$crop['crop_name']}");
				$escaped_desc = mysqli_real_escape_string($conn, "Harvest date for {$crop['crop_name']}");
				
				// Check if event already exists
				$check_harvest = mysqli_query($conn, "
					SELECT id FROM calendar_events 
					WHERE related_crop_id = {$crop['id']} 
					AND event_type = 'harvest' 
					AND event_date = '$escaped_harvest_date'
					AND reminder_days = 0
					LIMIT 1
				");
				
				if (!$check_harvest || mysqli_num_rows($check_harvest) === 0) {
					$insert_sql = "INSERT INTO calendar_events (title, description, event_date, event_type, related_crop_id, reminder_days, created_by, created_at)
						VALUES ('$escaped_title', '$escaped_desc', '$escaped_harvest_date', 'harvest', {$crop['id']}, 0, {$crop['created_by']}, NOW())";
					
					$insert_result = mysqli_query($conn, $insert_sql);
					
					if ($insert_result) {
						$synced_count++;
					} else {
						$error_count++;
						error_log("Sync failed for crop ID {$crop['id']}: " . mysqli_error($conn));
					}
				}
			}
		}
	}
	
	$msg = "Harvest calendar events synced. Created: $synced_count";
	if ($error_count > 0) {
		$msg .= ", Errors: $error_count";
	}
	create_notification($conn, $user_id, $msg);
	header('Location: crops.php?synced=1&count=' . $synced_count);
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

// Fetch crops (role-based)
if ($user_role === 'admin') {
	// Admin view: either system-wide or view-only for a specific farmer
	$where = '';
	if ($view_mode && $view_user_id > 0) {
		$where = "WHERE c.created_by = $view_user_id";
	}
	$rows = mysqli_query($conn, "
		SELECT c.*, u.name AS farmer_name,
		COALESCE(SUM(s.quantity), 0) AS sold_quantity,
		(c.yield_kg - COALESCE(SUM(s.quantity), 0)) AS remaining_stock
		FROM crops c
		LEFT JOIN users u ON c.created_by = u.id
		LEFT JOIN sales s ON c.id = s.crop_id
		$where
		GROUP BY c.id, u.name
		ORDER BY c.id DESC
	");
} else {
	// Fetch crops with sold quantity and remaining stock
	$rows = mysqli_query($conn, "
		SELECT c.*, 
		COALESCE(SUM(s.quantity), 0) AS sold_quantity,
		(c.yield_kg - COALESCE(SUM(s.quantity), 0)) AS remaining_stock
		FROM crops c
		LEFT JOIN sales s ON c.id = s.crop_id
		WHERE c.created_by=$user_id
		GROUP BY c.id
		ORDER BY c.id DESC
	");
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
					<strong>View Only Mode:</strong> You are viewing <strong class="text-primary"><?php echo $farmer_name ?: 'this farmer'; ?>'s</strong> crops. Adding or editing records is disabled.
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
		<?php if (isset($_GET['synced'])): 
			$count = isset($_GET['count']) ? intval($_GET['count']) : 0;
		?>
		<div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
			<i class="bi bi-check-circle me-2"></i>Harvest calendar events synced successfully! <?php echo $count > 0 ? "Created $count new event(s)." : "All events are up to date."; ?>
			<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
		</div>
		<?php endif; ?>
		<div class="form-section shadow-sm">
			<div class="d-flex justify-content-between align-items-center mb-3">
				<h5 class="mb-0"><i class="bi bi-flower1 me-1"></i>Add Crop Record</h5>
				<a href="?action=sync_harvest_events" class="btn btn-sm btn-outline-primary" title="Sync harvest calendar events for all crops">
					<i class="bi bi-arrow-clockwise"></i>
				</a>
			</div>
			<form method="post" action="" id="cropForm" onsubmit="return showSummaryBeforeSubmit(event)">
				<input type="hidden" name="action" value="create">
				
				<!-- Section 1: Crop Details -->
				<div class="card mb-3">
					<div class="card-header bg-primary text-white">
						<h6 class="mb-0"><i class="bi bi-info-circle me-2"></i>Crop Details</h6>
					</div>
					<div class="card-body">
						<div class="mb-3">
							<label class="form-label">Crop Type <span class="text-danger">*</span>
								<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Select crop type to auto-fill recommended values"></i>
							</label>
							<select name="crop_type" class="form-select" id="crop_type" required onchange="applyCropPresets(); calculateYield();">
								<option value="">-- Select Crop Type --</option>
								<option value="Rice">Rice</option>
								<option value="Corn">Corn</option>
								<option value="Vegetables">Vegetables</option>
								<option value="Fruits">Fruits</option>
								<option value="Root Crops">Root Crops</option>
								<option value="Legumes">Legumes</option>
								<option value="Other">Other</option>
							</select>
						</div>
						<div class="mb-3">
							<label class="form-label">Crop Name <span class="text-danger">*</span></label>
					<input type="text" name="crop_name" class="form-control" required>
				</div>
						<div class="row">
							<div class="col-md-6 mb-3">
								<label class="form-label">Variety
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Specific variety or cultivar name"></i>
								</label>
					<input type="text" name="variety" class="form-control" placeholder="e.g., IR64, Golden Corn">
				</div>
							<div class="col-md-6 mb-3">
								<label class="form-label">Location/Field Name
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Name or identifier of the field/location"></i>
								</label>
								<input type="text" name="location" class="form-control" placeholder="e.g., North Field, Plot A" id="location">
							</div>
						</div>
					</div>
				</div>

				<!-- Section 2: Location & Dates -->
				<div class="card mb-3">
					<div class="card-header bg-info text-white">
						<h6 class="mb-0"><i class="bi bi-calendar3 me-2"></i>Location & Dates</h6>
					</div>
					<div class="card-body">
				<div class="row">
							<div class="col-md-4 mb-3">
								<label class="form-label">Land Preparation Date
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Date when land was prepared for planting"></i>
								</label>
								<input type="date" name="land_prep_date" class="form-control" id="land_prep_date">
					</div>
							<div class="col-md-4 mb-3">
								<label class="form-label">Planting Date <span class="text-danger">*</span>
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Status will auto-update based on this date"></i>
								</label>
								<input type="date" name="planting_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required id="planting_date" onchange="calculateHarvestDate(); updateStatusBasedOnDate();">
							</div>
							<div class="col-md-4 mb-3">
								<label class="form-label">Expected Days to Harvest
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="If filled, harvest date will be auto-calculated from planting date"></i>
								</label>
								<input type="number" name="expected_days_to_harvest" class="form-control" placeholder="e.g., 120" id="expected_days" onchange="calculateHarvestDate()">
					</div>
				</div>
				<div class="row">
							<div class="col-md-6 mb-3">
								<label class="form-label">Harvest Date
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Auto-calculated if 'Expected Days' is filled, or enter manually"></i>
								</label>
								<input type="date" name="harvest_date" class="form-control" id="harvest_date" readonly>
								<small class="text-muted">Auto-calculated from planting date + expected days</small>
					</div>
							<div class="col-md-6 mb-3">
								<label class="form-label">Harvest Time (Optional)
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Time of harvest for calendar event"></i>
								</label>
								<input type="time" name="harvest_time" class="form-control">
								<small class="text-muted">If set, calendar will also record this time.</small>
					</div>
					</div>
				</div>
				</div>

				<!-- Section 3: Area & Rates -->
				<div class="card mb-3">
					<div class="card-header bg-success text-white">
						<h6 class="mb-0"><i class="bi bi-rulers me-2"></i>Area & Rates</h6>
				</div>
					<div class="card-body">
						<div class="row">
							<div class="col-md-4 mb-3">
								<label class="form-label">Area (hectares) <span class="text-danger">*</span>
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Total area of land used for this crop in hectares"></i>
								</label>
								<input type="number" step="0.01" name="area_hectares" class="form-control" placeholder="e.g., 1.5" required id="area_hectares" min="0.01" onchange="calculateSeedQuantity(); calculateYield(); calculatePesticideOnly(); updateSummary();">
							</div>
							<div class="col-md-4 mb-3">
								<label class="form-label">Seed Rate (kg/ha) <span class="text-danger">*</span>
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Amount of seed needed per hectare. Auto-filled based on crop type."></i>
								</label>
								<input type="number" step="0.01" name="seed_rate_kg_per_ha" class="form-control" placeholder="e.g., 20" id="seed_rate" required min="0.01" onchange="calculateSeedQuantity(); calculatePesticideOnly(); updateSummary();">
							</div>
							<div class="col-md-4 mb-3">
								<label class="form-label">Yield (kg)
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Auto-calculated: Area × Expected Yield per Hectare. Example: 2 ha × 4000 kg/ha = 8000 kg"></i>
								</label>
								<input type="number" step="0.01" name="yield_kg" class="form-control" id="yield_kg" placeholder="Auto-calculated" onchange="calculatePesticideOnly(); updateSummary();">
								<small class="text-muted">Formula: <span id="yield_formula_display">Area × Expected Yield/ha</span> = <span id="yield_calc_display" class="fw-bold text-primary">0</span> kg</small>
							</div>
						</div>
					</div>
				</div>

				<!-- Section 4: Farm Conditions -->
				<div class="card mb-3">
					<div class="card-header bg-warning text-dark">
						<h6 class="mb-0"><i class="bi bi-geo-alt me-2"></i>Farm Conditions</h6>
					</div>
					<div class="card-body">
						<div class="row">
							<div class="col-md-6 mb-3">
								<label class="form-label">Planting Method
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Method used for planting"></i>
								</label>
								<select name="planting_method" class="form-select" id="planting_method">
									<option value="">-- Select Method --</option>
									<option value="direct_seeding">Direct Seeding</option>
									<option value="transplanting">Transplanting</option>
									<option value="broadcasting">Broadcasting</option>
									<option value="dibbling">Dibbling</option>
									<option value="other">Other</option>
								</select>
							</div>
							<div class="col-md-6 mb-3">
								<label class="form-label">Irrigation Type
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Type of irrigation system used"></i>
								</label>
								<select name="irrigation_type" class="form-select" id="irrigation_type">
									<option value="">-- Select Type --</option>
									<option value="rainfed">Rainfed</option>
									<option value="irrigated">Irrigated</option>
									<option value="drip">Drip</option>
									<option value="sprinkler">Sprinkler</option>
									<option value="flood">Flood</option>
									<option value="other">Other</option>
								</select>
							</div>
						</div>
						<div class="row">
							<div class="col-md-6 mb-3">
								<label class="form-label">Soil Type <span class="text-danger">*</span>
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Type of soil in the field"></i>
								</label>
								<select name="soil_type" class="form-select" required id="soil_type">
									<option value="">-- Select Soil Type --</option>
									<option value="clay">Clay</option>
									<option value="loam">Loam</option>
									<option value="sandy">Sandy</option>
									<option value="clay_loam">Clay Loam</option>
									<option value="sandy_loam">Sandy Loam</option>
									<option value="other">Other</option>
								</select>
							</div>
							<div class="col-md-6 mb-3">
								<label class="form-label">Season <span class="text-danger">*</span>
									<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Season when crop is planted"></i>
								</label>
								<select name="season" class="form-select" required id="season">
									<option value="">-- Select Season --</option>
									<option value="dry">Dry Season</option>
									<option value="wet">Wet Season</option>
									<option value="dry_and_wet">Dry and Wet</option>
									<option value="other">Other</option>
								</select>
							</div>
						</div>
					</div>
				</div>

				<!-- Section 5: Inventory Linking -->
				<div class="card mb-3">
					<div class="card-header bg-secondary text-white">
						<h6 class="mb-0"><i class="bi bi-link-45deg me-2"></i>Inventory Linking (Optional)</h6>
					</div>
					<div class="card-body">
						<div class="alert alert-info mb-3">
							<small><i class="bi bi-info-circle me-1"></i><strong>Automatic Connection:</strong> When you select an inventory item and fill in Area & Seed Rate, the system will automatically calculate and deduct the quantity from your inventory when you save the crop.</small>
						</div>
						
						<!-- Seeds -->
						<div class="mb-3">
							<label class="form-label">Seed Inventory Item
								<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Select seed from inventory. Quantity will auto-calculate from area × seed rate."></i>
							</label>
							<select name="seed_inventory_id" class="form-select" id="seed_inventory_id" onchange="updateSeedQuantityFromInventory(); updateSummary();">
								<option value="">-- Select Seed Item --</option>
								<?php foreach ($seed_inventory_items as $item): ?>
								<option value="<?php echo $item['id']; ?>" data-qty="<?php echo htmlspecialchars($item['quantity']); ?>" data-unit="<?php echo htmlspecialchars($item['unit']); ?>" data-name="<?php echo htmlspecialchars($item['item_name']); ?>">
									<?php echo htmlspecialchars($item['item_name']); ?> (<?php echo htmlspecialchars($item['quantity']); ?> <?php echo htmlspecialchars($item['unit']); ?> available)
								</option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="mb-3">
							<label class="form-label">Seeds Used (Qty)
								<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Auto-calculated: Area × Seed Rate = Seeds Used. Example: 2 ha × 15 kg/ha = 30 kg"></i>
							</label>
							<input type="number" step="0.01" name="seed_qty_used" class="form-control" placeholder="Auto-calculated" id="seed_qty_used" onchange="updateSummary()">
							<small class="text-muted">Formula: <span id="seed_formula_display">Area × Seed Rate</span> = <span id="seed_calc_display" class="fw-bold text-primary">0</span> kg</small>
						</div>

						<!-- Fertilizer -->
						<div class="mb-3">
							<label class="form-label">Fertilizer Inventory Item
								<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Select fertilizer from inventory to track usage"></i>
							</label>
							<select name="fertilizer_inventory_id" class="form-select" id="fertilizer_inventory_id" onchange="updateSummary()">
								<option value="">-- Select Fertilizer --</option>
								<?php foreach ($fert_inventory_items as $item): ?>
								<option value="<?php echo $item['id']; ?>" data-qty="<?php echo htmlspecialchars($item['quantity']); ?>" data-unit="<?php echo htmlspecialchars($item['unit']); ?>" data-name="<?php echo htmlspecialchars($item['item_name']); ?>">
									<?php echo htmlspecialchars($item['item_name']); ?> (<?php echo htmlspecialchars($item['quantity']); ?> <?php echo htmlspecialchars($item['unit']); ?> available)
								</option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="mb-3">
							<label class="form-label">Fertilizer Used (Qty)
								<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Enter the quantity of fertilizer used"></i>
							</label>
							<input type="number" step="0.01" name="fertilizer_qty_used" class="form-control" placeholder="e.g., 200" id="fertilizer_qty_used" min="0" onchange="updateSummary()">
							<small class="text-muted">Enter fertilizer quantity manually</small>
						</div>

						<!-- Pesticide -->
						<div class="mb-3">
							<label class="form-label">Pesticide Inventory Item
								<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Select pesticide from inventory to track usage"></i>
							</label>
							<select name="pesticide_inventory_id" class="form-select" id="pesticide_inventory_id" onchange="updateSummary()">
								<option value="">-- Select Pesticide --</option>
								<?php foreach ($pest_inventory_items as $item): ?>
								<option value="<?php echo $item['id']; ?>" data-qty="<?php echo htmlspecialchars($item['quantity']); ?>" data-unit="<?php echo htmlspecialchars($item['unit']); ?>" data-name="<?php echo htmlspecialchars($item['item_name']); ?>">
									<?php echo htmlspecialchars($item['item_name']); ?> (<?php echo htmlspecialchars($item['quantity']); ?> <?php echo htmlspecialchars($item['unit']); ?> available)
								</option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="mb-3">
							<label class="form-label">Pesticide Used (Qty)
								<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Auto-calculated from Area. Standard: 1-2 liters/ha. You can adjust if needed."></i>
							</label>
							<input type="number" step="0.01" name="pesticide_qty_used" class="form-control" placeholder="Auto-calculated" id="pesticide_qty_used" min="0" onchange="updateSummary()">
							<small class="text-muted">Auto-calculated: <span id="pesticide_calc_display">0</span> liters (based on area)</small>
						</div>
					</div>
				</div>

				<!-- Section 6: Status & Notes -->
				<div class="card mb-3">
					<div class="card-header bg-dark text-white">
						<h6 class="mb-0"><i class="bi bi-clipboard-check me-2"></i>Status & Notes</h6>
					</div>
					<div class="card-body">
						<div class="mb-3">
							<label class="form-label">Status <span class="text-danger">*</span>
								<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Current stage of the crop. Auto-updates based on planting date."></i>
							</label>
							<select class="form-select" name="status" required id="status_select" onchange="updateStatusHelper()">
								<option value="planned" selected>Planned</option>
						<option value="planted">Planted</option>
						<option value="growing">Growing</option>
						<option value="harvested">Harvested</option>
						<option value="sold">Sold</option>
						<option value="failed">Failed</option>
					</select>
							<small class="text-muted" id="status_helper">Status will auto-update: "Planned" for future dates, "Planted" for today/past</small>
				</div>
					</div>
				</div>

				<!-- Summary Preview -->
				<div class="card mb-3 border-primary" id="summaryCard" style="display: none;">
					<div class="card-header bg-primary text-white">
						<h6 class="mb-0"><i class="bi bi-list-check me-2"></i>Summary Preview</h6>
					</div>
					<div class="card-body">
						<div id="summaryContent"></div>
					</div>
				</div>

				<button type="submit" class="btn btn-success w-100 btn-lg">
					<i class="bi bi-check-circle me-2"></i>Add Crop
				</button>
			</form>
		</div>
		<?php endif; ?>
	</div>
	<div class="col-lg-<?php echo $view_mode ? '12' : '8'; ?>">
		<div class="card shadow-sm">
			<div class="card-body">
				<h5 class="mb-3">Crop Records</h5>
				<div class="table-responsive">
					<table id="cropsTable" class="table table-striped align-middle">
						<thead>
							<tr>
								<th>ID</th>
								<th>Crop Type</th>
								<th>Crop</th>
								<th>Variety</th>
								<th>Location</th>
								<th>Land Prep</th>
								<th>Planting</th>
								<th>Harvest</th>
								<th>Area(ha)</th>
								<th>Seed Rate</th>
								<th>Yield(kg)</th>
								<th>Sold/Remaining</th>
								<th>Planting Method</th>
								<th>Irrigation</th>
								<th>Soil Type</th>
								<th>Season</th>
								<th>Status</th>
								<?php if ($user_role === 'admin'): ?><th>Farmer</th><?php endif; ?>
								<th><?php echo $view_mode ? 'View' : 'Actions'; ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ($rows && mysqli_num_rows($rows) > 0): 
								while($r = mysqli_fetch_assoc($rows)): ?>
							<tr>
								<td><?php echo $r['id']; ?></td>
								<td><?php echo htmlspecialchars($r['crop_type'] ?? '-'); ?></td>
								<td><?php echo htmlspecialchars($r['crop_name']); ?></td>
								<td><?php echo htmlspecialchars($r['variety'] ?? '-'); ?></td>
								<td><?php echo htmlspecialchars($r['location'] ?? '-'); ?></td>
								<td><?php echo htmlspecialchars($r['land_prep_date'] ?? '-'); ?></td>
								<td><?php echo htmlspecialchars($r['planting_date']); ?></td>
								<td><?php echo htmlspecialchars($r['harvest_date'] ?? '-'); ?></td>
								<td><?php echo htmlspecialchars($r['area_hectares'] ?? '0'); ?></td>
								<td><?php echo htmlspecialchars($r['seed_rate_kg_per_ha'] ?? '-'); ?> kg/ha</td>
								<td><?php echo htmlspecialchars($r['yield_kg'] ?? '-'); ?></td>
								<td>
									<?php 
									$yield = floatval($r['yield_kg'] ?? 0);
									$sold = floatval($r['sold_quantity'] ?? 0);
									$remaining = floatval($r['remaining_stock'] ?? 0);
									if ($yield > 0) {
										$percent_sold = ($sold / $yield) * 100;
										$badge_color = $remaining <= 0 ? 'danger' : ($remaining < ($yield * 0.1) ? 'warning' : 'success');
										echo '<span class="badge bg-' . $badge_color . '">';
										echo 'Sold: ' . number_format($sold, 2) . ' kg<br>';
										echo '<small>Remaining: ' . number_format($remaining, 2) . ' kg</small>';
										echo '</span>';
									} else {
										echo '<span class="text-muted">-</span>';
									}
									?>
								</td>
								<td><?php 
									$planting_method = $r['planting_method'] ?? '';
									echo $planting_method ? ucfirst(str_replace('_', ' ', $planting_method)) : '-';
								?></td>
								<td><?php 
									$irrigation = $r['irrigation_type'] ?? '';
									echo $irrigation ? ucfirst(str_replace('_', ' ', $irrigation)) : '-';
								?></td>
								<td><?php 
									$soil = $r['soil_type'] ?? '';
									echo $soil ? ucfirst(str_replace('_', ' ', $soil)) : '-';
								?></td>
								<td><?php 
									$season = $r['season'] ?? '';
									echo $season ? ucfirst(str_replace('_', ' ', $season)) : '-';
								?></td>
								<td><span class="badge bg-<?php 
									echo $r['status']==='harvested'?'success':
									($r['status']==='failed'?'danger':
									($r['status']==='planned'?'info':
									($r['status']==='growing'?'primary':'warning'))); 
								?>"><?php echo ucfirst($r['status']); ?></span></td>
								<?php if ($user_role === 'admin'): ?><td><?php echo htmlspecialchars($r['farmer_name'] ?? '-'); ?></td><?php endif; ?>
								<td>
									<?php if ($view_mode): ?>
										<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#edit<?php echo $r['id']; ?>">View</button>
									<?php else: ?>
										<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#edit<?php echo $r['id']; ?>">Edit</button>
									<a class="btn btn-sm btn-outline-danger" href="?action=delete&id=<?php echo $r['id']; ?>" onclick="return confirm('Delete this crop record?')">Delete</a>
									<?php endif; ?>
								</td>
							</tr>
							<?php endwhile; else: ?>
							<tr><td colspan="<?php echo $user_role === 'admin' ? '18' : '17'; ?>" class="text-center text-muted">No crop records found.</td></tr>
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
?>
<div class="modal fade" id="edit<?php echo $r['id']; ?>" tabindex="-1">
	<div class="modal-dialog modal-lg">
		<div class="modal-content">
			<form method="post" action="" <?php echo $view_mode ? 'data-view-mode="1"' : ''; ?>>
				<div class="modal-header"><h5 class="modal-title"><?php echo $view_mode ? 'View Crop' : 'Edit Crop'; ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
				<div class="modal-body">
					<?php if (!$view_mode): ?>
					<input type="hidden" name="action" value="update">
					<?php endif; ?>
					<input type="hidden" name="id" value="<?php echo $r['id']; ?>">
					<div class="mb-2">
						<label class="form-label">Crop Type</label>
						<select name="crop_type" class="form-select">
							<option value="">-- Select Crop Type --</option>
							<option value="Rice" <?php echo ($r['crop_type'] ?? '') === 'Rice' ? 'selected' : ''; ?>>Rice</option>
							<option value="Corn" <?php echo ($r['crop_type'] ?? '') === 'Corn' ? 'selected' : ''; ?>>Corn</option>
							<option value="Vegetables" <?php echo ($r['crop_type'] ?? '') === 'Vegetables' ? 'selected' : ''; ?>>Vegetables</option>
							<option value="Fruits" <?php echo ($r['crop_type'] ?? '') === 'Fruits' ? 'selected' : ''; ?>>Fruits</option>
							<option value="Root Crops" <?php echo ($r['crop_type'] ?? '') === 'Root Crops' ? 'selected' : ''; ?>>Root Crops</option>
							<option value="Legumes" <?php echo ($r['crop_type'] ?? '') === 'Legumes' ? 'selected' : ''; ?>>Legumes</option>
							<option value="Other" <?php echo ($r['crop_type'] ?? '') === 'Other' ? 'selected' : ''; ?>>Other</option>
						</select>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2"><label class="form-label">Crop Name</label><input type="text" name="crop_name" class="form-control" value="<?php echo htmlspecialchars($r['crop_name']); ?>" required></div>
						<div class="col-md-6 mb-2"><label class="form-label">Variety</label><input type="text" name="variety" class="form-control" value="<?php echo htmlspecialchars($r['variety'] ?? ''); ?>"></div>
					</div>
					<div class="mb-2"><label class="form-label">Location/Field Name</label><input type="text" name="location" class="form-control" value="<?php echo htmlspecialchars($r['location'] ?? ''); ?>" placeholder="e.g., North Field, Plot A"></div>
					<div class="row">
						<div class="col-md-4 mb-2"><label class="form-label">Land Prep Date</label><input type="date" name="land_prep_date" class="form-control" value="<?php echo htmlspecialchars($r['land_prep_date'] ?? ''); ?>"></div>
						<div class="col-md-4 mb-2"><label class="form-label">Planting Date</label><input type="date" name="planting_date" class="form-control" value="<?php echo htmlspecialchars($r['planting_date']); ?>"></div>
						<div class="col-md-4 mb-2">
							<label class="form-label">Harvest Date</label>
							<input type="date" name="harvest_date" class="form-control" value="<?php echo htmlspecialchars($r['harvest_date'] ?? ''); ?>">
							<small class="form-text text-muted">Optional: set time below for calendar.</small>
							<input type="time" name="harvest_time" class="form-control mt-1">
						</div>
					</div>
					<div class="row">
						<div class="col-md-4 mb-2"><label class="form-label">Area (ha)</label><input type="number" step="0.01" name="area_hectares" class="form-control" value="<?php echo htmlspecialchars($r['area_hectares'] ?? '0'); ?>" id="edit_area_<?php echo $r['id']; ?>" onchange="calculateEditQuantities(<?php echo $r['id']; ?>)"></div>
						<div class="col-md-4 mb-2"><label class="form-label">Seed Rate (kg/ha)</label><input type="number" step="0.01" name="seed_rate_kg_per_ha" class="form-control" value="<?php echo htmlspecialchars($r['seed_rate_kg_per_ha'] ?? ''); ?>" id="edit_seed_rate_<?php echo $r['id']; ?>" onchange="calculateEditQuantities(<?php echo $r['id']; ?>)"></div>
						<div class="col-md-4 mb-2"><label class="form-label">Yield (kg)</label><input type="number" step="0.01" name="yield_kg" class="form-control" value="<?php echo htmlspecialchars($r['yield_kg'] ?? ''); ?>" id="edit_yield_<?php echo $r['id']; ?>" onchange="calculateEditQuantities(<?php echo $r['id']; ?>)"></div>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2"><label class="form-label">Planting Method</label>
							<select name="planting_method" class="form-select">
								<option value="">-- Select Method --</option>
								<option value="direct_seeding" <?php echo ($r['planting_method'] ?? '') === 'direct_seeding' ? 'selected' : ''; ?>>Direct Seeding</option>
								<option value="transplanting" <?php echo ($r['planting_method'] ?? '') === 'transplanting' ? 'selected' : ''; ?>>Transplanting</option>
								<option value="broadcasting" <?php echo ($r['planting_method'] ?? '') === 'broadcasting' ? 'selected' : ''; ?>>Broadcasting</option>
								<option value="dibbling" <?php echo ($r['planting_method'] ?? '') === 'dibbling' ? 'selected' : ''; ?>>Dibbling</option>
								<option value="other" <?php echo ($r['planting_method'] ?? '') === 'other' ? 'selected' : ''; ?>>Other</option>
							</select>
					</div>
						<div class="col-md-6 mb-2"><label class="form-label">Irrigation Type</label>
							<select name="irrigation_type" class="form-select">
								<option value="">-- Select Type --</option>
								<option value="rainfed" <?php echo ($r['irrigation_type'] ?? '') === 'rainfed' ? 'selected' : ''; ?>>Rainfed</option>
								<option value="irrigated" <?php echo ($r['irrigation_type'] ?? '') === 'irrigated' ? 'selected' : ''; ?>>Irrigated</option>
								<option value="drip" <?php echo ($r['irrigation_type'] ?? '') === 'drip' ? 'selected' : ''; ?>>Drip</option>
								<option value="sprinkler" <?php echo ($r['irrigation_type'] ?? '') === 'sprinkler' ? 'selected' : ''; ?>>Sprinkler</option>
								<option value="flood" <?php echo ($r['irrigation_type'] ?? '') === 'flood' ? 'selected' : ''; ?>>Flood</option>
								<option value="other" <?php echo ($r['irrigation_type'] ?? '') === 'other' ? 'selected' : ''; ?>>Other</option>
							</select>
						</div>
					</div>
					<div class="row">
						<div class="col-md-6 mb-2"><label class="form-label">Soil Type</label>
							<select name="soil_type" class="form-select">
								<option value="">-- Select Soil Type --</option>
								<option value="clay" <?php echo ($r['soil_type'] ?? '') === 'clay' ? 'selected' : ''; ?>>Clay</option>
								<option value="loam" <?php echo ($r['soil_type'] ?? '') === 'loam' ? 'selected' : ''; ?>>Loam</option>
								<option value="sandy" <?php echo ($r['soil_type'] ?? '') === 'sandy' ? 'selected' : ''; ?>>Sandy</option>
								<option value="clay_loam" <?php echo ($r['soil_type'] ?? '') === 'clay_loam' ? 'selected' : ''; ?>>Clay Loam</option>
								<option value="sandy_loam" <?php echo ($r['soil_type'] ?? '') === 'sandy_loam' ? 'selected' : ''; ?>>Sandy Loam</option>
								<option value="other" <?php echo ($r['soil_type'] ?? '') === 'other' ? 'selected' : ''; ?>>Other</option>
							</select>
						</div>
						<div class="col-md-6 mb-2"><label class="form-label">Season</label>
							<select name="season" class="form-select">
								<option value="">-- Select Season --</option>
								<option value="dry" <?php echo ($r['season'] ?? '') === 'dry' ? 'selected' : ''; ?>>Dry Season</option>
								<option value="wet" <?php echo ($r['season'] ?? '') === 'wet' ? 'selected' : ''; ?>>Wet Season</option>
								<option value="dry_and_wet" <?php echo ($r['season'] ?? '') === 'dry_and_wet' ? 'selected' : ''; ?>>Dry and Wet</option>
								<option value="other" <?php echo ($r['season'] ?? '') === 'other' ? 'selected' : ''; ?>>Other</option>
							</select>
						</div>
					</div>
					<div class="mb-2"><label class="form-label">Expected Days to Harvest</label><input type="number" name="expected_days_to_harvest" class="form-control" value="<?php echo htmlspecialchars($r['expected_days_to_harvest'] ?? ''); ?>"></div>
					<input type="hidden" name="fertilizer_used" value="">
					<input type="hidden" name="pesticide_used" value="">
					<div class="border rounded p-3 mb-3 bg-light">
						<label class="form-label fw-semibold text-success"><i class="bi bi-link-45deg me-1"></i>Linked Inventory</label>
						<div class="row">
							<div class="col-md-6 mb-2">
								<label class="form-label">Seed Inventory Item</label>
								<select name="seed_inventory_id" class="form-select">
									<option value="">-- Select Seed Item --</option>
									<?php foreach ($seed_inventory_items as $item): ?>
									<option value="<?php echo $item['id']; ?>" <?php echo intval($r['seed_inventory_id']) === intval($item['id']) ? 'selected' : ''; ?>>
										<?php echo htmlspecialchars($item['item_name']); ?> (<?php echo htmlspecialchars($item['quantity']); ?> <?php echo htmlspecialchars($item['unit']); ?>)
									</option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="col-md-6 mb-2">
								<label class="form-label">Seeds Used (Qty)</label>
								<input type="number" step="0.01" name="seed_qty_used" class="form-control" value="<?php echo htmlspecialchars($r['seed_qty_used'] ?? ''); ?>" id="edit_seed_qty_<?php echo $r['id']; ?>">
								<small class="text-muted">Auto-calculated from Area × Seed Rate</small>
							</div>
						</div>
						<div class="row">
							<div class="col-md-6 mb-2">
								<label class="form-label">Fertilizer Inventory Item</label>
								<select name="fertilizer_inventory_id" class="form-select">
									<option value="">-- Select Fertilizer --</option>
									<?php foreach ($fert_inventory_items as $item): ?>
									<option value="<?php echo $item['id']; ?>" <?php echo intval($r['fertilizer_inventory_id']) === intval($item['id']) ? 'selected' : ''; ?>>
										<?php echo htmlspecialchars($item['item_name']); ?> (<?php echo htmlspecialchars($item['quantity']); ?> <?php echo htmlspecialchars($item['unit']); ?>)
									</option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="col-md-6 mb-2">
								<label class="form-label">Fertilizer Used (Qty)</label>
								<input type="number" step="0.01" name="fertilizer_qty_used" class="form-control" value="<?php echo htmlspecialchars($r['fertilizer_qty_used'] ?? ''); ?>" id="edit_fertilizer_qty_<?php echo $r['id']; ?>">
								<small class="text-muted">Auto-calculated from Area (250 kg/ha)</small>
							</div>
						</div>
						<div class="row">
							<div class="col-md-6 mb-2">
								<label class="form-label">Pesticide Inventory Item</label>
								<select name="pesticide_inventory_id" class="form-select">
									<option value="">-- Select Pesticide --</option>
									<?php foreach ($pest_inventory_items as $item): ?>
									<option value="<?php echo $item['id']; ?>" <?php echo intval($r['pesticide_inventory_id']) === intval($item['id']) ? 'selected' : ''; ?>>
										<?php echo htmlspecialchars($item['item_name']); ?> (<?php echo htmlspecialchars($item['quantity']); ?> <?php echo htmlspecialchars($item['unit']); ?>)
									</option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="col-md-6 mb-2">
								<label class="form-label">Pesticide Used (Qty)</label>
								<input type="number" step="0.01" name="pesticide_qty_used" class="form-control" value="<?php echo htmlspecialchars($r['pesticide_qty_used'] ?? ''); ?>" id="edit_pesticide_qty_<?php echo $r['id']; ?>">
								<small class="text-muted">Auto-calculated from Area (1.5 liters/ha)</small>
							</div>
						</div>
					</div>
					<div class="mb-3">
						<label class="form-label">Status <span class="text-danger">*</span>
							<i class="bi bi-question-circle text-muted ms-1" data-bs-toggle="tooltip" title="Current stage of the crop"></i>
						</label>
						<select class="form-select" name="status" required>
							<option value="planned" <?php echo ($r['status'] ?? 'planned')==='planned'?'selected':''; ?>>Planned</option>
							<option value="planted" <?php echo ($r['status'] ?? '')==='planted'?'selected':''; ?>>Planted</option>
							<option value="growing" <?php echo ($r['status'] ?? '')==='growing'?'selected':''; ?>>Growing</option>
							<option value="harvested" <?php echo ($r['status'] ?? '')==='harvested'?'selected':''; ?>>Harvested</option>
							<option value="sold" <?php echo ($r['status'] ?? '')==='sold'?'selected':''; ?>>Sold</option>
							<option value="failed" <?php echo ($r['status'] ?? '')==='failed'?'selected':''; ?>>Failed</option>
						</select>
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
document.addEventListener('DOMContentLoaded', function() {
	initDataTable('#cropsTable');
	// Initialize Bootstrap tooltips
	var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
	var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
		return new bootstrap.Tooltip(tooltipTriggerEl);
	});
	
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
	// Update status based on planting date on page load
	updateStatusBasedOnDate();
	// Update summary on load
	updateSummary();
});

// Enhanced crop type presets with recommended values
const cropPresets = {
	'Rice': { 
		seed_rate: 20, 
		days_to_harvest: 120, 
		planting_method: 'transplanting', 
		irrigation_type: 'irrigated',
		soil_type: 'clay',
		season: 'wet',
		expected_yield: 4000
	},
	'Corn': { 
		seed_rate: 15, 
		days_to_harvest: 90, 
		planting_method: 'direct_seeding', 
		irrigation_type: 'rainfed',
		soil_type: 'loam',
		season: 'dry',
		expected_yield: 5000
	},
	'Vegetables': { 
		seed_rate: 2, 
		days_to_harvest: 60, 
		planting_method: 'transplanting', 
		irrigation_type: 'drip',
		soil_type: 'loam',
		season: 'dry',
		expected_yield: 2000
	},
	'Fruits': { 
		seed_rate: 1, 
		days_to_harvest: 180, 
		planting_method: 'transplanting', 
		irrigation_type: 'drip',
		soil_type: 'loam',
		season: 'dry',
		expected_yield: 3000
	},
	'Root Crops': { 
		seed_rate: 10, 
		days_to_harvest: 90, 
		planting_method: 'direct_seeding', 
		irrigation_type: 'rainfed',
		soil_type: 'sandy_loam',
		season: 'dry',
		expected_yield: 3500
	},
	'Legumes': { 
		seed_rate: 25, 
		days_to_harvest: 75, 
		planting_method: 'direct_seeding', 
		irrigation_type: 'rainfed',
		soil_type: 'loam',
		season: 'wet',
		expected_yield: 2500
	}
};

function applyCropPresets() {
	const cropType = document.getElementById('crop_type').value;
	if (cropPresets[cropType]) {
		const preset = cropPresets[cropType];
		if (document.getElementById('seed_rate')) {
			document.getElementById('seed_rate').value = preset.seed_rate;
		}
		if (document.getElementById('expected_days')) {
			document.getElementById('expected_days').value = preset.days_to_harvest;
		}
		if (document.getElementById('planting_method')) {
			document.getElementById('planting_method').value = preset.planting_method;
		}
		if (document.getElementById('irrigation_type')) {
			document.getElementById('irrigation_type').value = preset.irrigation_type;
		}
		if (document.getElementById('soil_type')) {
			document.getElementById('soil_type').value = preset.soil_type;
		}
		if (document.getElementById('season')) {
			document.getElementById('season').value = preset.season;
		}
		// Don't set yield directly - let calculateYield() handle it based on area
		calculateSeedQuantity();
		calculateYield(); // Auto-calculate yield based on area and crop type
		calculateHarvestDate();
		updateSummary();
	}
}

function calculateSeedQuantity() {
	const area = parseFloat(document.getElementById('area_hectares')?.value || 0);
	const seedRate = parseFloat(document.getElementById('seed_rate')?.value || 0);
	const seedQtyInput = document.getElementById('seed_qty_used');
	const seedCalcDisplay = document.getElementById('seed_calc_display');
	const seedFormulaDisplay = document.getElementById('seed_formula_display');
	
	// Formula: Seeds Used = Area × Seed Rate
	// Example: 2 ha × 15 kg/ha = 30 kg
	if (area > 0 && seedRate > 0) {
		const calculatedQty = (area * seedRate).toFixed(2);
		
		// Show formula breakdown
		if (seedFormulaDisplay) {
			seedFormulaDisplay.innerHTML = `<strong>${area} ha × ${seedRate} kg/ha</strong>`;
		}
		
		// Update input field - always update to match calculation
		if (seedQtyInput) {
				seedQtyInput.value = calculatedQty;
			}
		
		// Update display
		if (seedCalcDisplay) {
			seedCalcDisplay.textContent = calculatedQty;
		}
	} else {
		// Reset when no valid values
		if (seedQtyInput && (!seedQtyInput.value || parseFloat(seedQtyInput.value) == 0)) {
			seedQtyInput.value = '';
		}
		if (seedCalcDisplay) {
			seedCalcDisplay.textContent = '0';
		}
		if (seedFormulaDisplay) {
			seedFormulaDisplay.textContent = 'Area × Seed Rate';
	}
	}
	
	// Also calculate fertilizer and pesticide when area/seed rate changes
	calculateFertilizerAndPesticide();
	updateSummary();
}

// Auto-calculate yield based on area and crop type
function calculateYield() {
	const area = parseFloat(document.getElementById('area_hectares')?.value || 0);
	const cropType = document.getElementById('crop_type')?.value || '';
	const yieldInput = document.getElementById('yield_kg');
	const yieldCalcDisplay = document.getElementById('yield_calc_display');
	const yieldFormulaDisplay = document.getElementById('yield_formula_display');
	
	// Formula: Yield (kg) = Area (ha) × Expected Yield per Hectare (kg/ha)
	// Example: 2 ha × 4000 kg/ha = 8000 kg
	if (area > 0 && cropType && cropPresets[cropType]) {
		const expectedYieldPerHa = cropPresets[cropType].expected_yield;
		const calculatedYield = (area * expectedYieldPerHa).toFixed(2);
		
		// Show formula breakdown
		if (yieldFormulaDisplay) {
			yieldFormulaDisplay.innerHTML = `<strong>${area} ha × ${expectedYieldPerHa} kg/ha</strong>`;
		}
		
		// Update input field - always update to match calculation
		if (yieldInput) {
			yieldInput.value = calculatedYield;
		}
		
		// Update display
		if (yieldCalcDisplay) {
			yieldCalcDisplay.textContent = calculatedYield;
		}
	} else {
		// Reset when no valid values
		if (yieldInput && (!yieldInput.value || parseFloat(yieldInput.value) == 0)) {
			yieldInput.value = '';
		}
		if (yieldCalcDisplay) {
			yieldCalcDisplay.textContent = '0';
		}
		if (yieldFormulaDisplay) {
			yieldFormulaDisplay.textContent = 'Area × Expected Yield/ha';
		}
	}
}

// Calculate pesticide only (separate function to avoid recursion)
function calculatePesticideOnly() {
	const area = parseFloat(document.getElementById('area_hectares')?.value || 0);
	
	// Pesticide calculation: Standard is 1-2 liters per hectare
	const pesticideQtyInput = document.getElementById('pesticide_qty_used');
	const pesticideCalcDisplay = document.getElementById('pesticide_calc_display');
	
	if (area > 0) {
		// Base calculation: 1.5 liters per hectare
		// Adjust based on area: larger area might need slightly more per hectare
		let pesticidePerHa = 1.5; // Base: 1.5 liters/ha
		if (area > 5) {
			// For larger areas, use 1.2 liters/ha (more efficient)
			pesticidePerHa = 1.2;
		} else if (area < 1) {
			// For smaller areas, use 2 liters/ha (more intensive)
			pesticidePerHa = 2.0;
		}
		
		const calculatedPesticide = (area * pesticidePerHa).toFixed(2);
		
		if (pesticideQtyInput) {
			// Only auto-fill if field is empty or 0
			if (!pesticideQtyInput.value || parseFloat(pesticideQtyInput.value) == 0) {
				pesticideQtyInput.value = calculatedPesticide;
			}
		}
		if (pesticideCalcDisplay) {
			pesticideCalcDisplay.textContent = calculatedPesticide;
		}
	} else {
		if (pesticideQtyInput && (!pesticideQtyInput.value || parseFloat(pesticideQtyInput.value) == 0)) {
			pesticideQtyInput.value = '';
		}
		if (pesticideCalcDisplay) {
			pesticideCalcDisplay.textContent = '0';
		}
	}
}

function updateSeedQuantityFromInventory() {
	// Auto-calculate seed quantity when inventory item is selected
	const seedInventory = document.getElementById('seed_inventory_id');
	const seedQtyInput = document.getElementById('seed_qty_used');
	
	if (seedInventory && seedInventory.value && seedQtyInput) {
		// If quantity is empty or 0, auto-calculate from area × seed rate
		if (!seedQtyInput.value || parseFloat(seedQtyInput.value) == 0) {
			calculateSeedQuantity();
		}
		
		// Check available quantity and show warning if needed
		const selectedOption = seedInventory.selectedOptions[0];
		if (selectedOption) {
			const availableQty = parseFloat(selectedOption.dataset.qty || 0);
			const requiredQty = parseFloat(seedQtyInput.value || 0);
			
			if (requiredQty > availableQty) {
				// Show warning
				const warningMsg = `⚠ Warning: Required ${requiredQty.toFixed(2)} kg but only ${availableQty.toFixed(2)} kg available in inventory.`;
				if (!document.getElementById('seed_warning')) {
					const warning = document.createElement('small');
					warning.id = 'seed_warning';
					warning.className = 'text-danger d-block mt-1';
					warning.textContent = warningMsg;
					seedQtyInput.parentElement.appendChild(warning);
				} else {
					document.getElementById('seed_warning').textContent = warningMsg;
				}
			} else {
				// Remove warning if exists
				const warning = document.getElementById('seed_warning');
				if (warning) warning.remove();
			}
		}
	}
	updateSummary();
}

// Auto-calculate quantities for edit modal
function calculateEditQuantities(modalId) {
	const area = parseFloat(document.getElementById('edit_area_' + modalId)?.value || 0);
	const seedRate = parseFloat(document.getElementById('edit_seed_rate_' + modalId)?.value || 0);
	const yieldKg = parseFloat(document.getElementById('edit_yield_' + modalId)?.value || 0);
	
	// Calculate seed quantity
	const seedQtyInput = document.getElementById('edit_seed_qty_' + modalId);
	if (seedQtyInput && area > 0 && seedRate > 0) {
		const calculatedSeed = (area * seedRate).toFixed(2);
		if (!seedQtyInput.value || parseFloat(seedQtyInput.value) == 0) {
			seedQtyInput.value = calculatedSeed;
		}
	}
	
	// Calculate fertilizer quantity
	const fertilizerQtyInput = document.getElementById('edit_fertilizer_qty_' + modalId);
	if (fertilizerQtyInput && area > 0) {
		let fertilizerPerHa = 250; // Base: 250 kg/ha
		if (yieldKg > 0 && area > 0) {
			const yieldPerHa = yieldKg / area;
			if (yieldPerHa > 0) {
				fertilizerPerHa = Math.max(200, Math.min(350, (yieldPerHa / 2000) * 250));
			}
		}
		const calculatedFertilizer = (area * fertilizerPerHa).toFixed(2);
		if (!fertilizerQtyInput.value || parseFloat(fertilizerQtyInput.value) == 0) {
			fertilizerQtyInput.value = calculatedFertilizer;
		}
	}
	
	// Calculate pesticide quantity
	const pesticideQtyInput = document.getElementById('edit_pesticide_qty_' + modalId);
	if (pesticideQtyInput && area > 0) {
		let pesticidePerHa = 1.5; // Base: 1.5 liters/ha
		if (area > 5) {
			pesticidePerHa = 1.2;
		} else if (area < 1) {
			pesticidePerHa = 2.0;
		}
		const calculatedPesticide = (area * pesticidePerHa).toFixed(2);
		if (!pesticideQtyInput.value || parseFloat(pesticideQtyInput.value) == 0) {
			pesticideQtyInput.value = calculatedPesticide;
		}
	}
}

function calculateHarvestDate() {
	const plantingDate = document.getElementById('planting_date')?.value;
	const expectedDays = parseInt(document.getElementById('expected_days')?.value || 0);
	const harvestDateInput = document.getElementById('harvest_date');
	
	if (plantingDate && expectedDays > 0 && harvestDateInput) {
		const planting = new Date(plantingDate);
		planting.setDate(planting.getDate() + expectedDays);
		const harvestDate = planting.toISOString().split('T')[0];
		harvestDateInput.value = harvestDate;
	} else if (harvestDateInput && (!plantingDate || !expectedDays)) {
		harvestDateInput.value = '';
	}
	
	// Auto-update status based on planting date and harvest date
	updateStatusBasedOnDate();
	updateSummary();
}

function updateStatusBasedOnDate() {
	const plantingDate = document.getElementById('planting_date')?.value;
	const harvestDate = document.getElementById('harvest_date')?.value;
	const statusSelect = document.getElementById('status_select');
	const statusHelper = document.getElementById('status_helper');
	
	if (!plantingDate || !statusSelect) return;
	
	const planting = new Date(plantingDate);
	const today = new Date();
	today.setHours(0, 0, 0, 0);
	planting.setHours(0, 0, 0, 0);
	
	const daysDiff = Math.floor((today - planting) / (1000 * 60 * 60 * 24));
	const currentStatus = statusSelect.value;
	
	// Check harvest date first (highest priority)
	if (harvestDate) {
		const harvest = new Date(harvestDate);
		harvest.setHours(0, 0, 0, 0);
		if (harvest <= today) {
			// Harvest date has passed - should be harvested
			if (currentStatus !== 'harvested' && currentStatus !== 'failed') {
				statusSelect.value = 'harvested';
				if (statusHelper) {
					statusHelper.innerHTML = '<span class="text-success"><i class="bi bi-check-circle me-1"></i>Harvest date has passed. Status auto-updated to "Harvested".</span>';
				}
			}
			return;
		}
	}
	
	// Auto-update status based on planting date
	if (daysDiff < 0) {
		// Planting date is in the future - should be "planned"
		if (currentStatus === 'planned' || currentStatus === 'planted') {
			statusSelect.value = 'planned';
			if (statusHelper) {
				statusHelper.innerHTML = '<span class="text-info"><i class="bi bi-calendar-event me-1"></i>Planting date is in ' + Math.abs(daysDiff) + ' day(s). Status set to "Planned" (not yet planted).</span>';
			}
		}
	} else if (currentStatus === 'planned' || currentStatus === 'planted') {
		// Only auto-update if status is "planned" or "planted" (user hasn't manually changed to growing/harvested/failed)
		if (daysDiff === 0) {
			// Planting date is today
			statusSelect.value = 'planted';
			if (statusHelper) {
				statusHelper.innerHTML = '<span class="text-success"><i class="bi bi-check-circle me-1"></i>Planting date is today. Status updated to "Planted".</span>';
			}
		} else if (daysDiff > 0 && daysDiff <= 7) {
			// Planted 1-7 days ago
			statusSelect.value = 'planted';
			if (statusHelper) {
				statusHelper.innerHTML = '<span class="text-info"><i class="bi bi-calendar me-1"></i>Planted ' + daysDiff + ' day(s) ago. Consider changing to "Growing" if crop is established.</span>';
			}
		} else if (daysDiff > 7) {
			// Planted more than 7 days ago - suggest "growing"
			statusSelect.value = 'growing';
			if (statusHelper) {
				statusHelper.innerHTML = '<span class="text-warning"><i class="bi bi-arrow-up-circle me-1"></i>Planted ' + daysDiff + ' days ago. Status auto-updated to "Growing".</span>';
			}
		}
	} else if (currentStatus === 'growing') {
		// Show info for growing status
		if (statusHelper) {
			if (daysDiff >= 0) {
				statusHelper.innerHTML = '<span class="text-muted">Crop is growing. Planted ' + daysDiff + ' day(s) ago.</span>';
			} else {
				statusHelper.innerHTML = '<span class="text-muted">Status set to "Growing".</span>';
			}
		}
	} else {
		// User has manually set status (harvested/failed), just show info
		if (statusHelper) {
			if (daysDiff >= 0) {
				statusHelper.innerHTML = '<span class="text-muted">Planted ' + daysDiff + ' day(s) ago. Status manually set to "' + currentStatus.charAt(0).toUpperCase() + currentStatus.slice(1) + '".</span>';
			} else {
				statusHelper.innerHTML = '<span class="text-muted">Planting date is in the future. Status manually set to "' + currentStatus.charAt(0).toUpperCase() + currentStatus.slice(1) + '".</span>';
			}
		}
	}
}

function updateStatusHelper() {
	// When user manually changes status, update helper text
	const statusSelect = document.getElementById('status_select');
	const statusHelper = document.getElementById('status_helper');
	const plantingDate = document.getElementById('planting_date')?.value;
	
	if (!statusSelect || !statusHelper) return;
	
	const selectedStatus = statusSelect.value;
	const statusText = selectedStatus.charAt(0).toUpperCase() + selectedStatus.slice(1);
	
	if (plantingDate) {
		const planting = new Date(plantingDate);
		const today = new Date();
		today.setHours(0, 0, 0, 0);
		planting.setHours(0, 0, 0, 0);
		const daysDiff = Math.floor((today - planting) / (1000 * 60 * 60 * 24));
		
		if (daysDiff >= 0) {
			statusHelper.innerHTML = '<span class="text-muted">Status manually set to "' + statusText + '". Planted ' + daysDiff + ' day(s) ago.</span>';
		} else {
			statusHelper.innerHTML = '<span class="text-muted">Status manually set to "' + statusText + '".</span>';
		}
	} else {
		statusHelper.innerHTML = '<span class="text-muted">Status set to "' + statusText + '".</span>';
	}
}

function updateSummary() {
	const summaryCard = document.getElementById('summaryCard');
	const summaryContent = document.getElementById('summaryContent');
	
	if (!summaryCard || !summaryContent) return;
	
	const cropName = document.querySelector('input[name="crop_name"]')?.value || 'N/A';
	const area = parseFloat(document.getElementById('area_hectares')?.value || 0);
	const seedRate = parseFloat(document.getElementById('seed_rate')?.value || 0);
	const seedQty = parseFloat(document.getElementById('seed_qty_used')?.value || 0);
	const plantingDate = document.getElementById('planting_date')?.value || 'N/A';
	const harvestDate = document.getElementById('harvest_date')?.value || 'N/A';
	
	const seedInventory = document.getElementById('seed_inventory_id');
	const seedInventoryName = seedInventory?.selectedOptions[0]?.dataset?.name || 'None';
	const seedInventoryQty = seedInventory?.selectedOptions[0]?.dataset?.qty || 0;
	
	const fertInventory = document.getElementById('fertilizer_inventory_id');
	const fertInventoryName = fertInventory?.selectedOptions[0]?.dataset?.name || 'None';
	const fertQty = parseFloat(document.getElementById('fertilizer_qty_used')?.value || 0);
	
	const pestInventory = document.getElementById('pesticide_inventory_id');
	const pestInventoryName = pestInventory?.selectedOptions[0]?.dataset?.name || 'None';
	const pestQty = parseFloat(document.getElementById('pesticide_qty_used')?.value || 0);
	
	if (cropName !== 'N/A' && cropName.trim() !== '') {
		let html = '<div class="row">';
		html += '<div class="col-md-6"><strong>Crop:</strong> ' + cropName + '</div>';
		html += '<div class="col-md-6"><strong>Area:</strong> ' + area.toFixed(2) + ' ha</div>';
		html += '</div><hr>';
		
		html += '<div class="row">';
		html += '<div class="col-md-6"><strong>Planting Date:</strong> ' + plantingDate + '</div>';
		html += '<div class="col-md-6"><strong>Expected Harvest:</strong> ' + harvestDate + '</div>';
		html += '</div><hr>';
		
		html += '<h6 class="mt-2">Inventory Deductions:</h6>';
		html += '<ul class="list-unstyled">';
		
		if (seedInventoryName !== 'None' && seedQty > 0) {
			const available = parseFloat(seedInventoryQty);
			const status = seedQty <= available ? '<span class="text-success">✓ Available</span>' : '<span class="text-danger">✗ Insufficient</span>';
			html += '<li><strong>Seeds:</strong> ' + seedInventoryName + ' - ' + seedQty.toFixed(2) + ' kg ' + status + '</li>';
		}
		
		if (fertInventoryName !== 'None' && fertQty > 0) {
			html += '<li><strong>Fertilizer:</strong> ' + fertInventoryName + ' - ' + fertQty.toFixed(2) + ' kg</li>';
		}
		
		if (pestInventoryName !== 'None' && pestQty > 0) {
			html += '<li><strong>Pesticide:</strong> ' + pestInventoryName + ' - ' + pestQty.toFixed(2) + ' kg</li>';
		}
		
		if (seedInventoryName === 'None' && fertInventoryName === 'None' && pestInventoryName === 'None') {
			html += '<li class="text-muted">No inventory items linked</li>';
		}
		
		html += '</ul>';
		
		if (seedRate > 0 && area > 0) {
			html += '<div class="alert alert-info mt-2 mb-0">';
			html += '<small><strong>Seed Calculation:</strong> ' + area.toFixed(2) + ' ha × ' + seedRate.toFixed(2) + ' kg/ha = ' + (area * seedRate).toFixed(2) + ' kg</small>';
			html += '</div>';
		}
		
		summaryContent.innerHTML = html;
		summaryCard.style.display = 'block';
	} else {
		summaryCard.style.display = 'none';
	}
}

function showSummaryBeforeSubmit(event) {
	// Validate required fields
	const cropType = document.getElementById('crop_type').value;
	const cropName = document.querySelector('input[name="crop_name"]').value.trim();
	const area = parseFloat(document.getElementById('area_hectares').value);
	const seedRate = parseFloat(document.getElementById('seed_rate').value);
	const soilType = document.getElementById('soil_type').value;
	const season = document.getElementById('season').value;
	const status = document.querySelector('select[name="status"]').value;
	const plantingDate = document.getElementById('planting_date').value;
	
	if (!cropType || !cropName || area <= 0 || seedRate <= 0 || !soilType || !season || !status || !plantingDate) {
		event.preventDefault();
		alert('Please fill in all required fields (marked with *).');
		return false;
	}
	
	// Check inventory availability
	const seedInventory = document.getElementById('seed_inventory_id');
	const seedQty = parseFloat(document.getElementById('seed_qty_used').value || 0);
	
	if (seedInventory.value && seedQty > 0) {
		const available = parseFloat(seedInventory.selectedOptions[0].dataset.qty || 0);
		if (seedQty > available) {
			event.preventDefault();
			alert('Insufficient seed inventory! Available: ' + available + ', Required: ' + seedQty.toFixed(2));
			return false;
		}
	}
	
	return true;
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
</style>
<?php include __DIR__ . '/includes/footer.php'; ?>

