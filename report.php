<?php

session_start();

date_default_timezone_set("Asia/Bangkok");

require_once __DIR__ . "/firebase.php";

header("Cache-Control: no-store");

if (!isset($_SESSION["employee_id"])) {
    header("Location: login.php");
    exit;
}

$employeeId = (string) $_SESSION["employee_id"];
$employeeName = $_SESSION["fullname"] ?? "";

$deductionsEnabled =
    getenv("ENABLE_PAYROLL_DEDUCTIONS") === "1";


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

function money($value) {

    return number_format((float) $value, 2);

}

function validDate($value) {

    if (!is_string($value)) {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat(
        "!Y-m-d",
        $value
    );

    return $date &&
        $date->format("Y-m-d") === $value;

}

function thaiDate($value) {

    $timestamp = strtotime($value);

    return date("d/m/", $timestamp) .

        ((int) date("Y", $timestamp) + 543);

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

    $seconds = abs((int) $seconds);

    return

        intdiv($seconds, 60) . " นาที " .

        ($seconds % 60) . " วินาที";

}


// ========================================
// เลือกช่วงรายงาน
// ========================================

$today = date("Y-m-d");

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

$startDate = $month . "-01";

$endDate = min(

    date("Y-m-t", strtotime($startDate)),

    $today

);

$startInput = $_GET["start"] ?? "";

$endInput = $_GET["end"] ?? "";

$error = "";
$warning = "";
$salaryError = "";

if ($startInput !== "" || $endInput !== "") {

    if (

        !validDate($startInput) ||

        !validDate($endInput) ||

        $startInput > $endInput ||

        $endInput > $today

    ) {

        $error = "กรุณาระบุช่วงวันที่ให้ถูกต้อง";

    } else {

        $startDate = $startInput;

        $endDate = $endInput;

    }

}

if ($startDate > $endDate) {

    $error = "ไม่สามารถเลือกรายงานในอนาคตได้";

}


// ========================================
// ตัวแปรสรุป
// ========================================

$employee = [];

$employeeType = "";

$rows = [];
$dailyRows = [];
$commissionRows = [];
$deductionRows = [];

$workDays = 0;
$offDays = 0;

$earlyCount = 0;
$lateCount = 0;
$onTimeCount = 0;

$totalEarly = 0;
$totalLate = 0;

$allowedOffDays = 0;
$deductibleOffDays = 0;
$extraWorkDays = 0;

$baseSalary = 0;
$extraPay = 0;
$salaryDeduction = 0;
$salaryPay = 0;

$commissionTotal = 0;

$deductionTotal = 0;
$totalDeductionSatang = 0;

$missionTotal = null;


// ========================================
// โหลดข้อมูลจาก Firebase
// ========================================

if ($error === "") {

    try {

        $employees = firebaseGet("employees") ?? [];

        $checkins = firebaseGet("checkins") ?? [];

        $commissions = firebaseGet("commissions") ?? [];

        if (

            !is_array($employees) ||

            !is_array($checkins) ||

            !is_array($commissions)

        ) {

            throw new RuntimeException(
                "รูปแบบฐานข้อมูลไม่ถูกต้อง"
            );

        }

        if (

            !isset($employees[$employeeId]) ||

            !is_array($employees[$employeeId])

        ) {

            throw new RuntimeException(
                "ไม่พบข้อมูลพนักงาน"
            );

        }

        $employee = $employees[$employeeId];

        $employeeName =
            $employee["fullname"] ?? "";

        $employeeType =
            $employee["employee_type"] ?? "fulltime";


        // =================================
        // ตรวจสอบชื่อซ้ำสำหรับข้อมูลเก่า
        // =================================

        $matchedIds = [];

        foreach ($employees as $id => $emp) {

            if (

                is_array($emp) &&

                ($emp["fullname"] ?? "") === $employeeName

            ) {

                $matchedIds[] = (string) $id;

            }

        }

        $allowLegacyName =

            $employeeName !== "" &&

            count($matchedIds) === 1 &&

            $matchedIds[0] === $employeeId;


        // =================================
        // ประวัติการเข้างาน
        // =================================

        foreach ($checkins as $item) {

            if (!is_array($item)) {
                continue;
            }

            if (!empty($item["employee_id"])) {

                if (

                    (string) $item["employee_id"] !==

                    $employeeId

                ) {

                    continue;

                }

            } else {

                if (

                    ($item["employee"] ?? "") !==

                    $employeeName

                ) {

                    continue;

                }

                if (!$allowLegacyName) {

                    $warning =
                        "ไม่สามารถยืนยันเจ้าของข้อมูลเก่าบางรายการได้";

                    continue;

                }

            }

            if (
                !is_numeric($item["timestamp"] ?? null)
            ) {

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

                $date < $startDate ||

                $date > $endDate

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

                $time = date(
                    "H:i:s",
                    $timestamp
                );

            }

            $diff =

                timeToSeconds($time) -

                timeToSeconds("08:00:00");

            $row = [

                "date" => $date,

                "time" => $time,

                "timestamp" => $timestamp,

                "diff" => $diff,

                "distance" =>
                    $item["distance"] ?? null

            ];

            // นับเช็คอินครั้งแรกของแต่ละวัน

            if (

                !isset($dailyRows[$date]) ||

                $timestamp <
                    $dailyRows[$date]["timestamp"]

            ) {

                $dailyRows[$date] = $row;

            }

        }

        ksort($dailyRows);

        $rows = array_values($dailyRows);

        $workDays = count($rows);

        foreach ($rows as $row) {

            if ($row["diff"] > 0) {

                $lateCount++;

                $totalLate += $row["diff"];

            } elseif ($row["diff"] < 0) {

                $earlyCount++;

                $totalEarly += abs($row["diff"]);

            } else {

                $onTimeCount++;

            }

        }


        // =================================
        // คำนวณค่าแรง
        // =================================

        $start = new DateTimeImmutable($startDate);

        $end = new DateTimeImmutable($endDate);

        $totalDays = $start->diff($end)->days + 1;

        $offDays = max(

            0,

            $totalDays - $workDays

        );


        // พนักงาน Part-time

        if ($employeeType === "parttime") {

            if (

                !is_numeric($employee["daily_wage"] ?? null) ||

                $employee["daily_wage"] < 0

            ) {

                $salaryError =
                    "ยังไม่ได้กำหนดค่าแรงรายวัน";

            } else {

                $dailyWage =
                    (float) $employee["daily_wage"];

                $baseSalary =

                    $workDays * $dailyWage;

                $salaryPay = $baseSalary;

            }


        // พนักงานประจำ

        } else {

            if (

                !is_numeric($employee["salary"] ?? null) ||

                $employee["salary"] < 0

            ) {

                $salaryError =
                    "ยังไม่ได้กำหนดเงินเดือน";

            } else {

                $monthlySalary =
                    (float) $employee["salary"];

                $perDay = $monthlySalary / 30;

                // หากไม่มีวันทำงาน
                // ไม่ให้สิทธิ์วันหยุดในสูตรประมาณการ

                $allowedOffDays = 0;

                if ($workDays > 0) {

                    $allowedOffDays = (int) floor(
                        $totalDays / 7
                    );

                }

                $deductibleOffDays = max(

                    0,

                    $offDays - $allowedOffDays

                );

                $extraWorkDays = max(

                    0,

                    $allowedOffDays - $offDays

                );

                $baseSalary =

                    $perDay * $totalDays;

                $salaryDeduction =

                    $deductibleOffDays * $perDay;

                $extraPay =

                    $extraWorkDays * $perDay;

                $salaryPay = max(

                    0,

                    $baseSalary -

                    $salaryDeduction +

                    $extraPay

                );

            }

        }


        // =================================
        // คำนวณค่าคอมมิชชัน
        // =================================

        foreach ($commissions as $item) {

            if (

                !is_array($item) ||

                !validDate($item["date"] ?? null)

            ) {

                continue;

            }

            $date = $item["date"];

            if (

                $date < $startDate ||

                $date > $endDate

            ) {

                continue;

            }

            $shares = $item["shares"] ?? [];

            if (

                !is_array($shares) ||

                !is_numeric($shares[$employeeId] ?? null)

            ) {

                continue;

            }

            $myShare =
                (float) $shares[$employeeId];

            $selectedEmployees =
                $item["employees"] ?? [];

            $commissionRows[] = [

                "date" => $date,

                "cups" =>
                    (int) ($item["cups"] ?? 0),

                "total_commission" =>
                    (float) ($item["total_commission"] ?? 0),

                "people_count" =>

                    is_array($selectedEmployees)

                    ? count($selectedEmployees)

                    : 0,

                "my_share" => $myShare

            ];

            $commissionTotal += $myShare;

        }

        usort(

            $commissionRows,

            function ($a, $b) {

                return strcmp(

                    $a["date"],

                    $b["date"]

                );

            }

        );


        // =================================
        // ระบบรายการหักเงินรายบุคคล
        // =================================

        if ($deductionsEnabled) {

            $deductions =

                firebaseGet("deductions") ?? [];

            if (!is_array($deductions)) {

                throw new RuntimeException(
                    "รูปแบบรายการหักเงินไม่ถูกต้อง"
                );

            }

            foreach ($deductions as $id => $item) {

                if (!is_array($item)) {

                    continue;

                }

                // แสดงเฉพาะข้อมูลของตัวเอง

                if (

                    (string) ($item["employee_id"] ?? "") !==

                    $employeeId

                ) {

                    continue;

                }

                $date = $item["date"] ?? "";

                if (

                    !validDate($date) ||

                    $date < $startDate ||

                    $date > $endDate

                ) {

                    continue;

                }

                $amountSatang =
                    $item["amount_satang"] ?? 0;

                if (

                    !is_int($amountSatang) ||

                    $amountSatang <= 0

                ) {

                    throw new RuntimeException(
                        "ข้อมูลจำนวนเงินไม่ถูกต้อง"
                    );

                }

                $status =
                    $item["status"] ?? "";

                $deductionRows[] = [

                    "id" => $id,

                    "date" => $date,

                    "reason" =>
                        $item["reason"] ?? "",

                    "amount" =>
                        $amountSatang / 100,

                    "status" => $status

                ];

                // หักเฉพาะรายการที่ยืนยันแล้ว

                if ($status === "approved") {

                    $totalDeductionSatang +=
                        $amountSatang;

                }

            }

            $deductionTotal =

                $totalDeductionSatang / 100;

            usort(

                $deductionRows,

                function ($a, $b) {

                    return strcmp(

                        $b["date"],

                        $a["date"]

                    );

                }

            );

        }

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        $error =
            "ไม่สามารถโหลดข้อมูลได้ กรุณาลองใหม่";

    }

}


// ========================================
// รายได้สุทธิ
// ========================================

// ========================================
// คำนวณเงินรางวัลภารกิจ
// ========================================

$missionTotal = 0;

$missionRows = [];

if ($error === "") {

    try {

        $missionData = firebaseMissionRewards(

            $employeeId,

            $startDate,

            $endDate

        );

        $missionTotal = $missionData["total"];

        $missionRows = $missionData["rows"];

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        $error = "ไม่สามารถโหลดเงินรางวัลภารกิจได้";

    }

}


// ========================================
// รายได้สุทธิ
// ========================================

$grossIncome =

    $salaryPay +

    $commissionTotal +

    $missionTotal;

$currentIncome =

    $grossIncome -

    $deductionTotal;

?>

<!DOCTYPE html>

<html lang="th">

<head>

<meta charset="utf-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>รายได้และประวัติการทำงาน</title>

<style>

* {
    box-sizing: border-box;
}

body {

    margin: 0;

    padding: 16px;

    font-family: system-ui, sans-serif;

    background: #f1f5f9;

    color: #0f172a;

}

.container {

    max-width: 900px;

    margin: auto;

}

.card {

    background: white;

    border-radius: 16px;

    padding: 20px;

    margin-bottom: 16px;

    box-shadow: 0 3px 12px rgba(0,0,0,.04);

}

h2, h3 {

    margin: 0 0 16px;

}

.small {

    font-size: 13px;

    color: #64748b;

}

.back {

    color: #2563eb;

    text-decoration: none;

    display: inline-block;

    margin-bottom: 15px;

    font-weight: 600;

}

.filters {

    display: grid;

    grid-template-columns:

        repeat(auto-fit,minmax(150px,1fr));

    gap: 12px;

}

label {

    display: block;

    font-size: 13px;

    margin-bottom: 6px;

    color: #475569;

}

input {

    width: 100%;

    min-width: 0;

    padding: 12px;

    border: 1px solid #cbd5e1;

    border-radius: 9px;

    font: inherit;

}

.btn {

    display: inline-block;

    padding: 12px 15px;

    border: none;

    background: #2563eb;

    color: white;

    border-radius: 9px;

    font: inherit;

    text-decoration: none;

    cursor: pointer;

}

.btn-gray {

    background: #64748b;

}

.actions {

    display: flex;

    gap: 8px;

    flex-wrap: wrap;

    margin-top: 14px;

}

.income-card {

    background: #1e40af;

    color: white;

    padding: 24px;

    border-radius: 16px;

    margin-bottom: 16px;

}

.income-value {

    font-size: 38px;

    font-weight: 700;

    margin: 10px 0;

}

.income-date {

    font-size: 13px;

    opacity: .85;

}

.income-breakdown {

    display: flex;

    flex-wrap: wrap;

    gap: 20px;

    margin-top: 18px;

    font-size: 14px;

}

.stats {

    display: grid;

    grid-template-columns: repeat(2,1fr);

    gap: 10px;

}

.stat {

    padding: 14px;

    border: 1px solid #e2e8f0;

    border-radius: 10px;

    background: #f8fafc;

}

.stat-label {

    font-size: 13px;

    color: #64748b;

}

.stat-value {

    font-size: 24px;

    font-weight: 700;

    margin-top: 6px;

}

.green {

    color: #16a34a;

}

.red {

    color: #dc2626;

}

.income-row {

    display: flex;

    justify-content: space-between;

    padding: 14px 0;

    gap: 12px;

    border-bottom: 1px solid #e2e8f0;

    font-size: 14px;

}

.total {

    display: flex;

    justify-content: space-between;

    gap: 10px;

    background: #eff6ff;

    color: #1d4ed8;

    padding: 16px;

    border-radius: 10px;

    margin-top: 15px;

    font-weight: 700;

}

.table-wrap {

    overflow-x: auto;

}

table {

    width: 100%;

    border-collapse: collapse;

    font-size: 14px;

}

th,td {

    padding: 12px 9px;

    border-bottom: 1px solid #e2e8f0;

    white-space: nowrap;

    text-align: center;

}

th {

    background: #f8fafc;

    color: #475569;

}

.badge {

    display: inline-block;

    padding: 5px 9px;

    border-radius: 20px;

    font-size: 12px;

    font-weight: 600;

}

.badge-green {

    background: #dcfce7;

    color: #166534;

}

.badge-red {

    background: #fee2e2;

    color: #991b1b;

}

.badge-gray {

    background: #e2e8f0;

    color: #334155;

}

.badge-yellow {

    background: #fef3c7;

    color: #92400e;

}

.notice {

    background: #f8fafc;

    color: #64748b;

    padding: 12px;

    border-radius: 9px;

    font-size: 13px;

    margin-top: 12px;

    line-height: 1.6;

}

.warning {

    background: #fffbeb;

    color: #92400e;

}

.error {

    background: #fef2f2;

    color: #dc2626;

}

.empty {

    text-align: center;

    color: #64748b;

    padding: 25px;

}

.reason {

    white-space: normal;

    min-width: 150px;

    max-width: 400px;

    overflow-wrap: anywhere;

    text-align: left;

}

@media(min-width:768px) {

    .stats {

        grid-template-columns: repeat(4,1fr);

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

        <h2>รายได้ของฉัน</h2>

        <b><?= e($employeeName) ?></b>

        <div class="small">

            รหัสพนักงาน: <?= e($employeeId) ?>

        </div>

        <?php if (!empty($employee)): ?>

            <div class="small">

                <?= $employeeType === "parttime"

                    ? "พนักงาน Part-time"

                    : "พนักงานประจำ" ?>

            </div>

        <?php endif; ?>

    </div>


    <!-- ตัวกรองรายงาน -->

    <div class="card">

        <h3>เลือกรอบรายงาน</h3>

        <form method="get">

            <div class="filters">

                <div>

                    <label>เลือกเดือน</label>

                    <input
                        type="month"
                        id="monthSelect"
                        name="month"
                        value="<?= e($month) ?>"
                        max="<?= date("Y-m") ?>"
                    >

                </div>

                <div>

                    <label>วันที่เริ่มต้น</label>

                    <input
                        type="date"
                        id="startDate"
                        name="start"
                        value="<?= e($startDate) ?>"
                        max="<?= e($today) ?>"
                    >

                </div>

                <div>

                    <label>วันที่สิ้นสุด</label>

                    <input
                        type="date"
                        id="endDate"
                        name="end"
                        value="<?= e($endDate) ?>"
                        max="<?= e($today) ?>"
                    >

                </div>

            </div>

            <div class="actions">

                <button type="submit" class="btn">

                    แสดงรายงาน

                </button>

                <a href="report.php" class="btn btn-gray">

                    เดือนปัจจุบัน

                </a>

            </div>

        </form>

    </div>


    <?php if ($error !== ""): ?>

        <div class="card">

            <div class="notice error">

                <?= e($error) ?>

            </div>

        </div>

    <?php else: ?>


        <!-- รายได้สุทธิ -->

        <div class="income-card">

            <div>

                <?= $deductionsEnabled

                    ? "รายได้สุทธิประมาณการ"

                    : "รายได้สะสมประมาณการ" ?>

            </div>

            <div class="income-value">

                <?php if ($salaryError === ""): ?>

                    ฿<?= money($currentIncome) ?>

                <?php else: ?>

                    —

                <?php endif; ?>

            </div>

            <div class="income-date">

                <?= e(thaiDate($startDate)) ?>

                -

                <?= e(thaiDate($endDate)) ?>

            </div>

            <?php if (

                $salaryError === "" &&

                $deductionsEnabled

            ): ?>

                <div class="income-breakdown">

                    <div>

                        รายได้ก่อนหัก<br>

                        <b>฿<?= money($grossIncome) ?></b>

                    </div>

                    <div>

                        รางวัลภารกิจ (รวมในรายได้ก่อนหัก)<br>

                        <b>+฿<?= money($missionTotal) ?></b>

                    </div>

                    <div>

                        รายการหักเพิ่มเติม<br>

                        <b>-฿<?= money($deductionTotal) ?></b>

                    </div>

                </div>

            <?php endif; ?>

        </div>


        <!-- สรุปเวลาเข้างาน -->

        <div class="card">

            <h3>สรุปการเข้างาน</h3>

            <div class="stats">

                <div class="stat">

                    <div class="stat-label">

                        วันทำงาน

                    </div>

                    <div class="stat-value">

                        <?= $workDays ?> วัน

                    </div>

                </div>

                <div class="stat">

                    <div class="stat-label">

                        วันที่ไม่ได้ลงเวลา

                    </div>

                    <div class="stat-value">

                        <?= $offDays ?> วัน

                    </div>

                </div>

                <div class="stat">

                    <div class="stat-label">

                        มาเร็ว

                    </div>

                    <div class="stat-value green">

                        <?= $earlyCount ?> วัน

                    </div>

                </div>

                <div class="stat">

                    <div class="stat-label">

                        มาสาย

                    </div>

                    <div class="stat-value red">

                        <?= $lateCount ?> วัน

                    </div>

                </div>

            </div>

            <div class="notice">

                มาเร็วสะสม:

                <b class="green">

                    <?= e(duration($totalEarly)) ?>

                </b>

                <br>

                มาสายสะสม:

                <b class="red">

                    <?= e(duration($totalLate)) ?>

                </b>

            </div>

            <?php if ($warning !== ""): ?>

                <div class="notice warning">

                    <?= e($warning) ?>

                </div>

            <?php endif; ?>

        </div>


        <!-- รายละเอียดรายได้ -->

        <div class="card">

            <h3>รายละเอียดรายได้</h3>

            <?php if ($salaryError !== ""): ?>

                <div class="notice warning">

                    <?= e($salaryError) ?>

                </div>

            <?php else: ?>

                <div class="income-row">

                    <span>ค่าจ้างตามรอบ</span>

                    <b><?= money($baseSalary) ?></b>

                </div>

                <?php if ($employeeType !== "parttime"): ?>

                    <div class="income-row">

                        <span>

                            ค่าแรงเพิ่มจากสิทธิ์วันหยุดที่ไม่ได้ใช้

                        </span>

                        <b class="green">

                            +<?= money($extraPay) ?>

                        </b>

                    </div>

                    <div class="income-row">

                        <span>

                            หยุดเกินสิทธิ์ตามสูตรเดิม

                        </span>

                        <b class="red">

                            -<?= money($salaryDeduction) ?>

                        </b>

                    </div>

                <?php endif; ?>

                <div class="income-row">

                    <span>ค่าจ้างหลังคำนวณ</span>

                    <b><?= money($salaryPay) ?></b>

                </div>

            <?php endif; ?>

            <div class="income-row">

                <span>ค่าคอมมิชชัน</span>

                <b class="green">

                    +<?= money($commissionTotal) ?>

                </b>

            </div>

            <div class="income-row">

                <span>รางวัลภารกิจ</span>

                <b class="green">

                    +<?= money($missionTotal) ?>

                </b>

            </div>

            <div class="income-row">

                <span>รายการหักเพิ่มเติม</span>

                <?php if ($deductionsEnabled): ?>

                    <b class="red">

                        -<?= money($deductionTotal) ?>

                    </b>

                <?php else: ?>

                    <span class="small">

                        ยังไม่เปิดใช้งาน

                    </span>

                <?php endif; ?>

            </div>

            <div class="total">

                <span>

                    <?= $deductionsEnabled

                        ? "รายได้สุทธิ"

                        : "รวมรายได้ปัจจุบัน" ?>

                </span>

                <span>

                    <?= $salaryError === ""

                        ? money($currentIncome) . " บาท"

                        : "—" ?>

                </span>

            </div>

            <div class="notice">

                ยอดคำนวณตามสูตรเดิมของร้าน

                ยังไม่ใช่ยอดเงินเดือนที่ยืนยันแล้ว

            </div>

        </div>


        <!-- รายละเอียดรางวัลภารกิจ -->

        <div class="card">

            <h3>🎯 รางวัลภารกิจของฉัน</h3>

            <?php if (empty($missionRows)): ?>

                <div class="empty">ไม่มีรางวัลภารกิจในช่วงนี้</div>

            <?php else: ?>

                <div class="table-wrap">

                    <table>
                        <thead>
                            <tr>
                                <th>วันที่อนุมัติ</th>
                                <th>ภารกิจ</th>
                                <th>รางวัลรวม</th>
                                <th>จำนวนคน</th>
                                <th>ได้รับ</th>
                            </tr>
                        </thead>
                        <tbody>

                            <?php foreach ($missionRows as $row): ?>

                                <tr>
                                    <td><?= e(thaiDate($row["date"])) ?></td>
                                    <td class="reason"><?= e($row["title"]) ?></td>
                                    <td><?= money($row["total_reward"]) ?></td>
                                    <td><?= (int) $row["people_count"] ?></td>
                                    <td class="green">+<?= money($row["my_reward"]) ?></td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>
                    </table>

                </div>

                <div class="total">
                    <span>รวมรางวัลภารกิจ</span>
                    <span class="green"><?= money($missionTotal) ?> บาท</span>
                </div>

            <?php endif; ?>

            <div class="actions">
                <a href="missions.php" class="btn">ดูภารกิจทั้งหมด</a>
            </div>

        </div>

        <!-- รายละเอียดรายการหักเงิน -->

        <div class="card">

            <h3>รายการหักเงินของฉัน</h3>

            <?php if (!$deductionsEnabled): ?>

                <div class="notice">

                    ระบบรายการหักเงินยังไม่เปิดใช้งาน

                </div>

            <?php elseif (empty($deductionRows)): ?>

                <div class="empty">

                    ไม่มีรายการหักเงินในช่วงนี้

                </div>

            <?php else: ?>

                <div class="table-wrap">

                    <table>

                        <thead>

                            <tr>

                                <th>วันที่</th>

                                <th>รายละเอียด</th>

                                <th>จำนวนเงิน</th>

                                <th>สถานะ</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($deductionRows as $row): ?>

                                <tr>

                                    <td>

                                        <?= e(thaiDate($row["date"])) ?>

                                    </td>

                                    <td class="reason">

                                        <?= e($row["reason"]) ?>

                                    </td>

                                    <td class="red">

                                        <?= money($row["amount"]) ?>

                                    </td>

                                    <td>

                                        <?php if ($row["status"] === "approved"): ?>

                                            <span class="badge badge-red">

                                                ยืนยันแล้ว

                                            </span>

                                        <?php elseif ($row["status"] === "pending"): ?>

                                            <span class="badge badge-yellow">

                                                รอยืนยัน

                                            </span>

                                        <?php elseif ($row["status"] === "cancelled"): ?>

                                            <span class="badge badge-gray">

                                                ยกเลิกแล้ว

                                            </span>

                                        <?php else: ?>

                                            ไม่ทราบสถานะ

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <div class="total">

                    <span>ยอดหักที่ยืนยันแล้ว</span>

                    <span class="red">

                        -<?= money($deductionTotal) ?> บาท

                    </span>

                </div>

                <div class="notice">

                    รายการที่รอยืนยันหรือถูกยกเลิก

                    จะไม่ถูกนำไปหักจากรายได้

                </div>

            <?php endif; ?>

        </div>


        <!-- ตารางค่าคอมมิชชัน -->

        <div class="card">

            <h3>รายละเอียดค่าคอมมิชชัน</h3>

            <?php if (empty($commissionRows)): ?>

                <div class="empty">

                    ไม่มีค่าคอมมิชชันในช่วงนี้

                </div>

            <?php else: ?>

                <div class="table-wrap">

                    <table>

                        <thead>

                            <tr>

                                <th>วันที่</th>

                                <th>จำนวนแก้ว</th>

                                <th>ค่าคอมรวม</th>

                                <th>จำนวนคน</th>

                                <th>ได้รับ</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($commissionRows as $row): ?>

                                <tr>

                                    <td>

                                        <?= e(thaiDate($row["date"])) ?>

                                    </td>

                                    <td>

                                        <?= $row["cups"] ?>

                                    </td>

                                    <td>

                                        <?= money($row["total_commission"]) ?>

                                    </td>

                                    <td>

                                        <?= $row["people_count"] ?>

                                    </td>

                                    <td class="green">

                                        <?= money($row["my_share"]) ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <div class="total">

                    <span>รวมค่าคอมมิชชัน</span>

                    <span>

                        <?= money($commissionTotal) ?> บาท

                    </span>

                </div>

            <?php endif; ?>

        </div>


        <!-- ตารางประวัติลงเวลา -->

        <div class="card">

            <h3>ประวัติการเข้างาน</h3>

            <?php if (empty($rows)): ?>

                <div class="empty">

                    ไม่พบข้อมูลการเข้างาน

                </div>

            <?php else: ?>

                <div class="table-wrap">

                    <table>

                        <thead>

                            <tr>

                                <th>วันที่</th>

                                <th>เวลา</th>

                                <th>สถานะ</th>

                                <th>ต่างจากเวลา</th>

                                <th>ระยะห่าง</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($rows as $row): ?>

                                <tr>

                                    <td>

                                        <?= e(thaiDate($row["date"])) ?>

                                    </td>

                                    <td>

                                        <?= e($row["time"]) ?>

                                    </td>

                                    <td>

                                        <?php if ($row["diff"] > 0): ?>

                                            <span class="badge badge-red">

                                                มาสาย

                                            </span>

                                        <?php elseif ($row["diff"] < 0): ?>

                                            <span class="badge badge-green">

                                                มาเร็ว

                                            </span>

                                        <?php else: ?>

                                            <span class="badge badge-gray">

                                                ตรงเวลา

                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <?= e(duration($row["diff"])) ?>

                                    </td>

                                    <td>

                                        <?= is_numeric($row["distance"])

                                            ? number_format(
                                                $row["distance"], 1
                                            ) . " ม."

                                            : "—" ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</div>

<script>

document.getElementById("monthSelect")
    .addEventListener("change", () => {

        document.getElementById("startDate").value = "";

        document.getElementById("endDate").value = "";

    });

</script>

</body>

</html>
