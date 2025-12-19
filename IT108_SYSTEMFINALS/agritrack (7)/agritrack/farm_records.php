<?php
include __DIR__ . '/includes/header.php';

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$record_type = trim($_POST['record_type'] ?? 'crop');
	$item_name = trim($_POST['item_name'] ?? '');
	$planting_date = trim($_POST['planting_date'] ?? '');
	$livestock_type = trim($_POST['livestock_type'] ?? '');
	$age = trim($_POST['age'] ?? '');
	if ($age !== '' && !is_numeric($age)) { $age = ''; }
	$condition_note = trim($_POST['condition_note'] ?? '');
	$harvest_date = trim($_POST['harvest_date'] ?? '');
	$yield_kg = trim($_POST['yield_kg'] ?? '');
	if ($yield_kg !== '' && !is_numeric($yield_kg)) { $yield_kg = ''; }
	$survival_rate = trim($_POST['survival_rate'] ?? '');
	if ($survival_rate !== '' && !is_numeric($survival_rate)) { $survival_rate = ''; }
	$uid = intval($_SESSION['user_id']);
	if ($item_name !== '') {
		$stmt = mysqli_prepare($conn, "INSERT INTO farm_records (record_type,item_name,planting_date,livestock_type,age,condition_note,harvest_date,yield_kg,survival_rate,created_by,created_at)
			VALUES (?, ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), ?, NOW())");
		if ($stmt) {
			mysqli_stmt_bind_param($stmt, 'sssssssssi', $record_type, $item_name, $planting_date, $livestock_type, $age, $condition_note, $harvest_date, $yield_kg, $survival_rate, $uid);
			mysqli_stmt_execute($stmt);
			mysqli_stmt_close($stmt);
		}
	}
	header('Location: farm_records.php');
	exit;
}

if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$id = intval($_POST['id'] ?? 0);
	$record_type = trim($_POST['record_type'] ?? 'crop');
	$item_name = trim($_POST['item_name'] ?? '');
	$planting_date = trim($_POST['planting_date'] ?? '');
	$livestock_type = trim($_POST['livestock_type'] ?? '');
	$age = trim($_POST['age'] ?? '');
	if ($age !== '' && !is_numeric($age)) { $age = ''; }
	$condition_note = trim($_POST['condition_note'] ?? '');
	$harvest_date = trim($_POST['harvest_date'] ?? '');
	$yield_kg = trim($_POST['yield_kg'] ?? '');
	if ($yield_kg !== '' && !is_numeric($yield_kg)) { $yield_kg = ''; }
	$survival_rate = trim($_POST['survival_rate'] ?? '');
	if ($survival_rate !== '' && !is_numeric($survival_rate)) { $survival_rate = ''; }
	if ($id > 0) {
		$stmt = mysqli_prepare($conn, "UPDATE farm_records SET record_type=?, item_name=?, planting_date=NULLIF(?, ''), livestock_type=NULLIF(?, ''), age=NULLIF(?, ''), condition_note=NULLIF(?, ''), harvest_date=NULLIF(?, ''), yield_kg=NULLIF(?, ''), survival_rate=NULLIF(?, '') WHERE id=?");
		if ($stmt) {
			mysqli_stmt_bind_param($stmt, 'sssssssssi', $record_type, $item_name, $planting_date, $livestock_type, $age, $condition_note, $harvest_date, $yield_kg, $survival_rate, $id);
			mysqli_stmt_execute($stmt);
			mysqli_stmt_close($stmt);
		}
	}
	header('Location: farm_records.php');
	exit;
}

if ($action === 'delete') {
	$id = intval($_GET['id'] ?? 0);
	if ($id > 0) {
		$stmt = mysqli_prepare($conn, "DELETE FROM farm_records WHERE id=?");
		if ($stmt) {
			mysqli_stmt_bind_param($stmt, 'i', $id);
			mysqli_stmt_execute($stmt);
			mysqli_stmt_close($stmt);
		}
	}
	header('Location: farm_records.php');
	exit;
}

$rows = mysqli_query($conn, "SELECT * FROM farm_records ORDER BY id DESC");
?>
<div class="row g-3">
	<div class="col-lg-4">
		<div class="form-section shadow-sm">
			<h5 class="mb-3">Add Farm Record</h5>
			<form method="post" action="">
				<input type="hidden" name="action" value="create">
				<div class="mb-2">
					<label class="form-label">Type</label>
					<select class="form-select" name="record_type">
						<option value="crop">Crop</option>
						<option value="livestock">Livestock</option>
					</select>
				</div>
				<div class="mb-2">
					<label class="form-label">Item Name</label>
					<input type="text" name="item_name" class="form-control" required>
				</div>
				<div class="row">
					<div class="col-md-6 mb-2">
						<label class="form-label">Planting Date</label>
						<input type="date" name="planting_date" class="form-control">
					</div>
					<div class="col-md-6 mb-2">
						<label class="form-label">Harvest Date</label>
						<input type="date" name="harvest_date" class="form-control">
					</div>
				</div>
				<div class="row">
					<div class="col-md-6 mb-2">
						<label class="form-label">Livestock Type</label>
						<input type="text" name="livestock_type" class="form-control" placeholder="e.g., Broiler">
					</div>
					<div class="col-md-6 mb-2">
						<label class="form-label">Age (days)</label>
						<input type="number" name="age" class="form-control">
					</div>
				</div>
				<div class="mb-2">
					<label class="form-label">Condition</label>
					<input type="text" name="condition_note" class="form-control" placeholder="Healthy, Sick, etc.">
				</div>
				<div class="row">
					<div class="col-md-6 mb-2">
						<label class="form-label">Yield (kg)</label>
						<input type="number" step="0.01" name="yield_kg" class="form-control">
					</div>
					<div class="col-md-6 mb-3">
						<label class="form-label">Survival Rate (%)</label>
						<input type="number" step="0.01" name="survival_rate" class="form-control">
					</div>
				</div>
				<button class="btn btn-success w-100">Add Record</button>
			</form>
		</div>
	</div>
	<div class="col-lg-8">
		<div class="card shadow-sm">
			<div class="card-body">
				<h5 class="mb-3">All Records</h5>
				<div class="table-responsive">
					<table id="frTable" class="table table-striped align-middle">
						<thead>
							<tr>
								<th>ID</th><th>Type</th><th>Item</th><th>Planting</th><th>Harvest</th><th>Yield(kg)</th><th>Survival(%)</th><th>Actions</th>
							</tr>
						</thead>
						<tbody>
							<?php while ($r = $rows && mysqli_fetch_assoc($rows)): ?>
							<tr>
								<td><?php echo $r['id']; ?></td>
								<td><?php echo htmlspecialchars($r['record_type']); ?></td>
								<td><?php echo htmlspecialchars($r['item_name']); ?></td>
								<td><?php echo htmlspecialchars($r['planting_date']); ?></td>
								<td><?php echo htmlspecialchars($r['harvest_date']); ?></td>
								<td><?php echo htmlspecialchars($r['yield_kg']); ?></td>
								<td><?php echo htmlspecialchars($r['survival_rate']); ?></td>
								<td>
									<button class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#edit<?php echo $r['id']; ?>">Edit</button>
									<a class="btn btn-sm btn-outline-danger" href="?action=delete&id=<?php echo $r['id']; ?>" onclick="return confirm('Delete this record?')">Delete</a>
								</td>
							</tr>
							<div class="modal fade" id="edit<?php echo $r['id']; ?>" tabindex="-1">
								<div class="modal-dialog">
									<div class="modal-content">
										<form method="post" action="">
											<div class="modal-header"><h5 class="modal-title">Edit Record</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
											<div class="modal-body">
												<input type="hidden" name="action" value="update">
												<input type="hidden" name="id" value="<?php echo $r['id']; ?>">
												<div class="mb-2">
													<label class="form-label">Type</label>
													<select class="form-select" name="record_type">
														<option value="crop" <?php echo $r['record_type']==='crop'?'selected':''; ?>>Crop</option>
														<option value="livestock" <?php echo $r['record_type']==='livestock'?'selected':''; ?>>Livestock</option>
													</select>
												</div>
												<div class="mb-2">
													<label class="form-label">Item Name</label>
													<input type="text" name="item_name" class="form-control" value="<?php echo htmlspecialchars($r['item_name']); ?>" required>
												</div>
												<div class="row">
													<div class="col-md-6 mb-2">
														<label class="form-label">Planting Date</label>
														<input type="date" name="planting_date" class="form-control" value="<?php echo htmlspecialchars($r['planting_date']); ?>">
													</div>
													<div class="col-md-6 mb-2">
														<label class="form-label">Harvest Date</label>
														<input type="date" name="harvest_date" class="form-control" value="<?php echo htmlspecialchars($r['harvest_date']); ?>">
													</div>
												</div>
												<div class="row">
													<div class="col-md-6 mb-2">
														<label class="form-label">Livestock Type</label>
														<input type="text" name="livestock_type" class="form-control" value="<?php echo htmlspecialchars($r['livestock_type']); ?>">
													</div>
													<div class="col-md-6 mb-2">
														<label class="form-label">Age (days)</label>
														<input type="number" name="age" class="form-control" value="<?php echo htmlspecialchars($r['age']); ?>">
													</div>
												</div>
												<div class="mb-2">
													<label class="form-label">Condition</label>
													<input type="text" name="condition_note" class="form-control" value="<?php echo htmlspecialchars($r['condition_note']); ?>">
												</div>
												<div class="row">
													<div class="col-md-6 mb-2">
														<label class="form-label">Yield (kg)</label>
														<input type="number" step="0.01" name="yield_kg" class="form-control" value="<?php echo htmlspecialchars($r['yield_kg']); ?>">
													</div>
													<div class="col-md-6 mb-2">
														<label class="form-label">Survival Rate (%)</label>
														<input type="number" step="0.01" name="survival_rate" class="form-control" value="<?php echo htmlspecialchars($r['survival_rate']); ?>">
													</div>
												</div>
											</div>
											<div class="modal-footer"><button class="btn btn-success">Save</button></div>
										</form>
									</div>
								</div>
							</div>
							<?php endwhile; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{initDataTable('#frTable');});</script>
<?php include __DIR__ . '/includes/footer.php'; ?>


