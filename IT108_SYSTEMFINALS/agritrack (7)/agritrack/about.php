<?php
session_start();
require_once __DIR__ . '/includes/db_connect.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>About - AgriTrack</title>
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
	<link rel="stylesheet" href="assets/css/style.css">
	<style>
		.hero-about {
			background: linear-gradient(135deg, #198754 0%, #146c43 100%);
			color: white;
			padding: 80px 0 60px;
		}
		.about-card {
			border: none;
			border-radius: 15px;
			box-shadow: 0 5px 15px rgba(0,0,0,0.08);
			transition: transform 0.3s ease;
		}
		.about-card:hover {
			transform: translateY(-5px);
		}
		.benefit-item {
			padding: 15px;
			border-left: 4px solid #198754;
			background: #f8f9fa;
			margin-bottom: 15px;
			border-radius: 5px;
		}
		.stats-about {
			background: #f8f9fa;
			padding: 60px 0;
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
						<a class="nav-link active" href="about.php">About</a>
					</li>
					<?php if (isset($_SESSION['user_id'])): ?>
						<li class="nav-item">
							<a class="nav-link" href="dashboard.php">Dashboard</a>
						</li>
						<li class="nav-item">
							<a class="nav-link" href="index.php?logout=1">Logout</a>
						</li>
					<?php else: ?>
						<li class="nav-item">
							<a class="nav-link" href="index.php">Login</a>
						</li>
						<li class="nav-item">
							<a class="btn btn-success ms-2" href="register.php">Get Started</a>
						</li>
					<?php endif; ?>
				</ul>
			</div>
		</div>
	</nav>

	<!-- Hero Section -->
	<section class="hero-about">
		<div class="container">
			<div class="text-center">
				<h1 class="display-4 fw-bold mb-3">
					<i class="bi bi-info-circle me-3"></i>About AgriTrack
				</h1>
				<p class="lead">Smart Farm Management & Productivity Monitoring System</p>
			</div>
		</div>
	</section>

	<!-- About Content -->
	<section class="py-5" style="margin-top: 20px;">
		<div class="container">
			<div class="row align-items-center mb-5">
				<div class="col-lg-6">
					<h2 class="fw-bold mb-4">Why Choose AgriTrack?</h2>
					<p class="lead text-muted mb-4">
						AgriTrack is a comprehensive farm management system designed to help farmers and agricultural businesses 
						track, monitor, and optimize their operations for maximum productivity and profitability.
					</p>
					<div class="benefit-item">
						<i class="bi bi-check-circle-fill text-success me-2"></i>
						<strong>Automated Reminders:</strong> Never miss important dates with automated calendar events
					</div>
					<div class="benefit-item">
						<i class="bi bi-check-circle-fill text-success me-2"></i>
						<strong>Smart Inventory:</strong> Automatic stock deduction and low stock alerts
					</div>
					<div class="benefit-item">
						<i class="bi bi-check-circle-fill text-success me-2"></i>
						<strong>Profit Tracking:</strong> Real-time calculation of revenue, costs, and net profit
					</div>
					<div class="benefit-item">
						<i class="bi bi-check-circle-fill text-success me-2"></i>
						<strong>Data Analytics:</strong> Visual charts and reports to make informed decisions
					</div>
					<div class="benefit-item">
						<i class="bi bi-check-circle-fill text-success me-2"></i>
						<strong>Role-Based Access:</strong> Admin and user roles for multi-user farms
					</div>
					<div class="benefit-item">
						<i class="bi bi-check-circle-fill text-success me-2"></i>
						<strong>Audit Trail:</strong> Complete activity logging for compliance and tracking
					</div>
				</div>
				<div class="col-lg-6 text-center">
					<div class="card shadow-lg border-0 about-card" style="border-radius: 20px; overflow: hidden;">
						<div class="card-body p-0">
							<div class="bg-success text-white p-4">
								<h4 class="mb-0"><i class="bi bi-flower1 me-2"></i>AgriTrack Dashboard</h4>
							</div>
							<div class="p-4 bg-light">
								<div class="row g-3 text-center">
									<div class="col-6">
										<div class="p-3 bg-white rounded">
											<i class="bi bi-flower1 text-success" style="font-size: 2rem;"></i>
											<div class="fw-bold mt-2">Crops</div>
										</div>
									</div>
									<div class="col-6">
										<div class="p-3 bg-white rounded">
											<i class="bi bi-piggy-bank text-success" style="font-size: 2rem;"></i>
											<div class="fw-bold mt-2">Livestock</div>
										</div>
									</div>
									<div class="col-6">
										<div class="p-3 bg-white rounded">
											<i class="bi bi-cash-coin text-success" style="font-size: 2rem;"></i>
											<div class="fw-bold mt-2">Sales</div>
										</div>
									</div>
									<div class="col-6">
										<div class="p-3 bg-white rounded">
											<i class="bi bi-graph-up text-success" style="font-size: 2rem;"></i>
											<div class="fw-bold mt-2">Analytics</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>

	<!-- Mission & Vision -->
	<section class="stats-about">
		<div class="container">
			<div class="row g-4">
				<div class="col-md-6">
					<div class="card about-card h-100">
						<div class="card-body p-4">
							<div class="text-center mb-3">
								<i class="bi bi-bullseye text-success" style="font-size: 3rem;"></i>
							</div>
							<h4 class="fw-bold text-center mb-3">Our Mission</h4>
							<p class="text-muted text-center">
								To empower farmers and agricultural businesses with smart technology solutions that 
								streamline farm operations, increase productivity, and maximize profitability through 
								data-driven decision making.
							</p>
						</div>
					</div>
				</div>
				<div class="col-md-6">
					<div class="card about-card h-100">
						<div class="card-body p-4">
							<div class="text-center mb-3">
								<i class="bi bi-eye text-success" style="font-size: 3rem;"></i>
							</div>
							<h4 class="fw-bold text-center mb-3">Our Vision</h4>
							<p class="text-muted text-center">
								To become the leading farm management platform that helps transform traditional farming 
								into modern, efficient, and sustainable agricultural practices through innovative technology 
								and comprehensive data management.
							</p>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>

	<!-- Key Features Overview -->
	<section class="py-5">
		<div class="container">
			<div class="text-center mb-5">
				<h2 class="fw-bold mb-3">What We Offer</h2>
				<p class="text-muted">Comprehensive farm management solutions</p>
			</div>
			<div class="row g-4">
				<div class="col-md-4">
					<div class="card about-card h-100">
						<div class="card-body text-center p-4">
							<i class="bi bi-flower1 text-success" style="font-size: 3rem;"></i>
							<h5 class="fw-bold mt-3">Crop & Livestock Management</h5>
							<p class="text-muted">Complete tracking of all farm assets with automated reminders and alerts.</p>
						</div>
					</div>
				</div>
				<div class="col-md-4">
					<div class="card about-card h-100">
						<div class="card-body text-center p-4">
							<i class="bi bi-cash-stack text-success" style="font-size: 3rem;"></i>
							<h5 class="fw-bold mt-3">Financial Management</h5>
							<p class="text-muted">Track sales, expenses, and calculate real-time profits with detailed analytics.</p>
						</div>
					</div>
				</div>
				<div class="col-md-4">
					<div class="card about-card h-100">
						<div class="card-body text-center p-4">
							<i class="bi bi-graph-up-arrow text-success" style="font-size: 3rem;"></i>
							<h5 class="fw-bold mt-3">Analytics & Insights</h5>
							<p class="text-muted">Visual charts and reports to help you make informed business decisions.</p>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>

	<!-- Technology Stack -->
	<section class="bg-light py-5">
		<div class="container">
			<div class="text-center mb-5">
				<h2 class="fw-bold mb-3">Built with Modern Technology</h2>
				<p class="text-muted">Reliable, secure, and scalable</p>
			</div>
			<div class="row g-4">
				<div class="col-md-3 col-sm-6 text-center">
					<div class="p-4 bg-white rounded shadow-sm">
						<i class="bi bi-code-slash text-success" style="font-size: 2.5rem;"></i>
						<h6 class="fw-bold mt-3">PHP 7.4+</h6>
						<p class="text-muted small mb-0">Backend</p>
					</div>
				</div>
				<div class="col-md-3 col-sm-6 text-center">
					<div class="p-4 bg-white rounded shadow-sm">
						<i class="bi bi-database text-success" style="font-size: 2.5rem;"></i>
						<h6 class="fw-bold mt-3">MySQL</h6>
						<p class="text-muted small mb-0">Database</p>
					</div>
				</div>
				<div class="col-md-3 col-sm-6 text-center">
					<div class="p-4 bg-white rounded shadow-sm">
						<i class="bi bi-bootstrap text-success" style="font-size: 2.5rem;"></i>
						<h6 class="fw-bold mt-3">Bootstrap 5</h6>
						<p class="text-muted small mb-0">Frontend</p>
					</div>
				</div>
				<div class="col-md-3 col-sm-6 text-center">
					<div class="p-4 bg-white rounded shadow-sm">
						<i class="bi bi-shield-check text-success" style="font-size: 2.5rem;"></i>
						<h6 class="fw-bold mt-3">Secure</h6>
						<p class="text-muted small mb-0">Password Hashing</p>
					</div>
				</div>
			</div>
		</div>
	</section>

	<!-- CTA Section -->
	<section class="py-5 bg-success text-white">
		<div class="container text-center">
			<h2 class="fw-bold mb-3">Ready to Get Started?</h2>
			<p class="lead mb-4">Join AgriTrack today and transform your farm management</p>
			<div class="d-flex gap-3 justify-content-center flex-wrap">
				<a href="register.php" class="btn btn-light btn-lg">
					<i class="bi bi-person-plus me-2"></i>Create Free Account
				</a>
				<a href="features.php" class="btn btn-outline-light btn-lg">
					<i class="bi bi-star me-2"></i>View Features
				</a>
				<a href="home.php" class="btn btn-outline-light btn-lg">
					<i class="bi bi-arrow-left me-2"></i>Back to Home
				</a>
			</div>
		</div>
	</section>

	<!-- Footer -->
	<footer class="bg-dark text-white py-4">
		<div class="container">
			<div class="row">
				<div class="col-md-6">
					<h5 class="text-white"><i class="bi bi-flower1 me-2"></i>AgriTrack</h5>
					<p class="text-white mb-0">Smart Farm Management & Productivity Monitoring System</p>
				</div>
				<div class="col-md-6 text-md-end">
					<p class="text-white mb-0">
						&copy; <?php echo date('Y'); ?> AgriTrack. All rights reserved.
					</p>
				</div>
			</div>
		</div>
	</footer>

	<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

