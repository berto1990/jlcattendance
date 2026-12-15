<?php
// accounting_payroll.php — Para sa Payroll at Payslip (Company Restricted)
require 'auth.php';
require_accounting();

$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');

// KUNIN ANG ROLE AT COMPANY NG NAKA-LOGIN
$currentRole    = $_SESSION['role'] ?? 'accounting';
$currentCompany = $_SESSION['company'] ?? '';

// 1. MAG-SAVE NG RATE (May Security Check)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['daily_rate']) || isset($_POST['hourly_rate'])) {
        $targetId = (int)$_POST['id'];
        
        // Check kung pag-aari ba niya yung empleyado (kung hindi admin)
        if ($currentRole !== 'admin') {
            $check = $pdo->prepare("SELECT company FROM employees WHERE id = ?");
            $check->execute([$targetId]);
            $empCompany = $check->fetchColumn();
            
            if (trim(strtolower($empCompany)) !== trim(strtolower($currentCompany))) {
                header("Location: accounting_payroll.php?from=$from&to=$to&err=access_denied");
                exit;
            }
        }

        if (isset($_POST['daily_rate'])) {
            $pdo->prepare("UPDATE employees SET daily_rate = ? WHERE id = ?")->execute([(float)$_POST['daily_rate'], $targetId]);
        }
        if (isset($_POST['hourly_rate'])) {
            $pdo->prepare("UPDATE employees SET hourly_rate = ? WHERE id = ?")->execute([(float)$_POST['hourly_rate'], $targetId]);
        }
        
        header("Location: accounting_payroll.php?from=$from&to=$to");
        exit;
    }
}

// 2. KUNIN ANG MGA EMPLEYADO (I-FILTER KUNG HINDI ADMIN)
$sqlEmp = "
    SELECT id, emp_code, full_name, company, company_logo, role, daily_rate, hourly_rate
    FROM employees
    WHERE role = 'employee' AND is_active = 1
";
$paramsEmp = [];

// ITO ANG NAG-FORCE NG COMPANY FILTER
if ($currentRole !== 'admin') {
    $sqlEmp .= " AND company = ?";
    $paramsEmp[] = $currentCompany;
}

$sqlEmp .= " ORDER BY full_name ASC";

$stmt = $pdo->prepare($sqlEmp);
$stmt->execute($paramsEmp);
$employees = $stmt->fetchAll();

// 3. KUNIN ANG LAHAT NG ATTENDANCE (I-FILTER DIN KUNG HINDI ADMIN)
$sqlAtt = "
    SELECT a.employee_id, a.punch_type, COALESCE(a.device_time, a.server_time) as punch_time
    FROM attendance a
    JOIN employees e ON e.id = a.employee_id
    WHERE DATE(COALESCE(a.device_time, a.server_time)) BETWEEN ? AND ? 
    AND e.role = 'employee'
";
$paramsAtt = [$from, $to];

if ($currentRole !== 'admin') {
    $sqlAtt .= " AND e.company = ?";
    $paramsAtt[] = $currentCompany;
}

$sqlAtt .= " ORDER BY a.employee_id, DATE(COALESCE(a.device_time, a.server_time)), COALESCE(a.device_time, a.server_time) ASC";

$stmtAtt = $pdo->prepare($sqlAtt);
$stmtAtt->execute($paramsAtt);
$attRows = $stmtAtt->fetchAll();

// I-group ang attendance per employee at per day
$groupedAtt = [];
foreach ($attRows as $r) {
    $day = substr($r['punch_time'], 0, 10);
    $groupedAtt[$r['employee_id']][$day][] = $r;
}

// Kalkulahin ang total hours per employee
$totalHoursPerEmp = [];
foreach ($groupedAtt as $empId => $days) {
    $totalSecs = 0;
    foreach ($days as $punches) {
        $lastIn = null;
        foreach ($punches as $p) {
            if ($p['punch_type'] === 'in') {
                $lastIn = $p['punch_time'];
            } elseif ($p['punch_type'] === 'out' && $lastIn !== null) {
                $totalSecs += (strtotime($p['punch_time']) - strtotime($lastIn));
                $lastIn = null; 
            }
        }
    }
    $totalHoursPerEmp[$empId] = round($totalSecs / 3600, 2);
}

// 4. PAYSLIP GENERATION
if (isset($_GET['payslip'])) {
    $empId = (int)$_GET['payslip'];
    $emp = null;
    foreach ($employees as $e) {
        if ($e['id'] === $empId) { $emp = $e; break; }
    }
    // Kung wala sa listahan (ibang company), hindi sya makaka-generate
    if (!$emp) exit('Employee not found or Access Denied.');

    $totalHours = $totalHoursPerEmp[$empId] ?? 0;
    $grossPay = ($emp['hourly_rate'] > 0) ? ($totalHours * $emp['hourly_rate']) : ($totalHours / 8 * $emp['daily_rate']);
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Payslip - <?= htmlspecialchars($emp['full_name']) ?></title>
        <style>
            body { font-family: 'Segoe UI', sans-serif; padding: 2rem; max-width: 600px; margin: auto; color: #111827; }
            .header { text-align: center; border-bottom: 2px solid #000; padding-bottom: 1rem; margin-bottom: 1rem; }
            .header img { max-height: 60px; margin-bottom: 0.5rem; }
            .row { display: flex; justify-content: space-between; margin-bottom: 0.5rem; }
            .total { border-top: 2px solid #000; margin-top: 1rem; padding-top: 1rem; font-weight: bold; font-size: 1.2rem; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body onload="window.print()">
        <div class="header">
            <?php if ($emp['company_logo']): ?>
                <img src="uploads/<?= htmlspecialchars($emp['company_logo']) ?>" alt="Logo">
            <?php endif; ?>
            <h2>OFFICIAL PAYSLIP</h2>
            <p><?= date('M d, Y', strtotime($from)) ?> to <?= date('M d, Y', strtotime($to)) ?></p>
        </div>
        <div class="row"><span>Employee Name:</span> <strong><?= htmlspecialchars($emp['full_name']) ?></strong></div>
        <div class="row"><span>Employee Code:</span> <strong><?= htmlspecialchars($emp['emp_code']) ?></strong></div>
        <div class="row"><span>Company:</span> <strong><?= htmlspecialchars($emp['company'] ?? '-') ?></strong></div>
        <div class="row"><span>Rate:</span> <strong>₱<?= number_format($emp['hourly_rate'] > 0 ? $emp['hourly_rate'] : $emp['daily_rate'], 2) ?> / <?= $emp['hourly_rate'] > 0 ? 'hr' : 'day' ?></strong></div>
        <hr>
        <div class="row"><span>Total Hours Rendered:</span> <strong><?= $totalHours ?> hrs</strong></div>
        <div class="row"><span>Gross Pay:</span> <strong>₱<?= number_format($grossPay, 2) ?></strong></div>
        <div class="row total"><span>NET PAY:</span> <span>₱<?= number_format($grossPay, 2) ?></span></div>
        
        <div class="no-print" style="margin-top: 3rem; text-align: center;">
            <button onclick="window.print()" style="padding: 10px 20px; cursor:pointer; background:#059669; color:white; border:none; border-radius:6px; font-weight:bold;">Print Payslip</button>
            <button onclick="window.close()" style="padding: 10px 20px; cursor:pointer; background:#e5e7eb; border:none; border-radius:6px; font-weight:bold;">Close</button>
        </div>
    </body>
    </html>
    <?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Payroll & Payslip</title>
<style>
  :root { 
    --primary: #2563eb; --primary-hover: #1d4ed8; --bg: #f3f4f6; 
    --card: #fff; --border: #e5e7eb; --text: #111827; --text-muted: #6b7280; 
  }
  * { box-sizing: border-box; }
  
  html, body { margin: 0; padding: 0; height: 100%; }
  body { font-family: 'Segoe UI', system-ui, sans-serif; background: var(--bg); color: var(--text); display: flex; flex-direction: column; }

  .container { max-width: 1100px; margin: 0 auto; width: 100%; display: flex; flex-direction: column; height: 100%; padding: 1.5rem 1rem; }
  
  .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-shrink: 0; }
  .header h2 { margin: 0; font-size: 1.5rem; }
  
  .btn { padding: 0.6rem 1rem; border-radius: 8px; font-weight: 600; text-decoration: none; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 0.4rem; transition: background 0.2s; font-size: 0.9rem; }
  .btn-primary { background: var(--primary); color: white; }
  .btn-primary:hover { background: var(--primary-hover); }
  .btn-print { background: #059669; color: white; }
  .btn-print:hover { background: #047857; }
  .btn-back { background: white; border: 1px solid var(--border); color: var(--text); }
  .btn-back:hover { background: #f9fafb; }

  /* TOP CARDS (STICKY SA DESKTOP) */
  .top-cards { flex-shrink: 0; display: flex; flex-direction: column; gap: 1rem; margin-bottom: 1rem; z-index: 10; }
  @media (min-width: 1024px) {
    .top-cards { position: sticky; top: 0; padding-top: 0.5rem; background: var(--bg); }
  }

  .card { background: var(--card); border-radius: 12px; padding: 1.2rem; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); border: 1px solid var(--border); }
  
  .toolbar { display: flex; gap: 1rem; align-items: end; flex-wrap: wrap; }
  .input-group { display: flex; flex-direction: column; gap: 0.3rem; }
  .input-group label { font-size: 0.8rem; font-weight: 600; color: var(--text-muted); }
  .input-group input { padding: 0.6rem 0.8rem; border: 1px solid var(--border); border-radius: 8px; font-size: 0.9rem; }
  .input-group input:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37,99,235,0.1); }

  /* LIST AREA (ITO ANG MAG-SCROLL) */
  .list-card { flex: 1; display: flex; flex-direction: column; min-height: 0; padding: 0; overflow: hidden; }
  .list-scroll-area { flex: 1; overflow-y: auto; padding: 0 1.2rem 1.2rem 1.2rem; }

  /* MODERN TABLE */
  table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
  th, td { text-align: left; padding: 1rem 0.5rem; border-bottom: 1px solid var(--border); vertical-align: middle; }
  th { background: white; color: var(--text-muted); font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; position: sticky; top: 0; z-index: 5; }
  tr:last-child td { border-bottom: none; }
  tr:hover td { background: #f9fafb; }
  
  .rate-input { width: 90px; padding: 0.5rem; border: 1px solid var(--border); border-radius: 6px; text-align: right; font-weight: 600; background: #f9fafb; }
  .rate-input:focus { background: white; border-color: var(--primary); outline: none; }
  
  .emp-cell { display: flex; align-items: center; gap: 0.8rem; }
  .emp-logo { width: 36px; height: 36px; object-fit: contain; border-radius: 6px; background: #f3f4f6; border: 1px solid var(--border); padding: 2px; }
  .emp-info { display: flex; flex-direction: column; }
  .emp-name { font-weight: 700; color: var(--text); }
  .emp-sub { font-size: 0.75rem; color: var(--text-muted); margin-top: 0.1rem; }
  .company-badge { font-size: 0.7rem; background: #eff6ff; color: var(--primary); padding: 0.1rem 0.4rem; border-radius: 4px; display: inline-block; margin-top: 0.2rem; }

  @media (max-width: 768px) {
    .container { padding: 1rem 0.75rem; }
    .top-cards { position: static; padding-top: 0; }
    .list-card { min-height: auto; overflow: visible; }
    .list-scroll-area { padding: 1rem; overflow: visible; }
    .card { padding: 1rem; }
    
    /* Responsive Table (Card style sa mobile) */
    table, thead, tbody, th, td, tr { display: block; }
    th { display: none; }
    tr { margin-bottom: 1rem; border: 1px solid var(--border); border-radius: 8px; padding: 1rem; background: white; }
    td { border-bottom: 1px dashed var(--border); padding: 0.5rem 0; display: flex; justify-content: space-between; align-items: center; }
    td:last-child { border-bottom: none; padding-bottom: 0; }
    .rate-input { width: 100px; }
  }
</style>
</head>
<body>
<div class="container">
  <div class="header">
    <h2>Payroll & Salary</h2>
    <a href="index.php" class="btn btn-back">
      <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
      Back
    </a>
  </div>

  <div class="top-cards">
    <div class="card">
      <form class="toolbar" method="get">
        <div class="input-group">
          <label>From Date</label>
          <input type="date" name="from" value="<?= htmlspecialchars($from) ?>">
        </div>
        <div class="input-group">
          <label>To Date</label>
          <input type="date" name="to" value="<?= htmlspecialchars($to) ?>">
        </div>
        <button type="submit" class="btn btn-primary">
          <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
          Calculate Payroll
        </button>
      </form>
    </div>
  </div>

  <div class="card list-card">
    <div class="list-scroll-area">
      <table>
        <thead>
          <tr>
            <th>Employee</th>
            <th>Total Hours</th>
            <th>Daily Rate (₱)</th>
            <th>Hourly Rate (₱)</th>
            <th>Est. Gross Pay</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($employees as $e): 
            $totalHours = $totalHoursPerEmp[$e['id']] ?? 0;
            $grossPay = ($e['hourly_rate'] > 0) ? ($totalHours * $e['hourly_rate']) : ($totalHours / 8 * $e['daily_rate']);
          ?>
          <tr>
            <td>
              <div class="emp-cell">
                <?php if ($e['company_logo']): ?>
                  <img src="uploads/<?= htmlspecialchars($e['company_logo']) ?>" class="emp-logo" alt="Logo">
                <?php else: ?>
                  <div style="width:36px; height:36px; display:flex; align-items:center; justify-content:center; background:#f3f4f6; border-radius:6px; color:#9ca3af; font-size:1rem;">🏢</div>
                <?php endif; ?>
                <div class="emp-info">
                  <span class="emp-name"><?= htmlspecialchars($e['full_name']) ?></span>
                  <span class="emp-sub"><?= htmlspecialchars($e['emp_code']) ?></span>
                  <?php if ($e['company']): ?>
                    <span class="company-badge"><?= htmlspecialchars($e['company']) ?></span>
                  <?php endif; ?>
                </div>
              </div>
            </td>
            <td><strong><?= $totalHours ?></strong> hrs</td>
            <td>
              <form method="post" style="margin:0;">
                <input type="hidden" name="id" value="<?= $e['id'] ?>">
                <input type="number" step="0.01" name="daily_rate" class="rate-input" value="<?= $e['daily_rate'] ?>" onchange="this.form.submit()" title="Enter para i-save">
              </form>
            </td>
            <td>
              <form method="post" style="margin:0;">
                <input type="hidden" name="id" value="<?= $e['id'] ?>">
                <input type="number" step="0.01" name="hourly_rate" class="rate-input" value="<?= $e['hourly_rate'] ?>" onchange="this.form.submit()" title="Enter para i-save">
              </form>
            </td>
            <td style="font-weight:800; color:var(--primary); font-size:1.05rem;">₱<?= number_format($grossPay, 2) ?></td>
            <td>
              <a href="?payslip=<?= $e['id'] ?>&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>" target="_blank" class="btn btn-print">
                <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                Payslip
              </a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
</body>
</html>