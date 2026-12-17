<?php

session_start();

$_SESSION = [];

// ล้าง Session Cookie

if (ini_get("session.use_cookies")) {

    $params = session_get_cookie_params();

    setcookie(

        session_name(),

        "",

        time() - 3600,

        $params["path"],

        $params["domain"],

        $params["secure"],

        $params["httponly"]

    );

}

// ทำลาย Session

session_destroy();

header("Cache-Control: no-store");

header("Location: login.php");

exit;
