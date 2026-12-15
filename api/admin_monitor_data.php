<?php
// api/admin_monitor_data.php
require __DIR__ . '/../auth.php';
if (($_SESSION['role'] ?? '') !== 'admin') json_out(['ok'=>false], 403);

$employees = $pdo->query("
    SELECT e.emp_code, e.full_name,
      (SELECT a.punch_type FROM attendance a
       WHERE a.employee_id = e.id AND DATE(a.server_time) = CURDATE()
       ORDER BY a.server_time DESC LIMIT 1) AS last_type,
      (SELECT a.server_time FROM attendance a
       WHERE a.employee_id = e.id AND DATE(a.server_time) = CURDATE()
       ORDER BY a.server_time DESC LIMIT 1) AS last_time,
      (SELECT a.mode FROM attendance a
       WHERE a.employee_id = e.id AND DATE(a.server_time) = CURDATE()
       ORDER BY a.server_time DESC LIMIT 1) AS last_mode,
      (SELECT a.server_time FROM attendance a
       WHERE a.employee_id = e.id AND DATE(a.server_time) = CURDATE()
         AND a.punch_type = 'in' ORDER BY a.server_time ASC LIMIT 1) AS first_in,
      (SELECT a.server_time FROM attendance a
       WHERE a.employee_id = e.id AND DATE(a.server_time) = CURDATE()
         AND a.punch_type = 'out' ORDER BY a.server_time DESC LIMIT 1) AS last_out
    FROM employees e WHERE e.is_active = 1 ORDER BY e.emp_code
")->fetchAll();

$recent = $pdo->query("
    SELECT a.punch_type, a.mode, a.server_time, a.latitude, a.longitude,
           a.verify_mode, e.emp_code, e.full_name
    FROM attendance a JOIN employees e ON e.id = a.employee_id
    WHERE DATE(a.server_time) = CURDATE()
    ORDER BY a.server_time DESC LIMIT 20
")->fetchAll();

json_out([
    'ok' => true,
    'now' => date('Y-m-d H:i:s'),
    'employees' => $employees,
    'recent' => $recent,
]);