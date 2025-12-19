# AgriTrack Database Setup

## 📋 How to Import SQL File

### Option 0: Using Setup Script (Easiest) ⭐

1. Make sure XAMPP MySQL is running
2. Open your browser and go to: `http://localhost/agritrack/setup_database.php`
3. Follow the step-by-step wizard:
   - Step 1: Test database connection
   - Step 2: Create database
   - Step 3: Import SQL schema
   - Step 4: Verify setup
4. Done! You can now login to AgriTrack

### Option 1: Using phpMyAdmin (Recommended)

1. Open phpMyAdmin: `http://localhost/phpmyadmin`
2. Click on **"New"** or **"Databases"** tab
3. Create database named: `agritrack_10kdata`
4. Select the `agritrack_10kdata` database
5. Click on **"Import"** tab
6. Click **"Choose File"** and select `agritrack_db.sql`
7. Click **"Go"** button
8. Wait for import to complete

### Option 2: Using MySQL Command Line

```bash
mysql -u root -p < agritrack_db.sql
```

Or if no password:
```bash
mysql -u root < agritrack_db.sql
```

### Option 3: Copy-Paste SQL (phpMyAdmin)

1. Open phpMyAdmin
2. Click on **"SQL"** tab
3. Open `agritrack_db.sql` file in text editor
4. Copy all contents
5. Paste into SQL textarea
6. Click **"Go"**

## 🔐 Default Login Credentials

After importing, you can login with:

**Admin Account:**
- Email: `admin@agritrack.local`
- Password: `admin123`

**Farmer Account:**
- Email: `farmer@agritrack.local`
- Password: `farmer123`

## ⚠️ Important Notes

1. **Auto-Creation**: The system can auto-create the database and tables on first run (via `db_connect.php`), but manual import gives you more control.

2. **Password Hashes**: The SQL file contains pre-hashed passwords. If you want to change passwords, use the Profile page in the system or update directly in database using:
   ```sql
   UPDATE users SET password_hash = PASSWORD('newpassword') WHERE email = 'admin@agritrack.local';
   ```
   Or use PHP:
   ```php
   $hash = password_hash('newpassword', PASSWORD_DEFAULT);
   ```

3. **Database Name**: Make sure the database name in `includes/db_connect.php` matches: `agritrack_10kdata`

4. **Character Set**: Database uses `utf8mb4` to support special characters and emojis.

## 📊 Database Structure

The SQL file creates:
- ✅ `users` - User accounts (admin/farmer)
- ✅ `crops` - Crop records
- ✅ `livestock` - Livestock records
- ✅ `farm_inputs` - Farm resources (fertilizers, feeds, etc.)
- ✅ `farm_records` - Legacy farm records table
- ✅ `inventory` - Inventory items
- ✅ `sales` - Sales transactions
- ✅ `notifications` - System notifications
- ✅ `audit_trail` - Activity logs
- ✅ `cloud_sync_log` - Cloud sync tracking

## 🔄 If Database Already Exists

If you already have the database, the SQL uses `CREATE TABLE IF NOT EXISTS` so it won't overwrite existing data. However, if you want a fresh start:

1. Drop existing database in phpMyAdmin
2. Re-import the SQL file

Or manually:
```sql
DROP DATABASE IF EXISTS agritrack_10kdata;
CREATE DATABASE agritrack_10kdata;
USE agritrack_10kdata;
-- Then import the SQL file
```

