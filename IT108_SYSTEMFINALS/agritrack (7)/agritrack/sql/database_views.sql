-- AgriTrack Database Views
-- Useful views for reporting and analytics
-- Run this file after the main database schema is created

USE `agritrack_10kdata`;

-- View 1: Farm Financial Summary View
-- Combines sales and expenses to show financial overview
CREATE OR REPLACE VIEW `v_farm_financial_summary` AS
SELECT 
    u.id AS user_id,
    u.name AS user_name,
    u.email AS user_email,
    COALESCE(SUM(s.total_cost), 0) AS total_sales,
    COALESCE(SUM(e.amount), 0) AS total_expenses,
    (COALESCE(SUM(s.total_cost), 0) - COALESCE(SUM(e.amount), 0)) AS net_profit,
    COUNT(DISTINCT s.id) AS total_sales_count,
    COUNT(DISTINCT e.id) AS total_expenses_count,
    YEAR(CURDATE()) AS current_year
FROM users u
LEFT JOIN sales s ON u.id = s.created_by AND YEAR(s.date_sold) = YEAR(CURDATE())
LEFT JOIN expenses e ON u.id = e.created_by AND YEAR(e.expense_date) = YEAR(CURDATE())
WHERE u.role = 'user'
GROUP BY u.id, u.name, u.email;

-- View 2: Crop Summary View
-- Comprehensive crop information with user details
CREATE OR REPLACE VIEW `v_crop_summary` AS
SELECT 
    c.id AS crop_id,
    c.crop_name,
    c.variety,
    c.planting_date,
    c.harvest_date,
    c.area_hectares,
    c.yield_kg,
    c.status,
    c.total_cost,
    c.location,
    c.crop_type,
    c.season,
    DATEDIFF(COALESCE(c.harvest_date, CURDATE()), c.planting_date) AS days_growing,
    u.id AS user_id,
    u.name AS farmer_name,
    u.email AS farmer_email,
    c.created_at,
    c.updated_at
FROM crops c
INNER JOIN users u ON c.created_by = u.id
ORDER BY c.planting_date DESC;

-- View 3: Livestock Summary View
-- Comprehensive livestock information with user details
CREATE OR REPLACE VIEW `v_livestock_summary` AS
SELECT 
    l.id AS livestock_id,
    l.livestock_type,
    l.breed,
    l.quantity,
    l.birth_date,
    l.age_days,
    l.weight_kg,
    l.health_status,
    l.gender,
    l.tag_id,
    l.location,
    l.total_cost,
    l.purchase_price,
    DATEDIFF(CURDATE(), COALESCE(l.birth_date, l.created_at)) AS calculated_age_days,
    u.id AS user_id,
    u.name AS farmer_name,
    u.email AS farmer_email,
    l.created_at,
    l.updated_at
FROM livestock l
INNER JOIN users u ON l.created_by = u.id
ORDER BY l.created_at DESC;

-- View 4: Inventory Status View
-- Shows inventory items with low stock alerts
CREATE OR REPLACE VIEW `v_inventory_status` AS
SELECT 
    i.id AS inventory_id,
    i.item_name,
    i.category,
    i.quantity,
    i.reorder_level,
    i.unit,
    i.cost_per_unit,
    i.supplier_name,
    i.expiry_date,
    CASE 
        WHEN i.quantity <= i.reorder_level THEN 'Low Stock'
        WHEN i.expiry_date IS NOT NULL AND i.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'Expiring Soon'
        ELSE 'In Stock'
    END AS stock_status,
    CASE 
        WHEN i.quantity <= i.reorder_level THEN 1
        ELSE 0
    END AS needs_reorder,
    CASE 
        WHEN i.expiry_date IS NOT NULL AND i.expiry_date <= CURDATE() THEN 1
        ELSE 0
    END AS is_expired,
    u.id AS user_id,
    u.name AS created_by_name,
    i.updated_at
FROM inventory i
LEFT JOIN users u ON i.created_by = u.id
ORDER BY 
    CASE 
        WHEN i.quantity <= i.reorder_level THEN 1
        WHEN i.expiry_date IS NOT NULL AND i.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 2
        ELSE 3
    END,
    i.item_name;

-- View 5: Sales Detail View
-- Detailed sales information with related crop/livestock data
CREATE OR REPLACE VIEW `v_sales_detail` AS
SELECT 
    s.id AS sale_id,
    s.product_name,
    s.date_sold,
    s.quantity,
    s.price_per_unit,
    s.total_cost,
    s.payment_status,
    s.buyer,
    s.notes,
    c.id AS crop_id,
    c.crop_name,
    c.variety AS crop_variety,
    l.id AS livestock_id,
    l.livestock_type,
    l.breed AS livestock_breed,
    u.id AS user_id,
    u.name AS seller_name,
    u.email AS seller_email,
    s.created_at
FROM sales s
LEFT JOIN crops c ON s.crop_id = c.id
LEFT JOIN livestock l ON s.livestock_id = l.id
LEFT JOIN users u ON s.created_by = u.id
ORDER BY s.date_sold DESC;

-- View 6: Expense Detail View
-- Detailed expense information with related data
CREATE OR REPLACE VIEW `v_expense_detail` AS
SELECT 
    e.id AS expense_id,
    e.expense_name,
    e.category,
    e.amount,
    e.expense_date,
    e.description,
    c.id AS crop_id,
    c.crop_name,
    l.id AS livestock_id,
    l.livestock_type,
    i.id AS inventory_id,
    i.item_name AS inventory_item,
    u.id AS user_id,
    u.name AS created_by_name,
    u.email AS created_by_email,
    e.created_at
FROM expenses e
LEFT JOIN crops c ON e.crop_id = c.id
LEFT JOIN livestock l ON e.livestock_id = l.id
LEFT JOIN inventory i ON e.inventory_id = i.id
INNER JOIN users u ON e.created_by = u.id
ORDER BY e.expense_date DESC;

-- View 7: Monthly Sales Report View
-- Monthly sales summary by user
CREATE OR REPLACE VIEW `v_monthly_sales_report` AS
SELECT 
    u.id AS user_id,
    u.name AS user_name,
    YEAR(s.date_sold) AS sale_year,
    MONTH(s.date_sold) AS sale_month,
    DATE_FORMAT(s.date_sold, '%Y-%m') AS year_month,
    COUNT(s.id) AS total_transactions,
    SUM(s.quantity) AS total_quantity_sold,
    SUM(s.total_cost) AS total_revenue,
    AVG(s.price_per_unit) AS avg_price_per_unit,
    MIN(s.date_sold) AS first_sale_date,
    MAX(s.date_sold) AS last_sale_date
FROM users u
INNER JOIN sales s ON u.id = s.created_by
GROUP BY u.id, u.name, YEAR(s.date_sold), MONTH(s.date_sold)
ORDER BY sale_year DESC, sale_month DESC, u.name;

-- View 8: Monthly Expenses Report View
-- Monthly expenses summary by user
CREATE OR REPLACE VIEW `v_monthly_expenses_report` AS
SELECT 
    u.id AS user_id,
    u.name AS user_name,
    YEAR(e.expense_date) AS expense_year,
    MONTH(e.expense_date) AS expense_month,
    DATE_FORMAT(e.expense_date, '%Y-%m') AS year_month,
    e.category,
    COUNT(e.id) AS total_transactions,
    SUM(e.amount) AS total_amount,
    AVG(e.amount) AS avg_amount,
    MIN(e.expense_date) AS first_expense_date,
    MAX(e.expense_date) AS last_expense_date
FROM users u
INNER JOIN expenses e ON u.id = e.created_by
GROUP BY u.id, u.name, YEAR(e.expense_date), MONTH(e.expense_date), e.category
ORDER BY expense_year DESC, expense_month DESC, e.category, u.name;

-- View 9: Calendar Events Summary View
-- Upcoming and past calendar events with related information
CREATE OR REPLACE VIEW `v_calendar_events_summary` AS
SELECT 
    ce.id AS event_id,
    ce.title,
    ce.description,
    ce.event_date,
    ce.event_time,
    ce.event_type,
    ce.reminder_days,
    ce.is_completed,
    CASE 
        WHEN ce.event_date < CURDATE() THEN 'Past'
        WHEN ce.event_date = CURDATE() THEN 'Today'
        WHEN ce.event_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 'This Week'
        ELSE 'Upcoming'
    END AS event_status,
    DATEDIFF(ce.event_date, CURDATE()) AS days_until_event,
    c.id AS crop_id,
    c.crop_name,
    l.id AS livestock_id,
    l.livestock_type,
    u.id AS user_id,
    u.name AS created_by_name,
    ce.created_at
FROM calendar_events ce
LEFT JOIN crops c ON ce.related_crop_id = c.id
LEFT JOIN livestock l ON ce.related_livestock_id = l.id
INNER JOIN users u ON ce.created_by = u.id
ORDER BY ce.event_date ASC, ce.event_time ASC;

-- View 10: User Activity Summary View
-- Summary of user activities across all modules
CREATE OR REPLACE VIEW `v_user_activity_summary` AS
SELECT 
    u.id AS user_id,
    u.name AS user_name,
    u.email AS user_email,
    u.role,
    u.created_at AS user_created_at,
    u.last_login,
    (SELECT COUNT(*) FROM crops WHERE created_by = u.id) AS total_crops,
    (SELECT COUNT(*) FROM livestock WHERE created_by = u.id) AS total_livestock,
    (SELECT COUNT(*) FROM sales WHERE created_by = u.id) AS total_sales,
    (SELECT COUNT(*) FROM expenses WHERE created_by = u.id) AS total_expenses,
    (SELECT COUNT(*) FROM calendar_events WHERE created_by = u.id) AS total_calendar_events,
    (SELECT COUNT(*) FROM notifications WHERE user_id = u.id AND is_read = 0) AS unread_notifications,
    (SELECT SUM(total_cost) FROM sales WHERE created_by = u.id) AS total_sales_revenue,
    (SELECT SUM(amount) FROM expenses WHERE created_by = u.id) AS total_expenses_amount
FROM users u
ORDER BY u.name;

-- View 11: Crop Performance View
-- Crop performance metrics and calculations
CREATE OR REPLACE VIEW `v_crop_performance` AS
SELECT 
    c.id AS crop_id,
    c.crop_name,
    c.variety,
    c.planting_date,
    c.harvest_date,
    c.area_hectares,
    c.yield_kg,
    c.status,
    c.total_cost,
    CASE 
        WHEN c.area_hectares > 0 AND c.yield_kg > 0 THEN c.yield_kg / c.area_hectares
        ELSE NULL
    END AS yield_per_hectare,
    CASE 
        WHEN c.area_hectares > 0 AND c.total_cost > 0 THEN c.total_cost / c.area_hectares
        ELSE NULL
    END AS cost_per_hectare,
    CASE 
        WHEN c.total_cost > 0 AND c.yield_kg > 0 THEN c.total_cost / c.yield_kg
        ELSE NULL
    END AS cost_per_kg,
    DATEDIFF(COALESCE(c.harvest_date, CURDATE()), c.planting_date) AS days_to_harvest,
    u.id AS user_id,
    u.name AS farmer_name
FROM crops c
INNER JOIN users u ON c.created_by = u.id
WHERE c.status IN ('harvested', 'growing', 'planted')
ORDER BY c.planting_date DESC;

-- View 12: Supplier Summary View
-- Supplier information with order statistics
CREATE OR REPLACE VIEW `v_supplier_summary` AS
SELECT 
    s.id AS supplier_id,
    s.supplier_name,
    s.contact_person,
    s.email AS supplier_email,
    s.phone,
    s.category,
    s.rating,
    s.total_orders,
    s.total_spent,
    s.last_order_date,
    s.is_active,
    u.id AS created_by_user_id,
    u.name AS created_by_name,
    s.created_at,
    s.updated_at,
    DATEDIFF(CURDATE(), COALESCE(s.last_order_date, s.created_at)) AS days_since_last_order
FROM suppliers s
LEFT JOIN users u ON s.created_by = u.id
ORDER BY s.supplier_name;

