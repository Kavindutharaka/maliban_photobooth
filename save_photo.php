<?php
/**
 * Maliban Photobooth – save_photo.php
 * Accepts JSON POST  { nm, tp, final_img }
 *  - Saves PNG to ./capture_img/{nm}_{tp}.png
 *  - Inserts record into dbo.p_booth (name, tp, img_path)
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// ── Parse JSON body ─────────────────────────────────────────
$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!$data || !isset($data['nm'], $data['tp'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid payload']);
    exit;
}

// ── Sanitise inputs ──────────────────────────────────────────
$nm        = trim(preg_replace('/[^a-zA-Z0-9 _\-]/', '', $data['nm']));
$tp        = preg_replace('/\D/', '', $data['tp']);
$final_img = isset($data['final_img']) ? $data['final_img'] : '';

if ($nm === '' || strlen($tp) < 10) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Name or phone invalid']);
    exit;
}

// ── Build filename: name_tp.png (spaces → underscores) ──────
$safe_nm  = preg_replace('/\s+/', '_', $nm);
$filename = $safe_nm . '_' . $tp . '.png';

// ── Save image file ──────────────────────────────────────────
$save_dir     = __DIR__ . '/capture_img/';
$img_saved    = false;
$img_path_rel = 'capture_img/' . $filename;

if (!is_dir($save_dir)) {
    mkdir($save_dir, 0755, true);
}

if ($final_img && strpos($final_img, 'data:image') === 0) {
    // Strip the data:image/png;base64, prefix
    $base64 = preg_replace('/^data:image\/\w+;base64,/', '', $final_img);
    $raw_img = base64_decode($base64);

    if ($raw_img !== false) {
        $img_saved = (file_put_contents($save_dir . $filename, $raw_img) !== false);
    }
}

// ── SQL Server insert (auto-detects available driver) ────────
$db_saved = false;
$db_error = '';

$server = "plesk5700.is.cc";
$dbname = "phvtechc_test";
$dbuser = "CSV_ADMIN";
$dbpass = "Abc@1234";

// Full insert SQL — falls back to bare (name,tp) if extra columns missing
function db_insert($pdo, $nm, $tp, $img_path_rel) {
    try {
        $s = $pdo->prepare(
            "INSERT INTO dbo.p_booth (name, tp, img_path, created_at) VALUES (?, ?, ?, GETDATE())"
        );
        $s->execute([$nm, $tp, $img_path_rel]);
        return true;
    } catch (Exception $e) {
        // Retry without extra columns
        try {
            $s = $pdo->prepare("INSERT INTO dbo.p_booth (name, tp) VALUES (?, ?)");
            $s->execute([$nm, $tp]);
            return true;
        } catch (Exception $e2) {
            return $e2->getMessage();
        }
    }
}

// ── Driver 1: sqlsrv (Microsoft PHP extension) ───────────────
if (extension_loaded('sqlsrv')) {
    $conn = sqlsrv_connect($server, [
        "Database" => $dbname, "Uid" => $dbuser, "PWD" => $dbpass
    ]);
    if ($conn) {
        $stmt = sqlsrv_query($conn,
            "INSERT INTO dbo.p_booth (name, tp, img_path, created_at) VALUES (?, ?, ?, GETDATE())",
            [$nm, $tp, $img_path_rel]);
        if ($stmt === false) {
            $stmt = sqlsrv_query($conn,
                "INSERT INTO dbo.p_booth (name, tp) VALUES (?, ?)",
                [$nm, $tp]);
        }
        $db_saved = ($stmt !== false);
        if (!$db_saved) $db_error = print_r(sqlsrv_errors(), true);
        sqlsrv_close($conn);
    } else {
        $db_error = "sqlsrv_connect failed: " . print_r(sqlsrv_errors(), true);
    }

// ── Driver 2: PDO sqlsrv ─────────────────────────────────────
} elseif (extension_loaded('pdo_sqlsrv')) {
    try {
        $pdo = new PDO("sqlsrv:Server=$server;Database=$dbname", $dbuser, $dbpass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $result = db_insert($pdo, $nm, $tp, $img_path_rel);
        $db_saved = ($result === true);
        if (!$db_saved) $db_error = $result;
    } catch (Exception $e) {
        $db_error = "PDO sqlsrv: " . $e->getMessage();
    }

// ── Driver 3: PDO ODBC fallback ──────────────────────────────
} elseif (extension_loaded('pdo_odbc')) {
    try {
        $dsn = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=$server;Database=$dbname";
        $pdo = new PDO($dsn, $dbuser, $dbpass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $result = db_insert($pdo, $nm, $tp, $img_path_rel);
        $db_saved = ($result === true);
        if (!$db_saved) $db_error = $result;
    } catch (Exception $e) {
        $db_error = "PDO ODBC: " . $e->getMessage();
    }

} else {
    $db_error = "No SQL Server driver found (sqlsrv / pdo_sqlsrv / pdo_odbc)";
}

// ── Response ─────────────────────────────────────────────────
echo json_encode([
    'success'   => $img_saved || $db_saved,
    'img_saved' => $img_saved,
    'db_saved'  => $db_saved,
    'filename'  => $filename,
    'db_error'  => $db_error   // remove in production
]);
?>
