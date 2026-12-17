<?php
// Atur zona waktu Indonesia
date_default_timezone_set('Asia/Jakarta');

// Konfigurasi umum aplikasi Scentory Essence
if (!defined('APP_NAME')) {
    define('APP_NAME', 'Scentory Essence');
}

if (!defined('BASE_URL')) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $baseUrl = rtrim($protocol . $host . $scriptDir, '/') . '/';
    define('BASE_URL', $baseUrl);
}

// Konfigurasi session aman
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Autoload classes
spl_autoload_register(function ($class_name) {
    $directories = [
        __DIR__ . '/../classes/',
        __DIR__ . '/../models/',
        __DIR__ . '/../controllers/'
    ];

    foreach ($directories as $directory) {
        $file = $directory . $class_name . '.php';
        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
});

// Include database connection
require_once __DIR__ . '/database.php';

// Helper functions
function isLoggedIn()
{
    return isset($_SESSION['user_id']) && isset($_SESSION['user_role']);
}

function requireLogin()
{
    static $verifiedUserId = null;

    if (!isLoggedIn()) {
        header('Location: login.php');
        exit();
    }

    // Reject every session whose role is not one of the two permitted login roles.
    $sessionRole = $_SESSION['user_role'] ?? '';
    $sessionUid = (int)($_SESSION['user_id'] ?? 0);
    if ($sessionUid <= 0 || !in_array($sessionRole, ['admin', 'reseller'], true)) {
        clearAuthenticatedSession();
        header('Location: login.php');
        exit();
    }

    // Verify once per request that the user account is still active and role matches DB.
    if ($verifiedUserId !== $sessionUid) {
        try {
            $database = new Database();
            $db = $database->getConnection();
            if (!$db) {
                throw new RuntimeException('Koneksi database tidak tersedia.');
            }
            $stmt = $db->prepare("SELECT role, is_active FROM users WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $sessionUid]);
            $userRow = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$userRow || (int)$userRow['is_active'] !== 1 || $userRow['role'] !== $sessionRole) {
                clearAuthenticatedSession();
                header('Location: login.php');
                exit();
            }
            $verifiedUserId = $sessionUid;
        } catch (Throwable $exception) {
            // Fail closed: never keep a session that cannot be re-verified against the DB.
            error_log('requireLogin: ' . $exception->getMessage());
            clearAuthenticatedSession();
            header('Location: login.php');
            exit();
        }
    }
}

function requireRole($allowedRoles)
{
    requireLogin();
    if (!in_array($_SESSION['user_role'], $allowedRoles, true)) {
        header('Location: unauthorized.php');
        exit();
    }
}



/** Escape output for the reseller workspace and new portal pages. */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Small CSRF helper used by reseller POST forms. */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function requireCsrfToken(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        exit('Permintaan tidak dapat diverifikasi. Muat ulang halaman dan coba kembali.');
    }
}

function clearAuthenticatedSession(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_unset();
    }
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?? '/',
            'domain' => $params['domain'] ?? '',
            'secure' => (bool)($params['secure'] ?? false),
            'httponly' => (bool)($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
        session_write_close();
    }
}

function cspNonce(): string
{
    static $nonce = null;
    if ($nonce === null) {
        $nonce = base64_encode(random_bytes(16));
    }
    return $nonce;
}

function jsonAttr($data): string
{
    return e((string)json_encode($data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE));
}

/**
 * Reseller guard: verifies the account role and active profile in the database
 * on every request. Never trusts a reseller ID supplied through request input.
 */
function requireActiveReseller(): int
{
    requireLogin();
    if (($_SESSION['user_role'] ?? '') !== 'reseller') {
        header('Location: unauthorized.php');
        exit();
    }

    try {
        $database = new Database();
        $db = $database->getConnection();
        $stmt = $db->prepare("SELECT r.id FROM resellers r INNER JOIN users u ON u.id = r.user_id WHERE r.user_id = :uid AND r.status = 'active' AND u.role = 'reseller' AND u.is_active = 1 LIMIT 1");
        $stmt->execute([':uid' => (int)($_SESSION['user_id'] ?? 0)]);
        $resellerId = (int)$stmt->fetchColumn();
    } catch (Throwable $exception) {
        error_log('requireActiveReseller: ' . $exception->getMessage());
        $resellerId = 0;
    }

    if ($resellerId <= 0) {
        clearAuthenticatedSession();
        header('Location: login.php');
        exit();
    }

    $_SESSION['reseller_id'] = $resellerId;
    return $resellerId;
}

/** Record auditable inventory movement used by the stock ledger. */
function recordStockMovement(PDO $db, string $entityType, int $entityId, float $quantityDelta, string $unit, string $sourceType, ?int $sourceId = null, string $note = ''): void
{
    if (abs($quantityDelta) < 0.0001) {
        return;
    }
    $stmt = $db->prepare(
        'INSERT INTO stock_movements (entity_type, entity_id, quantity_delta, unit, source_type, source_id, user_id, note)
         VALUES (:entity_type, :entity_id, :quantity_delta, :unit, :source_type, :source_id, :user_id, :note)'
    );
    $stmt->execute([
        ':entity_type' => $entityType,
        ':entity_id' => $entityId,
        ':quantity_delta' => $quantityDelta,
        ':unit' => $unit,
        ':source_type' => $sourceType,
        ':source_id' => $sourceId,
        ':user_id' => $_SESSION['user_id'] ?? null,
        ':note' => mb_substr($note, 0, 255),
    ]);
}

/** Normalize raw text input without HTML-encoding (output escaping is done via e()/htmlspecialchars). */
function sanitizeInput($data)
{
    if ($data === null) {
        return '';
    }
    return trim(str_replace("\0", '', (string)$data));
}

function formatCurrency($amount)
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function formatQty($qty)
{
    $float = (float) $qty;
    return (floor($float) == $float) ? number_format($float, 0, ',', '.') : number_format($float, 2, ',', '.');
}

function logAction($action, $detail = '', $db = null)
{
    if (!$db) {
        try {
            $database = new Database();
            $db = $database->getConnection();
        } catch (Exception $e) {
            return;
        }
    }
    if (!$db)
        return;

    $userEmail = $_SESSION['email'] ?? ($_SESSION['username'] ?? 'system');
    try {
        $stmt = $db->prepare("INSERT INTO audit_logs (action, detail, user_email) VALUES (:action, :detail, :email)");
        $stmt->execute([':action' => $action, ':detail' => $detail, ':email' => $userEmail]);
    } catch (Exception $e) {
        // silent fail on log
    }
}
?>