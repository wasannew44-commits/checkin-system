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

$adminId = (string) $_SESSION["employee_id"];
$adminName = $_SESSION["fullname"] ?? "";

// เปิดใช้งานหลังจากปิด Firebase Public Rules แล้ว
$deductionsEnabled =
    getenv("ENABLE_PAYROLL_DEDUCTIONS") === "1";

if (empty($_SESSION["admin_report_csrf"])) {

    $_SESSION["admin_report_csrf"] =
        bin2hex(random_bytes(32));

}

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

    $time = strtotime($value);

    return date("d/m/", $time) .
        ((int) date("Y", $time) + 543);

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

    return intdiv($seconds, 60) .
        " นาที " . ($seconds % 60) .
        " วินาที";

}

function amountToSatang($amount) {

    if (
        !is_string($amount) ||
        !preg_match(
            '/^\d{1,7}(\.\d{1,2})?$/',
            $amount
        )
    ) {

        throw new InvalidArgumentException(
            "จำนวนเงินไม่ถูกต้อง"
        );

    }

    $parts = explode(".", $amount);

    $satang =

        ((int) $parts[0] * 100) +

        (int) str_pad(
            $parts[1] ?? "",
            2,
            "0",
            STR_PAD_RIGHT
        );

    if ($satang <= 0) {

        throw new InvalidArgumentException(
            "จำนวนเงินต้องมากกว่า 0 บาท"
        );

    }

    return $satang;

}


// ========================================
// ตัวกรอง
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

$selectedId = (string) ($_GET["employee"] ?? "");

$error = "";
$warning = "";
$salaryError = "";

$success = $_SESSION["admin_report_flash"] ?? "";

unset($_SESSION["admin_report_flash"]);

$startInput = $_GET["start"] ?? "";
$endInput = $_GET["end"] ?? "";

if ($startInput !== "" || $endInput !== "") {

    if (
        validDate($startInput) &&
        validDate($endInput) &&
        $startInput <= $endInput &&
        $endInput <= $today
    ) {

        $startDate = $startInput;
        $endDate = $endInput;

    } else {

        $error = "กรุณาระบุช่วงวันที่ให้ถูกต้อง";

    }

}

if ($startDate > $endDate) {

    $error = "ไม่สามารถเลือกรายงานในอนาคตได้";

}


// ========================================
// ตัวแปรข้อมูล
// ========================================

$employees = [];
$checkins = [];
$commissions = [];
$deductions = [];

$attendanceByDay = [];

$attendanceRows = [];
$commissionRows = [];
$deductionRows = [];

$workDays = 0;
$offDays = 0;

$earlyCount = 0;
$lateCount = 0;

$totalEarly = 0;
$totalLate = 0;

$allowedOffDays = 0;
$deductibleOffDays = 0;
$extraWorkDays = 0;

$baseSalary = 0;
$salaryPay = 0;
$extraPay = 0;
$salaryDeduction = 0;

$commissionTotal = 0;
$deductionTotal = 0;

$selectedEmployee = null;


// ========================================
// โหลดข้อมูล
// ========================================

try {

    $employees = firebaseGet("employees") ?? [];

    // ตรวจสอบสิทธิ์แอดมินจากฐานข้อมูลอีกครั้ง

    if (
        !isset($employees[$adminId]) ||
        ($employees[$adminId]["role"] ?? "") !== "admin"
    ) {

        http_response_code(403);

        exit("ไม่มีสิทธิ์เข้าถึง");

    }

    $adminName =
        $employees[$adminId]["fullname"] ?? $adminName;

    $checkins = firebaseGet("checkins") ?? [];

    $commissions = firebaseGet("commissions") ?? [];

    if ($deductionsEnabled) {

        $deductions = firebaseGet("deductions") ?? [];

    }


    // ====================================
    // บันทึกข้อมูลจากแอดมิน
    // ====================================

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        $csrf = $_POST["csrf_token"] ?? "";

        if (
            !is_string($csrf) ||
            !hash_equals(
                $_SESSION["admin_report_csrf"],
                $csrf
            )
        ) {

            throw new InvalidArgumentException(
                "กรุณารีเฟรชหน้าแล้วลองใหม่"
            );

        }

        $action = $_POST["action"] ?? "";


        // ================================
        // บันทึกค่าคอมมิชชัน
        // ================================

        if ($action === "save_commission") {

            $date = $_POST["commission_date"] ?? "";

            $cupsInput = $_POST["cups"] ?? "";

            $ids = $_POST["employees"] ?? [];

            if (

                !validDate($date) ||

                $date > $today ||

                !is_string($cupsInput) ||

                !preg_match('/^[1-9]\d{0,5}$/', $cupsInput) ||

                !is_array($ids)

            ) {

                throw new InvalidArgumentException(
                    "กรุณากรอกข้อมูลค่าคอมให้ถูกต้อง"
                );

            }

            $cups = (int) $cupsInput;

            foreach ($ids as $id) {

                if (!is_string($id)) {

                    throw new InvalidArgumentException(
                        "รหัสพนักงานไม่ถูกต้อง"
                    );

                }

            }

            $ids = array_values(
                array_unique($ids)
            );

            if (count($ids) === 0) {

                throw new InvalidArgumentException(
                    "กรุณาเลือกพนักงาน"
                );

            }

            foreach ($ids as $id) {

                if (!isset($employees[$id])) {

                    throw new InvalidArgumentException(
                        "ไม่พบข้อมูลพนักงาน"
                    );

                }

            }

            // ค่าคอม 2 บาทต่อแก้ว

            $totalSatang = $cups * 200;

            $count = count($ids);

            $shareSatang = intdiv(
                $totalSatang,
                $count
            );

            $remainder = $totalSatang % $count;

            $shares = [];

            $employeeMap = [];

            // แบ่งเศษสตางค์ให้ยอดรวมตรงกัน

            sort($ids, SORT_STRING);

            foreach ($ids as $index => $id) {

                $amount =

                    $shareSatang +

                    ($index < $remainder ? 1 : 0);

                $shares[$id] = $amount / 100;

                $employeeMap[$id] = true;

            }

            firebasePush("commissions", [

                "date" => $date,

                "cups" => $cups,

                "total_commission" =>
                    $totalSatang / 100,

                "employees" => $employeeMap,

                "shares" => $shares,

                "commission_per_cup" => 2,

                "created_by" => $adminId,

                "created_at" => (int) round(
                    microtime(true) * 1000
                )

            ]);

            $_SESSION["admin_report_flash"] =
                "บันทึกค่าคอมมิชชันสำเร็จ";

        }


        // ================================
        // เพิ่มรายการหักเงิน
        // ================================

        elseif ($action === "add_deduction") {

            if (!$deductionsEnabled) {

                throw new InvalidArgumentException(
                    "ระบบหักเงินยังไม่เปิดใช้งาน"
                );

            }

            $id = (string) ($_POST["deduction_employee"] ?? "");

            $date = $_POST["deduction_date"] ?? "";

            $amount = $_POST["amount"] ?? "";

            $reason = trim($_POST["reason"] ?? "");

            if (

                !isset($employees[$id]) ||

                !validDate($date) ||

                $date > $today ||

                $reason === "" ||

                strlen($reason) > 1500

            ) {

                throw new InvalidArgumentException(
                    "กรุณากรอกข้อมูลรายการหักให้ครบ"
                );

            }

            $amountSatang = amountToSatang($amount);

            firebasePush("deductions", [

                "employee_id" => $id,

                "employee_name" =>
                    $employees[$id]["fullname"] ?? "",

                "date" => $date,

                "amount_satang" => $amountSatang,

                "reason" => $reason,

                "status" => "pending",

                "created_by" => $adminId,

                "created_at" => (int) round(
                    microtime(true) * 1000
                )

            ]);

            $_SESSION["admin_report_flash"] =
                "เพิ่มรายการหักสำเร็จ รอการยืนยัน";

        }


        // ================================
        // ยืนยันหรือยกเลิกรายการหัก
        // ================================

        elseif (

            $action === "approve_deduction" ||

            $action === "cancel_deduction"

        ) {

            if (!$deductionsEnabled) {

                throw new InvalidArgumentException(
                    "ระบบหักเงินยังไม่เปิดใช้งาน"
                );

            }

            $recordId =
                (string) ($_POST["record_id"] ?? "");

            if (!isset($deductions[$recordId])) {

                throw new InvalidArgumentException(
                    "ไม่พบรายการหัก"
                );

            }

            $record = firebaseGet(
                "deductions/" . $recordId
            );

            if (!is_array($record)) {

                throw new InvalidArgumentException(
                    "ไม่พบข้อมูลรายการ"
                );

            }

            $status = $record["status"] ?? "";

            if ($action === "approve_deduction") {

                if (
                    $status !== "pending" ||
                    ($_POST["confirm_review"] ?? "") !== "1"
                ) {

                    throw new InvalidArgumentException(
                        "กรุณาตรวจสอบรายการก่อนยืนยัน"
                    );

                }

                $newStatus = "approved";

            } else {

                if (
                    !in_array(
                        $status,
                        ["pending", "approved"],
                        true
                    )
                ) {

                    throw new InvalidArgumentException(
                        "ไม่สามารถยกเลิกรายการนี้ได้"
                    );

                }

                $newStatus = "cancelled";

            }

            firebaseUpdate(

                "deductions/" . $recordId,

                [

                    "status" => $newStatus,

                    "updated_by" => $adminId,

                    "updated_at" => (int) round(
                        microtime(true) * 1000
                    )

                ]

            );

            $_SESSION["admin_report_flash"] =

                $newStatus === "approved"

                ? "ยืนยันรายการหักสำเร็จ"

                : "ยกเลิกรายการสำเร็จ";

        } else {

            throw new InvalidArgumentException(
                "ไม่พบคำสั่งที่ต้องการ"
            );

        }

        // เปลี่ยน Token หลังบันทึกสำเร็จ

        $_SESSION["admin_report_csrf"] =
            bin2hex(random_bytes(32));

        // ป้องกันการส่งซ้ำจากการรีเฟรช

        header(

            "Location: admin_report.php?" .

            http_build_query([

                "employee" => $selectedId,

                "month" => $month,

                "start" => $startDate,

                "end" => $endDate

            ])

        );

        exit;

    }


    // ====================================
    // จัดทำรายชื่อพนักงานและชื่อซ้ำ
    // ====================================

    $nameMap = [];

    foreach ($employees as $id => $employee) {

        if (!is_array($employee)) {
            continue;
        }

        $name = $employee["fullname"] ?? "";

        $nameMap[$name][] = (string) $id;

    }

    $dailyRows = [];

    foreach ($checkins as $item) {

        if (

            !is_array($item) ||

            !is_numeric($item["timestamp"] ?? null)

        ) {
            continue;
        }

        $id = (string) ($item["employee_id"] ?? "");

        if ($id === "") {

            $name = $item["employee"] ?? "";

            $matches = $nameMap[$name] ?? [];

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

        $date = date("Y-m-d", $timestamp);

        $attendanceByDay[$date][$id] = true;

        if (

            $id !== $selectedId ||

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

            $time = date("H:i:s", $timestamp);

        }

        $diff =

            timeToSeconds($time) -

            timeToSeconds("08:00:00");

        $row = [

            "date" => $date,

            "time" => $time,

            "timestamp" => $timestamp,

            "diff" => $diff

        ];

        if (

            !isset($dailyRows[$date]) ||

            $timestamp <
                $dailyRows[$date]["timestamp"]

        ) {

            $dailyRows[$date] = $row;

        }

    }


    // ====================================
    // คำนวณรายได้พนักงานที่เลือก
    // ====================================

    if (

        $error === "" &&

        isset($employees[$selectedId])

    ) {

        $selectedEmployee =
            $employees[$selectedId];

        ksort($dailyRows);

        $attendanceRows =
            array_values($dailyRows);

        $workDays = count($attendanceRows);

        foreach ($attendanceRows as $row) {

            if ($row["diff"] > 0) {

                $lateCount++;

                $totalLate += $row["diff"];

            } elseif ($row["diff"] < 0) {

                $earlyCount++;

                $totalEarly += abs($row["diff"]);

            }

        }

        $start = new DateTimeImmutable($startDate);

        $end = new DateTimeImmutable($endDate);

        $totalDays = $start->diff($end)->days + 1;

        $offDays = max(

            0,

            $totalDays - $workDays

        );

        $employeeType =
            $selectedEmployee["employee_type"]
            ?? "fulltime";

        if ($employeeType === "parttime") {

            $dailyWage =
                $selectedEmployee["daily_wage"] ?? null;

            if (
                !is_numeric($dailyWage) ||
                $dailyWage < 0
            ) {

                $salaryError =
                    "ยังไม่ได้กำหนดค่าแรงรายวัน";

            } else {

                $baseSalary =
                    $workDays * (float) $dailyWage;

                $salaryPay = $baseSalary;

            }

        } else {

            $monthlySalary =
                $selectedEmployee["salary"] ?? null;

            if (
                !is_numeric($monthlySalary) ||
                $monthlySalary < 0
            ) {

                $salaryError =
                    "ยังไม่ได้กำหนดเงินเดือน";

            } else {

                $perDay = (float) $monthlySalary / 30;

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


        // คำนวณค่าคอมมิชชัน

        foreach ($commissions as $item) {

            if (

                !is_array($item) ||

                !validDate($item["date"] ?? null) ||

                $item["date"] < $startDate ||

                $item["date"] > $endDate

            ) {
                continue;
            }

            $shares = $item["shares"] ?? [];

            if (
                !is_numeric($shares[$selectedId] ?? null)
            ) {
                continue;
            }

            $myShare =
                (float) $shares[$selectedId];

            $commissionTotal += $myShare;

            $commissionRows[] = [

                "date" => $item["date"],

                "cups" => $item["cups"] ?? 0,

                "total" =>
                    $item["total_commission"] ?? 0,

                "people" =>
                    count($item["employees"] ?? []),

                "share" => $myShare

            ];

        }


        // คำนวณเฉพาะรายการหักที่ยืนยันแล้ว

        if ($deductionsEnabled) {

            foreach ($deductions as $id => $item) {

                if (

                    ($item["employee_id"] ?? "") !==
                        $selectedId ||

                    !validDate($item["date"] ?? null) ||

                    $item["date"] < $startDate ||

                    $item["date"] > $endDate

                ) {
                    continue;
                }

                $item["id"] = $id;

                $deductionRows[] = $item;

                if (
                    ($item["status"] ?? "") === "approved"
                ) {

                    $deductionTotal +=

                        (int) ($item["amount_satang"] ?? 0)

                        / 100;

                }

            }

        }

    }

} catch (InvalidArgumentException $ex) {

    $error = $ex->getMessage();

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "ไม่สามารถโหลดข้อมูลได้ กรุณาลองใหม่";

}

// ========================================
// คำนวณรางวัลภารกิจของพนักงาน
// ========================================

$missionTotal = 0;

$missionRows = [];

if (

    $selectedEmployee &&

    $error === ""

) {

    try {

        $missionData = firebaseMissionRewards(

            $selectedId,

            $startDate,

            $endDate

        );

        $missionTotal = $missionData["total"];

        $missionRows = $missionData["rows"];

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        $error = "ไม่สามารถโหลดข้อมูลรางวัลภารกิจได้";

    }

}

$grossIncome =

    $salaryPay +

    $commissionTotal +

    $missionTotal;

$netIncome =

    $grossIncome -

    $deductionTotal;

$statusLabels = [

    "pending" => "รอยืนยัน",

    "approved" => "ยืนยันแล้ว",

    "cancelled" => "ยกเลิก"

];

?>

<!DOCTYPE html>
<html lang="th">

<head>

<meta charset="utf-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>รายงานพนักงาน</title>

<style>

*{box-sizing:border-box}

body{
    margin:0;
    padding:20px;
    font-family:system-ui,sans-serif;
    background:#f1f5f9;
    color:#0f172a;
}

.container{
    max-width:1200px;
    margin:auto;
}

.card{
    background:white;
    border-radius:16px;
    padding:20px;
    margin-bottom:16px;
}

h2,h3{
    margin:0 0 16px;
}

a{
    color:#2563eb;
    text-decoration:none;
}

.row{
    display:grid;
    grid-template-columns:
        repeat(auto-fit,minmax(160px,1fr));
    gap:12px;
}

label{
    font-size:13px;
    color:#475569;
}

input,select,textarea{
    width:100%;
    padding:11px;
    margin-top:5px;
    border:1px solid #cbd5e1;
    border-radius:8px;
    background:#fff;
    font:inherit;
    min-width:0;
}

button,.btn{
    display:inline-block;
    padding:12px 16px;
    border:0;
    border-radius:8px;
    background:#2563eb;
    color:white;
    font:inherit;
    cursor:pointer;
    margin-top:10px;
}

.green-btn{background:#16a34a}
.gray-btn{background:#64748b}
.red-btn{background:#dc2626}

.kpi{
    display:grid;
    grid-template-columns:
        repeat(auto-fit,minmax(150px,1fr));
    gap:10px;
    margin-top:16px;
}

.kpi-box{
    padding:15px;
    background:#f8fafc;
    border:1px solid #e2e8f0;
    border-radius:10px;
}

.kpi-label{
    font-size:13px;
    color:#64748b;
}

.kpi-value{
    font-size:24px;
    font-weight:bold;
    margin-top:6px;
}

.net{
    background:#1e40af;
    color:white;
}

.net .kpi-label{color:#dbeafe}

.green{color:#16a34a}
.red{color:#dc2626}

.checkbox-grid{
    display:grid;
    grid-template-columns:
        repeat(auto-fit,minmax(160px,1fr));
    gap:10px;
    margin-top:15px;
}

.checkbox-item{
    padding:10px;
    border:1px solid #e2e8f0;
    background:#f8fafc;
    border-radius:8px;
}

input[type=checkbox]{
    width:auto;
    margin:4px;
}

.notice{
    padding:12px;
    margin-top:12px;
    background:#f1f5f9;
    border-radius:8px;
    color:#475569;
    font-size:13px;
}

.error{
    background:#fee2e2;
    color:#991b1b;
}

.success{
    background:#dcfce7;
    color:#166534;
}

.warning{
    background:#fffbeb;
    color:#92400e;
}

.table-wrap{
    overflow-x:auto;
}

table{
    width:100%;
    border-collapse:collapse;
    font-size:14px;
}

th,td{
    padding:12px 9px;
    border-bottom:1px solid #e2e8f0;
    text-align:center;
}

th{
    background:#f8fafc;
}

.late{background:#fef2f2}
.early{background:#f0fdf4}

.small{
    color:#64748b;
    font-size:13px;
}

textarea{
    resize:vertical;
    min-height:85px;
}

.inline-form{
    display:inline-block;
}

</style>

</head>

<body>

<div class="container">

    <h2>รายงานพนักงานและค่าแรง</h2>

    <p>

        ผู้ดูแลระบบ: <?= e($adminName) ?>

    </p>

    <p>

        <a href="index.php">

            ← กลับหน้าหลัก

        </a>

        |

        <a href="admin.php">

            จัดการพนักงาน

        </a>

        |

        <a href="admin_missions.php">

            🎯 จัดการภารกิจ

        </a>

    </p>


    <?php if ($error !== ""): ?>

        <div class="notice error">

            <?= e($error) ?>

        </div>

    <?php endif; ?>

    <?php if ($success !== ""): ?>

        <div class="notice success">

            <?= e($success) ?>

        </div>

    <?php endif; ?>


    <!-- ตัวกรองรายงาน -->

    <div class="card">

        <h3>ตัวกรองรายงาน</h3>

        <form method="get">

            <div class="row">

                <label>

                    พนักงาน

                    <select name="employee">

                        <option value="">

                            -- เลือกพนักงาน --

                        </option>

                        <?php foreach ($employees as $id => $employee): ?>

                            <option
                                value="<?= e($id) ?>"
                                <?= (string) $id === $selectedId
                                    ? "selected" : "" ?>
                            >

                                <?= e($employee["fullname"] ?? $id) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </label>

                <label>

                    เดือน

                    <input
                        type="month"
                        name="month"
                        id="monthSelect"
                        value="<?= e($month) ?>"
                        max="<?= date("Y-m") ?>"
                    >

                </label>

                <label>

                    วันที่เริ่มต้น

                    <input
                        type="date"
                        name="start"
                        id="startDate"
                        value="<?= e($startDate) ?>"
                        max="<?= e($today) ?>"
                    >

                </label>

                <label>

                    วันที่สิ้นสุด

                    <input
                        type="date"
                        name="end"
                        id="endDate"
                        value="<?= e($endDate) ?>"
                        max="<?= e($today) ?>"
                    >

                </label>

            </div>

            <button type="submit">

                แสดงรายงาน

            </button>

        </form>

        <?php if ($selectedEmployee && $error === ""): ?>

            <div class="kpi">

                <div class="kpi-box">

                    <div class="kpi-label">วันทำงาน</div>

                    <div class="kpi-value">

                        <?= $workDays ?>

                    </div>

                </div>

                <div class="kpi-box">

                    <div class="kpi-label">วันที่ไม่ได้ลงเวลา</div>

                    <div class="kpi-value">

                        <?= $offDays ?>

                    </div>

                </div>

                <div class="kpi-box">

                    <div class="kpi-label">ค่าจ้าง</div>

                    <div class="kpi-value">

                        <?= $salaryError === ""
                            ? money($salaryPay) : "—" ?>

                    </div>

                </div>

                <div class="kpi-box">

                    <div class="kpi-label">ค่าคอมมิชชัน</div>

                    <div class="kpi-value green">

                        <?= money($commissionTotal) ?>

                    </div>

                </div>

                <div class="kpi-box">

                    <div class="kpi-label">รางวัลภารกิจ</div>

                    <div class="kpi-value green">

                        <?= money($missionTotal) ?>

                    </div>

                </div>

                <div class="kpi-box">

                    <div class="kpi-label">รายการหักเพิ่มเติม</div>

                    <div class="kpi-value red">

                        <?= $deductionsEnabled
                            ? money($deductionTotal) : "—" ?>

                    </div>

                </div>

                <div class="kpi-box net">

                    <div class="kpi-label">

                        <?= $deductionsEnabled
                            ? "รายได้สุทธิประมาณการ"
                            : "รายได้รวมประมาณการ" ?>

                    </div>

                    <div class="kpi-value">

                        <?= $salaryError === ""
                            ? money($netIncome) : "—" ?>

                    </div>

                </div>

            </div>

            <div class="notice">

                มาเร็วสะสม:

                <?= e(duration($totalEarly)) ?>

                |

                มาสายสะสม:

                <?= e(duration($totalLate)) ?>

                <br>

                สิทธิ์หยุด: <?= $allowedOffDays ?> วัน

                |

                หยุดเกินสิทธิ์: <?= $deductibleOffDays ?> วัน

                |

                ทำงานเพิ่ม: <?= $extraWorkDays ?> วัน

            </div>

        <?php endif; ?>

        <?php if ($salaryError !== ""): ?>

            <div class="notice warning">

                <?= e($salaryError) ?>

            </div>

        <?php endif; ?>

    </div>


    <!-- เพิ่มค่าคอมรายวัน -->

    <div class="card">

        <h3>เพิ่มค่าคอมมิชชันรายวัน</h3>

        <form method="post">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["admin_report_csrf"]) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="save_commission"
            >

            <div class="row">

                <label>

                    วันที่

                    <input
                        type="date"
                        name="commission_date"
                        id="commissionDate"
                        value="<?= e($today) ?>"
                        max="<?= e($today) ?>"
                        required
                    >

                </label>

                <label>

                    จำนวนแก้วที่ขายได้

                    <input
                        type="number"
                        name="cups"
                        id="cupsSold"
                        min="1"
                        step="1"
                        required
                    >

                </label>

                <label>

                    ค่าคอมรวม

                    <input
                        id="commissionPreview"
                        value="0 บาท"
                        readonly
                    >

                </label>

            </div>

            <button
                type="button"
                class="gray-btn"
                id="autoSelect"
            >

                ดึงรายชื่อคนที่มาเข้างาน

            </button>

            <div class="checkbox-grid">

                <?php foreach ($employees as $id => $employee): ?>

                    <label class="checkbox-item">

                        <input
                            type="checkbox"
                            name="employees[]"
                            value="<?= e($id) ?>"
                            class="commission-emp"
                        >

                        <?= e($employee["fullname"] ?? $id) ?>

                    </label>

                <?php endforeach; ?>

            </div>

            <div class="notice" id="sharePreview">

                อัตราค่าคอม 2 บาทต่อแก้ว

            </div>

            <button type="submit" class="green-btn">

                บันทึกค่าคอมมิชชัน

            </button>

        </form>

    </div>


    <!-- ระบบรายการหักเงิน -->

    <div class="card">

        <h3>รายการหักเงินรายบุคคล</h3>

        <?php if (!$deductionsEnabled): ?>

            <div class="notice warning">

                ระบบรายการหักเงินเตรียมไว้แล้ว

                รอเปิดใช้งานหลังจากปรับ Firebase Rules

            </div>

        <?php else: ?>

            <form method="post">

                <input
                    type="hidden"
                    name="action"
                    value="add_deduction"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION["admin_report_csrf"]) ?>"
                >

                <div class="row">

                    <label>

                        พนักงาน

                        <select name="deduction_employee" required>

                            <option value="">

                                -- เลือกพนักงาน --

                            </option>

                            <?php foreach ($employees as $id => $employee): ?>

                                <option
                                    value="<?= e($id) ?>"
                                    <?= (string) $id === $selectedId
                                        ? "selected" : "" ?>
                                >

                                    <?= e($employee["fullname"] ?? $id) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </label>

                    <label>

                        วันที่รายการ

                        <input
                            type="date"
                            name="deduction_date"
                            value="<?= e($today) ?>"
                            max="<?= e($today) ?>"
                            required
                        >

                    </label>

                    <label>

                        จำนวนเงิน (บาท)

                        <input
                            type="number"
                            name="amount"
                            min="0.01"
                            max="9999999.99"
                            step="0.01"
                            required
                        >

                    </label>

                </div>

                <label>

                    รายละเอียดหรือเหตุผล

                    <textarea
                        name="reason"
                        rows="3"
                        maxlength="500"
                        required
                    ></textarea>

                </label>

                <button type="submit" class="red-btn">

                    เพิ่มรายการหัก

                </button>

            </form>

            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>

                            <th>วันที่</th>

                            <th>รายละเอียด</th>

                            <th>จำนวนเงิน</th>

                            <th>สถานะ</th>

                            <th>จัดการ</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($deductionRows as $row): ?>

                            <tr>

                                <td>

                                    <?= e(thaiDate($row["date"])) ?>

                                </td>

                                <td>

                                    <?= e($row["reason"] ?? "") ?>

                                </td>

                                <td class="red">

                                    <?= money(
                                        ($row["amount_satang"] ?? 0) / 100
                                    ) ?>

                                </td>

                                <td>

                                    <?= e(
                                        $statusLabels[$row["status"]]
                                        ?? "-"
                                    ) ?>

                                </td>

                                <td>

                                    <?php if ($row["status"] === "pending"): ?>

                                        <form method="post" class="inline-form">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION["admin_report_csrf"]) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="record_id"
                                                value="<?= e($row["id"]) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="approve_deduction"
                                            >

                                            <label>

                                                <input
                                                    type="checkbox"
                                                    name="confirm_review"
                                                    value="1"
                                                    required
                                                >

                                                ตรวจสอบรายการแล้ว

                                            </label>

                                            <button
                                                type="submit"
                                                class="green-btn"
                                            >

                                                ยืนยัน

                                            </button>

                                        </form>

                                    <?php endif; ?>

                                    <?php if ($row["status"] !== "cancelled"): ?>

                                        <form
                                            method="post"
                                            class="inline-form"
                                            onsubmit="return confirm('ยืนยันการยกเลิกรายการ?')"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION["admin_report_csrf"]) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="record_id"
                                                value="<?= e($row["id"]) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="cancel_deduction"
                                            >

                                            <button
                                                type="submit"
                                                class="red-btn"
                                            >

                                                ยกเลิก

                                            </button>

                                        </form>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (empty($deductionRows)): ?>

                            <tr>

                                <td colspan="5">

                                    ไม่พบรายการหักในช่วงที่เลือก

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </div>


    <!-- ตารางรางวัลภารกิจ -->

    <div class="card">

        <h3>🎯 รางวัลภารกิจของพนักงาน</h3>

        <p>
            <a href="admin_missions.php">จัดการภารกิจประจำสัปดาห์ →</a>
        </p>

        <?php if ($error !== ""): ?>

            <div class="notice error">ไม่สามารถแสดงข้อมูลรางวัลได้</div>

        <?php elseif (!$selectedEmployee): ?>

            <div class="notice">กรุณาเลือกพนักงานเพื่อดูรายการรางวัล</div>

        <?php else: ?>

            <div class="table-wrap">

                <table>

                    <thead>
                        <tr>
                            <th>วันที่อนุมัติ</th>
                            <th>ภารกิจ</th>
                            <th>รางวัลรวม</th>
                            <th>จำนวนคน</th>
                            <th>รางวัลที่ได้รับ</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($missionRows as $row): ?>

                            <tr>
                                <td><?= e(thaiDate($row["date"])) ?></td>
                                <td style="white-space:normal;overflow-wrap:anywhere"><?= e($row["title"]) ?></td>
                                <td><?= money($row["total_reward"]) ?></td>
                                <td><?= (int) $row["people_count"] ?></td>
                                <td class="green">+<?= money($row["my_reward"]) ?></td>
                            </tr>

                        <?php endforeach; ?>

                        <?php if (empty($missionRows)): ?>

                            <tr>
                                <td colspan="5">ไม่มีรางวัลภารกิจในช่วงที่เลือก</td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div class="notice">
                รวมรางวัลภารกิจ:
                <b class="green"><?= money($missionTotal) ?> บาท</b>
            </div>

        <?php endif; ?>

    </div>


    <!-- ตารางเข้างาน -->

    <div class="card">

        <h3>ตารางเข้างาน</h3>

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>

                        <th>วันที่</th>

                        <th>ชื่อ</th>

                        <th>เวลา</th>

                        <th>สถานะ</th>

                        <th>ต่างจากเวลา</th>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($attendanceRows as $row): ?>

                        <tr class="<?= $row["diff"] > 0
                            ? "late"
                            : ($row["diff"] < 0 ? "early" : "") ?>">

                            <td>

                                <?= e(thaiDate($row["date"])) ?>

                            </td>

                            <td>

                                <?= e($selectedEmployee["fullname"] ?? "") ?>

                            </td>

                            <td>

                                <?= e($row["time"]) ?>

                            </td>

                            <td>

                                <?= $row["diff"] > 0

                                    ? "มาสาย"

                                    : ($row["diff"] < 0

                                        ? "มาเร็ว"

                                        : "ตรงเวลา") ?>

                            </td>

                            <td>

                                <?= e(duration($row["diff"])) ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (empty($attendanceRows)): ?>

                        <tr>

                            <td colspan="5">

                                ไม่พบข้อมูลการเข้างาน

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>


    <!-- ตารางค่าคอมมิชชัน -->

    <div class="card">

        <h3>ตารางค่าคอมมิชชันของพนักงาน</h3>

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>

                        <th>วันที่</th>

                        <th>จำนวนแก้ว</th>

                        <th>ค่าคอมรวม</th>

                        <th>จำนวนคน</th>

                        <th>ค่าคอมที่ได้รับ</th>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($commissionRows as $row): ?>

                        <tr>

                            <td>

                                <?= e(thaiDate($row["date"])) ?>

                            </td>

                            <td>

                                <?= e($row["cups"]) ?>

                            </td>

                            <td>

                                <?= money($row["total"]) ?>

                            </td>

                            <td>

                                <?= e($row["people"]) ?>

                            </td>

                            <td class="green">

                                <?= money($row["share"]) ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (empty($commissionRows)): ?>

                        <tr>

                            <td colspan="5">

                                ไม่พบข้อมูลค่าคอมมิชชัน

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<script>

const attendanceByDay = <?= json_encode(

    $attendanceByDay,

    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT

) ?>;

const cupsSold =
    document.getElementById("cupsSold");

const commissionPreview =
    document.getElementById("commissionPreview");

const sharePreview =
    document.getElementById("sharePreview");

function updateCommission() {

    const cups = Number(cupsSold.value || 0);

    const total = cups * 2;

    const count = document.querySelectorAll(
        ".commission-emp:checked"
    ).length;

    commissionPreview.value =

        total.toLocaleString("th-TH") +

        " บาท";

    sharePreview.textContent =

        count > 0

        ? "ค่าคอมรวม " + total +

          " บาท / " + count +

          " คน ≈ " +

          (total / count).toFixed(2) +

          " บาทต่อคน"

        : "อัตราค่าคอม 2 บาทต่อแก้ว";

}

cupsSold.addEventListener(
    "input",
    updateCommission
);

document.querySelectorAll(
    ".commission-emp"
).forEach(input => {

    input.addEventListener(
        "change",
        updateCommission
    );

});

document.getElementById("autoSelect")
    .addEventListener("click", () => {

        const date = document
            .getElementById("commissionDate")
            .value;

        const present = attendanceByDay[date] || {};

        document.querySelectorAll(
            ".commission-emp"
        ).forEach(input => {

            input.checked = Boolean(
                present[input.value]
            );

        });

        updateCommission();

    });

document.getElementById("monthSelect")
    .addEventListener("change", () => {

        document.getElementById("startDate")
            .value = "";

        document.getElementById("endDate")
            .value = "";

    });

updateCommission();

</script>

</body>
</html>
