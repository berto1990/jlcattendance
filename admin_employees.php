<?php
// admin_employees.php — admin only
require 'auth.php';
require_admin();

$msg = null;
$err = null;

// CREATE EMPLOYEE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create'])) {
    csrf_check();
    $empCode  = trim($_POST['emp_code'] ?? '');
    $name     = trim($_POST['full_name'] ?? '');
    $company  = trim($_POST['company'] ?? '');
    $pass     = $_POST['password'] ?? '';
    $role     = in_array($_POST['role'] ?? '', ['employee','accounting','admin'], true)
             ? $_POST['role'] : 'employee';
    $deviceId = trim($_POST['device_user_id'] ?? '');
    if ($deviceId === '') $deviceId = null;

    $logoName = null;
    if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['company_logo']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg','jpeg','png','gif'])) {
            $logoName = 'logo_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (!is_dir(__DIR__ . '/uploads')) mkdir(__DIR__ . '/uploads', 0775, true);
            move_uploaded_file($_FILES['company_logo']['tmp_name'], __DIR__ . '/uploads/' . $logoName);
        }
    }

    if ($empCode === '' || $name === '' || strlen($pass) < 6) {
        $err = 'Kailangan ang employee code, full name, at password na hindi bababa sa 6 characters.';
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO employees (emp_code, device_user_id, full_name, company, company_logo, password_hash, role, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, 1)
            ");
            $stmt->execute([$empCode, $deviceId, $name, $company, $logoName, password_hash($pass, PASSWORD_DEFAULT), $role]);
            
            if ($logoName && $company !== '') {
                $pdo->prepare("UPDATE employees SET company_logo = ? WHERE company = ?")->execute([$logoName, $company]);
            }

            $msg = "Na-create ang employee: $empCode ($name)";
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $err = 'Existing na ang employee code o device user id na iyan.';
            } else {
                $err = 'Error: ' . $e->getMessage();
            }
        }
    }
}

// EDIT EMPLOYEE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit'])) {
    csrf_check();
    $id       = (int)($_POST['id'] ?? 0);
    $empCode  = trim($_POST['emp_code'] ?? '');
    $name     = trim($_POST['full_name'] ?? '');
    $company  = trim($_POST['company'] ?? '');
    $role     = in_array($_POST['role'] ?? '', ['employee','accounting','admin'], true)
              ? $_POST['role'] : 'employee';
    $deviceId = trim($_POST['device_user_id'] ?? '');
    if ($deviceId === '') $deviceId = null;

    if ($id <= 0) {
        $err = 'Invalid employee ID.';
    } elseif ($empCode === '' || $name === '') {
        $err = 'Kailangan ang employee code at full name.';
    } else {
        try {
            $stmtOld = $pdo->prepare("SELECT company, company_logo FROM employees WHERE id = ?");
            $stmtOld->execute([$id]);
            $oldData = $stmtOld->fetch();
            $oldLogo = $oldData['company_logo'] ?? null;

            $logoName = $oldLogo;
            if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['company_logo']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg','jpeg','png','gif'])) {
                    $logoName = 'logo_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    if (!is_dir(__DIR__ . '/uploads')) mkdir(__DIR__ . '/uploads', 0775, true);
                    move_uploaded_file($_FILES['company_logo']['tmp_name'], __DIR__ . '/uploads/' . $logoName);
                    
                    if ($oldLogo && file_exists(__DIR__ . '/uploads/' . $oldLogo)) {
                        unlink(__DIR__ . '/uploads/' . $oldLogo);
                    }
                }
            }

            $stmt = $pdo->prepare("
                UPDATE employees
                SET emp_code = ?, device_user_id = ?, full_name = ?, company = ?, company_logo = ?, role = ?
                WHERE id = ?
            ");
            $stmt->execute([$empCode, $deviceId, $name, $company, $logoName, $role, $id]);

            if ($logoName && $company !== '') {
                $pdo->prepare("UPDATE employees SET company_logo = ? WHERE company = ?")->execute([$logoName, $company]);
            }

            $msg = "Na-update ang employee: $empCode ($name)";

            if ($id === (int)$_SESSION['emp_id']) {
                $_SESSION['role'] = $role;
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $err = 'Existing na ang employee code o device user id na iyan.';
            } else {
                $err = 'Error: ' . $e->getMessage();
            }
        }
    }
}

// TOGGLE ACTIVE/INACTIVE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle'])) {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    if ($id && $id !== (int)$_SESSION['emp_id']) {
        $pdo->prepare("UPDATE employees SET is_active = 1 - is_active WHERE id = ?")->execute([$id]);
        $msg = 'Na-update ang status.';
    } else {
        $err = 'Hindi mo pwedeng i-deactivate ang sarili mo.';
    }
}

// RESET PASSWORD
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_pw'])) {
    csrf_check();
    $id   = (int)($_POST['id'] ?? 0);
    $pass = $_POST['new_password'] ?? '';
    if ($id && strlen($pass) >= 6) {
        $pdo->prepare("UPDATE employees SET password_hash = ? WHERE id = ?")
            ->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
        $msg = 'Na-reset ang password.';
    } else {
        $err = 'Password masyadong maikli (min 6).';
    }
}

// DELETE EMPLOYEE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    
    if ($id === (int)$_SESSION['emp_id']) {
        $err = 'Hindi mo pwedeng i-delete ang sariling account!';
    } elseif ($id) {
        try {
            $stmtOld = $pdo->prepare("SELECT company_logo FROM employees WHERE id = ?");
            $stmtOld->execute([$id]);
            $oldLogo = $stmtOld->fetchColumn();

            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM attendance WHERE employee_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM employees WHERE id = ?")->execute([$id]);
            $pdo->commit();

            if ($oldLogo && file_exists(__DIR__ . '/uploads/' . $oldLogo)) {
                unlink(__DIR__ . '/uploads/' . $oldLogo);
            }

            $msg = 'Matagumpay na na-delete ang employee at ang mga attendance records niya.';
        } catch (PDOException $e) {
            $pdo->rollBack();
            $err = 'Error sa pag-delete: ' . $e->getMessage();
        }
    }
}

// SEARCH
$search = trim($_GET['search'] ?? '');
$sql = "SELECT id, emp_code, device_user_id, full_name, company, company_logo, role, is_active, created_at FROM employees";
$params = [];
if ($search !== '') {
    $sql .= " WHERE emp_code LIKE ? OR full_name LIKE ? OR device_user_id LIKE ? OR company LIKE ?";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
$sql .= " ORDER BY emp_code ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$employees = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Manage Employees (Admin)</title>
<style>
  :root {
    --primary: #2563eb; --primary-hover: #1d4ed8; --bg: #f3f4f6;
    --card: #ffffff; --text: #111827; --text-muted: #6b7280; --border: #e5e7eb;
    --danger: #dc2626; --danger-hover: #b91c1c; --success: #16a34a;
    --edit: #d97706; --edit-hover: #b45309;
  }
  * { box-sizing: border-box; }
  
  /* FULL HEIGHT LAYOUT PARA HINDI MAG SCROLL ANG BUONG PAGE */
  html, body { margin: 0; padding: 0; height: 100%; }
  body { font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; background: var(--bg); color: var(--text); display: flex; flex-direction: column; }

  .container { max-width: 1100px; margin: 0 auto; width: 100%; display: flex; flex-direction: column; height: 100%; padding: 1.5rem 1rem; }

  .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; flex-wrap: wrap; gap: 1rem; flex-shrink: 0; }
  .header h2 { margin: 0; font-size: 1.5rem; display: flex; align-items: center; gap: 0.5rem; }
  .badge-admin { font-size: 0.7rem; background: #fee2e2; color: #991b1b; padding: 0.2rem 0.6rem; border-radius: 999px; text-transform: uppercase; font-weight: 700; letter-spacing: 0.05em; }
  
  .btn-back { display: inline-flex; align-items: center; gap: 0.4rem; text-decoration: none; color: var(--text-muted); font-weight: 600; font-size: 0.9rem; padding: 0.5rem 1rem; border-radius: 8px; background: white; border: 1px solid var(--border); transition: all 0.2s; }
  .btn-back:hover { color: var(--primary); border-color: var(--primary); }

  /* ALERTS */
  .alert-area { flex-shrink: 0; margin-bottom: 1rem; }
  .msg { background: #dcfce7; color: var(--success); padding: 0.8rem; border-radius: 8px; margin-bottom: 1rem; font-weight: 600; border: 1px solid #bbf7d0; }
  .err { background: #fee2e2; color: var(--danger); padding: 0.8rem; border-radius: 8px; margin-bottom: 1rem; font-weight: 600; border: 1px solid #fecaca; }

  /* FORM AREA (NAKA-STICKY) */
  .top-cards {
    flex-shrink: 0;
    display: flex;
    flex-direction: column;
    gap: 1rem;
    margin-bottom: 1rem;
    z-index: 10;
  }
  
  @media (min-width: 1024px) {
    .top-cards { position: sticky; top: 0; padding-top: 0.5rem; background: var(--bg); }
  }

  .card { background: var(--card); border-radius: 12px; padding: 1.5rem; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); border: 1px solid var(--border); }
  
  /* CREATE FORM */
  .form-header { margin-top: 0; margin-bottom: 1rem; font-size: 1.1rem; color: var(--text); display: flex; align-items: center; gap: 0.5rem; }
  .grid { display: grid; grid-template-columns: 1fr; gap: 0.8rem; margin-bottom: 1rem; }
  @media (min-width: 768px) { .grid { grid-template-columns: repeat(4, 1fr); } }
  
  .input-group { display: flex; flex-direction: column; gap: 0.3rem; }
  .input-group label { font-size: 0.75rem; font-weight: 600; color: var(--text-muted); }
  .input-group input, .input-group select { padding: 0.6rem 0.8rem; font-size: 0.9rem; border: 1px solid var(--border); border-radius: 8px; width: 100%; transition: border 0.2s; background-color: white; }
  .input-group input:focus, .input-group select:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1); }
  
  .btn { padding: 0.6rem 1rem; font-size: 0.9rem; font-weight: 600; border-radius: 8px; cursor: pointer; border: none; text-align: center; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 0.4rem; transition: background 0.2s; }
  .btn-primary { background: var(--primary); color: white; }
  .btn-primary:hover { background: var(--primary-hover); }

  /* SEARCH BAR */
  .toolbar { display: flex; gap: 0.5rem; flex-wrap: wrap; margin-bottom: 0; }
  .toolbar form { display: flex; width: 100%; gap: 0.5rem; flex-wrap: wrap; }
  .toolbar input { flex: 1; padding: 0.6rem 1rem; border-radius: 8px; border: 1px solid var(--border); min-width: 200px; font-size: 0.9rem; background-color: white; }
  .toolbar input:focus { outline: none; border-color: var(--primary); }

  /* LIST AREA (ITO ANG MAG-SCROLL) */
  .list-card { 
    flex: 1; 
    display: flex; 
    flex-direction: column; 
    min-height: 0; /* Importante para gumana ang scroll sa loob */
    padding: 0; /* Tanggalin ang padding sa card */
    overflow: hidden;
  }
  
  .list-scroll-area {
    flex: 1;
    overflow-y: auto;
    padding: 1.5rem;
  }

  .emp-list { display: flex; flex-direction: column; gap: 0.8rem; }
  
  .emp-item {
    background: white;
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 1rem;
    display: flex;
    flex-direction: column;
    gap: 1rem;
    transition: border-color 0.2s, box-shadow 0.2s;
  }
  .emp-item:hover { border-color: #cbd5e1; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); }
  
  .emp-main { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 1rem; }
  .emp-info { display: flex; gap: 1rem; align-items: center; }
  
  .emp-logo { width: 48px; height: 48px; object-fit: contain; border-radius: 8px; background: #f3f4f6; border: 1px solid var(--border); padding: 4px; flex-shrink: 0; }
  .emp-logo-placeholder { width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; background: #f3f4f6; border-radius: 8px; color: #9ca3af; font-size: 1.2rem; flex-shrink: 0; border: 1px solid var(--border);}
  
  .emp-details { display: flex; flex-direction: column; gap: 0.2rem; }
  .emp-name { font-weight: 700; font-size: 1.05rem; color: var(--text); display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; }
  .emp-sub { font-size: 0.85rem; color: var(--text-muted); }
  .emp-company { font-size: 0.8rem; color: var(--primary); font-weight: 600; background: #eff6ff; padding: 0.1rem 0.5rem; border-radius: 4px; display: inline-block; margin-top: 0.2rem; }
  
  .emp-status { display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap; }
  .badge { font-size: 0.7rem; font-weight: 700; padding: 0.25rem 0.6rem; border-radius: 999px; text-transform: uppercase; letter-spacing: 0.05em; }
  .badge-admin { background: #fee2e2; color: #991b1b; }
  .badge-accounting { background: #fef3c7; color: #92400e; }
  .badge-employee { background: #e0e7ff; color: #3730a3; }
  .badge-active { background: #dcfce7; color: #166534; }
  .badge-inactive { background: #f3f4f6; color: #6b7280; }

  .emp-actions {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
    padding-top: 1rem;
    border-top: 1px dashed var(--border);
    align-items: center;
  }
  
  .btn-sm { padding: 0.4rem 0.6rem; font-size: 0.8rem; border-radius: 6px; font-weight: 600; }
  .btn-danger { background: var(--danger); color: white; }
  .btn-danger:hover { background: var(--danger-hover); }
  .btn-gray { background: #6b7280; color: white; }
  .btn-gray:hover { background: #4b5563; }
  .btn-edit { background: var(--edit); color: white; }
  .btn-edit:hover { background: var(--edit-hover); }
  
  .input-inline-group { display: flex; gap: 2px; align-items: center; background: #f9fafb; padding: 0.2rem; border-radius: 6px; border: 1px solid var(--border); }
  .input-inline { width: 100px; padding: 0.4rem; font-size: 0.8rem; border: 1px solid transparent; border-radius: 4px; background: transparent; }
  .input-inline:focus { background: white; border-color: var(--primary); outline: none; }

  /* EDIT MODAL */
  .modal-backdrop {
    display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5);
    z-index: 999; align-items: center; justify-content: center; padding: 1rem;
    backdrop-filter: blur(2px);
  }
  .modal-backdrop.show { display: flex; }
  .modal {
    background: white; border-radius: 14px; width: 100%; max-width: 480px;
    box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); overflow: hidden;
    animation: modalIn 0.2s ease-out;
  }
  @keyframes modalIn { from { opacity: 0; transform: translateY(10px) scale(0.98); } to { opacity: 1; transform: translateY(0) scale(1); } }
  .modal-head {
    padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--border);
    display: flex; justify-content: space-between; align-items: center;
  }
  .modal-head h3 { margin: 0; font-size: 1.1rem; }
  .modal-close {
    background: none; border: none; cursor: pointer; padding: 0.4rem;
    border-radius: 6px; color: var(--text-muted); line-height: 1; transition: background 0.2s;
  }
  .modal-close:hover { background: #f3f4f6; color: var(--text); }
  .modal-body { padding: 1.25rem 1.5rem; display: flex; flex-direction: column; gap: 0.9rem; }
  .modal-foot {
    padding: 1rem 1.5rem; border-top: 1px solid var(--border);
    display: flex; gap: 0.5rem; justify-content: flex-end; background: #fafafa;
  }
  .btn-cancel { background: #e5e7eb; color: #374151; }
  .btn-cancel:hover { background: #d1d5db; }

  /* RESPONSIVE */
  @media (max-width: 768px) {
    .container { padding: 1rem 0.75rem; }
    .header h2 { font-size: 1.25rem; }
    .top-cards { position: static; padding-top: 0; }
    .emp-actions { flex-direction: column; align-items: stretch; }
    .input-inline-group { width: 100%; }
    .input-inline { flex: 1; }
    .list-card { min-height: auto; overflow: visible; }
    .list-scroll-area { padding: 1rem; overflow: visible; }
    .card { padding: 1.2rem; }
  }
</style>
</head>
<body>
<div class="container">
  <div class="header">
    <h2>Manage Employees <span class="badge badge-admin">Admin</span></h2>
    <a href="index.php" class="btn-back">
      <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
      Back
    </a>
  </div>

  <div class="alert-area">
    <?php if ($msg): ?><div class="msg"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="err"><?= htmlspecialchars($err) ?></div><?php endif; ?>
  </div>

  <div class="top-cards">
    <!-- CREATE FORM -->
    <div class="card">
      <h3 class="form-header">
        <svg width="20" height="20" fill="none" stroke="var(--primary)" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path></svg>
        Add New Employee
      </h3>
      <form method="post" autocomplete="off" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="text" style="display:none;" autocomplete="username">
        <input type="password" style="display:none;" autocomplete="current-password">

        <div class="grid">
          <div class="input-group">
            <label>Employee Code</label>
            <input name="emp_code" placeholder="EMP001" required autocomplete="off">
          </div>
          <div class="input-group">
            <label>Device User ID <span style="font-weight:normal; font-size:0.7rem;">(Optional)</span></label>
            <input name="device_user_id" placeholder="1001" autocomplete="off">
          </div>
          <div class="input-group">
            <label>Full Name</label>
            <input name="full_name" placeholder="Juan Dela Cruz" required autocomplete="off">
          </div>
          <div class="input-group">
            <label>Company / Agency</label>
            <input name="company" placeholder="ABC Corp" autocomplete="off">
          </div>
          <div class="input-group">
            <label>Company Logo <span style="font-weight:normal; font-size:0.7rem;">(Optional)</span></label>
            <input type="file" name="company_logo" accept="image/*" style="padding: 0.4rem;">
          </div>
          <div class="input-group">
            <label>Password (min 6)</label>
            <input name="password" type="text" placeholder="••••••" required minlength="6" autocomplete="new-password" style="-webkit-text-security: disc; text-security: disc;">
          </div>
          <div class="input-group">
            <label>Role</label>
            <select name="role">
              <option value="employee">Employee</option>
              <option value="accounting">Accounting</option>
              <option value="admin">Admin</option>
            </select>
          </div>
          <div class="input-group" style="justify-content: flex-end;">
            <button name="create" value="1" class="btn btn-primary" style="width: 100%;">
              <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"></path></svg>
              Create
            </button>
          </div>
        </div>
      </form>
    </div>

    <!-- SEARCH BAR -->
    <div class="card" style="padding: 1rem;">
      <div class="toolbar">
        <form method="get" autocomplete="off">
          <input name="search" placeholder="Search by code, name, company, or device ID..." value="<?= htmlspecialchars($search) ?>" autocomplete="off">
          <div style="display:flex; gap:0.5rem;">
            <button class="btn btn-primary">Search</button>
            <?php if ($search): ?>
              <a href="admin_employees.php" class="btn btn-gray" style="background:#e5e7eb; color:#374151;">Clear</a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- LIST AREA (ITO ANG MAY SCROLL) -->
  <div class="card list-card">
    <div class="list-scroll-area">
      <div class="emp-list">
        <?php foreach ($employees as $e): 
          $roleClass = 'badge-employee';
          if ($e['role'] === 'admin') $roleClass = 'badge-admin';
          elseif ($e['role'] === 'accounting') $roleClass = 'badge-accounting';
        ?>
          <div class="emp-item">
            
            <div class="emp-main">
              <div class="emp-info">
                <?php if ($e['company_logo']): ?>
                  <img src="uploads/<?= htmlspecialchars($e['company_logo']) ?>" class="emp-logo" alt="Logo">
                <?php else: ?>
                  <div class="emp-logo-placeholder">🏢</div>
                <?php endif; ?>
                
                <div class="emp-details">
                  <div class="emp-name">
                    <?= htmlspecialchars($e['full_name']) ?>
                    <span class="badge <?= $roleClass ?>"><?= htmlspecialchars($e['role']) ?></span>
                  </div>
                  <div class="emp-sub">
                    Code: <strong><?= htmlspecialchars($e['emp_code']) ?></strong>
                    <?= $e['device_user_id'] ? ' &middot; Device ID: '.htmlspecialchars($e['device_user_id']) : '' ?>
                  </div>
                  <?php if ($e['company']): ?>
                    <div><span class="emp-company">🏢 <?= htmlspecialchars($e['company']) ?></span></div>
                  <?php endif; ?>
                </div>
              </div>

              <div class="emp-status">
                <?php if ($e['is_active']): ?>
                  <span class="badge badge-active">Active</span>
                <?php else: ?>
                  <span class="badge badge-inactive">Inactive</span>
                <?php endif; ?>
              </div>
            </div>

            <div class="emp-actions">
              <button type="button" class="btn btn-sm btn-edit"
                data-id="<?= (int)$e['id'] ?>"
                data-code="<?= htmlspecialchars($e['emp_code']) ?>"
                data-name="<?= htmlspecialchars($e['full_name']) ?>"
                data-company="<?= htmlspecialchars($e['company'] ?? '') ?>"
                data-device="<?= htmlspecialchars($e['device_user_id'] ?? '') ?>"
                data-role="<?= htmlspecialchars($e['role']) ?>"
                onclick="openEdit(this)">
                <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                Edit
              </button>

              <form method="post" style="margin:0;">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                <button class="btn btn-sm btn-gray" name="toggle" value="1" title="Activate/Deactivate">
                  <?= $e['is_active'] ? 'Deactivate' : 'Activate' ?>
                </button>
              </form>

              <form method="post" style="margin:0;" onsubmit="return confirm('Reset password?');" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                <div class="input-inline-group">
                  <input name="new_password" type="text" placeholder="new pass" required minlength="6" class="input-inline" autocomplete="new-password" style="-webkit-text-security: disc;">
                  <button class="btn btn-sm btn-gray" name="reset_pw" value="1" title="Reset Password" style="background:#e5e7eb; color:#374151;">Reset</button>
                </div>
              </form>

              <form method="post" style="margin:0; margin-left: auto;" onsubmit="return confirm('Sigurado ka bang gusto mong i-delete si <?= htmlspecialchars($e['full_name']) ?>? Mabubura lahat ng attendance records niya.');">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                <button class="btn btn-sm btn-danger" name="delete" value="1" title="Delete Employee"
                  <?= $e['id'] === $_SESSION['emp_id'] ? 'disabled style="opacity:0.5; cursor:not-allowed;"' : '' ?>>
                  <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                  Delete
                </button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
        
        <?php if (!$employees): ?>
          <div style="text-align:center; padding: 3rem; color: var(--text-muted);">
            <p style="margin:0;">Walang nahanap na employee.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- EDIT MODAL -->
<div class="modal-backdrop" id="editModal">
  <div class="modal">
    <div class="modal-head">
      <h3>Edit Employee</h3>
      <button type="button" class="modal-close" onclick="closeEdit()" aria-label="Close">
        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"></path></svg>
      </button>
    </div>
    <form method="post" autocomplete="off" id="editForm" enctype="multipart/form-data">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="id" id="edit_id">
      <div class="modal-body">
        <div class="input-group">
          <label>Employee Code (Web Login)</label>
          <input name="emp_code" id="edit_code" required autocomplete="off">
        </div>
        <div class="input-group">
          <label>Device User ID (ZKTeco PIN) <span style="font-weight:normal; font-size:0.7rem;">(Optional)</span></label>
          <input name="device_user_id" id="edit_device" autocomplete="off">
        </div>
        <div class="input-group">
          <label>Full Name</label>
          <input name="full_name" id="edit_name" required autocomplete="off">
        </div>
        <div class="input-group">
          <label>Company / Agency</label>
          <input name="company" id="edit_company" autocomplete="off">
        </div>
        <div class="input-group">
          <label>Change Logo <span style="font-weight:normal; font-size:0.7rem;">(Iwanang blangko kung hindi papalitan)</span></label>
          <input type="file" name="company_logo" accept="image/*">
        </div>
        <div class="input-group">
          <label>Role</label>
          <select name="role" id="edit_role">
            <option value="employee">Employee</option>
            <option value="accounting">Accounting</option>
            <option value="admin">Admin</option>
          </select>
        </div>
        <p style="margin:0; font-size:0.8rem; color:var(--text-muted);">
          💡 Para baguhin ang password, gamitin ang <strong>Reset</strong> button sa listahan.
        </p>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-cancel" onclick="closeEdit()">Cancel</button>
        <button type="submit" name="edit" value="1" class="btn btn-edit">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEdit(btn) {
  document.getElementById('edit_id').value      = btn.dataset.id;
  document.getElementById('edit_code').value    = btn.dataset.code;
  document.getElementById('edit_device').value  = btn.dataset.device;
  document.getElementById('edit_name').value    = btn.dataset.name;
  document.getElementById('edit_company').value = btn.dataset.company;
  document.getElementById('edit_role').value    = btn.dataset.role;
  document.getElementById('editModal').classList.add('show');
  setTimeout(() => document.getElementById('edit_code').focus(), 50);
}

function closeEdit() {
  document.getElementById('editModal').classList.remove('show');
}

// Close on backdrop click
document.getElementById('editModal').addEventListener('click', e => {
  if (e.target.id === 'editModal') closeEdit();
});

// Close on ESC
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') closeEdit();
});
</script>

</body>
</html>