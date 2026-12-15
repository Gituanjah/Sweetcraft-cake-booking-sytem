<?php
// 1. Define the password you want to use for testing
$password_to_test = "Chessmaster67";

// 2. Generate the secure hash (This is what should be stored in your 'users' table)
$hashed_password = password_hash($password_to_test, PASSWORD_DEFAULT);

echo "<h2>Braille Dine - Password Hashing Tester</h2>";
echo "<p><strong>Plain Text Password:</strong> " . $password_to_test . "</p>";
echo "<p><strong>Secure Hash to paste into phpMyAdmin:</strong><br><textarea rows='2' cols='70' readonly style='background:#222; color:#f9d342; padding:10px; font-weight:bold; border-radius:5px;'>" . $hashed_password . "</textarea></p>";

echo "<hr>";

// 3. Simulating how your login_process.php verifies it
echo "<h3>Simulating Login Verification:</h3>";

if (password_verify($password_to_test, $hashed_password)) {
    echo "<p style='color: green; font-weight: bold;'>✔ SUCCESS: The password matches the hash perfectly!</p>";
} else {
    echo "<p style='color: red; font-weight: bold;'>❌ FAILED: The password does not match the hash.</p>";
}
?>