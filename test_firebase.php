<?php

session_start();

if (
    !isset($_SESSION["employee_id"]) ||
    ($_SESSION["role"] ?? "") !== "admin"
) {

    http_response_code(403);
    exit("ไม่มีสิทธิ์เข้าถึง");

}

require_once __DIR__ . "/firebase.php";

header("Content-Type: text/plain; charset=utf-8");
header("Cache-Control: no-store");

try {

    firebaseAccessToken();

    echo "✅ สร้าง Access Token สำเร็จ\n";

    $employees = firebaseGet("employees");

    echo "✅ เชื่อมต่อ Firebase สำเร็จ\n";
    echo "✅ อ่านข้อมูลพนักงานสำเร็จ\n";

} catch (Throwable $error) {

    error_log($error->getMessage());

    echo "❌ เชื่อมต่อไม่สำเร็จ\n";

    if ($error instanceof RuntimeException) {
        echo $error->getMessage();
    }

}
