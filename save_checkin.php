<?php

session_start();

date_default_timezone_set("Asia/Bangkok");

require_once __DIR__ . "/firebase.php";

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");


// ========================================
// ตั้งค่าระบบ
// ========================================

define("OFFICE_LAT", 16.32803442485856);
define("OFFICE_LNG", 103.30575654156942);

define("ALLOWED_RADIUS", 100);
define("MAX_ACCURACY", 100);

define("WORK_START_TIME", "08:00:00");


// ========================================
// ส่งผลลัพธ์กลับไปยังหน้าเว็บ
// ========================================

function response($data, $status = 200) {

    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
    );

    exit;

}


// ========================================
// ตรวจสอบ Session
// ========================================

if (empty($_SESSION["employee_id"])) {

    response([

        "success" => false,

        "code" => "NO_SESSION",

        "message" => "กรุณาเข้าสู่ระบบใหม่"

    ], 401);

}

$employeeId = (string) $_SESSION["employee_id"];


// ========================================
// สร้าง CSRF Token
// ========================================

if (empty($_SESSION["checkin_csrf"])) {

    $_SESSION["checkin_csrf"] = bin2hex(
        random_bytes(32)
    );

}


// ========================================
// คำนวณระยะห่าง GPS
// ========================================

function getDistance($lat1, $lon1, $lat2, $lon2) {

    $R = 6371000;

    $dLat = deg2rad($lat2 - $lat1);

    $dLon = deg2rad($lon2 - $lon1);

    $a =

        sin($dLat / 2) ** 2 +

        cos(deg2rad($lat1)) *

        cos(deg2rad($lat2)) *

        sin($dLon / 2) ** 2;

    $a = min(1, max(0, $a));

    return $R * 2 * atan2(
        sqrt($a),
        sqrt(1 - $a)
    );

}


// ========================================
// ตรวจสอบการลงเวลาในวันนี้
// ========================================

function findTodayCheckin(
    $employeeId,
    $employeeName,
    $today
) {

    $checkins = firebaseGet("checkins") ?? [];

    $allowLegacyName = false;

    $found = null;

    $legacyMatches = [];

    foreach ($checkins as $item) {

        if (
            !is_array($item) ||
            !is_numeric($item["timestamp"] ?? null)
        ) {
            continue;
        }

        $timestamp = (int) floor(
            $item["timestamp"] / 1000
        );

        $date = date("Y-m-d", $timestamp);

        if ($date !== $today) {
            continue;
        }

        // ตรวจสอบข้อมูลที่มีรหัสพนักงาน

        if (!empty($item["employee_id"])) {

            if (
                (string) $item["employee_id"] ===
                $employeeId
            ) {

                if (
                    $found === null ||
                    $item["timestamp"] < $found["timestamp"]
                ) {

                    $found = $item;

                }

            }

        } elseif (
            $employeeName !== "" &&
            ($item["employee"] ?? "") === $employeeName
        ) {

            // รองรับข้อมูลเก่าที่ไม่มีรหัสพนักงาน

            $legacyMatches[] = $item;

        }

    }

    // ตรวจสอบว่าชื่อพนักงานไม่ซ้ำกัน

    if (!empty($legacyMatches)) {

        $employees = firebaseGet("employees") ?? [];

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

    }

    if ($allowLegacyName) {

        foreach ($legacyMatches as $item) {

            if (
                $found === null ||
                $item["timestamp"] < $found["timestamp"]
            ) {

                $found = $item;

            }

        }

    }

    return $found;

}


// ========================================
// จัดรูปแบบข้อมูลที่ส่งกลับพนักงาน
// ========================================

function formatCheckin($item) {

    if (!$item) {

        return null;

    }

    $timestamp = (int) floor(
        $item["timestamp"] / 1000
    );

    $time = $item["time"] ?? date(
        "H:i:s",
        $timestamp
    );

    return [

        "date" => date("Y-m-d", $timestamp),

        "time" => $time,

        "distance" => $item["distance"] ?? null,

        "is_late" => $time > WORK_START_TIME

    ];

}


// ========================================
// เริ่มการทำงาน
// ========================================

try {

    $method = $_SERVER["REQUEST_METHOD"];

    if ($method !== "GET" && $method !== "POST") {

        response([
            "success" => false,
            "message" => "Method ไม่ถูกต้อง"
        ], 405);

    }

    // ดึงข้อมูลจริงของพนักงานจาก Firebase

    $employee = firebaseGet(
        "employees/" . $employeeId
    );

    if (!is_array($employee)) {

        response([

            "success" => false,

            "message" => "ไม่พบข้อมูลพนักงาน"

        ], 401);

    }

    $employeeName = $employee["fullname"] ?? "";

    $employeeRole =

        ($employee["role"] ?? "") === "admin"

        ? "admin"

        : "user";


    // ====================================
    // GET: ตรวจสอบเวลาและสถานะลงงาน
    // ====================================

    if ($method === "GET") {

        $today = date("Y-m-d");

        $previous = findTodayCheckin(

            $employeeId,

            $employeeName,

            $today

        );

        $now = new DateTimeImmutable();

        response([

            "success" => true,

            "checked_in" => $previous !== null,

            "checkin" => formatCheckin($previous),

            "server_timestamp" => (int) round(
                microtime(true) * 1000
            ),

            "date" => $now->format("Y-m-d"),

            "time" => $now->format("H:i:s"),

            "work_start_time" => WORK_START_TIME,

            "csrf_token" => $_SESSION["checkin_csrf"]

        ]);

    }


    // ====================================
    // POST: บันทึกการลงเวลา
    // ====================================

    $input = json_decode(
        file_get_contents("php://input"),
        true
    );

    if (!is_array($input)) {

        $input = $_POST;

    }


    // ตรวจสอบ CSRF Token

    $csrf = $input["csrf_token"] ?? "";

    if (
        !is_string($csrf) ||
        !hash_equals(
            $_SESSION["checkin_csrf"],
            $csrf
        )
    ) {

        response([

            "success" => false,

            "message" => "กรุณารีเฟรชหน้าแล้วลองใหม่"

        ], 403);

    }


    // ตรวจสอบข้อมูล GPS

    if (
        !is_numeric($input["latitude"] ?? null) ||
        !is_numeric($input["longitude"] ?? null) ||
        !is_numeric($input["accuracy"] ?? null)
    ) {

        response([

            "success" => false,

            "message" => "ไม่พบข้อมูลตำแหน่ง GPS"

        ], 400);

    }

    $latitude = (float) $input["latitude"];

    $longitude = (float) $input["longitude"];

    $accuracy = (float) $input["accuracy"];

    if (
        !is_finite($latitude) ||
        !is_finite($longitude) ||
        !is_finite($accuracy) ||
        $latitude < -90 ||
        $latitude > 90 ||
        $longitude < -180 ||
        $longitude > 180 ||
        $accuracy < 0
    ) {

        response([

            "success" => false,

            "message" => "ข้อมูล GPS ไม่ถูกต้อง"

        ], 400);

    }

    if ($accuracy > MAX_ACCURACY) {

        response([

            "success" => false,

            "code" => "LOW_ACCURACY",

            "message" =>
                "GPS ยังไม่แม่นยำ กรุณาลองใหม่",

            "accuracy" => $accuracy

        ], 400);

    }


    // คำนวณระยะห่างจากร้าน

    $distance = getDistance(

        $latitude,

        $longitude,

        OFFICE_LAT,

        OFFICE_LNG

    );

    if ($distance > ALLOWED_RADIUS) {

        response([

            "success" => false,

            "code" => "OUT_OF_RANGE",

            "message" => "อยู่นอกพื้นที่ลงเวลา",

            "distance" => round($distance, 2)

        ], 400);

    }


    // กำหนดเวลาจากเซิร์ฟเวอร์

    $now = new DateTimeImmutable();

    $today = $now->format("Y-m-d");

    $time = $now->format("H:i:s");

    $timestamp =
        ($now->getTimestamp() * 1000) +
        (int) $now->format("v");


    // ตรวจสอบว่าเคยลงเวลาแล้วหรือยัง

    $previous = findTodayCheckin(

        $employeeId,

        $employeeName,

        $today

    );

    if ($previous !== null) {

        response([

            "success" => false,

            "code" => "ALREADY",

            "message" => "วันนี้คุณลงเวลาแล้ว",

            "checkin" => formatCheckin($previous)

        ], 409);

    }


    // ตรวจสอบสถานะมาสาย

    $isLate = $time > WORK_START_TIME;


    // ====================================
    // ข้อมูลที่จะบันทึก
    // ====================================

    $checkinData = [

        "employee_id" => $employeeId,

        "employee" => $employeeName,

        "role" => $employeeRole,

        "date" => $today,

        "time" => $time,

        "timestamp" => $timestamp,

        "lat" => $latitude,

        "lng" => $longitude,

        "accuracy" => round($accuracy, 2),

        "distance" => round($distance, 2),

        "is_late" => $isLate

    ];


    // ====================================
    // สร้างรหัสรายการไม่ซ้ำต่อคนต่อวัน
    // ====================================

    $checkinKey =

        "attendance_" .

        $today .

        "_" .

        hash("sha256", $employeeId);

    $url =

        FIREBASE_DATABASE_URL .

        "/checkins/" .

        $checkinKey .

        ".json";


    // บันทึกเฉพาะเมื่อยังไม่มีรายการนี้
    // ป้องกันการลงเวลาพร้อมกันหลายอุปกรณ์

    try {

        firebaseHttpRequest(

            $url,

            "PUT",

            [

                "Authorization: Bearer " .
                firebaseAccessToken(),

                "Content-Type: application/json",

                "If-Match: null_etag"

            ],

            json_encode(
                $checkinData,
                JSON_UNESCAPED_UNICODE
            )

        );

    } catch (RuntimeException $ex) {

        if (
            strpos(
                $ex->getMessage(),
                "HTTP 412"
            ) !== false
        ) {

            $previous = firebaseGet(
                "checkins/" . $checkinKey
            );

            response([

                "success" => false,

                "code" => "ALREADY",

                "message" => "วันนี้คุณลงเวลาแล้ว",

                "checkin" => formatCheckin($previous)

            ], 409);

        }

        throw $ex;

    }


    // ====================================
    // บันทึกสำเร็จ
    // ====================================

    response([

        "success" => true,

        "code" => "OK",

        "message" =>

            $isLate

            ? "ลงเวลาสำเร็จ วันนี้คุณมาสาย"

            : "ลงเวลาสำเร็จ ทำดีมาก",

        "checkin" => formatCheckin($checkinData)

    ]);


} catch (Throwable $error) {

    error_log($error->getMessage());

    response([

        "success" => false,

        "code" => "SERVER_ERROR",

        "message" =>
            "ไม่สามารถเชื่อมต่อระบบได้ กรุณาลองใหม่"

    ], 500);

}
