<?php

// ปิดระบบแก้ไขพนักงานผ่าน MySQL แบบเดิม

if ($_SERVER["REQUEST_METHOD"] !== "GET") {

    http_response_code(410);

    exit("ระบบแก้ไขพนักงานเดิมถูกยกเลิกแล้ว");

}

// เปลี่ยนเส้นทางไปหน้า Admin ปัจจุบัน

header("Location: admin.php");

exit;
