<?php
require 'db.php';

$stmt = $pdo->query("SELECT id, emp_code, device_user_id, full_name, role FROM employees ORDER BY id ASC");
$employees = $stmt->fetchAll();

echo "Total Employees: " . count($employees) . "\n";
echo str_repeat("-", 70) . "\n";
echo sprintf("%-5s | %-10s | %-15s | %-20s | %-10s\n", "ID", "Emp Code", "Device User ID", "Full Name", "Role");
echo str_repeat("-", 70) . "\n";

foreach ($employees as $e) {
    $devId = $e['device_user_id'] === null ? 'NULL' : $e['device_user_id'];
    echo sprintf("%-5s | %-10s | %-15s | %-20s | %-10s\n", 
        $e['id'], 
        $e['emp_code'], 
        $devId, 
        substr($e['full_name'], 0, 20), 
        $e['role']
    );
}