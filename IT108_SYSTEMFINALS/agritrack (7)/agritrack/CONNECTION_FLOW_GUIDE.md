# 🔗 AgriTRACK Connection Flow Guide
**Step-by-Step Example: Crop & Livestock Connections**

---

## 📋 EXAMPLE 1: CROP CREATION & CONNECTIONS

### Step 1: Create Crop Record
**Form Fields:**
```
Crop Type: Rice
Crop Name: IR64 Rice
Variety: IR64
Location: North Field
Planting Date: 2024-01-15
Area: 2.0 hectares
Seed Rate: 20 kg/ha
Yield: 5000 kg
```

**Inventory Linking:**
```
Seed Inventory: IR64 Seeds (100 kg available)
→ Auto-calculated: 2.0 ha × 20 kg/ha = 40 kg used
→ Inventory deducted: 100 kg - 40 kg = 60 kg remaining

Fertilizer Inventory: Urea (50 bags available)
→ Auto-calculated based on area
→ Inventory deducted

Pesticide Inventory: Herbicide (10 liters available)
→ Auto-calculated based on area
→ Inventory deducted
```

### Step 2: Automatic Connections After Crop Creation

#### ✅ **INVENTORY Module** (Automatic Deduction)
- **Seed Inventory:** 40 kg deducted from "IR64 Seeds"
- **Fertilizer Inventory:** Deducted based on area
- **Pesticide Inventory:** Deducted based on area
- **Recorded in:** `inventory_usage` table
- **Status:** ✅ AUTOMATIC

#### ✅ **EXPENSES Module** (Manual Link)
- User can create expense and link to crop:
  ```
  Expense Name: Labor for Planting
  Amount: ₱5,000
  Link to Crop: IR64 Rice
  ```
- **Automatic Update:** Crop `total_cost` updated
- **Formula:** `total_cost = SUM(expenses.amount WHERE crop_id = X)`
- **Status:** ✅ AUTOMATIC (when expense is linked)

#### ✅ **CALENDAR Module** (Automatic Event Creation)
- **Planting Event:** Created automatically
  - Title: "Planting: IR64 Rice"
  - Date: 2024-01-15
  - Type: planting
  - Linked to: Crop ID
  
- **Harvest Event:** Created automatically (if harvest_date is set)
  - Title: "Harvest: IR64 Rice"
  - Date: (calculated from planting_date + expected_days)
  - Type: harvest
  - Linked to: Crop ID
- **Status:** ✅ AUTOMATIC

#### ✅ **SALES Module** (When Crop is Sold)
When user creates a sale:
```
Product Name: IR64 Rice
Link to Crop: IR64 Rice
Quantity: 1000 kg
Price per Unit: ₱25.00
```

**Automatic Calculations:**
1. **Cost Per Unit Calculation:**
   ```
   Total Cost = Seed Cost + Fertilizer Cost + Pesticide Cost + Expenses
   Cost Per Unit = Total Cost / Yield
   ```

2. **Sale Total Cost (Proportional):**
   ```
   Sale Total Cost = Cost Per Unit × Quantity Sold
   Example: ₱10.00/kg × 1000 kg = ₱10,000
   ```

3. **Stock Validation:**
   - Checks: Available stock = Yield - Sum of all sales
   - Prevents: Overselling (if 5000 kg yield, can't sell more than 5000 kg)

4. **Status Update:**
   - If all stock sold: Crop status → "sold"
   - If partial: Crop status → "harvested" (still has stock)

**Status:** ✅ AUTOMATIC

---

## 📋 EXAMPLE 2: LIVESTOCK CREATION & CONNECTIONS

### Step 1: Create Livestock Record
**Form Fields:**
```
Livestock Type: Chicken
Breed: Broiler
Quantity: 50 heads
Purchase Price: ₱15,000
Birth Date: 2024-01-10
Weight: 1.5 kg
Health Status: Healthy
```

**Quick Schedule Event:**
```
Event Type: Vaccination
Event Date: 2024-02-10
→ Automatically creates calendar event
```

**Feed Inventory Linking:**
```
Feed Inventory: Commercial Feed (200 kg available)
Feed Used: 50 kg
→ Inventory deducted: 200 kg - 50 kg = 150 kg remaining
```

### Step 2: Automatic Connections After Livestock Creation

#### ✅ **INVENTORY Module** (Automatic Deduction)
- **Feed Inventory:** 50 kg deducted from "Commercial Feed"
- **Recorded in:** `inventory_usage` table
- **Usage Type:** 'livestock'
- **Status:** ✅ AUTOMATIC

#### ✅ **EXPENSES Module** (Manual Link)
- User can create expense and link to livestock:
  ```
  Expense Name: Veterinary Checkup
  Amount: ₱2,000
  Link to Livestock: Chicken (Broiler)
  ```
- **Automatic Update:** Livestock `total_cost` updated
- **Formula:** `total_cost = purchase_price + SUM(expenses.amount WHERE livestock_id = X)`
- **Status:** ✅ AUTOMATIC (when expense is linked)

#### ✅ **CALENDAR Module** (Automatic Event Creation)
- **Vaccination Reminder:** Created automatically (3 days before)
  - Title: "Vaccination Reminder: Chicken"
  - Date: 2024-02-07 (3 days before vaccination_date)
  - Type: vaccination
  - Linked to: Livestock ID
  
- **Vaccination Event:** Created from Quick Schedule
  - Title: "Vaccination: Chicken"
  - Date: 2024-02-10
  - Type: vaccination
  - Linked to: Livestock ID

- **Feeding Schedule:** Created automatically (weekly)
  - Title: "Feeding Schedule: Chicken"
  - Date: (next week)
  - Type: feeding
  - Linked to: Livestock ID

- **Health Check:** Created automatically (30 days after creation)
  - Title: "Health Check: Chicken"
  - Date: 2024-02-09 (30 days after creation)
  - Type: health_check
  - Linked to: Livestock ID

- **Breeding Reminder:** Created if breeding_date is set (7 days before)
- **Slaughter/Sale Reminder:** Created if slaughter_date is set (14 days before)

**Status:** ✅ AUTOMATIC

#### ✅ **SALES Module** (When Livestock is Sold)
When user creates a sale:
```
Product Name: Broiler Chicken
Link to Livestock: Chicken (Broiler)
Quantity: 10 heads
Price per Unit: ₱200.00
```

**Automatic Calculations:**
1. **Cost Per Head Calculation:**
   ```
   Total Cost = Purchase Price + Feed Cost + Expenses
   Cost Per Head = Total Cost / Quantity
   Example: (₱15,000 + ₱5,000 + ₱2,000) / 50 = ₱440/head
   ```

2. **Sale Total Cost (Proportional):**
   ```
   Sale Total Cost = Cost Per Head × Quantity Sold
   Example: ₱440/head × 10 heads = ₱4,400
   ```

3. **Stock Validation:**
   - Checks: Available quantity = Livestock quantity - Sum of all sales
   - Prevents: Overselling (if 50 heads, can't sell more than 50)

4. **Quantity Update:**
   - Livestock quantity automatically reduced when sold
   - Example: 50 heads - 10 heads = 40 heads remaining

**Status:** ✅ AUTOMATIC

---

## 🔍 VERIFICATION CHECKLIST

### ✅ CROP CONNECTIONS VERIFICATION

#### 1. Inventory Deduction ✅
- [ ] Check `inventory` table: Seed quantity reduced
- [ ] Check `inventory_usage` table: Record created with:
  - `usage_type = 'crop'`
  - `related_crop_id = [crop_id]`
  - `quantity_used = [calculated amount]`

#### 2. Expense Linking ✅
- [ ] Create expense linked to crop
- [ ] Check `crops.total_cost` updated automatically
- [ ] Formula: `total_cost = SUM(expenses.amount WHERE crop_id = X)`

#### 3. Calendar Events ✅
- [ ] Check `calendar_events` table:
  - Planting event created
  - Harvest event created (if harvest_date set)
  - `related_crop_id` linked correctly

#### 4. Sales Cost Calculation ✅
- [ ] Create sale linked to crop
- [ ] Check `sales.total_cost` auto-filled:
  - Includes: Seed cost + Fertilizer cost + Pesticide cost + Expenses
  - Proportional to quantity sold
- [ ] Check crop stock validation (prevents overselling)

---

### ✅ LIVESTOCK CONNECTIONS VERIFICATION

#### 1. Inventory Deduction ✅
- [ ] Check `inventory` table: Feed quantity reduced
- [ ] Check `inventory_usage` table: Record created with:
  - `usage_type = 'livestock'`
  - `related_livestock_id = [livestock_id]`
  - `quantity_used = [feed_qty_used]`

#### 2. Expense Linking ✅
- [ ] Create expense linked to livestock
- [ ] Check `livestock.total_cost` updated automatically
- [ ] Formula: `total_cost = purchase_price + SUM(expenses.amount WHERE livestock_id = X)`

#### 3. Calendar Events ✅
- [ ] Check `calendar_events` table:
  - Vaccination reminder (3 days before)
  - Vaccination event (if Quick Schedule used)
  - Feeding schedule (weekly)
  - Health check (30 days after creation)
  - Breeding reminder (if breeding_date set)
  - Slaughter reminder (if slaughter_date set)
  - `related_livestock_id` linked correctly

#### 4. Sales Cost Calculation ✅
- [ ] Create sale linked to livestock
- [ ] Check `sales.total_cost` auto-filled:
  - Includes: Purchase price + Feed cost + Expenses
  - Proportional to quantity sold
- [ ] Check livestock quantity validation (prevents overselling)
- [ ] Check livestock quantity reduced after sale

---

## 📊 DATABASE TABLES TO CHECK

### After Creating Crop:
1. **`crops`** table:
   - `seed_inventory_id`, `seed_qty_used`
   - `fertilizer_inventory_id`, `fertilizer_qty_used`
   - `pesticide_inventory_id`, `pesticide_qty_used`
   - `total_cost` (updated when expenses linked)

2. **`inventory`** table:
   - Quantity reduced for seed, fertilizer, pesticide

3. **`inventory_usage`** table:
   - Records created for each inventory item used

4. **`calendar_events`** table:
   - Planting event
   - Harvest event (if harvest_date set)

5. **`expenses`** table:
   - Can link `crop_id` to expenses

6. **`sales`** table:
   - Can link `crop_id` to sales
   - `total_cost` auto-calculated

---

### After Creating Livestock:
1. **`livestock`** table:
   - `feed_inventory_id`, `feed_qty_used`
   - `purchase_price`
   - `total_cost` (updated when expenses linked)
   - `vaccination_date`, `breeding_date`, `slaughter_date`

2. **`inventory`** table:
   - Quantity reduced for feed

3. **`inventory_usage`** table:
   - Record created for feed used

4. **`calendar_events`** table:
   - Vaccination reminder
   - Vaccination event (if Quick Schedule used)
   - Feeding schedule
   - Health check
   - Breeding reminder (if breeding_date set)
   - Slaughter reminder (if slaughter_date set)

5. **`expenses`** table:
   - Can link `livestock_id` to expenses

6. **`sales`** table:
   - Can link `livestock_id` to sales
   - `total_cost` auto-calculated
   - Livestock quantity reduced after sale

---

## 🎯 KEY AUTOMATIC FEATURES

### ✅ Automatic Inventory Deduction
- **Crops:** Seeds, fertilizer, pesticide deducted when crop created
- **Livestock:** Feed deducted when livestock created
- **Sales:** Inventory/livestock quantity reduced when sale created

### ✅ Automatic Cost Calculation
- **Crops:** `total_cost = seed_cost + fertilizer_cost + pesticide_cost + expenses`
- **Livestock:** `total_cost = purchase_price + feed_cost + expenses`
- **Sales:** `total_cost = (crop/livestock cost_per_unit) × quantity_sold`

### ✅ Automatic Calendar Events
- **Crops:** Planting, harvest events
- **Livestock:** Vaccination, feeding, health check, breeding, slaughter reminders

### ✅ Automatic Stock Validation
- Prevents overselling crops (checks yield vs sold quantity)
- Prevents overselling livestock (checks quantity vs sold quantity)

### ✅ Automatic Status Updates
- Crop status: planned → growing → harvested → sold
- Livestock quantity: Reduced when sold

---

## ✅ SUMMARY

**All connections are working automatically:**
- ✅ Inventory deduction: AUTOMATIC
- ✅ Cost calculation: AUTOMATIC
- ✅ Calendar events: AUTOMATIC
- ✅ Stock validation: AUTOMATIC
- ✅ Status updates: AUTOMATIC

**Manual actions required:**
- Creating expenses (but linking is automatic)
- Creating sales (but cost calculation is automatic)

**The system is fully connected and automated!** 🎉

