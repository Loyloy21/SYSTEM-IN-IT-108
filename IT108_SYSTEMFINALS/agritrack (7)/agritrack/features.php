<?php
session_start();
require_once __DIR__ . '/includes/db_connect.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Features - AgriTrack</title>
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
	<link rel="stylesheet" href="assets/css/style.css">
	<style>
		.hero-features {
			background: linear-gradient(135deg, #198754 0%, #146c43 100%);
			color: white;
			padding: 80px 0 60px;
		}
		.feature-card {
			transition: transform 0.3s ease, box-shadow 0.3s ease;
			border: none;
			border-radius: 15px;
			overflow: hidden;
			cursor: pointer;
		}
		.feature-card:hover {
			transform: translateY(-10px);
			box-shadow: 0 10px 30px rgba(0,0,0,0.15);
		}
		.feature-icon {
			font-size: 3rem;
			color: #198754;
			margin-bottom: 1rem;
		}
		.feature-detail-section {
			padding: 60px 0;
		}
		.feature-detail-card {
			border-left: 4px solid #198754;
			padding: 20px;
			margin-bottom: 30px;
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
						<a class="nav-link active" href="features.php">Features</a>
					</li>
					<li class="nav-item">
						<a class="nav-link" href="about.php">About</a>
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
	<section class="hero-features">
		<div class="container">
			<div class="text-center">
				<h1 class="display-4 fw-bold mb-3">
					<i class="bi bi-star-fill me-3"></i>Powerful Features
				</h1>
				<p class="lead">Everything you need to manage your farm efficiently</p>
			</div>
		</div>
	</section>

	<!-- Features Grid -->
	<section class="py-5" style="margin-top: 20px;">
		<div class="container">
			<div class="row g-4">
				<div class="col-md-6 col-lg-4">
					<div class="card feature-card h-100 shadow-sm" data-bs-toggle="modal" data-bs-target="#featureCrop">
						<div class="card-body text-center p-4">
							<i class="bi bi-flower1 feature-icon"></i>
							<h5 class="fw-bold">Crop Management</h5>
							<p class="text-muted">Track planting dates, harvest schedules, yield, and growth stages. Get automated reminders for important dates.</p>
							<button class="btn btn-sm btn-outline-success mt-2">
								<i class="bi bi-arrow-right-circle me-1"></i>Learn More
							</button>
						</div>
					</div>
				</div>
				<div class="col-md-6 col-lg-4">
					<div class="card feature-card h-100 shadow-sm" data-bs-toggle="modal" data-bs-target="#featureLivestock">
						<div class="card-body text-center p-4">
							<i class="bi bi-piggy-bank feature-icon"></i>
							<h5 class="fw-bold">Livestock Management</h5>
							<p class="text-muted">Monitor health status, track vaccinations, manage feed, and record weight progress.</p>
							<button class="btn btn-sm btn-outline-success mt-2">
								<i class="bi bi-arrow-right-circle me-1"></i>Learn More
							</button>
						</div>
					</div>
				</div>
				<div class="col-md-6 col-lg-4">
					<div class="card feature-card h-100 shadow-sm" data-bs-toggle="modal" data-bs-target="#featureInventory">
						<div class="card-body text-center p-4">
							<i class="bi bi-archive feature-icon"></i>
							<h5 class="fw-bold">Inventory Tracking</h5>
							<p class="text-muted">Manage stock levels, set reorder alerts, track usage, and monitor expiry dates automatically.</p>
							<button class="btn btn-sm btn-outline-success mt-2">
								<i class="bi bi-arrow-right-circle me-1"></i>Learn More
							</button>
						</div>
					</div>
				</div>
				<div class="col-md-6 col-lg-4">
					<div class="card feature-card h-100 shadow-sm" data-bs-toggle="modal" data-bs-target="#featureSales">
						<div class="card-body text-center p-4">
							<i class="bi bi-cash-coin feature-icon"></i>
							<h5 class="fw-bold">Sales & Revenue</h5>
							<p class="text-muted">Record sales, link to crops/livestock, calculate profits, and track payment status.</p>
							<button class="btn btn-sm btn-outline-success mt-2">
								<i class="bi bi-arrow-right-circle me-1"></i>Learn More
							</button>
						</div>
					</div>
				</div>
				<div class="col-md-6 col-lg-4">
					<div class="card feature-card h-100 shadow-sm" data-bs-toggle="modal" data-bs-target="#featureCalendar">
						<div class="card-body text-center p-4">
							<i class="bi bi-calendar-event feature-icon"></i>
							<h5 class="fw-bold">Calendar & Reminders</h5>
							<p class="text-muted">Automated calendar events for planting, harvest, vaccinations, and maintenance tasks.</p>
							<button class="btn btn-sm btn-outline-success mt-2">
								<i class="bi bi-arrow-right-circle me-1"></i>Learn More
							</button>
						</div>
					</div>
				</div>
				<div class="col-md-6 col-lg-4">
					<div class="card feature-card h-100 shadow-sm" data-bs-toggle="modal" data-bs-target="#featureAnalytics">
						<div class="card-body text-center p-4">
							<i class="bi bi-graph-up feature-icon"></i>
							<h5 class="fw-bold">Analytics & Reports</h5>
							<p class="text-muted">Visual charts, detailed reports, profit analysis, and export to CSV/PDF formats.</p>
							<button class="btn btn-sm btn-outline-success mt-2">
								<i class="bi bi-arrow-right-circle me-1"></i>Learn More
							</button>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>

	<!-- Detailed Features Section -->
	<section class="feature-detail-section bg-light">
		<div class="container">
			<div class="text-center mb-5">
				<h2 class="fw-bold mb-3">Detailed Feature Overview</h2>
				<p class="text-muted">Explore each feature in detail</p>
			</div>

			<!-- Crop Management Details -->
			<div class="card feature-detail-card shadow-sm">
				<div class="row align-items-center">
					<div class="col-md-2 text-center">
						<i class="bi bi-flower1 text-success" style="font-size: 4rem;"></i>
					</div>
					<div class="col-md-10">
						<h4 class="fw-bold mb-3">Crop Management</h4>
						<div class="row">
							<div class="col-md-6">
								<h6 class="fw-bold text-success"><i class="bi bi-check-circle me-2"></i>Key Features:</h6>
								<ul class="list-unstyled ms-4">
									<li><i class="bi bi-dot text-success"></i> Track planting dates & varieties</li>
									<li><i class="bi bi-dot text-success"></i> Monitor harvest schedules</li>
									<li><i class="bi bi-dot text-success"></i> Record yield per hectare</li>
									<li><i class="bi bi-dot text-success"></i> Track fertilizer & pesticide usage</li>
									<li><i class="bi bi-dot text-success"></i> Growth stage tracking</li>
									<li><i class="bi bi-dot text-success"></i> Area measurement (hectares)</li>
								</ul>
							</div>
							<div class="col-md-6">
								<h6 class="fw-bold text-success"><i class="bi bi-magic me-2"></i>Automation:</h6>
								<ul class="list-unstyled ms-4">
									<li><i class="bi bi-dot text-success"></i> Auto-generate calendar events</li>
									<li><i class="bi bi-dot text-success"></i> Harvest date reminders</li>
									<li><i class="bi bi-dot text-success"></i> Planting reminders (7 days before)</li>
									<li><i class="bi bi-dot text-success"></i> Auto-deduct inventory (seeds, fertilizer)</li>
									<li><i class="bi bi-dot text-success"></i> Low yield alerts</li>
								</ul>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- Livestock Management Details -->
			<div class="card feature-detail-card shadow-sm">
				<div class="row align-items-center">
					<div class="col-md-2 text-center">
						<i class="bi bi-piggy-bank text-success" style="font-size: 4rem;"></i>
					</div>
					<div class="col-md-10">
						<h4 class="fw-bold mb-3">Livestock Management</h4>
						<div class="row">
							<div class="col-md-6">
								<h6 class="fw-bold text-success"><i class="bi bi-check-circle me-2"></i>Key Features:</h6>
								<ul class="list-unstyled ms-4">
									<li><i class="bi bi-dot text-success"></i> Track livestock type & breed</li>
									<li><i class="bi bi-dot text-success"></i> Monitor quantity & age</li>
									<li><i class="bi bi-dot text-success"></i> Record weight progress</li>
									<li><i class="bi bi-dot text-success"></i> Health status monitoring</li>
									<li><i class="bi bi-dot text-success"></i> Vaccination date tracking</li>
									<li><i class="bi bi-dot text-success"></i> Feed type management</li>
								</ul>
							</div>
							<div class="col-md-6">
								<h6 class="fw-bold text-success"><i class="bi bi-magic me-2"></i>Automation:</h6>
								<ul class="list-unstyled ms-4">
									<li><i class="bi bi-dot text-success"></i> Auto-generate vaccination reminders</li>
									<li><i class="bi bi-dot text-success"></i> Feeding schedule reminders</li>
									<li><i class="bi bi-dot text-success"></i> Health status alerts</li>
									<li><i class="bi bi-dot text-success"></i> Auto-deduct feed from inventory</li>
									<li><i class="bi bi-dot text-success"></i> Weight check reminders</li>
								</ul>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- Inventory Tracking Details -->
			<div class="card feature-detail-card shadow-sm">
				<div class="row align-items-center">
					<div class="col-md-2 text-center">
						<i class="bi bi-archive text-success" style="font-size: 4rem;"></i>
					</div>
					<div class="col-md-10">
						<h4 class="fw-bold mb-3">Inventory Tracking</h4>
						<div class="row">
							<div class="col-md-6">
								<h6 class="fw-bold text-success"><i class="bi bi-check-circle me-2"></i>Key Features:</h6>
								<ul class="list-unstyled ms-4">
									<li><i class="bi bi-dot text-success"></i> Real-time quantity tracking</li>
									<li><i class="bi bi-dot text-success"></i> Category management</li>
									<li><i class="bi bi-dot text-success"></i> Reorder level alerts</li>
									<li><i class="bi bi-dot text-success"></i> Expiry date monitoring</li>
									<li><i class="bi bi-dot text-success"></i> Usage tracking</li>
									<li><i class="bi bi-dot text-success"></i> Unit of measurement</li>
								</ul>
							</div>
							<div class="col-md-6">
								<h6 class="fw-bold text-success"><i class="bi bi-magic me-2"></i>Automation:</h6>
								<ul class="list-unstyled ms-4">
									<li><i class="bi bi-dot text-success"></i> Scheduled deductions (daily/weekly/monthly)</li>
									<li><i class="bi bi-dot text-success"></i> Low stock alerts</li>
									<li><i class="bi bi-dot text-success"></i> Expiry date warnings (30 days)</li>
									<li><i class="bi bi-dot text-success"></i> Auto-deduct when used</li>
									<li><i class="bi bi-dot text-success"></i> Usage history tracking</li>
								</ul>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- Sales & Revenue Details -->
			<div class="card feature-detail-card shadow-sm">
				<div class="row align-items-center">
					<div class="col-md-2 text-center">
						<i class="bi bi-cash-coin text-success" style="font-size: 4rem;"></i>
					</div>
					<div class="col-md-10">
						<h4 class="fw-bold mb-3">Sales & Revenue</h4>
						<div class="row">
							<div class="col-md-6">
								<h6 class="fw-bold text-success"><i class="bi bi-check-circle me-2"></i>Key Features:</h6>
								<ul class="list-unstyled ms-4">
									<li><i class="bi bi-dot text-success"></i> Record sales transactions</li>
									<li><i class="bi bi-dot text-success"></i> Link to crops/livestock</li>
									<li><i class="bi bi-dot text-success"></i> Track buyer information</li>
									<li><i class="bi bi-dot text-success"></i> Payment status tracking</li>
									<li><i class="bi bi-dot text-success"></i> Quantity & price per unit</li>
									<li><i class="bi bi-dot text-success"></i> Total cost calculation</li>
								</ul>
							</div>
							<div class="col-md-6">
								<h6 class="fw-bold text-success"><i class="bi bi-magic me-2"></i>Automation:</h6>
								<ul class="list-unstyled ms-4">
									<li><i class="bi bi-dot text-success"></i> Auto-update inventory on sale</li>
									<li><i class="bi bi-dot text-success"></i> Real-time profit calculation</li>
									<li><i class="bi bi-dot text-success"></i> Revenue vs Cost tracking</li>
									<li><i class="bi bi-dot text-success"></i> Auto-deduct livestock quantity</li>
									<li><i class="bi bi-dot text-success"></i> Financial summary dashboard</li>
								</ul>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- Calendar & Reminders Details -->
			<div class="card feature-detail-card shadow-sm">
				<div class="row align-items-center">
					<div class="col-md-2 text-center">
						<i class="bi bi-calendar-event text-success" style="font-size: 4rem;"></i>
					</div>
					<div class="col-md-10">
						<h4 class="fw-bold mb-3">Calendar & Reminders</h4>
						<div class="row">
							<div class="col-md-6">
								<h6 class="fw-bold text-success"><i class="bi bi-check-circle me-2"></i>Key Features:</h6>
								<ul class="list-unstyled ms-4">
									<li><i class="bi bi-dot text-success"></i> Event creation & management</li>
									<li><i class="bi bi-dot text-success"></i> Link to crops/livestock</li>
									<li><i class="bi bi-dot text-success"></i> Reminder days setting</li>
									<li><i class="bi bi-dot text-success"></i> Completion tracking</li>
									<li><i class="bi bi-dot text-success"></i> Event types (planting, harvest, etc.)</li>
									<li><i class="bi bi-dot text-success"></i> Date & time scheduling</li>
								</ul>
							</div>
							<div class="col-md-6">
								<h6 class="fw-bold text-success"><i class="bi bi-magic me-2"></i>Automation:</h6>
								<ul class="list-unstyled ms-4">
									<li><i class="bi bi-dot text-success"></i> Auto-generate from crops</li>
									<li><i class="bi bi-dot text-success"></i> Auto-generate from livestock</li>
									<li><i class="bi bi-dot text-success"></i> Today & tomorrow notifications</li>
									<li><i class="bi bi-dot text-success"></i> Reminder notifications</li>
									<li><i class="bi bi-dot text-success"></i> Harvest date events</li>
								</ul>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- Analytics & Reports Details -->
			<div class="card feature-detail-card shadow-sm">
				<div class="row align-items-center">
					<div class="col-md-2 text-center">
						<i class="bi bi-graph-up text-success" style="font-size: 4rem;"></i>
					</div>
					<div class="col-md-10">
						<h4 class="fw-bold mb-3">Analytics & Reports</h4>
						<div class="row">
							<div class="col-md-6">
								<h6 class="fw-bold text-success"><i class="bi bi-check-circle me-2"></i>Key Features:</h6>
								<ul class="list-unstyled ms-4">
									<li><i class="bi bi-dot text-success"></i> Visual charts & graphs</li>
									<li><i class="bi bi-dot text-success"></i> Sales & profit trends</li>
									<li><i class="bi bi-dot text-success"></i> Crop yield analysis</li>
									<li><i class="bi bi-dot text-success"></i> Expense breakdown</li>
									<li><i class="bi bi-dot text-success"></i> Production reports</li>
									<li><i class="bi bi-dot text-success"></i> Date range filtering</li>
								</ul>
							</div>
							<div class="col-md-6">
								<h6 class="fw-bold text-success"><i class="bi bi-magic me-2"></i>Export Options:</h6>
								<ul class="list-unstyled ms-4">
									<li><i class="bi bi-dot text-success"></i> Export to CSV</li>
									<li><i class="bi bi-dot text-success"></i> Export to PDF</li>
									<li><i class="bi bi-dot text-success"></i> Print reports</li>
									<li><i class="bi bi-dot text-success"></i> Custom date ranges</li>
									<li><i class="bi bi-dot text-success"></i> Report types (Production, Sales, Inventory)</li>
								</ul>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>

	<!-- CTA Section -->
	<section class="py-5 bg-success text-white">
		<div class="container text-center">
			<h2 class="fw-bold mb-3">Ready to Experience These Features?</h2>
			<p class="lead mb-4">Start managing your farm more efficiently today</p>
			<div class="d-flex gap-3 justify-content-center flex-wrap">
				<a href="register.php" class="btn btn-light btn-lg">
					<i class="bi bi-person-plus me-2"></i>Create Free Account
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

	<!-- Include Modals from home.php -->
	<?php include __DIR__ . '/includes/feature_modals.php'; ?>

	<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

