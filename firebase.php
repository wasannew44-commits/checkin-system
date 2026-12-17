<?php

date_default_timezone_set("Asia/Bangkok");

// ป้องกันการเปิดไฟล์นี้โดยตรง
if (
    realpath($_SERVER["SCRIPT_FILENAME"] ?? "") === __FILE__
) {
    http_response_code(404);
    exit;
}

define(
    "FIREBASE_DATABASE_URL",
    "https://checkin-system-5b6a4-default-rtdb.asia-southeast1.firebasedatabase.app"
);


// ========================================
// Base64 URL สำหรับ JWT
// ========================================

function firebaseBase64Url($data) {

    return rtrim(
        strtr(base64_encode($data), "+/", "-_"),
        "="
    );

}


// ========================================
// ติดต่อ HTTP Server
// ========================================

function firebaseHttpRequest(
    $url,
    $method,
    $headers = [],
    $content = null
) {

    $options = [

        "http" => [

            "method" => $method,
            "header" => implode("\r\n", $headers),
            "timeout" => 20,
            "ignore_errors" => true,
            "follow_location" => 0

        ],

        "ssl" => [

            "verify_peer" => true,
            "verify_peer_name" => true

        ]

    ];

    if ($content !== null) {

        $options["http"]["content"] = $content;

    }

    $context = stream_context_create($options);

    $response = @file_get_contents(
        $url,
        false,
        $context
    );

    if ($response === false) {

        throw new RuntimeException(
            "ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้"
        );

    }

    $status = 0;

    foreach ($http_response_header ?? [] as $header) {

        if (preg_match(
            '/^HTTP\/\S+\s+(\d{3})/',
            $header,
            $matches
        )) {

            $status = (int) $matches[1];

        }

    }

    if ($status < 200 || $status >= 300) {

        throw new RuntimeException(
            "การเชื่อมต่อล้มเหลว HTTP " . $status
        );

    }

    $result = json_decode($response, true);

    if (json_last_error() !== JSON_ERROR_NONE) {

        throw new RuntimeException(
            "ข้อมูลตอบกลับไม่ถูกต้อง"
        );

    }

    return $result;

}


// ========================================
// สร้าง Access Token
// ========================================

function firebaseAccessToken() {

    static $accessToken = null;
    static $expiresAt = 0;

    // ใช้ Token เดิมภายใน Request เดียวกัน

    if (
        $accessToken !== null &&
        time() < ($expiresAt - 60)
    ) {

        return $accessToken;

    }

    // อ่านข้อมูลจาก Render Environment

    $serviceAccountJson = getenv(
        "FIREBASE_SERVICE_ACCOUNT_JSON"
    );

    if (empty($serviceAccountJson)) {

        throw new RuntimeException(
            "ยังไม่ได้ตั้งค่า Firebase Service Account"
        );

    }

    $serviceAccount = json_decode(
        $serviceAccountJson,
        true
    );

    if (
        !is_array($serviceAccount) ||
        empty($serviceAccount["client_email"]) ||
        empty($serviceAccount["private_key"])
    ) {

        throw new RuntimeException(
            "Firebase Service Account ไม่ถูกต้อง"
        );

    }

    $now = time();

    $jwtHeader = [

        "alg" => "RS256",
        "typ" => "JWT"

    ];

    if (!empty($serviceAccount["private_key_id"])) {

        $jwtHeader["kid"] =
            $serviceAccount["private_key_id"];

    }

    $jwtPayload = [

        "iss" => $serviceAccount["client_email"],

        "scope" =>
            "https://www.googleapis.com/auth/firebase.database " .
            "https://www.googleapis.com/auth/userinfo.email",

        "aud" =>
            "https://oauth2.googleapis.com/token",

        "iat" => $now,

        "exp" => $now + 3600

    ];

    $encodedHeader = firebaseBase64Url(
        json_encode($jwtHeader)
    );

    $encodedPayload = firebaseBase64Url(
        json_encode($jwtPayload)
    );

    $unsignedJwt =
        $encodedHeader . "." . $encodedPayload;

    if (!function_exists("openssl_sign")) {

        throw new RuntimeException(
            "เซิร์ฟเวอร์ไม่รองรับ OpenSSL"
        );

    }

    $signature = "";

    $signed = openssl_sign(

        $unsignedJwt,

        $signature,

        $serviceAccount["private_key"],

        OPENSSL_ALGO_SHA256

    );

    if (!$signed) {

        throw new RuntimeException(
            "ไม่สามารถลงนาม Firebase Token ได้"
        );

    }

    $jwt =
        $unsignedJwt . "." .
        firebaseBase64Url($signature);

    $postData = http_build_query([

        "grant_type" =>
            "urn:ietf:params:oauth:grant-type:jwt-bearer",

        "assertion" => $jwt

    ]);

    $result = firebaseHttpRequest(

        "https://oauth2.googleapis.com/token",

        "POST",

        [
            "Content-Type: application/x-www-form-urlencoded"
        ],

        $postData

    );

    if (empty($result["access_token"])) {

        throw new RuntimeException(
            "ไม่สามารถรับ Firebase Access Token ได้"
        );

    }

    $accessToken = $result["access_token"];

    $expiresAt = time() +
        (int) ($result["expires_in"] ?? 3600);

    return $accessToken;

}


// ========================================
// Firebase REST API
// ========================================

function firebaseRequest(
    $path,
    $method = "GET",
    $data = null
) {

    $method = strtoupper($method);

    $allowedMethods = [

        "GET",
        "POST",
        "PUT",
        "PATCH",
        "DELETE"

    ];

    if (!in_array($method, $allowedMethods, true)) {

        throw new InvalidArgumentException(
            "HTTP Method ไม่ถูกต้อง"
        );

    }

    $path = trim($path, "/");

    // ป้องกันการแก้ไขฐานข้อมูลทั้งก้อนโดยไม่ตั้งใจ

    if ($path === "") {

        throw new InvalidArgumentException(
            "กรุณาระบุ Firebase Path"
        );

    }

    $segments = explode("/", $path);

    foreach ($segments as $segment) {

        if (
            $segment === "" ||
            preg_match('/[.#$\[\]\x00-\x1F\x7F]/', $segment)
        ) {

            throw new InvalidArgumentException(
                "Firebase Path ไม่ถูกต้อง"
            );

        }

    }

    $encodedPath = implode(
        "/",
        array_map("rawurlencode", $segments)
    );

    $url =
        FIREBASE_DATABASE_URL .
        "/" .
        $encodedPath .
        ".json";

    $token = firebaseAccessToken();

    $headers = [

        "Authorization: Bearer " . $token,
        "Content-Type: application/json",
        "Accept: application/json"

    ];

    $jsonData = null;

    if (in_array($method, ["POST", "PUT", "PATCH"], true)) {

        $jsonData = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE
        );

        if ($jsonData === false) {

            throw new RuntimeException(
                "ไม่สามารถแปลงข้อมูลเป็น JSON ได้"
            );

        }

    }

    return firebaseHttpRequest(

        $url,

        $method,

        $headers,

        $jsonData

    );

}


// ========================================
// อ่านข้อมูล
// ========================================

function firebaseGet($path) {

    return firebaseRequest(
        $path,
        "GET"
    );

}


// ========================================
// เพิ่มข้อมูลใหม่ พร้อมสร้าง ID
// ========================================

function firebasePush($path, $data) {

    return firebaseRequest(
        $path,
        "POST",
        $data
    );

}


// ========================================
// บันทึกหรือแทนที่ข้อมูล
// ========================================

function firebaseSet($path, $data) {

    return firebaseRequest(
        $path,
        "PUT",
        $data
    );

}


// ========================================
// อัปเดตข้อมูลบางส่วน
// ========================================

function firebaseUpdate($path, $data) {

    return firebaseRequest(
        $path,
        "PATCH",
        $data
    );

}


// ========================================
// ลบข้อมูล
// ========================================

function firebaseDelete($path) {

    return firebaseRequest(
        $path,
        "DELETE"
    );

}

// ========================================
// ดึงเงินรางวัลภารกิจของพนักงาน
// ========================================

function firebaseMissionRewards(
    $employeeId,
    $startDate,
    $endDate
) {

    $missions = firebaseGet("missions") ?? [];

    if (!is_array($missions)) {

        throw new RuntimeException(

            "ข้อมูลภารกิจไม่ถูกต้อง"

        );

    }

    $rows = [];

    $totalSatang = 0;

    foreach ($missions as $id => $mission) {

        if (!is_array($mission)) {

            continue;

        }

        // คำนวณเฉพาะภารกิจที่อนุมัติแล้ว

        if (

            ($mission["status"] ?? "") !== "approved"

        ) {

            continue;

        }

        $date = $mission["approved_date"] ?? "";

        if (

            $date < $startDate ||

            $date > $endDate

        ) {

            continue;

        }

        $shares = $mission["shares"] ?? [];

        if (

            !is_array($shares) ||

            !isset($shares[$employeeId])

        ) {

            continue;

        }

        $myRewardSatang = $shares[$employeeId];

        if (

            !is_int($myRewardSatang) ||

            $myRewardSatang < 0

        ) {

            throw new RuntimeException(

                "จำนวนเงินรางวัลภารกิจไม่ถูกต้อง"

            );

        }

        $totalSatang += $myRewardSatang;

        $rows[] = [

            "mission_id" => $id,

            "title" => $mission["title"] ?? "",

            "date" => $date,

            "people_count" => count($shares),

            "total_reward" =>

                ($mission["reward_satang"] ?? 0) / 100,

            "my_reward" =>

                $myRewardSatang / 100

        ];

    }

    usort($rows, function ($a, $b) {

        return strcmp(

            $b["date"],

            $a["date"]

        );

    });

    return [

        "total" => $totalSatang / 100,

        "rows" => $rows

    ];

}
