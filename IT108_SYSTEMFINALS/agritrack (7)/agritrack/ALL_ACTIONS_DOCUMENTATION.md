# 📋 AgriTrack - Complete Actions Documentation

**Generated:** <?php echo date('Y-m-d H:i:s'); ?>  
**System:** AgriTrack Farm Management System

---

## 🎯 OVERVIEW

This document lists ALL action handlers/functions across all modules in the AgriTrack system.

---

## 📦 MODULE: INVENTORY (`inventory.php`)

### Actions Available:

1. **`action=delete`** (GET)
   - **Purpose:** Delete inventory item
   - **Method:** GET
   - **Parameters:** `id` (inventory item ID)
   - **Security:** Checks ownership (user can only delete own items, admin can delete any)
   - **Redirect:** `inventory.php?deleted=1`

2. **`action=delete_schedule`** (GET)
   - **Purpose:** Delete scheduled deduction
   - **Method:** GET
   - **Parameters:** `id` (schedule ID)
   - **Security:** User can only delete own schedules
   - **Redirect:** `inventory.php`

3. **`action=check_item`** (GET - AJAX)
   - **Purpose:** Check if item exists (AJAX endpoint)
   - **Method:** GET
   - **Parameters:** `item_name`
   - **Returns:** JSON response

4. **`action=create`** (POST)
   - **Purpose:** Create new inventory item
   - **Method:** POST
   - **Parameters:** `item_name`, `category`, `quantity`, `reorder_level`, `unit`, `expiry_date`, `cost_per_unit`, `supplier_name`, `purchase_date`
   - **Features:** Auto-creates expense if cost_per_unit provided
   - **Redirect:** `inventory.php?success=1` or `inventory.php?success=1&expense=1`

5. **`action=update`** (POST)
   - **Purpose:** Update existing inventory item
   - **Method:** POST
   - **Parameters:** `id`, `item_name`, `category`, `quantity`, `reorder_level`, `unit`, `expiry_date`, `cost_per_unit`, `supplier_name`, `purchase_date`
   - **Redirect:** `inventory.php?updated=1`

6. **`action=deduct`** (POST)
   - **Purpose:** Deduct/Use inventory item
   - **Method:** POST
   - **Parameters:** `id`, `deduct_quantity`, `usage_notes`
   - **Features:** Tracks usage, creates notification if low stock
   - **Redirect:** `inventory.php?deducted=1`

7. **`action=add_stock`** (POST)
   - **Purpose:** Add stock to existing inventory item
   - **Method:** POST
   - **Parameters:** `id`, `add_quantity`, `add_cost_per_unit`, `add_supplier_name`, `add_purchase_date`
   - **Features:** Auto-creates expense if cost provided, updates supplier info
   - **Redirect:** `inventory.php?stock_added=1` or `inventory.php?stock_added=1&expense=1`

8. **`action=create_schedule`** (POST)
   - **Purpose:** Create scheduled deduction
   - **Method:** POST
   - **Parameters:** `inventory_id`, `deduct_quantity`, `schedule_type`, `start_date`, `end_date`, `usage_notes`
   - **Redirect:** `inventory.php?schedule_created=1`

9. **`action=toggle_schedule`** (GET)
   - **Purpose:** Activate/Deactivate scheduled deduction
   - **Method:** GET
   - **Parameters:** `id` (schedule ID)
   - **Redirect:** `inventory.php`

---

## 🌾 MODULE: CROPS (`crops.php`)

### Actions Available:

1. **`action=delete`** (GET)
   - **Purpose:** Delete crop record
   - **Method:** GET
   - **Parameters:** `id` (crop ID)
   - **Security:** Checks ownership
   - **Redirect:** `crops.php?deleted=1`

2. **`action=create`** (POST)
   - **Purpose:** Create new crop record
   - **Method:** POST
   - **Parameters:** `crop_name`, `variety`, `crop_type`, `location`, `planting_date`, `harvest_date`, `harvest_time`, `land_prep_date`, `area_hectares`, `seed_rate_kg_per_ha`, `yield_kg`, `fertilizer_used`, `pesticide_used`, `planting_method`, `irrigation_type`, `soil_type`, `season`, `expected_days_to_harvest`, `status`, `notes`, `seed_inventory_id`, `seed_qty_used`, `fertilizer_inventory_id`, `fertilizer_qty_used`, `pesticide_inventory_id`, `pesticide_qty_used`
   - **Features:** Auto-generates calendar events, links inventory, auto-calculates seed quantity
   - **Redirect:** `crops.php` (with session success message)

3. **`action=update`** (POST)
   - **Purpose:** Update existing crop record
   - **Method:** POST
   - **Parameters:** `id`, `crop_name`, `variety`, `crop_type`, `location`, `planting_date`, `harvest_date`, `land_prep_date`, `area_hectares`, `seed_rate_kg_per_ha`, `yield_kg`, `fertilizer_used`, `pesticide_used`, `planting_method`, `irrigation_type`, `soil_type`, `season`, `expected_days_to_harvest`, `status`, `notes`
   - **Redirect:** `crops.php` (with session success message)

4. **`action=get_last_crop`** (GET - AJAX)
   - **Purpose:** Get last crop data for duplicate function
   - **Method:** GET
   - **Returns:** JSON response with last crop details

5. **`action=sync_harvest_events`** (GET)
   - **Purpose:** Sync harvest calendar events for all crops
   - **Method:** GET
   - **Features:** Creates/updates harvest events for crops with harvest dates
   - **Redirect:** `crops.php?synced=1&count=X`

---

## 🐷 MODULE: LIVESTOCK (`livestock.php`)

### Actions Available:

1. **`action=delete`** (GET)
   - **Purpose:** Delete livestock record
   - **Method:** GET
   - **Parameters:** `id` (livestock ID)
   - **Security:** Checks ownership
   - **Redirect:** `livestock.php?deleted=1`

2. **`action=create`** (POST)
   - **Purpose:** Create new livestock record
   - **Method:** POST
   - **Parameters:** `livestock_type`, `breed`, `quantity`, `birth_date`, `age_days`, `weight_kg`, `health_status`, `feed_type`, `vaccination_date`, `notes`, `feed_inventory_id`, `feed_qty_used`
   - **Features:** Auto-calculates age from birth_date, auto-generates calendar events, links inventory
   - **Redirect:** `livestock.php` (with session success message)

3. **`action=update`** (POST)
   - **Purpose:** Update existing livestock record
   - **Method:** POST
   - **Parameters:** `id`, `livestock_type`, `breed`, `quantity`, `birth_date`, `age_days`, `weight_kg`, `health_status`, `feed_type`, `vaccination_date`, `notes`
   - **Features:** Auto-calculates age from birth_date
   - **Redirect:** `livestock.php` (with session success message)

4. **`action=update_weight`** (POST)
   - **Purpose:** Quick update livestock weight
   - **Method:** POST
   - **Parameters:** `id`, `weight_kg`
   - **Features:** Records weight history, creates calendar event for next weight check
   - **Redirect:** `livestock.php` (with session success message)

---

## 💰 MODULE: SALES (`sales.php`)

### Actions Available:

1. **`action=delete`** (GET)
   - **Purpose:** Delete sale record
   - **Method:** GET
   - **Parameters:** `id` (sale ID)
   - **Security:** Checks ownership
   - **Redirect:** `sales.php?deleted=1`

2. **`action=create`** (POST)
   - **Purpose:** Create new sale record
   - **Method:** POST
   - **Parameters:** `product_name`, `date_sold`, `quantity`, `price_per_unit`, `buyer`, `notes`, `crop_id`, `livestock_id`, `inventory_id`, `payment_status`, `total_cost`
   - **Features:** Validates crop stock, deducts inventory, auto-updates crop status, creates calendar event for pending payments
   - **Redirect:** `sales.php?success=1`

3. **`action=update`** (POST)
   - **Purpose:** Update existing sale record
   - **Method:** POST
   - **Parameters:** `id`, `product_name`, `date_sold`, `quantity`, `price_per_unit`, `buyer`, `notes`, `crop_id`, `livestock_id`, `inventory_id`, `payment_status`, `total_cost`
   - **Features:** Validates crop stock, recalculates crop status
   - **Redirect:** `sales.php`

---

## 💸 MODULE: EXPENSES (`expenses.php`)

### Actions Available:

1. **`action=delete`** (GET)
   - **Purpose:** Delete expense record
   - **Method:** GET
   - **Parameters:** `id` (expense ID)
   - **Security:** Checks ownership
   - **Features:** Updates total_cost for linked crop/livestock
   - **Redirect:** `expenses.php?deleted=1`

2. **`action=create`** (POST)
   - **Purpose:** Create new expense record
   - **Method:** POST
   - **Parameters:** `expense_name`, `category`, `amount`, `expense_date`, `description`, `crop_id`, `livestock_id`
   - **Features:** Auto-updates crop/livestock total_cost
   - **Redirect:** `expenses.php`

3. **`action=update`** (POST)
   - **Purpose:** Update existing expense record
   - **Method:** POST
   - **Parameters:** `id`, `expense_name`, `category`, `amount`, `expense_date`, `description`, `crop_id`, `livestock_id`
   - **Features:** Updates total_cost for old and new crop/livestock
   - **Redirect:** `expenses.php`

---

## 🏢 MODULE: SUPPLIERS (`suppliers.php`)

### Actions Available:

1. **`action=delete`** (GET)
   - **Purpose:** Delete supplier
   - **Method:** GET
   - **Parameters:** `id` (supplier ID)
   - **Security:** Checks ownership (admin can delete any, user can only delete own)
   - **Redirect:** `suppliers.php?deleted=1`

2. **`action=create`** (POST)
   - **Purpose:** Create new supplier
   - **Method:** POST
   - **Parameters:** `supplier_name`, `contact_person`, `email`, `phone`, `address`, `category[]` (array), `notes`
   - **Features:** Supports multiple categories (checkboxes)
   - **Redirect:** `suppliers.php?success=1`

3. **`action=update`** (POST)
   - **Purpose:** Update existing supplier
   - **Method:** POST
   - **Parameters:** `id`, `supplier_name`, `contact_person`, `email`, `phone`, `address`, `category[]` (array), `notes`, `is_active`
   - **Features:** Supports multiple categories, updates performance stats
   - **Redirect:** `suppliers.php?updated=1`

---

## 📅 MODULE: CALENDAR (`calendar.php`)

### Actions Available:

1. **`action=delete`** (GET)
   - **Purpose:** Delete calendar event
   - **Method:** GET
   - **Parameters:** `id` (event ID), `month`, `view`
   - **Security:** Checks ownership
   - **Redirect:** `calendar.php?month=X&view=Y&deleted=1`

2. **`action=create`** (POST)
   - **Purpose:** Create new calendar event
   - **Method:** POST
   - **Parameters:** `title`, `description`, `event_date`, `event_time`, `event_type`, `related_crop_id`, `related_livestock_id`, `reminder_days`
   - **Redirect:** `calendar.php?month=X`

3. **`action=update`** (POST)
   - **Purpose:** Update existing calendar event
   - **Method:** POST
   - **Parameters:** `id`, `title`, `description`, `event_date`, `event_time`, `event_type`, `related_crop_id`, `related_livestock_id`, `reminder_days`, `is_completed`
   - **Security:** Checks ownership
   - **Redirect:** `calendar.php?month=X`

4. **`action=toggle_complete`** (GET)
   - **Purpose:** Toggle event completion status
   - **Method:** GET
   - **Parameters:** `id` (event ID)
   - **Security:** Checks ownership
   - **Redirect:** `calendar.php?month=X`

---

## 👥 MODULE: MANAGE USERS (`manage_users.php`)

### Actions Available:

1. **`action=delete`** (GET)
   - **Purpose:** Delete user (Admin only)
   - **Method:** GET
   - **Parameters:** `id` (user ID)
   - **Security:** Admin only
   - **Redirect:** `manage_users.php`

2. **`action=create`** (POST)
   - **Purpose:** Create new user (Admin only)
   - **Method:** POST
   - **Parameters:** `name`, `email`, `password`, `role`
   - **Security:** Admin only
   - **Redirect:** `manage_users.php`

3. **`action=update`** (POST)
   - **Purpose:** Update user (Admin only)
   - **Method:** POST
   - **Parameters:** `id`, `name`, `email`, `password` (optional), `role`
   - **Security:** Admin only
   - **Redirect:** `manage_users.php`

---

## 📊 MODULE: FARM RECORDS (`farm_records.php`)

### Actions Available:

1. **`action=delete`** (GET)
   - **Purpose:** Delete farm record
   - **Method:** GET
   - **Parameters:** `id` (record ID)
   - **Redirect:** `farm_records.php`

2. **`action=create`** (POST)
   - **Purpose:** Create new farm record
   - **Method:** POST
   - **Parameters:** `record_type`, `item_name`, `planting_date`, `livestock_type`, `age`, `condition_note`, `harvest_date`, `yield_kg`, `survival_rate`
   - **Redirect:** `farm_records.php`

3. **`action=update`** (POST)
   - **Purpose:** Update existing farm record
   - **Method:** POST
   - **Parameters:** `id`, `record_type`, `item_name`, `planting_date`, `livestock_type`, `age`, `condition_note`, `harvest_date`, `yield_kg`, `survival_rate`
   - **Redirect:** `farm_records.php`

---

## 🛠️ MODULE: FARM INPUTS (`farm_inputs.php`)

### Actions Available:

1. **`action=delete`** (GET)
   - **Purpose:** Delete farm input
   - **Method:** GET
   - **Parameters:** `id` (input ID)
   - **Redirect:** `farm_inputs.php`

2. **`action=create`** (POST)
   - **Purpose:** Create new farm input
   - **Method:** POST
   - **Parameters:** Various input fields
   - **Redirect:** `farm_inputs.php`

3. **`action=update`** (POST)
   - **Purpose:** Update existing farm input
   - **Method:** POST
   - **Parameters:** `id`, various input fields
   - **Redirect:** `farm_inputs.php`

---

## ⚙️ MODULE: SYSTEM SETTINGS (`system_settings.php`)

### Actions Available:

1. **`action=update_settings`** (POST)
   - **Purpose:** Update system settings (Admin only)
   - **Method:** POST
   - **Parameters:** Various settings fields
   - **Security:** Admin only
   - **Redirect:** `system_settings.php`

---

## 📤 MODULE: DATA MANAGEMENT (`data_management.php`)

### Actions Available:

1. **`action=export_excel`** (GET)
   - **Purpose:** Export data to Excel (Admin only)
   - **Method:** GET
   - **Parameters:** `table` (table name or 'all')
   - **Security:** Admin only
   - **Returns:** Excel file download

2. **`action=backup`** (GET)
   - **Purpose:** Backup database (Admin only)
   - **Method:** GET
   - **Security:** Admin only
   - **Returns:** SQL backup file download

---

## 📈 SUMMARY STATISTICS

- **Total Modules:** 11
- **Total Actions:** 35+
- **CRUD Operations:** Create, Read, Update, Delete (all modules)
- **Special Actions:** 
  - Inventory: Deduct, Add Stock, Schedule, Toggle Schedule
  - Crops: Sync Harvest Events, Get Last Crop
  - Livestock: Update Weight
  - Calendar: Toggle Complete
  - Data Management: Export Excel, Backup

---

## 🔒 SECURITY FEATURES

All delete actions include:
- ✅ Ownership checks (users can only delete own records)
- ✅ Admin override (admin can delete any record)
- ✅ Audit logging (all actions logged)
- ✅ Prepared statements (SQL injection protection)

---

## 📝 NOTES

- All actions that require redirects are placed BEFORE `include header.php` to avoid "headers already sent" errors
- All actions use `log_audit()` for tracking
- Most actions check ownership before allowing operations
- Admin users have full access to all operations

---

**Last Updated:** <?php echo date('Y-m-d H:i:s'); ?>

