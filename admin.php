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

$error = "";

$success = $_SESSION["admin_flash"] ?? "";

unset($_SESSION["admin_flash"]);

$employees = [];

$editEmployee = null;

$editId = "";


// ========================================
// CSRF Token
// ========================================

if (empty($_SESSION["admin_csrf"])) {

    $_SESSION["admin_csrf"] = bin2hex(
        random_bytes(32)
    );

}


// ========================================
// ฟังก์ชันพื้นฐาน
// ========================================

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

function getField($name) {

    $value = $_POST[$name] ?? "";

    return is_string($value)

        ? trim($value)

        : "";

}

function finishAction($message) {

    $_SESSION["admin_flash"] = $message;

    $_SESSION["admin_csrf"] =
        bin2hex(random_bytes(32));

    header("Location: admin.php");

    exit;

}


// ========================================
// ตรวจสอบข้อมูลพนักงาน
// ========================================

function validateEmployee(
    $employees,
    $editingId = ""
) {

    $fullname = getField("fullname");

    $username = getField("username");

    $role = getField("role");

    $type = getField("employee_type");

    $password = $_POST["password"] ?? "";

    if (!is_string($password)) {

        throw new InvalidArgumentException(
            "รหัสผ่านไม่ถูกต้อง"
        );

    }

    if (

        $fullname === "" ||

        strlen($fullname) > 300 ||

        $username === "" ||

        strlen($username) > 100

    ) {

        throw new InvalidArgumentException(
            "กรุณากรอกชื่อและ Username ให้ถูกต้อง"
        );

    }

    if (
        !in_array(
            $role,
            ["user", "admin"],
            true
        )
    ) {

        throw new InvalidArgumentException(
            "สิทธิ์ผู้ใช้งานไม่ถูกต้อง"
        );

    }

    if (
        !in_array(
            $type,
            ["fulltime", "parttime"],
            true
        )
    ) {

        throw new InvalidArgumentException(
            "ประเภทพนักงานไม่ถูกต้อง"
        );

    }

    // ตรวจสอบ Username ซ้ำ

    foreach ($employees as $id => $employee) {

        if ((string) $id === $editingId) {
            continue;
        }

        if (
            strcasecmp(

                $employee["username"] ?? "",

                $username

            ) === 0
        ) {

            throw new InvalidArgumentException(
                "Username นี้ถูกใช้งานแล้ว"
            );

        }

    }

    $salary = 0;

    $dailyWage = 0;

    if ($type === "fulltime") {

        $salaryInput = getField("salary");

        if (

            !is_numeric($salaryInput) ||

            !is_finite((float) $salaryInput) ||

            $salaryInput < 0

        ) {

            throw new InvalidArgumentException(
                "กรุณาระบุเงินเดือนให้ถูกต้อง"
            );

        }

        $salary = round(
            (float) $salaryInput,
            2
        );

    } else {

        $dailyInput = getField("daily_wage");

        if (

            !is_numeric($dailyInput) ||

            !is_finite((float) $dailyInput) ||

            $dailyInput < 0

        ) {

            throw new InvalidArgumentException(
                "กรุณาระบุค่าแรงรายวันให้ถูกต้อง"
            );

        }

        $dailyWage = round(
            (float) $dailyInput,
            2
        );

    }

    $data = [

        "fullname" => $fullname,

        "username" => $username,

        "role" => $role,

        "employee_type" => $type,

        "salary" => $salary,

        "daily_wage" => $dailyWage

    ];


    // เพิ่มรหัสผ่านใหม่

    if ($password !== "") {

        if (

            strlen($password) < 10 ||

            strlen($password) > 72 ||

            strpos($password, "\0") !== false

        ) {

            throw new InvalidArgumentException(
                "กรุณาใช้รหัสผ่านอย่างน้อย 10 ตัวอักษร และไม่เกิน 72 ไบต์"
            );

        }

        $hash = password_hash(

            $password,

            PASSWORD_DEFAULT

        );

        if ($hash === false) {

            throw new RuntimeException(
                "ไม่สามารถสร้างรหัสผ่านได้"
            );

        }

        $data["password"] = $hash;

    } elseif ($editingId === "") {

        throw new InvalidArgumentException(
            "กรุณากำหนดรหัสผ่าน"
        );

    }

    return $data;

}


// ========================================
// ตรวจสอบประวัติก่อนลบบัญชี
// ========================================

function hasEmployeeHistory($id, $name) {

    $checkins = firebaseGet("checkins") ?? [];

    foreach ($checkins as $item) {

        if (!is_array($item)) {
            continue;
        }

        if (

            (string) ($item["employee_id"] ?? "") ===
            $id

        ) {

            return true;

        }

        if (

            empty($item["employee_id"]) &&

            $name !== "" &&

            ($item["employee"] ?? "") === $name

        ) {

            return true;

        }

    }

    $commissions = firebaseGet("commissions") ?? [];

    foreach ($commissions as $item) {

        if (

            isset($item["shares"][$id]) ||

            isset($item["employees"][$id])

        ) {

            return true;

        }

    }

    $deductions = firebaseGet("deductions") ?? [];

    foreach ($deductions as $item) {

        if (

            (string) ($item["employee_id"] ?? "") ===
            $id

        ) {

            return true;

        }

    }

    return false;

}


// ========================================
// โหลดข้อมูล
// ========================================

try {

    $employees = firebaseGet("employees") ?? [];

    // ตรวจสอบสิทธิ์แอดมินจากฐานข้อมูล

    if (

        !isset($employees[$adminId]) ||

        ($employees[$adminId]["role"] ?? "") !==
        "admin"

    ) {

        http_response_code(403);

        exit("ไม่มีสิทธิ์เข้าถึง");

    }


    // ====================================
    // บันทึกข้อมูล
    // ====================================

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        $csrf = $_POST["csrf_token"] ?? "";

        if (

            !is_string($csrf) ||

            !hash_equals(
                $_SESSION["admin_csrf"],
                $csrf
            )

        ) {

            throw new InvalidArgumentException(
                "กรุณารีเฟรชหน้าแล้วลองใหม่"
            );

        }

        $action = getField("action");


        // ================================
        // เพิ่มพนักงาน
        // ================================

        if ($action === "add") {

            $data = validateEmployee($employees);

            $data["device_id"] = "";

            $data["created_by"] = $adminId;

            $data["created_at"] =
                (int) round(microtime(true) * 1000);

            firebasePush(

                "employees",

                $data

            );

            finishAction("เพิ่มพนักงานสำเร็จ");

        }


        // ================================
        // แก้ไขพนักงาน
        // ================================

        elseif ($action === "edit") {

            $id = getField("employee_id");

            if (!isset($employees[$id])) {

                throw new InvalidArgumentException(
                    "ไม่พบข้อมูลพนักงาน"
                );

            }

            $data = validateEmployee(
                $employees,
                $id
            );

            // ป้องกันการลดสิทธิ์บัญชีตัวเอง

            if (

                $id === $adminId &&

                $data["role"] !== "admin"

            ) {

                throw new InvalidArgumentException(
                    "ไม่สามารถเปลี่ยนสิทธิ์แอดมินของตัวเองได้"
                );

            }

            if (
                ($_POST["reset_device"] ?? "") === "1"
            ) {

                $data["device_id"] = "";

            }

            $data["updated_by"] = $adminId;

            $data["updated_at"] =
                (int) round(microtime(true) * 1000);

            firebaseUpdate(

                "employees/" . $id,

                $data

            );

            if ($id === $adminId) {

                $_SESSION["fullname"] =
                    $data["fullname"];

            }

            finishAction("แก้ไขข้อมูลสำเร็จ");

        }


        // ================================
        // ลบพนักงาน
        // ================================

        elseif ($action === "delete") {

            $id = getField("employee_id");

            if (!isset($employees[$id])) {

                throw new InvalidArgumentException(
                    "ไม่พบข้อมูลพนักงาน"
                );

            }

            if ($id === $adminId) {

                throw new InvalidArgumentException(
                    "ไม่สามารถลบบัญชีตัวเองได้"
                );

            }

            $name =
                $employees[$id]["fullname"] ?? "";

            if (hasEmployeeHistory($id, $name)) {

                throw new InvalidArgumentException(
                    "พนักงานมีประวัติการทำงานหรือรายได้ จึงไม่สามารถลบบัญชีได้"
                );

            }

            firebaseDelete(

                "employees/" . $id

            );

            finishAction("ลบพนักงานสำเร็จ");

        } else {

            throw new InvalidArgumentException(
                "คำสั่งไม่ถูกต้อง"
            );

        }

    }


    // ====================================
    // โหลดข้อมูลสำหรับแก้ไข
    // ====================================

    if (

        isset($_GET["edit"]) &&

        is_string($_GET["edit"]) &&

        isset($employees[$_GET["edit"]])

    ) {

        $editId = $_GET["edit"];

        $editEmployee = $employees[$editId];

    }

} catch (InvalidArgumentException $ex) {

    $error = $ex->getMessage();

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "ไม่สามารถเชื่อมต่อระบบได้";

}

$isEditing = $editEmployee !== null;

$formType =

    $editEmployee["employee_type"]

    ?? "fulltime";

?>

<!DOCTYPE html>

<html lang="th">

<head>

<meta charset="utf-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>Admin | จัดการพนักงาน</title>

<style>

* {
    box-sizing: border-box;
}

body {

    margin: 0;

    padding: 20px;

    font-family: system-ui, sans-serif;

    background: #f1f5f9;

    color: #0f172a;

}

.container {

    max-width: 1200px;

    margin: auto;

}

.card {

    background: white;

    padding: 22px;

    border-radius: 16px;

    margin-bottom: 18px;

}

h2, h3 {

    margin: 0 0 15px;

}

a {

    text-decoration: none;

    color: #2563eb;

}

.form-grid {

    display: grid;

    grid-template-columns:

        repeat(auto-fit, minmax(200px, 1fr));

    gap: 15px;

}

label {

    display: block;

    font-size: 13px;

    font-weight: 600;

    color: #475569;

}

input, select {

    width: 100%;

    padding: 12px;

    margin-top: 6px;

    border: 1px solid #cbd5e1;

    border-radius: 9px;

    font: inherit;

}

input[type="checkbox"] {

    width: auto;

    margin-right: 8px;

}

button, .btn {

    display: inline-block;

    border: none;

    border-radius: 8px;

    padding: 10px 14px;

    color: white;

    font: inherit;

    cursor: pointer;

    text-decoration: none;

}

.btn-add {

    background: #16a34a;

}

.btn-edit {

    background: #2563eb;

}

.btn-del {

    background: #dc2626;

}

.btn-gray {

    background: #64748b;

}

.actions {

    display: flex;

    gap: 8px;

    margin-top: 18px;

    flex-wrap: wrap;

}

.table-wrap {

    overflow-x: auto;

}

table {

    width: 100%;

    border-collapse: collapse;

    font-size: 14px;

}

th, td {

    padding: 13px 10px;

    text-align: center;

    border-bottom: 1px solid #e2e8f0;

    white-space: nowrap;

}

th {

    background: #f8fafc;

    color: #475569;

}

.badge {

    display: inline-block;

    padding: 5px 9px;

    font-size: 12px;

    border-radius: 20px;

    background: #e2e8f0;

}

.badge-admin {

    background: #fef3c7;

    color: #92400e;

}

.badge-user {

    background: #dbeafe;

    color: #1e40af;

}

.notice {

    padding: 14px;

    border-radius: 9px;

    margin-bottom: 15px;

    font-size: 14px;

}

.error {

    background: #fee2e2;

    color: #991b1b;

}

.success {

    background: #dcfce7;

    color: #166534;

}

.small {

    font-size: 13px;

    color: #64748b;

}

.inline-form {

    display: inline-block;

}

[hidden] {

    display: none !important;

}

</style>

</head>

<body>

<div class="container">

    <h2>จัดการพนักงาน</h2>

    <p>

        ผู้ดูแลระบบ:

        <b><?= e($_SESSION["fullname"] ?? "") ?></b>

    </p>

    <p>

        <a href="index.php">

            ← กลับหน้าหลัก

        </a>

        |

        <a href="admin_report.php">

            📊 รายงานพนักงาน

        </a>
        |

<a href="admin_missions.php">

    🎯 จัดการภารกิจ

</a>

|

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


    <!-- เพิ่มหรือแก้ไขพนักงาน -->

    <div class="card">

        <h3>

            <?= $isEditing

                ? "✏️ แก้ไขข้อมูลพนักงาน"

                : "➕ เพิ่มพนักงาน" ?>

        </h3>

        <form method="post">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["admin_csrf"]) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="<?= $isEditing ? "edit" : "add" ?>"
            >

            <?php if ($isEditing): ?>

                <input
                    type="hidden"
                    name="employee_id"
                    value="<?= e($editId) ?>"
                >

            <?php endif; ?>

            <div class="form-grid">

                <label>

                    ชื่อ-นามสกุล

                    <input
                        name="fullname"
                        value="<?= e(
                            $editEmployee["fullname"] ?? ""
                        ) ?>"
                        required
                    >

                </label>

                <label>

                    Username

                    <input
                        name="username"
                        value="<?= e(
                            $editEmployee["username"] ?? ""
                        ) ?>"
                        required
                    >

                </label>

                <label>

                    รหัสผ่าน

                    <input
                        type="password"
                        name="password"
                        autocomplete="new-password"
                        placeholder="<?= $isEditing
                            ? "เว้นว่างถ้าไม่เปลี่ยน"
                            : "อย่างน้อย 10 ตัวอักษร" ?>"
                        <?= $isEditing ? "" : "required" ?>
                    >

                </label>

                <label>

                    สิทธิ์ผู้ใช้งาน

                    <select name="role">

                        <option
                            value="user"
                            <?= ($editEmployee["role"] ?? "")
                                !== "admin" ? "selected" : "" ?>
                        >

                            พนักงาน

                        </option>

                        <option
                            value="admin"
                            <?= ($editEmployee["role"] ?? "")
                                === "admin" ? "selected" : "" ?>
                        >

                            Admin

                        </option>

                    </select>

                </label>

                <label>

                    ประเภทพนักงาน

                    <select
                        name="employee_type"
                        id="employeeType"
                    >

                        <option
                            value="fulltime"
                            <?= $formType !== "parttime"
                                ? "selected" : "" ?>
                        >

                            พนักงานประจำ

                        </option>

                        <option
                            value="parttime"
                            <?= $formType === "parttime"
                                ? "selected" : "" ?>
                        >

                            Part-time

                        </option>

                    </select>

                </label>

                <label id="salaryBox">

                    เงินเดือน (บาท)

                    <input
                        type="number"
                        name="salary"
                        id="salary"
                        min="0"
                        step="0.01"
                        value="<?= e(
                            $editEmployee["salary"] ?? ""
                        ) ?>"
                    >

                </label>

                <label id="dailyBox">

                    ค่าแรงรายวัน (บาท)

                    <input
                        type="number"
                        name="daily_wage"
                        id="dailyWage"
                        min="0"
                        step="0.01"
                        value="<?= e(
                            $editEmployee["daily_wage"] ?? ""
                        ) ?>"
                    >

                </label>

            </div>

            <?php if ($isEditing): ?>

                <p>

                    <label>

                        <input
                            type="checkbox"
                            name="reset_device"
                            value="1"
                        >

                        Reset Device

                    </label>

                </p>

            <?php endif; ?>

            <div class="actions">

                <button type="submit" class="btn-add">

                    <?= $isEditing

                        ? "บันทึกการแก้ไข"

                        : "เพิ่มพนักงาน" ?>

                </button>

                <?php if ($isEditing): ?>

                    <a href="admin.php" class="btn btn-gray">

                        ยกเลิก

                    </a>

                <?php endif; ?>

            </div>

        </form>

    </div>


    <!-- รายชื่อพนักงาน -->

    <div class="card">

        <h3>

            รายชื่อพนักงาน

            (<?= count($employees) ?> คน)

        </h3>

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>

                        <th>ชื่อพนักงาน</th>

                        <th>Username</th>

                        <th>สิทธิ์</th>

                        <th>ประเภท</th>

                        <th>เงินเดือน</th>

                        <th>ค่าแรงรายวัน</th>

                        <th>จัดการ</th>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($employees as $id => $employee): ?>

                        <tr>

                            <td>

                                <?= e(
                                    $employee["fullname"] ?? ""
                                ) ?>

                            </td>

                            <td>

                                <?= e(
                                    $employee["username"] ?? ""
                                ) ?>

                            </td>

                            <td>

                                <?php if (
                                    ($employee["role"] ?? "") === "admin"
                                ): ?>

                                    <span class="badge badge-admin">

                                        Admin

                                    </span>

                                <?php else: ?>

                                    <span class="badge badge-user">

                                        พนักงาน

                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <?= ($employee["employee_type"] ?? "")
                                    === "parttime"

                                    ? "Part-time"

                                    : "ประจำ" ?>

                            </td>

                            <td>

                                <?= money(
                                    $employee["salary"] ?? 0
                                ) ?>

                            </td>

                            <td>

                                <?= money(
                                    $employee["daily_wage"] ?? 0
                                ) ?>

                            </td>

                            <td>

                                <a
                                    href="admin.php?edit=<?= rawurlencode(
                                        (string) $id
                                    ) ?>"
                                    class="btn btn-edit"
                                >

                                    แก้ไข

                                </a>

                                <?php if ((string) $id !== $adminId): ?>

                                    <form
                                        method="post"
                                        class="inline-form"
                                        onsubmit="return confirm('ยืนยันการลบพนักงาน?')"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e(
                                                $_SESSION["admin_csrf"]
                                            ) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete"
                                        >

                                        <input
                                            type="hidden"
                                            name="employee_id"
                                            value="<?= e($id) ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn-del"
                                        >

                                            ลบ

                                        </button>

                                    </form>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (empty($employees)): ?>

                        <tr>

                            <td colspan="7">

                                ไม่พบข้อมูลพนักงาน

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<script>

const typeSelect =
    document.getElementById("employeeType");

function toggleType() {

    const isParttime =

        typeSelect.value === "parttime";

    document.getElementById("salaryBox")
        .hidden = isParttime;

    document.getElementById("dailyBox")
        .hidden = !isParttime;

    document.getElementById("salary")
        .required = !isParttime;

    document.getElementById("dailyWage")
        .required = isParttime;

}

typeSelect.addEventListener(

    "change",

    toggleType

);

toggleType();

</script>

</body>

</html>
