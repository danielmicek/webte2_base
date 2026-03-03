<?php
header("Access-Control-Allow-Origin: http://localhost:5174");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(204);
    exit;
}

include("dbConnection.php");
$db = getdb();


if (!empty($_FILES["ohFileObject"]) && !empty($_FILES["athleteFileObject"])) {
    $ohFilePath = $_FILES["ohFileObject"]["tmp_name"];
    $athleteFilePath = $_FILES["athleteFileObject"]["tmp_name"];
} else {
    http_response_code(400);
    echo json_encode(['error' => 'No file uploaded']);
    exit;
}

$openedOhFile = fopen($ohFilePath, 'r');
$openedAthleteFile = fopen($athleteFilePath, 'r');
if (!$openedOhFile || !$openedAthleteFile) {
    http_response_code(500);
    echo json_encode(['error' => 'Cannot open uploaded file']);
    exit;
}

// prejdeme raz naprazdno, aby sme uz vo while nezaratali headers
fgetcsv($openedOhFile, 0, ";");
fgetcsv($openedAthleteFile, 0, ";");

// olympic games file (ohFile)
while ((($ohRow = fgetcsv($openedOhFile, 0, ";")) !== false)) {
    if (empty(array_filter($ohRow, function ($v) {
        return trim($v) !== '';
    }))) continue;

    $type = $ohRow[0];
    $year = $ohRow[1];
    $order = $ohRow[2];
    $city = $ohRow[3];
    $country = $ohRow[4];
    $code = $ohRow[5];

    // skontrolujeme ci existuju dane oh v db, aby neboli duplikaty
    $olympicsId = findOlympicByYear($db, $year, $type);
    if ($olympicsId !== null) continue;

    // naplnenie country
    $countryId = getOrCreateCountryId($db, $country, $code);

    // naplnenie olympics
    $stmt = mysqli_prepare($db, "INSERT INTO olympics (type, year, oh_order, city, country_id) VALUES (?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, 'siisi', $type, $year, $order, $city, $countryId);
    execOrFail($stmt);
    mysqli_stmt_close($stmt);
}
// athlete file (athleteFile)
while ((($athleteRow = fgetcsv($openedAthleteFile, 0, ";")) !== false)) {
    if (empty(array_filter($athleteRow, function ($v) {
        return trim($v) !== '';
    }))) continue;


    $placing = $athleteRow[0];
    $discipline = $athleteRow[1];
    $name = $athleteRow[2];
    $surname = $athleteRow[3];
    $birth_day = $athleteRow[4];
    $birth_place = $athleteRow[5];
    $birth_country = $athleteRow[6];
    $death_day = $athleteRow[7];
    $death_place = $athleteRow[8];
    $death_country = $athleteRow[9];
    $oh_type = $athleteRow[10];
    $oh_year = $athleteRow[11];
    $oh_city = $athleteRow[12];
    $oh_country = $athleteRow[13];

    // skontrolujeme ci existuju dane countries v db, ziskame ich id
    $birthCountryId = getOrCreateCountryId($db, $birth_country);
    $deathCountryId = getOrCreateCountryId($db, $death_country);

    // naplnenie athlete
    $stmt = mysqli_prepare($db, "INSERT INTO athlete (
    name, surname, birth_day, birth_place, birth_country_id, death_day, death_place, death_country_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, 'ssssissi', $name, $surname, $birth_day, $birth_place, $birthCountryId, $death_day, $death_place, $deathCountryId);
    execOrFail($stmt);
    $athleteId = mysqli_insert_id($db);
    mysqli_stmt_close($stmt);

    // naplnenie discipline
    $disciplineId = getOrCreateDisciplineId($db, $discipline);

    $olympicsId = getAthletesOlympics($db, $oh_type, $oh_year);

    // naplnenie results
    $stmt = mysqli_prepare($db, "INSERT INTO result (athlete_id, discipline_id, olympics_id, placing) VALUES (?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, 'iiii', $athleteId, $disciplineId, $olympicsId, $placing);
    execOrFail($stmt);
    mysqli_stmt_close($stmt);
}

fclose($openedOhFile);
fclose($openedAthleteFile);

echo json_encode([
    'ohRow' => $ohRow,
    'athleteRow' => $athleteRow
]);

function getOrCreateDisciplineId($db, $name) {
    $stmt = mysqli_prepare($db, "SELECT id FROM discipline WHERE name = ?");
    mysqli_stmt_bind_param($stmt, "s", $name);
    execOrFail($stmt);
    mysqli_stmt_bind_result($stmt, $id);

    if (mysqli_stmt_fetch($stmt)) {
        mysqli_stmt_close($stmt);
        return $id;
    }

    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($db, "INSERT INTO discipline (name) VALUES (?)");
    mysqli_stmt_bind_param($stmt, "s", $name);
    execOrFail($stmt);
    $tmp = mysqli_insert_id($db);
    mysqli_stmt_close($stmt);

    return $tmp;
}

function getAthletesOlympics($db, $ohType, $ohYear) {
    $stmt = mysqli_prepare($db, "SELECT id FROM olympics WHERE 
                                        type = ?
                                        AND year = ?");
    mysqli_stmt_bind_param($stmt, "si", $ohType, $ohYear);
    execOrFail($stmt);
    mysqli_stmt_bind_result($stmt, $id);

    if (mysqli_stmt_fetch($stmt)) {
        mysqli_stmt_close($stmt);
        return $id;
    }

    mysqli_stmt_close($stmt);
    return null;
}

function findOlympicByYear($db, $year, $type)
{
    $stmt = mysqli_prepare($db, "SELECT id FROM olympics WHERE year = ? AND type = ?");
    mysqli_stmt_bind_param($stmt, "is", $year, $type);
    execOrFail($stmt);
    mysqli_stmt_bind_result($stmt, $id);

    if (mysqli_stmt_fetch($stmt)) {
        mysqli_stmt_close($stmt);
        return $id;
    }

    mysqli_stmt_close($stmt);
    return null;
}

function getOrCreateCountryId($db, $name, $code = null){

    // 1. skús nájsť krajinu podľa code
    $stmt = mysqli_prepare($db, "SELECT id FROM country WHERE name = ?");
    mysqli_stmt_bind_param($stmt, "s", $name);
    execOrFail($stmt);
    mysqli_stmt_bind_result($stmt, $id);

    if (mysqli_stmt_fetch($stmt)) {
        mysqli_stmt_close($stmt);
        return $id;
    }

    mysqli_stmt_close($stmt);

    // 2. ak neexistuje, vlož ju
    $stmt = mysqli_prepare($db, "INSERT INTO country (name, code) VALUES (?, ?)");
    mysqli_stmt_bind_param($stmt, "ss", $name, $code);
    execOrFail($stmt);
    $tmp = mysqli_insert_id($db);
    mysqli_stmt_close($stmt);

    return $tmp;
}


function execOrFail($stmt)
{
    if (!mysqli_stmt_execute($stmt)) {
        http_response_code(500);
        echo json_encode([
            "error" => mysqli_stmt_error($stmt)
        ]);
        exit;
    }
}

//// --- DB: PDO ---
//$dsn = "mysql:host=localhost;dbname=tvoja_db;charset=utf8mb4";
//$user = "db_user";
//$pass = "db_pass";
//
//try {
//    $pdo = new PDO($dsn, $user, $pass, [
//        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
//        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
//    ]);
//} catch (Throwable $e) {
//    http_response_code(500);
//    echo json_encode(['error' => 'DB connection failed']);
//    exit;
//}
//
///**
// * Predpoklad CSV:
// * hlavička: name,email,age
// * riadky:   John,john@example.com,32
// *
// * Zmeň si mapovanie podľa vlastných stĺpcov!
// */
//
//// --- načítaj hlavičku ---
//$header = fgetcsv($fh, 0, ',');
//if ($header === false) {
//    http_response_code(400);
//    echo json_encode(['error' => 'Empty CSV']);
//    exit;
//}
//
//// normalizácia hlavičiek
//$header = array_map(fn($h) => strtolower(trim((string)$h)), $header);
//
//$required = ['name', 'email', 'age'];
//foreach ($required as $col) {
//    if (!in_array($col, $header, true)) {
//        http_response_code(400);
//        echo json_encode(['error' => "Missing required column: $col"]);
//        exit;
//    }
//}
//
//$idx = array_flip($header);
//
//// pripravený insert
//$stmt = $pdo->prepare("
//  INSERT INTO people (name, email, age)
//  VALUES (:name, :email, :age)
//");
//
//// ak chceš zabrániť duplicitám na email:
//// 1) daj UNIQUE index na people.email
//// 2) použij INSERT ... ON DUPLICATE KEY UPDATE alebo try/catch
//
//$inserted = 0;
//$skipped = 0;
//$line = 1; // hlavička je line 1
//
//$pdo->beginTransaction();
//try {
//    while (($row = fgetcsv($fh, 0, ',')) !== false) {
//        $line++;
//
//        // prázdne riadky
//        if (count($row) === 1 && trim((string)$row[0]) === '') {
//            $skipped++;
//            continue;
//        }
//
//        $name  = trim((string)($row[$idx['name']] ?? ''));
//        $email = trim((string)($row[$idx['email']] ?? ''));
//        $ageRaw = trim((string)($row[$idx['age']] ?? ''));
//
//        // validácie
//        if ($name === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
//            $skipped++;
//            continue;
//        }
//
//        $age = is_numeric($ageRaw) ? (int)$ageRaw : null;
//        if ($age === null || $age < 0 || $age > 130) {
//            $skipped++;
//            continue;
//        }
//
//        $stmt->execute([
//            ':name' => $name,
//            ':email' => $email,
//            ':age' => $age,
//        ]);
//        $inserted++;
//    }
//
//    $pdo->commit();
//} catch (Throwable $e) {
//    $pdo->rollBack();
//    http_response_code(500);
//    echo json_encode(['error' => 'Insert failed', 'details' => $e->getMessage()]);
//    exit;
//} finally {
//    fclose($fh);
//}
//
