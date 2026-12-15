<?php
// api/punch_outside.php — mobile selfie + GPS endpoint
require __DIR__ . '/../db.php';

if (($_SESSION['role'] ?? '') !== 'employee') {
    json_out(['ok'=>false,'msg'=>'Only employees can punch outside.'], 403);
}

$nonce    = $_POST['nonce'] ?? '';
$stored   = $_SESSION['selfie_nonce']      ?? '';
$storedAt = (int)($_SESSION['selfie_nonce_time'] ?? 0);
if (!$nonce || !hash_equals($stored, $nonce) || (time() - $storedAt) > 300) {
    json_out(['ok'=>false,'msg'=>'Invalid or expired capture token'], 400);
}
unset($_SESSION['selfie_nonce'], $_SESSION['selfie_nonce_time']);

$lat    = isset($_POST['lat']) ? (float)$_POST['lat'] : null;
$lng    = isset($_POST['lng']) ? (float)$_POST['lng'] : null;
$selfie = $_POST['selfie'] ?? '';
$type   = strtolower(trim($_POST['punch_type'] ?? ''));

if ($lat === null || $lng === null || !$selfie) {
    json_out(['ok'=>false,'msg'=>'Missing lat/lng/selfie'], 400);
}
if (!in_array($type, ['in', 'out'], true)) {
    json_out(['ok'=>false,'msg'=>'Invalid punch type. Must be "in" or "out".'], 400);
}
if (!preg_match('#^data:image/(jpeg|png);base64,#', $selfie)) {
    json_out(['ok'=>false,'msg'=>'Invalid selfie format'], 400);
}

$dir = __DIR__ . '/../selfies';
if (!is_dir($dir)) mkdir($dir, 0775, true);
$raw = preg_replace('#^data:image/\w+;base64,#', '', $selfie);
$bin = base64_decode($raw, true);
if ($bin === false || strlen($bin) > 5_000_000) {
    json_out(['ok'=>false,'msg'=>'Selfie too large or invalid'], 400);
}
$filename = 'selfies/' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.jpg';
file_put_contents(__DIR__ . '/../' . $filename, $bin);

$empId = (int)$_SESSION['emp_id'];

// Validate against current attendance state to prevent double IN/OUT
$today = date('Y-m-d');
$stmt = $pdo->prepare("
    SELECT punch_type FROM attendance
    WHERE employee_id = ? AND DATE(server_time) = ?
    ORDER BY server_time DESC LIMIT 1
");
$stmt->execute([$empId, $today]);
$last = $stmt->fetchColumn();

if ($last === false) {
    // No punch yet today
    if ($type === 'out') {
        json_out(['ok'=>false,'msg'=>'Wala pang naka-record na IN ngayong araw. Mag-IN muna.'], 400);
    }
} else {
    // Has existing punch today
    if ($last === 'in' && $type === 'in') {
        json_out(['ok'=>false,'msg'=>'Naka-IN ka na. Mag-OUT na muna bago mag-IN ulit.'], 400);
    }
    if ($last === 'out' && $type === 'out') {
        json_out(['ok'=>false,'msg'=>'Naka-OUT ka na. Mag-IN muna bago mag-OUT ulit.'], 400);
    }
}

$flag = null;
$olat = (float) setting($pdo, 'office_lat', 0);
$olng = (float) setting($pdo, 'office_lng', 0);
$rad  = (float) setting($pdo, 'office_radius_m', 150);
if ($olat && $olng) {
    $d = distanceMeters($olat, $olng, $lat, $lng);
    $flag = $d <= $rad ? 'within_office_radius' : 'distance_' . round($d) . 'm_from_office';
}

$stmt = $pdo->prepare("
    INSERT INTO attendance
      (employee_id, punch_type, mode, server_time, latitude, longitude, selfie_path, device_info)
    VALUES (?, ?, 'outside', NOW(), ?, ?, ?, ?)
");
$stmt->execute([
    $empId, $type, $lat, $lng, $filename,
    substr(($_SERVER['HTTP_USER_AGENT'] ?? '') . ($flag ? " | $flag" : ''), 0, 255)
]);

json_out([
    'ok'         => true,
    'punch_type' => $type,
    'time'       => date('Y-m-d H:i:s'),
    'lat'        => $lat,
    'lng'        => $lng,
    'flag'       => $flag,
]);