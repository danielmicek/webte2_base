<?php
header("Access-Control-Allow-Origin: http://localhost:5174");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(204);
    exit;
}
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["error" => "Use POST"]);
    exit;
}

include("dbConnection.php");
$db = getdb();
mysqli_set_charset($db, "utf8mb4");

function fail($db, $msg) {
    http_response_code(500);
    echo json_encode(["error" => $msg, "db_error" => mysqli_error($db)]);
    exit;
}

// POZOR: uprav názvy tabuliek podľa seba!
$tables = [
    "result",     // najprv prepojovacia tabuľka (FK na athlete/olympics/discipline)
    "athlete",
    "discipline",
    "olympics",
    "country",
];

mysqli_begin_transaction($db);

if (!mysqli_query($db, "SET FOREIGN_KEY_CHECKS=0")) fail($db, "Cannot disable FK checks");

// TRUNCATE je rýchlejší než DELETE a resetuje AUTO_INCREMENT
foreach ($tables as $t) {
    if (!mysqli_query($db, "TRUNCATE TABLE `$t`")) {
        // keď to padne, zapni FK späť a rollback
        mysqli_query($db, "SET FOREIGN_KEY_CHECKS=1");
        mysqli_rollback($db);
        fail($db, "Cannot truncate table: $t");
    }
}

if (!mysqli_query($db, "SET FOREIGN_KEY_CHECKS=1")) fail($db, "Cannot enable FK checks");

mysqli_commit($db);

echo json_encode(["ok" => true, "cleared" => $tables]);