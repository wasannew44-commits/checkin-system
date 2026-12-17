<?php
session_start();

date_default_timezone_set("Asia/Bangkok");

if (!isset($_SESSION["employee_id"])) {
    header("Location: login.php");
    exit;
}

// ส่งเวลาเซิร์ฟเวอร์ให้ JavaScript
if (isset($_GET["clock"])) {
    header("Content-Type: application/json");
    header("Cache-Control: no-store");

    echo json_encode([
        "timestamp" => (int) round(microtime(true) * 1000)
    ]);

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
<meta name="viewport" content="width=device-width, initial-scale=1">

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
    color: #2563eb;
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
    transition: .2s;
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

</style>

</head>

<body>

<div class="container">

    <!-- ข้อมูลพนักงาน -->

    <div class="card profile">

        <div class="avatar">👤</div>

        <div>

            <h2>
                สวัสดี,
                <?= htmlspecialchars($fullname, ENT_QUOTES, "UTF-8") ?>
            </h2>

            <p class="small">
                รหัสพนักงาน:
                <?= htmlspecialchars($employeeId, ENT_QUOTES, "UTF-8") ?>
            </p>

        </div>

    </div>


    <!-- ระบบลงเวลา -->

    <div class="card clock-card">

        <div id="date">กำลังโหลดวันที่...</div>

        <div id="clock">--:--:--</div>

        <div id="attendanceLabel">
            กำลังตรวจสอบสถานะ
        </div>

        <p class="small">
            เวลาเริ่มงาน 08:00 น.
        </p>

        <button
            id="checkinBtn"
            class="btn gray checkin-btn"
            onclick="checkIn()"
            disabled
        >
            กำลังตรวจสอบ...
        </button>

        <div id="status">
            กำลังตรวจสอบข้อมูลการลงเวลา
        </div>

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

const employeeId = <?= json_encode(
    $employeeId,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
) ?>;

const employeeName = <?= json_encode(
    $fullname,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
) ?>;

const employeeRole = <?= json_encode(
    $role,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
) ?>;

</script>


<script type="module">

import {
    initializeApp
} from "https://www.gstatic.com/firebasejs/10.12.2/firebase-app.js";

import {
    getDatabase,
    ref,
    push,
    get,
    serverTimestamp
} from "https://www.gstatic.com/firebasejs/10.12.2/firebase-database.js";


// ========================================
// Firebase Configuration
// ========================================

const firebaseConfig = {
    apiKey: "AIzaSyBr6DpIWx4lws1fHvTSoePy5fcthnybZD8",
    authDomain: "checkin-system-5b6a4.firebaseapp.com",
    databaseURL: "https://checkin-system-5b6a4-default-rtdb.asia-southeast1.firebasedatabase.app",
    projectId: "checkin-system-5b6a4",
    storageBucket: "checkin-system-5b6a4.firebasestorage.app",
    messagingSenderId: "45265472142",
    appId: "1:45265472142:web:bc0e732b3968efa42dd7df"
};

const app = initializeApp(firebaseConfig);
const db = getDatabase(app);


// ========================================
// ตั้งค่าระบบลงเวลา
// ========================================

const officeLat = 16.32803442485856;
const officeLng = 103.30575654156942;

const allowedRadius = 100;
const maxAccuracy = 100;

const workStartTime = "08:00:00";

let serverBaseTime = 0;
let performanceBase = 0;

let clockReady = false;
let attendanceReady = false;
let checkedIn = false;
let loading = false;
let checkedDate = "";

const button = document.getElementById("checkinBtn");
const status = document.getElementById("status");
const label = document.getElementById("attendanceLabel");


// ========================================
// ดึงเวลาเซิร์ฟเวอร์
// ========================================

async function syncServerTime() {

    const response = await fetch("index.php?clock=1", {
        cache: "no-store",
        credentials: "same-origin"
    });

    if (!response.ok) {
        throw new Error("ไม่สามารถดึงเวลาเซิร์ฟเวอร์ได้");
    }

    const data = await response.json();

    if (!Number.isFinite(data.timestamp)) {
        throw new Error("เวลาเซิร์ฟเวอร์ไม่ถูกต้อง");
    }

    serverBaseTime = data.timestamp;
    performanceBase = performance.now();

    clockReady = true;

}

function getServerNow() {

    return new Date(
        serverBaseTime +
        (performance.now() - performanceBase)
    );

}

function getBangkokTime(date) {

    return new Intl.DateTimeFormat("en-GB", {
        timeZone: "Asia/Bangkok",
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
        hourCycle: "h23"
    }).format(date);

}

function getBangkokDate(date) {

    const parts = new Intl.DateTimeFormat("en-CA", {
        timeZone: "Asia/Bangkok",
        year: "numeric",
        month: "2-digit",
        day: "2-digit"
    }).formatToParts(date);

    const year = parts.find(p => p.type === "year").value;
    const month = parts.find(p => p.type === "month").value;
    const day = parts.find(p => p.type === "day").value;

    return `${year}-${month}-${day}`;

}


// ========================================
// อัปเดตนาฬิกาและปุ่ม
// ========================================

function updateClock() {

    if (!clockReady) return;

    const now = getServerNow();

    document.getElementById("clock").innerText =
        getBangkokTime(now);

    document.getElementById("date").innerText =
        now.toLocaleDateString("th-TH", {
            timeZone: "Asia/Bangkok",
            weekday: "long",
            year: "numeric",
            month: "long",
            day: "numeric"
        });

    const today = getBangkokDate(now);

    if (attendanceReady && checkedDate !== today && !loading) {

        attendanceReady = false;
        checkedIn = false;

        checkToday();

    }

    updateButton();

}

function updateButton() {

    if (loading || !clockReady || !attendanceReady) {

        button.disabled = true;
        button.className = "btn gray checkin-btn";
        button.innerText = "กำลังตรวจสอบ...";

        return;

    }

    if (checkedIn) {

        button.disabled = true;
        button.className = "btn gray checkin-btn";
        button.innerText = "✓ ลงเวลาเรียบร้อยแล้ว";

        label.innerText = "ลงเวลาแล้ว";
        label.style.background = "#dcfce7";
        label.style.color = "#15803d";

        return;

    }

    const time = getBangkokTime(getServerNow());

    button.disabled = false;

    if (time > workStartTime) {

        button.className = "btn red checkin-btn";
        button.innerText = "⚠️ เช็คอิน (มาสาย)";

        label.innerText = "เลยเวลาเข้างาน";
        label.style.background = "#fee2e2";
        label.style.color = "#dc2626";

    } else {

        button.className = "btn green checkin-btn";
        button.innerText = "📍 เช็คอินเข้างาน";

        label.innerText = "อยู่ในเวลาเข้างาน";
        label.style.background = "#dcfce7";
        label.style.color = "#15803d";

    }

}


// ========================================
// ตรวจสอบประวัติการลงเวลาวันนี้
// ========================================

async function findTodayCheckin() {

    const today = getBangkokDate(getServerNow());

    const snapshot = await get(ref(db, "checkins"));
    const data = snapshot.val();

    if (!data) return null;

    return Object.values(data).find(c => {

        if (!c || !c.timestamp) return false;

        const date = new Date(c.timestamp);

        if (Number.isNaN(date.getTime())) return false;

        const rowDate = getBangkokDate(date);

        const sameEmployee = c.employee_id
            ? String(c.employee_id) === String(employeeId)
            : c.employee === employeeName;

        return sameEmployee && rowDate === today;

    }) || null;

}

async function checkToday() {

    try {

        const previous = await findTodayCheckin();

        checkedDate = getBangkokDate(getServerNow());
        checkedIn = Boolean(previous);
        attendanceReady = true;

        if (previous) {

            const time = previous.time ||
                getBangkokTime(new Date(previous.timestamp));

            status.innerText =
                "✅ วันนี้คุณลงเวลาแล้ว\n" +
                "เวลา: " + time + "\n" +
                "สถานะ: " +
                (time > workStartTime ? "มาสาย" : "ตรงเวลา / มาเร็ว");

        } else {

            status.innerText = "ยังไม่ได้ลงเวลาเข้างานวันนี้";

        }

    } catch (error) {

        attendanceReady = false;

        status.innerText =
            "❌ ไม่สามารถตรวจสอบประวัติได้ กรุณารีเฟรชหน้า";

        console.error(error);

    }

    updateButton();

}


// ========================================
// ระบบเช็คอิน
// ========================================

async function checkIn() {

    if (loading || checkedIn || !attendanceReady) return;

    if (!navigator.geolocation) {

        status.innerText = "❌ อุปกรณ์ไม่รองรับ GPS";
        return;

    }

    loading = true;
    updateButton();

    status.innerText = "📍 กำลังตรวจสอบตำแหน่ง...";

    try {

        const pos = await new Promise((resolve, reject) => {

            navigator.geolocation.getCurrentPosition(
                resolve,
                reject,
                {
                    enableHighAccuracy: true,
                    timeout: 15000,
                    maximumAge: 0
                }
            );

        });

        const {
            latitude,
            longitude,
            accuracy
        } = pos.coords;

        if (accuracy > maxAccuracy) {

            status.innerText =
                `⚠️ GPS ยังไม่แม่นยำ (${accuracy.toFixed(1)} เมตร)`;

            return;

        }

        const distance = getDistance(
            latitude,
            longitude,
            officeLat,
            officeLng
        );

        if (distance > allowedRadius) {

            status.innerText =
                `❌ อยู่นอกพื้นที่ลงเวลา\nระยะห่าง ${distance.toFixed(1)} เมตร`;

            return;

        }

        status.innerText = "🔎 กำลังตรวจสอบข้อมูล...";

        await syncServerTime();

        const previous = await findTodayCheckin();

        if (previous) {

            checkedIn = true;
            checkedDate = getBangkokDate(getServerNow());

            status.innerText =
                "✅ วันนี้คุณลงเวลาแล้ว\nเวลา: " +
                (previous.time || getBangkokTime(
                    new Date(previous.timestamp)
                ));

            return;

        }

        // ดึงเวลาล่าสุดก่อนบันทึก
        await syncServerTime();

        const now = getServerNow();
        const time = getBangkokTime(now);
        const today = getBangkokDate(now);

        const isLate = time > workStartTime;

        status.innerText = "💾 กำลังบันทึกข้อมูล...";

        await push(ref(db, "checkins"), {

            employee_id: employeeId,
            employee: employeeName,
            role: employeeRole,

            time: time,
            timestamp: serverTimestamp(),

            lat: latitude,
            lng: longitude,

            distance: Number(distance.toFixed(2)),

            date: today,
            is_late: isLate

        });

        checkedIn = true;
        checkedDate = today;

        status.innerText =
            "✅ ลงเวลาสำเร็จ\n" +
            "เวลา: " + time + "\n" +
            "ระยะห่าง: " + distance.toFixed(1) + " เมตร\n\n" +
            (isLate
                ? "⚠️ วันนี้คุณมาสาย"
                : "👏 ลงเวลาเรียบร้อย ทำดีมาก");

    } catch (error) {

        console.error(error);

        if (error.code === 1) {

            status.innerText =
                "❌ กรุณาอนุญาตให้เว็บไซต์เข้าถึงตำแหน่ง";

        } else if (error.code === 2 || error.code === 3) {

            status.innerText =
                "❌ ไม่สามารถระบุตำแหน่งได้ กรุณาลองใหม่";

        } else {

            status.innerText =
                "❌ ไม่สามารถบันทึกข้อมูลได้ กรุณาตรวจสอบประวัติก่อนลองใหม่";

        }

    } finally {

        loading = false;
        updateButton();

    }

}

window.checkIn = checkIn;


// ========================================
// คำนวณระยะห่าง GPS
// ========================================

function getDistance(lat1, lon1, lat2, lon2) {

    const R = 6371000;

    const dLat = (lat2 - lat1) * Math.PI / 180;
    const dLon = (lon2 - lon1) * Math.PI / 180;

    const a =
        Math.sin(dLat / 2) ** 2 +
        Math.cos(lat1 * Math.PI / 180) *
        Math.cos(lat2 * Math.PI / 180) *
        Math.sin(dLon / 2) ** 2;

    return R * (
        2 * Math.atan2(
            Math.sqrt(a),
            Math.sqrt(1 - a)
        )
    );

}


// ========================================
// เริ่มต้นระบบ
// ========================================

async function init() {

    try {

        await syncServerTime();

        updateClock();

        await checkToday();

        setInterval(updateClock, 1000);

        // ซิงค์เวลาใหม่ทุก 60 วินาที
        setInterval(async () => {

            try {

                await syncServerTime();

            } catch (error) {

                console.error(error);

            }

        }, 60000);

    } catch (error) {

        status.innerText =
            "❌ ไม่สามารถเชื่อมต่อระบบได้ กรุณารีเฟรชหน้า";

        console.error(error);

    }

}

init();

</script>

</body>
</html>
