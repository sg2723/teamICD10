<?php
/**
 * Password Hash Generator
 * Run this script to generate a bcrypt password hash
 * 
 * Usage: php generate-password.php "YourPassword"
 */

if (php_sapi_name() !== 'cli') {
    echo "<pre>";
}

if ($argc > 1) {
    $password = $argv[1];
} else {
    // Default password for testing
    $password = 'Admin123!';
}

$hash = password_hash($password, PASSWORD_BCRYPT);

echo "Password: $password\n";
echo "Hash: $hash\n\n";

echo "SQL to update password:\n";
echo "UPDATE admin_users SET password_hash = '$hash' WHERE email = 'admin@synergyiq.com';\n";

if (php_sapi_name() !== 'cli') {
    echo "</pre>";
}

// Verify it works
if (password_verify($password, $hash)) {
    echo "\n✓ Hash verification successful!\n";
} else {
    echo "\n✗ Hash verification failed!\n";
}
