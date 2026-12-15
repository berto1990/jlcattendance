<?php
// outside.php — mobile selfie + GPS
require 'auth.php';
require_login();

// BLOCK ADMIN AT ACCOUNTING
if (($_SESSION['role'] ?? '') !== 'employee') {
    header('Location: index.php');
    exit;
}

// Kunin ang company info mula sa session
$companyName = $_SESSION['company_name'] ?? 'Attendance System';
$companyLogo = $_SESSION['company_logo'] ?? 'logo.png';

$nonce = bin2hex(random_bytes(16));
$_SESSION['selfie_nonce']      = $nonce;
$_SESSION['selfie_nonce_time'] = time();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
<title>Outside Punch — <?= htmlspecialchars($companyName) ?></title>
<style>
  :root {
    --primary: #2563eb;
    --primary-hover: #1d4ed8;
    --success: #16a34a;
    --success-bg: #dcfce7;
    --danger: #dc2626;
    --danger-bg: #fee2e2;
    --bg: #f3f4f6;
    --card: #ffffff;
    --text: #111827;
    --text-muted: #6b7280;
    --in: #16a34a;
    --in-hover: #15803d;
    --out: #dc2626;
    --out-hover: #b91c1c;
  }
  * { box-sizing: border-box; }
  body {
    font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    background-color: var(--bg);
    color: var(--text);
    margin: 0;
    padding: 1.5rem 1rem;
    display: flex;
    flex-direction: column;
    align-items: center;
    min-height: 100vh;
  }
  .company-brand {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    margin-bottom: 0.8rem;
  }
  .company-brand img {
    height: 32px;
    width: auto;
    object-fit: contain;
    border-radius: 4px;
  }
  .company-brand .company-name {
    font-weight: 800;
    font-size: 1.05rem;
    color: #1e3a8a;
  }
  .header { text-align: center; margin-bottom: 1rem; width: 100%; max-width: 400px; }
  .header h2 { margin: 0 0 0.3rem 0; font-size: 1.4rem; font-weight: 700; color: var(--text); }
  .header p { margin: 0; font-size: 0.95rem; color: var(--text-muted); font-weight: 500; }
  .card {
    background: var(--card);
    padding: 1rem;
    border-radius: 16px;
    box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05);
    width: 100%;
    max-width: 400px;
    display: flex;
    flex-direction: column;
    align-items: center;
  }
  .location-box {
    width: 100%;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 0.6rem 0.8rem;
    margin-bottom: 0.8rem;
    font-size: 0.85rem;
    display: flex;
    align-items: flex-start;
    gap: 0.5rem;
    color: #334155;
  }
  .location-box svg { flex-shrink: 0; margin-top: 2px; color: #64748b; }
  .loc-text { font-weight: 600; line-height: 1.3; }
  .loc-coords { font-size: 0.7rem; color: #94a3b8; display: block; margin-top: 2px; }
  .video-container {
    width: 100%;
    border-radius: 12px;
    overflow: hidden;
    background: #000;
    position: relative;
    aspect-ratio: 3/4;
    margin-bottom: 1rem;
  }
  video { width: 100%; height: 100%; object-fit: cover; }
  .btn-row { display: flex; gap: 0.75rem; width: 100%; }
  button {
    flex: 1; padding: 1rem; font-size: 1rem; font-weight: 600; color: white;
    border: none; border-radius: 12px; cursor: pointer; transition: all 0.2s;
    display: flex; justify-content: center; align-items: center; gap: 0.5rem;
  }
  button:hover:not(:disabled) { filter: brightness(1.1); }
  button:active:not(:disabled) { transform: scale(0.98); }
  button:disabled { background-color: #9ca3af; cursor: not-allowed; opacity: 0.8; }
  #btn-in  { background-color: var(--in); }
  #btn-in:hover:not(:disabled)  { background-color: var(--in-hover); }
  #btn-out { background-color: var(--out); }
  #btn-out:hover:not(:disabled) { background-color: var(--out-hover); }
  .msg-box {
    margin-top: 1rem; padding: 0.8rem; border-radius: 10px; font-size: 0.9rem;
    font-weight: 500; text-align: center; display: none; width: 100%;
  }
  .msg-box.ok { display: block; background-color: var(--success-bg); color: var(--success); border: 1px solid #bbf7d0; }
  .msg-box.err { display: block; background-color: var(--danger-bg); color: var(--danger); border: 1px solid #fecaca; }
  .back-link {
    margin-top: 1.5rem; text-decoration: none; color: var(--text-muted); font-size: 0.9rem;
    font-weight: 500; display: flex; align-items: center; gap: 0.4rem; transition: color 0.2s;
  }
  .back-link:hover { color: var(--text); }
  .spinner {
    display: none; width: 18px; height: 18px; border: 2px solid rgba(255,255,255,0.3);
    border-radius: 50%; border-top-color: #fff; animation: spin 0.8s linear infinite;
  }
  @keyframes spin { to { transform: rotate(360deg); } }
</style>
</head>
<body>

  <div class="header">
    <!-- COMPANY BRAND (Magkatabi) -->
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
    <h2>Outside Punch</h2>
    <p>Hi, <strong><?= htmlspecialchars($_SESSION['emp_name']) ?></strong></p>
  </div>

  <div class="card">
    <div class="location-box">
      <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
      <div>
        <span class="loc-text" id="live-loc">Hinahanap ang lokasyon...</span>
        <span class="loc-coords" id="live-coords"></span>
      </div>
    </div>

    <div class="video-container">
      <video id="vid" autoplay muted playsinline></video>
    </div>
    <canvas id="cv" style="display:none"></canvas>
    
    <div class="btn-row">
      <button id="btn-in" onclick="doPunch('in')">
        <span class="spinner" id="spinner-in"></span>
        <span id="text-in">Punch IN</span>
      </button>
      <button id="btn-out" onclick="doPunch('out')">
        <span class="spinner" id="spinner-out"></span>
        <span id="text-out">Punch OUT</span>
      </button>
    </div>

    <div id="msg" class="msg-box"></div>
  </div>

  <a href="index.php" class="back-link">
    <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
    Back to Dashboard
  </a>

<script>
const NONCE = <?= json_encode($nonce) ?>;
const vid = document.getElementById('vid');
const cv  = document.getElementById('cv');
const msg = document.getElementById('msg');
const btnIn  = document.getElementById('btn-in');
const btnOut = document.getElementById('btn-out');
const spinnerIn  = document.getElementById('spinner-in');
const spinnerOut = document.getElementById('spinner-out');
const textIn  = document.getElementById('text-in');
const textOut = document.getElementById('text-out');
const liveLoc = document.getElementById('live-loc');
const liveCoords = document.getElementById('live-coords');

async function initCamera() {
  try {
    const stream = await navigator.mediaDevices.getUserMedia({ 
      video: { facingMode: 'user' } 
    });
    vid.srcObject = stream;
  } catch (err) {
    showMsg('Camera error: ' + err.message, 'err');
  }
}

function getPosition() {
  return new Promise((resolve, reject) => {
    if (!navigator.geolocation) return reject(new Error('Walang geolocation support ang browser.'));
    navigator.geolocation.getCurrentPosition(resolve, reject, {
      enableHighAccuracy: true, timeout: 15000
    });
  });
}

async function updateLiveLocation() {
  try {
    const pos = await getPosition();
    const lat = pos.coords.latitude;
    const lng = pos.coords.longitude;
    
    liveCoords.textContent = `GPS: ${lat.toFixed(5)}, ${lng.toFixed(5)}`;

    const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}&zoom=18`, {
        headers: { 'User-Agent': 'AttendanceSystem/1.0' }
    });
    const data = await res.json();
    
    if (data && data.display_name) {
        const parts = data.display_name.split(',');
        liveLoc.textContent = parts.slice(0, 2).join(',').trim(); 
    } else if (data && data.name) {
        liveLoc.textContent = data.name;
    } else {
        liveLoc.textContent = 'Lokasyon nakuha (Walang pangalan)';
    }
  } catch (err) {
    liveLoc.textContent = 'Hindi makuha ang lokasyon. I-on ang GPS.';
    liveLoc.style.color = '#dc2626';
  }
}

function showMsg(text, type) {
  msg.textContent = text;
  msg.className = 'msg-box ' + type;
}

function setLoading(isLoading, type) {
  if (isLoading) {
    btnIn.disabled  = true;
    btnOut.disabled = true;
    if (type === 'in')  spinnerIn.style.display  = 'block';
    if (type === 'out') spinnerOut.style.display = 'block';
  } else {
    btnIn.disabled  = false;
    btnOut.disabled = false;
    spinnerIn.style.display  = 'none';
    spinnerOut.style.display = 'none';
    textIn.textContent  = 'Punch IN';
    textOut.textContent = 'Punch OUT';
  }
}

async function doPunch(type) {
  msg.className = 'msg-box';
  setLoading(true, type);

  try {
    if (type === 'in')  textIn.textContent  = 'Kumukuha ng lokasyon...';
    if (type === 'out') textOut.textContent = 'Kumukuha ng lokasyon...';

    const pos = await getPosition();
    const lat = pos.coords.latitude;
    const lng = pos.coords.longitude;

    if (type === 'in')  textIn.textContent  = 'Kinukuha ang selfie...';
    if (type === 'out') textOut.textContent = 'Kinukuha ang selfie...';

    cv.width  = vid.videoWidth;
    cv.height = vid.videoHeight;
    cv.getContext('2d').drawImage(vid, 0, 0);
    const dataUrl = cv.toDataURL('image/jpeg', 0.8);

    if (type === 'in')  textIn.textContent  = 'Nagpapadala...';
    if (type === 'out') textOut.textContent = 'Nagpapadala...';

    const fd = new FormData();
    fd.append('lat', lat);
    fd.append('lng', lng);
    fd.append('selfie', dataUrl);
    fd.append('nonce', NONCE);
    fd.append('punch_type', type);

    const res  = await fetch('api/punch_outside.php', { method: 'POST', body: fd });
    const data = await res.json();
    
    if (data.ok) {
      showMsg(`✔ ${data.punch_type.toUpperCase()} recorded at ${data.time}`, 'ok');
      if (type === 'in')  textIn.textContent  = 'Success!';
      if (type === 'out') textOut.textContent = 'Success!';
      btnIn.disabled  = true;
      btnOut.disabled = true;
    } else {
      showMsg('✖ ' + (data.msg || 'Failed to punch'), 'err');
      setLoading(false);
    }
  } catch (e) {
    showMsg('Error: ' + e.message, 'err');
    setLoading(false);
  } finally {
    spinnerIn.style.display  = 'none';
    spinnerOut.style.display = 'none';
  }
}

initCamera();
updateLiveLocation();
</script>
</body>
</html>