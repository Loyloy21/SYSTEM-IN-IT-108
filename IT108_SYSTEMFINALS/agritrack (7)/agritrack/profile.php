<?php
include __DIR__ . '/includes/header.php';

$uid = intval($_SESSION['user_id']);
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
	$name = mysqli_real_escape_string($conn, trim($_POST['name'] ?? ''));
	$email = mysqli_real_escape_string($conn, trim($_POST['email'] ?? ''));
	if ($name !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
		$exists = mysqli_query($conn, "SELECT id FROM users WHERE email='$email' AND id<>$uid LIMIT 1");
		if ($exists && mysqli_num_rows($exists) > 0) {
			$err = 'Email already in use.';
		} else {
			if (mysqli_query($conn, "UPDATE users SET name='$name', email='$email' WHERE id=$uid")) {
				$_SESSION['user_name'] = $name; $msg = 'Profile updated.';
			} else { $err = 'Update failed.'; }
		}
	} else { $err = 'Provide valid name and email.'; }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
	$current = $_POST['current'] ?? ''; $new = $_POST['new'] ?? ''; $confirm = $_POST['confirm'] ?? '';
	$q = mysqli_query($conn, "SELECT password_hash, name, email FROM users WHERE id=$uid"); $u = $q?mysqli_fetch_assoc($q):null;
	if ($u && password_verify($current, $u['password_hash'])) {
		if ($new !== '' && $new === $confirm) {
			$hash = password_hash($new, PASSWORD_DEFAULT); 
			mysqli_query($conn, "UPDATE users SET password_hash='$hash' WHERE id=$uid"); 
			$msg = 'Password changed.';
			
			// Notify all admins about password change
			require_once __DIR__ . '/includes/functions.php';
			$user_name = htmlspecialchars($u['name'] ?? 'User');
			$user_email = htmlspecialchars($u['email'] ?? '');
			notify_all_admins($conn, "🔐 Password Changed: $user_name ($user_email) has changed their password.");
		} else { $err = 'New passwords do not match.'; }
	} else { $err = 'Current password incorrect.'; }
}
$user = ['name'=>'','email'=>'']; $q = mysqli_query($conn, "SELECT name,email FROM users WHERE id=$uid"); if ($q) { $user = mysqli_fetch_assoc($q); }
?>
<div class="row g-3">
	<div class="col-lg-6">
		<div class="card shadow-sm"><div class="card-body">
			<h5 class="mb-3">Profile</h5>
			<?php if ($msg): ?><div class="alert alert-success"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
			<?php if ($err): ?><div class="alert alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>
			<form method="post" action="">
				<input type="hidden" name="update_profile" value="1">
				<div class="mb-2"><label class="form-label">Name</label><input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($user['name']??''); ?>" required></div>
				<div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($user['email']??''); ?>" required></div>
				<button class="btn btn-success">Save</button>
			</form>
		</div></div>
	</div>
	<div class="col-lg-6">
		<div class="card shadow-sm"><div class="card-body">
			<h5 class="mb-3">Change Password</h5>
			<form method="post" action="">
				<input type="hidden" name="change_password" value="1">
				<div class="mb-2"><label class="form-label">Current Password</label><input type="password" name="current" class="form-control" required></div>
				<div class="row">
					<div class="col-md-6 mb-2"><label class="form-label">New Password</label><input type="password" name="new" class="form-control" required></div>
					<div class="col-md-6 mb-2"><label class="form-label">Confirm New Password</label><input type="password" name="confirm" class="form-control" required></div>
				</div>
				<button class="btn btn-success">Change Password</button>
			</form>
		</div></div>
	</div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>


