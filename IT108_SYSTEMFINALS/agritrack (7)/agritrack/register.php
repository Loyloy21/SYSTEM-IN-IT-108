<?php
session_start();
require_once __DIR__ . '/includes/db_connect.php';

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
	header('Location: dashboard.php');
	exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$name = mysqli_real_escape_string($conn, trim($_POST['name'] ?? ''));
	$email = mysqli_real_escape_string($conn, trim($_POST['email'] ?? ''));
	$password = $_POST['password'] ?? '';
	$confirm_password = $_POST['confirm_password'] ?? '';
	
	if ($name === '' || $email === '' || $password === '' || $confirm_password === '') {
		$error = 'Please fill in all fields.';
	} elseif ($password !== $confirm_password) {
		$error = 'Passwords do not match.';
	} elseif (strlen($password) < 6) {
		$error = 'Password must be at least 6 characters long.';
	} else {
		// Check if email already exists
		$stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? LIMIT 1");
		if ($stmt) {
			mysqli_stmt_bind_param($stmt, 's', $email);
			mysqli_stmt_execute($stmt);
			$result = mysqli_stmt_get_result($stmt);
			$existing = $result ? mysqli_fetch_assoc($result) : null;
			mysqli_stmt_close($stmt);
			
			if ($existing) {
				$error = 'Email already registered. Please use a different email or login.';
			} else {
				// Create new user
				$password_hash = password_hash($password, PASSWORD_DEFAULT);
				$role = 'user'; // Default role for new registrations
				
				$stmt = mysqli_prepare($conn, "INSERT INTO users (name, email, password_hash, role, created_at) VALUES (?, ?, ?, ?, NOW())");
				if ($stmt) {
					mysqli_stmt_bind_param($stmt, 'ssss', $name, $email, $password_hash, $role);
					if (mysqli_stmt_execute($stmt)) {
						$new_user_id = mysqli_insert_id($conn);
						mysqli_stmt_close($stmt);
						
						// Create welcome notification
						require_once __DIR__ . '/includes/functions.php';
						create_notification($conn, $new_user_id, "Welcome to AgriTrack! Your account has been created successfully.");
						
						// Notify all admins about new registration
						notify_all_admins($conn, "🔔 New User Registration: $name ($email) has created an account.");
						
						// Redirect to login page with success message
						header('Location: index.php?registered=1');
						exit;
					} else {
						$error = 'Registration failed. Please try again.';
					}
				} else {
					$error = 'Registration failed. Please try again.';
				}
			}
		} else {
			$error = 'Registration failed. Please try again.';
		}
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Register - AgriTrack</title>
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
	<link rel="stylesheet" href="assets/css/style.css">
	<style>
		body {
			display: flex;
			flex-direction: column;
			min-height: 100vh;
		}
		main {
			flex: 1;
			margin-top: 76px;
			display: flex;
			align-items: center;
			background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
			padding: 40px 0;
		}
		.register-card {
			border: none;
			border-radius: 15px;
			box-shadow: 0 10px 30px rgba(0,0,0,0.1);
		}
	</style>
</head>
<body>
	<!-- Navigation -->
	<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm fixed-top">
		<div class="container">
			<a class="navbar-brand fw-bold text-success" href="home.php">
				<i class="bi bi-flower1 me-2"></i>AgriTrack
			</a>
			<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
				<span class="navbar-toggler-icon"></span>
			</button>
			<div class="collapse navbar-collapse" id="navbarNav">
				<ul class="navbar-nav ms-auto">
					<li class="nav-item">
						<a class="nav-link" href="home.php">Home</a>
					</li>
					<li class="nav-item">
						<a class="nav-link" href="features.php">Features</a>
					</li>
					<li class="nav-item">
						<a class="nav-link" href="about.php">About</a>
					</li>
					<li class="nav-item">
						<a class="nav-link" href="index.php">Login</a>
					</li>
					<li class="nav-item">
						<a class="btn btn-success ms-2 active" href="register.php">Get Started</a>
					</li>
				</ul>
			</div>
		</div>
	</nav>

	<main>
		<div class="container">
			<div class="row justify-content-center">
				<div class="col-md-6 col-lg-5">
					<div class="card register-card shadow-lg">
						<div class="card-body p-4">
							<div class="text-center mb-4">
								<i class="bi bi-flower1 text-success" style="font-size: 3rem;"></i>
								<h4 class="mb-2 mt-3 text-success fw-bold">AgriTrack</h4>
								<p class="text-muted small mb-0">Farm Management System</p>
							</div>
							<h4 class="mb-3 text-center">Create Account</h4>
							<?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
							<form method="post" action="">
								<div class="mb-3">
									<label class="form-label">Full Name</label>
									<input type="text" name="name" class="form-control" required value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>">
								</div>
								<div class="mb-3">
									<label class="form-label">Email</label>
									<input type="email" name="email" class="form-control" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
								</div>
								<div class="mb-3">
									<label class="form-label">Password</label>
									<input type="password" name="password" class="form-control" required minlength="6">
									<small class="text-muted">Must be at least 6 characters</small>
								</div>
								<div class="mb-3">
									<label class="form-label">Confirm Password</label>
									<input type="password" name="confirm_password" class="form-control" required minlength="6">
								</div>
								<div class="d-grid">
									<button class="btn btn-success btn-lg">
										<i class="bi bi-person-plus me-2"></i>Register
									</button>
								</div>
							</form>
							<hr>
							<div class="text-center">
								<p class="mb-3 text-muted">Already have an account?</p>
								<a href="index.php" class="btn btn-outline-success w-100 mb-2">
									<i class="bi bi-box-arrow-in-right me-2"></i>Login to Your Account
								</a>
								<a href="home.php" class="btn btn-outline-secondary w-100">
									<i class="bi bi-arrow-left me-1"></i>Back to Home
								</a>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</main>

	<!-- Footer -->
	<footer class="bg-dark text-white py-5 mt-auto">
		<div class="container">
			<div class="row g-4">
				<div class="col-md-4">
					<h5 class="text-white"><i class="bi bi-flower1 me-2"></i>AgriTrack</h5>
					<p class="text-white mb-3">Smart Farm Management & Productivity Monitoring System</p>
					<div class="d-flex gap-2">
						<a href="#" class="text-white"><i class="bi bi-facebook" style="font-size: 1.5rem;"></i></a>
						<a href="#" class="text-white"><i class="bi bi-twitter" style="font-size: 1.5rem;"></i></a>
						<a href="#" class="text-white"><i class="bi bi-instagram" style="font-size: 1.5rem;"></i></a>
					</div>
				</div>
				<div class="col-md-4">
					<h6 class="fw-bold mb-3 text-white">Quick Links</h6>
					<ul class="list-unstyled">
						<li class="mb-2"><a href="home.php" class="text-white text-decoration-none">Home</a></li>
						<li class="mb-2"><a href="features.php" class="text-white text-decoration-none">Features</a></li>
						<li class="mb-2"><a href="about.php" class="text-white text-decoration-none">About</a></li>
						<li class="mb-2"><a href="index.php" class="text-white text-decoration-none">Login</a></li>
						<li class="mb-2"><a href="register.php" class="text-white text-decoration-none">Register</a></li>
					</ul>
				</div>
				<div class="col-md-4">
					<h6 class="fw-bold mb-3 text-white">Contact</h6>
					<ul class="list-unstyled text-white">
						<li class="mb-2"><i class="bi bi-envelope me-2"></i>support@agritrack.com</li>
						<li class="mb-2"><i class="bi bi-telephone me-2"></i>+63 123 456 7890</li>
						<li class="mb-2"><i class="bi bi-geo-alt me-2"></i>Philippines</li>
					</ul>
				</div>
			</div>
			<hr class="my-4 bg-secondary">
			<div class="row">
				<div class="col-md-6">
					<p class="text-white mb-0">
						&copy; <?php echo date('Y'); ?> AgriTrack. All rights reserved.
					</p>
				</div>
				<div class="col-md-6 text-md-end">
					<p class="text-white mb-0">
						<a href="#" class="text-white text-decoration-none me-3">Privacy Policy</a>
						<a href="#" class="text-white text-decoration-none">Terms of Service</a>
					</p>
				</div>
			</div>
		</div>
	</footer>

	<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

