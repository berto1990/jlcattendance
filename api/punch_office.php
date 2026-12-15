<?php
// api/punch_office.php
require __DIR__ . '/../db.php';

if (empty($_SESSION['emp_id'])) json_out(['ok'=>false,'msg'=>'Not logged in'], 401);

$input = json_decode(file_get_contents('php://input'), true);
$desc = $input['descriptor'] ?? null;
if (!is_array($desc) || count($desc) !== 128) {
    json_out(['ok'=>false,'msg'=>'Invalid descriptor'], 400);
}

$stmt = $pdo->query("SELECT id, face_descriptor FROM employees WHERE face_descriptor IS NOT NULL");
$best = null;
foreach ($stmt as $row) {
    $saved = json_decode($row['face_descriptor'], true);
    if (!is_array($saved) || count($saved) !== 128) continue;
    $sum = 0;
    for ($i = 0; $i < 128; $i++) $sum += ($desc[$i] - $saved[$i]) ** 2;
    $dist = sqrt($sum);
    if ($best === null || $dist < $best['dist']) {
        $best = ['id' => (int)$row['id'], 'dist' => $dist];
    }
}
if (!$best || $best['dist'] >= 0.6) {
    json_out(['ok'=>false,'msg'=>'Face not recognized'], 401);
}
if ($best['id'] !== (int)$_SESSION['emp_id']) {
    json_out(['ok'=>false,'msg'=>'Face does not match logged-in user'], 403);
}

$type  = nextPunchType($pdo, $best['id']);
$score = 1 - $best['dist'];
$stmt  = $pdo->prepare("
    INSERT INTO attendance (employee_id, punch_type, mode, server_time, face_match_score, device_info)
    VALUES (?, ?, 'office', NOW(), ?, ?)
");
$stmt->execute([
    $best['id'], $type, round($score, 4),
    substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)
]);

json_out([
    'ok' => true,
    'punch_type' => $type,
    'time' => date('Y-m-d H:i:s'),
    'score' => round($score, 3),
]);