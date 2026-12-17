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
