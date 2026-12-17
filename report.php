<?php
session_start();

date_default_timezone_set("Asia/Bangkok");

if (!isset($_SESSION["employee_id"])) {
    header("Location: login.php");
    exit;
}

$employeeId = (string) $_SESSION["employee_id"];
$employeeName = $_SESSION["fullname"] ?? "";

$firebaseUrl =
    "https://checkin-system-5b6a4-default-rtdb.asia-southeast1.firebasedatabase.app";

$workTime = "08:00:00";


// ========================================
// ฟังก์ชันพื้นฐาน
// ========================================

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

function firebaseGet($path) {

    global $firebaseUrl;

    $context = stream_context_create([
        "http" => [
            "timeout" => 15
        ]
    ]);

    $json = @file_get_contents(
        $firebaseUrl . "/" . $path . ".json",
        false,
        $context
    );

    if ($json === false) {
        throw new Exception(
            "ไม่สามารถเชื่อมต่อฐานข้อมูลได้"
        );
    }

    $data = json_decode($json, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception(
            "ข้อมูลจากฐานข้อมูลไม่ถูกต้อง"
        );
    }

    return $data ?? [];
}

function timeToSeconds($time) {

    $parts = array_map("intval", explode(":", $time));

    return
        ($parts[0] ?? 0) * 3600 +
        ($parts[1] ?? 0) * 60 +
        ($parts[2] ?? 0);
}

function formatDuration($seconds) {

    $seconds = abs((int) $seconds);

    $minutes = intdiv($seconds, 60);
    $remaining = $seconds % 60;

    return $minutes . " นาที " . $remaining . " วินาที";
}

function thaiDate($timestamp) {

    return date("d/m/", $timestamp) .
        ((int) date("Y", $timestamp) + 543);
}

function validDate($value) {

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat(
        "!Y-m-d",
        $value
    );

    return $date &&
        $date->format("Y-m-d") === $value;
}


// ========================================
// ตัวกรองรายงาน
// ========================================

$showAll = isset($_GET["all"]);

$month = (string) (
    $_GET["month"] ?? date("Y-m")
);

$startDate = (string) ($_GET["start"] ?? "");
$endDate = (string) ($_GET["end"] ?? "");

if (
    !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)
) {
    $month = date("Y-m");
}

$error = "";
$warning = "";

$rows = [];
$dailyRows = [];

$workDays = 0;

$lateCount = 0;
$earlyCount = 0;
$onTimeCount = 0;

$totalLate = 0;
$totalEarly = 0;

if (
    ($startDate !== "" && !validDate($startDate)) ||
    ($endDate !== "" && !validDate($endDate))
) {

    $error = "วันที่ที่เลือกไม่ถูกต้อง";

} elseif (
    $startDate !== "" &&
    $endDate !== "" &&
    $startDate > $endDate
) {

    $error = "วันที่เริ่มต้นต้องไม่มากกว่าวันที่สิ้นสุด";

}


// ========================================
// ดึงข้อมูลเฉพาะพนักงาน
// ========================================

if ($error === "") {

    try {

        $checkins = firebaseGet("checkins");

        if (!is_array($checkins)) {
            throw new Exception("รูปแบบข้อมูลไม่ถูกต้อง");
        }

        /*
         * รองรับข้อมูลเก่าที่ไม่มี employee_id
         * เฉพาะกรณีที่ตรวจสอบแล้วว่าชื่อไม่ซ้ำ
         */

        $allowLegacyName = false;

        $hasLegacyRows = false;

        foreach ($checkins as $item) {

            if (
                is_array($item) &&
                empty($item["employee_id"]) &&
                ($item["employee"] ?? "") === $employeeName
            ) {
                $hasLegacyRows = true;
                break;
            }

        }

        if ($hasLegacyRows && $employeeName !== "") {

            try {

                $employees = firebaseGet("employees");
                $matchedIds = [];

                foreach ($employees as $id => $employee) {

                    if (
                        is_array($employee) &&
                        ($employee["fullname"] ?? "") === $employeeName
                    ) {

                        $matchedIds[] = (string) $id;

                    }

                }

                $allowLegacyName =
                    count($matchedIds) === 1 &&
                    $matchedIds[0] === $employeeId;

            } catch (Exception $ex) {

                $allowLegacyName = false;

            }

            if (!$allowLegacyName) {

                $warning =
                    "ข้อมูลเก่าบางรายการไม่มีรหัสพนักงาน " .
                    "จึงไม่สามารถยืนยันเจ้าของรายการได้";

            }

        }


        foreach ($checkins as $item) {

            if (!is_array($item)) {
                continue;
            }

            // ตรวจสอบเจ้าของข้อมูล

            if (!empty($item["employee_id"])) {

                if ((string) $item["employee_id"] !== $employeeId) {
                    continue;
                }

            } else {

                if (
                    !$allowLegacyName ||
                    ($item["employee"] ?? "") !== $employeeName
                ) {
                    continue;
                }

            }

            // ตรวจสอบ Timestamp

            if (
                empty($item["timestamp"]) ||
                !is_numeric($item["timestamp"])
            ) {
                continue;
            }

            $timestamp = (int) floor(
                $item["timestamp"] / 1000
            );

            $date = date("Y-m-d", $timestamp);

            // กรองช่วงวันที่

            if (!$showAll) {

                if ($startDate !== "" || $endDate !== "") {

                    if (
                        $startDate !== "" &&
                        $date < $startDate
                    ) {
                        continue;
                    }

                    if (
                        $endDate !== "" &&
                        $date > $endDate
                    ) {
                        continue;
                    }

                } else {

                    if (substr($date, 0, 7) !== $month) {
                        continue;
                    }

                }

            }

            $time = $item["time"] ?? date(
                "H:i:s",
                $timestamp
            );

            if (
                !preg_match(
                    '/^([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/',
                    $time
                )
            ) {

                $time = date("H:i:s", $timestamp);

            }

            $diff =
                timeToSeconds($time) -
                timeToSeconds($workTime);

            $row = [
                "timestamp" => $timestamp,
                "date" => $date,
                "time" => $time,
                "diff" => $diff,
                "distance" => $item["distance"] ?? null
            ];

            /*
             * หากวันเดียวกันมีหลายรายการ
             * ใช้การเช็คอินครั้งแรกในการสรุป
             */

            if (
                !isset($dailyRows[$date]) ||
                $timestamp < $dailyRows[$date]["timestamp"]
            ) {

                $dailyRows[$date] = $row;

            }

        }

        $rows = array_values($dailyRows);

        usort($rows, function ($a, $b) {

            return $b["timestamp"] <=> $a["timestamp"];

        });

        $workDays = count($rows);

        foreach ($rows as $row) {

            $diff = $row["diff"];

            if ($diff > 0) {

                $lateCount++;
                $totalLate += $diff;

            } elseif ($diff < 0) {

                $earlyCount++;
                $totalEarly += abs($diff);

            } else {

                $onTimeCount++;

            }

        }

    } catch (Exception $ex) {

        $error = "ไม่สามารถโหลดข้อมูลได้ กรุณาลองใหม่";

        error_log($ex->getMessage());

    }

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

<title>ข้อมูลการทำงานของฉัน</title>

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
    max-width: 900px;
    margin: auto;
}

.card {
    background: #fff;
    padding: 22px;
    border-radius: 16px;
    margin-bottom: 18px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

h2, h3 {
    margin-top: 0;
}

.small {
    font-size: 13px;
    color: #64748b;
}

.back {
    display: inline-block;
    margin-bottom: 18px;
    color: #2563eb;
    text-decoration: none;
    font-weight: 600;
}

.filters {
    display: grid;
    grid-template-columns:
        repeat(auto-fit, minmax(150px, 1fr));
    gap: 12px;
}

label {
    display: block;
    font-size: 13px;
    color: #475569;
    margin-bottom: 7px;
    font-weight: 600;
}

input {
    width: 100%;
    padding: 11px;
    border-radius: 8px;
    border: 1px solid #cbd5e1;
    font: inherit;
    background: white;
    min-width: 0;
}

.actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 15px;
}

.btn {
    display: inline-block;
    padding: 11px 16px;
    border: none;
    border-radius: 8px;
    font: inherit;
    color: white;
    cursor: pointer;
    text-decoration: none;
}

.blue {
    background: #2563eb;
}

.gray {
    background: #64748b;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
}

.stat {
    padding: 18px 14px;
    background: #f8fafc;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
}

.stat-label {
    font-size: 13px;
    color: #64748b;
}

.stat-value {
    font-size: 30px;
    font-weight: 700;
    margin: 7px 0;
}

.unit {
    font-size: 13px;
    font-weight: normal;
}

.green-text {
    color: #16a34a;
}

.red-text {
    color: #dc2626;
}

.time-summary {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-top: 12px;
}

.time-box {
    border-radius: 10px;
    padding: 14px;
    font-size: 14px;
}

.time-late {
    background: #fef2f2;
    color: #b91c1c;
}

.time-early {
    background: #f0fdf4;
    color: #15803d;
}

.income-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 0;
    border-bottom: 1px solid #e2e8f0;
    font-size: 14px;
}

.net-income {
    display: flex;
    justify-content: space-between;
    padding: 18px;
    margin-top: 15px;
    background: #eff6ff;
    color: #1d4ed8;
    border-radius: 10px;
    font-weight: 700;
}

.notice {
    padding: 12px;
    margin-top: 14px;
    background: #f1f5f9;
    border-radius: 8px;
    color: #64748b;
    font-size: 13px;
    line-height: 1.6;
}

.notice.error {
    background: #fef2f2;
    color: #b91c1c;
}

.notice.warning {
    background: #fffbeb;
    color: #92400e;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
}

th {
    background: #f8fafc;
    color: #475569;
}

th, td {
    padding: 14px 10px;
    text-align: left;
    white-space: nowrap;
    border-bottom: 1px solid #e2e8f0;
}

.badge {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.late {
    background: #fee2e2;
    color: #991b1b;
}

.early {
    background: #dcfce7;
    color: #166534;
}

.ontime {
    background: #e2e8f0;
    color: #334155;
}

.empty {
    padding: 30px 10px;
    text-align: center;
    color: #64748b;
}

.footer {
    color: #94a3b8;
    text-align: center;
    font-size: 12px;
    margin: 20px 0;
}

@media (min-width: 768px) {

    .stats-grid {
        grid-template-columns: repeat(4, 1fr);
    }

}

@media (max-width: 480px) {

    body {
        padding: 12px;
    }

    .card {
        padding: 16px;
    }

    .stat-value {
        font-size: 26px;
    }

}

</style>

</head>

<body>

<div class="container">

    <a href="index.php" class="back">
        ← กลับหน้าหลัก
    </a>


    <!-- ข้อมูลพนักงาน -->

    <div class="card">

        <h2>ข้อมูลการทำงานของฉัน</h2>

        <b><?= e($employeeName) ?></b>

        <div class="small">
            รหัสพนักงาน: <?= e($employeeId) ?>
        </div>

    </div>


    <!-- ตัวกรองรายงาน -->

    <div class="card">

        <h3>รอบการทำงาน</h3>

        <form method="get" action="report.php">

            <div class="filters">

                <div>

                    <label>เลือกเดือน</label>

                    <input
                        type="month"
                        name="month"
                        id="monthSelect"
                        value="<?= e($month) ?>"
                    >

                </div>

                <div>

                    <label>ตั้งแต่วันที่</label>

                    <input
                        type="date"
                        name="start"
                        id="startDate"
                        value="<?= e($startDate) ?>"
                    >

                </div>

                <div>

                    <label>ถึงวันที่</label>

                    <input
                        type="date"
                        name="end"
                        id="endDate"
                        value="<?= e($endDate) ?>"
                    >

                </div>

            </div>

            <div class="actions">

                <button class="btn blue" type="submit">
                    แสดงรายงาน
                </button>

                <a href="report.php" class="btn gray">
                    เดือนปัจจุบัน
                </a>

                <a href="report.php?all=1" class="btn gray">
                    ดูทั้งหมด
                </a>

            </div>

        </form>

        <?php if ($error !== ""): ?>

            <div class="notice error">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <?php if ($warning !== ""): ?>

            <div class="notice warning">
                <?= e($warning) ?>
            </div>

        <?php endif; ?>

    </div>


    <!-- สรุปการทำงาน -->

    <div class="card">

        <h3>สรุปการทำงาน</h3>

        <?php if ($error !== ""): ?>

            <div class="empty">
                ไม่สามารถแสดงข้อมูลสรุปได้
            </div>

        <?php else: ?>

            <div class="stats-grid">

                <div class="stat">

                    <div class="stat-label">
                        วันที่ลงเวลา
                    </div>

                    <div class="stat-value">
                        <?= $workDays ?>
                        <span class="unit">วัน</span>
                    </div>

                </div>

                <div class="stat">

                    <div class="stat-label">
                        มาเร็ว
                    </div>

                    <div class="stat-value green-text">
                        <?= $earlyCount ?>
                        <span class="unit">วัน</span>
                    </div>

                </div>

                <div class="stat">

                    <div class="stat-label">
                        ตรงเวลา
                    </div>

                    <div class="stat-value">
                        <?= $onTimeCount ?>
                        <span class="unit">วัน</span>
                    </div>

                </div>

                <div class="stat">

                    <div class="stat-label">
                        มาสาย
                    </div>

                    <div class="stat-value red-text">
                        <?= $lateCount ?>
                        <span class="unit">วัน</span>
                    </div>

                </div>

            </div>

            <div class="time-summary">

                <div class="time-box time-early">

                    มาเร็วสะสม<br>

                    <b>
                        <?= e(formatDuration($totalEarly)) ?>
                    </b>

                </div>

                <div class="time-box time-late">

                    มาสายสะสม<br>

                    <b>
                        <?= e(formatDuration($totalLate)) ?>
                    </b>

                </div>

            </div>

        <?php endif; ?>

    </div>


    <!-- เตรียมส่วนรายได้ -->

    <div class="card">

        <h3>รายได้ของฉัน</h3>

        <div class="income-row">
            <span>ค่าจ้าง / เงินเดือน</span>
            <b>—</b>
        </div>

        <div class="income-row">
            <span>ค่าคอมมิชชัน</span>
            <b class="green-text">—</b>
        </div>

        <div class="income-row">
            <span>รางวัลภารกิจ</span>
            <b class="green-text">—</b>
        </div>

        <div class="income-row">
            <span>รายการหักเงิน</span>
            <b class="red-text">—</b>
        </div>

        <div class="net-income">

            <span>รายได้สุทธิ</span>
            <span>— บาท</span>

        </div>

        <div class="notice">
            ยังไม่ได้เชื่อมต่อระบบคำนวณรายได้
        </div>

    </div>


    <!-- ประวัติการเข้างาน -->

    <div class="card">

        <h3>ประวัติการเข้างาน</h3>

        <?php if ($error !== ""): ?>

            <div class="empty">
                ไม่สามารถโหลดประวัติได้
            </div>

        <?php elseif (count($rows) === 0): ?>

            <div class="empty">
                ไม่พบข้อมูลในช่วงวันที่ที่เลือก
            </div>

        <?php else: ?>

            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>

                            <th>วันที่</th>
                            <th>เวลา</th>
                            <th>สถานะ</th>
                            <th>ระยะห่าง</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($rows as $row): ?>

                            <tr>

                                <td>
                                    <?= e(thaiDate($row["timestamp"])) ?>
                                </td>

                                <td>
                                    <?= e($row["time"]) ?>
                                </td>

                                <td>

                                    <?php if ($row["diff"] > 0): ?>

                                        <span class="badge late">

                                            สาย
                                            <?= e(formatDuration($row["diff"])) ?>

                                        </span>

                                    <?php elseif ($row["diff"] < 0): ?>

                                        <span class="badge early">

                                            เร็ว
                                            <?= e(formatDuration($row["diff"])) ?>

                                        </span>

                                    <?php else: ?>

                                        <span class="badge ontime">
                                            ตรงเวลา
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <?php if (is_numeric($row["distance"])): ?>

                                        <?= number_format(
                                            $row["distance"],
                                            1
                                        ) ?> ม.

                                    <?php else: ?>

                                        —

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </div>

    <div class="footer">

        Employee Management System

    </div>

</div>


<script>

const monthSelect = document.getElementById("monthSelect");
const startDate = document.getElementById("startDate");
const endDate = document.getElementById("endDate");

monthSelect.addEventListener("change", () => {

    startDate.value = "";
    endDate.value = "";

});

</script>

</body>
</html>
