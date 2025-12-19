<?php
include __DIR__ . '/includes/header.php';

$user_id = intval($_SESSION['user_id']);
$user_role = $_SESSION['user_role'] ?? 'user';
$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$input_name = mysqli_real_escape_string($conn, trim($_POST['input_name'] ?? ''));
	$category = mysqli_real_escape_string($conn, $_POST['category'] ?? 'other');
	$quantity = floatval($_POST['quantity'] ?? 0);
	$unit = mysqli_real_escape_string($conn, trim($_POST['unit'] ?? 'kg'));
	$cost_per_unit = !empty($_POST['cost_per_unit']) ? floatval($_POST['cost_per_unit']) : null;
	$supplier = mysqli_real_escape_string($conn, trim($_POST['supplier'] ?? ''));
	$date_purchased = !empty($_POST['date_purchased']) ? mysqli_real_escape_string($conn, $_POST['date_purchased']) : null;
	$date_used = !empty($_POST['date_used']) ? mysqli_real_escape_string($conn, $_POST['date_used']) : null;
	$usage_notes = mysqli_real_escape_string($conn, trim($_POST['usage_notes'] ?? ''));
	
	if ($input_name !== '' && $quantity > 0) {
		$stmt = mysqli_prepare($conn, "INSERT INTO farm_inputs (input_name, category, quantity, unit, cost_per_unit, supplier, date_purchased, date_used, usage_notes, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
		mysqli_stmt_bind_param($stmt, 'ssdssdsssi', $input_name, $category, $quantity, $unit, $cost_per_unit, $supplier, $date_purchased, $date_used, $usage_notes, $user_id);
		mysqli_stmt_execute($stmt);
		$new_id = mysqli_insert_id($conn);
		mysqli_stmt_close($stmt);
		
		log_audit($conn, $user_id, 'CREATE', 'farm_inputs', $new_id, "Created input: $input_name");
		log_cloud_sync($conn, 'insert', 'farm_inputs', $new_id, 'pending');
		
		// Try to deduct from inventory if matching item exists
		$inventory_match = mysqli_query($conn, "
			SELECT id, quantity FROM inventory 
			WHERE (item_name LIKE '%" . mysqli_real_escape_string($conn, $input_name) . "%' 
			OR category LIKE '%" . mysqli_real_escape_string($conn, $category) . "%')
			AND quantity > 0
			LIMIT 1
		");
		if ($inventory_match && mysqli_num_rows($inventory_match) > 0) {
			$inv = mysqli_fetch_assoc($inventory_match);
			$deduct_qty = min($quantity, intval($inv['quantity']));
			$new_qty = max(0, intval($inv['quantity']) - $deduct_qty);
			mysqli_query($conn, "UPDATE inventory SET quantity = $new_qty, updated_at = NOW() WHERE id = {$inv['id']}");
			
			// Track usage
			$today = date('Y-m-d');
			mysqli_query($conn, "
				INSERT INTO inventory_usage (inventory_id, quantity_used, usage_type, related_farm_input_id, usage_date, usage_notes, created_by, created_at)
				VALUES ({$inv['id']}, $deduct_qty, 'farm_input', $new_id, '$today', 'Farm input: " . mysqli_real_escape_string($conn, $input_name) . "', $user_id, NOW())
			");
		}
	}
	header('Location: farm_inputs.php');
	exit;
}

if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$id = intval($_POST['id'] ?? 0);
	$input_name = mysqli_real_escape_string($conn, trim($_POST['input_name'] ?? ''));
	$category = mysqli_real_escape_string($conn, $_POST['category'] ?? 'other');
	$quantity = floatval($_POST['quantity'] ?? 0);
	$unit = mysqli_real_escape_string($conn, trim($_POST['unit'] ?? 'kg'));
	$cost_per_unit = !empty($_POST['cost_per_unit']) ? floatval($_POST['cost_per_unit']) : null;
	$supplier = mysqli_real_escape_string($conn, trim($_POST['supplier'] ?? ''));
	$date_purchased = !empty($_POST['date_purchased']) ? mysqli_real_escape_string($conn, $_POST['date_purchased']) : null;
	$date_used = !empty($_POST['date_used']) ? mysqli_real_escape_string($conn, $_POST['date_used']) : null;
	$usage_notes = mysqli_real_escape_string($conn, trim($_POST['usage_notes'] ?? ''));
	
	if ($id > 0 && $input_name !== '') {
		$check = mysqli_query($conn, "SELECT created_by FROM farm_inputs WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				$stmt = mysqli_prepare($conn, "UPDATE farm_inputs SET input_name=?, category=?, quantity=?, unit=?, cost_per_unit=?, supplier=?, date_purchased=?, date_used=?, usage_notes=? WHERE id=?");
				mysqli_stmt_bind_param($stmt, 'ssdssdsssi', $input_name, $category, $quantity, $unit, $cost_per_unit, $supplier, $date_purchased, $date_used, $usage_notes, $id);
				mysqli_stmt_execute($stmt);
				mysqli_stmt_close($stmt);
				
				log_audit($conn, $user_id, 'UPDATE', 'farm_inputs', $id, "Updated input: $input_name");
				log_cloud_sync($conn, 'update', 'farm_inputs', $id, 'pending');
			}
		}
	}
	header('Location: farm_inputs.php');
	exit;
}

if ($action === 'delete') {
	$id = intval($_GET['id'] ?? 0);
	if ($id > 0) {
		$check = mysqli_query($conn, "SELECT created_by, input_name FROM farm_inputs WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			if ($row['created_by'] == $user_id || $user_role === 'admin') {
				mysqli_query($conn, "DELETE FROM farm_inputs WHERE id=$id");
				log_audit($conn, $user_id, 'DELETE', 'farm_inputs', $id, "Deleted input: {$row['input_name']}");
			}
		}
	}
	header('Location: farm_inputs.php');
	exit;
}

if ($user_role === 'admin') {
	$rows = mysqli_query($conn, "SELECT f.*, u.name AS farmer_name FROM farm_inputs f LEFT JOIN users u ON f.created_by = u.id ORDER BY f.id DESC");
} else {
	$rows = mysqli_query($conn, "SELECT * FROM farm_inputs WHERE created_by=$user_id ORDER BY id DESC");
}
?>
<div class="row g-3">
	<div class="col-lg-4">
		<div class="form-section shadow-sm">
			<h5 class="mb-3"><i class="bi bi-box-seam me-1"></i>Add Farm Input</h5>
			<form method="post" action="">
				<input type="hidden" name="action" value="create">
				<div class="mb-2">
					<label class="form-label">Input Name *</label>
					<input type="text" name="input_name" class="form-control" required placeholder="e.g., Urea, Chicken Feed">
				</div>
				<div class="mb-2">
					<label class="form-label">Category *</label>
					<select class="form-select" name="category" required>
						<option value="fertilizer">Fertilizer</option>
						<option value="feed">Feed</option>
						<option value="seed">Seed</option>
						<option value="pesticide">Pesticide</option>
						<option value="tool">Tool</option>
						<option value="other">Other</option>
					</select>
				</div>
				<div class="row">
					<div class="col-md-6 mb-2">
						<label class="form-label">Quantity *</label>
						<input type="number" step="0.01" name="quantity" class="form-control" value="0" required>
					</div>
					<div class="col-md-6 mb-2">
						<label class="form-label">Unit</label>
						<input type="text" name="unit" class="form-control" value="kg" placeholder="kg, bags, pcs">
					</div>
				</div>
				<div class="mb-2">
					<label class="form-label">Cost per Unit (₱)</label>
					<input type="number" step="0.01" name="cost_per_unit" class="form-control">
				</div>
				<div class="mb-2">
					<label class="form-label">Supplier</label>
					<input type="text" name="supplier" class="form-control" placeholder="Supplier name">
				</div>
				<div class="row">
					<div class="col-md-6 mb-2">
						<label class="form-label">Date Purchased</label>
						<input type="date" name="date_purchased" class="form-control">
					</div>
					<div class="col-md-6 mb-2">
						<label class="form-label">Date Used</label>
						<input type="date" name="date_used" class="form-control">
					</div>
				</div>
				<div class="mb-3">
					<label class="form-label">Usage Notes</label>
					<textarea name="usage_notes" class="form-control" rows="2"></textarea>
				</div>
				<button class="btn btn-success w-100">Add Input</button>
			</form>
		</div>
	</div>
	<div class="col-lg-8">
		<div class="card shadow-sm">
			<div class="card-body">
				<h5 class="mb-3">Farm Inputs & Resources</h5>
				<div class="table-responsive">
					<table id="inputsTable" class="table table-striped align-middle">
						<thead>
							<tr>
								<th>ID</th><th>Input Name</th><th>Category</th><th>Quantity</th><th>Unit</th><th>Cost/Unit</th><th>Supplier</th>
								<?php if ($user_role === 'admin'): ?><th>Farmer</th><?php endif; ?>
								<th>Actions</th>
							</tr>
						</thead>
						<tbody>
							<?php if ($rows && mysqli_num_rows($rows) > 0): 
								while($r = mysqli_fetch_assoc($rows)): ?>
							<tr>
								<td><?php echo $r['id']; ?></td>
								<td><?php echo htmlspecialchars($r['input_name']); ?></td>
								<td><span class="badge bg-info"><?php echo ucfirst($r['category']); ?></span></td>
								<td><?php echo htmlspecialchars($r['quantity']); ?></td>
								<td><?php echo htmlspecialchars($r['unit']); ?></td>
								<td><?php echo $r['cost_per_unit'] ? '₱ ' . number_format($r['cost_per_unit'], 2) : '-'; ?></td>
								<td><?php echo htmlspecialchars($r['supplier'] ?? '-'); ?></td>
								<?php if ($user_role === 'admin'): ?><td><?php echo htmlspecialchars($r['farmer_name'] ?? '-'); ?></td><?php endif; ?>
								<td>
									<button class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#edit<?php echo $r['id']; ?>">Edit</button>
									<a class="btn btn-sm btn-outline-danger" href="?action=delete&id=<?php echo $r['id']; ?>" onclick="return confirm('Delete this input?')">Delete</a>
								</td>
							</tr>
							<?php endwhile; else: ?>
							<tr><td colspan="<?php echo $user_role === 'admin' ? '9' : '8'; ?>" class="text-center text-muted">No farm inputs found.</td></tr>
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
			<form method="post" action="">
				<div class="modal-header"><h5 class="modal-title">Edit Farm Input</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
				<div class="modal-body">
					<input type="hidden" name="action" value="update">
					<input type="hidden" name="id" value="<?php echo $r['id']; ?>">
					<div class="row">
						<div class="col-md-6 mb-2"><label class="form-label">Input Name</label><input type="text" name="input_name" class="form-control" value="<?php echo htmlspecialchars($r['input_name']); ?>" required></div>
						<div class="col-md-6 mb-2"><label class="form-label">Category</label><select class="form-select" name="category">
							<option value="fertilizer" <?php echo $r['category']==='fertilizer'?'selected':''; ?>>Fertilizer</option>
							<option value="feed" <?php echo $r['category']==='feed'?'selected':''; ?>>Feed</option>
							<option value="seed" <?php echo $r['category']==='seed'?'selected':''; ?>>Seed</option>
							<option value="pesticide" <?php echo $r['category']==='pesticide'?'selected':''; ?>>Pesticide</option>
							<option value="tool" <?php echo $r['category']==='tool'?'selected':''; ?>>Tool</option>
							<option value="other" <?php echo $r['category']==='other'?'selected':''; ?>>Other</option>
						</select></div>
					</div>
					<div class="row">
						<div class="col-md-4 mb-2"><label class="form-label">Quantity</label><input type="number" step="0.01" name="quantity" class="form-control" value="<?php echo htmlspecialchars($r['quantity']); ?>" required></div>
						<div class="col-md-4 mb-2"><label class="form-label">Unit</label><input type="text" name="unit" class="form-control" value="<?php echo htmlspecialchars($r['unit']); ?>"></div>
						<div class="col-md-4 mb-2"><label class="form-label">Cost/Unit (₱)</label><input type="number" step="0.01" name="cost_per_unit" class="form-control" value="<?php echo htmlspecialchars($r['cost_per_unit'] ?? ''); ?>"></div>
					</div>
					<div class="mb-2"><label class="form-label">Supplier</label><input type="text" name="supplier" class="form-control" value="<?php echo htmlspecialchars($r['supplier'] ?? ''); ?>"></div>
					<div class="row">
						<div class="col-md-6 mb-2"><label class="form-label">Date Purchased</label><input type="date" name="date_purchased" class="form-control" value="<?php echo htmlspecialchars($r['date_purchased'] ?? ''); ?>"></div>
						<div class="col-md-6 mb-2"><label class="form-label">Date Used</label><input type="date" name="date_used" class="form-control" value="<?php echo htmlspecialchars($r['date_used'] ?? ''); ?>"></div>
					</div>
					<div class="mb-2"><label class="form-label">Usage Notes</label><textarea name="usage_notes" class="form-control" rows="2"><?php echo htmlspecialchars($r['usage_notes'] ?? ''); ?></textarea></div>
				</div>
				<div class="modal-footer"><button class="btn btn-success">Save</button></div>
			</form>
		</div>
	</div>
</div>
<?php
	endwhile;
}
?>
<script>document.addEventListener('DOMContentLoaded',()=>{initDataTable('#inputsTable');});</script>
<?php include __DIR__ . '/includes/footer.php'; ?>

