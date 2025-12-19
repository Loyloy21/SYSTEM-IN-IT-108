# 🌾🐷 AgriTrack System Flow Guide

## 📋 Complete Workflow: CROP ug LIVESTOCK

---

## 🌾 CROP FLOW (Complete Process)

### **STEP 1: Prepare Inventory** 📦
**Location:** `inventory.php`

1. **Add Seeds** - I-add ang seeds sa inventory
   - Example: "Rice Seeds", "Corn Seeds", "Tomato Seeds"
   - Set quantity ug unit (kg, bags, etc.)

2. **Add Fertilizer** - I-add ang fertilizer
   - Example: "Urea", "NPK", "Compost"
   - Set quantity ug unit

3. **Add Pesticide** - I-add ang pesticide
   - Example: "Herbicide", "Insecticide"
   - Set quantity ug unit

**Result:** Inventory items ready para gamiton sa crops

---

### **STEP 2: Create Crop Record** 🌱
**Location:** `crops.php`

**Fill-up Form:**
- **Crop Name** (required) - e.g., "Rice", "Corn", "Tomato"
- **Variety** - e.g., "IR64", "Hybrid"
- **Location** - e.g., "Field 1", "Farm A"
- **Planting Date** (required)
- **Harvest Date** (optional)
- **Area (hectares)** - e.g., 1.5 hectares
- **Seed Rate** - e.g., 20 kg/ha
- **Yield (kg)** - I-fill after harvest

**Link Inventory (Optional pero Recommended):**
- **Select Seed** gikan sa dropdown → Auto-calculate quantity base sa area ug seed rate
- **Select Fertilizer** gikan sa dropdown → I-set ang quantity
- **Select Pesticide** gikan sa dropdown → I-set ang quantity

**What Happens Automatically:**
1. ✅ **Inventory Deduction** - Auto-deduct ang seeds, fertilizer, pesticide gikan sa inventory
2. ✅ **Calendar Events** - Auto-create:
   - Planting reminder (7 days before)
   - Harvest reminder (14 days before)
   - Harvest date event (actual date)
3. ✅ **Total Cost Calculation** - Auto-calculate: purchase price + linked expenses

**Result:** Crop record created, inventory deducted, calendar events created

---

### **STEP 3: Add Expenses (Optional)** 💰
**Location:** `expenses.php`

**Link Expense to Crop:**
- **Select Crop** gikan sa dropdown
- **Expense Type** - e.g., "Labor", "Irrigation", "Equipment"
- **Amount** - e.g., ₱5,000
- **Date** - When nagasto

**What Happens:**
- ✅ **Auto-update Crop Total Cost** - I-add ang expense sa crop total_cost
- ✅ **Track Expenses** - Makita sa crop details

**Result:** Expenses linked sa crop, total cost updated

---

### **STEP 4: Update Crop Status** 📊
**Location:** `crops.php` (Edit button)

**Update Fields:**
- **Status** - "planned" → "planted" → "growing" → "harvested" → "sold"
- **Yield (kg)** - I-fill after harvest
- **Harvest Date** - I-set kung wala pa na-set

**What Happens:**
- ✅ **Calendar Events Updated** - Auto-update harvest events
- ✅ **Inventory Tracking** - Continue tracking usage

**Result:** Crop status updated, ready for sale

---

### **STEP 5: Create Sale** 💵
**Location:** `sales.php`

**Fill-up Form:**
- **Product Name** - Auto-fill gikan sa crop name
- **Select Crop** gikan sa dropdown → Auto-fill:
  - Product name
  - Available quantity (yield - sold)
  - **Total Cost** (auto-calculated gikan sa):
    - Seed cost (from inventory)
    - Fertilizer cost (from inventory)
    - Pesticide cost (from inventory)
    - General expenses (from expenses table)
- **Quantity** - How much i-sell
- **Price per Unit** - e.g., ₱50/kg
- **Buyer** - Customer name
- **Date Sold**

**What Happens Automatically:**
1. ✅ **Stock Validation** - Check if naa pa available quantity
2. ✅ **Cost Calculation** - Auto-calculate total_cost base sa:
   - Inventory costs (seeds, fertilizer, pesticide)
   - General expenses linked sa crop
   - Proportional sa quantity sold
3. ✅ **Profit Calculation** - Auto-calculate:
   - Revenue = quantity × price_per_unit
   - Cost = total_cost (proportional)
   - Net Profit = Revenue - Cost
4. ✅ **Crop Status Update** - Auto-update to "sold" if fully sold
5. ✅ **Dashboard Update** - I-reflect sa dashboard statistics

**Result:** Sale recorded, profit calculated, crop status updated

---

## 🐷 LIVESTOCK FLOW (Complete Process)

### **STEP 1: Prepare Feed Inventory** 📦
**Location:** `inventory.php`

1. **Add Feed** - I-add ang feed sa inventory
   - Example: "Commercial Feed", "Corn Feed", "Rice Bran"
   - Set quantity ug unit (kg, bags, etc.)

**Result:** Feed ready para sa livestock

---

### **STEP 2: Create Livestock Record** 🐷
**Location:** `livestock.php`

**Fill-up Form:**
- **Livestock Type** (required) - e.g., "Chicken", "Pig", "Cow", "Goat"
- **Quantity** (required) - e.g., 10 heads
- **Purchase Price** (₱) - Initial purchase price
- **Breed** (optional) - e.g., "Broiler", "Native"
- **Birth Date** (optional) - Auto-calculate age
- **Weight (kg)** (optional) - Current weight
- **Health Status** - "healthy", "sick", "recovered", "deceased"

**Link Feed (Optional pero Recommended):**
- **Select Feed** gikan sa dropdown → I-set ang quantity used

**Quick Schedule Event (Optional):**
- **Event Type** - Vaccination, Breeding, Weight Check, etc.
- **Event Date** - When i-schedule

**What Happens Automatically:**
1. ✅ **Age Calculation** - Auto-calculate age gikan sa birth date
2. ✅ **Feed Deduction** - Auto-deduct feed gikan sa inventory (if linked)
3. ✅ **Calendar Events** - Auto-create:
   - Vaccination reminders (3 days before)
   - Feeding schedule (weekly)
   - Weight check reminders (30 days after weight update)
   - Quick scheduled events (if selected)
4. ✅ **Total Cost Calculation** - Auto-calculate: purchase_price + linked expenses

**Result:** Livestock record created, feed deducted, calendar events created

---

### **STEP 3: Add Expenses (Optional)** 💰
**Location:** `expenses.php`

**Link Expense to Livestock:**
- **Select Livestock** gikan sa dropdown
- **Expense Type** - e.g., "Vaccination", "Medicine", "Veterinary"
- **Amount** - e.g., ₱2,000
- **Date** - When nagasto

**What Happens:**
- ✅ **Auto-update Livestock Total Cost** - I-add ang expense sa livestock total_cost
- ✅ **Track Expenses** - Makita sa livestock details

**Result:** Expenses linked sa livestock, total cost updated

---

### **STEP 4: Update Livestock** 📊
**Location:** `livestock.php` (Edit button)

**Update Fields:**
- **Weight** - I-update kada check → Auto-create next weight check reminder
- **Health Status** - Update if nag-change
- **Breeding Date** - I-set kung nag-breed
- **Vaccination Date** - I-set kung na-vaccinate

**What Happens:**
- ✅ **Weight Tracking** - Auto-record weight history
- ✅ **Calendar Events** - Auto-create reminders based sa updates
- ✅ **Growth Rate** - Auto-calculate growth rate (if weight updated)

**Result:** Livestock updated, tracking continued

---

### **STEP 5: Check Market Readiness** ✅
**Location:** `livestock.php` (via functions)

**Automatic Check:**
- ✅ **Weight Check** - Compare sa market standards
- ✅ **Age Check** - Compare sa market standards
- ✅ **Readiness Indicator** - Show if ready for sale

**Market Standards:**
- **Chicken:** 1.5-2.5 kg, 35-60 days
- **Pig:** 60-100 kg, 150-240 days
- **Cow:** 300-500 kg, 365-730 days
- **Goat:** 20-40 kg, 180-365 days

**Result:** Makita kung ready na i-sell

---

### **STEP 6: Create Sale** 💵
**Location:** `sales.php`

**Fill-up Form:**
- **Product Name** - Auto-fill gikan sa livestock type
- **Select Livestock** gikan sa dropdown → Auto-fill:
  - Product name
  - Available quantity (livestock quantity - sold)
  - **Total Cost** (auto-calculated gikan sa):
    - Purchase price
    - Feed cost (from inventory)
    - General expenses (from expenses table)
- **Quantity** - How many heads i-sell
- **Price per Unit** - e.g., ₱200/kg or ₱2,000/head
- **Buyer** - Customer name
- **Date Sold**

**What Happens Automatically:**
1. ✅ **Stock Validation** - Check if naa pa available quantity
2. ✅ **Cost Calculation** - Auto-calculate total_cost base sa:
   - Purchase price
   - Feed costs (from inventory)
   - General expenses linked sa livestock
   - Proportional sa quantity sold
3. ✅ **Profit Calculation** - Auto-calculate:
   - Revenue = quantity × price_per_unit
   - Cost = total_cost (proportional)
   - Net Profit = Revenue - Cost
4. ✅ **Livestock Quantity Update** - Auto-deduct quantity gikan sa livestock
5. ✅ **Dashboard Update** - I-reflect sa dashboard statistics

**Result:** Sale recorded, profit calculated, livestock quantity updated

---

## 🔄 CONNECTIONS & AUTOMATIONS

### **CROP Connections:**
```
CROP
  ├── INVENTORY (Seeds, Fertilizer, Pesticide)
  │   └── Auto-deduct when crop created
  ├── EXPENSES (Labor, Irrigation, etc.)
  │   └── Auto-add to total_cost
  ├── SALES (Sell harvested crops)
  │   └── Auto-calculate cost & profit
  └── CALENDAR (Planting, Harvest reminders)
      └── Auto-create events
```

### **LIVESTOCK Connections:**
```
LIVESTOCK
  ├── INVENTORY (Feed)
  │   └── Auto-deduct when livestock created
  ├── EXPENSES (Vaccination, Medicine, etc.)
  │   └── Auto-add to total_cost
  ├── SALES (Sell livestock)
  │   └── Auto-calculate cost & profit
  └── CALENDAR (Vaccination, Feeding, Weight checks)
      └── Auto-create events
```

---

## 📊 DASHBOARD VIEW

**Location:** `dashboard.php`

**Shows:**
- ✅ **Total Revenue** - gikan sa sales
- ✅ **Total Costs** - gikan sa inventory purchases + expenses
- ✅ **Net Profit** - Revenue - Costs
- ✅ **Crop Statistics** - Total crops, harvested, sold
- ✅ **Livestock Statistics** - Total livestock, ready for sale
- ✅ **Recent Activities** - Latest crops, livestock, sales

---

## 🎯 QUICK REFERENCE

### **CROP Workflow:**
1. Inventory → Add Seeds, Fertilizer, Pesticide
2. Crops → Create crop, link inventory
3. Expenses → Add expenses (optional)
4. Crops → Update status & yield after harvest
5. Sales → Sell crop, auto-calculate profit

### **LIVESTOCK Workflow:**
1. Inventory → Add Feed
2. Livestock → Create livestock, link feed
3. Expenses → Add expenses (optional)
4. Livestock → Update weight, health status
5. Sales → Sell livestock, auto-calculate profit

---

## 💡 TIPS

1. **Always Link Inventory** - Para accurate cost tracking
2. **Set Harvest Date** - Para automatic calendar reminders
3. **Record Expenses** - Para complete cost calculation
4. **Update Regularly** - Para accurate tracking ug reminders
5. **Check Calendar** - Para dili malimtan important dates

---

## ✅ BENEFITS

- ✅ **Automatic Tracking** - No manual calculations
- ✅ **Cost Accuracy** - All costs automatically included
- ✅ **Profit Calculation** - Automatic profit/loss
- ✅ **Calendar Reminders** - Never miss important dates
- ✅ **Inventory Management** - Automatic deduction
- ✅ **Complete History** - All activities tracked

