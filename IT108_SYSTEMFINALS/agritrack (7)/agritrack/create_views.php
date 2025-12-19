<?php
/**
 * AgriTrack Database Views Creation Script
 * This script creates useful database views for reporting and analytics
 * Run this file in your browser: http://localhost/agritrack/create_views.php
 */

require_once __DIR__ . '/includes/db_connect.php';

$message = '';
$error = '';
$success = false;
$views_created = [];

// Handle POST request to create views
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_views'])) {
    // Read the views SQL file
    $views_file = __DIR__ . '/sql/database_views.sql';
    
    if (!file_exists($views_file)) {
        $error = "❌ Views SQL file not found: $views_file";
    } else {
    $sql_content = file_get_contents($views_file);
    
    // Remove the USE statement if present
    $sql_content = preg_replace('/USE\s+`?[^`;]+`?\s*;/i', '', $sql_content);
    
    // Split by CREATE OR REPLACE VIEW to get individual view statements
    // This regex finds each CREATE OR REPLACE VIEW statement
    preg_match_all('/CREATE\s+(?:OR\s+REPLACE\s+)?VIEW\s+[^;]+;/is', $sql_content, $matches);
    
    if (!empty($matches[0])) {
        $statements = $matches[0];
    } else {
        // Fallback: split by semicolon and filter for CREATE VIEW statements
        $all_statements = explode(';', $sql_content);
        $statements = array_filter(
            array_map('trim', $all_statements),
            function($stmt) {
                return !empty($stmt) && stripos($stmt, 'CREATE') !== false && stripos($stmt, 'VIEW') !== false;
            }
        );
    }
    
    $conn = $GLOBALS['conn'] ?? null;
    if (!$conn) {
        $error = "❌ Database connection not available. Please check db_connect.php";
    } else {
        mysqli_set_charset($conn, 'utf8mb4');
        
        // Execute each view creation statement
        foreach ($statements as $statement) {
            $statement = trim($statement);
            if (empty($statement)) continue;
            
            // Extract view name for logging
            $view_name = null;
            if (preg_match('/CREATE\s+(?:OR\s+REPLACE\s+)?VIEW\s+`?([a-zA-Z0-9_]+)`?/i', $statement, $matches)) {
                $view_name = $matches[1];
            }
            
            // Try to create the view
            if (mysqli_query($conn, $statement)) {
                $views_created[] = $view_name ?: "View";
            } else {
                $error_msg = mysqli_error($conn);
                // If view already exists, drop and recreate
                if ($view_name && (stripos($error_msg, 'already exists') !== false || stripos($error_msg, 'Duplicate') !== false)) {
                    mysqli_query($conn, "DROP VIEW IF EXISTS `$view_name`");
                    if (mysqli_query($conn, $statement)) {
                        $views_created[] = $view_name . " (recreated)";
                    } else {
                        $error .= "❌ Error recreating view '$view_name': " . mysqli_error($conn) . "<br>";
                    }
                } else {
                    $error .= "❌ Error creating view" . ($view_name ? " '$view_name'" : "") . ": $error_msg<br>";
                }
            }
        }
        
        if (count($views_created) > 0) {
            $success = true;
            $message = "✅ Successfully created " . count($views_created) . " database view(s)!";
        } else if (empty($error)) {
            $error = "⚠️ No views were created. Please check the SQL file.";
        }
    }
}
} else {
    // Just show the page, don't create views yet
}

// Get list of existing views
$existing_views = [];
if (isset($conn) && $conn) {
    $result = mysqli_query($conn, "SHOW FULL TABLES WHERE Table_type = 'VIEW'");
    if ($result) {
        while ($row = mysqli_fetch_array($result)) {
            $existing_views[] = $row[0];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Database Views - AgriTrack</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        .container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            padding: 40px;
            max-width: 800px;
            width: 100%;
        }
        h1 {
            color: #333;
            margin-bottom: 10px;
            font-size: 28px;
        }
        .subtitle {
            color: #666;
            margin-bottom: 30px;
            font-size: 14px;
        }
        .message {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 500;
        }
        .success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        .btn {
            display: inline-block;
            padding: 12px 30px;
            background: #667eea;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-weight: 600;
            transition: background 0.3s;
            border: none;
            cursor: pointer;
            font-size: 16px;
        }
        .btn:hover {
            background: #5568d3;
        }
        .btn-success {
            background: #28a745;
        }
        .btn-success:hover {
            background: #218838;
        }
        .views-list {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
        }
        .views-list h3 {
            color: #333;
            margin-bottom: 15px;
            font-size: 18px;
        }
        .view-item {
            padding: 8px 12px;
            margin: 5px 0;
            background: white;
            border-left: 3px solid #667eea;
            border-radius: 4px;
        }
        .view-item strong {
            color: #667eea;
        }
        .actions {
            margin-top: 30px;
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }
        code {
            background: #f4f4f4;
            padding: 2px 6px;
            border-radius: 3px;
            font-family: 'Courier New', monospace;
            font-size: 13px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>📊 Create Database Views</h1>
        <p class="subtitle">AgriTrack Database Views Creation Tool</p>
        
        <?php if ($message): ?>
            <div class="message success">
                <?php echo $message; ?>
                <?php if (count($views_created) > 0): ?>
                    <ul style="margin-top: 10px; margin-left: 20px;">
                        <?php foreach ($views_created as $view): ?>
                            <li><code><?php echo htmlspecialchars($view); ?></code></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="message error">
                <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <?php if (count($existing_views) > 0): ?>
            <div class="views-list">
                <h3>📋 Existing Views in Database:</h3>
                <?php foreach ($existing_views as $view): ?>
                    <div class="view-item">
                        <strong><?php echo htmlspecialchars($view); ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="message info">
                ℹ️ No views found in the database. Click the button below to create them.
            </div>
        <?php endif; ?>
        
        <div class="actions">
            <form method="POST" style="display: inline;">
                <button type="submit" class="btn btn-success" name="create_views">
                    🚀 Create All Views
                </button>
            </form>
            <a href="dashboard.php" class="btn">← Back to Dashboard</a>
            <a href="sql/database_views.sql" class="btn" target="_blank">📄 View SQL File</a>
        </div>
        
        <div style="margin-top: 30px; padding: 20px; background: #f8f9fa; border-radius: 8px;">
            <h3 style="margin-bottom: 15px; color: #333;">Available Views:</h3>
            <ul style="line-height: 2; color: #555;">
                <li><code>v_farm_financial_summary</code> - Financial overview (sales vs expenses)</li>
                <li><code>v_crop_summary</code> - Comprehensive crop information</li>
                <li><code>v_livestock_summary</code> - Comprehensive livestock information</li>
                <li><code>v_inventory_status</code> - Inventory with low stock alerts</li>
                <li><code>v_sales_detail</code> - Detailed sales with related data</li>
                <li><code>v_expense_detail</code> - Detailed expenses with related data</li>
                <li><code>v_monthly_sales_report</code> - Monthly sales summary</li>
                <li><code>v_monthly_expenses_report</code> - Monthly expenses summary</li>
                <li><code>v_calendar_events_summary</code> - Calendar events with status</li>
                <li><code>v_user_activity_summary</code> - User activity across modules</li>
                <li><code>v_crop_performance</code> - Crop performance metrics</li>
                <li><code>v_supplier_summary</code> - Supplier information and statistics</li>
            </ul>
        </div>
    </div>
</body>
</html>

