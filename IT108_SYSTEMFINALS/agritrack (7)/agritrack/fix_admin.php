<?php
// Script to fix admin account
session_start();
require_once __DIR__ . '/includes/db_connect.php';

// Check if admin account exists
$adminEmail = 'admin@farm.com';
$check = mysqli_query($conn, "SELECT id, name, email, role FROM users WHERE email='$adminEmail' LIMIT 1");

if ($check && mysqli_num_rows($check) > 0) {
	$admin = mysqli_fetch_assoc($check);
	echo "Admin account found:<br>";
	echo "ID: " . $admin['id'] . "<br>";
	echo "Name: " . $admin['name'] . "<br>";
	echo "Email: " . $admin['email'] . "<br>";
	echo "Role: " . $admin['role'] . "<br><br>";
	
	// Update role to admin if not already
	if ($admin['role'] !== 'admin') {
		mysqli_query($conn, "UPDATE users SET role='admin' WHERE id=" . $admin['id']);
		echo "✅ Updated role to 'admin'<br>";
	} else {
		echo "✅ Role is already 'admin'<br>";
	}
	
	// Update password
	$hash = password_hash('Admin@2024', PASSWORD_DEFAULT);
	mysqli_query($conn, "UPDATE users SET password_hash='$hash' WHERE id=" . $admin['id']);
	echo "✅ Password reset to 'Admin@2024'<br><br>";
} else {
	// Create admin account
	$hash = password_hash('Admin@2024', PASSWORD_DEFAULT);
	mysqli_query($conn, "INSERT INTO users (name, email, password_hash, role, created_at) VALUES ('Farm Administrator', '$adminEmail', '$hash', 'admin', NOW())");
	echo "✅ Created new admin account<br>";
}

// List all admin accounts
echo "<br><strong>All Admin Accounts:</strong><br>";
$admins = mysqli_query($conn, "SELECT id, name, email, role FROM users WHERE role='admin' ORDER BY id");
while($a = mysqli_fetch_assoc($admins)) {
	echo "ID: " . $a['id'] . " | " . $a['name'] . " | " . $a['email'] . " | " . $a['role'] . "<br>";
}

// List all users
echo "<br><strong>All Users:</strong><br>";
$users = mysqli_query($conn, "SELECT id, name, email, role FROM users ORDER BY id");
while($u = mysqli_fetch_assoc($users)) {
	echo "ID: " . $u['id'] . " | " . $u['name'] . " | " . $u['email'] . " | " . $u['role'] . "<br>";
}

echo "<br><a href='index.php'>Go to Login</a>";
?>

