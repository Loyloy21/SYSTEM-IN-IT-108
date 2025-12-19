<?php
/**
 * CROP-SPECIFIC AUTOMATION FUNCTIONS
 * All functions related to crop management, tracking, and automation
 */

// AUTO-GENERATE CALENDAR EVENTS FROM CROPS
function auto_generate_crop_events($conn, $crop_id = null) {
	$where = $crop_id ? "WHERE c.id = $crop_id" : "WHERE c.harvest_date IS NULL OR c.harvest_date > CURDATE()";
	
	// Generate planting reminder (7 days before planting)
	$q = mysqli_query($conn, "
		SELECT c.id, c.crop_name, c.planting_date, c.harvest_date, c.status, c.created_by
		FROM crops c
		$where
		AND c.planting_date >= CURDATE()
		AND c.planting_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
	");
	
	if ($q && mysqli_num_rows($q) > 0) {
		while ($row = mysqli_fetch_assoc($q)) {
			$planting_date = $row['planting_date'];
			$reminder_date = date('Y-m-d', strtotime($planting_date . ' -7 days'));
			
			// Check if event already exists
			$check = mysqli_query($conn, "
				SELECT id FROM calendar_events 
				WHERE related_crop_id = {$row['id']} 
				AND event_type = 'planting' 
				AND event_date = '$reminder_date'
			");
			
			if (!$check || mysqli_num_rows($check) === 0) {
				$title = "Planting Reminder: {$row['crop_name']}";
				$desc = "Prepare for planting {$row['crop_name']} on " . date('M d, Y', strtotime($planting_date));
				mysqli_query($conn, "
					INSERT INTO calendar_events (title, description, event_date, event_type, related_crop_id, reminder_days, created_by, created_at)
					VALUES ('$title', '$desc', '$reminder_date', 'planting', {$row['id']}, 7, {$row['created_by']}, NOW())
				");
			}
			
			// Generate harvest reminder (if harvest date is set)
			if ($row['harvest_date']) {
				$harvest_date = $row['harvest_date'];
				$harvest_reminder = date('Y-m-d', strtotime($harvest_date . ' -14 days'));
				
				$check2 = mysqli_query($conn, "
					SELECT id FROM calendar_events 
					WHERE related_crop_id = {$row['id']} 
					AND event_type = 'harvest' 
					AND event_date = '$harvest_reminder'
				");
				
				if (!$check2 || mysqli_num_rows($check2) === 0) {
					$title2 = "Harvest Reminder: {$row['crop_name']}";
					$desc2 = "Prepare for harvest of {$row['crop_name']} on " . date('M d, Y', strtotime($harvest_date));
					mysqli_query($conn, "
						INSERT INTO calendar_events (title, description, event_date, event_type, related_crop_id, reminder_days, created_by, created_at)
						VALUES ('$title2', '$desc2', '$harvest_reminder', 'harvest', {$row['id']}, 14, {$row['created_by']}, NOW())
					");
				}
			}
		}
	}
	
	// AUTO-CREATE HARVEST DATE CALENDAR EVENT for crops with harvest_date set
	if ($crop_id) {
		$crop_query = mysqli_query($conn, "
			SELECT c.id, c.crop_name, c.harvest_date, c.status, c.created_by
			FROM crops c
			WHERE c.id = $crop_id
			AND c.harvest_date IS NOT NULL
			AND c.harvest_date != ''
			AND c.status NOT IN ('harvested', 'failed')
		");
		
		if ($crop_query && mysqli_num_rows($crop_query) > 0) {
			$crop = mysqli_fetch_assoc($crop_query);
			$harvest_date = trim($crop['harvest_date']);
			
			if (!empty($harvest_date)) {
				if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $harvest_date)) {
					$formatted_harvest_date = $harvest_date;
				} else {
					$timestamp = strtotime($harvest_date);
					$formatted_harvest_date = $timestamp !== false ? date('Y-m-d', $timestamp) : null;
				}
				
				if ($formatted_harvest_date) {
					$escaped_harvest_date = mysqli_real_escape_string($conn, $formatted_harvest_date);
					
					$check_harvest = mysqli_query($conn, "
						SELECT id FROM calendar_events 
						WHERE related_crop_id = {$crop['id']} 
						AND event_type = 'harvest' 
						AND event_date = '$escaped_harvest_date'
						AND reminder_days = 0
					");
					
					if (!$check_harvest || mysqli_num_rows($check_harvest) === 0) {
						$harvest_title = "Harvest: {$crop['crop_name']}";
						$harvest_desc = "Harvest date for {$crop['crop_name']}";
						$escaped_title = mysqli_real_escape_string($conn, $harvest_title);
						$escaped_desc = mysqli_real_escape_string($conn, $harvest_desc);
						
						mysqli_query($conn, "
							INSERT INTO calendar_events (title, description, event_date, event_type, related_crop_id, reminder_days, created_by, created_at)
							VALUES ('$escaped_title', '$escaped_desc', '$escaped_harvest_date', 'harvest', {$crop['id']}, 0, {$crop['created_by']}, NOW())
						");
					}
				}
			}
		}
	}
}

// CROP GROWTH TRACKER - Calculate growth stage
function get_crop_growth_stage($planting_date, $harvest_date = null) {
	if (!$planting_date) return 'unknown';
	
	$planting = new DateTime($planting_date);
	$today = new DateTime();
	$days_since_planting = $today->diff($planting)->days;
	
	if ($harvest_date) {
		$harvest = new DateTime($harvest_date);
		$total_days = $planting->diff($harvest)->days;
		$progress = ($total_days > 0) ? ($days_since_planting / $total_days) * 100 : 0;
		
		if ($progress >= 100) return ['stage' => 'harvested', 'progress' => 100, 'days' => $days_since_planting];
		if ($progress >= 80) return ['stage' => 'mature', 'progress' => $progress, 'days' => $days_since_planting];
		if ($progress >= 50) return ['stage' => 'flowering', 'progress' => $progress, 'days' => $days_since_planting];
		if ($progress >= 25) return ['stage' => 'vegetative', 'progress' => $progress, 'days' => $days_since_planting];
		return ['stage' => 'seedling', 'progress' => $progress, 'days' => $days_since_planting];
	}
	
	// Estimate based on days
	if ($days_since_planting >= 90) return ['stage' => 'mature', 'progress' => 0, 'days' => $days_since_planting];
	if ($days_since_planting >= 60) return ['stage' => 'flowering', 'progress' => 0, 'days' => $days_since_planting];
	if ($days_since_planting >= 30) return ['stage' => 'vegetative', 'progress' => 0, 'days' => $days_since_planting];
	return ['stage' => 'seedling', 'progress' => 0, 'days' => $days_since_planting];
}

// AUTO-DEDUCT INVENTORY when crop is added (with usage tracking)
function auto_deduct_inventory($conn, $crop_name, $fertilizer_used, $pesticide_used, $user_id, $crop_id = null) {
	$today = date('Y-m-d');
	
	// Auto-deduct fertilizer
	if (!empty($fertilizer_used) && $fertilizer_used > 0) {
		$fert_items = mysqli_query($conn, "
			SELECT id, item_name, quantity 
			FROM inventory 
			WHERE (item_name LIKE '%fertilizer%' OR category LIKE '%fertilizer%')
			AND quantity > 0
			AND created_by = $user_id
			LIMIT 1
		");
		if ($fert_items && mysqli_num_rows($fert_items) > 0) {
			$fert = mysqli_fetch_assoc($fert_items);
			$deduct_qty = min($fertilizer_used, floatval($fert['quantity']));
			$new_qty = max(0, floatval($fert['quantity']) - $deduct_qty);
			mysqli_query($conn, "UPDATE inventory SET quantity = $new_qty, updated_at = NOW() WHERE id = {$fert['id']}");
			
			if ($crop_id && $deduct_qty > 0) {
				mysqli_query($conn, "
					INSERT INTO inventory_usage (inventory_id, quantity_used, usage_type, related_crop_id, usage_date, usage_notes, created_by, created_at)
					VALUES ({$fert['id']}, $deduct_qty, 'crop', $crop_id, '$today', 'Fertilizer for " . mysqli_real_escape_string($conn, $crop_name) . "', $user_id, NOW())
				");
			}
		}
	}
	
	// Auto-deduct pesticide
	if (!empty($pesticide_used) && $pesticide_used > 0) {
		$pest_items = mysqli_query($conn, "
			SELECT id, item_name, quantity 
			FROM inventory 
			WHERE (item_name LIKE '%pesticide%' OR category LIKE '%pesticide%')
			AND quantity > 0
			AND created_by = $user_id
			LIMIT 1
		");
		if ($pest_items && mysqli_num_rows($pest_items) > 0) {
			$pest = mysqli_fetch_assoc($pest_items);
			$deduct_qty = min($pesticide_used, floatval($pest['quantity']));
			$new_qty = max(0, floatval($pest['quantity']) - $deduct_qty);
			mysqli_query($conn, "UPDATE inventory SET quantity = $new_qty, updated_at = NOW() WHERE id = {$pest['id']}");
			
			if ($crop_id && $deduct_qty > 0) {
				mysqli_query($conn, "
					INSERT INTO inventory_usage (inventory_id, quantity_used, usage_type, related_crop_id, usage_date, usage_notes, created_by, created_at)
					VALUES ({$pest['id']}, $deduct_qty, 'crop', $crop_id, '$today', 'Pesticide for " . mysqli_real_escape_string($conn, $crop_name) . "', $user_id, NOW())
				");
			}
		}
	}
}

// LINK CROP INVENTORY - Connect inventory items to crop
function link_crop_inventory($conn, $crop_id, $user_id, $data = []) {
	$crop_id = intval($crop_id);
	if ($crop_id <= 0) { return; }
	$name_row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT crop_name FROM crops WHERE id = $crop_id"));
	$label = $name_row ? $name_row['crop_name'] : "Crop #$crop_id";
	$items = [
		['id' => intval($data['seed_inventory_id'] ?? 0), 'qty' => floatval($data['seed_qty_used'] ?? 0), 'note' => "Seeds for $label"],
		['id' => intval($data['fertilizer_inventory_id'] ?? 0), 'qty' => floatval($data['fertilizer_qty_used'] ?? 0), 'note' => "Fertilizer for $label"],
		['id' => intval($data['pesticide_inventory_id'] ?? 0), 'qty' => floatval($data['pesticide_qty_used'] ?? 0), 'note' => "Pesticide for $label"]
	];
	foreach ($items as $item) {
		if ($item['id'] > 0 && $item['qty'] > 0) {
			link_inventory_usage($conn, $item['id'], $item['qty'], 'crop', $crop_id, $user_id, $item['note']);
		}
	}
}

// UPDATE CROP STATUS FROM SALES - Mark as sold if fully sold
function updateCropStatusFromSales($conn, $crop_id, $user_id = null) {
	$crop_id = intval($crop_id);
	if ($crop_id <= 0) return false;
	
	$crop_info = mysqli_query($conn, "SELECT crop_name, yield_kg, status FROM crops WHERE id = $crop_id LIMIT 1");
	if (!$crop_info || !($crop_row = mysqli_fetch_assoc($crop_info))) {
		return false;
	}
	
	$crop_name_display = htmlspecialchars($crop_row['crop_name'] ?? 'Crop');
	$crop_yield = floatval($crop_row['yield_kg'] ?? 0);
	$crop_status = $crop_row['status'] ?? '';
	
	$total_sold_qty = mysqli_query($conn, "SELECT SUM(quantity) AS total FROM sales WHERE crop_id = $crop_id");
	$sold_total = 0;
	if ($total_sold_qty && ($sold_row = mysqli_fetch_assoc($total_sold_qty))) {
		$sold_total = floatval($sold_row['total'] ?? 0);
	}
	
	if ($crop_yield > 0) {
		if ($sold_total >= $crop_yield) {
			if ($crop_status !== 'sold' && $crop_status !== 'failed') {
				mysqli_query($conn, "UPDATE crops SET status = 'sold', updated_at = NOW() WHERE id = $crop_id");
				if ($user_id) {
					create_notification($conn, $user_id, "✅ Crop '$crop_name_display' has been fully sold!");
				}
				return true;
			}
		} else {
			if ($crop_status === 'sold' && $sold_total < $crop_yield) {
				mysqli_query($conn, "UPDATE crops SET status = 'harvested', updated_at = NOW() WHERE id = $crop_id");
				return true;
			}
		}
	}
	return false;
}

// SYNC EXISTING CROP HARVEST EVENTS
function sync_existing_crop_harvest_events($conn) {
	$crops = mysqli_query($conn, "
		SELECT c.id, c.crop_name, c.harvest_date, c.status, c.created_by
		FROM crops c
		WHERE c.harvest_date IS NOT NULL
		AND c.harvest_date != ''
		AND c.status NOT IN ('harvested', 'failed')
	");
	
	if ($crops && mysqli_num_rows($crops) > 0) {
		while ($crop = mysqli_fetch_assoc($crops)) {
			$harvest_date = trim($crop['harvest_date']);
			
			if (!empty($harvest_date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $harvest_date)) {
				$escaped_harvest_date = mysqli_real_escape_string($conn, $harvest_date);
				
				$check_harvest = mysqli_query($conn, "
					SELECT id FROM calendar_events 
					WHERE related_crop_id = {$crop['id']} 
					AND event_type = 'harvest' 
					AND event_date = '$escaped_harvest_date'
					AND reminder_days = 0
				");
				
				if (!$check_harvest || mysqli_num_rows($check_harvest) === 0) {
					$harvest_title = "Harvest: {$crop['crop_name']}";
					$harvest_desc = "Harvest date for {$crop['crop_name']}";
					$escaped_title = mysqli_real_escape_string($conn, $harvest_title);
					$escaped_desc = mysqli_real_escape_string($conn, $harvest_desc);
					
					mysqli_query($conn, "
						INSERT INTO calendar_events (title, description, event_date, event_type, related_crop_id, reminder_days, created_by, created_at)
						VALUES ('$escaped_title', '$escaped_desc', '$escaped_harvest_date', 'harvest', {$crop['id']}, 0, {$crop['created_by']}, NOW())
					");
				}
			}
		}
	}
}

