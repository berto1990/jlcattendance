<?php
// export_excel.php — Para sa pag-export ng Timesheet sa Excel (Company Restricted)
require 'auth.php';
require_accounting();

$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');
$filterEmp  = trim($_GET['emp']  ?? '');
$filterMode = $_GET['mode'] ?? '';

$currentRole    = $_SESSION['role'] ?? 'accounting';
$currentCompany = $_SESSION['company'] ?? '';
$filterComp     = trim($_GET['company'] ?? '');

// SECURITY: I-force ang company kung hindi admin
if ($currentRole !== 'admin') {
    $filterComp = $currentCompany;
}

$sql = "
    SELECT a.id, e.emp_code, e.full_name, e.company, a.punch_type, a.mode, a.server_time, a.device_time,
           a.latitude, a.longitude, a.device_info, a.verify_mode, a.selfie_path
    FROM attendance a
    JOIN employees e ON e.id = a.employee_id
    WHERE DATE(COALESCE(a.device_time, a.server_time)) BETWEEN ? AND ?
    AND e.role = 'employee'
";
$params = [$from, $to];

if ($filterEmp !== '') {
    $sql .= " AND (e.emp_code LIKE ? OR e.full_name LIKE ?)";
    $params[] = "%$filterEmp%";
    $params[] = "%$filterEmp%";
}
if ($filterComp !== '') {
    $sql .= " AND e.company = ?";
    $params[] = $filterComp;
}
if (in_array($filterMode, ['office','outside'], true)) {
    $sql .= " AND a.mode = ?";
    $params[] = $filterMode;
}
$sql .= " ORDER BY e.company, e.emp_code, COALESCE(a.device_time, a.server_time)";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$grouped = [];
foreach ($rows as $r) {
    $timeStr = $r['device_time'] ?? $r['server_time'];
    $day = substr($timeStr, 0, 10);
    $comp = !empty($r['company']) ? $r['company'] : 'Unassigned Company';
    $grouped[$comp][$r['emp_code']]['name'] = $r['full_name'];
    $grouped[$comp][$r['emp_code']]['days'][$day][] = $r;
}

// I-set ang headers
$filename = "timesheet_" . ($filterComp ? strtolower(str_replace(' ', '_', $filterComp)) . "_" : "") . $from . "_to_" . $to . ".xls";
header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

echo "<html xmlns:o='urn:schemas-microsoft-com:office:office' xmlns:x='urn:schemas-microsoft-com:office:excel' xmlns='http://www.w3.org/TR/REC-html40'>";
echo "<head><meta charset='utf-8'>";
echo "<style>
    table { border-collapse: collapse; font-family: sans-serif; font-size: 12px; }
    th, td { border: 1px solid #ccc; padding: 6px; text-align: left; }
    th { background-color: #f3f4f6; font-weight: bold; }
    .company-header { background-color: #2563eb; color: white; font-weight: bold; font-size: 16px; text-align: center; }
    .summary-row { background-color: #eff6ff; font-weight: bold; }
</style>";
echo "</head><body>";

echo "<h2>Timesheet Report " . ($filterComp ? "for " . htmlspecialchars($filterComp) : "") . " ($from to $to)</h2>";

foreach ($grouped as $companyName => $employees) {
    $companyTotalHours = 0;
    
    echo "<table border='1' cellpadding='5' cellspacing='0' style='margin-bottom: 30px; width: 100%;'>";
    echo "<tr><td colspan='10' class='company-header'>" . htmlspecialchars(strtoupper($companyName)) . "</td></tr>";
    echo "<tr>
            <th>Emp Code</th>
            <th>Name</th>
            <th>Date</th>
            <th>Day</th>
            <th>Time In</th>
            <th>Time Out</th>
            <th>Hours</th>
            <th>Source</th>
            <th>Details</th>
            <th>Selfie Link</th>
          </tr>";

    foreach ($employees as $code => $emp) {
        foreach ($emp['days'] as $day => $punches) {
            $dayName = date('l', strtotime($day));
            $in = null; $outTime = null; $sources = []; $details = []; $selfies = [];
            
            foreach ($punches as $p) {
                $pTime = $p['device_time'] ?? $p['server_time'];
                $src = $p['mode'] === 'office' ? 'office/' . ($p['verify_mode'] ?? 'fingerprint') : 'outside/GPS';
                $sources[$src] = true;
                
                if ($p['mode'] === 'outside') {
                    $details[] = 'GPS ' . $p['latitude'] . ',' . $p['longitude'];
                    if ($p['selfie_path']) $selfies[] = $p['selfie_path'];
                } else {
                    $details[] = $p['device_info'] ?? 'device';
                }
                if ($p['punch_type'] === 'in'  && $in      === null) $in      = $pTime;
                if ($p['punch_type'] === 'out')                       $outTime = $pTime;
            }
            $hours = ($in && $outTime) ? round((strtotime($outTime) - strtotime($in)) / 3600, 2) : '';
            $companyTotalHours += (float)$hours;

            $selfieLinks = [];
            foreach ($selfies as $s) {
                $selfieLinks[] = 'https://' . $_SERVER['HTTP_HOST'] . '/' . $s;
            }

            echo "<tr>";
            echo "<td>" . htmlspecialchars($code) . "</td>";
            echo "<td>" . htmlspecialchars($emp['name']) . "</td>";
            echo "<td>" . htmlspecialchars($day) . "</td>";
            echo "<td>" . $dayName . "</td>";
            echo "<td>" . ($in ? date('h:i A', strtotime($in)) : '') . "</td>";
            echo "<td>" . ($outTime ? date('h:i A', strtotime($outTime)) : '') . "</td>";
            echo "<td>" . htmlspecialchars((string)$hours) . "</td>";
            echo "<td>" . htmlspecialchars(implode(' + ', array_keys($sources))) . "</td>";
            echo "<td>" . htmlspecialchars(implode(' | ', $details)) . "</td>";
            echo "<td>" . htmlspecialchars(implode(' | ', $selfieLinks)) . "</td>";
            echo "</tr>";
        }
    }

    // Company Total Row
    echo "<tr class='summary-row'>";
    echo "<td colspan='6' style='text-align: right;'>TOTAL HOURS FOR " . htmlspecialchars(strtoupper($companyName)) . ":</td>";
    echo "<td colspan='4'>" . number_format($companyTotalHours, 2) . " hrs</td>";
    echo "</tr>";

    echo "</table>";
}

echo "</body></html>";
exit;
?>