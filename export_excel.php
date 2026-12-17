<?php

session_start();

date_default_timezone_set("Asia/Bangkok");

require_once __DIR__ . "/firebase.php";


// ========================================
// ตรวจสอบสิทธิ์
// ========================================

if (empty($_SESSION["employee_id"])) {

    header("Location: login.php");

    exit;

}

$myId = (string) $_SESSION["employee_id"];

$isAdminExport =

    defined("ADMIN_EXPORT_MODE") &&

    ADMIN_EXPORT_MODE === true;


// ========================================
// ป้องกันสูตร Excel จากข้อมูลข้อความ
// ========================================

function csvSafe($value) {

    $value = (string) $value;

    $value = str_replace(
        ["\r", "\n", "\t"],
        " ",
        $value
    );

    if (preg_match('/^\s*[=+\-@]/u', $value)) {

        return "'" . $value;

    }

    return $value;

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


// ========================================
// ตรวจสอบช่วงวันที่
// ========================================

$month = $_GET["month"] ?? date("Y-m");

$year = $_GET["year"] ?? date("Y");

// รองรับรูปแบบเดือนจากระบบเดิม

if (
    is_string($month) &&
    preg_match('/^(0?[1-9]|1[0-2])$/', $month) &&
    is_string($year) &&
    preg_match('/^\d{4}$/', $year)
) {

    $month = $year . "-" .

        str_pad($month, 2, "0", STR_PAD_LEFT);

}

if (
    !is_string($month) ||
    !preg_match(
        '/^\d{4}-(0[1-9]|1[0-2])$/',
        $month
    )
) {

    http_response_code(400);

    exit("เดือนที่เลือกไม่ถูกต้อง");

}

$startDate = $month . "-01";

$endDate = min(

    date("Y-m-t", strtotime($startDate)),

    date("Y-m-d")

);

$startInput = $_GET["start"] ?? "";

$endInput = $_GET["end"] ?? "";

if ($startInput !== "" || $endInput !== "") {

    if (
        !validDate($startInput) ||
        !validDate($endInput) ||
        $startInput > $endInput ||
        $endInput > date("Y-m-d")
    ) {

        http_response_code(400);

        exit("ช่วงวันที่ไม่ถูกต้อง");

    }

    $startDate = $startInput;

    $endDate = $endInput;

}

if ($startDate > $endDate) {

    http_response_code(400);

    exit("ไม่สามารถส่งออกรายงานในอนาคตได้");

}


// ========================================
// โหลดข้อมูล
// ========================================

try {

    $employees = firebaseGet("employees") ?? [];

    if (!isset($employees[$myId])) {

        http_response_code(403);

        exit("ไม่มีสิทธิ์เข้าถึง");

    }

    // แยกสิทธิ์พนักงานและแอดมิน

    if ($isAdminExport) {

        if (

            ($_SESSION["role"] ?? "") !== "admin" ||

            ($employees[$myId]["role"] ?? "") !== "admin"

        ) {

            http_response_code(403);

            exit("ไม่มีสิทธิ์เข้าถึง");

        }

        $selectedId =
            $_GET["employee_id"] ?? "all";

        if (
            !is_string($selectedId) ||
            (
                $selectedId !== "all" &&
                !isset($employees[$selectedId])
            )
        ) {

            http_response_code(400);

            exit("ไม่พบข้อมูลพนักงาน");

        }

    } else {

        // พนักงานดูได้เฉพาะข้อมูลตัวเอง

        $selectedId = $myId;

    }

    $checkins = firebaseGet("checkins") ?? [];

    $rows = [];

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

        $id = (string) (
            $item["employee_id"] ?? ""
        );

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

        if (
            $selectedId !== "all" &&
            $selectedId !== $id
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

        $status =

            $diff > 0

            ? "มาสาย"

            : ($diff < 0

                ? "มาเร็ว"

                : "ตรงเวลา");

        $rows[] = [

            "fullname" =>
                $employees[$id]["fullname"] ?? "",

            "date" => $date,

            "time" => $time,

            "status" => $status,

            "late_seconds" => max(0, $diff),

            "distance" =>

                is_numeric($item["distance"] ?? null)

                ? number_format(
                    $item["distance"],
                    1,
                    ".",
                    ""
                )

                : ""

        ];

    }

    usort($rows, function ($a, $b) {

        return strcmp(

            $a["fullname"] .

            $a["date"] .

            $a["time"],

            $b["fullname"] .

            $b["date"] .

            $b["time"]

        );

    });

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    http_response_code(500);

    exit("ไม่สามารถส่งออกรายงานได้");

}


// ========================================
// สร้างไฟล์ CSV สำหรับ Excel
// ========================================

$filename =

    ($isAdminExport ? "admin_checkins_" : "my_checkins_") .

    $startDate .

    "_to_" .

    $endDate .

    ".csv";

header("Content-Type: text/csv; charset=UTF-8");

header(
    'Content-Disposition: attachment; filename="' .
    $filename .
    '"'
);

header("Cache-Control: no-store");

header("X-Content-Type-Options: nosniff");

// UTF-8 BOM สำหรับภาษาไทยใน Excel

echo "\xEF\xBB\xBF";

$output = fopen("php://output", "w");

fputcsv(

    $output,

    [

        "ชื่อพนักงาน",

        "วันที่",

        "เวลา",

        "สถานะ",

        "มาสาย (วินาที)",

        "ระยะห่าง (เมตร)"

    ],

    ",",

    '"',

    ""

);

foreach ($rows as $row) {

    fputcsv(

        $output,

        [

            csvSafe($row["fullname"]),

            $row["date"],

            $row["time"],

            $row["status"],

            $row["late_seconds"],

            $row["distance"]

        ],

        ",",

        '"',

        ""

    );

}

fclose($output);

exit;
