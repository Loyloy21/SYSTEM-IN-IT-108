<?php
include __DIR__ . '/includes/header.php';

$user_id = intval($_SESSION['user_id']);
$user_role = $_SESSION['user_role'] ?? 'user';

// Only admin can access
if ($user_role !== 'admin') {
	header('Location: dashboard.php');
	exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$name = mysqli_real_escape_string($conn, trim($_POST['name'] ?? ''));
	$email = mysqli_real_escape_string($conn, trim($_POST['email'] ?? ''));
	$password = $_POST['password'] ?? '';
	$role = mysqli_real_escape_string($conn, $_POST['role'] ?? 'user');
	
	if ($name !== '' && $email !== '' && $password !== '') {
		$check = mysqli_query($conn, "SELECT id FROM users WHERE email='$email' LIMIT 1");
		if ($check && mysqli_num_rows($check) === 0) {
			$hash = password_hash($password, PASSWORD_DEFAULT);
			$stmt = mysqli_prepare($conn, "INSERT INTO users (name, email, password_hash, role, created_at) VALUES (?, ?, ?, ?, NOW())");
			mysqli_stmt_bind_param($stmt, 'ssss', $name, $email, $hash, $role);
			mysqli_stmt_execute($stmt);
			$new_id = mysqli_insert_id($conn);
			mysqli_stmt_close($stmt);
			
			log_audit($conn, $user_id, 'CREATE_USER', 'users', $new_id, "Created user: $name ($email)");
			create_notification($conn, $new_id, "Welcome to AgriTrack! Your account has been created.");
		}
	}
	header('Location: manage_users.php');
	exit;
}

if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$id = intval($_POST['id'] ?? 0);
	$name = mysqli_real_escape_string($conn, trim($_POST['name'] ?? ''));
	$email = mysqli_real_escape_string($conn, trim($_POST['email'] ?? ''));
	$role = mysqli_real_escape_string($conn, $_POST['role'] ?? 'user');
	$password = $_POST['password'] ?? '';
	
	if ($id > 0 && $id != $user_id && $name !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
		if ($password !== '') {
			$hash = password_hash($password, PASSWORD_DEFAULT);
			$stmt = mysqli_prepare($conn, "UPDATE users SET name=?, email=?, password_hash=?, role=? WHERE id=?");
			mysqli_stmt_bind_param($stmt, 'ssssi', $name, $email, $hash, $role, $id);
		} else {
			$stmt = mysqli_prepare($conn, "UPDATE users SET name=?, email=?, role=? WHERE id=?");
			mysqli_stmt_bind_param($stmt, 'sssi', $name, $email, $role, $id);
		}
		mysqli_stmt_execute($stmt);
		mysqli_stmt_close($stmt);
		
		log_audit($conn, $user_id, 'UPDATE_USER', 'users', $id, "Updated user: $name");
	}
	header('Location: manage_users.php');
	exit;
}

if ($action === 'delete') {
	$id = intval($_GET['id'] ?? 0);
	if ($id > 0 && $id != $user_id) {
		$check = mysqli_query($conn, "SELECT name, email FROM users WHERE id=$id");
		if ($check && ($row = mysqli_fetch_assoc($check))) {
			mysqli_query($conn, "DELETE FROM users WHERE id=$id");
			log_audit($conn, $user_id, 'DELETE_USER', 'users', $id, "Deleted user: {$row['name']} ({$row['email']})");
		}
	}
	header('Location: manage_users.php');
	exit;
}

// Pagination and Search
$search = trim($_GET['search'] ?? '');
$page = max(1, intval($_GET['page'] ?? 1));
$show_all = isset($_GET['show_all']) && $_GET['show_all'] == '1';
$per_page = $show_all ? 8000 : 50; // Show all or 50 per page
$offset = ($page - 1) * $per_page;

// Build WHERE clause for search
$where_clause = "1=1";
if ($search !== '') {
	// Search by ID (exact match) or name/email (LIKE)
	if (is_numeric($search)) {
		$search_id = intval($search);
		$where_clause = "u.id = $search_id";
	} else {
		$search_escaped = mysqli_real_escape_string($conn, $search);
		$where_clause = "(u.name LIKE '%$search_escaped%' OR u.email LIKE '%$search_escaped%')";
	}
}

// Get total count for pagination
$count_query = "SELECT COUNT(*) as total FROM users u WHERE $where_clause";
$count_result = mysqli_query($conn, $count_query);
$total_users = mysqli_fetch_assoc($count_result)['total'] ?? 0;
$total_pages = ceil($total_users / $per_page);

// Get users with pagination (simplified query - no heavy subqueries for performance)
$limit_clause = $show_all ? "" : "LIMIT $per_page OFFSET $offset";
$rows = mysqli_query($conn, "
	SELECT 
		u.id, 
		u.name, 
		u.email, 
		u.role, 
		u.created_at,
		u.last_login
	FROM users u
	WHERE $where_clause
	ORDER BY u.id ASC
	$limit_clause
");

// Get statistics only for displayed users (lazy loading)
$user_ids = [];
while ($row = mysqli_fetch_assoc($rows)) {
	$user_ids[] = $row['id'];
}
mysqli_data_seek($rows, 0); // Reset pointer

// Get statistics in batch (much faster)
$stats = [];
if (!empty($user_ids)) {
	$ids_str = implode(',', array_map('intval', $user_ids));
	
	// Get crop counts
	$crop_stats = mysqli_query($conn, "SELECT created_by, COUNT(*) as cnt FROM crops WHERE created_by IN ($ids_str) GROUP BY created_by");
	while ($s = mysqli_fetch_assoc($crop_stats)) {
		$stats[$s['created_by']]['crop_count'] = intval($s['cnt']);
	}
	
	// Get livestock counts
	$livestock_stats = mysqli_query($conn, "SELECT created_by, COUNT(*) as cnt FROM livestock WHERE created_by IN ($ids_str) GROUP BY created_by");
	while ($s = mysqli_fetch_assoc($livestock_stats)) {
		$stats[$s['created_by']]['livestock_count'] = intval($s['cnt']);
	}
	
	// Get sales totals
	$sales_stats = mysqli_query($conn, "SELECT created_by, COALESCE(SUM(quantity * price_per_unit), 0) as total FROM sales WHERE created_by IN ($ids_str) GROUP BY created_by");
	while ($s = mysqli_fetch_assoc($sales_stats)) {
		$stats[$s['created_by']]['total_sales'] = floatval($s['total']);
	}
	
	// Get today's activity
	$activity_stats = mysqli_query($conn, "SELECT user_id, COUNT(*) as cnt FROM audit_trail WHERE user_id IN ($ids_str) AND DATE(created_at) = CURDATE() GROUP BY user_id");
	while ($s = mysqli_fetch_assoc($activity_stats)) {
		$stats[$s['user_id']]['today_activity'] = intval($s['cnt']);
	}
}
?>
<div class="row g-3">
	<div class="col-lg-4">
		<div class="form-section shadow-sm">
			<h5 class="mb-3"><i class="bi bi-person-plus me-1"></i>Add New User</h5>
			<form method="post" action="">
				<input type="hidden" name="action" value="create">
				<div class="mb-2">
					<label class="form-label">Name *</label>
					<input type="text" name="name" class="form-control" required>
				</div>
				<div class="mb-2">
					<label class="form-label">Email *</label>
					<input type="email" name="email" class="form-control" required>
				</div>
				<div class="mb-2">
					<label class="form-label">Password *</label>
					<input type="password" name="password" class="form-control" required>
				</div>
				<div class="mb-3">
					<label class="form-label">Role *</label>
					<select class="form-select" name="role" required>
						<option value="user">Farmer</option>
						<option value="admin">Admin</option>
					</select>
				</div>
				<button class="btn btn-success w-100">Add User</button>
			</form>
		</div>
	</div>
	<div class="col-lg-8">
		<div class="card shadow-sm">
			<div class="card-body">
				<div class="d-flex justify-content-between align-items-center mb-3">
					<h5 class="mb-0">Manage Users</h5>
					<div class="text-muted small">
						Showing <?php echo number_format($offset + 1); ?>-<?php echo number_format(min($offset + $per_page, $total_users)); ?> 
						of <?php echo number_format($total_users); ?> users
					</div>
				</div>
				
				<!-- Search and Filter -->
				<div class="row mb-3">
					<div class="col-md-8">
						<form method="get" action="" class="d-flex gap-2">
							<input type="text" name="search" class="form-control" placeholder="Search by ID, Name, or Email..." value="<?php echo htmlspecialchars($search); ?>">
							<button type="submit" class="btn btn-primary">
								<i class="bi bi-search"></i> Search
							</button>
							<?php if ($search): ?>
								<a href="manage_users.php" class="btn btn-outline-secondary">
									<i class="bi bi-x-circle"></i> Clear
								</a>
							<?php endif; ?>
						</form>
					</div>
					<div class="col-md-4 text-end">
						<?php if (!$show_all && !$search): ?>
							<a href="?show_all=1" class="btn btn-success">
								<i class="bi bi-list-ul me-1"></i> Show All (1-<?php echo number_format($total_users); ?>)
							</a>
						<?php elseif ($show_all): ?>
							<a href="manage_users.php" class="btn btn-outline-secondary">
								<i class="bi bi-list-columns me-1"></i> Show Paginated (50 per page)
							</a>
						<?php endif; ?>
					</div>
				</div>
				<?php if (!$search): ?>
				<div class="alert alert-info mb-3">
					<i class="bi bi-info-circle me-2"></i>
					<strong>Display Mode:</strong> 
					<?php if ($show_all): ?>
						Showing <strong>ALL <?php echo number_format($total_users); ?> users</strong> (1-<?php echo number_format($total_users); ?>). 
						This may take a moment to load.
					<?php else: ?>
						Showing <strong>50 users per page</strong>. Use pagination to navigate or click "Show All" to see all users at once.
					<?php endif; ?>
				</div>
				<?php endif; ?>
				
				<div class="table-responsive">
					<table id="usersTable" class="table table-striped align-middle">
						<thead>
							<tr>
								<th>ID</th>
								<th>Name</th>
								<th>Email</th>
								<th>Role</th>
								<th>Statistics</th>
								<th>Last Login</th>
								<th>Status</th>
								<th>Actions</th>
							</tr>
						</thead>
						<tbody>
							<?php if ($rows && mysqli_num_rows($rows) > 0): while($r = mysqli_fetch_assoc($rows)): 
								$user_id_val = intval($r['id']);
								$crop_count = intval($stats[$user_id_val]['crop_count'] ?? 0);
								$livestock_count = intval($stats[$user_id_val]['livestock_count'] ?? 0);
								$total_sales = floatval($stats[$user_id_val]['total_sales'] ?? 0);
								$last_login = $r['last_login'] ?? null;
								$today_activity = intval($stats[$user_id_val]['today_activity'] ?? 0);
								
								// Determine status
								$status = 'inactive';
								$status_badge = 'secondary';
								$status_icon = 'bi-circle';
								if ($last_login) {
									$days_since_login = floor((time() - strtotime($last_login)) / 86400);
									if ($days_since_login <= 1) {
										$status = 'active';
										$status_badge = 'success';
										$status_icon = 'bi-check-circle';
									} elseif ($days_since_login <= 7) {
										$status = 'recent';
										$status_badge = 'info';
										$status_icon = 'bi-clock';
									} elseif ($days_since_login <= 30) {
										$status = 'inactive';
										$status_badge = 'warning';
										$status_icon = 'bi-exclamation-circle';
									} else {
										$status = 'very inactive';
										$status_badge = 'danger';
										$status_icon = 'bi-x-circle';
									}
								}
							?>
							<tr>
								<td><?php echo $r['id']; ?></td>
								<td>
									<strong><?php echo htmlspecialchars($r['name']); ?></strong>
									<?php if ($today_activity > 0): ?>
									<span class="badge bg-success ms-1" title="Active today"><i class="bi bi-lightning-charge"></i></span>
									<?php endif; ?>
								</td>
								<td><?php echo htmlspecialchars($r['email']); ?></td>
								<td><span class="badge bg-<?php echo $r['role']==='admin'?'danger':'success'; ?>"><?php echo ucfirst($r['role']); ?></span></td>
								<td>
									<div class="d-flex gap-2 flex-wrap">
										<span class="badge bg-info" title="Crops"><i class="bi bi-flower1 me-1"></i><?php echo $crop_count; ?></span>
										<span class="badge bg-primary" title="Livestock"><i class="bi bi-piggy-bank me-1"></i><?php echo $livestock_count; ?></span>
										<span class="badge bg-success" title="Total Sales">₱<?php echo number_format($total_sales, 0); ?></span>
									</div>
								</td>
								<td>
									<?php if ($last_login): ?>
										<small><?php echo date('M d, Y', strtotime($last_login)); ?></small><br>
										<small class="text-muted"><?php 
											$days_ago = floor((time() - strtotime($last_login)) / 86400);
											if ($days_ago == 0) echo 'Today';
											elseif ($days_ago == 1) echo 'Yesterday';
											else echo $days_ago . ' days ago';
										?></small>
									<?php else: ?>
										<span class="text-muted">Never</span>
									<?php endif; ?>
								</td>
								<td>
									<span class="badge bg-<?php echo $status_badge; ?>" title="<?php echo ucfirst($status); ?>">
										<i class="bi <?php echo $status_icon; ?> me-1"></i><?php echo ucfirst($status); ?>
									</span>
								</td>
								<td>
									<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#view<?php echo $r['id']; ?>" title="View Details">
										<i class="bi bi-eye"></i>
									</button>
									<button class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#edit<?php echo $r['id']; ?>">Edit</button>
									<?php if ($r['id'] != $user_id): ?>
									<a class="btn btn-sm btn-outline-danger" href="?action=delete&id=<?php echo $r['id']; ?>" onclick="return confirm('Delete user <?php echo htmlspecialchars($r['name']); ?>?')">Delete</a>
									<?php endif; ?>
								</td>
							</tr>
							
							<!-- View Details Modal -->
							<div class="modal fade" id="view<?php echo $r['id']; ?>" tabindex="-1">
								<div class="modal-dialog modal-lg">
									<div class="modal-content">
										<div class="modal-header bg-primary text-white">
											<h5 class="modal-title"><i class="bi bi-person-circle me-2"></i>User Details: <?php echo htmlspecialchars($r['name']); ?></h5>
											<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
										</div>
										<div class="modal-body">
											<div class="row mb-3">
												<div class="col-md-6">
													<label class="form-label fw-semibold text-muted">Name</label>
													<p class="fs-5 mb-0"><?php echo htmlspecialchars($r['name']); ?></p>
												</div>
												<div class="col-md-6">
													<label class="form-label fw-semibold text-muted">Email</label>
													<p class="fs-5 mb-0"><?php echo htmlspecialchars($r['email']); ?></p>
												</div>
											</div>
											<div class="row mb-3">
												<div class="col-md-6">
													<label class="form-label fw-semibold text-muted">Role</label>
													<p class="mb-0">
														<span class="badge bg-<?php echo $r['role']==='admin'?'danger':'success'; ?> fs-6">
															<?php echo ucfirst($r['role']); ?>
														</span>
													</p>
												</div>
												<div class="col-md-6">
													<label class="form-label fw-semibold text-muted">Account Created</label>
													<p class="fs-5 mb-0"><?php echo date('M d, Y', strtotime($r['created_at'])); ?></p>
												</div>
											</div>
											<div class="row mb-3">
												<div class="col-md-6">
													<label class="form-label fw-semibold text-muted">Last Login</label>
													<p class="fs-5 mb-0">
														<?php if ($last_login): ?>
															<?php echo date('M d, Y h:i A', strtotime($last_login)); ?>
															<br><small class="text-muted">
																<?php 
																	$days_ago = floor((time() - strtotime($last_login)) / 86400);
																	if ($days_ago == 0) echo 'Today';
																	elseif ($days_ago == 1) echo 'Yesterday';
																	else echo $days_ago . ' days ago';
																?>
															</small>
														<?php else: ?>
															<span class="text-muted">Never logged in</span>
														<?php endif; ?>
													</p>
												</div>
												<div class="col-md-6">
													<label class="form-label fw-semibold text-muted">Activity Status</label>
													<p class="mb-0">
														<span class="badge bg-<?php echo $status_badge; ?> fs-6">
															<i class="bi <?php echo $status_icon; ?> me-1"></i><?php echo ucfirst($status); ?>
														</span>
														<?php if ($today_activity > 0): ?>
														<br><small class="text-success mt-1 d-block"><i class="bi bi-lightning-charge"></i> <?php echo $today_activity; ?> activity today</small>
														<?php endif; ?>
													</p>
												</div>
											</div>
											<hr>
											<h6 class="mb-3"><i class="bi bi-bar-chart me-2"></i>User Statistics</h6>
											<div class="row">
												<div class="col-md-4 mb-3">
													<div class="card border-info">
														<div class="card-body text-center">
															<h3 class="text-info mb-0"><?php echo $crop_count; ?></h3>
															<small class="text-muted">Crops</small>
														</div>
													</div>
												</div>
												<div class="col-md-4 mb-3">
													<div class="card border-primary">
														<div class="card-body text-center">
															<h3 class="text-primary mb-0"><?php echo $livestock_count; ?></h3>
															<small class="text-muted">Livestock</small>
														</div>
													</div>
												</div>
												<div class="col-md-4 mb-3">
													<div class="card border-success">
														<div class="card-body text-center">
															<h3 class="text-success mb-0">₱<?php echo number_format($total_sales, 2); ?></h3>
															<small class="text-muted">Total Sales</small>
														</div>
													</div>
												</div>
											</div>
										</div>
										<div class="modal-footer">
											<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
											<button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#edit<?php echo $r['id']; ?>" data-bs-dismiss="modal">Edit User</button>
										</div>
									</div>
								</div>
							</div>
							<div class="modal fade" id="edit<?php echo $r['id']; ?>" tabindex="-1">
								<div class="modal-dialog">
									<div class="modal-content">
										<form method="post" action="">
											<div class="modal-header"><h5 class="modal-title">Edit User</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
											<div class="modal-body">
												<input type="hidden" name="action" value="update">
												<input type="hidden" name="id" value="<?php echo $r['id']; ?>">
												<div class="mb-2"><label class="form-label">Name</label><input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($r['name']); ?>" required></div>
												<div class="mb-2"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($r['email']); ?>" required></div>
												<div class="mb-2"><label class="form-label">Password (leave blank to keep current)</label><input type="password" name="password" class="form-control"></div>
												<div class="mb-2"><label class="form-label">Role</label><select class="form-select" name="role">
													<option value="user" <?php echo $r['role']==='user'?'selected':''; ?>>Farmer</option>
													<option value="admin" <?php echo $r['role']==='admin'?'selected':''; ?>>Admin</option>
												</select></div>
											</div>
											<div class="modal-footer"><button class="btn btn-success">Save</button></div>
										</form>
									</div>
								</div>
							</div>
							<?php endwhile; else: ?>
							<tr><td colspan="8" class="text-center text-muted">No users found.</td></tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
				
				<!-- Pagination -->
				<?php if ($total_pages > 1 && !$show_all): ?>
				<nav aria-label="User pagination" class="mt-3">
					<ul class="pagination justify-content-center">
						<li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
							<a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>">
								<i class="bi bi-chevron-left"></i> Previous
							</a>
						</li>
						
						<?php
						// Show page numbers
						$start_page = max(1, $page - 2);
						$end_page = min($total_pages, $page + 2);
						
						if ($start_page > 1): ?>
							<li class="page-item"><a class="page-link" href="?page=1<?php echo $search ? '&search=' . urlencode($search) : ''; ?>">1</a></li>
							<?php if ($start_page > 2): ?>
								<li class="page-item disabled"><span class="page-link">...</span></li>
							<?php endif; ?>
						<?php endif; ?>
						
						<?php for ($i = $start_page; $i <= $end_page; $i++): ?>
							<li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
								<a class="page-link" href="?page=<?php echo $i; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>">
									<?php echo $i; ?>
								</a>
							</li>
						<?php endfor; ?>
						
						<?php if ($end_page < $total_pages): ?>
							<?php if ($end_page < $total_pages - 1): ?>
								<li class="page-item disabled"><span class="page-link">...</span></li>
							<?php endif; ?>
							<li class="page-item"><a class="page-link" href="?page=<?php echo $total_pages; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>"><?php echo $total_pages; ?></a></li>
						<?php endif; ?>
						
						<li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
							<a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>">
								Next <i class="bi bi-chevron-right"></i>
							</a>
						</li>
					</ul>
					<div class="text-center mt-2">
						<small class="text-muted">
							Page <?php echo $page; ?> of <?php echo $total_pages; ?> 
							(<?php echo number_format($total_users); ?> total users)
						</small>
					</div>
				</nav>
				<?php endif; ?>
			</div>
		</div>
	</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
	// Remove DataTable initialization for better performance with pagination
	// The table is now server-side paginated
});
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>

