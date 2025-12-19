<?php
// Database connection (auto-provision)
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'agritrack_10kdata';

if (function_exists('mysqli_report')) { mysqli_report(MYSQLI_REPORT_OFF); }

$conn = @mysqli_connect($db_host, $db_user, $db_pass, $db_name);
if (!$conn) {
	$temp = @mysqli_connect($db_host, $db_user, $db_pass);
	if (!$temp) { die('DB server connection failed: ' . mysqli_connect_error()); }
	@mysqli_query($temp, "CREATE DATABASE IF NOT EXISTS `$db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
	@mysqli_close($temp);
	$conn = mysqli_connect($db_host, $db_user, $db_pass, $db_name);
	if (!$conn) { die('DB connection failed after creation: ' . mysqli_connect_error()); }
}
mysqli_set_charset($conn, 'utf8mb4');

// Schema
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS users (
	id INT AUTO_INCREMENT PRIMARY KEY,
	name VARCHAR(100) NOT NULL,
	email VARCHAR(150) NOT NULL UNIQUE,
	password_hash VARCHAR(255) NOT NULL,
	role ENUM('admin','user') NOT NULL DEFAULT 'user',
	created_at DATETIME NOT NULL
) ENGINE=InnoDB");

// Add last_login column if it doesn't exist
addColumnIfNotExists($conn, 'users', 'last_login', 'DATETIME NULL');

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS farm_records (
	id INT AUTO_INCREMENT PRIMARY KEY,
	record_type ENUM('crop','livestock') NOT NULL DEFAULT 'crop',
	item_name VARCHAR(150) NOT NULL,
	planting_date DATE NULL,
	livestock_type VARCHAR(120) NULL,
	age INT NULL,
	condition_note VARCHAR(255) NULL,
	harvest_date DATE NULL,
	yield_kg DECIMAL(12,2) NULL,
	survival_rate DECIMAL(5,2) NULL,
	created_by INT NOT NULL,
	created_at DATETIME NOT NULL,
	INDEX (created_by),
	CONSTRAINT fk_fr_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS inventory (
	id INT AUTO_INCREMENT PRIMARY KEY,
	item_name VARCHAR(150) NOT NULL,
	category VARCHAR(100) NOT NULL,
	quantity INT NOT NULL DEFAULT 0,
	reorder_level INT NOT NULL DEFAULT 10,
	unit VARCHAR(30) NOT NULL DEFAULT 'pcs',
	expiry_date DATE NULL,
	created_by INT NOT NULL,
	updated_at DATETIME NOT NULL,
	INDEX (category),
	INDEX (expiry_date),
	INDEX (created_by),
	CONSTRAINT fk_inventory_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// Add columns if they don't exist
addColumnIfNotExists($conn, 'inventory', 'expiry_date', 'DATE NULL');
addColumnIfNotExists($conn, 'inventory', 'created_by', 'INT NULL');
// Important inventory upgrades: Cost, Supplier, Purchase Date
addColumnIfNotExists($conn, 'inventory', 'cost_per_unit', 'DECIMAL(10,2) NULL');
addColumnIfNotExists($conn, 'inventory', 'supplier_name', 'VARCHAR(150) NULL');
addColumnIfNotExists($conn, 'inventory', 'supplier_id', 'INT NULL');
addColumnIfNotExists($conn, 'inventory', 'purchase_date', 'DATE NULL');

// Add foreign key for supplier_id if it doesn't exist
$fk_supplier = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='inventory' AND COLUMN_NAME='supplier_id' AND CONSTRAINT_NAME='fk_inventory_supplier'");
if (!$fk_supplier || mysqli_num_rows($fk_supplier) === 0) {
	mysqli_query($conn, "ALTER TABLE inventory ADD INDEX idx_supplier_id (supplier_id)");
	mysqli_query($conn, "ALTER TABLE inventory ADD CONSTRAINT fk_inventory_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL");
}

// Change quantity from INT to DECIMAL to support decimal quantities (e.g., 2.5 kg)
$check_qty_type = mysqli_query($conn, "SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory' AND COLUMN_NAME = 'quantity'");
if ($check_qty_type && ($qty_row = mysqli_fetch_assoc($check_qty_type))) {
	if ($qty_row['DATA_TYPE'] === 'int') {
		mysqli_query($conn, "ALTER TABLE inventory MODIFY quantity DECIMAL(10,2) NOT NULL DEFAULT 0");
	}
}
// Set default created_by for existing records (assign to first user)
$check_col = mysqli_query($conn, "SHOW COLUMNS FROM inventory LIKE 'created_by'");
if ($check_col && mysqli_num_rows($check_col) > 0) {
	$first_user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM users ORDER BY id ASC LIMIT 1"));
	if ($first_user) {
		mysqli_query($conn, "UPDATE inventory SET created_by = " . intval($first_user['id']) . " WHERE created_by IS NULL OR created_by = 0");
		// Make it NOT NULL after setting defaults
		mysqli_query($conn, "ALTER TABLE inventory MODIFY created_by INT NOT NULL");
	}
}
// Add foreign key if it doesn't exist
$fk_inv_user = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='inventory' AND COLUMN_NAME='created_by' AND CONSTRAINT_NAME='fk_inventory_user'");
if (!$fk_inv_user || mysqli_num_rows($fk_inv_user) === 0) {
	mysqli_query($conn, "ALTER TABLE inventory ADD INDEX idx_created_by (created_by)");
	mysqli_query($conn, "ALTER TABLE inventory ADD CONSTRAINT fk_inventory_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE");
}

// Scheduled Inventory Deductions table (for daily/recurring deductions)
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS inventory_schedules (
	id INT AUTO_INCREMENT PRIMARY KEY,
	inventory_id INT NOT NULL,
	deduct_quantity DECIMAL(10,2) NOT NULL,
	schedule_type ENUM('daily','weekly','monthly') DEFAULT 'daily',
	start_date DATE NOT NULL,
	end_date DATE NULL,
	is_active TINYINT(1) DEFAULT 1,
	last_deducted DATE NULL,
	usage_notes TEXT NULL,
	created_by INT NOT NULL,
	created_at DATETIME NOT NULL,
	INDEX (inventory_id),
	INDEX (is_active),
	INDEX (last_deducted),
	CONSTRAINT fk_schedule_inventory FOREIGN KEY (inventory_id) REFERENCES inventory(id) ON DELETE CASCADE,
	CONSTRAINT fk_schedule_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// Update deduct_quantity to DECIMAL if it's still INT
$check_col = mysqli_query($conn, "SHOW COLUMNS FROM inventory_schedules WHERE Field='deduct_quantity' AND Type LIKE '%int%'");
if ($check_col && mysqli_num_rows($check_col) > 0) {
	mysqli_query($conn, "ALTER TABLE inventory_schedules MODIFY deduct_quantity DECIMAL(10,2) NOT NULL");
}

// Inventory Usage Tracking table (to track where inventory items are used)
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS inventory_usage (
	id INT AUTO_INCREMENT PRIMARY KEY,
	inventory_id INT NOT NULL,
	quantity_used DECIMAL(10,2) NOT NULL,
	usage_type ENUM('crop','livestock','farm_input','manual','scheduled') DEFAULT 'manual',
	related_crop_id INT NULL,
	related_livestock_id INT NULL,
	related_farm_input_id INT NULL,
	usage_date DATE NOT NULL,
	usage_notes TEXT NULL,
	created_by INT NOT NULL,
	created_at DATETIME NOT NULL,
	INDEX (inventory_id),
	INDEX (usage_type),
	INDEX (usage_date),
	INDEX (related_crop_id),
	INDEX (related_livestock_id),
	CONSTRAINT fk_usage_inventory FOREIGN KEY (inventory_id) REFERENCES inventory(id) ON DELETE CASCADE,
	CONSTRAINT fk_usage_crop FOREIGN KEY (related_crop_id) REFERENCES crops(id) ON DELETE SET NULL,
	CONSTRAINT fk_usage_livestock FOREIGN KEY (related_livestock_id) REFERENCES livestock(id) ON DELETE SET NULL,
	CONSTRAINT fk_usage_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS sales (
	id INT AUTO_INCREMENT PRIMARY KEY,
	product_name VARCHAR(150) NOT NULL,
	date_sold DATE NOT NULL,
	quantity INT NOT NULL,
	price_per_unit DECIMAL(12,2) NOT NULL,
	buyer VARCHAR(150) NULL,
	notes VARCHAR(255) NULL,
	created_by INT NULL,
	created_at DATETIME NOT NULL,
	INDEX (created_by),
	CONSTRAINT fk_sales_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS notifications (
	id INT AUTO_INCREMENT PRIMARY KEY,
	user_id INT NOT NULL,
	message VARCHAR(255) NOT NULL,
	is_read TINYINT(1) NOT NULL DEFAULT 0,
	created_at DATETIME NOT NULL,
	INDEX (user_id),
	CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// New tables for enhanced flow
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS crops (
	id INT AUTO_INCREMENT PRIMARY KEY,
	crop_name VARCHAR(150) NOT NULL,
	variety VARCHAR(100) NULL,
	planting_date DATE NOT NULL,
	harvest_date DATE NULL,
	area_hectares DECIMAL(8,2) NULL,
	yield_kg DECIMAL(12,2) NULL,
	fertilizer_used VARCHAR(255) NULL,
	pesticide_used VARCHAR(255) NULL,
	status ENUM('planted','growing','harvested','failed') DEFAULT 'planted',
	notes TEXT NULL,
	created_by INT NOT NULL,
	created_at DATETIME NOT NULL,
	updated_at DATETIME NULL,
	INDEX (created_by),
	CONSTRAINT fk_crop_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS livestock (
	id INT AUTO_INCREMENT PRIMARY KEY,
	livestock_type VARCHAR(100) NOT NULL,
	breed VARCHAR(100) NULL,
	quantity INT NOT NULL DEFAULT 1,
	birth_date DATE NULL,
	age_days INT NULL,
	weight_kg DECIMAL(8,2) NULL,
	health_status ENUM('healthy','sick','recovered','deceased') DEFAULT 'healthy',
	feed_type VARCHAR(150) NULL,
	vaccination_date DATE NULL,
	notes TEXT NULL,
	created_by INT NOT NULL,
	created_at DATETIME NOT NULL,
	updated_at DATETIME NULL,
	INDEX (created_by),
	CONSTRAINT fk_livestock_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS farm_inputs (
	id INT AUTO_INCREMENT PRIMARY KEY,
	input_name VARCHAR(150) NOT NULL,
	category ENUM('fertilizer','feed','seed','pesticide','tool','other') NOT NULL,
	quantity DECIMAL(10,2) NOT NULL,
	unit VARCHAR(30) NOT NULL DEFAULT 'kg',
	cost_per_unit DECIMAL(10,2) NULL,
	supplier VARCHAR(150) NULL,
	date_purchased DATE NULL,
	date_used DATE NULL,
	usage_notes TEXT NULL,
	created_by INT NOT NULL,
	created_at DATETIME NOT NULL,
	INDEX (created_by),
	CONSTRAINT fk_input_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS audit_trail (
	id INT AUTO_INCREMENT PRIMARY KEY,
	user_id INT NOT NULL,
	action VARCHAR(100) NOT NULL,
	table_name VARCHAR(50) NULL,
	record_id INT NULL,
	details TEXT NULL,
	ip_address VARCHAR(45) NULL,
	created_at DATETIME NOT NULL,
	INDEX (user_id),
	INDEX (created_at),
	CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS cloud_sync_log (
	id INT AUTO_INCREMENT PRIMARY KEY,
	sync_type VARCHAR(50) NOT NULL,
	table_name VARCHAR(50) NULL,
	record_id INT NULL,
	status ENUM('pending','synced','failed') DEFAULT 'pending',
	synced_at DATETIME NULL,
	created_at DATETIME NOT NULL,
	INDEX (status),
	INDEX (created_at)
) ENGINE=InnoDB");

// NEW TABLES FOR UPGRADES
// Expenses table for financial management
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS expenses (
	id INT AUTO_INCREMENT PRIMARY KEY,
	expense_name VARCHAR(150) NOT NULL,
	category ENUM('labor','utilities','equipment','transport','maintenance','other') NOT NULL DEFAULT 'other',
	amount DECIMAL(12,2) NOT NULL,
	expense_date DATE NOT NULL,
	description TEXT NULL,
	created_by INT NOT NULL,
	created_at DATETIME NOT NULL,
	INDEX (created_by),
	INDEX (expense_date),
	INDEX (category),
	CONSTRAINT fk_expense_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// Update expenses category ENUM to include livestock, crop, and inventory
// Check if the column exists and modify it if needed
$check_enum = mysqli_query($conn, "SHOW COLUMNS FROM expenses WHERE Field = 'category'");
if ($check_enum && ($enum_row = mysqli_fetch_assoc($check_enum))) {
	$current_type = $enum_row['Type'];
	// Check if livestock, crop, and inventory are not in the ENUM
	if (strpos($current_type, 'livestock') === false || strpos($current_type, 'crop') === false || strpos($current_type, 'inventory') === false) {
		// Modify the ENUM to include all categories
		mysqli_query($conn, "ALTER TABLE expenses MODIFY category ENUM('labor','utilities','equipment','transport','maintenance','livestock','crop','inventory','other') NOT NULL DEFAULT 'other'");
	}
}

// Calendar/Reminders table
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS calendar_events (
	id INT AUTO_INCREMENT PRIMARY KEY,
	title VARCHAR(150) NOT NULL,
	description TEXT NULL,
	event_date DATE NOT NULL,
	event_time TIME NULL,
	event_type ENUM('planting','harvest','vaccination','feeding','maintenance','other') DEFAULT 'other',
	related_crop_id INT NULL,
	related_livestock_id INT NULL,
	reminder_days INT DEFAULT 0,
	is_completed TINYINT(1) DEFAULT 0,
	created_by INT NOT NULL,
	created_at DATETIME NOT NULL,
	INDEX (created_by),
	INDEX (event_date),
	INDEX (event_type),
	CONSTRAINT fk_calendar_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
	CONSTRAINT fk_calendar_crop FOREIGN KEY (related_crop_id) REFERENCES crops(id) ON DELETE SET NULL,
	CONSTRAINT fk_calendar_livestock FOREIGN KEY (related_livestock_id) REFERENCES livestock(id) ON DELETE SET NULL
) ENGINE=InnoDB");

// Add inventory_id, sale_id, expense_id to calendar_events
addColumnIfNotExists($conn, 'calendar_events', 'inventory_id', 'INT NULL');
addColumnIfNotExists($conn, 'calendar_events', 'sale_id', 'INT NULL');
addColumnIfNotExists($conn, 'calendar_events', 'expense_id', 'INT NULL');

// Add foreign keys for calendar connections
$fk_cal_inventory = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='calendar_events' AND COLUMN_NAME='inventory_id' AND CONSTRAINT_NAME='fk_calendar_inventory'");
if (!$fk_cal_inventory || mysqli_num_rows($fk_cal_inventory) === 0) {
	mysqli_query($conn, "ALTER TABLE calendar_events ADD INDEX idx_inventory_id (inventory_id)");
	mysqli_query($conn, "ALTER TABLE calendar_events ADD CONSTRAINT fk_calendar_inventory FOREIGN KEY (inventory_id) REFERENCES inventory(id) ON DELETE SET NULL");
}

$fk_cal_sale = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='calendar_events' AND COLUMN_NAME='sale_id' AND CONSTRAINT_NAME='fk_calendar_sale'");
if (!$fk_cal_sale || mysqli_num_rows($fk_cal_sale) === 0) {
	mysqli_query($conn, "ALTER TABLE calendar_events ADD INDEX idx_sale_id (sale_id)");
	mysqli_query($conn, "ALTER TABLE calendar_events ADD CONSTRAINT fk_calendar_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE SET NULL");
}

$fk_cal_expense = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='calendar_events' AND COLUMN_NAME='expense_id' AND CONSTRAINT_NAME='fk_calendar_expense'");
if (!$fk_cal_expense || mysqli_num_rows($fk_cal_expense) === 0) {
	mysqli_query($conn, "ALTER TABLE calendar_events ADD INDEX idx_expense_id (expense_id)");
	mysqli_query($conn, "ALTER TABLE calendar_events ADD CONSTRAINT fk_calendar_expense FOREIGN KEY (expense_id) REFERENCES expenses(id) ON DELETE SET NULL");
}

// Add sale_id to expenses table (optional - to link expenses to sales)
addColumnIfNotExists($conn, 'expenses', 'sale_id', 'INT NULL');
$fk_exp_sale = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='expenses' AND COLUMN_NAME='sale_id' AND CONSTRAINT_NAME='fk_expense_sale'");
if (!$fk_exp_sale || mysqli_num_rows($fk_exp_sale) === 0) {
	mysqli_query($conn, "ALTER TABLE expenses ADD INDEX idx_sale_id (sale_id)");
	mysqli_query($conn, "ALTER TABLE expenses ADD CONSTRAINT fk_expense_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE SET NULL");
}

// Add new columns to existing tables (with existence check)
function addColumnIfNotExists($conn, $table, $column, $definition) {
	$check = mysqli_query($conn, "SHOW COLUMNS FROM `$table` LIKE '$column'");
	if (!$check || mysqli_num_rows($check) === 0) {
		mysqli_query($conn, "ALTER TABLE `$table` ADD COLUMN `$column` $definition");
	}
}

// Ensure sales table has created_by column (for existing databases)
addColumnIfNotExists($conn, 'sales', 'created_by', 'INT NULL');
$fk_sales_user = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='sales' AND COLUMN_NAME='created_by' AND CONSTRAINT_NAME='fk_sales_user'");
if (!$fk_sales_user || mysqli_num_rows($fk_sales_user) === 0) {
	mysqli_query($conn, "ALTER TABLE sales ADD INDEX idx_created_by (created_by)");
	mysqli_query($conn, "ALTER TABLE sales ADD CONSTRAINT fk_sales_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL");
}

// Add crop_id, livestock_id, and inventory_id to expenses table
addColumnIfNotExists($conn, 'expenses', 'crop_id', 'INT NULL');
addColumnIfNotExists($conn, 'expenses', 'livestock_id', 'INT NULL');
addColumnIfNotExists($conn, 'expenses', 'inventory_id', 'INT NULL');

// Add foreign keys for expenses
$fk_exp_crop = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='expenses' AND COLUMN_NAME='crop_id' AND CONSTRAINT_NAME='fk_expense_crop'");
if (!$fk_exp_crop || mysqli_num_rows($fk_exp_crop) === 0) {
	mysqli_query($conn, "ALTER TABLE expenses ADD INDEX idx_crop_id (crop_id)");
	mysqli_query($conn, "ALTER TABLE expenses ADD CONSTRAINT fk_expense_crop FOREIGN KEY (crop_id) REFERENCES crops(id) ON DELETE SET NULL");
}

$fk_exp_livestock = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='expenses' AND COLUMN_NAME='livestock_id' AND CONSTRAINT_NAME='fk_expense_livestock'");
if (!$fk_exp_livestock || mysqli_num_rows($fk_exp_livestock) === 0) {
	mysqli_query($conn, "ALTER TABLE expenses ADD INDEX idx_livestock_id (livestock_id)");
	mysqli_query($conn, "ALTER TABLE expenses ADD CONSTRAINT fk_expense_livestock FOREIGN KEY (livestock_id) REFERENCES livestock(id) ON DELETE SET NULL");
}

// Add foreign key for inventory_id in expenses
$fk_exp_inventory = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='expenses' AND COLUMN_NAME='inventory_id' AND CONSTRAINT_NAME='fk_expense_inventory'");
if (!$fk_exp_inventory || mysqli_num_rows($fk_exp_inventory) === 0) {
	mysqli_query($conn, "ALTER TABLE expenses ADD INDEX idx_inventory_id (inventory_id)");
	mysqli_query($conn, "ALTER TABLE expenses ADD CONSTRAINT fk_expense_inventory FOREIGN KEY (inventory_id) REFERENCES inventory(id) ON DELETE SET NULL");
}

// Update expenses category ENUM to include 'inventory'
$result = mysqli_query($conn, "SHOW COLUMNS FROM expenses LIKE 'category'");
if ($result && mysqli_num_rows($result) > 0) {
	$row = mysqli_fetch_assoc($result);
	if (strpos($row['Type'], "'inventory'") === false) {
		mysqli_query($conn, "ALTER TABLE expenses MODIFY COLUMN category ENUM('labor','utilities','equipment','transport','maintenance','inventory','other') NOT NULL DEFAULT 'other'");
	}
}

// Sales table columns
addColumnIfNotExists($conn, 'sales', 'crop_id', 'INT NULL');
addColumnIfNotExists($conn, 'sales', 'livestock_id', 'INT NULL');
addColumnIfNotExists($conn, 'sales', 'inventory_id', 'INT NULL');
addColumnIfNotExists($conn, 'sales', 'payment_status', "ENUM('paid','pending','partial') DEFAULT 'paid'");
addColumnIfNotExists($conn, 'sales', 'total_cost', 'DECIMAL(12,2) DEFAULT 0');

// Crops table columns
addColumnIfNotExists($conn, 'crops', 'image_path', 'VARCHAR(255) NULL');
addColumnIfNotExists($conn, 'crops', 'total_cost', 'DECIMAL(12,2) DEFAULT 0');
addColumnIfNotExists($conn, 'crops', 'seed_inventory_id', 'INT NULL');
addColumnIfNotExists($conn, 'crops', 'seed_qty_used', 'DECIMAL(10,2) NULL DEFAULT NULL');
addColumnIfNotExists($conn, 'crops', 'fertilizer_inventory_id', 'INT NULL');
addColumnIfNotExists($conn, 'crops', 'fertilizer_qty_used', 'DECIMAL(10,2) NULL DEFAULT NULL');
addColumnIfNotExists($conn, 'crops', 'pesticide_inventory_id', 'INT NULL');
addColumnIfNotExists($conn, 'crops', 'pesticide_qty_used', 'DECIMAL(10,2) NULL DEFAULT NULL');
// Enhanced crop fields for realistic farm management
addColumnIfNotExists($conn, 'crops', 'crop_type', "VARCHAR(50) NULL");
addColumnIfNotExists($conn, 'crops', 'location', 'VARCHAR(150) NULL');
addColumnIfNotExists($conn, 'crops', 'seed_rate_kg_per_ha', 'DECIMAL(8,2) NULL');
addColumnIfNotExists($conn, 'crops', 'land_prep_date', 'DATE NULL');
addColumnIfNotExists($conn, 'crops', 'planting_method', "ENUM('direct_seeding','transplanting','broadcasting','dibbling','other') NULL");
addColumnIfNotExists($conn, 'crops', 'irrigation_type', "ENUM('rainfed','irrigated','drip','sprinkler','flood','other') NULL");
addColumnIfNotExists($conn, 'crops', 'expected_days_to_harvest', 'INT NULL');
addColumnIfNotExists($conn, 'crops', 'soil_type', "ENUM('clay','loam','sandy','clay_loam','sandy_loam','other') NULL");
addColumnIfNotExists($conn, 'crops', 'season', "ENUM('dry','wet','dry_and_wet','other') NULL");

// Livestock table columns
addColumnIfNotExists($conn, 'livestock', 'image_path', 'VARCHAR(255) NULL');
addColumnIfNotExists($conn, 'livestock', 'total_cost', 'DECIMAL(12,2) DEFAULT 0');
addColumnIfNotExists($conn, 'livestock', 'purchase_price', 'DECIMAL(12,2) DEFAULT 0');
addColumnIfNotExists($conn, 'livestock', 'feed_inventory_id', 'INT NULL');
addColumnIfNotExists($conn, 'livestock', 'feed_qty_used', 'DECIMAL(10,2) NULL DEFAULT NULL');
addColumnIfNotExists($conn, 'livestock', 'vaccine_inventory_id', 'INT NULL');
addColumnIfNotExists($conn, 'livestock', 'vaccine_qty_used', 'DECIMAL(10,2) NULL DEFAULT NULL');
addColumnIfNotExists($conn, 'livestock', 'gender', "ENUM('male','female','unknown') DEFAULT 'unknown'");
addColumnIfNotExists($conn, 'livestock', 'tag_id', 'VARCHAR(50) NULL');
addColumnIfNotExists($conn, 'livestock', 'location', 'VARCHAR(150) NULL');
addColumnIfNotExists($conn, 'livestock', 'source', "VARCHAR(50) NULL");
addColumnIfNotExists($conn, 'livestock', 'housing_type', "VARCHAR(50) NULL");
addColumnIfNotExists($conn, 'livestock', 'breeding_date', 'DATE NULL');
addColumnIfNotExists($conn, 'livestock', 'slaughter_date', 'DATE NULL');

// Add foreign keys and indexes
$fk1 = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='sales' AND COLUMN_NAME='crop_id' AND CONSTRAINT_NAME='fk_sales_crop'");
if (!$fk1 || mysqli_num_rows($fk1) === 0) {
	mysqli_query($conn, "ALTER TABLE sales ADD CONSTRAINT fk_sales_crop FOREIGN KEY (crop_id) REFERENCES crops(id) ON DELETE SET NULL");
}
$fk2 = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='sales' AND COLUMN_NAME='livestock_id' AND CONSTRAINT_NAME='fk_sales_livestock'");
if (!$fk2 || mysqli_num_rows($fk2) === 0) {
	mysqli_query($conn, "ALTER TABLE sales ADD CONSTRAINT fk_sales_livestock FOREIGN KEY (livestock_id) REFERENCES livestock(id) ON DELETE SET NULL");
}

// Add foreign key for inventory_id in sales
$fk_sales_inventory = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='sales' AND COLUMN_NAME='inventory_id' AND CONSTRAINT_NAME='fk_sales_inventory'");
if (!$fk_sales_inventory || mysqli_num_rows($fk_sales_inventory) === 0) {
	mysqli_query($conn, "ALTER TABLE sales ADD INDEX idx_inventory_id (inventory_id)");
	mysqli_query($conn, "ALTER TABLE sales ADD CONSTRAINT fk_sales_inventory FOREIGN KEY (inventory_id) REFERENCES inventory(id) ON DELETE SET NULL");
}

// Foreign keys for new crop/livestock inventory links
$fk_crop_seed = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='crops' AND COLUMN_NAME='seed_inventory_id' AND CONSTRAINT_NAME='fk_crops_seed_inventory'");
if (!$fk_crop_seed || mysqli_num_rows($fk_crop_seed) === 0) {
	mysqli_query($conn, "ALTER TABLE crops ADD INDEX idx_seed_inventory_id (seed_inventory_id)");
	mysqli_query($conn, "ALTER TABLE crops ADD CONSTRAINT fk_crops_seed_inventory FOREIGN KEY (seed_inventory_id) REFERENCES inventory(id) ON DELETE SET NULL");
}
$fk_crop_fert = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='crops' AND COLUMN_NAME='fertilizer_inventory_id' AND CONSTRAINT_NAME='fk_crops_fertilizer_inventory'");
if (!$fk_crop_fert || mysqli_num_rows($fk_crop_fert) === 0) {
	mysqli_query($conn, "ALTER TABLE crops ADD INDEX idx_fertilizer_inventory_id (fertilizer_inventory_id)");
	mysqli_query($conn, "ALTER TABLE crops ADD CONSTRAINT fk_crops_fertilizer_inventory FOREIGN KEY (fertilizer_inventory_id) REFERENCES inventory(id) ON DELETE SET NULL");
}
$fk_crop_pest = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='crops' AND COLUMN_NAME='pesticide_inventory_id' AND CONSTRAINT_NAME='fk_crops_pesticide_inventory'");
if (!$fk_crop_pest || mysqli_num_rows($fk_crop_pest) === 0) {
	mysqli_query($conn, "ALTER TABLE crops ADD INDEX idx_pesticide_inventory_id (pesticide_inventory_id)");
	mysqli_query($conn, "ALTER TABLE crops ADD CONSTRAINT fk_crops_pesticide_inventory FOREIGN KEY (pesticide_inventory_id) REFERENCES inventory(id) ON DELETE SET NULL");
}
$fk_livestock_feed = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='livestock' AND COLUMN_NAME='feed_inventory_id' AND CONSTRAINT_NAME='fk_livestock_feed_inventory'");
if (!$fk_livestock_feed || mysqli_num_rows($fk_livestock_feed) === 0) {
	mysqli_query($conn, "ALTER TABLE livestock ADD INDEX idx_feed_inventory_id (feed_inventory_id)");
	mysqli_query($conn, "ALTER TABLE livestock ADD CONSTRAINT fk_livestock_feed_inventory FOREIGN KEY (feed_inventory_id) REFERENCES inventory(id) ON DELETE SET NULL");
}
$fk_livestock_vaccine = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_NAME='livestock' AND COLUMN_NAME='vaccine_inventory_id' AND CONSTRAINT_NAME='fk_livestock_vaccine_inventory'");
if (!$fk_livestock_vaccine || mysqli_num_rows($fk_livestock_vaccine) === 0) {
	mysqli_query($conn, "ALTER TABLE livestock ADD INDEX idx_vaccine_inventory_id (vaccine_inventory_id)");
	mysqli_query($conn, "ALTER TABLE livestock ADD CONSTRAINT fk_livestock_vaccine_inventory FOREIGN KEY (vaccine_inventory_id) REFERENCES inventory(id) ON DELETE SET NULL");
}

// Update crops status ENUM to include 'planned' and 'sold' for future planting dates and sold crops
$check_planned = mysqli_query($conn, "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'crops' AND COLUMN_NAME = 'status'");
if ($check_planned && ($row = mysqli_fetch_assoc($check_planned))) {
	$column_type = $row['COLUMN_TYPE'];
	$needs_update = false;
	$new_enum = "ENUM('planned','planted','growing','harvested','sold','failed')";
	
	if (strpos($column_type, 'planned') === false || strpos($column_type, 'sold') === false) {
		$needs_update = true;
	}
	
	if ($needs_update) {
		// Add 'planned' and 'sold' to the ENUM
		mysqli_query($conn, "ALTER TABLE crops MODIFY COLUMN status $new_enum DEFAULT 'planned'");
	}
}

// Seed new admin account
$adminEmail = 'admin@farm.com';
$check = mysqli_query($conn, "SELECT id FROM users WHERE email='$adminEmail' LIMIT 1");
if ($check && mysqli_num_rows($check) === 0) {
	$hash = password_hash('Admin@2024', PASSWORD_DEFAULT);
	mysqli_query($conn, "INSERT INTO users (name, email, password_hash, role, created_at) VALUES ('Farm Administrator', '$adminEmail', '$hash', 'admin', NOW())");
}

// Suppliers table (for supplier management)
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS suppliers (
	id INT AUTO_INCREMENT PRIMARY KEY,
	supplier_name VARCHAR(255) NOT NULL,
	contact_person VARCHAR(255) NULL,
	email VARCHAR(255) NULL,
	phone VARCHAR(50) NULL,
	address TEXT NULL,
	category TEXT NULL,
	rating DECIMAL(3,2) DEFAULT 0.00,
	total_orders INT DEFAULT 0,
	total_spent DECIMAL(12,2) DEFAULT 0.00,
	last_order_date DATE NULL,
	notes TEXT NULL,
	is_active TINYINT(1) DEFAULT 1,
	created_by INT NOT NULL,
	created_at DATETIME NOT NULL,
	updated_at DATETIME NULL,
	INDEX (supplier_name),
	INDEX (category),
	INDEX (is_active),
	INDEX (created_by),
	CONSTRAINT fk_supplier_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// System Settings table
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS system_settings (
	id INT AUTO_INCREMENT PRIMARY KEY,
	setting_key VARCHAR(100) NOT NULL UNIQUE,
	setting_value TEXT NULL,
	setting_type VARCHAR(50) DEFAULT 'string',
	category VARCHAR(50) DEFAULT 'general',
	description TEXT NULL,
	updated_at DATETIME NULL,
	updated_by INT NULL,
	INDEX (setting_key),
	INDEX (category)
) ENGINE=InnoDB");

// Initialize default settings if not exists
$default_settings = [
	['maintenance_mode', '0', 'boolean', 'general', 'Enable/disable maintenance mode'],
	['auto_calendar', '1', 'boolean', 'general', 'Auto-generate calendar events'],
	['low_stock_alerts', '1', 'boolean', 'notifications', 'Enable low stock alerts'],
	['expiry_alerts', '1', 'boolean', 'notifications', 'Enable expiry alerts'],
	['calendar_reminders', '1', 'boolean', 'notifications', 'Enable calendar reminders'],
	['system_name', 'AgriTrack', 'string', 'general', 'System name'],
	['default_seed_rate', '50', 'number', 'farming', 'Default seed rate (kg/ha)'],
	['default_fertilizer_rate', '200', 'number', 'farming', 'Default fertilizer rate (kg/ha)'],
	['email_enabled', '0', 'boolean', 'email', 'Enable email notifications'],
	['smtp_host', '', 'string', 'email', 'SMTP host'],
	['smtp_port', '587', 'string', 'email', 'SMTP port'],
	['smtp_username', '', 'string', 'email', 'SMTP username'],
	['smtp_password', '', 'string', 'email', 'SMTP password'],
	['smtp_from_email', '', 'string', 'email', 'From email address'],
	['backup_enabled', '0', 'boolean', 'backup', 'Enable automatic backups'],
	['backup_frequency', 'daily', 'string', 'backup', 'Backup frequency']
];

foreach ($default_settings as $setting) {
	$key = mysqli_real_escape_string($conn, $setting[0]);
	$value = mysqli_real_escape_string($conn, $setting[1]);
	$type = mysqli_real_escape_string($conn, $setting[2]);
	$category = mysqli_real_escape_string($conn, $setting[3]);
	$desc = mysqli_real_escape_string($conn, $setting[4]);
	
	$check = mysqli_query($conn, "SELECT id FROM system_settings WHERE setting_key='$key' LIMIT 1");
	if (!$check || mysqli_num_rows($check) === 0) {
		mysqli_query($conn, "INSERT INTO system_settings (setting_key, setting_value, setting_type, category, description, updated_at) 
			VALUES ('$key', '$value', '$type', '$category', '$desc', NOW())");
	}
}

// Seed sample farmer (legacy demo account).
// Important: Do NOT auto-recreate this account once real users exist,
// so that admin can safely delete "Sample Farmer".
$farmerEmail = 'farmer@agritrack.local';
$check2 = mysqli_query($conn, "SELECT id FROM users WHERE email='$farmerEmail' LIMIT 1");

// Only create the sample farmer on a completely fresh install (no users yet)
$totalUsersRes = mysqli_query($conn, "SELECT COUNT(*) AS c FROM users");
$totalUsersRow = $totalUsersRes ? mysqli_fetch_assoc($totalUsersRes) : ['c' => 0];
$totalUsers = intval($totalUsersRow['c'] ?? 0);

if ($check2 && mysqli_num_rows($check2) === 0 && $totalUsers === 0) {
	$hash2 = password_hash('farmer123', PASSWORD_DEFAULT);
	mysqli_query($conn, "INSERT INTO users (name, email, password_hash, role, created_at) VALUES ('Sample Farmer', '$farmerEmail', '$hash2', 'user', NOW())");
}
?>



