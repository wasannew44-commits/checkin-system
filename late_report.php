<?php

session_start();

date_default_timezone_set("Asia/Bangkok");

require_once __DIR__ . "/firebase.php";

header("Cache-Control: no-store");

if (

    empty($_SESSION["employee_id"]) ||

    ($_SESSION["role"] ?? "") !== "admin"

) {

    header("Location: index.php");

    exit;

}

function e($value) {

    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );

}

function timeToSeconds($time) {

    $parts = array_map(
        "intval",
        explode(":", $time)
    );

    return

        ($parts[0] ?? 0) * 3600 +

        ($parts[1] ?? 0) * 60 +

        ($parts[2] ?? 0);

}

function duration($seconds) {

    return

        intdiv($seconds, 60) . " นาที " .

        ($seconds % 60) . " วินาที";

}

function thaiDate($date) {

    $timestamp = strtotime($date);

    return date("d/m/", $timestamp) .

        ((int) date("Y", $timestamp) + 543);

}


// ========================================
// เลือกเดือน
// ========================================

$month = $_GET["month"] ?? date("Y-m");

if (

    !is_string($month) ||

    !preg_match(
        '/^\d{4}-(0[1-9]|1[0-2])$/',
        $month
    )

) {

    $month = date("Y-m");

}

$error = "";

$rows = [];

$dailyRows = [];

$lateEmployees = [];

$totalLate = 0;


// ========================================
// ดึงข้อมูลจาก Firebase
// ========================================

try {

    $employees = firebaseGet("employees") ?? [];

    $adminId =
        (string) $_SESSION["employee_id"];

    // ตรวจสอบสิทธิ์จากฐานข้อมูล

    if (
        ($employees[$adminId]["role"] ?? "") !== "admin"
    ) {

        http_response_code(403);

        exit("ไม่มีสิทธิ์เข้าถึง");

    }

    $checkins = firebaseGet("checkins") ?? [];

    $nameMap = [];

    foreach ($employees as $id => $employee) {

        $name = $employee["fullname"] ?? "";

        $nameMap[$name][] = (string) $id;

    }

    foreach ($checkins as $item) {

        if (

            !is_array($item) ||

            !is_numeric($item["timestamp"] ?? null)

        ) {
            continue;
        }

        $id = (string) ($item["employee_id"] ?? "");

        // รองรับข้อมูลเก่าที่ไม่มี ID

        if ($id === "") {

            $matches = $nameMap[
                $item["employee"] ?? ""
            ] ?? [];

            if (count($matches) !== 1) {
                continue;
            }

            $id = $matches[0];

        }

        if (!isset($employees[$id])) {
            continue;
        }

        $timestamp = (int) floor(
            $item["timestamp"] / 1000
        );

        $date = date(
            "Y-m-d",
            $timestamp
        );

        if (

            substr($date, 0, 7) !== $month ||

            $date > date("Y-m-d")

        ) {
            continue;
        }

        $time = $item["time"] ??
            date("H:i:s", $timestamp);

        if (

            !is_string($time) ||

            !preg_match(
                '/^([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/',
                $time
            )

        ) {

            $time = date("H:i:s", $timestamp);

        }

        $diff =

            timeToSeconds($time) -

            timeToSeconds("08:00:00");

        $key = $id . "|" . $date;

        // ใช้เช็คอินครั้งแรกของแต่ละวัน

        if (

            !isset($dailyRows[$key]) ||

            $timestamp <
                $dailyRows[$key]["timestamp"]

        ) {

            $dailyRows[$key] = [

                "employee_id" => $id,

                "fullname" =>
                    $employees[$id]["fullname"] ?? "",

                "date" => $date,

                "time" => $time,

                "timestamp" => $timestamp,

                "diff" => $diff

            ];

        }

    }


    // เลือกเฉพาะรายการมาสาย

    foreach ($dailyRows as $row) {

        if ($row["diff"] <= 0) {
            continue;
        }

        $rows[] = $row;

        $totalLate += $row["diff"];

        $id = $row["employee_id"];

        if (!isset($lateEmployees[$id])) {

            $lateEmployees[$id] = [

                "fullname" => $row["fullname"],

                "count" => 0,

                "seconds" => 0

            ];

        }

        $lateEmployees[$id]["count"]++;

        $lateEmployees[$id]["seconds"] +=
            $row["diff"];

    }

    usort($rows, function ($a, $b) {

        return $b["timestamp"] <=>
            $a["timestamp"];

    });

    uasort($lateEmployees, function ($a, $b) {

        return $b["seconds"] <=>
            $a["seconds"];

    });

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "ไม่สามารถโหลดข้อมูลได้";

}

?>

<!DOCTYPE html>

<html lang="th">

<head>

<meta charset="utf-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>รายงานมาสาย</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 20px;
    font-family: system-ui, sans-serif;
    background: #f1f5f9;
    color: #0f172a;
}

.container {
    max-width: 1000px;
    margin: auto;
}

.card {
    background: white;
    padding: 20px;
    border-radius: 16px;
    margin-bottom: 16px;
}

h2, h3 {
    margin: 0 0 15px;
}

a {
    text-decoration: none;
    color: #2563eb;
}

input, button {
    padding: 12px;
    border-radius: 8px;
    border: 1px solid #cbd5e1;
    font: inherit;
}

button {
    background: #2563eb;
    color: white;
    border: none;
    cursor: pointer;
}

.stats {
    display: grid;
    grid-template-columns:
        repeat(auto-fit,minmax(150px,1fr));
    gap: 10px;
}

.stat {
    padding: 16px;
    background: #fef2f2;
    border: 1px solid #fecaca;
    border-radius: 10px;
}

.stat-label {
    color: #991b1b;
    font-size: 13px;
}

.stat-value {
    font-size: 23px;
    color: #dc2626;
    font-weight: 700;
    margin-top: 8px;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
}

th, td {
    padding: 12px 10px;
    text-align: center;
    border-bottom: 1px solid #e2e8f0;
    white-space: nowrap;
}

th {
    background: #f8fafc;
}

.red {
    color: #dc2626;
    font-weight: 600;
}

.empty {
    text-align: center;
    padding: 24px;
    color: #64748b;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    padding: 15px;
    border-radius: 10px;
}

</style>

</head>

<body>

<div class="container">

    <p>

        <a href="admin.php">

            ← กลับหน้า Admin

        </a>

        |

        <a href="admin_report.php">

            รายงานรายได้

        </a>

    </p>

    <div class="card">

        <h2>⏰ รายงานมาสาย</h2>

        <p>เวลาเริ่มงาน 08:00 น.</p>

        <form method="get">

            <input
                type="month"
                name="month"
                value="<?= e($month) ?>"
                max="<?= date("Y-m") ?>"
            >

            <button type="submit">

                ดูรายงาน

            </button>

        </form>

    </div>

    <?php if ($error !== ""): ?>

        <div class="card error">

            <?= e($error) ?>

        </div>

    <?php else: ?>


        <!-- สรุปประจำเดือน -->

        <div class="card">

            <div class="stats">

                <div class="stat">

                    <div class="stat-label">

                        พนักงานที่มาสาย

                    </div>

                    <div class="stat-value">

                        <?= count($lateEmployees) ?> คน

                    </div>

                </div>

                <div class="stat">

                    <div class="stat-label">

                        จำนวนครั้งที่มาสาย

                    </div>

                    <div class="stat-value">

                        <?= count($rows) ?> ครั้ง

                    </div>

                </div>

                <div class="stat">

                    <div class="stat-label">

                        มาสายสะสมทั้งหมด

                    </div>

                    <div class="stat-value">

                        <?= e(duration($totalLate)) ?>

                    </div>

                </div>

            </div>

        </div>


        <!-- สรุปพนักงานรายบุคคล -->

        <div class="card">

            <h3>สรุปตามรายชื่อพนักงาน</h3>

            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>

                            <th>ชื่อพนักงาน</th>

                            <th>จำนวนครั้งที่สาย</th>

                            <th>เวลาสายสะสม</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($lateEmployees as $row): ?>

                            <tr>

                                <td>

                                    <?= e($row["fullname"]) ?>

                                </td>

                                <td>

                                    <?= $row["count"] ?> ครั้ง

                                </td>

                                <td class="red">

                                    <?= e(duration($row["seconds"])) ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (empty($lateEmployees)): ?>

                            <tr>

                                <td colspan="3" class="empty">

                                    🎉 ไม่มีรายการมาสายในเดือนนี้

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>


        <!-- ประวัติการมาสาย -->

        <div class="card">

            <h3>รายละเอียดการมาสาย</h3>

            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>

                            <th>ชื่อพนักงาน</th>

                            <th>วันที่</th>

                            <th>เวลาเข้า</th>

                            <th>มาสาย</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($rows as $row): ?>

                            <tr>

                                <td>

                                    <?= e($row["fullname"]) ?>

                                </td>

                                <td>

                                    <?= e(thaiDate($row["date"])) ?>

                                </td>

                                <td>

                                    <?= e($row["time"]) ?>

                                </td>

                                <td class="red">

                                    <?= e(duration($row["diff"])) ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (empty($rows)): ?>

                            <tr>

                                <td colspan="4" class="empty">

                                    ไม่พบข้อมูลการมาสาย

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    <?php endif; ?>

</div>

</body>

</html>
