<?php
// ── DB / Driver diagnostic — DELETE this file after testing ──
header('Content-Type: text/plain');

echo "PHP version: " . PHP_VERSION . "\n\n";

// Check extensions
$exts = ['sqlsrv', 'pdo_sqlsrv', 'pdo_odbc', 'odbc'];
foreach ($exts as $e) {
    echo $e . ": " . (extension_loaded($e) ? "YES ✓" : "no") . "\n";
}

echo "\n--- PDO drivers ---\n";
if (class_exists('PDO')) {
    echo implode("\n", PDO::getAvailableDrivers()) . "\n";
} else {
    echo "PDO not available\n";
}

echo "\n--- Connection test ---\n";
$server = "plesk5700.is.cc";
$db     = "phvtechc_test";
$user   = "CSV_ADMIN";
$pass   = "Abc@1234";

// Test 1: sqlsrv
if (extension_loaded('sqlsrv')) {
    $conn = sqlsrv_connect($server, ["Database"=>$db,"Uid"=>$user,"PWD"=>$pass]);
    echo "sqlsrv connect: " . ($conn ? "OK ✓" : "FAILED") . "\n";
    if (!$conn) echo print_r(sqlsrv_errors(), true);
}

// Test 2: PDO sqlsrv
if (extension_loaded('pdo_sqlsrv')) {
    try {
        $pdo = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
        echo "PDO sqlsrv connect: OK ✓\n";
    } catch (Exception $e) {
        echo "PDO sqlsrv FAILED: " . $e->getMessage() . "\n";
    }
}

// Test 3: PDO ODBC
if (extension_loaded('pdo_odbc')) {
    try {
        $dsn = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=$server;Database=$db";
        $pdo = new PDO($dsn, $user, $pass);
        echo "PDO ODBC connect: OK ✓\n";
    } catch (Exception $e) {
        echo "PDO ODBC FAILED: " . $e->getMessage() . "\n";
    }
}
?>
