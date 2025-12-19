<?php
/**
 * AgriTrack 10K Data Generator
 * Generates 8,000 users + 2,000 mixed records (inventory, sales, suppliers, crops, livestock, calendar)
 * 
 * Usage: Open in browser: http://localhost/agritrack/generate_10k_data.php
 */

set_time_limit(600); // 10 minutes max execution time
ini_set('memory_limit', '512M');
session_start();

// Database connection
require_once __DIR__ . '/includes/db_connect.php';

// Check if database exists and has schema
$tables_check = mysqli_query($conn, "SHOW TABLES");
$tables_exist = $tables_check && mysqli_num_rows($tables_check) > 0;

if (!$tables_exist) {
    die("❌ Database tables not found. Please run setup_database.php first or ensure db_connect.php creates tables.");
}

$action = $_GET['action'] ?? 'start';
$message = '';
$error = '';
$progress = [];

// First names and last names for random generation
$first_names = ['John', 'Maria', 'Jose', 'Anna', 'Carlos', 'Sarah', 'Michael', 'Lisa', 'David', 'Jennifer', 
                'James', 'Michelle', 'Robert', 'Patricia', 'William', 'Linda', 'Richard', 'Barbara', 'Joseph', 'Elizabeth',
                'Thomas', 'Jessica', 'Christopher', 'Susan', 'Daniel', 'Karen', 'Matthew', 'Nancy', 'Anthony', 'Betty',
                'Mark', 'Helen', 'Donald', 'Sandra', 'Steven', 'Donna', 'Paul', 'Carol', 'Andrew', 'Ruth',
                'Joshua', 'Sharon', 'Kenneth', 'Michelle', 'Kevin', 'Laura', 'Brian', 'Emily', 'George', 'Kimberly',
                'Edward', 'Deborah', 'Ronald', 'Amy', 'Timothy', 'Angela', 'Jason', 'Ashley', 'Jeffrey', 'Brenda',
                'Ryan', 'Emma', 'Jacob', 'Olivia', 'Gary', 'Cynthia', 'Nicholas', 'Marie', 'Eric', 'Janet',
                'Jonathan', 'Catherine', 'Stephen', 'Frances', 'Larry', 'Christine', 'Justin', 'Samantha', 'Scott', 'Debra',
                'Brandon', 'Rachel', 'Benjamin', 'Carolyn', 'Samuel', 'Janet', 'Frank', 'Virginia', 'Gregory', 'Maria',
                'Raymond', 'Heather', 'Alexander', 'Diane', 'Patrick', 'Julie', 'Jack', 'Joyce', 'Dennis', 'Victoria',
                'Jerry', 'Kelly', 'Tyler', 'Christina', 'Aaron', 'Joan', 'Jose', 'Evelyn', 'Henry', 'Judith',
                'Adam', 'Megan', 'Douglas', 'Cheryl', 'Nathan', 'Andrea', 'Zachary', 'Hannah', 'Kyle', 'Jacqueline',
                'Noah', 'Martha', 'Ethan', 'Gloria', 'Jeremy', 'Teresa', 'Hunter', 'Sara', 'Christian', 'Janice',
                'Mason', 'Marie', 'Logan', 'Julia', 'Jackson', 'Grace', 'Aiden', 'Judy', 'Lucas', 'Theresa'];

$last_names = ['Smith', 'Johnson', 'Williams', 'Brown', 'Jones', 'Garcia', 'Miller', 'Davis', 'Rodriguez', 'Martinez',
               'Hernandez', 'Lopez', 'Wilson', 'Anderson', 'Thomas', 'Taylor', 'Moore', 'Jackson', 'Martin', 'Lee',
               'Perez', 'Thompson', 'White', 'Harris', 'Sanchez', 'Clark', 'Ramirez', 'Lewis', 'Robinson', 'Walker',
               'Young', 'Allen', 'King', 'Wright', 'Scott', 'Torres', 'Nguyen', 'Hill', 'Flores', 'Green',
               'Adams', 'Nelson', 'Baker', 'Hall', 'Rivera', 'Campbell', 'Mitchell', 'Carter', 'Roberts', 'Gomez',
               'Phillips', 'Evans', 'Turner', 'Diaz', 'Parker', 'Cruz', 'Edwards', 'Collins', 'Reyes', 'Stewart',
               'Morris', 'Morales', 'Murphy', 'Cook', 'Rogers', 'Gutierrez', 'Ortiz', 'Morgan', 'Cooper', 'Peterson',
               'Bailey', 'Reed', 'Kelly', 'Howard', 'Ramos', 'Kim', 'Cox', 'Ward', 'Richardson', 'Watson',
               'Brooks', 'Chavez', 'Wood', 'James', 'Bennett', 'Gray', 'Mendoza', 'Ruiz', 'Hughes', 'Price',
               'Alvarez', 'Castillo', 'Sanders', 'Patel', 'Myers', 'Long', 'Ross', 'Foster', 'Jimenez', 'Powell',
               'Jenkins', 'Perry', 'Russell', 'Sullivan', 'Bell', 'Coleman', 'Butler', 'Henderson', 'Barnes', 'Gonzales',
               'Fisher', 'Vasquez', 'Simmons', 'Romero', 'Jordan', 'Patterson', 'Alexander', 'Hamilton', 'Graham', 'Reynolds',
               'Griffin', 'Wallace', 'Moreno', 'West', 'Cole', 'Hayes', 'Bryant', 'Herrera', 'Gibson', 'Ellis',
               'Tran', 'Medina', 'Aguilar', 'Stevens', 'Murray', 'Ford', 'Castro', 'Marshall', 'Owens', 'Harrison'];

// Categories and items for realistic data
$crop_names = ['Rice', 'Corn', 'Wheat', 'Tomato', 'Potato', 'Onion', 'Garlic', 'Cabbage', 'Carrot', 'Eggplant',
               'Pepper', 'Cucumber', 'Squash', 'Beans', 'Peas', 'Lettuce', 'Spinach', 'Broccoli', 'Cauliflower', 'Radish',
               'Sweet Potato', 'Cassava', 'Banana', 'Mango', 'Coconut', 'Pineapple', 'Papaya', 'Watermelon', 'Melon', 'Sugarcane',
               'Coffee', 'Cacao', 'Tobacco', 'Cotton', 'Jute', 'Rubber', 'Palm Oil', 'Soybean', 'Peanut', 'Sunflower'];

$livestock_types = ['Cattle', 'Carabao', 'Goat', 'Sheep', 'Pig', 'Chicken', 'Duck', 'Turkey', 'Goose', 'Rabbit',
                    'Horse', 'Donkey', 'Quail', 'Pigeon', 'Fish', 'Tilapia', 'Milkfish', 'Shrimp', 'Crab', 'Oyster'];

$inventory_categories = ['Fertilizer', 'Pesticide', 'Seed', 'Feed', 'Tool', 'Equipment', 'Medicine', 'Vaccine', 'Supplies', 'Other'];
$inventory_items = [
    'Fertilizer' => ['Urea', 'NPK 14-14-14', 'Complete Fertilizer', 'Organic Compost', 'Chicken Manure', 'Ammonium Sulfate'],
    'Pesticide' => ['Herbicide', 'Insecticide', 'Fungicide', 'Rodenticide', 'Molluscicide', 'Nematicide'],
    'Seed' => ['Rice Seed', 'Corn Seed', 'Vegetable Seeds', 'Hybrid Seeds', 'Open Pollinated Seeds'],
    'Feed' => ['Chicken Feed', 'Pig Feed', 'Cattle Feed', 'Goat Feed', 'Fish Feed', 'Concentrate Feed'],
    'Tool' => ['Shovel', 'Hoe', 'Rake', 'Pruning Shears', 'Sprayer', 'Wheelbarrow'],
    'Equipment' => ['Tractor', 'Plow', 'Harvester', 'Irrigation Pump', 'Generator', 'Water Pump'],
    'Medicine' => ['Antibiotics', 'Vitamins', 'Dewormer', 'Antiseptic', 'Pain Reliever'],
    'Vaccine' => ['FMD Vaccine', 'Newcastle Vaccine', 'Rabies Vaccine', 'Anthrax Vaccine'],
    'Supplies' => ['Rope', 'Net', 'Cage', 'Bucket', 'Container', 'Bag'],
    'Other' => ['Fuel', 'Lubricant', 'Battery', 'Wire', 'Nails', 'Lumber']
];

$supplier_categories = ['Fertilizer Supplier', 'Seed Supplier', 'Feed Supplier', 'Equipment Supplier', 'General Supplier'];

function randomDate($start_date, $end_date) {
    $start = strtotime($start_date);
    $end = strtotime($end_date);
    $random = mt_rand($start, $end);
    return date('Y-m-d', $random);
}

function randomDateTime($start_date, $end_date) {
    $start = strtotime($start_date);
    $end = strtotime($end_date);
    $random = mt_rand($start, $end);
    return date('Y-m-d H:i:s', $random);
}

// Generate 8,000 users
if ($action == 'generate_users') {
    $password_hash = password_hash('Loyzkie10', PASSWORD_DEFAULT);
    $batch_size = 100;
    $total_users = 8000;
    $generated = 0;
    
    mysqli_autocommit($conn, false);
    
    try {
        // Check existing users count
        $existing = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as cnt FROM users"));
        $existing_count = intval($existing['cnt'] ?? 0);
        
        if ($existing_count >= $total_users) {
            $message = "✅ Already have $existing_count users. Skipping user generation.";
        } else {
            $needed = $total_users - $existing_count;
            $progress[] = "Generating $needed new users...";
            
            for ($i = 0; $i < $needed; $i++) {
                $first_name = $GLOBALS['first_names'][array_rand($GLOBALS['first_names'])];
                $last_name = $GLOBALS['last_names'][array_rand($GLOBALS['last_names'])];
                $name = "$first_name $last_name";
                
                // Generate unique email
                $email_base = strtolower($first_name . '.' . $last_name . '.' . mt_rand(1000, 99999));
                $email = "$email_base@gmail.com";
                
                // Ensure unique email
                $check = mysqli_query($conn, "SELECT id FROM users WHERE email = '$email'");
                $attempts = 0;
                while (mysqli_num_rows($check) > 0 && $attempts < 10) {
                    $email = strtolower($first_name . '.' . $last_name . '.' . mt_rand(10000, 999999)) . "@gmail.com";
                    $check = mysqli_query($conn, "SELECT id FROM users WHERE email = '$email'");
                    $attempts++;
                }
                
                $role = (mt_rand(1, 100) <= 5) ? 'admin' : 'user'; // 5% admin
                $created_at = randomDateTime('2020-01-01', '2024-12-31');
                
                $sql = "INSERT INTO users (name, email, password_hash, role, created_at) 
                        VALUES ('" . mysqli_real_escape_string($conn, $name) . "', 
                                '" . mysqli_real_escape_string($conn, $email) . "', 
                                '$password_hash', 
                                '$role', 
                                '$created_at')";
                
                if (mysqli_query($conn, $sql)) {
                    $generated++;
                }
                
                if (($i + 1) % $batch_size == 0) {
                    mysqli_commit($conn);
                    mysqli_autocommit($conn, false);
                    $progress[] = "Generated " . ($i + 1) . " users...";
                }
            }
            
            mysqli_commit($conn);
            $message = "✅ Successfully generated $generated users!";
        }
        
        mysqli_autocommit($conn, true);
    } catch (Exception $e) {
        mysqli_rollback($conn);
        mysqli_autocommit($conn, true);
        $error = "❌ Error: " . $e->getMessage();
    }
}

// Generate 2,000 mixed records
if ($action == 'generate_mixed') {
    // Config: total mixed records (default 2000; allow 500–20000)
    $total_mixed = intval($_GET['total_mixed'] ?? 2000);
    if ($total_mixed < 500) { $total_mixed = 500; }
    if ($total_mixed > 20000) { $total_mixed = 20000; }

    // User ID range (admin can target specific ranges, e.g., 1-200 or 500-1000)
    $user_min = max(1, intval($_GET['user_min'] ?? 1));
    $user_max = max($user_min, intval($_GET['user_max'] ?? 150));
    // Optional explicit number of recipients (if empty, fallback to random 5-150)
    $recipients = isset($_GET['recipients']) && $_GET['recipients'] !== '' ? intval($_GET['recipients']) : null;
    if ($recipients !== null && $recipients < 1) { $recipients = 1; }

    // Get user IDs within range
    $range_users_result = mysqli_query($conn, "SELECT id FROM users WHERE id BETWEEN $user_min AND $user_max");
    $range_user_ids = [];
    while ($row = mysqli_fetch_assoc($range_users_result)) {
        $range_user_ids[] = $row['id'];
    }
    
    if (count($range_user_ids) < 1) {
        $error = "❌ Need at least 1 user in the specified range ($user_min - $user_max). Please adjust the range or generate users first.";
    } else {
        // Select recipients: custom if provided, else random 5-150 (capped by available)
        if ($recipients !== null) {
            $num_users = min($recipients, count($range_user_ids));
        } else {
            $num_users = mt_rand(5, min(150, count($range_user_ids)));
        }
        shuffle($range_user_ids);
        $user_ids = array_slice($range_user_ids, 0, $num_users);
        
        $progress[] = "Selected $num_users " . ($recipients !== null ? "users (custom)" : "random users") . " within range $user_min - $user_max (found " . count($range_user_ids) . " users)";
        $progress[] = "User IDs: " . implode(', ', array_slice($user_ids, 0, 10)) . (count($user_ids) > 10 ? '...' : '');
        
        // Track records per user
        $user_record_count = [];
        foreach ($user_ids as $uid) {
            $user_record_count[$uid] = [
                'inventory' => 0,
                'sales' => 0,
                'suppliers' => 0,
                'crops' => 0,
                'livestock' => 0,
                'calendar' => 0,
                'expenses' => 0,
                'total' => 0
            ];
        }
        
        // Dynamic distribution (percent-based)
        $percent = [
            'inventory' => 17.5,
            'sales' => 15,
            'suppliers' => 7.5,
            'crops' => 17.5,
            'livestock' => 17.5,
            'calendar' => 12.5,
            'expenses' => 12.5
        ];
        $distribution = [];
        $allocated = 0;
        foreach ($percent as $k => $p) {
            $distribution[$k] = (int) floor($total_mixed * ($p / 100));
            $allocated += $distribution[$k];
        }
        // Distribute remainder to inventory
        $remainder = $total_mixed - $allocated;
        if ($remainder > 0) {
            $distribution['inventory'] += $remainder;
        }
        
        mysqli_autocommit($conn, false);
        $generated = 0;
        
        try {
            // Generate Suppliers first (needed for inventory)
            $progress[] = "Generating suppliers...";
            $supplier_ids = [];
            // Distribute suppliers more evenly
            $supplier_per_user = max(1, floor($distribution['suppliers'] / count($user_ids)));
            $supplier_remainder = $distribution['suppliers'] % count($user_ids);
            $user_index = 0;
            
            for ($i = 0; $i < $distribution['suppliers']; $i++) {
                // Rotate through users for better distribution
                if ($i > 0 && $i % $supplier_per_user == 0 && $user_index < count($user_ids) - 1) {
                    $user_index++;
                }
                $user_id = $user_ids[$user_index];
                $supplier_name = $GLOBALS['last_names'][array_rand($GLOBALS['last_names'])] . " " . 
                                ['Trading', 'Supply Co.', 'Agri Supply', 'Farm Supply', 'Agricultural Services'][array_rand([0,1,2,3,4])];
                $contact_person = $GLOBALS['first_names'][array_rand($GLOBALS['first_names'])] . " " . 
                                 $GLOBALS['last_names'][array_rand($GLOBALS['last_names'])];
                $email = strtolower(str_replace(' ', '', $supplier_name)) . mt_rand(1, 999) . "@supplier.com";
                $phone = "09" . mt_rand(100000000, 999999999);
                $address = mt_rand(1, 999) . " " . ['Street', 'Avenue', 'Road', 'Boulevard'][array_rand([0,1,2,3])] . ", " . 
                          ['Manila', 'Cebu', 'Davao', 'Iloilo', 'Bacolod', 'Cagayan de Oro'][array_rand([0,1,2,3,4,5])];
                $category = $GLOBALS['supplier_categories'][array_rand($GLOBALS['supplier_categories'])];
                $rating = round(mt_rand(30, 50) / 10, 2); // 3.0 to 5.0
                $total_orders = mt_rand(1, 100);
                $total_spent = mt_rand(10000, 500000);
                $last_order = randomDate('2023-01-01', '2024-12-31');
                $created_at = randomDateTime('2020-01-01', '2024-12-31');
                
                $sql = "INSERT INTO suppliers (supplier_name, contact_person, email, phone, address, category, rating, 
                        total_orders, total_spent, last_order_date, created_by, created_at) 
                        VALUES ('" . mysqli_real_escape_string($conn, $supplier_name) . "',
                                '" . mysqli_real_escape_string($conn, $contact_person) . "',
                                '" . mysqli_real_escape_string($conn, $email) . "',
                                '$phone',
                                '" . mysqli_real_escape_string($conn, $address) . "',
                                '" . mysqli_real_escape_string($conn, $category) . "',
                                $rating,
                                $total_orders,
                                $total_spent,
                                '$last_order',
                                $user_id,
                                '$created_at')";
                
                if (mysqli_query($conn, $sql)) {
                    $supplier_ids[] = mysqli_insert_id($conn);
                    $user_record_count[$user_id]['suppliers']++;
                    $user_record_count[$user_id]['total']++;
                    $generated++;
                }
            }
            
            // Generate Inventory
            $progress[] = "Generating inventory items...";
            $inventory_ids = [];
            $inventory_per_user = max(1, floor($distribution['inventory'] / count($user_ids)));
            $user_index = 0;
            
            for ($i = 0; $i < $distribution['inventory']; $i++) {
                // Rotate through users for better distribution
                if ($i > 0 && $i % $inventory_per_user == 0 && $user_index < count($user_ids) - 1) {
                    $user_index++;
                }
                $user_id = $user_ids[$user_index];
                $category = $GLOBALS['inventory_categories'][array_rand($GLOBALS['inventory_categories'])];
                $items = $GLOBALS['inventory_items'][$category] ?? ['Item'];
                $item_name = $items[array_rand($items)] . " " . mt_rand(1, 10);
                $quantity = mt_rand(10, 1000);
                $reorder_level = mt_rand(5, 50);
                $unit = in_array($category, ['Fertilizer', 'Feed', 'Seed']) ? 'kg' : 
                       ($category == 'Tool' || $category == 'Equipment' ? 'pcs' : 'units');
                $cost_per_unit = mt_rand(50, 5000) / 10;
                $supplier_id = count($supplier_ids) > 0 ? $supplier_ids[array_rand($supplier_ids)] : null;
                $purchase_date = randomDate('2023-01-01', '2024-12-31');
                $expiry_date = mt_rand(1, 10) > 7 ? randomDate('2024-01-01', '2026-12-31') : null;
                $created_at = randomDateTime('2020-01-01', '2024-12-31');
                
                $supplier_sql = $supplier_id ? ", supplier_id, purchase_date" : "";
                $supplier_val = $supplier_id ? ", $supplier_id, '$purchase_date'" : "";
                $expiry_sql = $expiry_date ? ", expiry_date" : "";
                $expiry_val = $expiry_date ? ", '$expiry_date'" : "";
                
                $sql = "INSERT INTO inventory (item_name, category, quantity, reorder_level, unit, cost_per_unit, 
                        created_by, updated_at$supplier_sql$expiry_sql) 
                        VALUES ('" . mysqli_real_escape_string($conn, $item_name) . "',
                                '" . mysqli_real_escape_string($conn, $category) . "',
                                $quantity,
                                $reorder_level,
                                '$unit',
                                $cost_per_unit,
                                $user_id,
                                '$created_at'$supplier_val$expiry_val)";
                
                if (mysqli_query($conn, $sql)) {
                    $inventory_ids[] = mysqli_insert_id($conn);
                    $user_record_count[$user_id]['inventory']++;
                    $user_record_count[$user_id]['total']++;
                    $generated++;
                }
            }
            
            // Generate Crops
            $progress[] = "Generating crop records...";
            $crop_ids = [];
            $crops_per_user = max(1, floor($distribution['crops'] / count($user_ids)));
            $user_index = 0;
            
            for ($i = 0; $i < $distribution['crops']; $i++) {
                // Rotate through users for better distribution
                if ($i > 0 && $i % $crops_per_user == 0 && $user_index < count($user_ids) - 1) {
                    $user_index++;
                }
                $user_id = $user_ids[$user_index];
                $crop_name = $GLOBALS['crop_names'][array_rand($GLOBALS['crop_names'])];
                $variety = ['Hybrid', 'Open Pollinated', 'Heirloom', 'F1'][array_rand([0,1,2,3])] . " " . mt_rand(1, 10);
                $planting_date = randomDate('2023-01-01', '2024-12-31');
                $harvest_date = mt_rand(1, 10) > 3 ? randomDate($planting_date, '2024-12-31') : null;
                $area_hectares = round(mt_rand(1, 100) / 10, 2);
                $yield_kg = $harvest_date ? mt_rand(100, 10000) : null;
                $status = $harvest_date ? (mt_rand(1, 10) > 8 ? 'harvested' : 'growing') : 
                         (mt_rand(1, 10) > 7 ? 'planned' : 'planted');
                $fertilizer_used = mt_rand(1, 10) > 5 ? 'NPK 14-14-14' : null;
                $pesticide_used = mt_rand(1, 10) > 6 ? 'Insecticide' : null;
                $notes = mt_rand(1, 10) > 7 ? 'Good growth, healthy plants' : null;
                $total_cost = mt_rand(5000, 50000);
                $created_at = randomDateTime('2020-01-01', '2024-12-31');
                
                $sql = "INSERT INTO crops (crop_name, variety, planting_date, harvest_date, area_hectares, yield_kg, 
                        fertilizer_used, pesticide_used, status, notes, total_cost, created_by, created_at, updated_at) 
                        VALUES ('" . mysqli_real_escape_string($conn, $crop_name) . "',
                                '" . mysqli_real_escape_string($conn, $variety) . "',
                                '$planting_date',
                                " . ($harvest_date ? "'$harvest_date'" : "NULL") . ",
                                $area_hectares,
                                " . ($yield_kg ? $yield_kg : "NULL") . ",
                                " . ($fertilizer_used ? "'" . mysqli_real_escape_string($conn, $fertilizer_used) . "'" : "NULL") . ",
                                " . ($pesticide_used ? "'" . mysqli_real_escape_string($conn, $pesticide_used) . "'" : "NULL") . ",
                                '$status',
                                " . ($notes ? "'" . mysqli_real_escape_string($conn, $notes) . "'" : "NULL") . ",
                                $total_cost,
                                $user_id,
                                '$created_at',
                                '$created_at')";
                
                if (mysqli_query($conn, $sql)) {
                    $crop_ids[] = mysqli_insert_id($conn);
                    $user_record_count[$user_id]['crops']++;
                    $user_record_count[$user_id]['total']++;
                    $generated++;
                }
            }
            
            // Generate Livestock
            $progress[] = "Generating livestock records...";
            $livestock_ids = [];
            $livestock_per_user = max(1, floor($distribution['livestock'] / count($user_ids)));
            $user_index = 0;
            
            for ($i = 0; $i < $distribution['livestock']; $i++) {
                // Rotate through users for better distribution
                if ($i > 0 && $i % $livestock_per_user == 0 && $user_index < count($user_ids) - 1) {
                    $user_index++;
                }
                $user_id = $user_ids[$user_index];
                $livestock_type = $GLOBALS['livestock_types'][array_rand($GLOBALS['livestock_types'])];
                $breed = ['Local', 'Hybrid', 'Purebred', 'Crossbred'][array_rand([0,1,2,3])];
                $quantity = mt_rand(1, 50);
                $birth_date = randomDate('2020-01-01', '2024-12-31');
                $age_days = (time() - strtotime($birth_date)) / 86400;
                $weight_kg = round(mt_rand(10, 500) / 10, 2);
                $health_status = ['healthy', 'healthy', 'healthy', 'sick', 'recovered'][array_rand([0,1,2,3,4])];
                $feed_type = ['Commercial Feed', 'Grazing', 'Mixed Feed', 'Organic Feed'][array_rand([0,1,2,3])];
                $vaccination_date = mt_rand(1, 10) > 6 ? randomDate($birth_date, '2024-12-31') : null;
                $gender = ['male', 'female', 'unknown'][array_rand([0,1,2])];
                $tag_id = 'TAG-' . mt_rand(1000, 9999);
                $location = ['Farm A', 'Farm B', 'Pasture 1', 'Barn 1', 'Coop 1'][array_rand([0,1,2,3,4])];
                $source = ['Purchase', 'Breeding', 'Gift', 'Trade'][array_rand([0,1,2,3])];
                $total_cost = mt_rand(1000, 50000);
                $purchase_price = mt_rand(500, 25000);
                $notes = mt_rand(1, 10) > 7 ? 'Healthy and active' : null;
                $created_at = randomDateTime('2020-01-01', '2024-12-31');
                
                $sql = "INSERT INTO livestock (livestock_type, breed, quantity, birth_date, age_days, weight_kg, 
                        health_status, feed_type, vaccination_date, gender, tag_id, location, source, total_cost, 
                        purchase_price, notes, created_by, created_at, updated_at) 
                        VALUES ('" . mysqli_real_escape_string($conn, $livestock_type) . "',
                                '" . mysqli_real_escape_string($conn, $breed) . "',
                                $quantity,
                                '$birth_date',
                                " . intval($age_days) . ",
                                $weight_kg,
                                '$health_status',
                                '" . mysqli_real_escape_string($conn, $feed_type) . "',
                                " . ($vaccination_date ? "'$vaccination_date'" : "NULL") . ",
                                '$gender',
                                '$tag_id',
                                '" . mysqli_real_escape_string($conn, $location) . "',
                                '" . mysqli_real_escape_string($conn, $source) . "',
                                $total_cost,
                                $purchase_price,
                                " . ($notes ? "'" . mysqli_real_escape_string($conn, $notes) . "'" : "NULL") . ",
                                $user_id,
                                '$created_at',
                                '$created_at')";
                
                if (mysqli_query($conn, $sql)) {
                    $livestock_ids[] = mysqli_insert_id($conn);
                    $user_record_count[$user_id]['livestock']++;
                    $user_record_count[$user_id]['total']++;
                    $generated++;
                }
            }
            
            // Generate Sales
            $progress[] = "Generating sales records...";
            $sales_ids = [];
            $sales_per_user = max(1, floor($distribution['sales'] / count($user_ids)));
            $user_index = 0;
            
            for ($i = 0; $i < $distribution['sales']; $i++) {
                // Rotate through users for better distribution
                if ($i > 0 && $i % $sales_per_user == 0 && $user_index < count($user_ids) - 1) {
                    $user_index++;
                }
                $user_id = $user_ids[$user_index];
                $product_name = mt_rand(1, 10) > 5 ? 
                    $GLOBALS['crop_names'][array_rand($GLOBALS['crop_names'])] : 
                    $GLOBALS['livestock_types'][array_rand($GLOBALS['livestock_types'])];
                $date_sold = randomDate('2023-01-01', '2024-12-31');
                $quantity = mt_rand(1, 100);
                $price_per_unit = mt_rand(50, 500);
                $total_cost = $quantity * $price_per_unit;
                $buyer = $GLOBALS['last_names'][array_rand($GLOBALS['last_names'])] . " " . 
                        ['Trading', 'Market', 'Buyer', 'Cooperative'][array_rand([0,1,2,3])];
                $payment_status = ['paid', 'paid', 'paid', 'pending', 'partial'][array_rand([0,1,2,3,4])];
                $crop_id = count($crop_ids) > 0 && mt_rand(1, 10) > 6 ? $crop_ids[array_rand($crop_ids)] : null;
                $livestock_id = !$crop_id && count($livestock_ids) > 0 && mt_rand(1, 10) > 6 ? $livestock_ids[array_rand($livestock_ids)] : null;
                $inventory_id = !$crop_id && !$livestock_id && count($inventory_ids) > 0 && mt_rand(1, 10) > 7 ? $inventory_ids[array_rand($inventory_ids)] : null;
                $notes = mt_rand(1, 10) > 8 ? 'Good quality product' : null;
                $created_at = randomDateTime('2020-01-01', '2024-12-31');
                
                $crop_sql = $crop_id ? ", crop_id" : "";
                $crop_val = $crop_id ? ", $crop_id" : "";
                $livestock_sql = $livestock_id ? ", livestock_id" : "";
                $livestock_val = $livestock_id ? ", $livestock_id" : "";
                $inventory_sql = $inventory_id ? ", inventory_id" : "";
                $inventory_val = $inventory_id ? ", $inventory_id" : "";
                
                $sql = "INSERT INTO sales (product_name, date_sold, quantity, price_per_unit, total_cost, buyer, 
                        payment_status, created_by, created_at$crop_sql$livestock_sql$inventory_sql, notes) 
                        VALUES ('" . mysqli_real_escape_string($conn, $product_name) . "',
                                '$date_sold',
                                $quantity,
                                $price_per_unit,
                                $total_cost,
                                '" . mysqli_real_escape_string($conn, $buyer) . "',
                                '$payment_status',
                                $user_id,
                                '$created_at'$crop_val$livestock_val$inventory_val,
                                " . ($notes ? "'" . mysqli_real_escape_string($conn, $notes) . "'" : "NULL") . ")";
                
                if (mysqli_query($conn, $sql)) {
                    $sales_ids[] = mysqli_insert_id($conn);
                    $user_record_count[$user_id]['sales']++;
                    $user_record_count[$user_id]['total']++;
                    $generated++;
                }
            }
            
            // Generate Calendar Events
            $progress[] = "Generating calendar events...";
            $calendar_per_user = max(1, floor($distribution['calendar'] / count($user_ids)));
            $user_index = 0;
            
            for ($i = 0; $i < $distribution['calendar']; $i++) {
                // Rotate through users for better distribution
                if ($i > 0 && $i % $calendar_per_user == 0 && $user_index < count($user_ids) - 1) {
                    $user_index++;
                }
                $user_id = $user_ids[$user_index];
                $event_types = ['planting', 'harvest', 'vaccination', 'feeding', 'maintenance', 'other'];
                $event_type = $event_types[array_rand($event_types)];
                
                $titles = [
                    'planting' => ['Plant Rice', 'Plant Corn', 'Start Planting Season', 'Transplant Seedlings'],
                    'harvest' => ['Harvest Rice', 'Harvest Corn', 'Harvest Vegetables', 'Harvest Season'],
                    'vaccination' => ['Vaccinate Livestock', 'FMD Vaccination', 'Annual Vaccination'],
                    'feeding' => ['Feed Livestock', 'Supplement Feeding', 'Special Feed'],
                    'maintenance' => ['Farm Maintenance', 'Equipment Check', 'Irrigation Check'],
                    'other' => ['Farm Meeting', 'Supplier Visit', 'Market Day']
                ];
                
                $title = $titles[$event_type][array_rand($titles[$event_type])];
                $description = 'Scheduled ' . $event_type . ' activity';
                $event_date = randomDate('2024-01-01', '2025-12-31');
                $event_time = sprintf("%02d:00:00", mt_rand(6, 18));
                $reminder_days = mt_rand(0, 7);
                $is_completed = mt_rand(1, 10) > 7 ? 1 : 0;
                
                $related_crop_id = ($event_type == 'planting' || $event_type == 'harvest') && count($crop_ids) > 0 && mt_rand(1, 10) > 5 ? 
                    $crop_ids[array_rand($crop_ids)] : null;
                $related_livestock_id = ($event_type == 'vaccination' || $event_type == 'feeding') && count($livestock_ids) > 0 && mt_rand(1, 10) > 5 ? 
                    $livestock_ids[array_rand($livestock_ids)] : null;
                $inventory_id = mt_rand(1, 10) > 8 && count($inventory_ids) > 0 ? $inventory_ids[array_rand($inventory_ids)] : null;
                
                $crop_sql = $related_crop_id ? ", related_crop_id" : "";
                $crop_val = $related_crop_id ? ", $related_crop_id" : "";
                $livestock_sql = $related_livestock_id ? ", related_livestock_id" : "";
                $livestock_val = $related_livestock_id ? ", $related_livestock_id" : "";
                $inv_sql = $inventory_id ? ", inventory_id" : "";
                $inv_val = $inventory_id ? ", $inventory_id" : "";
                
                $sql = "INSERT INTO calendar_events (title, description, event_date, event_time, event_type, 
                        reminder_days, is_completed, created_by, created_at$crop_sql$livestock_sql$inv_sql) 
                        VALUES ('" . mysqli_real_escape_string($conn, $title) . "',
                                '" . mysqli_real_escape_string($conn, $description) . "',
                                '$event_date',
                                '$event_time',
                                '$event_type',
                                $reminder_days,
                                $is_completed,
                                $user_id,
                                '$created_at'$crop_val$livestock_val$inv_val)";
                
                if (mysqli_query($conn, $sql)) {
                    $user_record_count[$user_id]['calendar']++;
                    $user_record_count[$user_id]['total']++;
                    $generated++;
                }
            }
            
            // Generate Expenses (linked when possible)
            $progress[] = "Generating expenses records...";
            $expenses_per_user = max(1, floor($distribution['expenses'] / count($user_ids)));
            $user_index = 0;
            
            for ($i = 0; $i < $distribution['expenses']; $i++) {
                if ($i > 0 && $i % $expenses_per_user == 0 && $user_index < count($user_ids) - 1) {
                    $user_index++;
                }
                $user_id = $user_ids[$user_index];
                
                $expense_name = ['Fuel','Labor','Maintenance','Transport','Equipment','Utilities','Supplies'][array_rand([0,1,2,3,4,5,6])];
                $category = ['labor','utilities','equipment','transport','maintenance','inventory','other'][array_rand([0,1,2,3,4,5,6])];
                $amount = mt_rand(500, 50000) / 1.0;
                $expense_date = randomDate('2023-01-01', '2024-12-31');
                $description = mt_rand(1, 10) > 6 ? 'Auto-generated expense record' : null;
                $created_at = randomDateTime('2020-01-01', '2024-12-31');

                // Link to existing generated records when available
                $inventory_id = (!empty($inventory_ids) && mt_rand(1, 10) > 4) ? $inventory_ids[array_rand($inventory_ids)] : null;
                $crop_id = (!empty($crop_ids) && mt_rand(1, 10) > 7) ? $crop_ids[array_rand($crop_ids)] : null;
                $livestock_id = (!empty($livestock_ids) && mt_rand(1, 10) > 7) ? $livestock_ids[array_rand($livestock_ids)] : null;
                $sale_id = (!empty($sales_ids) && mt_rand(1, 10) > 8) ? $sales_ids[array_rand($sales_ids)] : null;
                
                $sql = "INSERT INTO expenses (
                            expense_name, category, amount, expense_date, description,
                            inventory_id, crop_id, livestock_id, sale_id,
                            created_by, created_at
                        )
                        VALUES (
                            '" . mysqli_real_escape_string($conn, $expense_name) . "',
                            '" . mysqli_real_escape_string($conn, $category) . "',
                            $amount,
                            '$expense_date',
                            " . ($description ? "'" . mysqli_real_escape_string($conn, $description) . "'" : "NULL") . ",
                            " . ($inventory_id ? intval($inventory_id) : "NULL") . ",
                            " . ($crop_id ? intval($crop_id) : "NULL") . ",
                            " . ($livestock_id ? intval($livestock_id) : "NULL") . ",
                            " . ($sale_id ? intval($sale_id) : "NULL") . ",
                            $user_id,
                            '$created_at'
                        )";
                
                if (mysqli_query($conn, $sql)) {
                    $user_record_count[$user_id]['expenses']++;
                    $user_record_count[$user_id]['total']++;
                    $generated++;
                }
            }
            
            mysqli_commit($conn);
            
            // Generate summary of user distribution
            $summary = [];
            $summary[] = "✅ Successfully generated $generated mixed records!";
            $summary[] = "";
            $summary[] = "📊 Distribution Summary:";
            $summary[] = "Total Users with Records: " . count(array_filter($user_record_count, function($u) { return $u['total'] > 0; }));
            $summary[] = "";
            
            // Sort users by total records
            uasort($user_record_count, function($a, $b) {
                return $b['total'] - $a['total'];
            });
            
            // Show top 20 users
            $summary[] = "Top 20 Users by Record Count:";
            $count = 0;
            foreach ($user_record_count as $uid => $counts) {
                if ($counts['total'] > 0 && $count < 20) {
                    $user_info = mysqli_fetch_assoc(mysqli_query($conn, "SELECT name, email FROM users WHERE id = $uid"));
                    $name = $user_info['name'] ?? "User $uid";
                    $email = $user_info['email'] ?? "";
                    $summary[] = sprintf("  User #%d (%s): %d total (Inv:%d, Sales:%d, Supp:%d, Crops:%d, Livestock:%d, Calendar:%d, Expenses:%d)",
                        $uid, $name, $counts['total'], $counts['inventory'], $counts['sales'], 
                        $counts['suppliers'], $counts['crops'], $counts['livestock'], $counts['calendar'], $counts['expenses']);
                    $count++;
                }
            }
            
            // Store summary in session or variable
            $message = implode("\n", $summary);
            
            // Also create detailed report
            $report_details = [];
            foreach ($user_record_count as $uid => $counts) {
                if ($counts['total'] > 0) {
                    $user_info = mysqli_fetch_assoc(mysqli_query($conn, "SELECT name, email FROM users WHERE id = $uid"));
                    $report_details[] = [
                        'user_id' => $uid,
                        'name' => $user_info['name'] ?? "User $uid",
                        'email' => $user_info['email'] ?? "",
                        'counts' => $counts
                    ];
                }
            }
            
            // Store in session for display
            $_SESSION['data_distribution_report'] = $report_details;
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error = "❌ Error: " . $e->getMessage();
        }
        
        mysqli_autocommit($conn, true);
    }
}

// Get statistics
$stats = [];
$stats['users'] = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as cnt FROM users"))['cnt'] ?? 0;
$stats['inventory'] = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as cnt FROM inventory"))['cnt'] ?? 0;
$stats['sales'] = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as cnt FROM sales"))['cnt'] ?? 0;
$stats['suppliers'] = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as cnt FROM suppliers"))['cnt'] ?? 0;
$stats['crops'] = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as cnt FROM crops"))['cnt'] ?? 0;
$stats['livestock'] = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as cnt FROM livestock"))['cnt'] ?? 0;
$stats['calendar'] = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as cnt FROM calendar_events"))['cnt'] ?? 0;
$stats['expenses'] = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as cnt FROM expenses"))['cnt'] ?? 0;

// Get user distribution statistics
$user_distribution = [];
if ($stats['users'] > 0) {
    $dist_query = "
        SELECT 
            u.id,
            u.name,
            u.email,
            (SELECT COUNT(*) FROM inventory WHERE created_by = u.id) as inventory_count,
            (SELECT COUNT(*) FROM sales WHERE created_by = u.id) as sales_count,
            (SELECT COUNT(*) FROM suppliers WHERE created_by = u.id) as suppliers_count,
            (SELECT COUNT(*) FROM crops WHERE created_by = u.id) as crops_count,
            (SELECT COUNT(*) FROM livestock WHERE created_by = u.id) as livestock_count,
            (SELECT COUNT(*) FROM calendar_events WHERE created_by = u.id) as calendar_count,
            (SELECT COUNT(*) FROM expenses WHERE created_by = u.id) as expenses_count
        FROM users u
        HAVING (inventory_count + sales_count + suppliers_count + crops_count + livestock_count + calendar_count + expenses_count) > 0
        ORDER BY (inventory_count + sales_count + suppliers_count + crops_count + livestock_count + calendar_count + expenses_count) DESC
        LIMIT 50
    ";
    $dist_result = mysqli_query($conn, $dist_query);
    while ($row = mysqli_fetch_assoc($dist_result)) {
        $row['total'] = $row['inventory_count'] + $row['sales_count'] + $row['suppliers_count'] + 
                        $row['crops_count'] + $row['livestock_count'] + $row['calendar_count'] + $row['expenses_count'];
        $user_distribution[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generate 10K Data - AgriTrack</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 40px 0;
        }
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin: 10px 0;
            text-align: center;
            transition: transform 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: #667eea;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-10">
                <div class="card">
                    <div class="card-body p-5">
                        <div class="text-center mb-4">
                            <i class="bi bi-database-fill-add text-primary" style="font-size: 3rem;"></i>
                            <h2 class="mt-3 mb-2">AgriTrack 10K Data Generator</h2>
                            <p class="text-muted">Generate 8,000 users + 2,000 mixed records</p>
                        </div>

                        <?php if ($message): ?>
                            <div class="alert alert-success">
                                <i class="bi bi-check-circle me-2"></i>
                                <div style="white-space: pre-line;"><?php echo htmlspecialchars($message); ?></div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($user_distribution)): ?>
                            <div class="card mt-3">
                                <div class="card-header bg-info text-white">
                                    <h5 class="mb-0"><i class="bi bi-people-fill me-2"></i>Users with Mixed Data Records</h5>
                                </div>
                                <div class="card-body">
                                    <p class="text-muted">
                                        <strong>Showing top 50 users</strong> who have received the 2,000 mixed records (inventory, sales, suppliers, crops, livestock, calendar, expenses):
                                    </p>
                                    <div class="table-responsive" style="max-height: 500px; overflow-y: auto;">
                                        <table class="table table-sm table-striped table-hover">
                                            <thead class="table-dark sticky-top">
                                                <tr>
                                                    <th>#</th>
                                                    <th>User ID</th>
                                                    <th>Name</th>
                                                    <th>Email</th>
                                                    <th class="text-center">Total</th>
                                                    <th class="text-center">Inventory</th>
                                                    <th class="text-center">Sales</th>
                                                    <th class="text-center">Suppliers</th>
                                                    <th class="text-center">Crops</th>
                                                    <th class="text-center">Livestock</th>
                                                    <th class="text-center">Calendar</th>
                                                    <th class="text-center">Expenses</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php 
                                                $rank = 1;
                                                foreach ($user_distribution as $user): 
                                                ?>
                                                    <tr>
                                                        <td><strong><?php echo $rank++; ?></strong></td>
                                                        <td><code>#<?php echo $user['id']; ?></code></td>
                                                        <td><?php echo htmlspecialchars($user['name']); ?></td>
                                                        <td><small class="text-muted"><?php echo htmlspecialchars($user['email']); ?></small></td>
                                                        <td class="text-center">
                                                            <span class="badge bg-primary"><?php echo $user['total']; ?></span>
                                                        </td>
                                                        <td class="text-center"><?php echo $user['inventory_count']; ?></td>
                                                        <td class="text-center"><?php echo $user['sales_count']; ?></td>
                                                        <td class="text-center"><?php echo $user['suppliers_count']; ?></td>
                                                        <td class="text-center"><?php echo $user['crops_count']; ?></td>
                                                        <td class="text-center"><?php echo $user['livestock_count']; ?></td>
                                                        <td class="text-center"><?php echo $user['calendar_count']; ?></td>
                                                        <td class="text-center"><?php echo $user['expenses_count']; ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="mt-3 p-3 bg-light rounded">
                                        <strong>Summary:</strong>
                                        <ul class="mb-0">
                                            <li><strong>Total Users with Records:</strong> <?php echo count($user_distribution); ?> users (showing top 50)</li>
                                            <li><strong>Total Records Distributed:</strong> <?php echo array_sum(array_column($user_distribution, 'total')); ?> records</li>
                                            <li><strong>Average Records per User:</strong> <?php echo count($user_distribution) > 0 ? round(array_sum(array_column($user_distribution, 'total')) / count($user_distribution), 2) : 0; ?> records</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (isset($_SESSION['data_distribution_report']) && !empty($_SESSION['data_distribution_report'])): ?>
                            <div class="card mt-3">
                                <div class="card-header bg-success text-white">
                                    <h5 class="mb-0"><i class="bi bi-check-circle-fill me-2"></i>Generation Report (Just Created)</h5>
                                </div>
                                <div class="card-body">
                                    <p class="text-muted">Distribution from the most recent generation:</p>
                                    <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                                        <table class="table table-sm table-striped table-hover">
                                            <thead class="table-success sticky-top">
                                                <tr>
                                                    <th>User ID</th>
                                                    <th>Name</th>
                                                    <th>Email</th>
                                                    <th>Total</th>
                                                    <th>Inventory</th>
                                                    <th>Sales</th>
                                                    <th>Suppliers</th>
                                                    <th>Crops</th>
                                                    <th>Livestock</th>
                                                    <th>Calendar</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php 
                                                $report = $_SESSION['data_distribution_report'];
                                                usort($report, function($a, $b) {
                                                    return $b['counts']['total'] - $a['counts']['total'];
                                                });
                                                foreach ($report as $user): 
                                                ?>
                                                    <tr>
                                                        <td><strong>#<?php echo $user['user_id']; ?></strong></td>
                                                        <td><?php echo htmlspecialchars($user['name']); ?></td>
                                                        <td><small><?php echo htmlspecialchars($user['email']); ?></small></td>
                                                        <td><span class="badge bg-success"><?php echo $user['counts']['total']; ?></span></td>
                                                        <td><?php echo $user['counts']['inventory']; ?></td>
                                                        <td><?php echo $user['counts']['sales']; ?></td>
                                                        <td><?php echo $user['counts']['suppliers']; ?></td>
                                                        <td><?php echo $user['counts']['crops']; ?></td>
                                                        <td><?php echo $user['counts']['livestock']; ?></td>
                                                        <td><?php echo $user['counts']['calendar']; ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="bi bi-exclamation-triangle me-2"></i><?php echo $error; ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($progress)): ?>
                            <div class="alert alert-info">
                                <?php foreach ($progress as $p): ?>
                                    <div><?php echo $p; ?></div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Statistics -->
                        <div class="row mb-4">
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-number"><?php echo number_format($stats['users']); ?></div>
                                    <div class="text-muted">Users</div>
                                    <small class="text-muted">Target: 8,000</small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-number"><?php echo number_format($stats['inventory']); ?></div>
                                    <div class="text-muted">Inventory</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-number"><?php echo number_format($stats['sales']); ?></div>
                                    <div class="text-muted">Sales</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-number"><?php echo number_format($stats['suppliers']); ?></div>
                                    <div class="text-muted">Suppliers</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-number"><?php echo number_format($stats['crops']); ?></div>
                                    <div class="text-muted">Crops</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-number"><?php echo number_format($stats['livestock']); ?></div>
                                    <div class="text-muted">Livestock</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-number"><?php echo number_format($stats['calendar']); ?></div>
                                    <div class="text-muted">Calendar Events</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-number"><?php echo number_format($stats['expenses']); ?></div>
                                    <div class="text-muted">Expenses</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-number"><?php echo number_format($stats['inventory'] + $stats['sales'] + $stats['suppliers'] + $stats['crops'] + $stats['livestock'] + $stats['calendar'] + $stats['expenses']); ?></div>
                                    <div class="text-muted">Total Mixed Records</div>
                                    <small class="text-muted">Target: 2,000</small>
                                </div>
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="card bg-light">
                                    <div class="card-body">
                                        <h5 class="card-title">
                                            <i class="bi bi-people-fill me-2"></i>Generate 8,000 Users
                                        </h5>
                                        <p class="card-text small text-muted">
                                            Creates 8,000 users with random names, @gmail.com emails, and password: <strong>Loyzkie10</strong>
                                        </p>
                                        <a href="?action=generate_users" class="btn btn-primary" onclick="return confirm('This will generate 8,000 users. Continue?')">
                                            <i class="bi bi-play-fill me-2"></i>Generate Users
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="card bg-light">
                                    <div class="card-body">
                                        <h5 class="card-title">
                                            <i class="bi bi-grid-3x3-gap-fill me-2"></i>Generate 2,000 Mixed Records
                                        </h5>
                                        <p class="card-text small text-muted">
                                            Creates 2,000 records (inventory, sales, suppliers, crops, livestock, calendar, expenses) assigned to 5-150 random users <br>
                                            <strong>Tip:</strong> Set user ID range (e.g., 1-200 or 500-1000)
                                        </p>
                                        <form method="get" class="row g-2">
                                            <input type="hidden" name="action" value="generate_mixed">
                                            <div class="col-12">
                                                <label class="form-label small mb-1">Total Mixed Records (500 - 20000)</label>
                                                <input type="number" name="total_mixed" class="form-control" min="500" max="20000" value="<?php echo isset($_GET['total_mixed']) ? intval($_GET['total_mixed']) : 2000; ?>">
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label small mb-1">Number of Recipients (leave blank for random 5-150)</label>
                                                <input type="number" name="recipients" class="form-control" min="1" value="<?php echo isset($_GET['recipients']) && $_GET['recipients'] !== '' ? intval($_GET['recipients']) : ''; ?>">
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label small mb-1">User ID Min</label>
                                                <input type="number" name="user_min" class="form-control" min="1" value="<?php echo isset($_GET['user_min']) ? intval($_GET['user_min']) : 1; ?>">
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label small mb-1">User ID Max</label>
                                                <input type="number" name="user_max" class="form-control" min="1" value="<?php echo isset($_GET['user_max']) ? intval($_GET['user_max']) : 150; ?>">
                                            </div>
                                            <div class="col-12 d-grid">
                                                <button type="submit" class="btn btn-success" onclick="return confirm('This will generate mixed records. Continue?')">
                                                    <i class="bi bi-play-fill me-2"></i>Generate Mixed Data
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="alert alert-warning mt-4">
                            <i class="bi bi-info-circle me-2"></i>
                            <strong>Note:</strong> This process may take several minutes. Please do not close the browser during generation. <br>
                            <small class="text-muted">You can set user range and total records (e.g., 2000, 5000, 8000, 10000). Max 20,000.</small>
                        </div>

                        <div class="text-center mt-4">
                            <a href="index.php" class="btn btn-outline-light">
                                <i class="bi bi-arrow-left me-2"></i>Back to Login
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

