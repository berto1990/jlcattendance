<?php
// api/device_punch.php — ZKTeco ADMS Push endpoint
require __DIR__ . '/../db.php';

header('Content-Type: text/plain; charset=utf-8');

// ------------------------------------------------------------------
// 1. Optional shared secret (via ?secret=...)
// ------------------------------------------------------------------
$SECRET   = setting($pdo, 'device_secret', '');
$provided = $_GET['secret'] ?? '';
if ($SECRET !== '' && !hash_equals($SECRET, $provided)) {
    http_response_code(401);
    echo 'Unauthorized';
    exit;
}

// ------------------------------------------------------------------
// 2. Read raw body (ZKTeco sends plain text, tab-separated)
// ------------------------------------------------------------------
$raw = file_get_contents('php://input');
if ($raw === '' || $raw === false) {
    // Walang laman — device sometimes does a handshake first.
    echo 'OK';
    exit;
}

$lines    = preg_split('/\r\n|\r|\n/', trim($raw));
$inserted = 0;
$skipped  = 0;
$errors   = [];

foreach ($lines as $line) {
    $line = trim($line);
    if ($line === '') continue;

    $cols = explode("\t", $line);

    // Kailangan ng at least: PIN + timestamp
    if (count($cols) < 2) {
        $skipped++;
        $errors[] = "Invalid line: $line";
        continue;
    }

    $empCode    = trim($cols[0]);                             // User PIN
    $deviceTime = trim($cols[1]);                             // YYYY-MM-DD HH:MM:SS
    $status     = isset($cols[2]) ? trim($cols[2]) : null;    // 0=in, 1=out

    // --- Validate empCode ---
    if ($empCode === '') {
        $skipped++;
        continue;
    }

    // --- Validate timestamp ---
    // ZKTeco typically sends "2026-11-10 09:00:00"
    $ts = strtotime($deviceTime);
    if ($ts === false) {
        $skipped++;
        $errors[] = "Invalid timestamp: $deviceTime";
        continue;
    }
    // Normalize to a consistent DB format
    $deviceTime = date('Y-m-d H:i:s', $ts);

    // --- Lookup employee ---
    $stmt = $pdo->prepare("
        SELECT id, role FROM employees
        WHERE (emp_code = ? OR device_user_id = ?) AND is_active = 1
        LIMIT 1
    ");
    $stmt->execute([$empCode, $empCode]);
    $emp = $stmt->fetch();

    if (!$emp) {
        $skipped++;
        continue;
    }

    // Ignore non-employees (admin / accounting)
    if ($emp['role'] !== 'employee') {
        $skipped++;
        continue;
    }

    $empId = (int)$emp['id'];

    // --- Determine punch type ---
    // ZKTeco status: 0 = check-in, 1 = check-out
    if ($status === '0') {
        $type = 'in';
    } elseif ($status === '1') {
        $type = 'out';
    } else {
        // Fallback: derive from previous punch
        $type = nextPunchType($pdo, $empId);
    }

    // --- Duplicate check ---
    // Same employee + same device timestamp = already recorded
    $check = $pdo->prepare("
        SELECT id FROM attendance
        WHERE employee_id = ? AND device_time = ?
        LIMIT 1
    ");
    $check->execute([$empId, $deviceTime]);
    if ($check->fetch()) {
        $skipped++;
        continue;
    }

    // --- Insert ---
    try {
        $pdo->prepare("
            INSERT INTO attendance
              (employee_id, punch_type, mode, server_time, device_time, verify_mode, device_info)
            VALUES (?, ?, 'office', NOW(), ?, 'fingerprint', 'ZKTeco_ADMS')
        ")->execute([$empId, $type, $deviceTime]);

        $inserted++;
    } catch (PDOException $e) {
        $skipped++;
        $errors[] = 'DB error: ' . $e->getMessage();
    }
}

// ------------------------------------------------------------------
// 3. Log summary (optional — helpful for debugging)
// ------------------------------------------------------------------
if ($inserted > 0 || $skipped > 0) {
    error_log(sprintf(
        '[device_punch] inserted=%d skipped=%d errors=%d',
        $inserted,
        $skipped,
        count($errors)
    ));
    if (!empty($errors)) {
        error_log('[device_punch] ' . implode(' | ', $errors));
    }
}

// ------------------------------------------------------------------
// 4. MUST reply plain "OK" so the device stops retrying
// ------------------------------------------------------------------
echo 'OK';