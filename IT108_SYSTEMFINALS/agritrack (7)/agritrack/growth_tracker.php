<?php
include __DIR__ . '/includes/header.php';

$user_id = intval($_SESSION['user_id']);
$user_role = $_SESSION['user_role'] ?? 'user';
$filter = $_GET['filter'] ?? 'all'; // all, crops, livestock

// Fetch crops with growth tracking
$crops_query = "SELECT c.*, 
		DATEDIFF(COALESCE(c.harvest_date, CURDATE()), c.planting_date) AS total_days,
		DATEDIFF(CURDATE(), c.planting_date) AS days_since_planting
	FROM crops c
	WHERE c.created_by = $user_id
	AND c.planting_date IS NOT NULL
	ORDER BY c.planting_date DESC";

if ($user_role === 'admin') {
	$crops_query = str_replace("WHERE c.created_by = $user_id", "", $crops_query);
}

$crops = mysqli_query($conn, $crops_query);

// Fetch livestock with weight tracking
$livestock_query = "SELECT l.*, 
		DATEDIFF(CURDATE(), COALESCE(l.birth_date, l.created_at)) AS age_days
	FROM livestock l
	WHERE l.created_by = $user_id
	AND l.health_status != 'deceased'
	ORDER BY l.created_at DESC";

if ($user_role === 'admin') {
	$livestock_query = str_replace("WHERE l.created_by = $user_id", "", $livestock_query);
}

$livestock = mysqli_query($conn, $livestock_query);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
	<h4 class="mb-0"><i class="bi bi-graph-up-arrow me-2"></i>Growth Tracker</h4>
	<div>
		<a href="?filter=all" class="btn btn-sm btn-<?php echo $filter === 'all' ? 'success' : 'outline-success'; ?>">All</a>
		<a href="?filter=crops" class="btn btn-sm btn-<?php echo $filter === 'crops' ? 'success' : 'outline-success'; ?>">Crops</a>
		<a href="?filter=livestock" class="btn btn-sm btn-<?php echo $filter === 'livestock' ? 'success' : 'outline-success'; ?>">Livestock</a>
	</div>
</div>

<?php if ($filter === 'all' || $filter === 'crops'): ?>
<div class="card shadow-sm mb-4">
	<div class="card-header bg-white">
		<h5 class="mb-0"><i class="bi bi-flower1 me-2"></i>Crop Growth Progress</h5>
	</div>
	<div class="card-body">
		<?php if ($crops && mysqli_num_rows($crops) > 0): ?>
		<div class="table-responsive">
			<table class="table table-hover">
				<thead>
					<tr>
						<th>Crop Name</th>
						<th>Variety</th>
						<th>Planting Date</th>
						<th>Harvest Date</th>
						<th>Growth Stage</th>
						<th>Progress</th>
						<th>Days Since Planting</th>
						<th>Status</th>
					</tr>
				</thead>
				<tbody>
					<?php while ($crop = mysqli_fetch_assoc($crops)): 
						$growth = get_crop_growth_stage($crop['planting_date'], $crop['harvest_date']);
						$progress = $growth['progress'] ?? 0;
						$stage = $growth['stage'] ?? 'unknown';
						$days = $growth['days'] ?? 0;
					?>
					<tr>
						<td><strong><?php echo htmlspecialchars($crop['crop_name']); ?></strong></td>
						<td><?php echo htmlspecialchars($crop['variety'] ?? 'N/A'); ?></td>
						<td><?php echo date('M d, Y', strtotime($crop['planting_date'])); ?></td>
						<td><?php echo $crop['harvest_date'] ? date('M d, Y', strtotime($crop['harvest_date'])) : 'Not set'; ?></td>
						<td>
							<span class="badge bg-<?php 
								echo $stage === 'harvested' ? 'success' : 
									($stage === 'mature' ? 'success' : 
									($stage === 'flowering' ? 'warning' : 
									($stage === 'vegetative' ? 'primary' : 'secondary'))); 
							?>" style="font-weight: 600; padding: 0.4rem 0.7rem;">
								<?php echo ucfirst($stage); ?>
							</span>
						</td>
						<td>
							<div class="progress" style="height: 25px;">
								<div class="progress-bar progress-bar-striped progress-bar-animated bg-<?php 
									echo $progress >= 80 ? 'success' : 
										($progress >= 50 ? 'info' : 
										($progress >= 25 ? 'warning' : 'primary')); 
								?>" role="progressbar" style="width: <?php echo min(100, max(0, $progress)); ?>%">
									<?php echo number_format($progress, 1); ?>%
								</div>
							</div>
						</td>
						<td><?php echo $days; ?> days</td>
						<td>
							<span class="badge bg-<?php 
								echo $crop['status'] === 'harvested' ? 'success' : 
									($crop['status'] === 'growing' ? 'primary' : 
									($crop['status'] === 'failed' ? 'danger' : 'secondary')); 
							?>">
								<?php echo ucfirst($crop['status']); ?>
							</span>
						</td>
					</tr>
					<?php endwhile; ?>
				</tbody>
			</table>
		</div>
		<?php else: ?>
		<p class="text-muted text-center py-4">No crop records with planting dates found.</p>
		<?php endif; ?>
	</div>
</div>
<?php endif; ?>

<?php if ($filter === 'all' || $filter === 'livestock'): ?>
<div class="card shadow-sm">
	<div class="card-header bg-white">
		<h5 class="mb-0"><i class="bi bi-piggy-bank me-2"></i>Livestock Weight Progress</h5>
	</div>
	<div class="card-body">
		<?php if ($livestock && mysqli_num_rows($livestock) > 0): ?>
		<div class="table-responsive">
			<table class="table table-hover">
				<thead>
					<tr>
						<th>Livestock Type</th>
						<th>Breed</th>
						<th>Quantity</th>
						<th>Birth Date</th>
						<th>Age (Days)</th>
						<th>Current Weight (kg)</th>
						<th>Health Status</th>
						<th>Last Updated</th>
					</tr>
				</thead>
				<tbody>
					<?php while ($l = mysqli_fetch_assoc($livestock)): 
						$age_days = $l['age_days'] ?? $l['age_days'] ?? 0;
						$weight = $l['weight_kg'] ?? 0;
					?>
					<tr>
						<td><strong><?php echo htmlspecialchars($l['livestock_type']); ?></strong></td>
						<td><?php echo htmlspecialchars($l['breed'] ?? 'N/A'); ?></td>
						<td><?php echo $l['quantity']; ?></td>
						<td><?php echo $l['birth_date'] ? date('M d, Y', strtotime($l['birth_date'])) : 'Not set'; ?></td>
						<td><?php echo $age_days; ?> days</td>
						<td>
							<?php if ($weight > 0): ?>
								<strong class="text-success"><?php echo number_format($weight, 2); ?> kg</strong>
							<?php else: ?>
								<span class="text-muted">Not recorded</span>
							<?php endif; ?>
						</td>
						<td>
							<span class="badge bg-<?php 
								echo $l['health_status'] === 'healthy' ? 'success' : 
									($l['health_status'] === 'sick' ? 'danger' : 
									($l['health_status'] === 'recovered' ? 'warning' : 'secondary')); 
							?>">
								<?php echo ucfirst($l['health_status']); ?>
							</span>
						</td>
						<td><?php echo $l['updated_at'] ? date('M d, Y', strtotime($l['updated_at'])) : date('M d, Y', strtotime($l['created_at'])); ?></td>
					</tr>
					<?php endwhile; ?>
				</tbody>
			</table>
		</div>
		<?php else: ?>
		<p class="text-muted text-center py-4">No livestock records found.</p>
		<?php endif; ?>
	</div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>

