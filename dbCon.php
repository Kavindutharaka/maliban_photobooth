<?php

$serverName = "plesk5700.is.cc"; // or localhost\SQLEXPRESS
$connectionOptions = array(
    "Database" => "phvtechc_test",
    "Uid" => "CSV_ADMIN",
    "PWD" => "Abc@1234"
);

$conn = sqlsrv_connect($serverName, $connectionOptions);

if ($conn === false) {
    die(print_r(sqlsrv_errors(), true));
}

$name = "Kavindu";
$tp = "0712345678";

$sql = "INSERT INTO dbo.p_booth (name, tp) VALUES (?, ?)";

$params = array($name, $tp);

$stmt = sqlsrv_query($conn, $sql, $params);

if ($stmt) {
    echo "Data inserted successfully";
} else {
    echo "Insert failed";
}

?>