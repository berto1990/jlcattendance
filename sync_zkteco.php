<?php
// sync_zkteco.php
require 'auth.php';
require_accounting(); 
// HINDI NA KAILANGAN ANG require 'db.php' DAHIL NANDIYAN NA SA auth.php

require __DIR__ . '/vendor/autoload.php';

use HafizAsifAli\ZkTeco\ZkDevice;

date_default_timezone_set('Asia/Manila');
$deviceIp = '192.168.1.201'; 

$_SESSION['sync_msg'] = "";
$_SESSION['sync_status'] = "err";

try {
    $device = ZkDevice::make($deviceIp);
    // Kunin ang logs mula sa nakaraang 7 araw
    $punches = $device->session(fn (ZkDevice $d) => $d->attendance()->since('-7 days'));

    $inserted = 0;
    $skipped = 0;

    foreach ($punches as $punch) {
        $empCode    = $punch->userId; 
        $deviceTime = $punch->timestamp->format('Y-m-d H:i:s');
        $direction  = strtolower($punch->direction->label()); 
        
        // Gagamitin natin ang totoong sinasabi ng device (in or out)
        $type = str_contains($direction, 'out') ? 'out' : 'in';

        $stmt = $pdo->prepare("SELECT id FROM employees WHERE device_user_id = ? AND is_active = 1");
        $stmt->execute([$empCode]);
        $emp = $stmt->fetch();

        if (!$emp) continue; 
        $empId = (int)$emp['id'];

        // Iwas-duplicate
        $check = $pdo->prepare("SELECT id FROM attendance WHERE employee_id = ? AND device_time = ?");
        $check->execute([$empId, $deviceTime]);
        if ($check->fetch()) {
            $skipped++;
            continue; 
        }

        $pdo->prepare("
            INSERT INTO attendance (employee_id, punch_type, mode, server_time, device_time, verify_mode, device_info)
            VALUES (?, ?, 'office', NOW(), ?, 'fingerprint', 'ZKTeco_LAN')
        ")->execute([$empId, $type, $deviceTime]);
        
        $inserted++;
    }

    $_SESSION['sync_msg'] = "✅ Sync successful! Na-insert: $inserted records. Ni-skip: $skipped.";
    $_SESSION['sync_status'] = "ok";

} catch (Exception $e) {
    $_SESSION['sync_msg'] = "❌ Sync error: " . $e->getMessage();
}

header("Location: timesheet.php");
exit;