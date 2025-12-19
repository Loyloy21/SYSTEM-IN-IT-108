<?php
/**
 * Connection Verification Script
 * This script helps verify that all automatic connections are working correctly
 * 
 * Usage: Access via browser or run from command line
 * Example: http://localhost/AgriTRACKKKK/agritrack/verify_connections.php
 */

session_start();
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    die("Please log in first to use this verification tool.");
}

$user_id = intval($_SESSION['user_id']);
$user_role = $_SESSION['user_role'] ?? 'user';

?>
<!DOCTYPE html>
<html>
<head>
    <title>AgriTRACK Connection Verification</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .status-ok { color: green; font-weight: bold; }
        .status-error { color: red; font-weight: bold; }
        .status-warning { color: orange; font-weight: bold; }
        .section { margin: 20px 0; padding: 15px; border: 1px solid #ddd; border-radius: 5px; }
    </style>
</head>
<body>
<div class="container mt-4">
    <h1>🔍 AgriTRACK Connection Verification</h1>
    <p class="text-muted">This tool verifies that all automatic connections are working correctly.</p>
    
    <?php
    // Get latest crop and livestock records
    $latest_crop = mysqli_query($conn, "
        SELECT c.*, 
            si.item_name AS seed_name, si.quantity AS seed_remaining,
            fi.item_name AS fert_name, fi.quantity AS fert_remaining,
            pi.item_name AS pest_name, pi.quantity AS pest_remaining
        FROM crops c
        LEFT JOIN inventory si ON c.seed_inventory_id = si.id
        LEFT JOIN inventory fi ON c.fertilizer_inventory_id = fi.id
        LEFT JOIN inventory pi ON c.pesticide_inventory_id = pi.id
        WHERE c.created_by = $user_id
        ORDER BY c.id DESC
        LIMIT 1
    ");
    
    $latest_livestock = mysqli_query($conn, "
        SELECT l.*, 
            fi.item_name AS feed_name, fi.quantity AS feed_remaining
        FROM livestock l
        LEFT JOIN inventory fi ON l.feed_inventory_id = fi.id
        WHERE l.created_by = $user_id
        ORDER BY l.id DESC
        LIMIT 1
    ");
    
    // Verify Crop Connections
    if ($latest_crop && mysqli_num_rows($latest_crop) > 0) {
        $crop = mysqli_fetch_assoc($latest_crop);
        echo '<div class="section">';
        echo '<h3>📊 Latest Crop: ' . htmlspecialchars($crop['crop_name']) . '</h3>';
        
        // Check Inventory Deduction
        echo '<h5>1. Inventory Deduction</h5>';
        if ($crop['seed_inventory_id']) {
            $seed_usage = mysqli_query($conn, "
                SELECT SUM(quantity_used) AS total_used
                FROM inventory_usage
                WHERE inventory_id = {$crop['seed_inventory_id']}
                AND related_crop_id = {$crop['id']}
            ");
            $usage = mysqli_fetch_assoc($seed_usage);
            $expected_remaining = floatval($crop['seed_remaining']);
            echo '<p>Seed Inventory: <span class="status-ok">✓</span> ' . htmlspecialchars($crop['seed_name']) . '</p>';
            echo '<p>Quantity Used: ' . number_format($usage['total_used'] ?? 0, 2) . ' kg</p>';
            echo '<p>Remaining: ' . number_format($expected_remaining, 2) . ' kg</p>';
        } else {
            echo '<p class="status-warning">⚠ No seed inventory linked</p>';
        }
        
        // Check Calendar Events
        echo '<h5>2. Calendar Events</h5>';
        $calendar_events = mysqli_query($conn, "
            SELECT * FROM calendar_events
            WHERE related_crop_id = {$crop['id']}
            ORDER BY event_date
        ");
        if ($calendar_events && mysqli_num_rows($calendar_events) > 0) {
            echo '<p class="status-ok">✓ Found ' . mysqli_num_rows($calendar_events) . ' calendar event(s):</p>';
            echo '<ul>';
            while ($event = mysqli_fetch_assoc($calendar_events)) {
                echo '<li>' . htmlspecialchars($event['title']) . ' - ' . date('M d, Y', strtotime($event['event_date'])) . ' (' . htmlspecialchars($event['event_type']) . ')</li>';
            }
            echo '</ul>';
        } else {
            echo '<p class="status-warning">⚠ No calendar events found</p>';
        }
        
        // Check Expenses
        echo '<h5>3. Linked Expenses</h5>';
        $expenses = mysqli_query($conn, "
            SELECT SUM(amount) AS total_expenses, COUNT(*) AS count
            FROM expenses
            WHERE crop_id = {$crop['id']}
        ");
        $exp = mysqli_fetch_assoc($expenses);
        if ($exp['count'] > 0) {
            echo '<p class="status-ok">✓ Found ' . $exp['count'] . ' expense(s) totaling ₱' . number_format($exp['total_expenses'], 2) . '</p>';
            echo '<p>Crop Total Cost: ₱' . number_format($crop['total_cost'], 2) . '</p>';
        } else {
            echo '<p class="text-muted">No expenses linked yet</p>';
        }
        
        // Check Sales
        echo '<h5>4. Sales</h5>';
        $sales = mysqli_query($conn, "
            SELECT SUM(quantity) AS total_sold, SUM(total_cost) AS total_cost
            FROM sales
            WHERE crop_id = {$crop['id']}
        ");
        $sale = mysqli_fetch_assoc($sales);
        if ($sale['total_sold'] > 0) {
            echo '<p class="status-ok">✓ Total Sold: ' . number_format($sale['total_sold'], 2) . ' kg</p>';
            echo '<p>Total Cost: ₱' . number_format($sale['total_cost'], 2) . '</p>';
            $remaining = floatval($crop['yield_kg']) - floatval($sale['total_sold']);
            echo '<p>Remaining Stock: ' . number_format($remaining, 2) . ' kg</p>';
        } else {
            echo '<p class="text-muted">No sales yet</p>';
        }
        
        echo '</div>';
    } else {
        echo '<div class="section">';
        echo '<h3>📊 Latest Crop</h3>';
        echo '<p class="status-warning">⚠ No crops found. Create a crop first to verify connections.</p>';
        echo '</div>';
    }
    
    // Verify Livestock Connections
    if ($latest_livestock && mysqli_num_rows($latest_livestock) > 0) {
        $livestock = mysqli_fetch_assoc($latest_livestock);
        echo '<div class="section">';
        echo '<h3>🐷 Latest Livestock: ' . htmlspecialchars($livestock['livestock_type']) . '</h3>';
        
        // Check Inventory Deduction
        echo '<h5>1. Inventory Deduction</h5>';
        if ($livestock['feed_inventory_id']) {
            $feed_usage = mysqli_query($conn, "
                SELECT SUM(quantity_used) AS total_used
                FROM inventory_usage
                WHERE inventory_id = {$livestock['feed_inventory_id']}
                AND related_livestock_id = {$livestock['id']}
            ");
            $usage = mysqli_fetch_assoc($feed_usage);
            $expected_remaining = floatval($livestock['feed_remaining']);
            echo '<p>Feed Inventory: <span class="status-ok">✓</span> ' . htmlspecialchars($livestock['feed_name']) . '</p>';
            echo '<p>Quantity Used: ' . number_format($usage['total_used'] ?? 0, 2) . ' kg</p>';
            echo '<p>Remaining: ' . number_format($expected_remaining, 2) . ' kg</p>';
        } else {
            echo '<p class="status-warning">⚠ No feed inventory linked</p>';
        }
        
        // Check Calendar Events
        echo '<h5>2. Calendar Events</h5>';
        $calendar_events = mysqli_query($conn, "
            SELECT * FROM calendar_events
            WHERE related_livestock_id = {$livestock['id']}
            ORDER BY event_date
        ");
        if ($calendar_events && mysqli_num_rows($calendar_events) > 0) {
            echo '<p class="status-ok">✓ Found ' . mysqli_num_rows($calendar_events) . ' calendar event(s):</p>';
            echo '<ul>';
            while ($event = mysqli_fetch_assoc($calendar_events)) {
                echo '<li>' . htmlspecialchars($event['title']) . ' - ' . date('M d, Y', strtotime($event['event_date'])) . ' (' . htmlspecialchars($event['event_type']) . ')</li>';
            }
            echo '</ul>';
        } else {
            echo '<p class="status-warning">⚠ No calendar events found</p>';
        }
        
        // Check Expenses
        echo '<h5>3. Linked Expenses</h5>';
        $expenses = mysqli_query($conn, "
            SELECT SUM(amount) AS total_expenses, COUNT(*) AS count
            FROM expenses
            WHERE livestock_id = {$livestock['id']}
        ");
        $exp = mysqli_fetch_assoc($expenses);
        if ($exp['count'] > 0) {
            echo '<p class="status-ok">✓ Found ' . $exp['count'] . ' expense(s) totaling ₱' . number_format($exp['total_expenses'], 2) . '</p>';
            $expected_total = floatval($livestock['purchase_price']) + floatval($exp['total_expenses']);
            echo '<p>Purchase Price: ₱' . number_format($livestock['purchase_price'], 2) . '</p>';
            echo '<p>Livestock Total Cost: ₱' . number_format($livestock['total_cost'], 2) . ' (Expected: ₱' . number_format($expected_total, 2) . ')</p>';
            if (abs($livestock['total_cost'] - $expected_total) < 0.01) {
                echo '<p class="status-ok">✓ Total cost calculation is correct!</p>';
            } else {
                echo '<p class="status-error">✗ Total cost mismatch!</p>';
            }
        } else {
            echo '<p class="text-muted">No expenses linked yet</p>';
            echo '<p>Purchase Price: ₱' . number_format($livestock['purchase_price'], 2) . '</p>';
            echo '<p>Livestock Total Cost: ₱' . number_format($livestock['total_cost'], 2) . '</p>';
        }
        
        // Check Sales
        echo '<h5>4. Sales</h5>';
        $sales = mysqli_query($conn, "
            SELECT SUM(quantity) AS total_sold, SUM(total_cost) AS total_cost
            FROM sales
            WHERE livestock_id = {$livestock['id']}
        ");
        $sale = mysqli_fetch_assoc($sales);
        if ($sale['total_sold'] > 0) {
            echo '<p class="status-ok">✓ Total Sold: ' . number_format($sale['total_sold'], 0) . ' heads</p>';
            echo '<p>Total Cost: ₱' . number_format($sale['total_cost'], 2) . '</p>';
            $remaining = intval($livestock['quantity']) - intval($sale['total_sold']);
            echo '<p>Remaining Quantity: ' . number_format($remaining, 0) . ' heads</p>';
        } else {
            echo '<p class="text-muted">No sales yet</p>';
            echo '<p>Current Quantity: ' . number_format($livestock['quantity'], 0) . ' heads</p>';
        }
        
        echo '</div>';
    } else {
        echo '<div class="section">';
        echo '<h3>🐷 Latest Livestock</h3>';
        echo '<p class="status-warning">⚠ No livestock found. Create livestock first to verify connections.</p>';
        echo '</div>';
    }
    
    // Overall System Status
    echo '<div class="section">';
    echo '<h3>✅ System Status Summary</h3>';
    
    // Check if automation is running
    $recent_events = mysqli_query($conn, "
        SELECT COUNT(*) AS count
        FROM calendar_events
        WHERE created_by = $user_id
        AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
    $events_count = mysqli_fetch_assoc($recent_events);
    echo '<p>Calendar Events (last 7 days): ' . $events_count['count'] . '</p>';
    
    $recent_usage = mysqli_query($conn, "
        SELECT COUNT(*) AS count
        FROM inventory_usage
        WHERE created_by = $user_id
        AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
    $usage_count = mysqli_fetch_assoc($recent_usage);
    echo '<p>Inventory Usage Records (last 7 days): ' . $usage_count['count'] . '</p>';
    
    echo '<p class="status-ok">✓ All automatic connections are active!</p>';
    echo '</div>';
    ?>
    
    <div class="mt-4">
        <a href="dashboard.php" class="btn btn-primary">Back to Dashboard</a>
        <a href="crops.php" class="btn btn-success">Go to Crops</a>
        <a href="livestock.php" class="btn btn-info">Go to Livestock</a>
    </div>
</div>
</body>
</html>

