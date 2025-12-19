<?php
/**
 * LIVESTOCK-SPECIFIC AUTOMATION FUNCTIONS
 * All functions related to livestock management, tracking, and automation
 */

// AUTO-GENERATE CALENDAR EVENTS FROM LIVESTOCK
function auto_generate_livestock_events($conn, $livestock_id = null) {
	$where = $livestock_id ? "WHERE l.id = $livestock_id" : "WHERE l.health_status != 'deceased'";
	
	// Generate vaccination reminders (if vaccination_date is set and upcoming)
	$q = mysqli_query($conn, "
		SELECT l.id, l.livestock_type, l.vaccination_date, l.birth_date, l.created_by
		FROM livestock l
		$where
		AND l.vaccination_date IS NOT NULL
		AND l.vaccination_date >= CURDATE()
		AND l.vaccination_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
	");
	
	if ($q && mysqli_num_rows($q) > 0) {
		while ($row = mysqli_fetch_assoc($q)) {
			$vacc_date = $row['vaccination_date'];
			$reminder_date = date('Y-m-d', strtotime($vacc_date . ' -3 days'));
			
			// Only create reminder if it's in the future
			if ($reminder_date >= date('Y-m-d')) {
				$check = mysqli_query($conn, "
					SELECT id FROM calendar_events 
					WHERE related_livestock_id = {$row['id']} 
					AND event_type = 'vaccination' 
					AND event_date = '$reminder_date'
				");
				
				if (!$check || mysqli_num_rows($check) === 0) {
					$title = "Vaccination Reminder: {$row['livestock_type']}";
					$desc = "Schedule vaccination for {$row['livestock_type']} on " . date('M d, Y', strtotime($vacc_date));
					mysqli_query($conn, "
						INSERT INTO calendar_events (title, description, event_date, event_type, related_livestock_id, reminder_days, created_by, created_at)
						VALUES ('$title', '$desc', '$reminder_date', 'vaccination', {$row['id']}, 3, {$row['created_by']}, NOW())
					");
				}
			}
		}
	}
	
	// Feeding events removed - feeding is normal/everyday activity, no need for calendar events
	
	// Generate breeding reminders (if breeding_date is set and upcoming)
	$q3 = mysqli_query($conn, "
		SELECT l.id, l.livestock_type, l.breeding_date, l.created_by
		FROM livestock l
		$where
		AND l.breeding_date IS NOT NULL
		AND l.breeding_date >= CURDATE()
	");
	
	if ($q3 && mysqli_num_rows($q3) > 0) {
		while ($row = mysqli_fetch_assoc($q3)) {
			$breeding_date = $row['breeding_date'];
			// Create reminder 7 days before breeding
			$reminder_date = date('Y-m-d', strtotime($breeding_date . ' -7 days'));
			
			// Only create reminder if it's in the future
			if ($reminder_date >= date('Y-m-d')) {
				$check = mysqli_query($conn, "
					SELECT id FROM calendar_events 
					WHERE related_livestock_id = {$row['id']} 
					AND event_type = 'breeding' 
					AND event_date = '$reminder_date'
				");
				
				if (!$check || mysqli_num_rows($check) === 0) {
					$title = "Breeding Reminder: {$row['livestock_type']}";
					$desc = "Breeding scheduled for {$row['livestock_type']} on " . date('M d, Y', strtotime($breeding_date));
					mysqli_query($conn, "
						INSERT INTO calendar_events (title, description, event_date, event_type, related_livestock_id, reminder_days, created_by, created_at)
						VALUES ('$title', '$desc', '$reminder_date', 'breeding', {$row['id']}, 7, {$row['created_by']}, NOW())
					");
				}
			}
			
			// Also create event for the actual breeding date
			$check_breeding = mysqli_query($conn, "
				SELECT id FROM calendar_events 
				WHERE related_livestock_id = {$row['id']} 
				AND event_type = 'breeding' 
				AND event_date = '$breeding_date'
			");
			
			if (!$check_breeding || mysqli_num_rows($check_breeding) === 0) {
				$title = "Breeding: {$row['livestock_type']}";
				$desc = "Breeding date for {$row['livestock_type']}";
				mysqli_query($conn, "
					INSERT INTO calendar_events (title, description, event_date, event_type, related_livestock_id, reminder_days, created_by, created_at)
					VALUES ('$title', '$desc', '$breeding_date', 'breeding', {$row['id']}, 0, {$row['created_by']}, NOW())
				");
			}
		}
	}
	
	// Generate slaughter/sale reminders (if slaughter_date is set and upcoming)
	$q4 = mysqli_query($conn, "
		SELECT l.id, l.livestock_type, l.slaughter_date, l.created_by
		FROM livestock l
		$where
		AND l.slaughter_date IS NOT NULL
		AND l.slaughter_date >= CURDATE()
	");
	
	if ($q4 && mysqli_num_rows($q4) > 0) {
		while ($row = mysqli_fetch_assoc($q4)) {
			$slaughter_date = $row['slaughter_date'];
			// Create reminder 14 days before slaughter
			$reminder_date = date('Y-m-d', strtotime($slaughter_date . ' -14 days'));
			
			// Only create reminder if it's in the future
			if ($reminder_date >= date('Y-m-d')) {
				$check = mysqli_query($conn, "
					SELECT id FROM calendar_events 
					WHERE related_livestock_id = {$row['id']} 
					AND event_type = 'sale' 
					AND event_date = '$reminder_date'
				");
				
				if (!$check || mysqli_num_rows($check) === 0) {
					$title = "Slaughter/Sale Reminder: {$row['livestock_type']}";
					$desc = "Slaughter/sale scheduled for {$row['livestock_type']} on " . date('M d, Y', strtotime($slaughter_date));
					mysqli_query($conn, "
						INSERT INTO calendar_events (title, description, event_date, event_type, related_livestock_id, reminder_days, created_by, created_at)
						VALUES ('$title', '$desc', '$reminder_date', 'sale', {$row['id']}, 14, {$row['created_by']}, NOW())
					");
				}
			}
			
			// Also create event for the actual slaughter date
			$check_slaughter = mysqli_query($conn, "
				SELECT id FROM calendar_events 
				WHERE related_livestock_id = {$row['id']} 
				AND event_type = 'sale' 
				AND event_date = '$slaughter_date'
			");
			
			if (!$check_slaughter || mysqli_num_rows($check_slaughter) === 0) {
				$title = "Slaughter/Sale: {$row['livestock_type']}";
				$desc = "Slaughter/sale date for {$row['livestock_type']}";
				mysqli_query($conn, "
					INSERT INTO calendar_events (title, description, event_date, event_type, related_livestock_id, reminder_days, created_by, created_at)
					VALUES ('$title', '$desc', '$slaughter_date', 'sale', {$row['id']}, 0, {$row['created_by']}, NOW())
				");
			}
		}
	}
	
	// Generate health check reminder (30 days after creation for new livestock)
	if ($livestock_id) {
		$livestock_info = mysqli_fetch_assoc(mysqli_query($conn, "
			SELECT l.id, l.livestock_type, l.created_by, l.created_at, l.health_status
			FROM livestock l
			WHERE l.id = $livestock_id
		"));
		
		if ($livestock_info && $livestock_info['health_status'] === 'healthy') {
			$created_date = $livestock_info['created_at'];
			$health_check_date = date('Y-m-d', strtotime($created_date . ' +30 days'));
			
			// Only create if health check is in the future
			if ($health_check_date >= date('Y-m-d')) {
				$check_health = mysqli_query($conn, "
					SELECT id FROM calendar_events 
					WHERE related_livestock_id = $livestock_id 
					AND event_type = 'health_check' 
					AND event_date = '$health_check_date'
				");
				
				if (!$check_health || mysqli_num_rows($check_health) === 0) {
					$title = "Health Check: {$livestock_info['livestock_type']}";
					$desc = "Schedule health check for {$livestock_info['livestock_type']}";
					mysqli_query($conn, "
						INSERT INTO calendar_events (title, description, event_date, event_type, related_livestock_id, reminder_days, created_by, created_at)
						VALUES ('$title', '$desc', '$health_check_date', 'health_check', $livestock_id, 0, {$livestock_info['created_by']}, NOW())
					");
				}
			}
		}
	}
}

// LIVESTOCK WEIGHT PROGRESS - Track weight over time
function record_livestock_weight($conn, $livestock_id, $weight_kg, $user_id) {
	// Update current weight
	mysqli_query($conn, "UPDATE livestock SET weight_kg = $weight_kg, updated_at = NOW() WHERE id = $livestock_id");
	
	// Create a calendar event for next weight check (30 days)
	$next_check = date('Y-m-d', strtotime('+30 days'));
	$livestock = mysqli_fetch_assoc(mysqli_query($conn, "SELECT livestock_type FROM livestock WHERE id = $livestock_id"));
	if ($livestock) {
		$title = "Weight Check: {$livestock['livestock_type']}";
		$desc = "Schedule weight measurement for {$livestock['livestock_type']}";
		mysqli_query($conn, "
			INSERT INTO calendar_events (title, description, event_date, event_type, related_livestock_id, reminder_days, created_by, created_at)
			VALUES ('$title', '$desc', '$next_check', 'maintenance', $livestock_id, 0, $user_id, NOW())
		");
	}
}

// AUTO-DEDUCT INVENTORY for feeds when livestock is added/updated
function auto_deduct_feed($conn, $feed_type, $livestock_quantity, $user_id, $livestock_id = null) {
	if (!empty($feed_type)) {
		$today = date('Y-m-d');
		$feed_items = mysqli_query($conn, "
			SELECT id, item_name, quantity 
			FROM inventory 
			WHERE (item_name LIKE '%" . mysqli_real_escape_string($conn, $feed_type) . "%' 
			OR category LIKE '%feed%' OR category LIKE '%Feeds%')
			AND quantity > 0
			AND created_by = $user_id
			LIMIT 1
		");
		if ($feed_items && mysqli_num_rows($feed_items) > 0) {
			$feed = mysqli_fetch_assoc($feed_items);
			// Deduct based on livestock quantity (estimate: 1 unit per animal)
			$deduct_qty = min($livestock_quantity, intval($feed['quantity']));
			$new_qty = max(0, intval($feed['quantity']) - $deduct_qty);
			mysqli_query($conn, "UPDATE inventory SET quantity = $new_qty, updated_at = NOW() WHERE id = {$feed['id']}");
			
			// Track usage
			if ($livestock_id && $deduct_qty > 0) {
				mysqli_query($conn, "
					INSERT INTO inventory_usage (inventory_id, quantity_used, usage_type, related_livestock_id, usage_date, usage_notes, created_by, created_at)
					VALUES ({$feed['id']}, $deduct_qty, 'livestock', $livestock_id, '$today', 'Feed: " . mysqli_real_escape_string($conn, $feed_type) . "', $user_id, NOW())
				");
			}
		}
	}
}

/**
 * Create custom auto feed schedule events for a livestock record.
 */
function create_auto_feed_schedule($conn, $livestock_id, $frequency_days = 2, $duration_weeks = 4, $start_date = null, $user_id = null) {
	$livestock_id = intval($livestock_id);
	if ($livestock_id <= 0) { return 0; }
	
	$frequency_days = max(1, intval($frequency_days));
	$duration_weeks = max(1, intval($duration_weeks));
	$max_days = min(180, $duration_weeks * 7); // cap at ~6 months
	
	$start_ts = $start_date ? strtotime($start_date) : time();
	if (!$start_ts) { $start_ts = time(); }
	$start_date = date('Y-m-d', $start_ts);
	
	$livestock = mysqli_fetch_assoc(mysqli_query($conn, "
		SELECT livestock_type, created_by, feed_inventory_id, feed_qty_used 
		FROM livestock 
		WHERE id = $livestock_id
		LIMIT 1
	"));
	if (!$livestock) { return 0; }
	
	// Remove previous auto-feed schedule events (feeding events should not be in calendar)
	mysqli_query($conn, "
		DELETE FROM calendar_events 
		WHERE related_livestock_id = $livestock_id 
		AND event_type = 'feeding'
	");
	
	// Remove previous scheduled deductions for this livestock (if feed inventory exists)
	$feed_inventory_id = intval($livestock['feed_inventory_id'] ?? 0);
	if ($feed_inventory_id > 0) {
		mysqli_query($conn, "
			DELETE FROM inventory_schedules 
			WHERE inventory_id = $feed_inventory_id
			AND usage_notes LIKE '%Livestock #$livestock_id%'
		");
	}
	
	$creator = intval($user_id ?: $livestock['created_by']);
	$schedules_created = 0;
	
	// Create inventory scheduled deduction if feed inventory is linked
	$feed_qty_used = floatval($livestock['feed_qty_used'] ?? 0);
	
	if ($feed_inventory_id > 0 && $feed_qty_used > 0) {
		// Calculate end date from duration
		$end_date_ts = strtotime("+$duration_weeks weeks", $start_ts);
		$end_date = $end_date_ts ? date('Y-m-d', $end_date_ts) : null;
		$end_date_sql = $end_date ? "'$end_date'" : 'NULL';
		
		// Create scheduled deduction (daily)
		$usage_notes = "Daily feeding for {$livestock['livestock_type']} (Livestock #$livestock_id)";
		$sql = "INSERT INTO inventory_schedules (inventory_id, deduct_quantity, schedule_type, start_date, end_date, usage_notes, created_by, created_at) 
				VALUES ($feed_inventory_id, $feed_qty_used, 'daily', '$start_date', $end_date_sql, '" . mysqli_real_escape_string($conn, $usage_notes) . "', $creator, NOW())";
		
		if (mysqli_query($conn, $sql)) {
			$schedules_created = 1;
			if (function_exists('create_notification')) {
				$message = "Auto feed schedule created: $feed_qty_used will be deducted daily for {$livestock['livestock_type']}.";
				create_notification($conn, $creator, $message);
			}
		}
	}
	
	return $schedules_created;
}

// LINK LIVESTOCK INVENTORY - Connect inventory items to livestock
function link_livestock_inventory($conn, $livestock_id, $user_id, $data = []) {
	$livestock_id = intval($livestock_id);
	if ($livestock_id <= 0) { return; }
	$name_row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT livestock_type FROM livestock WHERE id = $livestock_id"));
	$label = $name_row ? $name_row['livestock_type'] : "Livestock #$livestock_id";
	$inventory_id = intval($data['feed_inventory_id'] ?? 0);
	$qty = floatval($data['feed_qty_used'] ?? 0);
	if ($inventory_id > 0 && $qty > 0) {
		link_inventory_usage($conn, $inventory_id, $qty, 'livestock', $livestock_id, $user_id, "Feed for $label");
	}
}

// CALCULATE LIVESTOCK AGE from birth date
function calculate_livestock_age($birth_date) {
	if (empty($birth_date)) return null;
	
	$birth = new DateTime($birth_date);
	$today = new DateTime();
	$diff = $today->diff($birth);
	return $diff->days;
}

// GET LIVESTOCK GROWTH RATE - Calculate weight gain over time
function get_livestock_growth_rate($conn, $livestock_id) {
	// This would require a weight_history table or similar
	// For now, return basic info
	$livestock = mysqli_fetch_assoc(mysqli_query($conn, "
		SELECT weight_kg, birth_date, age_days 
		FROM livestock 
		WHERE id = $livestock_id
	"));
	
	if (!$livestock || !$livestock['weight_kg'] || !$livestock['birth_date']) {
		return null;
	}
	
	$age_days = $livestock['age_days'] ?? calculate_livestock_age($livestock['birth_date']);
	$weight = floatval($livestock['weight_kg']);
	
	if ($age_days > 0) {
		$daily_gain = $weight / $age_days;
		$weekly_gain = $daily_gain * 7;
		return [
			'current_weight' => $weight,
			'age_days' => $age_days,
			'daily_gain_avg' => round($daily_gain, 3),
			'weekly_gain_avg' => round($weekly_gain, 3)
		];
	}
	
	return null;
}

// CHECK MARKET READINESS - Determine if livestock is ready for sale
function check_market_readiness($conn, $livestock_id) {
	$livestock = mysqli_fetch_assoc(mysqli_query($conn, "
		SELECT livestock_type, weight_kg, age_days, birth_date 
		FROM livestock 
		WHERE id = $livestock_id
	"));
	
	if (!$livestock) return null;
	
	$type = strtolower($livestock['livestock_type']);
	$weight = floatval($livestock['weight_kg'] ?? 0);
	$age_days = intval($livestock['age_days'] ?? 0);
	
	// Market readiness standards (kg and days)
	$standards = [
		'chicken' => ['min_weight' => 1.5, 'max_weight' => 2.5, 'min_age' => 35, 'max_age' => 60],
		'pig' => ['min_weight' => 60, 'max_weight' => 100, 'min_age' => 150, 'max_age' => 240],
		'cow' => ['min_weight' => 300, 'max_weight' => 500, 'min_age' => 365, 'max_age' => 730],
		'goat' => ['min_weight' => 20, 'max_weight' => 40, 'min_age' => 180, 'max_age' => 365],
		'duck' => ['min_weight' => 1.0, 'max_weight' => 2.0, 'min_age' => 40, 'max_age' => 70]
	];
	
	$ready = false;
	$reasons = [];
	
	foreach ($standards as $key => $std) {
		if (strpos($type, $key) !== false) {
			if ($weight >= $std['min_weight'] && $weight <= $std['max_weight'] && 
				$age_days >= $std['min_age'] && $age_days <= $std['max_age']) {
				$ready = true;
			} else {
				if ($weight < $std['min_weight']) {
					$reasons[] = "Needs " . ($std['min_weight'] - $weight) . " kg more weight";
				}
				if ($weight > $std['max_weight']) {
					$reasons[] = "Overweight by " . ($weight - $std['max_weight']) . " kg";
				}
				if ($age_days < $std['min_age']) {
					$reasons[] = "Needs " . ($std['min_age'] - $age_days) . " more days";
				}
			}
			break;
		}
	}
	
	return [
		'ready' => $ready,
		'weight' => $weight,
		'age_days' => $age_days,
		'reasons' => $reasons
	];
}

// CALCULATE BREEDING CYCLE - Get next breeding date
function calculate_next_breeding_date($last_breeding_date, $livestock_type) {
	if (empty($last_breeding_date)) return null;
	
	$type = strtolower($livestock_type);
	$gestation_periods = [
		'pig' => 114,
		'cow' => 280,
		'goat' => 150,
		'sheep' => 150,
		'chicken' => 21,
		'duck' => 28
	];
	
	$days = 0;
	foreach ($gestation_periods as $key => $period) {
		if (strpos($type, $key) !== false) {
			$days = $period;
			break;
		}
	}
	
	if ($days > 0) {
		$last = new DateTime($last_breeding_date);
		$next = clone $last;
		$next->modify("+$days days");
		return $next->format('Y-m-d');
	}
	
	return null;
}

// ESTIMATE FEED CONSUMPTION - Suggest feed amount based on livestock
function estimate_feed_consumption($livestock_type, $quantity, $age_days = null) {
	$type = strtolower($livestock_type);
	
	// Daily feed consumption per animal (in kg)
	$feed_rates = [
		'chicken' => ['daily' => 0.1, 'weekly' => 0.7, 'monthly' => 3.0],
		'pig' => ['daily' => 2.0, 'weekly' => 14.0, 'monthly' => 60.0],
		'cow' => ['daily' => 8.0, 'weekly' => 56.0, 'monthly' => 240.0],
		'goat' => ['daily' => 1.5, 'weekly' => 10.5, 'monthly' => 45.0],
		'duck' => ['daily' => 0.15, 'weekly' => 1.05, 'monthly' => 4.5]
	];
	
	foreach ($feed_rates as $key => $rates) {
		if (strpos($type, $key) !== false) {
			return [
				'daily' => round($rates['daily'] * $quantity, 2),
				'weekly' => round($rates['weekly'] * $quantity, 2),
				'monthly' => round($rates['monthly'] * $quantity, 2)
			];
		}
	}
	
	// Default estimate
	return [
		'daily' => round(1.0 * $quantity, 2),
		'weekly' => round(7.0 * $quantity, 2),
		'monthly' => round(30.0 * $quantity, 2)
	];
}

