<?php
// timesheet.php — accounting + admin
require 'auth.php';
require_accounting();

$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');

$filterEmp  = trim($_GET['emp']  ?? '');
$filterMode = $_GET['mode'] ?? '';
$filterComp = trim($_GET['company'] ?? '');

// KUNIN ANG ROLE AT COMPANY NG NAKA-LOGIN
$currentRole    = $_SESSION['role'] ?? 'accounting';
$currentCompany = $_SESSION['company'] ?? '';

// KUNG HINDI ADMIN, I-LOCK SA SARILING COMPANY
if ($currentRole !== 'admin') {
    $filterComp = $currentCompany;
}

// KUNIN ANG LISTAHAN NG MGA KUMPANYA PARA SA DROPDOWN
$companyList = [];
if ($currentRole === 'admin') {
    $stmtComp = $pdo->query("SELECT DISTINCT company FROM employees WHERE company IS NOT NULL AND company != '' ORDER BY company ASC");
    $companyList = $stmtComp->fetchAll(PDO::FETCH_COLUMN);
} else {
    $companyList = [$currentCompany];
}

$sql = "
    SELECT a.id, e.emp_code, e.full_name, e.company, e.company_logo, a.punch_type, a.mode, a.server_time, a.device_time,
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

// I-group base sa COMPANY, tapos EMP_CODE, tapos DAY
$groupedByCompany = [];
$companyLogos = [];

foreach ($rows as $r) {
    $timeStr = $r['device_time'] ?? $r['server_time'];
    $day = substr($timeStr, 0, 10);
    $comp = !empty($r['company']) ? $r['company'] : 'Unassigned Company';
    
    if (!isset($companyLogos[$comp]) && !empty($r['company_logo'])) {
        $companyLogos[$comp] = $r['company_logo'];
    }
    
    $groupedByCompany[$comp][$r['emp_code']]['name'] = $r['full_name'];
    $groupedByCompany[$comp][$r['emp_code']]['days'][$day][] = $r;
}

// CSV EXPORT (Global)
if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="timesheet_' . $from . '_to_' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Company', 'Emp Code', 'Name', 'Date', 'Day', 'In', 'Out', 'Hours', 'Source', 'Details', 'Selfie Link']);
    foreach ($groupedByCompany as $compName => $employees) {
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
                
                $selfieLinks = [];
                foreach ($selfies as $s) {
                    $selfieLinks[] = 'https://' . $_SERVER['HTTP_HOST'] . '/' . $s;
                }

                fputcsv($out, [
                    $compName, $code, $emp['name'], $day, $dayName, $in, $outTime, $hours,
                    implode(' + ', array_keys($sources)),
                    implode(' | ', $details),
                    implode(' | ', $selfieLinks)
                ]);
            }
        }
    }
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Timesheet (Accounting)</title>
<style>
  :root {
    --primary: #2563eb; --primary-hover: #1d4ed8; --bg: #f3f4f6; --card: #ffffff;
    --text: #111827; --text-muted: #6b7280; --border: #e5e7eb;
    --company-bg: #f8fafc; --company-border: #cbd5e1;
  }
  * { box-sizing: border-box; }
  html, body { margin: 0; padding: 0; height: 100%; }
  body { font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; background-color: var(--bg); color: var(--text); display: flex; flex-direction: column; }

  .top-section { flex-shrink: 0; background: var(--bg); padding: 1rem 1rem 0 1rem; z-index: 10; }
  @media (min-width: 768px) { .top-section { position: sticky; top: 0; padding: 1.5rem 2rem 0 2rem; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); } }
  .container { max-width: 1200px; margin: 0 auto; width: 100%; }

  .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; flex-wrap: wrap; gap: 1rem; }
  .header h2 { margin: 0; font-size: 1.5rem; display: flex; align-items: center; gap: 0.5rem; }
  .badge { font-size: 0.7rem; background: #e0e7ff; color: #3730a3; padding: 0.2rem 0.6rem; border-radius: 999px; text-transform: uppercase; font-weight: 700; letter-spacing: 0.05em; }
  
  .btn-back { display: inline-flex; align-items: center; gap: 0.4rem; text-decoration: none; color: var(--text-muted); font-weight: 600; font-size: 0.9rem; padding: 0.5rem 1rem; border-radius: 8px; background: white; border: 1px solid var(--border); transition: all 0.2s; }
  .btn-back:hover { color: var(--primary); border-color: var(--primary); }

  .card { background: var(--card); border-radius: 12px; padding: 1rem; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); border: 1px solid var(--border); margin-bottom: 1rem; }

  .toolbar { display: grid; grid-template-columns: 1fr; gap: 0.75rem; align-items: end; }
  @media (min-width: 768px) { .toolbar { grid-template-columns: repeat(5, 1fr) auto; gap: 1rem; padding: 0.5rem 0; } }
  
  .input-group { display: flex; flex-direction: column; gap: 0.3rem; }
  .input-group label { font-size: 0.8rem; font-weight: 600; color: var(--text-muted); }
  .input-group input, .input-group select { padding: 0.6rem 0.8rem; font-size: 0.9rem; border: 1px solid var(--border); border-radius: 8px; width: 100%; background-color: white; }
  .input-group input:focus, .input-group select:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1); }
  .input-group input:disabled, .input-group select:disabled { background: #e5e7eb; cursor: not-allowed; color: #6b7280; }
  
  .btn-group { display: flex; gap: 0.5rem; }
  .btn { padding: 0.6rem 1rem; font-size: 0.9rem; font-weight: 600; border-radius: 8px; cursor: pointer; text-decoration: none; text-align: center; border: 1px solid transparent; transition: background 0.2s; white-space: nowrap; }
  .btn-primary { background: var(--primary); color: white; }
  .btn-primary:hover { background: var(--primary-hover); }
  .btn-success { background: #059669; color: white; }
  .btn-success:hover { background: #047857; }

  .main-content { flex: 1; overflow-y: auto; padding: 0 1rem 2rem 1rem; }
  @media (min-width: 768px) { .main-content { padding: 0 2rem 2rem 2rem; } }

  .search-wrap { position: relative; width: 100%; margin-bottom: 1rem; }
  .search-wrap svg { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: var(--text-muted); pointer-events: none; }
  #liveSearch { width: 100%; padding: 0.8rem 1rem 0.8rem 2.8rem; font-size: 1rem; border: 1px solid var(--border); border-radius: 10px; background: white; transition: border-color 0.2s, box-shadow 0.2s; }
  #liveSearch:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1); }
  #searchCount { position: absolute; right: 1rem; top: 50%; transform: translateY(-50%); font-size: 0.8rem; color: var(--text-muted); background: #f3f4f6; padding: 0.2rem 0.6rem; border-radius: 999px; font-weight: 600; }
  
  .company-filters { display: flex; gap: 0.5rem; overflow-x: auto; padding-bottom: 0.8rem; margin-bottom: 1rem; scrollbar-width: thin; }
  .company-filters::-webkit-scrollbar { height: 6px; }
  .company-filters::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
  
  .comp-btn { background: white; border: 1px solid var(--border); padding: 0.5rem 1rem; border-radius: 8px; font-size: 0.9rem; font-weight: 600; color: var(--text-muted); cursor: pointer; white-space: nowrap; transition: all 0.2s; }
  .comp-btn:hover { background: #f8fafc; border-color: #cbd5e1; }
  .comp-btn.active { background: var(--primary); color: white; border-color: var(--primary); box-shadow: 0 2px 4px rgba(37, 99, 235, 0.2); }

  .no-match { display: none; text-align: center; padding: 3rem 1rem; color: var(--text-muted); background: white; border-radius: 12px; border: 1px dashed var(--border); margin-bottom: 1.5rem; }
  .no-match.show { display: block; }
  .emp-section.hidden, .company-section.hidden { display: none !important; }

  .summary-box { background: #f9fafb; border: 1px solid var(--border); border-radius: 8px; padding: 1rem; font-size: 0.95rem; margin-bottom: 1.5rem; }
  .summary-box strong { color: var(--text); }

  .company-section { background: var(--company-bg); border: 1px solid var(--company-border); border-radius: 12px; padding: 1.5rem; margin-bottom: 1.5rem; box-shadow: 0 2px 4px rgba(0,0,0,0.02); }
  
  .company-header-wrap { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1.5rem; border-bottom: 3px solid var(--primary); padding-bottom: 0.5rem; gap: 1rem; flex-wrap: wrap; }
  .company-title-group { display: flex; align-items: center; gap: 1rem; }
  
  .company-logo { width: 48px; height: 48px; object-fit: contain; background: white; border-radius: 8px; padding: 4px; border: 1px solid var(--border); box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
  .company-title { margin: 0; font-size: 1.4rem; font-weight: 800; color: #1e3a8a; text-transform: uppercase; letter-spacing: 0.05em; }

  .emp-accordion { background: white; border: 1px solid var(--border); border-radius: 10px; margin-bottom: 0.8rem; overflow: hidden; box-shadow: 0 1px 2px rgba(0,0,0,0.02); transition: border-color 0.2s; }
  .emp-accordion[open] { border-color: #bfdbfe; box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.1); }
  .emp-summary { padding: 1rem 1.2rem; cursor: pointer; display: flex; justify-content: space-between; align-items: center; font-weight: 700; font-size: 1.05rem; color: #1e293b; list-style: none; user-select: none; }
  .emp-summary::-webkit-details-marker { display: none; }
  .emp-summary:hover { background-color: #f8fafc; }
  .emp-summary-icon { width: 20px; height: 20px; transition: transform 0.2s; color: var(--text-muted); }
  .emp-accordion[open] .emp-summary-icon { transform: rotate(180deg); color: var(--primary); }

  .desktop-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; background: white; border-top: 1px solid var(--border); }
  .desktop-table th, .desktop-table td { text-align: left; padding: 0.8rem 1.2rem; border-bottom: 1px solid var(--border); vertical-align: middle; }
  .desktop-table th { color: var(--text-muted); font-weight: 600; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; background: #f9fafb; }
  .desktop-table tr:last-child td { border-bottom: none; }
  .desktop-table tr:hover td { background-color: #f9fafb; }
  
  .in { color: #15803d; font-weight: 600; }
  .out { color: #b91c1c; font-weight: 600; }
  .empty-val { color: #9ca3af; font-style: italic; }

  .mobile-cards { display: none; flex-direction: column; gap: 1rem; padding: 1rem; background: #f9fafb; border-top: 1px solid var(--border); }
  .mobile-card { background: white; border: 1px solid var(--border); border-radius: 10px; padding: 1rem; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
  .mc-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border); padding-bottom: 0.6rem; margin-bottom: 0.6rem; }
  .mc-date { font-weight: 700; font-size: 1rem; }
  .mc-day-badge { font-size: 0.7rem; background: #e0e7ff; color: #3730a3; padding: 0.1rem 0.4rem; border-radius: 4px; margin-left: 0.5rem; vertical-align: middle; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; }
  .mc-time { display: flex; gap: 1rem; margin-bottom: 0.6rem; font-size: 0.9rem; }
  .mc-row { display: flex; justify-content: space-between; padding: 0.3rem 0; font-size: 0.85rem; border-bottom: 1px dashed var(--border); margin-bottom: 0.3rem; }
  .mc-row:last-child { border-bottom: none; margin-bottom: 0; }
  .mc-label { color: var(--text-muted); font-weight: 600; }

  .loc-name { font-weight: 700; color: #1e40af; font-size: 0.85rem; display: block; margin-bottom: 2px; }
  .loc-gps { font-size: 0.75rem; color: var(--text-muted); background: #f3f4f6; padding: 0.1rem 0.4rem; border-radius: 4px; display: inline-block; }
  
  .selfie-container { display: flex; gap: 0.5rem; flex-wrap: wrap; }
  .selfie-wrapper { text-align: center; }
  .selfie-thumb { width: 60px; height: 60px; object-fit: cover; border-radius: 8px; border: 2px solid #e5e7eb; transition: transform 0.2s, border-color 0.2s; display: block; }
  .selfie-thumb:hover { transform: scale(1.1); border-color: var(--primary); }
  .selfie-label { font-size: 0.65rem; font-weight: 700; margin-top: 2px; text-transform: uppercase; }
  .selfie-label.in { color: #15803d; }
  .selfie-label.out { color: #b91c1c; }

  @media (max-width: 767px) {
    .top-section { padding: 1rem 0.75rem 0 0.75rem; position: static; box-shadow: none; }
    .main-content { padding: 0 0.75rem 1.5rem 0.75rem; overflow: visible; }
    .toolbar { grid-template-columns: 1fr; }
    .btn-group { flex-direction: column; }
    .desktop-table { display: none; }
    .mobile-cards { display: flex; }
    #searchCount { display: none; }
    .company-section { padding: 1rem; }
    .company-header-wrap { flex-direction: column; align-items: flex-start; gap: 1rem; }
    .company-title-group { flex-direction: row; align-items: center; gap: 1rem; width: 100%; }
  }
</style>
</head>
<body>

<div class="top-section">
  <div class="container">
    <?php if (isset($_SESSION['sync_msg'])): ?>
      <div class="card" style="padding: 1rem; margin-bottom: 1rem; background: <?= $_SESSION['sync_status'] === 'ok' ? '#dcfce7' : '#fee2e2' ?>; color: <?= $_SESSION['sync_status'] === 'ok' ? '#16a34a' : '#dc2626' ?>; font-weight: bold; border: 1px solid <?= $_SESSION['sync_status'] === 'ok' ? '#bbf7d0' : '#fecaca' ?>;">
        <?= htmlspecialchars($_SESSION['sync_msg']) ?>
      </div>
      <?php unset($_SESSION['sync_msg'], $_SESSION['sync_status']); ?>
    <?php endif; ?>

    <div class="header">
      <h2>Timesheet <span class="badge"><?= htmlspecialchars($_SESSION['role']) ?></span></h2>
      <a href="index.php" class="btn-back">
        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
        Back to Dashboard
      </a>
    </div>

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
        
        <!-- DROPDOWN PARA SA COMPANY -->
        <div class="input-group">
          <label>Company</label>
          <?php if ($currentRole === 'admin'): ?>
            <select name="company">
              <option value="">All Companies</option>
              <?php foreach ($companyList as $comp): ?>
                <option value="<?= htmlspecialchars($comp) ?>" <?= $filterComp === $comp ? 'selected' : '' ?>>
                  <?= htmlspecialchars($comp) ?>
                </option>
              <?php endforeach; ?>
            </select>
          <?php else: ?>
            <!-- Naka-lock para sa accounting -->
            <input name="company" value="<?= htmlspecialchars($currentCompany) ?>" readonly disabled>
          <?php endif; ?>
        </div>

        <div class="input-group">
          <label>Employee</label>
          <input name="emp" placeholder="Code or Name" value="<?= htmlspecialchars($filterEmp) ?>">
        </div>
        <div class="input-group">
          <label>Mode</label>
          <select name="mode">
            <option value="">All Modes</option>
            <option value="office"  <?= $filterMode === 'office'  ? 'selected' : '' ?>>Office</option>
            <option value="outside" <?= $filterMode === 'outside' ? 'selected' : '' ?>>Outside</option>
          </select>
        </div>
        <div class="btn-group">
          <button type="submit" class="btn btn-primary">Filter</button>
          <a href="?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&emp=<?= urlencode($filterEmp) ?>&company=<?= urlencode($filterComp) ?>&mode=<?= urlencode($filterMode) ?>&csv=1" class="btn btn-success">CSV</a>
          <a href="export_excel.php?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&emp=<?= urlencode($filterEmp) ?>&company=<?= urlencode($filterComp) ?>&mode=<?= urlencode($filterMode) ?>" class="btn" style="background:#0f766e; color:white;">Excel</a>
          <a href="sync_zkteco.php" class="btn" style="background:#0ea5e9; color:white; display:flex; align-items:center; justify-content:center; gap:5px;">
            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
            Sync Now
          </a>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="main-content">
  <div class="container">
    <?php if (!$groupedByCompany): ?>
      <div class="card" style="text-align:center; padding: 3rem 1rem; color: var(--text-muted);">
        <svg width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" style="opacity:0.5; margin-bottom:1rem;"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
        <p style="margin:0;">Walang records sa napiling petsa.</p>
      </div>
    <?php else: ?>
      
      <div class="search-wrap">
        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16z"></path>
        </svg>
        <input id="liveSearch" type="text" placeholder="Search employee name, code, or company..." autocomplete="off">
        <span id="searchCount">...</span>
      </div>

      <div class="company-filters">
        <button class="comp-btn active" onclick="filterCompany('all', this)">All Companies</button>
        <?php foreach (array_keys($groupedByCompany) as $compName): ?>
          <button class="comp-btn" onclick="filterCompany('<?= htmlspecialchars(addslashes(strtolower($compName))) ?>', this)">
            <?= htmlspecialchars($compName) ?>
          </button>
        <?php endforeach; ?>
      </div>

      <div id="noMatch" class="no-match">
        <svg width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" style="opacity:0.5; margin-bottom:0.5rem;"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16z"></path></svg>
        <p style="margin:0;">Walang employee na tumutugma sa "<span id="noMatchTerm"></span>".</p>
      </div>

      <?php 
      $grandTotalHours = 0;
      $totalEmployees = 0;
      $totalEmployeeDays = 0;
      
      foreach ($groupedByCompany as $companyName => $employees): 
          $companyHours = 0;
          $companyDays = 0;
          
          foreach ($employees as $emp) {
              $totalEmployees++;
              foreach ($emp['days'] as $punches) {
                  $totalEmployeeDays++;
                  $companyDays++;
                  $in = null; $outTime = null;
                  foreach ($punches as $p) {
                      $pTime = $p['device_time'] ?? $p['server_time'];
                      if ($p['punch_type'] === 'in'  && $in      === null) $in      = $pTime;
                      if ($p['punch_type'] === 'out')                       $outTime = $pTime;
                  }
                  if ($in && $outTime) {
                      $diff = (strtotime($outTime) - strtotime($in)) / 3600;
                      $companyHours += $diff;
                      $grandTotalHours += $diff;
                  }
              }
          }
          
          $logoFile = $companyLogos[$companyName] ?? null;
      ?>
      
      <div class="company-section" data-company="<?= htmlspecialchars(strtolower($companyName)) ?>">
        
        <div class="company-header-wrap">
          <div class="company-title-group">
            <?php if ($logoFile): ?>
              <img src="uploads/<?= htmlspecialchars($logoFile) ?>" alt="<?= htmlspecialchars($companyName) ?> Logo" class="company-logo">
            <?php endif; ?>
            <h3 class="company-title"><?= htmlspecialchars($companyName) ?></h3>
          </div>
          
          <!-- EXCEL BUTTON PER COMPANY -->
          <a href="export_excel.php?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&company=<?= urlencode($companyName) ?>" class="btn" style="background:#0f766e; color:white; padding: 0.4rem 0.8rem; font-size: 0.85rem;">
            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="display:inline; vertical-align:-2px; margin-right:4px;"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
            Export Excel
          </a>
        </div>
        
        <div style="margin-bottom: 1rem; font-size: 0.9rem; color: var(--text-muted);">
          <strong><?= count($employees) ?></strong> employees · <strong><?= $companyDays ?></strong> employee-days · <strong><?= round($companyHours, 2) ?></strong> total hours
        </div>

        <?php foreach ($employees as $code => $emp): ?>
          <div class="emp-section" data-search="<?= htmlspecialchars(strtolower($code . ' ' . $emp['name'] . ' ' . $companyName)) ?>">
            
            <details class="emp-accordion">
              <summary class="emp-summary">
                <span><?= htmlspecialchars($code) ?> — <?= htmlspecialchars($emp['name']) ?></span>
                <svg class="emp-summary-icon" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"></path></svg>
              </summary>
              
              <table class="desktop-table">
                <thead>
                  <tr><th>Date</th><th>Day</th><th>In</th><th>Out</th><th>Hours</th><th>Source</th><th>Details</th><th>Selfie</th></tr>
                </thead>
                <tbody>
                <?php foreach ($emp['days'] as $day => $punches):
                  $dayName = date('l', strtotime($day));
                  $in = null; $outTime = null; $sources = []; $detailsHTML = []; $selfies = []; $latLngData = [];
                  foreach ($punches as $p) {
                      $pTime = $p['device_time'] ?? $p['server_time'];
                      $src = $p['mode'] === 'office' ? 'office/' . ($p['verify_mode'] ?? 'fingerprint') : 'outside/GPS';
                      $sources[$src] = true;
                      
                      if ($p['mode'] === 'outside') {
                          $id = 'loc_' . $p['id'];
                          $detailsHTML[] = '<div style="margin-bottom:4px;"><span class="loc-name" id="'.$id.'">Loading location...</span><span class="loc-gps">GPS: ' . htmlspecialchars($p['latitude'] . ',' . $p['longitude']) . '</span></div>';
                          $latLngData[$id] = ['lat' => $p['latitude'], 'lng' => $p['longitude']];
                          if (!empty($p['selfie_path'])) {
                              $selfies[] = ['path' => $p['selfie_path'], 'type' => $p['punch_type']];
                          }
                      } else {
                          $detailsHTML[] = '<div>'.htmlspecialchars($p['device_info'] ?? 'device').'</div>';
                      }
                      if ($p['punch_type'] === 'in'  && $in      === null) $in      = $pTime;
                      if ($p['punch_type'] === 'out')                       $outTime = $pTime;
                  }
                  $hours = ($in && $outTime) ? round((strtotime($outTime) - strtotime($in)) / 3600, 2) : '—';
                ?>
                  <tr>
                    <td style="font-weight:600;"><?= htmlspecialchars($day) ?></td>
                    <td><span style="background:#f3f4f6; padding:0.2rem 0.5rem; border-radius:4px; font-size:0.75rem; font-weight:700; color:#4b5563; text-transform:uppercase; letter-spacing:0.05em;"><?= $dayName ?></span></td>
                    <td class="in"><?= $in ? date('h:i A', strtotime($in)) : '<span class="empty-val">—</span>' ?></td>
                    <td class="out"><?= $outTime ? date('h:i A', strtotime($outTime)) : '<span class="empty-val">—</span>' ?></td>
                    <td style="font-weight:700;"><?= htmlspecialchars((string)$hours) ?></td>
                    <td style="font-size:0.8rem; color:var(--text-muted); text-transform:capitalize;"><?= htmlspecialchars(implode(' + ', array_keys($sources))) ?></td>
                    <td><?= implode('', $detailsHTML) ?></td>
                    <td>
                      <?php if ($selfies): ?>
                        <div class="selfie-container">
                        <?php foreach ($selfies as $s): ?>
                          <div class="selfie-wrapper">
                            <a href="<?= htmlspecialchars($s['path']) ?>" target="_blank">
                              <img src="<?= htmlspecialchars($s['path']) ?>" alt="Selfie" class="selfie-thumb">
                            </a>
                            <span class="selfie-label <?= $s['type'] ?>"><?= strtoupper($s['type']) ?></span>
                          </div>
                        <?php endforeach; ?>
                        </div>
                      <?php else: ?>
                        <span class="empty-val">—</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>

              <div class="mobile-cards">
                <?php foreach ($emp['days'] as $day => $punches):
                  $dayName = date('l', strtotime($day));
                  $in = null; $outTime = null; $sources = []; $detailsHTML = []; $selfies = []; $latLngData = [];
                  foreach ($punches as $p) {
                      $pTime = $p['device_time'] ?? $p['server_time'];
                      $src = $p['mode'] === 'office' ? 'office/' . ($p['verify_mode'] ?? 'fingerprint') : 'outside/GPS';
                      $sources[$src] = true;
                      
                      if ($p['mode'] === 'outside') {
                          $id = 'loc_' . $p['id'];
                          $detailsHTML[] = '<div style="margin-bottom:4px;"><span class="loc-name" id="'.$id.'">Loading location...</span><br><span class="loc-gps">GPS: ' . htmlspecialchars($p['latitude'] . ',' . $p['longitude']) . '</span></div>';
                          $latLngData[$id] = ['lat' => $p['latitude'], 'lng' => $p['longitude']];
                          if (!empty($p['selfie_path'])) {
                              $selfies[] = ['path' => $p['selfie_path'], 'type' => $p['punch_type']];
                          }
                      } else {
                          $detailsHTML[] = '<div>'.htmlspecialchars($p['device_info'] ?? 'device').'</div>';
                      }
                      if ($p['punch_type'] === 'in'  && $in      === null) $in      = $pTime;
                      if ($p['punch_type'] === 'out')                       $outTime = $pTime;
                  }
                  $hours = ($in && $outTime) ? round((strtotime($outTime) - strtotime($in)) / 3600, 2) : '—';
                ?>
                <div class="mobile-card">
                  <div class="mc-header">
                    <span class="mc-date"><?= htmlspecialchars($day) ?> <span class="mc-day-badge"><?= $dayName ?></span></span>
                    <span style="font-weight:700; color:var(--primary);"><?= htmlspecialchars((string)$hours) ?> hrs</span>
                  </div>
                  <div class="mc-time">
                    <div><span class="mc-label">IN:</span> <span class="in"><?= $in ? date('h:i A', strtotime($in)) : '—' ?></span></div>
                    <div><span class="mc-label">OUT:</span> <span class="out"><?= $outTime ? date('h:i A', strtotime($outTime)) : '—' ?></span></div>
                  </div>
                  <div class="mc-row">
                    <span class="mc-label">Source:</span>
                    <span style="text-transform:capitalize;"><?= htmlspecialchars(implode(' + ', array_keys($sources))) ?></span>
                  </div>
                  <div class="mc-row" style="flex-direction:column; align-items:flex-start; gap:4px;">
                    <span class="mc-label">Details:</span>
                    <?= implode('', $detailsHTML) ?>
                  </div>
                  <?php if ($selfies): ?>
                  <div style="margin-top: 0.5rem;">
                    <span class="mc-label" style="display:block; margin-bottom:0.3rem;">Selfies:</span>
                    <div class="selfie-container">
                    <?php foreach ($selfies as $s): ?>
                      <div class="selfie-wrapper">
                        <a href="<?= htmlspecialchars($s['path']) ?>" target="_blank">
                          <img src="<?= htmlspecialchars($s['path']) ?>" alt="Selfie" class="selfie-thumb" style="width:50px; height:50px;">
                        </a>
                        <span class="selfie-label <?= $s['type'] ?>"><?= strtoupper($s['type']) ?></span>
                      </div>
                    <?php endforeach; ?>
                    </div>
                  </div>
                  <?php endif; ?>
                </div>
                <?php endforeach; ?>
              </div>
            </details>

            <script>
              const locations_<?= md5($companyName . $code) ?> = <?= json_encode($latLngData) ?>;
              let delay_<?= md5($companyName . $code) ?> = 0;
              
              for (const [id, coords] of Object.entries(locations_<?= md5($companyName . $code) ?>)) {
                  setTimeout(() => {
                      fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${coords.lat}&lon=${coords.lng}&zoom=18`, {
                          headers: { 'User-Agent': 'AttendanceSystem/1.0' }
                      })
                      .then(res => res.json())
                      .then(data => {
                          const el = document.getElementById(id);
                          if (el) {
                              let locText = 'Unknown Location';
                              if (data && data.display_name) {
                                  const parts = data.display_name.split(',');
                                  locText = parts.slice(0, 2).join(',').trim(); 
                              } else if (data && data.name) {
                                  locText = data.name;
                              }
                              el.textContent = locText;
                              el.style.color = '#1e40af';
                          }
                      })
                      .catch(err => {
                          const el = document.getElementById(id);
                          if (el) el.textContent = 'GPS: ' + coords.lat.toFixed(5) + ', ' + coords.lng.toFixed(5);
                      });
                  }, delay_<?= md5($companyName . $code) ?>);
                  delay_<?= md5($companyName . $code) ?> += 1500;
              }
            </script>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endforeach; ?>
      
      <div class="summary-box" style="font-size: 1.1rem; text-align: center; border: 2px solid var(--primary); background: white;">
        <strong>GRAND TOTAL:</strong> <?= $totalEmployees ?> employees · <?= $totalEmployeeDays ?> employee-days · <strong><?= round($grandTotalHours, 2) ?> total hours</strong>
      </div>
      
    <?php endif; ?>
  </div>
</div>

<script>
(function () {
  const input = document.getElementById('liveSearch');
  const sections = Array.from(document.querySelectorAll('.emp-section'));
  const companies = Array.from(document.querySelectorAll('.company-section'));
  const countEl   = document.getElementById('searchCount');
  const noMatch   = document.getElementById('noMatch');
  const noMatchT  = document.getElementById('noMatchTerm');
  const total     = sections.length;

  let currentCompanyFilter = 'all';

  window.filterCompany = function(company, btn) {
    currentCompanyFilter = company;
    document.querySelectorAll('.comp-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    applyFilters();
  };

  function applyFilters() {
    const q = input.value.trim().toLowerCase();
    let shown = 0;

    sections.forEach(sec => {
      const haystack = sec.getAttribute('data-search') || '';
      const matchSearch = q === '' || haystack.includes(q);
      
      const parentComp = sec.closest('.company-section');
      const compName = parentComp ? parentComp.getAttribute('data-company') : '';
      const matchCompany = currentCompanyFilter === 'all' || compName === currentCompanyFilter;

      const isVisible = matchSearch && matchCompany;
      sec.classList.toggle('hidden', !isVisible);
      if (isVisible) shown++;
    });

    companies.forEach(comp => {
      const visibleEmps = comp.querySelectorAll('.emp-section:not(.hidden)').length;
      comp.classList.toggle('hidden', visibleEmps === 0);
    });

    if (countEl) {
      countEl.textContent = q === ''
        ? `${total} employee${total !== 1 ? 's' : ''}`
        : `${shown} / ${total}`;
    }

    if (noMatch) {
      if (q !== '' && shown === 0) {
        noMatch.classList.add('show');
        if (noMatchT) noMatchT.textContent = input.value.trim();
      } else {
        noMatch.classList.remove('show');
      }
    }
  }

  input.addEventListener('input', applyFilters);
  input.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
      input.value = '';
      applyFilters();
    }
  });
  
  if (countEl) countEl.textContent = `${total} employees`;
})();
</script>

</body>
</html>