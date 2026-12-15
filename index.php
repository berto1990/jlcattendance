<?php
// index.php — login + dashboard
require 'db.php';

$error = null;

if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $code = trim($_POST['emp_code'] ?? '');
    $pass = $_POST['password'] ?? '';
    $stmt = $pdo->prepare("SELECT * FROM employees WHERE emp_code = ? AND is_active = 1");
    $stmt->execute([$code]);
    $emp = $stmt->fetch();
    
    if ($emp && password_verify($pass, $emp['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['emp_id']   = (int)$emp['id'];
        $_SESSION['emp_name'] = $emp['full_name'];
        $_SESSION['emp_code'] = $emp['emp_code'];
        $_SESSION['role']     = $emp['role'];
        
        // Direkta nang kinukuha sa employees table
        $_SESSION['company_name'] = $emp['company'] ?? 'JLCC Attendance System';
        $_SESSION['company_logo'] = $emp['company_logo'] ?? 'logo.png';
        
        header('Location: index.php');
        exit;
    }
    $error = 'Mali ang employee code o password.';
}

$recent = [];
if (isset($_SESSION['emp_id'])) {
    $stmt = $pdo->prepare("
        SELECT punch_type, mode, server_time, latitude, longitude,
               verify_mode, device_info
        FROM attendance WHERE employee_id = ?
        ORDER BY server_time DESC LIMIT 10
    ");
    $stmt->execute([$_SESSION['emp_id']]);
    $recent = $stmt->fetchAll();
}

// Company info para sa UI
$companyName = $_SESSION['company_name'] ?? 'JLCC Attendance System';
$companyLogo = $_SESSION['company_logo'] ?? 'logo.png';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($companyName) ?> — Attendance System</title>
<meta name="theme-color" content="#2563eb">
<link rel="manifest" href="manifest.json">
<link rel="apple-touch-icon" href="icons/icon-192.png">
<style>
  :root {
    --primary: #2563eb;
    --primary-hover: #1d4ed8;
    --bg: #f3f4f6;
    --card: #ffffff;
    --text: #111827;
    --text-muted: #6b7280;
    --border: #e5e7eb;
  }
  * { box-sizing: border-box; }
  body {
    font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    background-color: var(--bg);
    color: var(--text);
    margin: 0;
    padding: 0;
    min-height: 100vh;
  }
  .company-brand {
    display: flex;
    align-items: center;
    gap: 0.6rem;
  }
  .company-brand img {
    height: 32px;
    width: auto;
    object-fit: contain;
    border-radius: 4px;
  }
  .company-brand .company-name {
    font-weight: 800;
    font-size: 1.1rem;
    color: #1e3a8a;
    letter-spacing: -0.01em;
  }
  .company-brand-center {
    display: flex;
    flex-direction: row;
    align-items: center;
    justify-content: center;
    gap: 0.6rem;
    margin-bottom: 1.5rem;
  }
  .company-brand-center img {
    height: 48px;
    width: auto;
    object-fit: contain;
  }
  .company-brand-center .company-name {
    font-weight: 800;
    font-size: 1.3rem;
    color: #1e3a8a;
  }
  .login-wrapper {
    display: flex; align-items: center; justify-content: center;
    min-height: 100vh; padding: 1.5rem;
    background: linear-gradient(135deg, #eff6ff 0%, #f3f4f6 100%);
  }
  .login-card {
    background: var(--card); padding: 2.5rem 2rem; border-radius: 20px;
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.05); width: 100%;
    max-width: 400px; border: 1px solid rgba(255,255,255,0.5);
    backdrop-filter: blur(10px);
  }
  .login-card h2 { margin: 0 0 1.5rem 0; font-size: 1.5rem; text-align: center; font-weight: 700; }
  .input-group { margin-bottom: 1rem; position: relative; }
  .input-group input {
    width: 100%; padding: 0.85rem 1rem; font-size: 1rem;
    border: 1.5px solid var(--border); border-radius: 12px;
    background: #f9fafb; transition: all 0.2s;
  }
  .input-group input:focus {
    outline: none; border-color: var(--primary);
    background: white; box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
  }
  .btn-primary {
    width: 100%; padding: 0.9rem; font-size: 1rem; font-weight: 600;
    color: white; background-color: var(--primary); border: none;
    border-radius: 12px; cursor: pointer; transition: all 0.2s;
  }
  .btn-primary:hover { background-color: var(--primary-hover); }
  .error-msg {
    background: #fee2e2; color: #b91c1c; padding: 0.8rem;
    border-radius: 10px; margin-bottom: 1.2rem; font-size: 0.9rem;
    text-align: center; border: 1px solid #fecaca; font-weight: 500;
  }
  .container { max-width: 1100px; margin: 0 auto; padding: 1.5rem 1rem; }
  .header {
    display: flex; justify-content: space-between; align-items: center;
    margin-bottom: 2rem; flex-wrap: wrap; gap: 1rem;
    background: white; padding: 1.2rem 1.5rem; border-radius: 16px;
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); border: 1px solid var(--border);
  }
  .header-left { display: flex; flex-direction: column; gap: 0.5rem; width: 100%; }
  .company-header-wrap {
    margin-bottom: 0.8rem; border-bottom: 2px solid #eff6ff;
    padding-bottom: 0.8rem; width: 100%;
  }
  .header-left h2 { margin: 0 0 0.3rem 0; font-size: 1.5rem; font-weight: 700; }
  .header-left p { margin: 0; color: var(--text-muted); font-size: 0.95rem; font-weight: 500; }
  .badge {
    display: inline-flex; font-size: 0.65rem; font-weight: 800;
    padding: 0.25rem 0.6rem; border-radius: 999px; text-transform: uppercase;
    vertical-align: middle; margin-left: 0.4rem; letter-spacing: 0.05em;
  }
  .badge-admin { background: #fee2e2; color: #991b1b; }
  .badge-accounting { background: #fef3c7; color: #92400e; }
  .badge-employee { background: #e0e7ff; color: #3730a3; }
  .grid-layout {
    display: grid; grid-template-columns: 1fr; gap: 1.5rem;
  }
  @media (min-width: 768px) { .grid-layout { grid-template-columns: 1fr 1.6fr; } }
  .card {
    background: var(--card); border-radius: 16px; padding: 1.5rem;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.03); border: 1px solid var(--border);
  }
  .menu-list { display: flex; flex-direction: column; gap: 0.6rem; }
  .menu-item {
    display: flex; align-items: center; padding: 0.9rem 1.2rem;
    background: #f9fafb; border: 1px solid var(--border); border-radius: 12px;
    text-decoration: none; color: var(--text); font-weight: 600;
    font-size: 0.95rem; transition: all 0.2s;
  }
  .menu-item:hover {
    background: white; border-color: var(--primary); color: var(--primary);
    box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.1); transform: translateY(-1px);
  }
  .menu-item svg { margin-right: 0.75rem; opacity: 0.8; flex-shrink: 0; color: var(--primary); }
  .menu-divider { height: 1px; background: var(--border); margin: 0.8rem 0; }
  .info-box {
    background: #eff6ff; border-left: 4px solid var(--primary);
    padding: 0.8rem 1rem; border-radius: 0 8px 8px 0; font-size: 0.85rem;
    color: #1e3a8a; margin-bottom: 1.2rem; line-height: 1.5; font-weight: 500;
  }
  .recent-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.2rem; }
  .recent-title { margin: 0; font-size: 1.1rem; font-weight: 700; }
  .punch-list { display: flex; flex-direction: column; gap: 0.8rem; }
  .punch-card { 
    background: #f9fafb; border: 1px solid var(--border); border-radius: 12px; 
    padding: 1rem; display: flex; flex-direction: column; gap: 0.4rem; 
  }
  .punch-card-header { display: flex; justify-content: space-between; align-items: center; }
  .punch-card-date { font-size: 0.85rem; font-weight: 600; color: var(--text-muted); }
  .punch-card-detail { font-size: 0.85rem; color: var(--text-muted); display: flex; align-items: center; gap: 0.4rem; }
  .punch-type { font-weight: 800; font-size: 0.75rem; padding: 0.25rem 0.6rem; border-radius: 6px; }
  .punch-type.in { color: #15803d; background: #dcfce7; }
  .punch-type.out { color: #b91c1c; background: #fee2e2; }
  .logout-btn {
    display: inline-flex; align-items: center; gap: 0.5rem; text-decoration: none;
    color: #b91c1c; font-weight: 600; font-size: 0.9rem; padding: 0.6rem 1rem;
    border-radius: 10px; background: #fee2e2; transition: all 0.2s;
  }
  .logout-btn:hover { background: #fecaca; }
  @media (max-width: 767px) {
    .container { padding: 1rem 0.75rem; }
    .header { flex-direction: column; align-items: stretch; padding: 1rem; }
    .logout-btn { justify-content: center; width: 100%; }
  }
  #installBanner {
    display: none; position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%);
    width: 90%; max-width: 400px; background: white; padding: 1rem; border-radius: 12px;
    box-shadow: 0 10px 25px -5px rgba(0,0,0,0.2); z-index: 9999; border: 1px solid var(--border);
    align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;
  }
</style>
</head>
<body>

<?php if (!isset($_SESSION['emp_id'])): ?>
  <!-- LOGIN SCREEN -->
  <div class="login-wrapper">
    <div class="login-card">
      <div class="company-brand-center">
        <?php 
          $logoUrl = company_logo_url_checked($companyLogo);
          // Check kung valid ang image url, kung hindi, mag-fallback sa text
          if (strpos($logoUrl, 'logo.png') !== false || empty($companyLogo)): 
        ?>
          <!-- Default Icon kung walang logo -->
          <svg width="40" height="40" fill="none" stroke="var(--primary)" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
        <?php else: ?>
          <img src="<?= htmlspecialchars($logoUrl) ?>" alt="Logo" onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
          <svg style="display:none;" width="40" height="40" fill="none" stroke="var(--primary)" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
        <?php endif; ?>
        
        <span class="company-name"><?= htmlspecialchars($companyName) ?></span>
      </div>
      <h2>Attendance System</h2>
      <?php if ($error): ?><div class="error-msg"><?= htmlspecialchars($error) ?></div><?php endif; ?>
      <form method="post">
        <div class="input-group">
          <input name="emp_code" placeholder="Employee Code" required autofocus autocomplete="off">
        </div>
        <div class="input-group">
          <input name="password" type="password" placeholder="Password" required autocomplete="current-password">
        </div>
        <button name="login" value="1" class="btn-primary">Sign In</button>
      </form>
    </div>
  </div>

<?php else: ?>
  <!-- DASHBOARD SCREEN -->
  <div class="container">
    
    <div class="header">
      <div class="header-left">
        <!-- COMPANY BRAND -->
        <div class="company-header-wrap">
        <div class="company-brand">
          <?php 
            $logoUrl = company_logo_url_checked($companyLogo);
            if (strpos($logoUrl, 'logo.png') !== false || empty($companyLogo)): 
          ?>
            <svg width="32" height="32" fill="none" stroke="var(--primary)" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
          <?php else: ?>
            <img src="<?= htmlspecialchars($logoUrl) ?>" alt="Logo" onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
            <svg style="display:none;" width="32" height="32" fill="none" stroke="var(--primary)" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
          <?php endif; ?>
          <span class="company-name"><?= htmlspecialchars($companyName) ?></span>
        </div>
      </div>
        
        <h2>
          Hello, <?= htmlspecialchars($_SESSION['emp_name']) ?>
         <?php 
          $role = $_SESSION['role'] ?? 'employee';
          $badgeClass = 'badge-employee';
          if ($role === 'admin') $badgeClass = 'badge-admin';
          elseif ($role === 'accounting') $badgeClass = 'badge-accounting';
        ?>
          <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($role) ?></span>
        </h2>
        <p>ID: <strong><?= htmlspecialchars($_SESSION['emp_code']) ?></strong></p>
      </div>
      <div>
        <a href="?logout=1" class="logout-btn">
          <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
          Logout
        </a>
      </div>
    </div>

    <div class="grid-layout">
      <!-- LEFT COLUMN: MENU -->
      <div class="card" style="height: fit-content; order: 2;">
        <h3 style="margin-top:0; margin-bottom:1rem; font-size:1.1rem; font-weight:700;">Actions Menu</h3>
        <div class="info-box">
          <strong>Note:</strong> Gamitin ang fingerprint device para mag-punch kung nasa office. Kung nasa labas, gamitin ang Outside Punch.
        </div>
        <div class="menu-list">
          <?php if (($_SESSION['role'] ?? '') === 'employee'): ?>
            <a href="outside.php" class="menu-item" style="background:#eff6ff; border-color:#bfdbfe; color:#1d4ed8;">
              <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path><path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
              Outside Punch (Selfie)
            </a>
          <?php endif; ?>
         <?php if (in_array($_SESSION['role'] ?? '', ['accounting','admin'], true)): ?>
            <div class="menu-divider"></div>
            <a href="timesheet.php" class="menu-item">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                Timesheet (Monitor & Report)
            </a>
            <a href="accounting_payroll.php" class="menu-item">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                Payroll & Payslip (Accounting)
            </a>
            <?php endif; ?>
          <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
            <div class="menu-divider"></div>
            <a href="admin_monitor.php" class="menu-item">
              <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
              Live Monitor (Admin)
            </a>
            <a href="admin_employees.php" class="menu-item">
              <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
              Manage Employees (Admin)
            </a>
          <?php endif; ?>
        </div>
      </div>

      <!-- RIGHT COLUMN: RECENT PUNCHES -->
      <?php if (($_SESSION['role'] ?? '') === 'employee'): ?>
        <div class="card" style="order: 1;">
          <div class="recent-header">
            <h3 class="recent-title">Recent Punches</h3>
            <span style="font-size:0.8rem; color:var(--text-muted); font-weight:600;">Last 10 records</span>
          </div>
          <?php if (!$recent): ?>
            <div style="text-align:center; padding: 3rem 0; color:var(--text-muted);">
              <svg width="56" height="56" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" style="opacity:0.3; margin-bottom:1rem;"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
              <p style="margin:0; font-size:0.95rem; font-weight:500;">Wala pang punch record.</p>
            </div>
          <?php else: ?>
            <div class="punch-list">
              <?php foreach ($recent as $r): ?>
                <div class="punch-card">
                  <div class="punch-card-header">
                    <span class="punch-card-date"><?= htmlspecialchars(date('M d, Y', strtotime($r['server_time']))) ?> &middot; <?= htmlspecialchars(date('h:i A', strtotime($r['server_time']))) ?></span>
                    <span class="punch-type <?= $r['punch_type'] ?>"><?= strtoupper(htmlspecialchars($r['punch_type'])) ?></span>
                  </div>
                  <div class="punch-card-detail">
                    <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="opacity:0.6;"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                    <?php if ($r['mode'] === 'outside'): ?>
                      Outside Punch (GPS)
                    <?php else: ?>
                      Office Punch (<?= ucfirst(htmlspecialchars($r['verify_mode'] ?? 'fingerprint')) ?>)
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      
      <?php if (($_SESSION['role'] ?? '') !== 'employee'): ?>
        <div class="card" style="order: 1; display:flex; align-items:center; justify-content:center;">
           <div style="text-align:center; padding: 3rem 1rem; color:var(--text-muted);">
              <div style="background:#eff6ff; width:80px; height:80px; border-radius:50%; display:flex; align-items:center; justify-content:center; margin: 0 auto 1.5rem auto;">
                <svg width="40" height="40" fill="none" stroke="var(--primary)" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
              </div>
              <h3 style="margin-bottom: 0.5rem; color: var(--text); font-size:1.3rem;">Welcome to the System</h3>
              <p style="margin:0; font-size:0.95rem; max-width:300px; margin: 0 auto; line-height:1.5;">Gamitin ang menu sa kaliwa para sa Timesheet, Payroll, Live Monitor, at Manage Employees.</p>
           </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<!-- PWA INSTALL BANNER -->
<div id="installBanner">
  <div style="display: flex; align-items: center; gap: 0.8rem;">
    <img src="icons/icon-192.png" alt="Icon" style="width: 40px; height: 40px; border-radius: 8px;">
    <div>
      <strong style="display: block; font-size: 0.95rem; color: #111827;">Install App</strong>
      <span style="font-size: 0.8rem; color: #6b7280;">Gamitin ang system nang mas mabilis</span>
    </div>
  </div>
  <div style="display: flex; gap: 0.5rem;">
    <button id="installBtn" style="padding: 0.5rem 1rem; background: var(--primary); color: white; border: none; border-radius: 6px; font-weight: 600; font-size: 0.85rem; cursor: pointer;">Install</button>
    <button id="closeBanner" style="padding: 0.5rem; background: transparent; border: none; color: var(--text-muted); cursor: pointer;">
      <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"></path></svg>
    </button>
  </div>
</div>

<script>
  let deferredPrompt;
  const installBanner = document.getElementById('installBanner');
  const installBtn = document.getElementById('installBtn');
  const closeBanner = document.getElementById('closeBanner');

  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    if (!localStorage.getItem('pwaBannerDismissed')) {
      installBanner.style.display = 'flex';
    }
  });

  installBtn.addEventListener('click', async () => {
    if (!deferredPrompt) return;
    deferredPrompt.prompt();
    await deferredPrompt.userChoice;
    deferredPrompt = null;
    installBanner.style.display = 'none';
  });

  closeBanner.addEventListener('click', () => {
    installBanner.style.display = 'none';
    localStorage.setItem('pwaBannerDismissed', 'true');
  });

  if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true) {
    installBanner.style.display = 'none';
  }

  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register('sw.js');
    });
  }
</script>
</body>
</html>