<?php

session_start();

date_default_timezone_set("Asia/Bangkok");

if (!isset($_SESSION["employee_id"])) {

    header("Location: login.php");

    exit;

}

$fullname = $_SESSION["fullname"] ?? "พนักงาน";

$employeeId = $_SESSION["employee_id"];

$role = $_SESSION["role"] ?? "user";

?>

<!DOCTYPE html>

<html lang="th">

<head>

<meta charset="utf-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>ระบบพนักงาน</title>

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

    max-width: 480px;

    margin: auto;

}

.card {

    background: white;

    padding: 22px;

    margin-bottom: 16px;

    border-radius: 18px;

    box-shadow: 0 3px 12px rgba(0,0,0,.05);

}

.profile {

    display: flex;

    align-items: center;

    gap: 14px;

}

.avatar {

    width: 52px;

    height: 52px;

    background: #dbeafe;

    border-radius: 50%;

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 24px;

}

h2 {

    margin: 0 0 5px;

    font-size: 21px;

}

.small {

    font-size: 13px;

    color: #64748b;

    margin: 4px 0;

}

.clock-card {

    text-align: center;

}

#date {

    color: #64748b;

    font-size: 14px;

}

#clock {

    font-size: 46px;

    font-weight: 700;

    margin: 10px 0;

    font-variant-numeric: tabular-nums;

}

#attendanceLabel {

    font-size: 14px;

    font-weight: 600;

    padding: 7px 15px;

    border-radius: 20px;

    display: inline-block;

    background: #f1f5f9;

    color: #64748b;

}

.btn {

    display: block;

    width: 100%;

    padding: 15px;

    margin-top: 12px;

    border: none;

    border-radius: 11px;

    color: white;

    cursor: pointer;

    text-decoration: none;

    text-align: center;

    font-size: 15px;

    font-weight: 600;

}

.btn:active {

    transform: scale(.98);

}

.btn:disabled {

    cursor: not-allowed;

    opacity: .7;

    transform: none;

}

.blue {

    background: #2563eb;

}

.green {

    background: #16a34a;

}

.red {

    background: #dc2626;

}

.gray {

    background: #64748b;

}

.checkin-btn {

    padding: 19px;

    font-size: 18px;

}

#status {

    margin-top: 15px;

    padding: 15px;

    background: #f8fafc;

    border-radius: 10px;

    border: 1px solid #e2e8f0;

    white-space: pre-line;

    text-align: center;

    font-size: 14px;

    line-height: 1.7;

}

.menu-title {

    font-size: 16px;

    font-weight: 600;

    margin-bottom: 12px;

}

.menu-item {

    display: flex;

    align-items: center;

    gap: 12px;

    padding: 16px 5px;

    color: #334155;

    text-decoration: none;

    border-bottom: 1px solid #f1f5f9;

}

.menu-item:last-child {

    border-bottom: none;

}

.menu-item:hover {

    color: #2563eb;

}

.menu-icon {

    font-size: 22px;

}

.arrow {

    margin-left: auto;

    color: #94a3b8;

}

.logout {

    background: #fee2e2;

    color: #dc2626;

}

.footer {

    text-align: center;

    font-size: 12px;

    color: #94a3b8;

    margin-top: 20px;

}

[hidden] {

    display: none !important;

}

</style>

</head>

<body>

<div class="container">

    <!-- ข้อมูลพนักงาน -->

    <div class="card profile">

        <div class="avatar">

            👤

        </div>

        <div>

            <h2>

                สวัสดี,
                <?= htmlspecialchars(
                    $fullname,
                    ENT_QUOTES,
                    "UTF-8"
                ) ?>

            </h2>

            <p class="small">

                รหัสพนักงาน:

                <?= htmlspecialchars(
                    $employeeId,
                    ENT_QUOTES,
                    "UTF-8"
                ) ?>

            </p>

        </div>

    </div>


    <!-- ระบบลงเวลา -->

    <div class="card clock-card">

        <div id="date">

            กำลังโหลดวันที่...

        </div>

        <div id="clock">

            --:--:--

        </div>

        <div id="attendanceLabel">

            กำลังตรวจสอบสถานะ

        </div>

        <p class="small" id="workTimeText">

            เวลาเริ่มงาน 08:00 น.

        </p>

        <button
            id="checkinBtn"
            class="btn gray checkin-btn"
            disabled
        >

            กำลังตรวจสอบ...

        </button>

        <div id="status">

            กำลังตรวจสอบข้อมูลการลงเวลา

        </div>

        <button
            id="retryBtn"
            class="btn blue"
            hidden
        >

            ลองเชื่อมต่อใหม่

        </button>

    </div>


    <!-- เมนูพนักงาน -->

    <div class="card">

        <div class="menu-title">

            ข้อมูลของฉัน

        </div>

        <a href="report.php" class="menu-item">

            <span class="menu-icon">📋</span>

            <div>

                ประวัติการทำงาน

                <div class="small">

                    ตรวจสอบเวลาเข้าและวันทำงาน

                </div>

            </div>

            <span class="arrow">›</span>

        </a>

        <a href="report.php" class="menu-item">

            <span class="menu-icon">💰</span>

            <div>

                รายได้ของฉัน

                <div class="small">

                    ดูค่าจ้างและค่าคอมมิชชัน

                </div>

            </div>

            <span class="arrow">›</span>

        </a>

    </div>

    <!-- เมนูภารกิจประจำสัปดาห์ -->

<div class="card">

    <div class="menu-title">

        ภารกิจและรางวัล

    </div>

    <a href="missions.php" class="menu-item">

        <span class="menu-icon">🎯</span>

        <div>

            ภารกิจประจำสัปดาห์

            <div class="small">

                เข้าร่วมภารกิจและรับเงินรางวัล

            </div>

        </div>

        <span class="arrow">›</span>

    </a>

</div>
    <!-- เมนูแอดมิน -->

    <?php if ($role === "admin"): ?>

        <div class="card">

            <div class="menu-title">

                สำหรับผู้ดูแลระบบ

            </div>

            <a href="admin.php" class="menu-item">

                <span class="menu-icon">⚙️</span>

                จัดการระบบ

                <span class="arrow">›</span>

            </a>

            <a href="admin_report.php" class="menu-item">

                <span class="menu-icon">📊</span>

                รายงานพนักงาน

                <span class="arrow">›</span>

            </a>

        </div>

    <?php endif; ?>


    <a href="logout.php" class="btn logout">

        ออกจากระบบ

    </a>

    <div class="footer">

        Employee Management System

    </div>

</div>


<script>

// ========================================
// ตัวแปรระบบ
// ========================================

const button =
    document.getElementById("checkinBtn");

const statusBox =
    document.getElementById("status");

const label =
    document.getElementById("attendanceLabel");

const retryBtn =
    document.getElementById("retryBtn");

let serverBaseTime = 0;

let performanceBase = 0;

let clockReady = false;

let attendanceReady = false;

let checkedIn = false;

let loading = false;

let refreshing = false;

let checkedDate = "";

let csrfToken = "";

let workStartTime = "08:00:00";


// ========================================
// ติดต่อระบบ PHP
// ========================================

async function requestAPI(options = {}) {

    const response = await fetch(

        "save_checkin.php",

        {

            cache: "no-store",

            credentials: "same-origin",

            ...options

        }

    );

    const data = await response.json();

    if (response.status === 401) {

        window.location.href = "login.php";

        throw new Error("กรุณาเข้าสู่ระบบใหม่");

    }

    return {

        response,

        data

    };

}


// ========================================
// เวลาจากเซิร์ฟเวอร์
// ========================================

function getServerNow() {

    return new Date(

        serverBaseTime +

        (performance.now() - performanceBase)

    );

}

function getBangkokTime(date) {

    return new Intl.DateTimeFormat(

        "en-GB",

        {

            timeZone: "Asia/Bangkok",

            hour: "2-digit",

            minute: "2-digit",

            second: "2-digit",

            hourCycle: "h23"

        }

    ).format(date);

}

function getBangkokDate(date) {

    const parts = new Intl.DateTimeFormat(

        "en-CA",

        {

            timeZone: "Asia/Bangkok",

            year: "numeric",

            month: "2-digit",

            day: "2-digit"

        }

    ).formatToParts(date);

    const year =
        parts.find(p => p.type === "year").value;

    const month =
        parts.find(p => p.type === "month").value;

    const day =
        parts.find(p => p.type === "day").value;

    return `${year}-${month}-${day}`;

}


// ========================================
// เปลี่ยนสถานะบนหน้าจอ
// ========================================

function setLabel(text, background, color) {

    label.textContent = text;

    label.style.background = background;

    label.style.color = color;

}

function updateButton() {

    if (loading) {

        button.disabled = true;

        button.className =
            "btn gray checkin-btn";

        button.textContent =
            "กำลังบันทึกข้อมูล...";

        return;

    }

    if (!clockReady || !attendanceReady) {

        button.disabled = true;

        button.className =
            "btn gray checkin-btn";

        button.textContent =
            "กำลังตรวจสอบ...";

        return;

    }

    if (checkedIn) {

        button.disabled = true;

        button.className =
            "btn gray checkin-btn";

        button.textContent =
            "✓ ลงเวลาเรียบร้อยแล้ว";

        setLabel(

            "ลงเวลาแล้ว",

            "#dcfce7",

            "#15803d"

        );

        return;

    }

    const time = getBangkokTime(getServerNow());

    button.disabled = false;

    if (time > workStartTime) {

        button.className =
            "btn red checkin-btn";

        button.textContent =
            "⚠️ เช็คอิน (มาสาย)";

        setLabel(

            "เลยเวลาเข้างาน",

            "#fee2e2",

            "#dc2626"

        );

    } else {

        button.className =
            "btn green checkin-btn";

        button.textContent =
            "📍 เช็คอินเข้างาน";

        setLabel(

            "อยู่ในเวลาเข้างาน",

            "#dcfce7",

            "#15803d"

        );

    }

}


// ========================================
// อัปเดตนาฬิกา
// ========================================

function updateClock() {

    if (!clockReady) return;

    const now = getServerNow();

    document.getElementById("clock")
        .textContent = getBangkokTime(now);

    document.getElementById("date")
        .textContent = now.toLocaleDateString(

            "th-TH",

            {

                timeZone: "Asia/Bangkok",

                weekday: "long",

                year: "numeric",

                month: "long",

                day: "numeric"

            }

        );

    const today = getBangkokDate(now);

    // เปลี่ยนวันใหม่อัตโนมัติ

    if (

        attendanceReady &&

        checkedDate !== today &&

        !refreshing &&

        !loading

    ) {

        attendanceReady = false;

        refreshStatus();

    }

    updateButton();

}


// ========================================
// แสดงรายละเอียดการลงเวลา
// ========================================

function showCheckin(checkin) {

    if (!checkin) return;

    checkedIn = true;

    checkedDate = checkin.date;

    const checkinStatus = checkin.is_late

        ? "⚠️ มาสาย"

        : "✅ ตรงเวลา / มาเร็ว";

    let distanceText = "";

    if (

        checkin.distance !== null &&

        checkin.distance !== undefined

    ) {

        distanceText =

            "\nระยะห่าง: " +

            Number(checkin.distance).toFixed(1) +

            " เมตร";

    }

    statusBox.textContent =

        "✅ วันนี้ลงเวลาเรียบร้อยแล้ว\n" +

        "เวลา: " + checkin.time +

        distanceText +

        "\nสถานะ: " + checkinStatus;

}


// ========================================
// ตรวจสอบสถานะจาก PHP
// ========================================

async function refreshStatus() {

    if (refreshing || loading) {

        return;

    }

    refreshing = true;

    retryBtn.hidden = true;

    try {

        const { response, data } =
            await requestAPI();

        if (!response.ok || !data.success) {

            throw new Error(

                data.message ||

                "ไม่สามารถโหลดข้อมูลได้"

            );

        }

        if (!Number.isFinite(data.server_timestamp)) {

            throw new Error(

                "ข้อมูลเวลาจากเซิร์ฟเวอร์ไม่ถูกต้อง"

            );

        }

        serverBaseTime =
            data.server_timestamp;

        performanceBase =
            performance.now();

        clockReady = true;

        attendanceReady = true;

        checkedDate = data.date;

        csrfToken = data.csrf_token;

        workStartTime =

            data.work_start_time ||

            "08:00:00";

        document.getElementById("workTimeText")
            .textContent =

                "เวลาเริ่มงาน " +

                workStartTime.slice(0, 5) +

                " น.";

        checkedIn = Boolean(data.checked_in);

        if (checkedIn && data.checkin) {

            showCheckin(data.checkin);

        } else {

            statusBox.textContent =

                "ยังไม่ได้ลงเวลาเข้างานวันนี้";

        }

    } catch (error) {

        attendanceReady = false;

        statusBox.textContent =

            "❌ " +

            (error.message || "เชื่อมต่อระบบไม่ได้");

        setLabel(

            "ไม่สามารถเชื่อมต่อ",

            "#fee2e2",

            "#dc2626"

        );

        retryBtn.hidden = false;

    } finally {

        refreshing = false;

        updateClock();

        updateButton();

    }

}


// ========================================
// ลงเวลาเข้างาน
// ========================================

async function checkIn() {

    if (

        loading ||

        checkedIn ||

        !attendanceReady

    ) {

        return;

    }

    if (!navigator.geolocation) {

        statusBox.textContent =

            "❌ อุปกรณ์ไม่รองรับ GPS";

        return;

    }

    loading = true;

    updateButton();

    statusBox.textContent =

        "📍 กำลังตรวจสอบตำแหน่ง...";

    try {

        const position = await new Promise(

            (resolve, reject) => {

                navigator.geolocation.getCurrentPosition(

                    resolve,

                    reject,

                    {

                        enableHighAccuracy: true,

                        timeout: 15000,

                        maximumAge: 0

                    }

                );

            }

        );

        const {

            latitude,

            longitude,

            accuracy

        } = position.coords;

        statusBox.textContent =

            "💾 กำลังส่งข้อมูลไปยังเซิร์ฟเวอร์...";

        // ส่งเฉพาะ GPS
        // PHP จะตรวจสอบพนักงานและเวลาเอง

        const { response, data } =

            await requestAPI({

                method: "POST",

                headers: {

                    "Content-Type": "application/json"

                },

                body: JSON.stringify({

                    latitude,

                    longitude,

                    accuracy,

                    csrf_token: csrfToken

                })

            });

        // ลงเวลาแล้ว

        if (

            data.code === "ALREADY" &&

            data.checkin

        ) {

            showCheckin(data.checkin);

            return;

        }

        // บันทึกไม่สำเร็จ

        if (!response.ok || !data.success) {

            let message =

                data.message ||

                "ไม่สามารถลงเวลาได้";

            if (data.code === "OUT_OF_RANGE") {

                message +=

                    "\nระยะห่าง: " +

                    Number(data.distance).toFixed(1) +

                    " เมตร";

            }

            if (data.code === "LOW_ACCURACY") {

                message +=

                    "\nความแม่นยำ GPS: " +

                    Number(data.accuracy).toFixed(1) +

                    " เมตร";

            }

            statusBox.textContent =

                "❌ " + message;

            if (response.status === 403) {

                attendanceReady = false;

                retryBtn.hidden = false;

            }

            return;

        }

        // บันทึกสำเร็จ

        showCheckin(data.checkin);

    } catch (error) {

        if (error.code === 1) {

            statusBox.textContent =

                "❌ กรุณาอนุญาตให้เว็บไซต์เข้าถึงตำแหน่ง";

        } else if (

            error.code === 2 ||

            error.code === 3

        ) {

            statusBox.textContent =

                "❌ ไม่สามารถระบุตำแหน่ง GPS ได้";

        } else {

            statusBox.textContent =

                "❌ ไม่สามารถเชื่อมต่อระบบได้\n" +

                "กรุณาตรวจสอบสถานะก่อนลองอีกครั้ง";

            attendanceReady = false;

            retryBtn.hidden = false;

        }

    } finally {

        loading = false;

        updateButton();

    }

}


// ========================================
// เริ่มต้นระบบ
// ========================================

button.addEventListener(

    "click",

    checkIn

);

retryBtn.addEventListener(

    "click",

    refreshStatus

);

// รีเฟรชสถานะเมื่อกลับมาเปิดหน้าเว็บ

document.addEventListener(

    "visibilitychange",

    () => {

        if (!document.hidden) {

            refreshStatus();

        }

    }

);

// อัปเดตนาฬิกาทุกวินาที

setInterval(updateClock, 1000);

// ซิงค์ข้อมูลกับเซิร์ฟเวอร์ทุก 2 นาที

setInterval(() => {

    if (!document.hidden) {

        refreshStatus();

    }

}, 120000);

// โหลดข้อมูลครั้งแรก

refreshStatus();

</script>

</body>

</html>
