<?php
session_start();
require_once __DIR__ . '/includes/db_connect.php';

// If already logged in, redirect to dashboard
if (isset($_SESSION['user_id'])) {
	header('Location: dashboard.php');
	exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>AgriTrack - Farm Management System</title>
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
	<link rel="stylesheet" href="assets/css/style.css">
	<style>
		.hero-section {
			background: linear-gradient(135deg, #198754 0%, #146c43 100%);
			color: white;
			padding: 100px 0;
			position: relative;
			overflow: hidden;
		}
		.hero-section::before {
			content: '';
			position: absolute;
			top: 0;
			left: 0;
			right: 0;
			bottom: 0;
			background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 320"><path fill="rgba(255,255,255,0.1)" d="M0,96L48,112C96,128,192,160,288,160C384,160,480,128,576,122.7C672,117,768,139,864,154.7C960,171,1056,181,1152,165.3C1248,149,1344,107,1392,85.3L1440,64L1440,320L1392,320C1344,320,1248,320,1152,320C1056,320,960,320,864,320C768,320,672,320,576,320C480,320,384,320,288,320C192,320,96,320,48,320L0,320Z"></path></svg>') no-repeat bottom;
			background-size: cover;
			opacity: 0.3;
		}
		.hero-content {
			position: relative;
			z-index: 1;
		}
		.btn-hero {
			padding: 15px 40px;
			font-size: 1.2rem;
			border-radius: 50px;
			font-weight: 600;
			transition: all 0.3s ease;
		}
		.btn-hero:hover {
			transform: scale(1.05);
			box-shadow: 0 10px 25px rgba(0,0,0,0.2);
		}
		body {
			display: flex;
			flex-direction: column;
			min-height: 100vh;
		}
		main {
			flex: 1;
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
						<a class="nav-link active" href="home.php">Home</a>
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
						<a class="btn btn-success ms-2" href="register.php">Get Started</a>
					</li>
				</ul>
			</div>
		</div>
	</nav>

	<main style="margin-top: 76px;">
		<!-- Hero Section -->
		<section class="hero-section">
			<div class="container">
				<div class="row align-items-center">
					<div class="col-lg-6 hero-content">
						<h1 class="display-4 fw-bold mb-4">
							<i class="bi bi-flower1 me-3"></i>AgriTrack
						</h1>
						<p class="lead mb-4">
							Smart Farm Management & Productivity Monitoring System
						</p>
						<p class="mb-4">
							Manage your crops, livestock, inventory, sales, and expenses all in one place. 
							Track your farm's productivity and maximize your profits with data-driven insights.
						</p>
						<div class="d-flex gap-3 flex-wrap">
							<a href="register.php" class="btn btn-light btn-hero">
								<i class="bi bi-rocket-takeoff me-2"></i>Get Started Free
							</a>
							<a href="index.php" class="btn btn-outline-light btn-hero">
								<i class="bi bi-box-arrow-in-right me-2"></i>Login
							</a>
						</div>
					</div>
					<div class="col-lg-6 text-center">
						<i class="bi bi-flower1" style="font-size: 15rem; opacity: 0.3;"></i>
					</div>
				</div>
			</div>
		</section>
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
