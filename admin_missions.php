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

$success = $_SESSION["mission_flash"] ?? "";

unset($_SESSION["mission_flash"]);

$missions = [];

$employees = [];

$today = date("Y-m-d");


// ========================================
// กำหนดสัปดาห์ปัจจุบัน
// ========================================

$now = new DateTimeImmutable("today");

$weekStart = $now->modify(

    "-" . ((int) $now->format("N") - 1) . " days"

);

$weekEnd = $weekStart->modify("+6 days");


// ========================================
// CSRF Token
// ========================================

if (empty($_SESSION["mission_admin_csrf"])) {

    $_SESSION["mission_admin_csrf"] =

        bin2hex(random_bytes(32));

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

function field($name) {

    $value = $_POST[$name] ?? "";

    return is_string($value)

        ? trim($value)

        : "";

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

function toSatang($value) {

    if (

        !is_string($value) ||

        !preg_match(
            '/^\d{1,6}(\.\d{1,2})?$/',
            $value
        )

    ) {

        throw new InvalidArgumentException(
            "จำนวนเงินรางวัลไม่ถูกต้อง"
        );

    }

    $parts = explode(".", $value);

    $amount =

        ((int) $parts[0] * 100) +

        (int) str_pad(

            $parts[1] ?? "",

            2,

            "0",

            STR_PAD_RIGHT

        );

    if ($amount <= 0) {

        throw new InvalidArgumentException(
            "เงินรางวัลต้องมากกว่า 0 บาท"
        );

    }

    return $amount;

}

function finishMissionAction($message) {

    $_SESSION["mission_flash"] = $message;

    $_SESSION["mission_admin_csrf"] =

        bin2hex(random_bytes(32));

    header("Location: admin_missions.php");

    exit;

}


// ========================================
// อ่านภารกิจพร้อม ETag
// ป้องกันการอนุมัติซ้ำพร้อมกัน
// ========================================

function readMission($id) {

    if (
        !preg_match('/^[a-zA-Z0-9_-]{1,128}$/', $id)
    ) {

        throw new InvalidArgumentException(
            "รหัสภารกิจไม่ถูกต้อง"
        );

    }

    $url =

        FIREBASE_DATABASE_URL .

        "/missions/" .

        rawurlencode($id) .

        ".json";

    $context = stream_context_create([

        "http" => [

            "method" => "GET",

            "header" =>

                "Authorization: Bearer " .

                firebaseAccessToken() . "\r\n" .

                "X-Firebase-ETag: true\r\n",

            "timeout" => 20,

            "ignore_errors" => true,

            "follow_location" => 0

        ],

        "ssl" => [

            "verify_peer" => true,

            "verify_peer_name" => true

        ]

    ]);

    $json = @file_get_contents(

        $url,

        false,

        $context

    );

    $etag = null;

    $status = 0;

    foreach ($http_response_header ?? [] as $header) {

        if (preg_match(

            '/^HTTP\/\S+\s+(\d{3})/',

            $header,

            $matches

        )) {

            $status = (int) $matches[1];

        }

        if (stripos($header, "ETag:") === 0) {

            $etag = trim(substr($header, 5));

        }

    }

    if (

        $json === false ||

        $status !== 200 ||

        $etag === null

    ) {

        throw new RuntimeException(
            "ไม่สามารถโหลดภารกิจได้"
        );

    }

    $data = json_decode($json, true);

    if (!is_array($data)) {

        throw new InvalidArgumentException(
            "ไม่พบภารกิจ"
        );

    }

    return [

        "data" => $data,

        "etag" => $etag,

        "url" => $url

    ];

}


// ========================================
// บันทึกภารกิจแบบมีเงื่อนไข
// ========================================

function writeMission($record, $data) {

    try {

        firebaseHttpRequest(

            $record["url"],

            "PUT",

            [

                "Authorization: Bearer " .

                    firebaseAccessToken(),

                "Content-Type: application/json",

                "If-Match: " . $record["etag"]

            ],

            json_encode(

                $data,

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

            throw new InvalidArgumentException(

                "ข้อมูลภารกิจมีการเปลี่ยนแปลง กรุณารีเฟรชแล้วลองใหม่"

            );

        }

        throw $ex;

    }

}


// ========================================
// โหลดข้อมูล
// ========================================

try {

    $employees = firebaseGet("employees") ?? [];

    // ตรวจสอบสิทธิ์แอดมินจาก Firebase

    if (

        !isset($employees[$adminId]) ||

        ($employees[$adminId]["role"] ?? "") !== "admin"

    ) {

        http_response_code(403);

        exit("ไม่มีสิทธิ์เข้าถึง");

    }

    $missions = firebaseGet("missions") ?? [];


    // ====================================
    // รับคำสั่งจากแอดมิน
    // ====================================

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        $csrf = $_POST["csrf_token"] ?? "";

        if (

            !is_string($csrf) ||

            !hash_equals(

                $_SESSION["mission_admin_csrf"],

                $csrf

            )

        ) {

            throw new InvalidArgumentException(

                "กรุณารีเฟรชหน้าแล้วลองใหม่"

            );

        }

        $action = field("action");


        // ================================
        // สร้างภารกิจใหม่
        // ================================

        if ($action === "create") {

            $title = field("title");

            $description = field("description");

            $startDate = field("start_date");

            $endDate = field("end_date");

            $reward = field("reward");

            if (

                $title === "" ||

                $description === "" ||

                strlen($title) > 300 ||

                strlen($description) > 3000

            ) {

                throw new InvalidArgumentException(

                    "กรุณากรอกชื่อและรายละเอียดภารกิจ"

                );

            }

            if (

                !validDate($startDate) ||

                !validDate($endDate) ||

                $startDate > $endDate ||

                $endDate < $today

            ) {

                throw new InvalidArgumentException(

                    "ช่วงวันที่ภารกิจไม่ถูกต้อง"

                );

            }

            $start =
                new DateTimeImmutable($startDate);

            $end =
                new DateTimeImmutable($endDate);

            if ($start->diff($end)->days > 6) {

                throw new InvalidArgumentException(

                    "ภารกิจรายสัปดาห์กำหนดได้ไม่เกิน 7 วัน"

                );

            }

            $rewardSatang = toSatang($reward);

            firebasePush("missions", [

                "title" => $title,

                "description" => $description,

                "start_date" => $startDate,

                "end_date" => $endDate,

                "reward_satang" => $rewardSatang,

                "status" => "open",

                "created_by" => $adminId,

                "created_at" => (int) round(

                    microtime(true) * 1000

                )

            ]);

            finishMissionAction(

                "สร้างภารกิจสำเร็จ"

            );

        }


        // ================================
        // อนุมัติภารกิจและแบ่งรางวัล
        // ================================

        elseif ($action === "approve") {

            $id = field("mission_id");

            $record = readMission($id);

            $mission = $record["data"];

            if (

                ($mission["status"] ?? "") !== "open"

            ) {

                throw new InvalidArgumentException(

                    "ภารกิจนี้ได้รับการดำเนินการแล้ว"

                );

            }

            $selected = $_POST["participants"] ?? [];

            if (

                !is_array($selected) ||

                count($selected) === 0

            ) {

                throw new InvalidArgumentException(

                    "กรุณาเลือกผู้ที่ทำภารกิจสำเร็จ"

                );

            }

            foreach ($selected as $employeeId) {

                if (!is_string($employeeId)) {

                    throw new InvalidArgumentException(

                        "ข้อมูลพนักงานไม่ถูกต้อง"

                    );

                }

            }

            $selected = array_values(

                array_unique($selected)

            );

            $participants =

                $mission["participants"] ?? [];

            foreach ($selected as $employeeId) {

                if (

                    !isset($employees[$employeeId]) ||

                    !isset($participants[$employeeId]) ||

                    ($participants[$employeeId]["status"] ?? "")

                        !== "submitted"

                ) {

                    throw new InvalidArgumentException(

                        "สามารถอนุมัติได้เฉพาะผู้ที่ส่งภารกิจแล้ว"

                    );

                }

            }

            $rewardSatang =

                $mission["reward_satang"] ?? 0;

            if (

                !is_int($rewardSatang) ||

                $rewardSatang <= 0

            ) {

                throw new RuntimeException(

                    "ยอดเงินรางวัลไม่ถูกต้อง"

                );

            }

            $peopleCount = count($selected);

            // แบ่งเงินให้ยอดรวมตรงกับรางวัล

            $shareSatang = intdiv(

                $rewardSatang,

                $peopleCount

            );

            $remainder =

                $rewardSatang % $peopleCount;

            $shares = [];

            sort($selected, SORT_STRING);

            foreach ($selected as $index => $employeeId) {

                $shares[$employeeId] =

                    $shareSatang +

                    ($index < $remainder ? 1 : 0);

            }

            // บันทึกรางวัลไว้ในภารกิจเดียว
            // ไม่สร้างรายการรางวัลซ้ำหลายก้อน

            $mission["shares"] = $shares;

            $mission["status"] = "approved";

            $mission["approved_by"] = $adminId;

            $mission["approved_date"] = $today;

            $mission["approved_at"] = (int) round(

                microtime(true) * 1000

            );

            writeMission(

                $record,

                $mission

            );

            finishMissionAction(

                "อนุมัติภารกิจและแบ่งเงินรางวัลสำเร็จ"

            );

        }


        // ================================
        // ยกเลิกภารกิจ
        // ================================

        elseif ($action === "cancel") {

            $id = field("mission_id");

            $record = readMission($id);

            $mission = $record["data"];

            if (

                ($mission["status"] ?? "") !== "open"

            ) {

                throw new InvalidArgumentException(

                    "ไม่สามารถยกเลิกภารกิจที่อนุมัติแล้วได้"

                );

            }

            $reason = field("cancel_reason");

            if (

                $reason === "" ||

                strlen($reason) > 1500

            ) {

                throw new InvalidArgumentException(

                    "กรุณาระบุเหตุผลการยกเลิก"

                );

            }

            $mission["status"] = "cancelled";

            $mission["cancel_reason"] = $reason;

            $mission["cancelled_by"] = $adminId;

            $mission["cancelled_at"] = (int) round(

                microtime(true) * 1000

            );

            writeMission(

                $record,

                $mission

            );

            finishMissionAction(

                "ยกเลิกภารกิจสำเร็จ"

            );

        } else {

            throw new InvalidArgumentException(

                "คำสั่งไม่ถูกต้อง"

            );

        }

    }

    uasort($missions, function ($a, $b) {

        return

            ($b["created_at"] ?? 0) <=>

            ($a["created_at"] ?? 0);

    });

} catch (InvalidArgumentException $ex) {

    $error = $ex->getMessage();

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = "ไม่สามารถเชื่อมต่อระบบได้ กรุณาลองใหม่";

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

<title>จัดการภารกิจประจำสัปดาห์</title>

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

    max-width: 1000px;

    margin: auto;

}

.card {

    background: white;

    padding: 22px;

    border-radius: 16px;

    margin-bottom: 18px;

    box-shadow: 0 3px 12px rgba(0,0,0,.04);

}

h2,h3 {

    margin: 0 0 14px;

}

a {

    color: #2563eb;

    text-decoration: none;

    font-weight: 600;

}

.form-grid {

    display: grid;

    grid-template-columns:

        repeat(auto-fit,minmax(180px,1fr));

    gap: 12px;

}

label {

    display: block;

    color: #475569;

    font-size: 14px;

    margin-top: 10px;

}

input,textarea {

    width: 100%;

    padding: 12px;

    margin-top: 7px;

    border: 1px solid #cbd5e1;

    border-radius: 9px;

    font: inherit;

    background: #fff;

}

textarea {

    resize: vertical;

    min-height: 95px;

}

button {

    border: 0;

    border-radius: 9px;

    padding: 12px 16px;

    background: #2563eb;

    color: white;

    font: inherit;

    font-weight: 600;

    cursor: pointer;

    margin-top: 12px;

}

.btn-green {

    background: #16a34a;

}

.btn-red {

    background: #dc2626;

}

.mission-header {

    display: flex;

    justify-content: space-between;

    align-items: flex-start;

    flex-wrap: wrap;

    gap: 8px;

}

.reward {

    color: #16a34a;

    font-size: 24px;

    font-weight: 700;

}

.badge {

    display: inline-block;

    padding: 5px 10px;

    border-radius: 20px;

    font-size: 12px;

    font-weight: 600;

}

.open {

    background: #dbeafe;

    color: #1e40af;

}

.approved {

    background: #dcfce7;

    color: #166534;

}

.cancelled {

    background: #fee2e2;

    color: #991b1b;

}

.pending {

    background: #fef3c7;

    color: #92400e;

}

.small {

    font-size: 13px;

    color: #64748b;

}

.description {

    white-space: pre-wrap;

    overflow-wrap: anywhere;

    line-height: 1.6;

}

.participant {

    padding: 13px;

    border: 1px solid #e2e8f0;

    background: #f8fafc;

    border-radius: 10px;

    margin-top: 10px;

}

input[type="checkbox"] {

    width: auto;

    margin: 0 8px 0 0;

}

.notice {

    font-size: 14px;

    padding: 13px;

    border-radius: 10px;

    margin: 12px 0;

    background: #f1f5f9;

    color: #475569;

}

.success {

    background: #dcfce7;

    color: #166534;

}

.error {

    background: #fee2e2;

    color: #991b1b;

}

.preview {

    background: #eff6ff;

    color: #1e40af;

    padding: 13px;

    border-radius: 9px;

    margin-top: 12px;

}

.empty {

    color: #64748b;

    text-align: center;

    padding: 25px;

}

.cancel-form {

    border-top: 1px solid #e2e8f0;

    margin-top: 20px;

    padding-top: 15px;

}

.reward-row {

    display: flex;

    justify-content: space-between;

    gap: 10px;

    padding: 10px 0;

    border-bottom: 1px solid #e2e8f0;

}

</style>

</head>

<body>

<div class="container">

    <p>

        <a href="admin.php">

            ← กลับหน้าแอดมิน

        </a>

        |

        <a href="index.php">

            หน้าหลัก

        </a>

    </p>

    <h2>🎯 จัดการภารกิจประจำสัปดาห์</h2>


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


    <!-- สร้างภารกิจ -->

    <div class="card">

        <h3>➕ สร้างภารกิจใหม่</h3>

        <form method="post">

            <input
                type="hidden"
                name="action"
                value="create"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(
                    $_SESSION["mission_admin_csrf"]
                ) ?>"
            >

            <label>

                ชื่อภารกิจ

                <input
                    name="title"
                    placeholder="เช่น ทำความสะอาดเครื่องบดกาแฟ"
                    maxlength="100"
                    required
                >

            </label>

            <label>

                รายละเอียดและเงื่อนไข

                <textarea
                    name="description"
                    placeholder="ระบุสิ่งที่ต้องทำและเกณฑ์ตรวจรับงาน"
                    maxlength="1000"
                    required
                ></textarea>

            </label>

            <div class="form-grid">

                <label>

                    วันที่เริ่มภารกิจ

                    <input
                        type="date"
                        name="start_date"
                        value="<?= e(
                            $weekStart->format("Y-m-d")
                        ) ?>"
                        required
                    >

                </label>

                <label>

                    วันที่สิ้นสุด

                    <input
                        type="date"
                        name="end_date"
                        value="<?= e(
                            $weekEnd->format("Y-m-d")
                        ) ?>"
                        required
                    >

                </label>

                <label>

                    เงินรางวัลรวม (บาท)

                    <input
                        type="number"
                        name="reward"
                        placeholder="300"
                        min="0.01"
                        max="999999.99"
                        step="0.01"
                        required
                    >

                </label>

            </div>

            <button type="submit" class="btn-green">

                สร้างภารกิจ

            </button>

        </form>

    </div>


    <!-- รายการภารกิจ -->

    <h3>

        ภารกิจทั้งหมด (<?= count($missions) ?>)

    </h3>

    <?php if (empty($missions)): ?>

        <div class="card empty">

            ยังไม่มีภารกิจ

        </div>

    <?php endif; ?>


    <?php foreach ($missions as $id => $mission): ?>

        <?php

            $status = $mission["status"] ?? "";

            $participants =
                $mission["participants"] ?? [];

            $shares = $mission["shares"] ?? [];

            $reward =
                ($mission["reward_satang"] ?? 0) / 100;

            if ($status === "approved") {

                $statusText = "อนุมัติแล้ว";

                $statusClass = "approved";

            } elseif ($status === "cancelled") {

                $statusText = "ยกเลิก";

                $statusClass = "cancelled";

            } elseif (($mission["start_date"] ?? "") > $today) {

                $statusText = "รอเริ่มภารกิจ";

                $statusClass = "pending";

            } elseif (($mission["end_date"] ?? "") < $today) {

                $statusText = "หมดเขต / รอตรวจสอบ";

                $statusClass = "pending";

            } else {

                $statusText = "กำลังดำเนินการ";

                $statusClass = "open";

            }

        ?>

        <div class="card">

            <div class="mission-header">

                <div>

                    <h3>

                        <?= e($mission["title"] ?? "") ?>

                    </h3>

                    <span class="badge <?= e($statusClass) ?>">

                        <?= e($statusText) ?>

                    </span>

                </div>

                <div class="reward">

                    ฿<?= money($reward) ?>

                </div>

            </div>

            <p class="small">

                <?= e(thaiDate($mission["start_date"])) ?>

                -

                <?= e(thaiDate($mission["end_date"])) ?>

                |

                ผู้เข้าร่วม <?= count($participants) ?> คน

            </p>

            <div class="description">

                <?= e($mission["description"] ?? "") ?>

            </div>


            <!-- ตรวจสอบผู้เข้าร่วม -->

            <?php if ($status === "open"): ?>

                <h3 style="margin-top:22px;">

                    ผู้เข้าร่วมภารกิจ

                </h3>

                <?php if (empty($participants)): ?>

                    <div class="notice">

                        ยังไม่มีพนักงานเข้าร่วมภารกิจ

                    </div>

                <?php else: ?>

                    <form
                        method="post"
                        class="approval-form"
                        data-reward="<?= e($reward) ?>"
                        onsubmit="return confirm('ยืนยันอนุมัติภารกิจและแบ่งเงินรางวัล?')"
                    >

                        <input
                            type="hidden"
                            name="action"
                            value="approve"
                        >

                        <input
                            type="hidden"
                            name="mission_id"
                            value="<?= e($id) ?>"
                        >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e(
                                $_SESSION["mission_admin_csrf"]
                            ) ?>"
                        >

                        <?php foreach ($participants as $employeeId => $participant): ?>

                            <div class="participant">

                                <label>

                                    <input
                                        type="checkbox"
                                        name="participants[]"
                                        value="<?= e($employeeId) ?>"
                                        class="participant-checkbox"
                                        <?= ($participant["status"] ?? "")
                                            === "submitted"

                                            && isset($employees[$employeeId])

                                            ? "checked"

                                            : "disabled" ?>
                                    >

                                    <b>

                                        <?= e(
                                            $employees[$employeeId]["fullname"]

                                            ?? $participant["employee_name"]

                                            ?? "พนักงาน"
                                        ) ?>

                                    </b>

                                </label>

                                <?php if (
                                    ($participant["status"] ?? "") === "submitted"
                                ): ?>

                                    <span class="badge approved">

                                        ส่งงานแล้ว

                                    </span>

                                    <p class="description small">

                                        <?= e(
                                            $participant["submission"] ?? ""
                                        ) ?>

                                    </p>

                                <?php else: ?>

                                    <span class="badge pending">

                                        ยังไม่ส่งงาน

                                    </span>

                                <?php endif; ?>

                            </div>

                        <?php endforeach; ?>

                        <div class="preview">

                            กรุณาเลือกผู้ที่ทำภารกิจสำเร็จ

                        </div>

                        <button
                            type="submit"
                            class="btn-green"
                        >

                            อนุมัติและแบ่งเงินรางวัล

                        </button>

                    </form>

                <?php endif; ?>


                <!-- ยกเลิกภารกิจ -->

                <form
                    method="post"
                    class="cancel-form"
                    onsubmit="return confirm('ยืนยันยกเลิกภารกิจนี้?')"
                >

                    <input
                        type="hidden"
                        name="action"
                        value="cancel"
                    >

                    <input
                        type="hidden"
                        name="mission_id"
                        value="<?= e($id) ?>"
                    >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(
                            $_SESSION["mission_admin_csrf"]
                        ) ?>"
                    >

                    <input
                        name="cancel_reason"
                        placeholder="เหตุผลการยกเลิกภารกิจ"
                        maxlength="500"
                        required
                    >

                    <button type="submit" class="btn-red">

                        ยกเลิกภารกิจ

                    </button>

                </form>


            <?php elseif ($status === "approved"): ?>

                <h3 style="margin-top:20px;">

                    เงินรางวัลที่ได้รับ

                </h3>

                <?php foreach ($shares as $employeeId => $amountSatang): ?>

                    <div class="reward-row">

                        <span>

                            <?= e(
                                $employees[$employeeId]["fullname"]

                                ?? $participants[$employeeId]["employee_name"]

                                ?? "พนักงาน"
                            ) ?>

                        </span>

                        <b style="color:#16a34a;">

                            +฿<?= money($amountSatang / 100) ?>

                        </b>

                    </div>

                <?php endforeach; ?>

                <div class="notice success">

                    อนุมัติวันที่

                    <?= e(thaiDate(
                        $mission["approved_date"]
                    )) ?>

                    — ไม่สามารถอนุมัติซ้ำได้

                </div>


            <?php elseif ($status === "cancelled"): ?>

                <div class="notice error">

                    เหตุผลการยกเลิก:

                    <?= e($mission["cancel_reason"] ?? "") ?>

                </div>

            <?php endif; ?>

        </div>

    <?php endforeach; ?>

</div>

<script>

document.querySelectorAll(".approval-form")
    .forEach(form => {

        function updatePreview() {

            const reward = Number(
                form.dataset.reward || 0
            );

            const count = form.querySelectorAll(
                ".participant-checkbox:checked"
            ).length;

            const preview =
                form.querySelector(".preview");

            const button =
                form.querySelector('button[type="submit"]');

            button.disabled = count === 0;

            preview.textContent =

                count > 0

                ? "รางวัลรวม " + reward.toFixed(2) +

                  " บาท / " + count +

                  " คน ≈ " +

                  (reward / count).toFixed(2) +

                  " บาทต่อคน"

                : "กรุณาเลือกผู้ที่ทำภารกิจสำเร็จ";

        }

        form.querySelectorAll(".participant-checkbox")
            .forEach(box => {

                box.addEventListener(
                    "change",
                    updatePreview
                );

            });

        updatePreview();

    });

</script>

</body>

</html>
