# 🔗 AgriTrack System - Connection Analysis

## 📊 CURRENT CONNECTIONS STATUS

### ✅ CROPS Module
**Connected to:**
- ✅ **INVENTORY** - via `seed_inventory_id`, `fertilizer_inventory_id`, `pesticide_inventory_id`
- ✅ **SALES** - via `crop_id` in sales table
- ✅ **EXPENSES** - via `crop_id` in expenses table
- ✅ **CALENDAR** - via `related_crop_id` in calendar_events

**Status:** ✅ COMPLETE

---

### ✅ LIVESTOCK Module
**Connected to:**
- ✅ **INVENTORY** - via `feed_inventory_id`
- ✅ **SALES** - via `livestock_id` in sales table
- ✅ **EXPENSES** - via `livestock_id` in expenses table
- ✅ **CALENDAR** - via `related_livestock_id` in calendar_events

**Status:** ✅ COMPLETE

---

### ⚠️ INVENTORY Module
**Connected to:**
- ✅ **CROPS** - via `seed_inventory_id`, `fertilizer_inventory_id`, `pesticide_inventory_id` in crops table
- ✅ **LIVESTOCK** - via `feed_inventory_id` in livestock table
- ✅ **EXPENSES** - via `inventory_id` in expenses table
- ❌ **SALES** - NOT CONNECTED (uses unreliable LIKE matching)
- ❌ **CALENDAR** - NOT CONNECTED

**Missing:**
1. ❌ `inventory_id` column sa sales table
2. ❌ Inventory dropdown sa sales form
3. ❌ Direct inventory deduction from sales
4. ❌ `inventory_id` sa calendar_events (for inventory-related reminders)

**Status:** ⚠️ INCOMPLETE

---

### ❌ SALES Module
**Connected to:**
- ✅ **CROPS** - via `crop_id` in sales table
- ✅ **LIVESTOCK** - via `livestock_id` in sales table
- ❌ **INVENTORY** - NOT CONNECTED (uses LIKE matching - unreliable)
- ❌ **EXPENSES** - NOT CONNECTED (no auto-expense creation from sales)
- ❌ **CALENDAR** - NOT CONNECTED

**Missing:**
1. ❌ `inventory_id` column sa sales table
2. ❌ Inventory dropdown sa sales form
3. ❌ Direct inventory deduction
4. ❌ Auto-create expense when sale is made (for cost tracking)
5. ❌ `sale_id` sa calendar_events (for sale reminders)

**Status:** ❌ INCOMPLETE

---

### ⚠️ EXPENSES Module
**Connected to:**
- ✅ **CROPS** - via `crop_id` in expenses table
- ✅ **LIVESTOCK** - via `livestock_id` in expenses table
- ✅ **INVENTORY** - via `inventory_id` in expenses table
- ❌ **SALES** - NOT CONNECTED (no `sale_id` column)
- ❌ **CALENDAR** - NOT CONNECTED

**Missing:**
1. ❌ `sale_id` column (to link expenses to specific sales)
2. ❌ `expense_id` sa calendar_events (for expense reminders/payments)

**Status:** ⚠️ INCOMPLETE

---

### ⚠️ CALENDAR Module
**Connected to:**
- ✅ **CROPS** - via `related_crop_id` in calendar_events
- ✅ **LIVESTOCK** - via `related_livestock_id` in calendar_events
- ❌ **INVENTORY** - NOT CONNECTED
- ❌ **SALES** - NOT CONNECTED
- ❌ **EXPENSES** - NOT CONNECTED

**Missing:**
1. ❌ `inventory_id` (for inventory reorder reminders)
2. ❌ `sale_id` (for sale date reminders)
3. ❌ `expense_id` (for expense payment reminders)

**Status:** ⚠️ INCOMPLETE

---

## 🔴 CRITICAL MISSING CONNECTIONS

### 1. SALES ↔ INVENTORY ❌
**Problem:**
- Sales uses `LIKE` matching para sa inventory (unreliable)
- No direct `inventory_id` foreign key
- Cannot track which inventory items were sold

**Solution:**
- Add `inventory_id` column sa sales table
- Add inventory dropdown sa sales form
- Auto-deduct from specific inventory item

---

### 2. SALES ↔ EXPENSES ❌
**Problem:**
- No way to link expenses to sales
- No auto-expense creation from sales (for cost tracking)

**Solution:**
- Add `sale_id` column sa expenses table (optional - to link expenses to sales)
- OR: Auto-create expense when sale is made (if cost is known)

---

### 3. CALENDAR ↔ INVENTORY ❌
**Problem:**
- Cannot create calendar reminders for inventory reorders
- Cannot track inventory expiry dates in calendar

**Solution:**
- Add `inventory_id` column sa calendar_events table
- Auto-create calendar events for inventory expiry dates
- Auto-create reminders for low stock items

---

### 4. CALENDAR ↔ SALES ❌
**Problem:**
- Cannot create calendar reminders for sale dates
- Cannot track payment due dates

**Solution:**
- Add `sale_id` column sa calendar_events table
- Auto-create calendar events for payment due dates (if payment_status = 'pending')

---

### 5. CALENDAR ↔ EXPENSES ❌
**Problem:**
- Cannot create calendar reminders for expense payments
- Cannot track recurring expenses

**Solution:**
- Add `expense_id` column sa calendar_events table
- Auto-create calendar events for recurring expenses

---

## 📋 IMPLEMENTATION PLAN

### Phase 1: SALES-INVENTORY Connection (HIGHEST PRIORITY)
1. Add `inventory_id` column sa sales table
2. Add inventory dropdown sa sales form
3. Update sales logic to deduct from inventory
4. Show inventory items in sales table

**Files to Modify:**
- `agritrack/includes/db_connect.php` - Add column
- `agritrack/sales.php` - Add dropdown, update logic

---

### Phase 2: CALENDAR Connections
1. Add `inventory_id`, `sale_id`, `expense_id` sa calendar_events
2. Auto-create calendar events for:
   - Inventory expiry dates
   - Low stock reminders
   - Sale payment due dates
   - Recurring expenses

**Files to Modify:**
- `agritrack/includes/db_connect.php` - Add columns
- `agritrack/calendar.php` - Add dropdowns, auto-create logic
- `agritrack/includes/functions.php` - Add auto-create functions

---

### Phase 3: SALES-EXPENSES Connection
1. Add `sale_id` column sa expenses table (optional)
2. Auto-create expense from sales (if cost is known)
3. Link expenses to sales for better tracking

**Files to Modify:**
- `agritrack/includes/db_connect.php` - Add column
- `agritrack/sales.php` - Auto-create expense logic
- `agritrack/expenses.php` - Show linked sales

---

## 🎯 SUMMARY

### ✅ Complete Connections:
- CROPS ↔ INVENTORY ✅
- CROPS ↔ SALES ✅
- CROPS ↔ EXPENSES ✅
- CROPS ↔ CALENDAR ✅
- LIVESTOCK ↔ INVENTORY ✅
- LIVESTOCK ↔ SALES ✅
- LIVESTOCK ↔ EXPENSES ✅
- LIVESTOCK ↔ CALENDAR ✅
- INVENTORY ↔ EXPENSES ✅

### ❌ Missing Connections:
- SALES ↔ INVENTORY ❌ (CRITICAL)
- SALES ↔ EXPENSES ❌
- SALES ↔ CALENDAR ❌
- INVENTORY ↔ CALENDAR ❌
- EXPENSES ↔ CALENDAR ❌

**Total Missing:** 5 connections
**Critical:** 1 (SALES-INVENTORY)

---

**Last Updated:** 2024

