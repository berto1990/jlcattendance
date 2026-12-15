<?php
require 'db.php';

$emp_code = 'ADMIN001';
$full_name = 'System Admin';
$password = 'admin123'; // Palitan mo ito kung gusto mo ng mas secure
$role = 'admin';

// I-hash ang password
$hash = password_hash($password, PASSWORD_DEFAULT);

try {
    // Check kung existing na
    $stmt = $pdo->prepare("SELECT id FROM employees WHERE emp_code = ?");
    $stmt->execute([$emp_code]);
    
    if ($stmt->fetch()) {
        // Kung existing na, i-update ang password at role
        $stmt = $pdo->prepare("UPDATE employees SET full_name = ?, password_hash = ?, role = ?, is_active = 1 WHERE emp_code = ?");
        $stmt->execute([$full_name, $hash, $role, $emp_code]);
        echo "Admin account UPDATED successfully!<br>";
    } else {
        // Kung wala pa, i-insert
        $stmt = $pdo->prepare("INSERT INTO employees (emp_code, full_name, password_hash, role, is_active) VALUES (?, ?, ?, ?, 1)");
        $stmt->execute([$emp_code, $full_name, $hash, $role]);
        echo "Admin account CREATED successfully!<br>";
    }
    
    echo "<br><b>Login Details:</b><br>";
    echo "Employee Code: <b>$emp_code</b><br>";
    echo "Password: <b>$password</b><br>";
    echo "<br><a href='index.php'>Go to Login Page</a>";
    echo "<br><br><span style='color:red;'>IMPORTANT: Delete this file (create_admin.php) after use!</span>";

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>