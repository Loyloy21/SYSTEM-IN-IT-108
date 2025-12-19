<?php
/**
 * AgriTrack Database Setup Script
 * This script helps you set up the database for AgriTrack
 * Run this file in your browser: http://localhost/agritrack/setup_database.php
 */

// Database configuration
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'agritrack_10kdata';

$step = $_GET['step'] ?? '1';
$message = '';
$error = '';
$success = false;

// Step 1: Test connection
if ($step == '1') {
    $conn = @mysqli_connect($db_host, $db_user, $db_pass);
    if ($conn) {
        $message = "✅ Database server connection successful!";
        $success = true;
    } else {
        $error = "❌ Cannot connect to MySQL server. Please check your XAMPP MySQL service is running.";
    }
}

// Step 2: Create database
if ($step == '2' && isset($_GET['create'])) {
    $conn = @mysqli_connect($db_host, $db_user, $db_pass);
    if ($conn) {
        $sql = "CREATE DATABASE IF NOT EXISTS `$db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci";
        if (mysqli_query($conn, $sql)) {
            $message = "✅ Database '$db_name' created successfully!";
            $success = true;
        } else {
            $error = "❌ Error creating database: " . mysqli_error($conn);
        }
        mysqli_close($conn);
    } else {
        $error = "❌ Cannot connect to MySQL server.";
    }
}

// Step 3: Import SQL file
if ($step == '3' && isset($_GET['import'])) {
    $sql_file = __DIR__ . '/sql/agritrack_db.sql';
    
    if (!file_exists($sql_file)) {
        $error = "❌ SQL file not found: $sql_file";
    } else {
        $conn = @mysqli_connect($db_host, $db_user, $db_pass, $db_name);
        if ($conn) {
            mysqli_set_charset($conn, 'utf8mb4');
            
            // Read SQL file
            $sql = file_get_contents($sql_file);
            
            // Remove CREATE DATABASE and USE statements (already connected)
            $sql = preg_replace('/CREATE DATABASE.*?;/i', '', $sql);
            $sql = preg_replace('/USE.*?;/i', '', $sql);
            
            // Split by semicolon and execute each statement
            $statements = array_filter(array_map('trim', explode(';', $sql)));
            $executed = 0;
            $failed = 0;
            
            foreach ($statements as $statement) {
                if (!empty($statement) && !preg_match('/^--/', $statement)) {
                    if (mysqli_query($conn, $statement)) {
                        $executed++;
                    } else {
                        $failed++;
                        // Don't stop on errors for IF NOT EXISTS statements
                        if (strpos(mysqli_error($conn), 'already exists') === false) {
                            $error .= "Warning: " . mysqli_error($conn) . "<br>";
                        }
                    }
                }
            }
            
            mysqli_close($conn);
            
            if ($failed == 0 || $executed > 0) {
                $message = "✅ Database imported successfully! ($executed statements executed)";
                $success = true;
            } else {
                $error = "⚠️ Some statements failed. Check errors above.";
            }
        } else {
            $error = "❌ Cannot connect to database '$db_name'. Please create it first.";
        }
    }
}

// Step 4: Verify setup
if ($step == '4') {
    require_once __DIR__ . '/includes/db_connect.php';
    
    $tables = ['users', 'crops', 'livestock', 'inventory', 'sales', 'expenses', 'farm_inputs', 'notifications', 'calendar_events', 'suppliers', 'system_settings'];
    $found_tables = [];
    
    $result = mysqli_query($conn, "SHOW TABLES");
    while ($row = mysqli_fetch_array($result)) {
        $found_tables[] = $row[0];
    }
    
    $missing = array_diff($tables, $found_tables);
    
    if (empty($missing)) {
        $message = "✅ All database tables are set up correctly!";
        $success = true;
    } else {
        $error = "⚠️ Missing tables: " . implode(', ', $missing);
    }
    
    mysqli_close($conn);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriTrack Database Setup</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 40px 0;
        }
        .setup-card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
        }
        .step-item {
            padding: 15px;
            margin: 10px 0;
            border-radius: 10px;
            background: #f8f9fa;
            transition: all 0.3s;
        }
        .step-item:hover {
            background: #e9ecef;
            transform: translateX(5px);
        }
        .step-number {
            display: inline-block;
            width: 40px;
            height: 40px;
            line-height: 40px;
            text-align: center;
            background: #667eea;
            color: white;
            border-radius: 50%;
            font-weight: bold;
            margin-right: 15px;
        }
        .step-completed .step-number {
            background: #28a745;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="card setup-card">
                    <div class="card-body p-5">
                        <div class="text-center mb-4">
                            <i class="bi bi-database text-primary" style="font-size: 3rem;"></i>
                            <h2 class="mt-3 mb-2">AgriTrack Database Setup</h2>
                            <p class="text-muted">Follow these steps to set up your database</p>
                        </div>

                        <?php if ($message): ?>
                            <div class="alert alert-success">
                                <i class="bi bi-check-circle me-2"></i><?php echo $message; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="bi bi-exclamation-triangle me-2"></i><?php echo $error; ?>
                            </div>
                        <?php endif; ?>

                        <div class="steps-container mt-4">
                            <!-- Step 1: Test Connection -->
                            <div class="step-item <?php echo ($step >= '1' && $success) ? 'step-completed' : ''; ?>">
                                <div class="d-flex align-items-center">
                                    <span class="step-number">1</span>
                                    <div class="flex-grow-1">
                                        <h5 class="mb-1">Test Database Connection</h5>
                                        <p class="text-muted small mb-0">Verify MySQL server is running</p>
                                    </div>
                                    <?php if ($step == '1'): ?>
                                        <a href="?step=1" class="btn btn-primary btn-sm">Test</a>
                                    <?php elseif ($step > '1' || $success): ?>
                                        <i class="bi bi-check-circle-fill text-success"></i>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Step 2: Create Database -->
                            <div class="step-item <?php echo ($step >= '2' && $success) ? 'step-completed' : ''; ?>">
                                <div class="d-flex align-items-center">
                                    <span class="step-number">2</span>
                                    <div class="flex-grow-1">
                                        <h5 class="mb-1">Create Database</h5>
                                        <p class="text-muted small mb-0">Create 'agritrack_10kdata' database</p>
                                    </div>
                                    <?php if ($step >= '2' && !isset($_GET['create'])): ?>
                                        <a href="?step=2&create=1" class="btn btn-primary btn-sm">Create</a>
                                    <?php elseif (isset($_GET['create']) && $success): ?>
                                        <i class="bi bi-check-circle-fill text-success"></i>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Step 3: Import SQL -->
                            <div class="step-item <?php echo ($step >= '3' && $success) ? 'step-completed' : ''; ?>">
                                <div class="d-flex align-items-center">
                                    <span class="step-number">3</span>
                                    <div class="flex-grow-1">
                                        <h5 class="mb-1">Import Database Schema</h5>
                                        <p class="text-muted small mb-0">Import tables and structure</p>
                                    </div>
                                    <?php if ($step >= '3' && !isset($_GET['import'])): ?>
                                        <a href="?step=3&import=1" class="btn btn-primary btn-sm">Import</a>
                                    <?php elseif (isset($_GET['import']) && $success): ?>
                                        <i class="bi bi-check-circle-fill text-success"></i>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Step 4: Verify -->
                            <div class="step-item <?php echo ($step >= '4' && $success) ? 'step-completed' : ''; ?>">
                                <div class="d-flex align-items-center">
                                    <span class="step-number">4</span>
                                    <div class="flex-grow-1">
                                        <h5 class="mb-1">Verify Setup</h5>
                                        <p class="text-muted small mb-0">Check all tables are created</p>
                                    </div>
                                    <?php if ($step >= '4'): ?>
                                        <a href="?step=4" class="btn btn-primary btn-sm">Verify</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 p-3 bg-light rounded">
                            <h6 class="mb-2"><i class="bi bi-info-circle me-2"></i>Alternative Method:</h6>
                            <p class="small mb-2">You can also import the database manually using phpMyAdmin:</p>
                            <ol class="small">
                                <li>Open <a href="http://localhost/phpmyadmin" target="_blank">phpMyAdmin</a></li>
                                <li>Create database: <code>agritrack_10kdata</code></li>
                                <li>Go to Import tab</li>
                                <li>Select file: <code>sql/agritrack_db.sql</code></li>
                                <li>Click Go</li>
                            </ol>
                        </div>

                        <div class="mt-4 text-center">
                            <a href="index.php" class="btn btn-success">
                                <i class="bi bi-arrow-left me-2"></i>Back to Login
                            </a>
                            <?php if ($step == '4' && $success): ?>
                                <a href="index.php" class="btn btn-primary ms-2">
                                    <i class="bi bi-check-circle me-2"></i>Setup Complete!
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

