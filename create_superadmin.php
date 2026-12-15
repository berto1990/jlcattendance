<?php
require 'db.php';

// Mga detalye ng Super Admin
$emp_code = 'SUPERADMIN';
$full_name = 'System Owner';
$password = 'Admin@12345'; // Pwede mong palitan ito
$role = 'super_admin';
$company = 'ALL COMPANIES';

// I-hash ang password
$password_hash = password_hash($password, PASSWORD_DEFAULT);

try {
    // Check kung existing na
    $stmt = $pdo->prepare("SELECT id FROM employees WHERE emp_code = ?");
    $stmt->execute([$emp_code]);
    
    if ($stmt->fetch()) {
        // Kung existing, i-update
        $update = $pdo->prepare("UPDATE employees SET password_hash = ?, role = ?, company = ?, is_active = 1 WHERE emp_code = ?");
        $update->execute([$password_hash, $role, $company, $emp_code]);
        echo "✅ Na-update ang Super Admin account!<br><br>";
    } else {
        // Kung wala pa, i-create
        $insert = $pdo->prepare("INSERT INTO employees (emp_code, full_name, company, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, 1)");
        $insert->execute([$emp_code, $full_name, $company, $password_hash, $role]);
        echo "✅ Matagumpay na na-create ang Super Admin account!<br><br>";
    }
    
    echo "<strong>Login Details:</strong><br>";
    echo "Employee Code: <b>$emp_code</b><br>";
    echo "Password: <b>$password</b><br><br>";
    echo "<em>*Pwede mo nang i-delete ang file na ito pagkatapos mag-login.</em>";

} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>