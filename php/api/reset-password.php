<?php
/**
 * Password Reset Utility
 * Run this once to reset admin password to 'admin123'
 * DELETE THIS FILE AFTER USE!
 */

require_once __DIR__ . '/../includes/config.php';

header('Content-Type: text/plain');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo "Usage: POST to this endpoint with new password\n";
    echo "Example: curl -X POST https://yourserver/php/api/reset-password.php -d 'password=yournewpassword'\n";
    exit;
}

$newPassword = $_POST['password'] ?? 'admin123';

try {
    $pdo = getDB();
    
    $hash = password_hash($newPassword, PASSWORD_BCRYPT);
    
    // Check if admin user exists
    $checkStmt = $pdo->query("SELECT id, email FROM admin_users WHERE email = 'admin@synergyiq.com'");
    $admin = $checkStmt->fetch();
    
    if ($admin) {
        // Update existing
        $stmt = $pdo->prepare("UPDATE admin_users SET password_hash = ? WHERE email = 'admin@synergyiq.com'");
        $stmt->execute([$hash]);
        echo "SUCCESS: Password updated for admin@synergyiq.com\n";
        echo "New password: $newPassword\n";
    } else {
        // Insert new
        $stmt = $pdo->prepare("INSERT INTO admin_users (email, password_hash, created_at) VALUES ('admin@synergyiq.com', ?, NOW())");
        $stmt->execute([$hash]);
        echo "SUCCESS: Admin user created\n";
        echo "Email: admin@synergyiq.com\n";
        echo "Password: $newPassword\n";
    }
    
    echo "\n>>> DELETE THIS FILE FOR SECURITY <<<\n";
    
} catch (PDOException $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
