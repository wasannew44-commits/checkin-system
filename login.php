<?php

date_default_timezone_set("Asia/Bangkok");

session_set_cookie_params([
    "httponly" => true,
    "secure" => true,
    "samesite" => "Lax"
]);

session_start();

require_once __DIR__ . "/firebase.php";

$error = null;

if (empty($_SESSION["login_csrf"])) {

    $_SESSION["login_csrf"] = bin2hex(
        random_bytes(32)
    );

}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";
    $csrf = $_POST["csrf_token"] ?? "";

    if (
        !is_string($csrf) ||
        !hash_equals($_SESSION["login_csrf"], $csrf)
    ) {

        $error = "กรุณารีเฟรชหน้าแล้วลองใหม่";

    } elseif ($username === "" || $password === "") {

        $error = "กรุณากรอกชื่อผู้ใช้งานและรหัสผ่าน";

    } else {

        try {

            // เชื่อมต่อ Firebase ผ่าน PHP

            $employees = firebaseGet("employees");

            $authenticated = false;

            if (is_array($employees)) {

                foreach ($employees as $key => $user) {

                    if (!is_array($user)) {
                        continue;
                    }

                    $dbUsername = $user["username"] ?? "";
                    $dbPassword = $user["password"] ?? "";

                    if (
                        $dbUsername !== $username ||
                        !is_string($dbPassword)
                    ) {
                        continue;
                    }

                    // รองรับรหัสผ่าน SHA-256 เดิม

                    $validPassword = hash_equals(
                        $dbPassword,
                        hash("sha256", $password)
                    );

                    // รองรับ password_hash ในอนาคต

                    if (!$validPassword) {

                        $validPassword = password_verify(
                            $password,
                            $dbPassword
                        );

                    }

                    if ($validPassword) {

                        session_regenerate_id(true);

                        $_SESSION = [];

                        $_SESSION["employee_id"] = $key;

                        $_SESSION["fullname"] =
                            $user["fullname"] ?? "ไม่ระบุชื่อ";

                        $_SESSION["role"] =
                            $user["role"] === "admin"
                            ? "admin"
                            : "user";

                        $_SESSION["login_time"] = time();

                        $authenticated = true;

                        // แยกหน้าแอดมินและพนักงาน

                        if ($_SESSION["role"] === "admin") {

                            header("Location: admin.php");

                        } else {

                            header("Location: index.php");

                        }

                        exit;

                    }

                }

            }

            if (!$authenticated) {

                $error =
                    "ชื่อผู้ใช้งานหรือรหัสผ่านไม่ถูกต้อง";

            }

        } catch (Throwable $ex) {

            error_log($ex->getMessage());

            $error =
                "ไม่สามารถเชื่อมต่อระบบได้ กรุณาลองใหม่";

        }

    }

}
?>

<!DOCTYPE html>

<html lang="th">

<head>

<meta charset="utf-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>เข้าสู่ระบบพนักงาน</title>

<style>

* {
    box-sizing: border-box;
}

body {

    margin: 0;
    padding: 20px;

    font-family: system-ui, sans-serif;

    background: #f1f5f9;

    display: flex;
    justify-content: center;
    align-items: center;

    min-height: 100vh;

}

.login-box {

    width: 100%;
    max-width: 400px;

    background: white;

    padding: 32px;

    border-radius: 20px;

    text-align: center;

    box-shadow: 0 10px 35px rgba(0,0,0,.08);

}

.logo {

    width: 100px;
    margin-bottom: 10px;

}

h2 {

    margin: 10px 0 5px;

    color: #0f172a;

}

.subtitle {

    color: #64748b;

    font-size: 14px;

    margin-bottom: 25px;

}

.form-group {

    text-align: left;

    margin-bottom: 18px;

}

label {

    display: block;

    margin-bottom: 8px;

    font-size: 14px;

    font-weight: 600;

    color: #334155;

}

input {

    width: 100%;

    padding: 14px;

    border: 1px solid #cbd5e1;

    border-radius: 10px;

    font-size: 16px;

    background: #f8fafc;

    outline: none;

}

input:focus {

    border-color: #2563eb;

    background: white;

}

.password-box {

    position: relative;

}

.password-box input {

    padding-right: 65px;

}

.toggle-password {

    position: absolute;

    right: 12px;

    top: 50%;

    transform: translateY(-50%);

    border: none;

    background: transparent;

    color: #64748b;

    cursor: pointer;

}

.login-btn {

    width: 100%;

    border: none;

    padding: 15px;

    border-radius: 10px;

    background: #2563eb;

    color: white;

    cursor: pointer;

    font-size: 16px;

    font-weight: 600;

}

.login-btn:hover {

    background: #1d4ed8;

}

.error {

    color: #dc2626;

    background: #fef2f2;

    border: 1px solid #fecaca;

    padding: 12px;

    border-radius: 8px;

    font-size: 14px;

    margin-bottom: 15px;

}

.footer {

    margin-top: 24px;

    color: #94a3b8;

    font-size: 12px;

}

</style>

</head>

<body>

<div class="login-box">

    <img
        src="logo.png"
        class="logo"
        alt="Logo"
    >

    <h2>เข้าสู่ระบบพนักงาน</h2>

    <div class="subtitle">

        Employee Management System

    </div>

    <?php if ($error): ?>

        <div class="error">

            <?= htmlspecialchars(
                $error,
                ENT_QUOTES,
                "UTF-8"
            ) ?>

        </div>

    <?php endif; ?>

    <form method="post">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars(
                $_SESSION["login_csrf"],
                ENT_QUOTES,
                "UTF-8"
            ) ?>"
        >

        <div class="form-group">

            <label for="username">

                ชื่อผู้ใช้งาน

            </label>

            <input
                id="username"
                name="username"
                placeholder="กรอกชื่อผู้ใช้งาน"
                autocomplete="username"
                required
            >

        </div>

        <div class="form-group">

            <label for="password">

                รหัสผ่าน

            </label>

            <div class="password-box">

                <input
                    id="password"
                    name="password"
                    type="password"
                    placeholder="กรอกรหัสผ่าน"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    class="toggle-password"
                    id="togglePassword"
                    onclick="showPassword()"
                >

                    แสดง

                </button>

            </div>

        </div>

        <button
            type="submit"
            class="login-btn"
        >

            เข้าสู่ระบบ

        </button>

    </form>

    <div class="footer">

        Employee Management System

    </div>

</div>

<script>

function showPassword() {

    const password =
        document.getElementById("password");

    const button =
        document.getElementById("togglePassword");

    if (password.type === "password") {

        password.type = "text";

        button.innerText = "ซ่อน";

    } else {

        password.type = "password";

        button.innerText = "แสดง";

    }

}

</script>

</body>

</html>
