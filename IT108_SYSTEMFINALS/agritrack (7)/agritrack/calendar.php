<?php
// Start session and get database connection BEFORE processing actions
if (session_status() === PHP_SESSION_NONE) {
	session_start();
}
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
	header('Location: index.php');
	exit;
}

$user_id = intval($_SESSION['user_id']);
$user_role = $_SESSION['user_role'] ?? 'user';
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$view_month = $_GET['month'] ?? date('Y-m');
$view_type = $_GET['view'] ?? 'table'; // table, calendar
$view_date = DateTime::createFromFormat('Y-m', $view_month);
if (!$view_date) $view_date = new DateTime();
$current_month = $view_date->format('Y-m');

// Normalize legacy event types (health check and slaughter/sale) for display & color
// Fix Health Check events - update any event with "health" in title to 'health_check' type, regardless of current type
mysqli_query($conn, "UPDATE calendar_events SET event_type = 'health_check' WHERE LOWER(title) LIKE '%health%' AND (event_type IS NULL OR event_type = '' OR LOWER(event_type) != 'health_check')");
// Fix Slaughter/Sale events
mysqli_query($conn, "UPDATE calendar_events SET event_type = 'sale' WHERE (LOWER(title) LIKE '%slaughter%' OR LOWER(title) LIKE '%sale%') AND (event_type IS NULL OR event_type = '' OR (LOWER(event_type) != 'sale' AND LOWER(event_type) NOT LIKE '%slaughter%'))");

// Auto-complete events whose dates already passed
$today_auto = date('Y-m-d');
if ($user_role === 'admin') {
	mysqli_query($conn, "UPDATE calendar_events SET is_completed = 1 WHERE is_completed = 0 AND event_date < '$today_auto'");
} else {
	mysqli_query($conn, "UPDATE calendar_events SET is_completed = 1 WHERE is_completed = 0 AND event_date < '$today_auto' AND created_by = $user_id");
}

// Process actions BEFORE including header.php to avoid "headers already sent" error
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$title = mysqli_real_escape_string($conn, trim($_POST['title'] ?? ''));
	$description = mysqli_real_escape_string($conn, trim($_POST['description'] ?? ''));
	$event_date = mysqli_real_escape_string($conn, $_POST['event_date'] ?? date('Y-m-d'));
	$event_time = !empty($_POST['event_time']) ? mysqli_real_escape_string($conn, $_POST['event_time']) : null;
	$event_type = mysqli_real_escape_string($conn, $_POST['event_type'] ?? 'other');
	$related_crop_id = !empty($_POST['related_crop_id']) ? intval($_POST['related_crop_id']) : null;
	$related_livestock_id = !empty($_POST['related_livestock_id']) ? intval($_POST['related_livestock_id']) : null;
	$related_inventory_id = !empty($_POST['related_inventory_id']) ? intval($_POST['related_inventory_id']) : null;
	$related_sale_id = !empty($_POST['related_sale_id']) ? intval($_POST['related_sale_id']) : null;
	$related_expense_id = !empty($_POST['related_expense_id']) ? intval($_POST['related_expense_id']) : null;
	$reminder_days = intval($_POST['reminder_days'] ?? 0);
	
	if ($title !== '' && $event_date !== '') {
		$stmt = mysqli_prepare($conn, "INSERT INTO calendar_events (title, description, event_date, event_time, event_type, related_crop_id, related_livestock_id, inventory_id, sale_id, expense_id, reminder_days, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
		if ($stmt) {
			mysqli_stmt_bind_param($stmt, 'sssssiiiiiii', $title, $description, $event_date, $event_time, $event_type, $related_crop_id, $related_livestock_id, $related_inventory_id, $related_sale_id, $related_expense_id, $reminder_days, $user_id);
			mysqli_stmt_execute($stmt);
			mysqli_stmt_close($stmt);
			log_audit($conn, $user_id, 'CREATE', 'calendar_events', mysqli_insert_id($conn), "Created event: $title");
		}
	}
	header('Location: calendar.php?month=' . $current_month);
	exit;
}

if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$id = intval($_POST['id'] ?? 0);
	$title = mysqli_real_escape_string($conn, trim($_POST['title'] ?? ''));
	$description = mysqli_real_escape_string($conn, trim($_POST['description'] ?? ''));
	$event_date = mysqli_real_escape_string($conn, $_POST['event_date'] ?? '');
	$event_time = !empty($_POST['event_time']) ? mysqli_real_escape_string($conn, $_POST['event_time']) : null;
	$event_type = mysqli_real_escape_string($conn, $_POST['event_type'] ?? 'other');
	$related_crop_id = !empty($_POST['related_crop_id']) ? intval($_POST['related_crop_id']) : null;
	$related_livestock_id = !empty($_POST['related_livestock_id']) ? intval($_POST['related_livestock_id']) : null;
	$related_inventory_id = !empty($_POST['related_inventory_id']) ? intval($_POST['related_inventory_id']) : null;
	$related_sale_id = !empty($_POST['related_sale_id']) ? intval($_POST['related_sale_id']) : null;
	$related_expense_id = !empty($_POST['related_expense_id']) ? intval($_POST['related_expense_id']) : null;
	$reminder_days = intval($_POST['reminder_days'] ?? 0);
	$is_completed = isset($_POST['is_completed']) ? 1 : 0;
	
	if ($id > 0 && $title !== '') {
		$check = mysqli_query($conn, "SELECT created_by FROM calendar_events WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				$stmt = mysqli_prepare($conn, "UPDATE calendar_events SET title=?, description=?, event_date=?, event_time=?, event_type=?, related_crop_id=?, related_livestock_id=?, inventory_id=?, sale_id=?, expense_id=?, reminder_days=?, is_completed=? WHERE id=?");
				mysqli_stmt_bind_param($stmt, 'sssssiiiiiiii', $title, $description, $event_date, $event_time, $event_type, $related_crop_id, $related_livestock_id, $related_inventory_id, $related_sale_id, $related_expense_id, $reminder_days, $is_completed, $id);
				mysqli_stmt_execute($stmt);
				mysqli_stmt_close($stmt);
				log_audit($conn, $user_id, 'UPDATE', 'calendar_events', $id, "Updated event: $title");
			}
		}
	}
	header('Location: calendar.php?month=' . $current_month);
	exit;
}

// DELETE EVENT
if ($action === 'delete') {
	$id = intval($_GET['id'] ?? 0);
	if ($id > 0) {
		$check = mysqli_query($conn, "SELECT created_by, title FROM calendar_events WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				mysqli_query($conn, "DELETE FROM calendar_events WHERE id=$id");
				log_audit($conn, $user_id, 'DELETE', 'calendar_events', $id, "Deleted event: {$row['title']}");
			}
		}
	}
	header('Location: calendar.php?month=' . $current_month . '&view=' . $view_type . '&deleted=1'); exit;
}

if ($action === 'toggle_complete') {
	$id = intval($_GET['id'] ?? 0);
	if ($id > 0) {
		$check = mysqli_query($conn, "SELECT created_by, is_completed FROM calendar_events WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				$new_status = $row['is_completed'] ? 0 : 1;
				mysqli_query($conn, "UPDATE calendar_events SET is_completed=$new_status WHERE id=$id");
			}
		}
	}
	header('Location: calendar.php?month=' . $current_month . '&view=' . $view_type);
	exit;
}

// Now include header.php after all redirects are handled
include __DIR__ . '/includes/header.php';

// Fetch events for the month
$month_start = $current_month . '-01';
$month_end = $view_date->format('Y-m-t');
// Filter out feeding events - feeding is normal/everyday activity
if ($user_role === 'admin') {
	$events = mysqli_query($conn, "SELECT e.*, u.name AS farmer_name, c.crop_name, c.harvest_date AS crop_harvest_date, l.livestock_type, l.birth_date AS livestock_birth_date, l.quantity AS livestock_quantity, l.weight_kg AS livestock_weight, l.health_status AS livestock_health FROM calendar_events e LEFT JOIN users u ON e.created_by = u.id LEFT JOIN crops c ON e.related_crop_id = c.id LEFT JOIN livestock l ON e.related_livestock_id = l.id WHERE e.event_date BETWEEN '$month_start' AND '$month_end' AND e.event_type != 'feeding' ORDER BY e.event_date DESC, e.event_time DESC, e.id DESC");
} else {
	$events = mysqli_query($conn, "SELECT e.*, c.crop_name, c.harvest_date AS crop_harvest_date, l.livestock_type, l.birth_date AS livestock_birth_date, l.quantity AS livestock_quantity, l.weight_kg AS livestock_weight, l.health_status AS livestock_health FROM calendar_events e LEFT JOIN crops c ON e.related_crop_id = c.id LEFT JOIN livestock l ON e.related_livestock_id = l.id WHERE e.created_by=$user_id AND e.event_date BETWEEN '$month_start' AND '$month_end' AND e.event_type != 'feeding' ORDER BY e.event_date DESC, e.event_time DESC, e.id DESC");
}

// Fetch crops, livestock, inventory, sales, and expenses for dropdowns
$crops_list = mysqli_query($conn, "SELECT id, crop_name FROM crops WHERE created_by=$user_id ORDER BY crop_name");
$livestock_list = mysqli_query($conn, "SELECT id, livestock_type FROM livestock WHERE created_by=$user_id ORDER BY livestock_type");
$inventory_list = mysqli_query($conn, "SELECT id, item_name FROM inventory WHERE created_by=$user_id ORDER BY item_name");
$sales_list = mysqli_query($conn, "SELECT id, product_name, date_sold FROM sales WHERE created_by=$user_id ORDER BY date_sold DESC");
$expenses_list = mysqli_query($conn, "SELECT id, expense_name, expense_date FROM expenses WHERE created_by=$user_id ORDER BY expense_date DESC");

// Check for upcoming reminders and warnings (exclude feeding events)
$today = date('Y-m-d');
$upcoming = mysqli_query($conn, "SELECT * FROM calendar_events WHERE created_by=$user_id AND is_completed=0 AND event_date >= '$today' AND event_type != 'feeding' AND reminder_days > 0 AND DATEDIFF(event_date, '$today') <= reminder_days ORDER BY event_date LIMIT 5");

// Get events that need warnings (today, tomorrow, or within reminder days) - exclude feeding events
$warning_events = mysqli_query($conn, "
	SELECT e.*, 
		DATEDIFF(e.event_date, '$today') AS days_until,
		CASE 
			WHEN e.event_date = '$today' THEN 'today'
			WHEN e.event_date = DATE_ADD('$today', INTERVAL 1 DAY) THEN 'tomorrow'
			WHEN DATEDIFF(e.event_date, '$today') <= e.reminder_days AND e.reminder_days > 0 THEN 'reminder'
			ELSE 'upcoming'
		END AS warning_type
	FROM calendar_events e
	WHERE e.created_by = $user_id 
	AND e.is_completed = 0 
	AND e.event_type != 'feeding'
	AND e.event_date >= '$today'
	AND (
		e.event_date = '$today' 
		OR e.event_date = DATE_ADD('$today', INTERVAL 1 DAY)
		OR (e.reminder_days > 0 AND DATEDIFF(e.event_date, '$today') <= e.reminder_days)
	)
	ORDER BY e.event_date ASC
");
?>
<div class="row g-3">
	<div class="col-lg-4">
		<div class="form-section shadow-sm">
			<h5 class="mb-3"><i class="bi bi-calendar-plus me-1"></i>Add Event</h5>
			<form method="post" action="">
				<input type="hidden" name="action" value="create">
				<div class="mb-2">
					<label class="form-label">Title *</label>
					<input type="text" name="title" class="form-control" required placeholder="e.g., Harvest Rice, Vaccinate Chickens">
				</div>
				<div class="mb-2">
					<label class="form-label">Event Type</label>
					<select class="form-select" name="event_type">
						<option value="planting">Planting</option>
						<option value="harvest">Harvest</option>
						<option value="vaccination">Vaccination</option>
						<option value="feeding">Feeding</option>
						<option value="breeding">Breeding</option>
						<option value="sale">Sale/Slaughter</option>
						<option value="health_check">Health Check</option>
						<option value="maintenance">Maintenance</option>
						<option value="other">Other</option>
					</select>
				</div>
				<div class="row">
					<div class="col-md-6 mb-2">
						<label class="form-label">Date *</label>
						<input type="date" name="event_date" class="form-control" required value="<?php echo date('Y-m-d'); ?>">
					</div>
					<div class="col-md-6 mb-2">
						<label class="form-label">Time (Optional)</label>
						<input type="time" name="event_time" class="form-control">
					</div>
				</div>
				<div class="mb-2">
					<label class="form-label">Link to Crop (Optional)</label>
					<select class="form-select" name="related_crop_id">
						<option value="">-- None --</option>
						<?php if ($crops_list && mysqli_num_rows($crops_list) > 0): mysqli_data_seek($crops_list, 0); while($c = mysqli_fetch_assoc($crops_list)): ?>
						<option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['crop_name']); ?></option>
						<?php endwhile; endif; ?>
					</select>
				</div>
				<div class="mb-2">
					<label class="form-label">Link to Livestock (Optional)</label>
					<select class="form-select" name="related_livestock_id">
						<option value="">-- None --</option>
						<?php if ($livestock_list && mysqli_num_rows($livestock_list) > 0): mysqli_data_seek($livestock_list, 0); while($l = mysqli_fetch_assoc($livestock_list)): ?>
						<option value="<?php echo $l['id']; ?>"><?php echo htmlspecialchars($l['livestock_type']); ?></option>
						<?php endwhile; endif; ?>
					</select>
				</div>
				<div class="mb-2">
					<label class="form-label">Link to Inventory Item (Optional)</label>
					<select class="form-select" name="related_inventory_id">
						<option value="">-- None --</option>
						<?php if ($inventory_list && mysqli_num_rows($inventory_list) > 0): mysqli_data_seek($inventory_list, 0); while($inv = mysqli_fetch_assoc($inventory_list)): ?>
						<option value="<?php echo $inv['id']; ?>"><?php echo htmlspecialchars($inv['item_name']); ?></option>
						<?php endwhile; endif; ?>
					</select>
				</div>
				<div class="mb-2">
					<label class="form-label">Link to Sale (Optional)</label>
					<select class="form-select" name="related_sale_id">
						<option value="">-- None --</option>
						<?php if ($sales_list && mysqli_num_rows($sales_list) > 0): mysqli_data_seek($sales_list, 0); while($s = mysqli_fetch_assoc($sales_list)): ?>
						<option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['product_name']); ?> - <?php echo date('M d, Y', strtotime($s['date_sold'])); ?></option>
						<?php endwhile; endif; ?>
					</select>
				</div>
				<div class="mb-2">
					<label class="form-label">Link to Expense (Optional)</label>
					<select class="form-select" name="related_expense_id">
						<option value="">-- None --</option>
						<?php if ($expenses_list && mysqli_num_rows($expenses_list) > 0): mysqli_data_seek($expenses_list, 0); while($e = mysqli_fetch_assoc($expenses_list)): ?>
						<option value="<?php echo $e['id']; ?>"><?php echo htmlspecialchars($e['expense_name']); ?> - <?php echo date('M d, Y', strtotime($e['expense_date'])); ?></option>
						<?php endwhile; endif; ?>
					</select>
				</div>
				<div class="mb-2">
					<label class="form-label">Reminder (days before)</label>
					<input type="number" name="reminder_days" class="form-control" value="0" min="0" placeholder="0 = no reminder">
				</div>
				<div class="mb-3">
					<label class="form-label">Description</label>
					<textarea name="description" class="form-control" rows="2"></textarea>
				</div>
				<button class="btn btn-success w-100">Add Event</button>
			</form>
			<?php if ($warning_events && mysqli_num_rows($warning_events) > 0): ?>
			<div class="mt-3">
				<h6 class="text-danger"><i class="bi bi-exclamation-triangle me-1"></i>⚠️ Warnings & Reminders</h6>
				<ul class="list-group list-group-flush">
					<?php mysqli_data_seek($warning_events, 0); while($warn = mysqli_fetch_assoc($warning_events)): 
						$warning_class = '';
						$warning_text = '';
						if ($warn['warning_type'] === 'today') {
							$warning_class = 'list-group-item-danger';
							$warning_text = '⚠️ TODAY';
						} elseif ($warn['warning_type'] === 'tomorrow') {
							$warning_class = 'list-group-item-warning';
							$warning_text = '⚠️ TOMORROW';
						} else {
							$warning_class = 'list-group-item-info';
							$warning_text = '📅 In ' . $warn['days_until'] . ' days';
						}
					?>
					<li class="list-group-item px-0 py-2 <?php echo $warning_class; ?>">
						<small>
							<strong class="text-danger"><?php echo $warning_text; ?></strong><br>
							<strong><?php echo htmlspecialchars($warn['title']); ?></strong><br>
							<?php echo date('M d, Y', strtotime($warn['event_date'])); ?>
							<?php if ($warn['event_time']): ?>
								at <?php echo date('g:i A', strtotime($warn['event_time'])); ?>
							<?php endif; ?>
						</small>
					</li>
					<?php endwhile; ?>
				</ul>
			</div>
			<?php endif; ?>
		</div>
	</div>
	<div class="col-lg-8">
		<div class="card shadow-sm">
			<div class="card-body">
				<div class="d-flex justify-content-between align-items-center mb-3">
					<h5 class="mb-0">Calendar Events - <?php echo $view_date->format('F Y'); ?></h5>
					<div>
						<div class="btn-group me-2" role="group">
							<a href="?month=<?php echo $current_month; ?>&view=table" class="btn btn-sm btn-<?php echo $view_type === 'table' ? 'primary' : 'outline-secondary'; ?>">
								<i class="bi bi-list-ul me-1"></i>Table
							</a>
							<a href="?month=<?php echo $current_month; ?>&view=calendar" class="btn btn-sm btn-<?php echo $view_type === 'calendar' ? 'primary' : 'outline-secondary'; ?>">
								<i class="bi bi-calendar3 me-1"></i>Calendar
							</a>
						</div>
						<a href="?month=<?php echo date('Y-m', strtotime($current_month . ' -1 month')); ?>&view=<?php echo $view_type; ?>" class="btn btn-sm btn-outline-secondary">← Prev</a>
						<a href="?month=<?php echo date('Y-m'); ?>&view=<?php echo $view_type; ?>" class="btn btn-sm btn-outline-secondary">Today</a>
						<a href="?month=<?php echo date('Y-m', strtotime($current_month . ' +1 month')); ?>&view=<?php echo $view_type; ?>" class="btn btn-sm btn-outline-secondary">Next →</a>
					</div>
				</div>
				<?php 
				// Color mapping for event types (used in both calendar and table views)
				$event_colors = [
					'planting' => 'success',
					'harvest' => 'warning',
					'vaccination' => 'danger',
					'feeding' => 'info',
					'breeding' => 'primary',
					'sale' => 'dark',       // distinct from vaccination
					'slaughter' => 'dark',  // distinct from vaccination
					'health_check' => 'info',
					'maintenance' => 'warning', // Yellow color for maintenance
					'other' => 'secondary'
				];
				
				if ($view_type === 'calendar'): ?>
				<!-- Visual Calendar Grid View -->
				<?php
				$first_day = $view_date->format('Y-m-01');
				$first_day_of_week = date('w', strtotime($first_day)); // 0 = Sunday, 6 = Saturday
				$days_in_month = $view_date->format('t');
				$events_by_date = [];
				if ($events && mysqli_num_rows($events) > 0) {
					mysqli_data_seek($events, 0);
					while($e = mysqli_fetch_assoc($events)) {
						// Skip feeding events - feeding is normal/everyday activity
						if ($e['event_type'] === 'feeding') {
							continue;
						}
						$date_key = $e['event_date'];
						if (!isset($events_by_date[$date_key])) {
							$events_by_date[$date_key] = [];
						}
						$events_by_date[$date_key][] = $e;
					}
				}
				?>
				<div class="calendar-grid">
					<div class="row g-1 mb-2">
						<div class="col text-center fw-bold text-muted">Sun</div>
						<div class="col text-center fw-bold text-muted">Mon</div>
						<div class="col text-center fw-bold text-muted">Tue</div>
						<div class="col text-center fw-bold text-muted">Wed</div>
						<div class="col text-center fw-bold text-muted">Thu</div>
						<div class="col text-center fw-bold text-muted">Fri</div>
						<div class="col text-center fw-bold text-muted">Sat</div>
					</div>
					<?php
					$day = 1;
					$current_date_obj = new DateTime($first_day);
					$today = date('Y-m-d');
					
					// Start with empty cells for days before month starts
					echo '<div class="row g-1">';
					for ($i = 0; $i < $first_day_of_week; $i++) {
						echo '<div class="col calendar-day empty"></div>';
					}
					
					// Days of the month
					while ($day <= $days_in_month) {
						$date_str = $view_date->format('Y-m') . '-' . str_pad($day, 2, '0', STR_PAD_LEFT);
						$is_today = ($date_str === $today);
						$is_tomorrow = ($date_str === date('Y-m-d', strtotime('+1 day')));
						$day_events = $events_by_date[$date_str] ?? [];
						
						// Check if any events need warning
						$has_warning = false;
						$has_today_warning = false;
						foreach ($day_events as $evt) {
							if (!$evt['is_completed']) {
								if ($date_str === $today) {
									$has_today_warning = true;
									$has_warning = true;
								} elseif ($is_tomorrow) {
									$has_warning = true;
								} elseif ($evt['reminder_days'] > 0) {
									$days_diff = (strtotime($date_str) - strtotime($today)) / 86400;
									if ($days_diff <= $evt['reminder_days']) {
										$has_warning = true;
									}
								}
							}
						}
						
						$warning_class = '';
						if ($has_today_warning) {
							$warning_class = 'calendar-warning-today';
						} elseif ($has_warning && $is_tomorrow) {
							$warning_class = 'calendar-warning-tomorrow';
						} elseif ($has_warning) {
							$warning_class = 'calendar-warning-upcoming';
						}
						
						echo '<div class="col calendar-day ' . ($is_today ? 'today' : '') . ' ' . $warning_class . '">';
						echo '<div class="calendar-day-number' . ($is_today ? ' bg-primary text-white rounded-circle' : '') . '">' . $day . '</div>';
						if ($has_today_warning) {
							echo '<div class="calendar-warning-badge bg-danger text-white">⚠️ TODAY</div>';
						} elseif ($has_warning && $is_tomorrow) {
							echo '<div class="calendar-warning-badge bg-warning text-dark">⚠️ TOMORROW</div>';
						}
						
						if (!empty($day_events)) {
							echo '<div class="calendar-events">';
							foreach (array_slice($day_events, 0, 3) as $evt) {
								$etype_raw = strtolower(trim($evt['event_type'] ?? ''));
								$etype_norm = str_replace(' ', '_', $etype_raw);
								
								// First check title for health check - this takes priority
								if (isset($evt['title']) && (stripos($evt['title'], 'health') !== false || stripos($evt['title'], 'health check') !== false)) {
									$etype_norm = 'health_check';
								}
								// Then check event_type field for health
								elseif (strpos($etype_norm, 'health') !== false) {
									$etype_norm = 'health_check';
								}
								// Check for slaughter/sale in title
								elseif (isset($evt['title']) && (stripos($evt['title'], 'slaughter') !== false || stripos($evt['title'], 'sale') !== false)) {
									$etype_norm = 'sale';
								}
								// Then check event_type for slaughter/sale
								elseif ($etype_norm === 'slaughter/sale' || $etype_norm === 'slaughter_sale' || strpos($etype_norm, 'slaughter') !== false || strpos($etype_norm, 'sale') !== false) {
									$etype_norm = 'sale';
								}
								// Default to other if empty
								elseif ($etype_norm === '') {
									$etype_norm = 'other';
								}
								
								$color = $event_colors[$etype_norm] ?? 'secondary';
								// Ensure maintenance is visible - use warning (yellow)
								if ($etype_norm === 'maintenance') {
									$color = 'warning';
								}
								$completed = $evt['is_completed'] ? 'text-decoration-line-through opacity-50' : '';
								echo '<div class="calendar-event badge bg-' . $color . ' ' . $completed . '" title="' . htmlspecialchars($evt['title']) . '" data-bs-toggle="modal" data-bs-target="#editModal' . $evt['id'] . '" style="font-weight: 600; cursor: pointer;">';
								echo htmlspecialchars(substr($evt['title'], 0, 15)) . (strlen($evt['title']) > 15 ? '...' : '');
								echo '</div>';
							}
							if (count($day_events) > 3) {
								echo '<div class="calendar-event-more text-muted small">+' . (count($day_events) - 3) . ' more</div>';
							}
							echo '</div>';
						}
						
						echo '</div>';
						
						// New row every 7 days
						if (($day + $first_day_of_week) % 7 == 0 && $day < $days_in_month) {
							echo '</div><div class="row g-1">';
						}
						
						$day++;
					}
					
					// Fill remaining cells
					$remaining = 7 - (($days_in_month + $first_day_of_week) % 7);
					if ($remaining < 7) {
						for ($i = 0; $i < $remaining; $i++) {
							echo '<div class="col calendar-day empty"></div>';
						}
					}
					echo '</div>';
					?>
				</div>
				<?php else: ?>
				<!-- Table View -->
				<div class="table-responsive">
					<table id="calendarTable" class="table table-striped align-middle">
						<thead>
							<tr>
								<th>Date</th><th>Title</th><th>Type</th><th>Linked To</th><th>Related Info</th><th>Time</th><th>Status</th>
								<?php if ($user_role === 'admin'): ?><th>Farmer</th><?php endif; ?>
								<th>Actions</th>
							</tr>
						</thead>
						<tbody>
							<?php if ($events && mysqli_num_rows($events) > 0): 
								mysqli_data_seek($events, 0);
								while($e = mysqli_fetch_assoc($events)): 
									$linked = '';
									if (!empty($e['crop_name'])) $linked = '<span class="badge bg-success">' . htmlspecialchars($e['crop_name']) . '</span>';
									if (!empty($e['livestock_type'])) $linked = '<span class="badge bg-info">' . htmlspecialchars($e['livestock_type']) . '</span>';
									$color = $event_colors[$e['event_type']] ?? 'secondary';
									// Ensure maintenance is visible - use warning (yellow)
									if ($e['event_type'] === 'maintenance') {
										$color = 'warning';
									}
							?>
							<tr class="<?php echo $e['is_completed'] ? 'text-muted' : ''; ?>">
								<td><?php echo htmlspecialchars($e['event_date']); ?></td>
								<td><?php echo $e['is_completed'] ? '<s>' : ''; ?><?php echo htmlspecialchars($e['title']); ?><?php echo $e['is_completed'] ? '</s>' : ''; ?></td>
								<td>
									<?php
									$etype_raw = strtolower(trim($e['event_type'] ?? ''));
									$etype_norm = str_replace(' ', '_', $etype_raw);
									
									// First check title for health check - this takes priority
									if (isset($e['title']) && (stripos($e['title'], 'health') !== false || stripos($e['title'], 'health check') !== false)) {
										$etype_norm = 'health_check';
									}
									// Then check event_type field for health
									elseif (strpos($etype_norm, 'health') !== false) {
										$etype_norm = 'health_check';
									}
									// Check for slaughter/sale in title
									elseif (isset($e['title']) && (stripos($e['title'], 'slaughter') !== false || stripos($e['title'], 'sale') !== false)) {
										$etype_norm = 'sale';
									}
									// Then check event_type for slaughter/sale
									elseif ($etype_norm === 'slaughter/sale' || $etype_norm === 'slaughter_sale' || strpos($etype_norm, 'slaughter') !== false || strpos($etype_norm, 'sale') !== false) {
										$etype_norm = 'sale';
									}
									// Default to other if empty
									elseif ($etype_norm === '') {
										$etype_norm = 'other';
									}
									
									$color = $event_colors[$etype_norm] ?? 'secondary';
									if ($etype_norm === 'maintenance') {
										$color = 'warning';
									}
									$type_label = ($etype_norm === 'sale' || $etype_norm === 'slaughter')
										? 'Slaughter/Sale'
										: ucwords(str_replace('_', ' ', $etype_norm));
									?>
									<span class="badge bg-<?php echo $color; ?>" style="font-weight: 600; padding: 0.4rem 0.7rem; color: white !important;">
										<?php echo htmlspecialchars($type_label); ?>
									</span>
								</td>
								<td><?php echo $linked ?: '-'; ?></td>
								<td>
									<?php if (!empty($e['crop_harvest_date'])): ?>
										<!-- Crop: Show harvest date -->
										<span class="badge bg-info" title="Harvest Date">
											<i class="bi bi-calendar-check me-1"></i><?php echo date('M d, Y', strtotime($e['crop_harvest_date'])); ?>
										</span>
									<?php elseif (!empty($e['livestock_type'])): ?>
										<!-- Livestock: Show relevant info -->
										<div class="small">
											<?php if (!empty($e['livestock_birth_date'])): ?>
												<div><span class="badge bg-primary">Birth: <?php echo date('M d, Y', strtotime($e['livestock_birth_date'])); ?></span></div>
											<?php endif; ?>
											<?php if (!empty($e['livestock_quantity'])): ?>
												<div class="mt-1"><span class="badge bg-success">Qty: <?php echo $e['livestock_quantity']; ?></span></div>
											<?php endif; ?>
											<?php if (!empty($e['livestock_weight'])): ?>
												<div class="mt-1"><span class="badge bg-warning">Weight: <?php echo number_format($e['livestock_weight'], 2); ?> kg</span></div>
											<?php endif; ?>
											<?php if (empty($e['livestock_birth_date']) && empty($e['livestock_quantity']) && empty($e['livestock_weight'])): ?>
												<span class="text-muted">-</span>
											<?php endif; ?>
										</div>
									<?php else: ?>
										<span class="text-muted">-</span>
									<?php endif; ?>
								</td>
								<td><?php echo htmlspecialchars($e['event_time'] ?? '-'); ?></td>
								<td>
									<?php if ($e['is_completed']): ?>
										<span class="badge bg-success">Completed</span>
									<?php else: ?>
										<span class="badge bg-warning">Pending</span>
									<?php endif; ?>
								</td>
								<?php if ($user_role === 'admin'): ?><td><?php echo htmlspecialchars($e['farmer_name'] ?? '-'); ?></td><?php endif; ?>
								<td>
									<a class="btn btn-sm <?php echo $e['is_completed'] ? 'btn-outline-warning' : 'btn-outline-success'; ?>" href="?action=toggle_complete&id=<?php echo $e['id']; ?>&month=<?php echo $current_month; ?>&view=<?php echo $view_type; ?>">
										<?php echo $e['is_completed'] ? 'Mark Pending' : 'Mark Done'; ?>
									</a>
									<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $e['id']; ?>">Edit</button>
									<a class="btn btn-sm btn-outline-danger" href="?action=delete&id=<?php echo $e['id']; ?>&month=<?php echo $current_month; ?>&view=<?php echo $view_type; ?>" onclick="return confirm('Delete this event?')">Delete</a>
								</td>
							</tr>
							<?php endwhile; else: ?>
							<tr><td colspan="<?php echo $user_role === 'admin' ? '9' : '8'; ?>" class="text-center text-muted">No events found for this month.</td></tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
</div>

<?php
// Move modals outside the table
if ($events && mysqli_num_rows($events) > 0) {
	mysqli_data_seek($events, 0);
	while($e = mysqli_fetch_assoc($events)):
?>
<div class="modal fade modern-edit-modal" id="editModal<?php echo $e['id']; ?>" tabindex="-1" aria-labelledby="editModalLabel<?php echo $e['id']; ?>" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered">
		<div class="modal-content modern-modal-content">
			<form method="post" action="" class="modern-edit-form" data-item-id="<?php echo $e['id']; ?>">
				<div class="modal-header modern-modal-header">
					<div class="modal-title-wrapper">
						<i class="bi bi-pencil-square modal-icon"></i>
						<h5 class="modal-title" id="editModalLabel<?php echo $e['id']; ?>">Edit Event</h5>
					</div>
					<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="action" value="update">
					<input type="hidden" name="id" value="<?php echo $e['id']; ?>">
					<div class="mb-2"><label class="form-label">Title</label><input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($e['title']); ?>" required></div>
					<div class="mb-2"><label class="form-label">Event Type</label><select class="form-select" name="event_type">
						<option value="planting" <?php echo $e['event_type']==='planting'?'selected':''; ?>>Planting</option>
						<option value="harvest" <?php echo $e['event_type']==='harvest'?'selected':''; ?>>Harvest</option>
						<option value="vaccination" <?php echo $e['event_type']==='vaccination'?'selected':''; ?>>Vaccination</option>
						<option value="feeding" <?php echo $e['event_type']==='feeding'?'selected':''; ?>>Feeding</option>
						<option value="breeding" <?php echo $e['event_type']==='breeding'?'selected':''; ?>>Breeding</option>
						<option value="sale" <?php echo $e['event_type']==='sale'?'selected':''; ?>>Sale/Slaughter</option>
						<option value="health_check" <?php echo $e['event_type']==='health_check'?'selected':''; ?>>Health Check</option>
						<option value="maintenance" <?php echo $e['event_type']==='maintenance'?'selected':''; ?>>Maintenance</option>
						<option value="other" <?php echo $e['event_type']==='other'?'selected':''; ?>>Other</option>
					</select></div>
					<div class="row">
						<div class="col-md-6 mb-2"><label class="form-label">Date</label><input type="date" name="event_date" class="form-control" value="<?php echo htmlspecialchars($e['event_date']); ?>" required></div>
						<div class="col-md-6 mb-2"><label class="form-label">Time</label><input type="time" name="event_time" class="form-control" value="<?php echo htmlspecialchars($e['event_time'] ?? ''); ?>"></div>
					</div>
					<div class="mb-2"><label class="form-label">Link to Crop (Optional)</label>
						<select class="form-select" name="related_crop_id">
							<option value="">-- None --</option>
							<?php 
							$event_owner = $user_role === 'admin' ? ($e['created_by'] ?? $user_id) : $user_id;
							$crops_edit = mysqli_query($conn, "SELECT id, crop_name FROM crops WHERE created_by=$event_owner ORDER BY crop_name");
							if ($crops_edit && mysqli_num_rows($crops_edit) > 0): 
								mysqli_data_seek($crops_edit, 0);
								while($c = mysqli_fetch_assoc($crops_edit)): ?>
							<option value="<?php echo $c['id']; ?>" <?php echo ($e['related_crop_id'] ?? null) == $c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['crop_name']); ?></option>
							<?php endwhile; endif; ?>
						</select>
					</div>
					<div class="mb-2"><label class="form-label">Link to Livestock (Optional)</label>
						<select class="form-select" name="related_livestock_id">
							<option value="">-- None --</option>
							<?php 
							$livestock_edit = mysqli_query($conn, "SELECT id, livestock_type FROM livestock WHERE created_by=$event_owner ORDER BY livestock_type");
							if ($livestock_edit && mysqli_num_rows($livestock_edit) > 0): 
								mysqli_data_seek($livestock_edit, 0);
								while($l = mysqli_fetch_assoc($livestock_edit)): ?>
							<option value="<?php echo $l['id']; ?>" <?php echo ($e['related_livestock_id'] ?? null) == $l['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($l['livestock_type']); ?></option>
							<?php endwhile; endif; ?>
						</select>
					</div>
					<div class="mb-2"><label class="form-label">Link to Inventory Item (Optional)</label>
						<select class="form-select" name="related_inventory_id">
							<option value="">-- None --</option>
							<?php 
							$inventory_edit = mysqli_query($conn, "SELECT id, item_name FROM inventory WHERE created_by=$event_owner ORDER BY item_name");
							if ($inventory_edit && mysqli_num_rows($inventory_edit) > 0): 
								mysqli_data_seek($inventory_edit, 0);
								while($inv = mysqli_fetch_assoc($inventory_edit)): ?>
							<option value="<?php echo $inv['id']; ?>" <?php echo ($e['inventory_id'] ?? null) == $inv['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($inv['item_name']); ?></option>
							<?php endwhile; endif; ?>
						</select>
					</div>
					<div class="mb-2"><label class="form-label">Link to Sale (Optional)</label>
						<select class="form-select" name="related_sale_id">
							<option value="">-- None --</option>
							<?php 
							$sales_edit = mysqli_query($conn, "SELECT id, product_name, date_sold FROM sales WHERE created_by=$event_owner ORDER BY date_sold DESC");
							if ($sales_edit && mysqli_num_rows($sales_edit) > 0): 
								mysqli_data_seek($sales_edit, 0);
								while($s = mysqli_fetch_assoc($sales_edit)): ?>
							<option value="<?php echo $s['id']; ?>" <?php echo ($e['sale_id'] ?? null) == $s['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($s['product_name']); ?> - <?php echo date('M d, Y', strtotime($s['date_sold'])); ?></option>
							<?php endwhile; endif; ?>
						</select>
					</div>
					<div class="mb-2"><label class="form-label">Link to Expense (Optional)</label>
						<select class="form-select" name="related_expense_id">
							<option value="">-- None --</option>
							<?php 
							$expenses_edit = mysqli_query($conn, "SELECT id, expense_name, expense_date FROM expenses WHERE created_by=$event_owner ORDER BY expense_date DESC");
							if ($expenses_edit && mysqli_num_rows($expenses_edit) > 0): 
								mysqli_data_seek($expenses_edit, 0);
								while($exp = mysqli_fetch_assoc($expenses_edit)): ?>
							<option value="<?php echo $exp['id']; ?>" <?php echo ($e['expense_id'] ?? null) == $exp['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($exp['expense_name']); ?> - <?php echo date('M d, Y', strtotime($exp['expense_date'])); ?></option>
							<?php endwhile; endif; ?>
						</select>
					</div>
					<div class="mb-2"><label class="form-label">Reminder (days)</label><input type="number" name="reminder_days" class="form-control" value="<?php echo htmlspecialchars($e['reminder_days']); ?>" min="0"></div>
					<div class="mb-2"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"><?php echo htmlspecialchars($e['description'] ?? ''); ?></textarea></div>
					<div class="mb-2"><label><input type="checkbox" name="is_completed" value="1" <?php echo $e['is_completed'] ? 'checked' : ''; ?>> Mark as completed</label></div>
				</div>
				<div class="modal-footer modern-modal-footer">
					<button type="button" class="btn btn-outline-secondary modern-cancel-btn" data-bs-dismiss="modal">
						<i class="bi bi-x-circle me-2"></i>Cancel
					</button>
					<button type="submit" class="btn btn-success modern-save-btn">
						<i class="bi bi-check-circle me-2"></i>Save Changes
					</button>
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
document.addEventListener('DOMContentLoaded',()=>{
	initDataTable('#calendarTable');
	// Show newest events first (date column desc)
	if (typeof $ !== 'undefined' && $.fn.DataTable) {
		const tbl = $('#calendarTable').DataTable();
		tbl.order([[0, 'desc']]).draw();
	}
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
</style>
<?php include __DIR__ . '/includes/footer.php'; ?>

