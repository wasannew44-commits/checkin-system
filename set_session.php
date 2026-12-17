<?php

http_response_code(410);

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

echo json_encode([

    "success" => false,

    "message" => "Endpoint นี้ถูกยกเลิกแล้ว กรุณาเข้าสู่ระบบผ่าน login.php"

], JSON_UNESCAPED_UNICODE);

exit;
