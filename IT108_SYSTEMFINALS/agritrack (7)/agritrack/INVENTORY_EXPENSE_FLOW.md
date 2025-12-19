# Inventory to Expenses Connection Flow

## Overview
Kung mag-add ka og inventory item with cost, automatic na ma-create ang expense record.

---

## FLOW DIAGRAM

```
┌─────────────────────────────────────────────────────────────┐
│  USER ACTION: Add Inventory Item                            │
│  - Fill form: Item Name, Category, Quantity, Unit           │
│  - Enter: Cost per Unit (e.g., 120.00)                     │
│  - Enter: Supplier Name (optional)                         │
│  - Enter: Purchase Date (optional)                          │
│  - Click: "Add New Item" button                             │
└───────────────────────┬─────────────────────────────────────┘
                        │
                        ▼
┌─────────────────────────────────────────────────────────────┐
│  FORM SUBMISSION                                            │
│  POST data sent to: inventory.php?action=create            │
│  - item_name: "Seeds corn"                                  │
│  - category: "Seed"                                         │
│  - quantity: 2.00                                           │
│  - unit: "kg"                                               │
│  - cost_per_unit: "120.00"  ← IMPORTANT!                   │
│  - supplier_name: "Loys supplier"                           │
│  - purchase_date: "2025-11-27"                              │
└───────────────────────┬─────────────────────────────────────┘
                        │
                        ▼
┌─────────────────────────────────────────────────────────────┐
│  PHP PROCESSING (inventory.php)                             │
│                                                              │
│  STEP 1: Read POST values                                   │
│  - $cost_per_unit = floatval($_POST['cost_per_unit'])       │
│    Result: 120.00                                           │
│                                                              │
│  STEP 2: Validate                                           │
│  - Check if quantity > 0 ✓                                  │
│  - Check if cost_per_unit > 0 ✓                             │
│                                                              │
│  STEP 3: Save to Inventory Table                            │
│  INSERT INTO inventory (...)                                │
│  - item_name: "Seeds corn"                                  │
│  - quantity: 2.00                                           │
│  - cost_per_unit: 120.00  ← SAVED HERE                      │
│  - supplier_name: "Loys supplier"                           │
│  - purchase_date: "2025-11-27"                              │
│                                                              │
│  Result: $inventory_id = 4 (new ID)                         │
└───────────────────────┬─────────────────────────────────────┘
                        │
                        ▼
┌─────────────────────────────────────────────────────────────┐
│  CHECK: Should create expense?                              │
│                                                              │
│  IF ($cost_per_unit !== null                                │
│      && $cost_per_unit > 0                                  │
│      && $quantity > 0) {                                    │
│                                                              │
│    ✓ CONDITION MET → Create Expense                         │
│                                                              │
│  } ELSE {                                                    │
│                                                              │
│    ✗ CONDITION NOT MET → Skip expense creation             │
│                                                              │
│  }                                                           │
└───────────────────────┬─────────────────────────────────────┘
                        │
                        ▼ (If condition met)
┌─────────────────────────────────────────────────────────────┐
│  CREATE EXPENSE RECORD                                      │
│                                                              │
│  Calculate:                                                  │
│  - total_cost = cost_per_unit × quantity                    │
│  - total_cost = 120.00 × 2.00 = 240.00                     │
│                                                              │
│  INSERT INTO expenses (...)                                  │
│  - expense_name: "Purchase: Seeds corn (2.00 kg)"           │
│  - category: "inventory"                                    │
│  - amount: 240.00                                           │
│  - expense_date: "2025-11-27"                               │
│  - description: "Inventory purchase from Loys supplier..."   │
│  - inventory_id: 4  ← CONNECTION POINT!                      │
│  - created_by: [user_id]                                    │
│                                                              │
│  Result: Expense created with inventory_id = 4             │
└───────────────────────┬─────────────────────────────────────┘
                        │
                        ▼
┌─────────────────────────────────────────────────────────────┐
│  SUCCESS!                                                    │
│                                                              │
│  ✓ Inventory item saved                                     │
│  ✓ Expense record created                                   │
│  ✓ Connected via inventory_id                               │
│                                                              │
│  Redirect to: inventory.php?success=1&expense=1            │
└─────────────────────────────────────────────────────────────┘
```

---

## STEP-BY-STEP CHECKLIST

### ✅ STEP 1: User Fills Form
- [ ] Item Name: Entered
- [ ] Category: Selected
- [ ] Quantity: Entered (e.g., 2.00)
- [ ] Unit: Selected (e.g., kg)
- [ ] **Cost per Unit: ENTERED (e.g., 120.00)** ← CRITICAL!
- [ ] Supplier Name: Entered (optional)
- [ ] Purchase Date: Selected (optional)

### ✅ STEP 2: Form Submission
- [ ] Click "Add New Item" button
- [ ] Form submits POST data to `inventory.php?action=create`
- [ ] All fields including `cost_per_unit` are sent

### ✅ STEP 3: PHP Processing
- [ ] `$_POST['cost_per_unit']` is received
- [ ] Value is converted to float: `floatval($_POST['cost_per_unit'])`
- [ ] Check: `$cost_per_unit > 0` → Should be TRUE
- [ ] Inventory INSERT executes successfully
- [ ] `$inventory_id` is retrieved

### ✅ STEP 4: Expense Creation Check
- [ ] Condition check: `if ($cost_per_unit !== null && $cost_per_unit > 0 && $quantity > 0)`
- [ ] If TRUE → Proceed to create expense
- [ ] If FALSE → Skip expense creation (this is the problem!)

### ✅ STEP 5: Expense Creation
- [ ] Calculate `$total_cost = $cost_per_unit × $quantity`
- [ ] Build expense SQL query
- [ ] Execute `INSERT INTO expenses` with `inventory_id`
- [ ] Check for errors

### ✅ STEP 6: Verification
- [ ] Check inventory table: Item should have `cost_per_unit` saved
- [ ] Check expenses table: Should have expense with `inventory_id` matching
- [ ] Check expenses page: Expense should be visible

---

## COMMON ISSUES & FIXES

### ❌ Issue 1: Cost per Unit Not Being Read
**Symptom:** Cost is entered but expense not created
**Check:**
```php
// In inventory.php, check if this is working:
$cost_per_unit_raw = isset($_POST['cost_per_unit']) ? $_POST['cost_per_unit'] : '';
error_log("Cost raw: " . $cost_per_unit_raw);
```

**Fix:** Make sure form field name is `name="cost_per_unit"`

### ❌ Issue 2: Condition Not Met
**Symptom:** Cost is > 0 but expense still not created
**Check:**
```php
// Check if condition is met:
if ($cost_per_unit !== null && $cost_per_unit > 0 && $quantity > 0) {
    // This should execute
}
```

**Fix:** Add debug logging to see actual values

### ❌ Issue 3: Expense Creation Fails Silently
**Symptom:** Condition met but no expense in database
**Check:**
```php
$expense_result = mysqli_query($conn, $expense_sql);
if (!$expense_result) {
    error_log("Expense Error: " . mysqli_error($conn));
}
```

**Fix:** Check error log for SQL errors

### ❌ Issue 4: inventory_id Not Linking
**Symptom:** Expense created but not linked to inventory
**Check:**
```sql
SELECT * FROM expenses WHERE inventory_id = [inventory_id];
```

**Fix:** Make sure `$inventory_id` is set correctly after INSERT

---

## TESTING PROCEDURE

### Test Case 1: Basic Inventory with Cost
1. Go to Inventory page
2. Fill form:
   - Item: "Test Item"
   - Category: "Seed"
   - Quantity: 10
   - Unit: "kg"
   - **Cost per Unit: 100** ← Enter this!
   - Supplier: "Test Supplier"
3. Click "Add New Item"
4. **Expected Results:**
   - ✅ Inventory item created
   - ✅ Cost/Unit shows: ₱100.00
   - ✅ Total Value shows: ₱1,000.00
   - ✅ Supplier shows: "Test Supplier"
   - ✅ Expense created in expenses table
   - ✅ Expense shows in Expenses page
   - ✅ Expense has `inventory_id` linking to inventory

### Test Case 2: Check Error Log
1. After adding inventory, check error log:
   - Location: `C:\xampp\php\logs\php_error_log`
   - Or: `C:\xampp\apache\logs\error.log`
2. Look for:
   - "=== INVENTORY CREATE DEBUG ==="
   - "Cost per unit processed: 100" (should show your value)
   - "EXPENSE CREATION CONDITION MET"
   - "Expense created successfully"

### Test Case 3: Verify Database
1. Open phpMyAdmin
2. Check `inventory` table:
   ```sql
   SELECT id, item_name, cost_per_unit, supplier_name 
   FROM inventory 
   ORDER BY id DESC LIMIT 1;
   ```
   - Should show your cost_per_unit value

3. Check `expenses` table:
   ```sql
   SELECT id, expense_name, amount, inventory_id, category 
   FROM expenses 
   WHERE category = 'inventory' 
   ORDER BY id DESC LIMIT 1;
   ```
   - Should show expense with `inventory_id` matching inventory ID

---

## DEBUGGING COMMANDS

### Check if cost is being received:
```php
error_log("POST cost_per_unit: " . ($_POST['cost_per_unit'] ?? 'NOT SET'));
```

### Check if condition is met:
```php
error_log("Condition check - Cost: " . ($cost_per_unit ?? 'NULL') . 
          ", > 0: " . ($cost_per_unit > 0 ? 'YES' : 'NO') . 
          ", Quantity: $quantity");
```

### Check expense SQL:
```php
error_log("Expense SQL: " . $expense_sql);
```

### Check expense result:
```php
if ($expense_result) {
    error_log("Expense ID: " . mysqli_insert_id($conn));
} else {
    error_log("Expense Error: " . mysqli_error($conn));
}
```

---

## QUICK FIX CHECKLIST

If expenses are NOT being created:

1. ✅ Check form field name: `name="cost_per_unit"`
2. ✅ Check if value is being entered (not empty)
3. ✅ Check PHP error log for debug messages
4. ✅ Check if `$cost_per_unit > 0` condition is met
5. ✅ Check if expense INSERT query executes
6. ✅ Check if expense INSERT has errors
7. ✅ Verify `inventory_id` is set correctly
8. ✅ Check expenses table in database directly

---

## EXPECTED DATABASE STATE

### After adding inventory with cost:

**inventory table:**
```
id | item_name   | cost_per_unit | supplier_name    | quantity
4  | Seeds corn  | 120.00        | Loys supplier    | 2.00
```

**expenses table:**
```
id | expense_name                    | amount | inventory_id | category
5  | Purchase: Seeds corn (2.00 kg)  | 240.00 | 4            | inventory
```

**Connection:** `expenses.inventory_id = inventory.id` (4)

---

## SUMMARY

**The flow should be:**
1. User enters cost in form → 
2. PHP reads cost from POST → 
3. Inventory saved with cost → 
4. If cost > 0, create expense → 
5. Expense linked via inventory_id → 
6. Both visible in respective pages

**If it's not working, check the error log to see where it's breaking!**

