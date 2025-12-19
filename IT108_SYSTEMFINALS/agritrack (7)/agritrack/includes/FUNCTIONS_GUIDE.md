# Functions Guide - Crop vs Livestock

## 📁 File Structure

```
includes/
├── functions.php          (General/Shared functions)
├── crop_functions.php     (CROP-specific functions)
└── livestock_functions.php (LIVESTOCK-specific functions)
```

## 🔄 How to Access

**Automatic Access** - All functions are automatically available when you include `functions.php`:

```php
require_once __DIR__ . '/includes/functions.php';
// OR
require_once __DIR__ . '/includes/db_connect.php'; // (includes functions.php)
```

Since `functions.php` automatically includes both `crop_functions.php` and `livestock_functions.php`, **all functions are available everywhere**.

---

## 🌾 CROP Functions (`crop_functions.php`)

### Calendar & Events
- `auto_generate_crop_events($conn, $crop_id = null)` - Auto-create calendar events for crops
- `sync_existing_crop_harvest_events($conn)` - Sync harvest events for existing crops

### Growth & Tracking
- `get_crop_growth_stage($planting_date, $harvest_date = null)` - Calculate crop growth stage
  ```php
  $stage = get_crop_growth_stage('2024-01-01', '2024-04-01');
  // Returns: ['stage' => 'vegetative', 'progress' => 50, 'days' => 45]
  ```

### Inventory Management
- `auto_deduct_inventory($conn, $crop_name, $fertilizer_used, $pesticide_used, $user_id, $crop_id = null)` - Auto-deduct seeds, fertilizer, pesticide
- `link_crop_inventory($conn, $crop_id, $user_id, $data = [])` - Link inventory items to crop
  ```php
  link_crop_inventory($conn, $crop_id, $user_id, [
      'seed_inventory_id' => 5,
      'seed_qty_used' => 10,
      'fertilizer_inventory_id' => 8,
      'fertilizer_qty_used' => 20,
      'pesticide_inventory_id' => 3,
      'pesticide_qty_used' => 5
  ]);
  ```

### Sales & Status
- `updateCropStatusFromSales($conn, $crop_id, $user_id = null)` - Update crop status based on sales

---

## 🐷 LIVESTOCK Functions (`livestock_functions.php`)

### Calendar & Events
- `auto_generate_livestock_events($conn, $livestock_id = null)` - Auto-create calendar events for livestock

### Weight & Growth
- `record_livestock_weight($conn, $livestock_id, $weight_kg, $user_id)` - Record weight and create next check reminder
- `get_livestock_growth_rate($conn, $livestock_id)` - Calculate growth rate
  ```php
  $growth = get_livestock_growth_rate($conn, $livestock_id);
  // Returns: ['current_weight' => 25.5, 'age_days' => 60, 'daily_gain_avg' => 0.425, 'weekly_gain_avg' => 2.975]
  ```
- `calculate_livestock_age($birth_date)` - Calculate age from birth date
  ```php
  $age_days = calculate_livestock_age('2024-01-01');
  // Returns: 90 (days)
  ```

### Market & Breeding
- `check_market_readiness($conn, $livestock_id)` - Check if ready for sale
  ```php
  $readiness = check_market_readiness($conn, $livestock_id);
  // Returns: ['ready' => true/false, 'weight' => 25.5, 'age_days' => 60, 'reasons' => []]
  ```
- `calculate_next_breeding_date($last_breeding_date, $livestock_type)` - Calculate next breeding date
  ```php
  $next_date = calculate_next_breeding_date('2024-01-01', 'Pig');
  // Returns: '2024-04-24' (114 days gestation)
  ```

### Feed & Inventory
- `auto_deduct_feed($conn, $feed_type, $livestock_quantity, $user_id, $livestock_id = null)` - Auto-deduct feed from inventory
- `link_livestock_inventory($conn, $livestock_id, $user_id, $data = [])` - Link feed inventory to livestock
  ```php
  link_livestock_inventory($conn, $livestock_id, $user_id, [
      'feed_inventory_id' => 10,
      'feed_qty_used' => 50
  ]);
  ```
- `estimate_feed_consumption($livestock_type, $quantity, $age_days = null)` - Estimate feed needs
  ```php
  $feed = estimate_feed_consumption('Chicken', 10);
  // Returns: ['daily' => 1.0, 'weekly' => 7.0, 'monthly' => 30.0]
  ```

---

## 📝 Usage Examples

### Example 1: Using Crop Functions
```php
require_once __DIR__ . '/includes/functions.php';

// Create crop and auto-generate events
$crop_id = 123;
auto_generate_crop_events($conn, $crop_id);

// Link inventory
link_crop_inventory($conn, $crop_id, $user_id, [
    'seed_inventory_id' => 5,
    'seed_qty_used' => 10
]);

// Check growth stage
$stage = get_crop_growth_stage('2024-01-01', '2024-04-01');
echo "Stage: " . $stage['stage'] . ", Progress: " . $stage['progress'] . "%";
```

### Example 2: Using Livestock Functions
```php
require_once __DIR__ . '/includes/functions.php';

// Record weight
record_livestock_weight($conn, $livestock_id, 25.5, $user_id);

// Check market readiness
$readiness = check_market_readiness($conn, $livestock_id);
if ($readiness['ready']) {
    echo "✅ Ready for sale!";
} else {
    echo "⚠️ Not ready: " . implode(', ', $readiness['reasons']);
}

// Estimate feed consumption
$feed = estimate_feed_consumption('Pig', 5);
echo "Daily feed needed: " . $feed['daily'] . " kg";
```

---

## ✅ Important Notes

1. **No Changes Needed** - Existing code continues to work because functions are auto-loaded
2. **Same Function Names** - Function names remain the same, just organized in separate files
3. **Easy to Find** - Crop functions in `crop_functions.php`, Livestock functions in `livestock_functions.php`
4. **No Conflicts** - Functions are clearly separated, no confusion between crop and livestock logic

---

## 🔍 Quick Reference

| Function Type | File Location | Example Functions |
|--------------|---------------|-------------------|
| **Crop** | `crop_functions.php` | `auto_generate_crop_events()`, `get_crop_growth_stage()`, `link_crop_inventory()` |
| **Livestock** | `livestock_functions.php` | `auto_generate_livestock_events()`, `record_livestock_weight()`, `check_market_readiness()` |
| **General** | `functions.php` | `log_audit()`, `create_notification()`, `link_inventory_usage()` |

