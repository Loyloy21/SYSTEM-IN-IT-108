# Database Views Documentation

This directory contains database views for the AgriTrack system that provide convenient access to aggregated and joined data for reporting and analytics.

## Quick Start

1. **Using the Web Interface:**
   - Navigate to: `http://localhost/agritrack/create_views.php`
   - Click "Create All Views" button
   - Views will be created automatically

2. **Using phpMyAdmin:**
   - Open phpMyAdmin
   - Select the `agritrack_10kdata` database
   - Go to the SQL tab
   - Copy and paste the contents of `database_views.sql`
   - Click "Go" to execute

3. **Using MySQL Command Line:**
   ```bash
   mysql -u root -p agritrack_10kdata < database_views.sql
   ```

## Available Views

### 1. `v_farm_financial_summary`
**Purpose:** Financial overview showing sales vs expenses per user for the current year.

**Columns:**
- `user_id`, `user_name`, `user_email`
- `total_sales` - Total sales revenue
- `total_expenses` - Total expenses
- `net_profit` - Sales minus expenses
- `total_sales_count` - Number of sales transactions
- `total_expenses_count` - Number of expense transactions
- `current_year` - Year of the data

**Usage Example:**
```sql
SELECT * FROM v_farm_financial_summary WHERE user_id = 1;
```

---

### 2. `v_crop_summary`
**Purpose:** Comprehensive crop information with farmer details.

**Columns:**
- Crop details: `crop_id`, `crop_name`, `variety`, `planting_date`, `harvest_date`, `area_hectares`, `yield_kg`, `status`, `total_cost`, `location`, `crop_type`, `season`
- `days_growing` - Calculated days from planting to harvest/now
- User details: `user_id`, `farmer_name`, `farmer_email`

**Usage Example:**
```sql
SELECT * FROM v_crop_summary WHERE status = 'growing' ORDER BY planting_date DESC;
```

---

### 3. `v_livestock_summary`
**Purpose:** Comprehensive livestock information with farmer details.

**Columns:**
- Livestock details: `livestock_id`, `livestock_type`, `breed`, `quantity`, `birth_date`, `age_days`, `weight_kg`, `health_status`, `gender`, `tag_id`, `location`, `total_cost`, `purchase_price`
- `calculated_age_days` - Calculated age in days
- User details: `user_id`, `farmer_name`, `farmer_email`

**Usage Example:**
```sql
SELECT * FROM v_livestock_summary WHERE health_status = 'healthy' ORDER BY created_at DESC;
```

---

### 4. `v_inventory_status`
**Purpose:** Inventory items with low stock alerts and expiry warnings.

**Columns:**
- `inventory_id`, `item_name`, `category`, `quantity`, `reorder_level`, `unit`, `cost_per_unit`, `supplier_name`, `expiry_date`
- `stock_status` - 'Low Stock', 'Expiring Soon', or 'In Stock'
- `needs_reorder` - 1 if quantity <= reorder_level, 0 otherwise
- `is_expired` - 1 if expired, 0 otherwise
- `user_id`, `created_by_name`

**Usage Example:**
```sql
SELECT * FROM v_inventory_status WHERE needs_reorder = 1 OR is_expired = 1;
```

---

### 5. `v_sales_detail`
**Purpose:** Detailed sales information with related crop/livestock data.

**Columns:**
- Sales: `sale_id`, `product_name`, `date_sold`, `quantity`, `price_per_unit`, `total_cost`, `payment_status`, `buyer`, `notes`
- Related crop: `crop_id`, `crop_name`, `crop_variety`
- Related livestock: `livestock_id`, `livestock_type`, `livestock_breed`
- Seller: `user_id`, `seller_name`, `seller_email`

**Usage Example:**
```sql
SELECT * FROM v_sales_detail WHERE payment_status = 'pending' ORDER BY date_sold DESC;
```

---

### 6. `v_expense_detail`
**Purpose:** Detailed expense information with related crop/livestock/inventory data.

**Columns:**
- Expenses: `expense_id`, `expense_name`, `category`, `amount`, `expense_date`, `description`
- Related: `crop_id`, `crop_name`, `livestock_id`, `livestock_type`, `inventory_id`, `inventory_item`
- Creator: `user_id`, `created_by_name`, `created_by_email`

**Usage Example:**
```sql
SELECT * FROM v_expense_detail WHERE category = 'labor' ORDER BY expense_date DESC;
```

---

### 7. `v_monthly_sales_report`
**Purpose:** Monthly sales summary grouped by user and month.

**Columns:**
- `user_id`, `user_name`
- `sale_year`, `sale_month`, `year_month`
- `total_transactions` - Count of sales
- `total_quantity_sold` - Sum of quantities
- `total_revenue` - Sum of total_cost
- `avg_price_per_unit` - Average price
- `first_sale_date`, `last_sale_date`

**Usage Example:**
```sql
SELECT * FROM v_monthly_sales_report WHERE year_month = '2024-01' ORDER BY total_revenue DESC;
```

---

### 8. `v_monthly_expenses_report`
**Purpose:** Monthly expenses summary grouped by user, month, and category.

**Columns:**
- `user_id`, `user_name`
- `expense_year`, `expense_month`, `year_month`, `category`
- `total_transactions` - Count of expenses
- `total_amount` - Sum of amounts
- `avg_amount` - Average amount
- `first_expense_date`, `last_expense_date`

**Usage Example:**
```sql
SELECT * FROM v_monthly_expenses_report WHERE category = 'equipment' ORDER BY total_amount DESC;
```

---

### 9. `v_calendar_events_summary`
**Purpose:** Calendar events with status and related crop/livestock information.

**Columns:**
- Event: `event_id`, `title`, `description`, `event_date`, `event_time`, `event_type`, `reminder_days`, `is_completed`
- `event_status` - 'Past', 'Today', 'This Week', or 'Upcoming'
- `days_until_event` - Days until/from event
- Related: `crop_id`, `crop_name`, `livestock_id`, `livestock_type`
- Creator: `user_id`, `created_by_name`

**Usage Example:**
```sql
SELECT * FROM v_calendar_events_summary WHERE event_status = 'This Week' AND is_completed = 0;
```

---

### 10. `v_user_activity_summary`
**Purpose:** Summary of user activities across all modules.

**Columns:**
- User: `user_id`, `user_name`, `user_email`, `role`, `user_created_at`, `last_login`
- Counts: `total_crops`, `total_livestock`, `total_sales`, `total_expenses`, `total_calendar_events`
- `unread_notifications` - Count of unread notifications
- Financial: `total_sales_revenue`, `total_expenses_amount`

**Usage Example:**
```sql
SELECT * FROM v_user_activity_summary ORDER BY total_sales_revenue DESC;
```

---

### 11. `v_crop_performance`
**Purpose:** Crop performance metrics and calculations.

**Columns:**
- Crop: `crop_id`, `crop_name`, `variety`, `planting_date`, `harvest_date`, `area_hectares`, `yield_kg`, `status`, `total_cost`
- Metrics:
  - `yield_per_hectare` - Yield divided by area
  - `cost_per_hectare` - Cost divided by area
  - `cost_per_kg` - Cost divided by yield
  - `days_to_harvest` - Days from planting to harvest
- User: `user_id`, `farmer_name`

**Usage Example:**
```sql
SELECT * FROM v_crop_performance WHERE status = 'harvested' ORDER BY yield_per_hectare DESC;
```

---

### 12. `v_supplier_summary`
**Purpose:** Supplier information with order statistics.

**Columns:**
- Supplier: `supplier_id`, `supplier_name`, `contact_person`, `supplier_email`, `phone`, `category`, `rating`, `is_active`
- Statistics: `total_orders`, `total_spent`, `last_order_date`
- `days_since_last_order` - Days since last order
- Creator: `created_by_user_id`, `created_by_name`
- Timestamps: `created_at`, `updated_at`

**Usage Example:**
```sql
SELECT * FROM v_supplier_summary WHERE is_active = 1 ORDER BY total_spent DESC;
```

---

## Benefits of Using Views

1. **Simplified Queries:** Complex JOINs and calculations are pre-defined
2. **Consistency:** Same logic used across the application
3. **Performance:** Views can be optimized by the database
4. **Security:** Can restrict access to specific columns
5. **Maintainability:** Update view definition once, affects all queries

## Notes

- Views are read-only by default (cannot INSERT/UPDATE/DELETE directly)
- Views automatically reflect changes in underlying tables
- To modify a view, drop and recreate it, or use `CREATE OR REPLACE VIEW`
- Views can be used in PHP queries just like regular tables:
  ```php
  $result = mysqli_query($conn, "SELECT * FROM v_farm_financial_summary");
  ```

## Troubleshooting

If views fail to create:
1. Check that all base tables exist (users, crops, livestock, sales, expenses, etc.)
2. Verify database connection and permissions
3. Check MySQL error logs
4. Ensure MySQL version supports `CREATE OR REPLACE VIEW` (MySQL 5.0.2+)

## Maintenance

To update views:
1. Edit `database_views.sql`
2. Run `create_views.php` again (it will drop and recreate views)
3. Or manually drop and recreate specific views in phpMyAdmin

