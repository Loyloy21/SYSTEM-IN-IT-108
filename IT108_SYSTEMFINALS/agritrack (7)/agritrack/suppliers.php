<?php
// Start session and get user info BEFORE any output
session_start();
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/functions.php';

$user_id = intval($_SESSION['user_id'] ?? 0);
$user_role = $_SESSION['user_role'] ?? 'user';
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// DELETE SUPPLIER - Must be BEFORE header.php
if ($action === 'delete') {
	$id = intval($_GET['id'] ?? 0);
	if ($id > 0) {
		if ($user_role === 'admin') {
			$stmt = mysqli_prepare($conn, "DELETE FROM suppliers WHERE id=?");
			mysqli_stmt_bind_param($stmt, 'i', $id);
		} else {
			$stmt = mysqli_prepare($conn, "DELETE FROM suppliers WHERE id=? AND created_by=?");
			mysqli_stmt_bind_param($stmt, 'ii', $id, $user_id);
		}
		if ($stmt) {
			mysqli_stmt_execute($stmt);
			mysqli_stmt_close($stmt);
			log_audit($conn, $user_id, 'DELETE', 'suppliers', $id, "Deleted supplier");
		}
	}
	header('Location: suppliers.php?deleted=1'); exit;
}

// CREATE SUPPLIER
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$supplier_name = trim($_POST['supplier_name'] ?? '');
	$contact_person = !empty($_POST['contact_person']) ? mysqli_real_escape_string($conn, trim($_POST['contact_person'])) : null;
	$email = !empty($_POST['email']) ? mysqli_real_escape_string($conn, trim($_POST['email'])) : null;
	$phone = !empty($_POST['phone']) ? mysqli_real_escape_string($conn, trim($_POST['phone'])) : null;
	$address = !empty($_POST['address']) ? mysqli_real_escape_string($conn, trim($_POST['address'])) : null;
	
	// Handle multiple categories
	$categories = [];
	if (!empty($_POST['category']) && is_array($_POST['category'])) {
		$categories = array_filter($_POST['category']); // Remove empty values
		$category = !empty($categories) ? implode(', ', $categories) : null;
	} else {
		$category = !empty($_POST['category']) ? mysqli_real_escape_string($conn, trim($_POST['category'])) : null;
	}
	$notes = !empty($_POST['notes']) ? mysqli_real_escape_string($conn, trim($_POST['notes'])) : null;
	
	$errors = [];
	if ($supplier_name === '') {
		$errors[] = 'Supplier name is required.';
	}
	
	// Check if supplier already exists
	$where_clause = ($user_role === 'admin')
		? "WHERE LOWER(supplier_name) = LOWER('" . mysqli_real_escape_string($conn, $supplier_name) . "')"
		: "WHERE LOWER(supplier_name) = LOWER('" . mysqli_real_escape_string($conn, $supplier_name) . "') AND created_by = $user_id";
	$existing = mysqli_query($conn, "SELECT id FROM suppliers $where_clause LIMIT 1");
	if ($existing && mysqli_num_rows($existing) > 0) {
		$errors[] = 'Supplier already exists.';
	}
	
	if (empty($errors)) {
		$contact_sql = $contact_person ? "'" . mysqli_real_escape_string($conn, $contact_person) . "'" : 'NULL';
		$email_sql = $email ? "'$email'" : 'NULL';
		$phone_sql = $phone ? "'$phone'" : 'NULL';
		$address_sql = $address ? "'" . mysqli_real_escape_string($conn, $address) . "'" : 'NULL';
		$category_sql = $category ? "'" . mysqli_real_escape_string($conn, $category) . "'" : 'NULL';
		$notes_sql = $notes ? "'" . mysqli_real_escape_string($conn, $notes) . "'" : 'NULL';
		
		$sql = "INSERT INTO suppliers (supplier_name, contact_person, email, phone, address, category, notes, created_by, created_at) VALUES ('" . mysqli_real_escape_string($conn, $supplier_name) . "', $contact_sql, $email_sql, $phone_sql, $address_sql, $category_sql, $notes_sql, $user_id, NOW())";
		
		if (mysqli_query($conn, $sql)) {
			$supplier_id = mysqli_insert_id($conn);
			log_audit($conn, $user_id, 'CREATE', 'suppliers', $supplier_id, "Created supplier: $supplier_name");
			create_notification($conn, $user_id, "🏪 Supplier added: $supplier_name");
			header('Location: suppliers.php?success=1');
		} else {
			$error = urlencode('Failed to save supplier: ' . mysqli_error($conn));
			header("Location: suppliers.php?error=$error");
		}
		exit;
	}
	
	if (!empty($errors)) {
		$error = urlencode(implode(' ', $errors));
		header("Location: suppliers.php?error=$error");
		exit;
	}
}


// UPDATE SUPPLIER
if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$id = intval($_POST['id'] ?? 0);
	$supplier_name = trim($_POST['supplier_name'] ?? '');
	$contact_person = !empty($_POST['contact_person']) ? mysqli_real_escape_string($conn, trim($_POST['contact_person'])) : null;
	$email = !empty($_POST['email']) ? mysqli_real_escape_string($conn, trim($_POST['email'])) : null;
	$phone = !empty($_POST['phone']) ? mysqli_real_escape_string($conn, trim($_POST['phone'])) : null;
	$address = !empty($_POST['address']) ? mysqli_real_escape_string($conn, trim($_POST['address'])) : null;
	// Handle multiple categories
	$categories = [];
	if (!empty($_POST['category']) && is_array($_POST['category'])) {
		$categories = array_filter($_POST['category']); // Remove empty values
		$category = !empty($categories) ? implode(', ', $categories) : null;
	} else {
		$category = !empty($_POST['category']) ? mysqli_real_escape_string($conn, trim($_POST['category'])) : null;
	}
	$notes = !empty($_POST['notes']) ? mysqli_real_escape_string($conn, trim($_POST['notes'])) : null;
	$is_active = isset($_POST['is_active']) ? 1 : 0;
	
	if ($id > 0 && $supplier_name !== '') {
		$where_clause = ($user_role === 'admin') ? "WHERE id=$id" : "WHERE id=$id AND created_by=$user_id";
		$contact_sql = $contact_person ? "'" . mysqli_real_escape_string($conn, $contact_person) . "'" : 'NULL';
		$email_sql = $email ? "'$email'" : 'NULL';
		$phone_sql = $phone ? "'$phone'" : 'NULL';
		$address_sql = $address ? "'" . mysqli_real_escape_string($conn, $address) . "'" : 'NULL';
		$category_sql = $category ? "'$category'" : 'NULL';
		$notes_sql = $notes ? "'" . mysqli_real_escape_string($conn, $notes) . "'" : 'NULL';
		
		$sql = "UPDATE suppliers SET supplier_name='" . mysqli_real_escape_string($conn, $supplier_name) . "', contact_person=$contact_sql, email=$email_sql, phone=$phone_sql, address=$address_sql, category=$category_sql, notes=$notes_sql, is_active=$is_active, updated_at=NOW() $where_clause";
		mysqli_query($conn, $sql);
		log_audit($conn, $user_id, 'UPDATE', 'suppliers', $id, "Updated supplier: $supplier_name");
		create_notification($conn, $user_id, "✏️ Supplier updated: $supplier_name");
	}
	header('Location: suppliers.php?updated=1'); exit;
}

// Now include header.php after all redirects are handled
include __DIR__ . '/includes/header.php';

// Fetch suppliers
$where_clause = ($user_role === 'admin') ? '' : "WHERE created_by = $user_id";
$rows = mysqli_query($conn, "SELECT s.*, 
	(SELECT COUNT(*) FROM expenses e WHERE e.description LIKE CONCAT('%', s.supplier_name, '%') AND e.created_by = s.created_by) AS order_count,
	(SELECT SUM(e.amount) FROM expenses e WHERE e.description LIKE CONCAT('%', s.supplier_name, '%') AND e.created_by = s.created_by) AS total_spent,
	(SELECT MAX(e.expense_date) FROM expenses e WHERE e.description LIKE CONCAT('%', s.supplier_name, '%') AND e.created_by = s.created_by) AS last_order_date
	FROM suppliers s $where_clause ORDER BY s.supplier_name");

// Update supplier stats from expenses
if ($rows && mysqli_num_rows($rows) > 0) {
	mysqli_data_seek($rows, 0);
	while($s = mysqli_fetch_assoc($rows)) {
		$supplier_id = $s['id'];
		$order_count = intval($s['order_count'] ?? 0);
		$total_spent = floatval($s['total_spent'] ?? 0);
		$last_order = $s['last_order_date'] ?? null;
		
		mysqli_query($conn, "UPDATE suppliers SET total_orders = $order_count, total_spent = $total_spent, last_order_date = " . ($last_order ? "'$last_order'" : 'NULL') . " WHERE id = $supplier_id");
	}
	mysqli_data_seek($rows, 0);
}

// Re-fetch with updated stats
$rows = mysqli_query($conn, "SELECT * FROM suppliers $where_clause ORDER BY supplier_name");

$success_msg = '';
$error_msg = '';
if (isset($_GET['success']) && $_GET['success'] == '1') {
	$success_msg = 'Supplier created successfully!';
}
if (isset($_GET['updated']) && $_GET['updated'] == '1') {
	$success_msg = 'Supplier updated successfully!';
}
if (isset($_GET['deleted']) && $_GET['deleted'] == '1') {
	$success_msg = 'Supplier deleted successfully!';
}
if (isset($_GET['error'])) {
	$error_msg = htmlspecialchars(urldecode($_GET['error']));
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

<div class="row g-3">
	<div class="col-lg-4">
		<div class="card shadow-sm">
			<div class="card-header bg-primary text-white">
				<h5 class="mb-0"><i class="bi bi-building me-2"></i>Add Supplier</h5>
			</div>
			<div class="card-body">
			<form method="post" action="">
				<input type="hidden" name="action" value="create">
				
				<div class="mb-3">
					<label class="form-label fw-semibold">Supplier Name <span class="text-danger">*</span></label>
					<input type="text" name="supplier_name" class="form-control" required autocomplete="off">
				</div>
				
				<div class="mb-3">
					<label class="form-label fw-semibold">Contact Person</label>
					<input type="text" name="contact_person" class="form-control" placeholder="e.g., Juan Dela Cruz">
				</div>
				
				<div class="row g-2">
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold">Email</label>
						<input type="email" name="email" class="form-control" placeholder="supplier@email.com">
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label fw-semibold">Phone</label>
						<input type="text" name="phone" class="form-control" placeholder="09123456789">
					</div>
				</div>
				
				<div class="mb-3">
					<label class="form-label fw-semibold">Category (Select Multiple)</label>
					<div class="border rounded p-3" style="max-height: 200px; overflow-y: auto;">
						<?php 
						$all_categories = ['Seed Supplier', 'Fertilizer Supplier', 'Feed Supplier', 'Pesticide Supplier', 'Equipment Supplier', 'Chemical Supplier', 'General Supplier'];
						foreach($all_categories as $cat):
						?>
						<div class="form-check mb-2">
							<input class="form-check-input category-checkbox" type="checkbox" name="category[]" value="<?php echo htmlspecialchars($cat); ?>" id="cat_<?php echo str_replace(' ', '_', strtolower($cat)); ?>" onchange="updateSelectedCategories()">
							<label class="form-check-label" for="cat_<?php echo str_replace(' ', '_', strtolower($cat)); ?>">
								<?php echo htmlspecialchars($cat); ?>
							</label>
						</div>
						<?php endforeach; ?>
					</div>
					<div id="selected_categories_display" class="mt-2" style="display: none;">
						<small class="text-muted d-block mb-1"><strong>Selected Categories:</strong></small>
						<div id="selected_categories_badges" class="d-flex flex-wrap gap-1"></div>
					</div>
				</div>
				
				<div class="mb-3">
					<label class="form-label fw-semibold">Address</label>
					<textarea name="address" class="form-control" rows="2" placeholder="Full address"></textarea>
				</div>
				
				
				<button type="submit" class="btn btn-primary w-100 btn-lg">
					<i class="bi bi-plus-circle me-1"></i>Add Supplier
				</button>
			</form>
			</div>
		</div>
	</div>
	<div class="col-lg-8">
		<div class="card shadow-sm">
			<div class="card-body">
				<h5 class="mb-3">Suppliers</h5>
				<div class="table-responsive">
					<table id="suppliersTable" class="table table-striped table-hover align-middle">
						<thead class="table-light">
							<tr>
								<th>ID</th>
								<th>Supplier Name</th>
								<th>Contact</th>
								<th>Category</th>
								<th>Orders</th>
								<th>Total Spent</th>
								<th>Last Order</th>
								<th>Status</th>
								<th>Actions</th>
							</tr>
						</thead>
						<tbody>
							<?php if ($rows && mysqli_num_rows($rows) > 0): 
								while ($r = mysqli_fetch_assoc($rows)): 
							?>
							<tr>
								<td><?php echo $r['id']; ?></td>
								<td><strong><?php echo htmlspecialchars($r['supplier_name']); ?></strong></td>
								<td>
									<?php if ($r['contact_person']): ?>
										<small><strong><?php echo htmlspecialchars($r['contact_person']); ?></strong></small><br>
									<?php endif; ?>
									<?php if ($r['address']): ?>
										<small class="text-muted"><i class="bi bi-geo-alt"></i> <?php echo htmlspecialchars($r['address']); ?></small><br>
									<?php endif; ?>
									<?php if ($r['phone']): ?>
										<small class="text-muted"><i class="bi bi-telephone"></i> <?php echo htmlspecialchars($r['phone']); ?></small><br>
									<?php endif; ?>
									<?php if ($r['email']): ?>
										<small class="text-muted"><i class="bi bi-envelope"></i> <?php echo htmlspecialchars($r['email']); ?></small>
									<?php endif; ?>
								</td>
								<td>
									<?php if ($r['category']): ?>
										<?php 
										$categories = array_map('trim', explode(',', $r['category']));
										foreach($categories as $cat): 
											if ($cat):
										?>
											<div class="mb-1">
												<span class="badge bg-info"><?php echo htmlspecialchars($cat); ?></span>
											</div>
										<?php 
											endif;
										endforeach; 
										?>
									<?php else: ?>
										<span class="text-muted">-</span>
									<?php endif; ?>
								</td>
								<td class="text-center">
									<span class="badge bg-secondary"><?php echo intval($r['total_orders'] ?? 0); ?></span>
								</td>
								<td class="text-end">
									<strong class="text-primary">₱<?php echo number_format(floatval($r['total_spent'] ?? 0), 2); ?></strong>
								</td>
								<td class="text-center">
									<?php if ($r['last_order_date']): ?>
										<small><?php echo date('M d, Y', strtotime($r['last_order_date'])); ?></small>
									<?php else: ?>
										<span class="text-muted">-</span>
									<?php endif; ?>
								</td>
								<td class="text-center">
									<?php if ($r['is_active']): ?>
										<span class="badge bg-success">Active</span>
									<?php else: ?>
										<span class="badge bg-secondary">Inactive</span>
									<?php endif; ?>
								</td>
								<td class="text-center">
									<div class="btn-group btn-group-sm" role="group">
										<button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#edit<?php echo $r['id']; ?>" title="Edit">
											<i class="bi bi-pencil"></i>
										</button>
										<a class="btn btn-outline-danger" href="?action=delete&id=<?php echo $r['id']; ?>" onclick="return confirm('Delete this supplier?')" title="Delete">
											<i class="bi bi-trash"></i>
										</a>
									</div>
								</td>
							</tr>
							<?php 
								endwhile; 
							else: ?>
							<tr><td colspan="9" class="text-center text-muted">No suppliers found.</td></tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
</div>

<?php
// Edit Modals
if ($rows && mysqli_num_rows($rows) > 0) {
	mysqli_data_seek($rows, 0);
	while($r = mysqli_fetch_assoc($rows)):
?>
<!-- Edit Modal -->
<div class="modal fade" id="edit<?php echo $r['id']; ?>" tabindex="-1">
	<div class="modal-dialog modal-lg">
		<div class="modal-content">
			<form method="post" action="">
				<div class="modal-header bg-primary text-white">
					<h5 class="modal-title"><i class="bi bi-pencil me-2"></i>Edit Supplier</h5>
					<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="action" value="update">
					<input type="hidden" name="id" value="<?php echo $r['id']; ?>">
					
					<div class="mb-3">
						<label class="form-label">Supplier Name <span class="text-danger">*</span></label>
						<input type="text" name="supplier_name" class="form-control" value="<?php echo htmlspecialchars($r['supplier_name']); ?>" required>
					</div>
					
					<div class="mb-3">
						<label class="form-label">Contact Person</label>
						<input type="text" name="contact_person" class="form-control" value="<?php echo htmlspecialchars($r['contact_person'] ?? ''); ?>" placeholder="e.g., Juan Dela Cruz">
					</div>
					
					<div class="row">
						<div class="col-md-6 mb-3">
							<label class="form-label">Email</label>
							<input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($r['email'] ?? ''); ?>" placeholder="supplier@email.com">
						</div>
						<div class="col-md-6 mb-3">
							<label class="form-label">Phone</label>
							<input type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($r['phone'] ?? ''); ?>" placeholder="09123456789">
						</div>
					</div>
					
					<div class="mb-3">
						<label class="form-label">Category (Select Multiple)</label>
						<div class="border rounded p-3" style="max-height: 200px; overflow-y: auto;">
							<?php 
							$selected_categories = [];
							if (!empty($r['category'])) {
								$selected_categories = array_map('trim', explode(',', $r['category']));
							}
							$all_categories = ['Seed Supplier', 'Fertilizer Supplier', 'Feed Supplier', 'Pesticide Supplier', 'Equipment Supplier', 'Chemical Supplier', 'General Supplier'];
							foreach($all_categories as $cat):
								$checked = in_array($cat, $selected_categories) ? 'checked' : '';
								$cat_id = 'edit_cat_' . str_replace(' ', '_', strtolower($cat)) . '_' . $r['id'];
							?>
							<div class="form-check mb-2">
								<input class="form-check-input category-checkbox-edit" type="checkbox" name="category[]" value="<?php echo htmlspecialchars($cat); ?>" id="<?php echo $cat_id; ?>" <?php echo $checked; ?> onchange="updateSelectedCategoriesEdit(<?php echo $r['id']; ?>)">
								<label class="form-check-label" for="<?php echo $cat_id; ?>">
									<?php echo htmlspecialchars($cat); ?>
								</label>
							</div>
							<?php endforeach; ?>
						</div>
						<div id="selected_categories_display_<?php echo $r['id']; ?>" class="mt-2" style="display: <?php echo !empty($selected_categories) ? 'block' : 'none'; ?>;">
							<small class="text-muted d-block mb-1"><strong>Selected Categories:</strong></small>
							<div id="selected_categories_badges_<?php echo $r['id']; ?>" class="d-flex flex-wrap gap-1">
								<?php foreach($selected_categories as $scat): ?>
								<span class="badge bg-info"><?php echo htmlspecialchars($scat); ?></span>
								<?php endforeach; ?>
							</div>
						</div>
					</div>
					
					<div class="mb-3">
						<label class="form-label">Address</label>
						<textarea name="address" class="form-control" rows="2" placeholder="Full address"><?php echo htmlspecialchars($r['address'] ?? ''); ?></textarea>
					</div>
					
					
					<div class="mb-3">
						<div class="form-check">
							<input class="form-check-input" type="checkbox" name="is_active" id="is_active_<?php echo $r['id']; ?>" <?php echo ($r['is_active'] ?? 1) ? 'checked' : ''; ?>>
							<label class="form-check-label" for="is_active_<?php echo $r['id']; ?>">
								Active Supplier
							</label>
						</div>
					</div>
					
					<div class="alert alert-info">
						<strong>Performance:</strong><br>
						Total Orders: <strong><?php echo intval($r['total_orders'] ?? 0); ?></strong><br>
						Total Spent: <strong>₱<?php echo number_format(floatval($r['total_spent'] ?? 0), 2); ?></strong><br>
						Last Order: <strong><?php echo $r['last_order_date'] ? date('M d, Y', strtotime($r['last_order_date'])) : 'Never'; ?></strong>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
					<button type="submit" class="btn btn-primary">
						<i class="bi bi-check-circle me-1"></i>Save Changes
					</button>
				</div>
			</form>
		</div>
	</div>
</div>
<?php 
	endwhile;
	mysqli_data_seek($rows, 0);
}
?>

<script>
function updateSelectedCategoriesEdit(modalId) {
	const modal = document.getElementById('edit' + modalId);
	if (!modal) return;
	
	const checkboxes = modal.querySelectorAll('.category-checkbox-edit:checked');
	const displayDiv = document.getElementById('selected_categories_display_' + modalId);
	const badgesDiv = document.getElementById('selected_categories_badges_' + modalId);
	
	if (!displayDiv || !badgesDiv) return;
	
	if (checkboxes.length > 0) {
		displayDiv.style.display = 'block';
		badgesDiv.innerHTML = '';
		checkboxes.forEach(cb => {
			const badge = document.createElement('span');
			badge.className = 'badge bg-info me-1 mb-1';
			badge.textContent = cb.value;
			badgesDiv.appendChild(badge);
		});
	} else {
		displayDiv.style.display = 'none';
	}
}
function updateSelectedCategories() {
	const checkboxes = document.querySelectorAll('.category-checkbox:checked');
	const displayDiv = document.getElementById('selected_categories_display');
	const badgesDiv = document.getElementById('selected_categories_badges');
	
	if (checkboxes.length > 0) {
		displayDiv.style.display = 'block';
		badgesDiv.innerHTML = '';
		checkboxes.forEach(cb => {
			const badge = document.createElement('span');
			badge.className = 'badge bg-info me-1 mb-1';
			badge.textContent = cb.value;
			badgesDiv.appendChild(badge);
		});
	} else {
		displayDiv.style.display = 'none';
	}
}

document.addEventListener('DOMContentLoaded', function() {
	initDataTable('#suppliersTable');
	
	// Initialize selected categories display on page load
	updateSelectedCategories();
	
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

