<?php

session_start();

date_default_timezone_set("Asia/Bangkok");

require_once __DIR__ . "/firebase.php";

header("Cache-Control: no-store");

if (empty($_SESSION["employee_id"])) {

    header("Location: login.php");

    exit;

}

$employeeId = (string) $_SESSION["employee_id"];

$employeeName = $_SESSION["fullname"] ?? "";

$today = date("Y-m-d");

// รอบปัจจุบัน: วันที่ 1–15 หรือ 16–วันสุดท้ายของเดือน
$defaultStart = date("Y-m-") . ((int) date("d") <= 15 ? "01" : "16");
$defaultEnd = (int) date("d") <= 15
    ? date("Y-m-") . "15"
    : date("Y-m-t");

function validMissionDate($value) {
    if (!is_string($value) || !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D', $value)) {
        return false;
    }
    [$year, $month, $day] = array_map("intval", explode("-", $value));
    return checkdate($month, $day, $year);
}

$rangeStart = $_GET["start_date"] ?? $defaultStart;
$rangeEnd = $_GET["end_date"] ?? $defaultEnd;
$rangeError = "";

if (!validMissionDate($rangeStart) || !validMissionDate($rangeEnd)
    || $rangeStart > $rangeEnd) {
    $rangeStart = $defaultStart;
    $rangeEnd = $defaultEnd;
    $rangeError = "ช่วงวันที่ไม่ถูกต้อง ระบบจึงแสดงรอบปัจจุบัน";
}

$showHistory = ($_GET["view"] ?? "") === "history";
$rangeQuery = http_build_query([
    "start_date" => $rangeStart,
    "end_date" => $rangeEnd
]);

function missionDateInRange($value, $start, $end) {
    return validMissionDate($value) && $value >= $start && $value <= $end;
}

$missions = [];

$error = "";

$success = $_SESSION["employee_mission_flash"] ?? "";

unset($_SESSION["employee_mission_flash"]);


// ========================================
// CSRF Token
// ========================================

if (empty($_SESSION["employee_mission_csrf"])) {

    $_SESSION["employee_mission_csrf"] =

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

function money($value) {

    return number_format((float) $value, 2);

}

function thaiDate($value) {

    $time = strtotime($value);

    return date("d/m/", $time) .

        ((int) date("Y", $time) + 543);

}

function field($name) {

    $value = $_POST[$name] ?? "";

    return is_string($value)

        ? trim($value)

        : "";

}

function finishAction($message) {

    $_SESSION["employee_mission_flash"] =

        $message;

    $_SESSION["employee_mission_csrf"] =

        bin2hex(random_bytes(32));

    global $rangeQuery;
    header("Location: missions.php?" . $rangeQuery);

    exit;

}


// ========================================
// อ่านภารกิจพร้อม ETag
// ========================================

function readMission($id) {

    if (

        !preg_match(

            '/^[a-zA-Z0-9_-]{1,128}$/',

            $id

        )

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

    $status = 0;

    $etag = null;

    foreach ($http_response_header ?? [] as $header) {

        if (

            preg_match(

                '/^HTTP\/\S+\s+(\d{3})/',

                $header,

                $matches

            )

        ) {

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

    $mission = json_decode($json, true);

    if (!is_array($mission)) {

        throw new InvalidArgumentException(

            "ไม่พบภารกิจ"

        );

    }

    return [

        "url" => $url,

        "etag" => $etag,

        "data" => $mission

    ];

}


// ========================================
// บันทึกแบบมีเงื่อนไข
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
// เริ่มการทำงาน
// ========================================

try {

    $employee = firebaseGet(

        "employees/" . $employeeId

    );

    if (!is_array($employee)) {

        http_response_code(403);

        exit("ไม่พบข้อมูลพนักงาน");

    }

    $employeeName =

        $employee["fullname"] ?? $employeeName;


    // ====================================
    // รับคำสั่งจากพนักงาน
    // ====================================

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        $csrf = $_POST["csrf_token"] ?? "";

        if (

            !is_string($csrf) ||

            !hash_equals(

                $_SESSION["employee_mission_csrf"],

                $csrf

            )

        ) {

            throw new InvalidArgumentException(

                "กรุณารีเฟรชหน้าแล้วลองใหม่"

            );

        }

        $action = field("action");

        $missionId = field("mission_id");

        $record = readMission($missionId);

        $mission = $record["data"];

        $status = $mission["status"] ?? "";

        if ($status !== "open") {

            throw new InvalidArgumentException(

                "ภารกิจนี้ปิดรับแล้ว"

            );

        }

        $startDate = $mission["start_date"] ?? "";

        $endDate = $mission["end_date"] ?? "";

        // ตรวจสอบวันเริ่มต้นและวันหมดเขต

        if (

            $today < $startDate ||

            $today > $endDate

        ) {

            throw new InvalidArgumentException(

                "อยู่นอกช่วงเวลาที่กำหนดของภารกิจ"

            );

        }

        $participants =

            $mission["participants"] ?? [];

        if (!is_array($participants)) {

            throw new RuntimeException(

                "ข้อมูลผู้เข้าร่วมไม่ถูกต้อง"

            );

        }

        $myParticipation =

            $participants[$employeeId] ?? null;


        // ================================
        // เข้าร่วมภารกิจ
        // ================================

        if ($action === "join") {

            if ($myParticipation !== null) {

                throw new InvalidArgumentException(

                    "คุณเข้าร่วมภารกิจนี้แล้ว"

                );

            }

            $participants[$employeeId] = [

                "employee_name" => $employeeName,

                "status" => "joined",

                "joined_at" => (int) round(

                    microtime(true) * 1000

                )

            ];

            $mission["participants"] = $participants;

            writeMission(

                $record,

                $mission

            );

            finishAction(

                "เข้าร่วมภารกิจสำเร็จ"

            );

        }


        // ================================
        // ส่งภารกิจ
        // ================================

        elseif ($action === "submit") {

            if (

                !is_array($myParticipation) ||

                !in_array(

                    $myParticipation["status"] ?? "",

                    ["joined", "submitted"],

                    true

                )

            ) {

                throw new InvalidArgumentException(

                    "กรุณาเข้าร่วมภารกิจก่อนส่งงาน"

                );

            }

            $submission = field("submission");

            if (

                $submission === "" ||

                strlen($submission) > 3000

            ) {

                throw new InvalidArgumentException(

                    "กรุณาระบุรายละเอียดงานที่ทำ"

                );

            }

            $participants[$employeeId]["status"] =

                "submitted";

            $participants[$employeeId]["submission"] =

                $submission;

            $participants[$employeeId]["submitted_at"] =

                (int) round(microtime(true) * 1000);

            $mission["participants"] = $participants;

            writeMission(

                $record,

                $mission

            );

            finishAction(

                "ส่งภารกิจสำเร็จ รอแอดมินตรวจสอบ"

            );

        }


        // ================================
        // ถอนตัวก่อนส่งงาน
        // ================================

        elseif ($action === "leave") {

            if (

                ($myParticipation["status"] ?? "") !==

                "joined"

            ) {

                throw new InvalidArgumentException(

                    "ไม่สามารถถอนตัวหลังส่งงานแล้ว"

                );

            }

            unset($participants[$employeeId]);

            if (empty($participants)) {

                unset($mission["participants"]);

            } else {

                $mission["participants"] =

                    $participants;

            }

            writeMission(

                $record,

                $mission

            );

            finishAction(

                "ถอนตัวออกจากภารกิจแล้ว"

            );

        } else {

            throw new InvalidArgumentException(

                "คำสั่งไม่ถูกต้อง"

            );

        }

    }


    // ====================================
    // โหลดรายการภารกิจ
    // ====================================

    $allMissions = firebaseGet("missions") ?? [];

    foreach ($allMissions as $id => $mission) {

        if (!is_array($mission)) {

            continue;

        }

        $status = $mission["status"] ?? "";

        $myParticipation =

            $mission["participants"][$employeeId]

            ?? null;

        // ภารกิจที่เปิดอยู่ แสดงได้ทุกคน
        // ภารกิจที่ปิดแล้ว แสดงเฉพาะคนที่เคยเข้าร่วม

        if (

            $status === "open" ||

            $myParticipation !== null ||

            isset($mission["shares"][$employeeId])

        ) {

            $missions[$id] = $mission;

        }

    }

    uasort($missions, function ($a, $b) {

        $aOpen = ($a["status"] ?? "") === "open";

        $bOpen = ($b["status"] ?? "") === "open";

        if ($aOpen !== $bOpen) {

            return $bOpen <=> $aOpen;

        }

        return

            ($b["created_at"] ?? 0) <=>

            ($a["created_at"] ?? 0);

    });

} catch (InvalidArgumentException $ex) {

    $error = $ex->getMessage();

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error =

        "ไม่สามารถเชื่อมต่อระบบได้ กรุณาลองใหม่";

}


// ========================================
// สรุปภารกิจของพนักงาน
// ========================================

$activeCount = 0;

$waitingCount = 0;

$rewardSatangInRange = 0;

$activeMissions = [];
$historyMissions = [];

foreach ($missions as $id => $mission) {

    $status = $mission["status"] ?? "";

    $my = $mission["participants"][$employeeId] ?? [];
    $myStatus = $my["status"] ?? "";
    $expired = $today > ($mission["end_date"] ?? "");
    $hasParticipation = isset($mission["participants"][$employeeId])
        || isset($mission["shares"][$employeeId]);

    // งานเปิดและยังไม่หมดเขต หรือส่งงานแล้วแต่แอดมินยังไม่ตรวจ
    if ($status === "open" && (!$expired || $myStatus === "submitted")) {
        $activeMissions[$id] = $mission;
    } elseif ($hasParticipation) {
        // เก็บประวัติเฉพาะงานที่ตนเองเคยเข้าร่วมหรือได้รับรางวัล
        $historyDate = $status === "approved"
            ? ($mission["approved_date"] ?? "")
            : ($mission["end_date"] ?? "");
        if (missionDateInRange($historyDate, $rangeStart, $rangeEnd)) {
            $historyMissions[$id] = $mission;
        }
    }

    if (

        $status === "open" &&
        !$expired &&
        ($my["status"] ?? "") === "joined"

    ) {

        $activeCount++;

    }

    if (

        $status === "open" &&

        ($my["status"] ?? "") === "submitted"

    ) {

        $waitingCount++;

    }

    if (

        $status === "approved" &&

        missionDateInRange(
            $mission["approved_date"] ?? "",
            $rangeStart,
            $rangeEnd
        )

    ) {

        $rewardSatangInRange += (int) ($mission["shares"][$employeeId] ?? 0);

    }

}

// เลือกแท็บแสดงผล ไม่แก้ไขข้อมูล Firebase
$activeUrl = "missions.php?" . $rangeQuery;
$historyUrl = $activeUrl . "&view=history";
$rewardInRange = $rewardSatangInRange / 100;
$displayMissions = $showHistory ? $historyMissions : $activeMissions;

?>

<!DOCTYPE html>

<html lang="th">

<head>

<meta charset="utf-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>ภารกิจของฉัน</title>

<style>

* {

    box-sizing: border-box;

}

body {

    margin: 0;

    padding: 16px;

    font-family: system-ui, sans-serif;

    background: #f1f5f9;

    color: #0f172a;

}

.container {

    max-width: 600px;

    margin: auto;

}

.card {

    background: white;

    padding: 20px;

    border-radius: 16px;

    margin-bottom: 16px;

    box-shadow: 0 3px 12px rgba(0,0,0,.04);

}

h2,h3 {

    margin: 0 0 12px;

}

a {

    color: #2563eb;

    text-decoration: none;

    font-weight: 600;

}

.back {

    display: inline-block;

    margin-bottom: 16px;

}

.reward-card {

    padding: 24px;

    background: #1e40af;

    color: white;

    border-radius: 16px;

    margin-bottom: 16px;

}

.reward-value {

    font-size: 36px;

    font-weight: 700;

    margin: 10px 0;

}

.stats {

    display: grid;

    grid-template-columns: 1fr 1fr;

    gap: 12px;

    margin-bottom: 18px;

}

.stat {

    background: white;

    padding: 16px;

    border-radius: 12px;

}

.stat-value {

    font-size: 24px;

    font-weight: 700;

    margin-top: 6px;

}

.small {

    color: #64748b;

    font-size: 13px;

}

.mission-header {

    display: flex;

    justify-content: space-between;

    align-items: flex-start;

    gap: 8px;

}

.mission-reward {

    font-size: 23px;

    color: #16a34a;

    font-weight: 700;

    white-space: nowrap;

}

.badge {

    display: inline-block;

    font-size: 12px;

    padding: 5px 9px;

    border-radius: 20px;

    font-weight: 600;

}

.badge-blue {

    background: #dbeafe;

    color: #1e40af;

}

.badge-green {

    background: #dcfce7;

    color: #166534;

}

.badge-yellow {

    background: #fef3c7;

    color: #92400e;

}

.badge-red {

    background: #fee2e2;

    color: #991b1b;

}

.badge-gray {

    background: #e2e8f0;

    color: #475569;

}

.description {

    white-space: pre-wrap;

    overflow-wrap: anywhere;

    font-size: 14px;

    line-height: 1.7;

    margin: 14px 0;

    color: #334155;

}

.info-box {

    display: flex;

    justify-content: space-between;

    gap: 10px;

    padding: 12px;

    background: #f8fafc;

    border-radius: 9px;

    font-size: 13px;

    margin-top: 12px;

}

button {

    width: 100%;

    margin-top: 12px;

    padding: 13px;

    border: 0;

    border-radius: 9px;

    background: #2563eb;

    color: white;

    font: inherit;

    font-weight: 600;

    cursor: pointer;

}

.btn-green {

    background: #16a34a;

}

.btn-gray {

    background: #64748b;

}

textarea {

    width: 100%;

    padding: 12px;

    border: 1px solid #cbd5e1;

    border-radius: 9px;

    font: inherit;

    resize: vertical;

    min-height: 100px;

    margin-top: 12px;

}

.notice {

    background: #f8fafc;

    padding: 13px;

    margin: 12px 0;

    border-radius: 9px;

    font-size: 14px;

    line-height: 1.6;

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

.empty {

    text-align: center;

    color: #64748b;

    padding: 25px;

}

.my-reward {

    background: #dcfce7;

    color: #166534;

    border-radius: 10px;

    margin-top: 15px;

    padding: 16px;

    font-weight: 700;

    font-size: 20px;

}

.mission-tabs {
    display: flex;
    gap: 8px;
    margin-bottom: 16px;
}

.mission-tabs a {
    flex: 1;
    padding: 12px 8px;
    text-align: center;
    border-radius: 10px;
    background: #fff;
    border: 1px solid #cbd5e1;
    color: #334155;
    font-size: 14px;
}

.mission-tabs a.selected {
    background: #2563eb;
    color: white;
    border-color: #2563eb;
}

.range-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0,1fr));
    gap: 10px;
}
.range-grid label {
    display: block;
    font-size: 13px;
    color: #475569;
}
.range-grid input {
    display: block;
    width: 100%;
    min-width: 0;
    padding: 10px 8px;
    margin-top: 6px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: white;
    color: #0f172a;
    font: inherit;
}
.range-reset {
    display: block;
    text-align: center;
    margin-top: 12px;
    font-size: 14px;
}
@media (max-width: 340px) {
    .range-grid { grid-template-columns: 1fr; }
}
</style>

</head>

<body>

<div class="container">

    <a href="index.php" class="back">

        ← กลับหน้าหลัก

    </a>

    <div class="card">

        <h2>🎯 ภารกิจประจำสัปดาห์</h2>

        <div class="small">

            สวัสดี, <?= e($employeeName) ?>

        </div>

    </div>


    <!-- เลือกช่วงวันที่รับรู้รางวัล -->
    <div class="card">
        <h3>เลือกช่วงวันที่</h3>
        <form method="get" action="missions.php">
            <?php if ($showHistory): ?>
                <input type="hidden" name="view" value="history">
            <?php endif; ?>
            <div class="range-grid">
                <label>วันที่เริ่มต้น
                    <input type="date" name="start_date" value="<?= e($rangeStart) ?>" required>
                </label>
                <label>วันที่สิ้นสุด
                    <input type="date" name="end_date" value="<?= e($rangeEnd) ?>" required>
                </label>
            </div>
            <button type="submit">แสดงยอดตามช่วงวันที่</button>
            <a class="range-reset" href="<?= $showHistory ? 'missions.php?view=history' : 'missions.php' ?>">กลับไปรอบปัจจุบัน</a>
        </form>
        <?php if ($rangeError !== ""): ?>
            <div class="notice error"><?= e($rangeError) ?></div>
        <?php endif; ?>
    </div>

    <!-- รางวัลรวมตามวันที่อนุมัติ -->

    <?php if ($error === ""): ?>

        <div class="reward-card">

            <div>

                รางวัลภารกิจที่อนุมัติในช่วงที่เลือก

            </div>

            <div class="reward-value">

                ฿<?= money($rewardInRange) ?>

            </div>

            <div style="font-size:13px;">

                <?= e(thaiDate($rangeStart)) ?> – <?= e(thaiDate($rangeEnd)) ?><br>คำนวณตามวันที่แอดมินอนุมัติ

            </div>

        </div>

        <div class="stats">

            <div class="stat">

                <div class="small">

                    กำลังทำภารกิจ

                </div>

                <div class="stat-value">

                    <?= $activeCount ?>

                </div>

            </div>

            <div class="stat">

                <div class="small">

                    รอแอดมินอนุมัติ

                </div>

                <div class="stat-value">

                    <?= $waitingCount ?>

                </div>

            </div>

        </div>

    <?php endif; ?>


    <?php if ($success !== ""): ?>

        <div class="notice success">

            <?= e($success) ?>

        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="notice error">

            <?= e($error) ?>

        </div>

        <a href="missions.php">

            โหลดรายการใหม่

        </a>

    <?php endif; ?>


    <!-- รายการภารกิจ -->

    <nav class="mission-tabs" aria-label="รายการภารกิจ">
        <a href="<?= e($activeUrl) ?>"
           class="<?= !$showHistory ? 'selected' : '' ?>"
           <?= !$showHistory ? 'aria-current="page"' : '' ?>>
            ภารกิจปัจจุบัน (<?= count($activeMissions) ?>)
        </a>
        <a href="<?= e($historyUrl) ?>"
           class="<?= $showHistory ? 'selected' : '' ?>"
           <?= $showHistory ? 'aria-current="page"' : '' ?>>
            📋 ประวัติภารกิจ (<?= count($historyMissions) ?>)
        </a>
    </nav>

    <h3><?= $showHistory ? "ประวัติภารกิจในช่วงที่เลือก" : "รายการภารกิจ" ?></h3>
    <?php if ($showHistory): ?>
        <p class="small">งานที่อนุมัติยึดวันที่อนุมัติ งานอื่นยึดวันสิ้นสุดภารกิจ</p>
    <?php endif; ?>

    <?php if (empty($displayMissions) && $error === ""): ?>

        <div class="card empty">

            <?= $showHistory ? "ไม่มีประวัติภารกิจในช่วงที่เลือก" : "ยังไม่มีภารกิจในขณะนี้" ?>

        </div>

    <?php endif; ?>

    <?php foreach ($displayMissions as $id => $mission): ?>

        <?php

            $status = $mission["status"] ?? "";

            $participants =
                $mission["participants"] ?? [];

            $myParticipation =

                $participants[$employeeId] ?? null;

            $myStatus =

                $myParticipation["status"] ?? "";

            $participantCount =
                count($participants);

            $reward =

                ($mission["reward_satang"] ?? 0)

                / 100;

            $hasReward = isset(

                $mission["shares"][$employeeId]

            );

            $myReward =

                ($mission["shares"][$employeeId] ?? 0)

                / 100;

            $available =

                $status === "open" &&

                $today >= ($mission["start_date"] ?? "") &&

                $today <= ($mission["end_date"] ?? "");

        ?>

        <div class="card">

            <div class="mission-header">

                <h3>

                    <?= e($mission["title"] ?? "") ?>

                </h3>

                <div class="mission-reward">

                    ฿<?= money($reward) ?>

                </div>

            </div>


            <!-- สถานะภารกิจ -->

            <?php if ($status === "approved"): ?>

                <span class="badge badge-green">

                    ตรวจสอบเสร็จแล้ว

                </span>

            <?php elseif ($status === "cancelled"): ?>

                <span class="badge badge-red">

                    ยกเลิกภารกิจ

                </span>

            <?php elseif ($myStatus === "submitted"): ?>

                <span class="badge badge-yellow">

                    ส่งงานแล้ว / รออนุมัติ

                </span>

            <?php elseif ($today < ($mission["start_date"] ?? "")): ?>

                <span class="badge badge-gray">

                    ยังไม่เริ่มภารกิจ

                </span>

            <?php elseif ($today > ($mission["end_date"] ?? "")): ?>

                <span class="badge badge-gray">

                    หมดเขตส่งงาน

                </span>

            <?php elseif ($myStatus === "joined"): ?>

                <span class="badge badge-blue">

                    กำลังทำภารกิจ

                </span>

            <?php else: ?>

                <span class="badge badge-blue">

                    เปิดรับผู้เข้าร่วม

                </span>

            <?php endif; ?>


            <p class="small">

                <?= e(thaiDate($mission["start_date"])) ?>

                -

                <?= e(thaiDate($mission["end_date"])) ?>

            </p>

            <div class="description">

                <?= e($mission["description"] ?? "") ?>

            </div>

            <div class="info-box">

                <span>ผู้เข้าร่วม</span>

                <b><?= $participantCount ?> คน</b>

            </div>

            <div class="info-box">

                <span>เงินรางวัลรวม</span>

                <b><?= money($reward) ?> บาท</b>

            </div>


            <!-- กดเข้าร่วมภารกิจ -->

            <?php if ($available && $myParticipation === null): ?>

                <form method="post">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(
                            $_SESSION["employee_mission_csrf"]
                        ) ?>"
                    >

                    <input
                        type="hidden"
                        name="mission_id"
                        value="<?= e($id) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="join"
                    >

                    <button type="submit">

                        เข้าร่วมภารกิจ

                    </button>

                </form>

            <?php endif; ?>


            <!-- ส่งงาน -->

            <?php if (

                $available &&

                in_array(
                    $myStatus,
                    ["joined", "submitted"],
                    true
                )

            ): ?>

                <form method="post">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(
                            $_SESSION["employee_mission_csrf"]
                        ) ?>"
                    >

                    <input
                        type="hidden"
                        name="mission_id"
                        value="<?= e($id) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="submit"
                    >

                    <textarea
                        name="submission"
                        placeholder="อธิบายสิ่งที่ทำและผลลัพธ์ของภารกิจ"
                        maxlength="1000"
                        required
                    ><?= e(
                        $myParticipation["submission"] ?? ""
                    ) ?></textarea>

                    <button
                        type="submit"
                        class="btn-green"
                    >

                        <?= $myStatus === "submitted"

                            ? "แก้ไขรายละเอียดงานที่ส่ง"

                            : "ส่งภารกิจให้แอดมินตรวจสอบ" ?>

                    </button>

                </form>

            <?php endif; ?>


            <!-- ถอนตัว -->

            <?php if (

                $available &&

                $myStatus === "joined"

            ): ?>

                <form
                    method="post"
                    onsubmit="return confirm('ยืนยันถอนตัวจากภารกิจ?')"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(
                            $_SESSION["employee_mission_csrf"]
                        ) ?>"
                    >

                    <input
                        type="hidden"
                        name="mission_id"
                        value="<?= e($id) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="leave"
                    >

                    <button
                        type="submit"
                        class="btn-gray"
                    >

                        ถอนตัวจากภารกิจ

                    </button>

                </form>

            <?php endif; ?>


            <!-- ผลการอนุมัติ -->

            <?php if ($status === "approved"): ?>

                <?php if (validMissionDate($mission["approved_date"] ?? "")): ?>
                    <p class="small">วันที่อนุมัติ: <?= e(thaiDate($mission["approved_date"])) ?></p>
                <?php endif; ?>

                <?php if ($hasReward): ?>

                    <div class="my-reward">

                        🎉 คุณได้รับรางวัล

                        +฿<?= money($myReward) ?>

                    </div>

                    <p class="small">

                        จำนวนผู้ได้รับรางวัล:

                        <?= count(
                            $mission["shares"] ?? []
                        ) ?> คน

                    </p>

                <?php else: ?>

                    <div class="notice">

                        ภารกิจได้รับการตรวจสอบแล้ว

                        แต่ไม่มีรายการรางวัลสำหรับบัญชีของคุณ

                    </div>

                <?php endif; ?>

            <?php elseif ($status === "cancelled"): ?>

                <div class="notice error">

                    เหตุผลการยกเลิก:

                    <?= e($mission["cancel_reason"] ?? "") ?>

                </div>

            <?php elseif ($myStatus === "submitted"): ?>

                <div class="notice">

                    งานของคุณถูกส่งให้แอดมินตรวจสอบแล้ว

                    ระบบจะแจ้งยอดรางวัลหลังอนุมัติ

                </div>

            <?php endif; ?>

        </div>

    <?php endforeach; ?>

</div>

</body>

</html>
