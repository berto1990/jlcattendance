<?php
// db.php
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $isHttps,
    ]);
    session_start();
}

date_default_timezone_set('Asia/Manila');

$host = 'localhost';
$db   = 'attendance_system';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
    $pdo->exec("SET time_zone = '+08:00'");
} catch (PDOException $e) {
    http_response_code(500);
    exit('DB connection failed');
}

/* ============================================================
   BASE URL + LOGO HELPER
   ============================================================ */

// Auto-detect ang base URL ng project (root folder nito)
if (!defined('BASE_URL')) {
    $scheme = $isHttps ? 'https' : 'http';
    $hostHdr = $_SERVER['HTTP_HOST'] ?? 'localhost';

    // Kunin ang directory ng kasalukuyang script, tapos i-normalize
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $scriptDir = rtrim($scriptDir, '/');

    // Kung nasa /api/ (o /api/xxx/), i-back ang isang level para maging project root
    if (preg_match('#/api(/.*)?$#', $scriptDir)) {
        $scriptDir = preg_replace('#/api(/.*)?$#', '', $scriptDir);
    }

    // Kung nasa subfolder ng project (hal. /attendance), panatilihin
    define('BASE_URL', $scheme . '://' . $hostHdr . ($scriptDir === '' ? '' : $scriptDir));
}

/**
 * Ibalik ang absolute URL ng company logo.
 * - Kung absolute URL na (http/https) → ibalik as-is
 * - Kung naka-leading slash → absolute na sa domain
 * - Kung relative → i-prepend ang BASE_URL
 * - Kung empty → fallback sa BASE_URL/logo.png
 */
function company_logo_url(?string $logo): string {
    $fallback = BASE_URL . '/logo.png';
    if (empty($logo)) return $fallback;

    // Absolute URL na
    if (preg_match('#^https?://#i', $logo)) return $logo;

    // Absolute sa domain
    if (str_starts_with($logo, '/')) return $logo;

    // Relative sa project root
    return BASE_URL . '/' . ltrim($logo, '/');
}

/**
 * I-check kung existing ang logo file sa filesystem.
 * Kung wala, ibalik ang fallback.
 */
function company_logo_url_checked(?string $logo): string {
    if (empty($logo)) return BASE_URL . '/logo.png';

    // Kung absolute URL na
    if (preg_match('#^https?://#i', $logo)) return $logo;

    // Check kung saan naka-save (karaniwang nasa uploads/ folder)
    $folders = ['uploads/', 'uploads/logos/', 'img/', 'images/', 'assets/'];
    $filename = basename($logo);

    foreach ($folders as $folder) {
        if (file_exists(__DIR__ . '/' . $folder . $filename)) {
            return BASE_URL . '/' . $folder . $filename;
        }
    }

    // Kung nasa root folder lang
    if (file_exists(__DIR__ . '/' . $filename)) {
        return BASE_URL . '/' . $filename;
    }

    // Fallback kung wala talaga ang file
    return BASE_URL . '/logo.png';
}

function setting(PDO $pdo, string $k, $default = null) {
    static $cache = [];
    if (array_key_exists($k, $cache)) return $cache[$k];
    $stmt = $pdo->prepare("SELECT v FROM settings WHERE k = ?");
    $stmt->execute([$k]);
    $v = $stmt->fetchColumn();
    return $cache[$k] = ($v === false ? $default : $v);
}

function nextPunchType(PDO $pdo, int $employeeId): string {
    $stmt = $pdo->prepare("
        SELECT punch_type FROM attendance
        WHERE employee_id = ? AND DATE(server_time) = CURDATE()
        ORDER BY server_time DESC LIMIT 1
    ");
    $stmt->execute([$employeeId]);
    $last = $stmt->fetchColumn();
    return ($last === 'in') ? 'out' : 'in';
}

function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $R = 6371000;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat/2)**2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng/2)**2;
    return 2 * $R * asin(sqrt($a));
}

function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}