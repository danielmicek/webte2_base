<?php
function getdb(){
    $servername = "db";
    $username = "app_user";
    $password = "app_pass";
    $db = "app_db";

    $conn = mysqli_connect($servername, $username, $password, $db);

    if (!$conn) {
        die("Connection failed: " . mysqli_connect_error());
    }

    return $conn;
}

