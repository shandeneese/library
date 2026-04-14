
<?php
session_start();
include "send_mail.php";
include "db.php";

/* ===== LOGIN SECURITY ===== */
if(!isset($_SESSION['user_id'])){
    header("Location: signin.php");
    exit();
}

/* ===== ONLINE STATUS UPDATE ===== */
$userId = $_SESSION['user_id'];
$stmt = $conn->prepare("UPDATE users SET status='Active', last_seen=NOW() WHERE id=?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$stmt->close();

/* ===== AUTO OFFLINE USERS ===== */
$conn->query("
UPDATE users 
SET status='Offline'
WHERE last_seen IS NOT NULL 
AND last_seen < NOW() - INTERVAL 2 MINUTE
");

/* ===== AUTO OVERDUE ===== */
$conn->query("
UPDATE borrowings
SET status='Overdue'
WHERE due_date < CURDATE()
AND status='Borrowed'
");

/* ===== AUTO OVERDUE EMAIL NOTIFICATION ===== */
if(function_exists('sendOverdueEmail')){
    $q = $conn->query("
    SELECT id, member_name, member_email, book_title, due_date
    FROM borrowings
    WHERE status='Overdue'
    AND overdue_notified = 0
    ");

    while($row = $q->fetch_assoc()){
        $dueDate = new DateTime($row['due_date']);
        $today = new DateTime(date("Y-m-d"));
        $daysOverdue = $today->diff($dueDate)->days;
        $penalty = $daysOverdue * 10;

        $send = sendOverdueEmail(
            $row['member_email'],
            $row['member_name'],
            $row['book_title'],
            $row['due_date'],
            $daysOverdue,
            $penalty
        );

        if($send['ok']){
            $update = $conn->prepare("UPDATE borrowings SET overdue_notified=1 WHERE id=?");
            $update->bind_param("i", $row['id']);
            $update->execute();
        }
    }
}

/* ===== DASHBOARD COUNTS ===== */
$totalBooks = $conn->query("SELECT COUNT(*) total FROM books")->fetch_assoc()['total'];
$totalBorrow = $conn->query("SELECT COUNT(*) total FROM borrowings")->fetch_assoc()['total'];
$rfidUsers = $conn->query("SELECT COUNT(DISTINCT student_id) total FROM rfid")->fetch_assoc()['total'];
$activeUsers = $conn->query("SELECT COUNT(*) total FROM users WHERE status='Active'")->fetch_assoc()['total'];
$overdueBooks = $conn->query("SELECT COUNT(*) total FROM borrowings WHERE status='Overdue'")->fetch_assoc()['total'];

/* ===== OVERDUE LIST ===== */
$overdueList = $conn->query("
SELECT id, member_name, book_title, borrow_date, due_date
FROM borrowings
WHERE status='Overdue'
ORDER BY due_date ASC
");

/* ===== BORROW WEEK CHART ===== */
$borrowWeekLabels = ["Monday","Tuesday","Wednesday","Thursday","Friday","Saturday"];
$borrowWeekData = [0,0,0,0,0,0];
$q = $conn->query("
SELECT DAYOFWEEK(borrow_date) day, COUNT(*) total
FROM borrowings
WHERE YEARWEEK(borrow_date,1)=YEARWEEK(CURDATE(),1)
GROUP BY DAYOFWEEK(borrow_date)
");
while($r=$q->fetch_assoc()){
    $index = $r['day'] - 2;
    if($index >=0 && $index <6){
        $borrowWeekData[$index]=$r['total'];
    }
}

/* ===== BORROW MONTH CHART ===== */
$borrowMonthLabels = ["January","February","March","April","May","June","July","August","September","October","November","December"];
$borrowMonthData = array_fill(0,12,0);
$q = $conn->query("
SELECT MONTH(borrow_date) month, COUNT(*) total
FROM borrowings
WHERE YEAR(borrow_date)=YEAR(CURDATE())
GROUP BY MONTH(borrow_date)
");
while($r=$q->fetch_assoc()){
    $borrowMonthData[$r['month']-1] = $r['total'];
}

/* ===== RFID WEEK CHART ===== */
$rfidWeekLabels=["Monday","Tuesday","Wednesday","Thursday","Friday","Saturday"];
$rfidWeekData=[0,0,0,0,0,0];
$q=$conn->query("
SELECT DAYOFWEEK(scan_date) day, COUNT(DISTINCT student_id) total
FROM rfid
WHERE YEARWEEK(scan_date,1)=YEARWEEK(CURDATE(),1)
GROUP BY DAYOFWEEK(scan_date)
");
while($r=$q->fetch_assoc()){
    $index=$r['day']-2;
    if($index>=0 && $index<6){
        $rfidWeekData[$index]=$r['total'];
    }
}

/* ===== RFID MONTH CHART ===== */
$rfidMonthLabels=["January","February","March","April","May","June","July","August","September","October","November","December"];
$rfidMonthData=array_fill(0,12,0);
$q=$conn->query("
SELECT MONTH(scan_date) month, COUNT(DISTINCT student_id) total
FROM rfid
WHERE YEAR(scan_date)=YEAR(CURDATE())
GROUP BY MONTH(scan_date)
");
while($r=$q->fetch_assoc()){
    $rfidMonthData[$r['month']-1]=$r['total'];
}
?>

<!DOCTYPE html>
<html>
<head>
<title>RFID Dashboard</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>

* { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
body { display: flex; background: #f2f2f2; }

.sidebar {
    width: 240px;
    height: 120vh;
    background: #e6e6e6;
    padding: 25px;
    display: flex;
    flex-direction: column;
    justify-content: flex-start;
}

.sidebar .logo {
    text-align: center;
    margin-bottom: 25px;
    font-weight: 600;
    font-size: 22px; 
}


.sidebar ul {
    list-style: none;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 20px; 
}

.sidebar ul li {
    margin: 0; 
}

.sidebar ul li a {
    display: flex;
    align-items: center;
    padding: 14px 16px; /* slightly bigger padding */
    text-decoration: none;
    color: #333;
    border-radius: 10px;
    font-size: 16px; /* larger font */
    font-weight: 500;
    transition: background 0.3s, color 0.3s;
    gap: 10px; /* space between icon and text */
}

.sidebar ul li a:hover {
    background: #d9d9d9;
    color: #1f6fd1;
}

.sidebar ul li.active a {
    background: #d0d0d0;
    color: #1f6fd1;
    font-weight: 600;
}

/* ===== Main Content ===== */
.main { flex: 1; }
.topbar { background: linear-gradient(to right, #3da1ff, #1f6fd1); padding: 30px 30px; display: flex; align-items: center; color: #fff; font-size: 24px; font-weight: 600; }
.btn { border: none; padding: 6px 14px; border-radius: 20px; cursor: pointer; font-size: 13px; margin-left: 5px; }

/* ===== Cards ===== */
.cards { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 30px; }
.card { background: white; padding: 20px; border-radius: 15px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 4px 10px rgba(0,0,0,0.08); transition: 0.2s; cursor: pointer; }
.card:hover { transform: translateY(-3px); }
.card h2 { font-size: 28px; font-weight: 600; }

/* ===== Charts ===== */
.charts-container { display: flex; gap: 30px; margin-top: 30px; }
.chart-box { flex: 1; background: white; padding: 20px; border-radius: 15px; box-shadow: 0 4px 10px rgba(0,0,0,0.05); }
.chart-header { margin-bottom: 15px; display: flex; align-items: center; }
.chart-header h3 { flex: 1; }

/* ===== Modals ===== */
.modal { display: none; position: fixed; z-index: 999; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.4); justify-content: center; align-items: center; }
.modal-content { background: white; width: 90%; max-width: 800px; max-height: 80vh; overflow-y: auto; padding: 25px; border-radius: 15px; box-shadow: 0 8px 25px rgba(0,0,0,0.2); }
.modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
.close-btn { cursor: pointer; font-size: 18px; color: #c70000; }

/* ===== Tables ===== */
table { width: 100%; border-collapse: collapse; margin-top: 10px; }
th, td { padding: 10px; text-align: left; border-bottom: 1px solid #eee; }
th { background: #f5f5f5; }

/* ===== Badges ===== */
.badge { padding: 5px 12px; border-radius: 15px; font-size: 12px; }
.green { background: #c6f7d0; color: #0a7f2e; }
.orange { background: #ffe7c2; color: #d97706; }
.red { background: #ffd6d6; color: #c70000; }


</style>
</head>
<body>

<div class="sidebar">
<center>
<img src="img/logo.png" width="90">
<h3>Library System</h3>
</center>
<ul>
<li class="active"><a href="dashboard.php">📊 Dashboard</a></li>
<li><a href="rfid.php">📶 RFID Scan</a></li>
<li><a href="books.php">📚 Books</a></li>
<li><a href="borrowings.php">🔁 Borrowings</a></li>
<li><a href="reports.php">📑 Reports</a></li>
<li><a href="members.php">👥 Members</a></li>
<li><a href="account.php">👤 Accounts</a></li>
<li><a href="signin.php">🚪 Logout</a></li>
</ul>
</div>

<div class="main">
<div class="topbar">Dashboard</div>
<div class="content" style="padding: 20px;">

<!-- ===== Cards ===== -->
<div class="cards">
<!-- Total Books Card -->
<div class="card">
<div><p>Total Books</p><h2><?= $totalBooks ?></h2></div>📘</div>
<div class="card"><div><p>Total Book Titles</p><h2><?= $totalBooks ?></h2></div>📚</div>
<div class="card"><div><p>RFID Registered Students</p><h2><?= $rfidUsers ?></h2></div>🆔</div>
<div class="card"><div><p>Total Borrow Transactions</p><h2><?= $totalBorrow ?></h2></div>📖</div>
<div class="card"><div><p>Active Users (Online)</p><h2><?= $activeUsers ?></h2></div>🟢</div>
<div class="card" onclick="openOverdueModal()">
<div>
<p>Overdue Books</p>
<h2><?= $overdueBooks ?></h2>
<small style="color:#c70000;font-weight:600;">👉 Click here to view overdue</small>
</div>⚠️</div>
</div>

<!-- ===== Charts ===== -->
<div class="charts-container">
<div class="chart-box">
<div class="chart-header">
<h3>Borrowing Statistics</h3>
<button class="btn" onclick="loadBorrowChart('week')">Week</button>
<button class="btn" onclick="loadBorrowChart('month')">Month</button>
</div>
<canvas id="borrowChart"></canvas>
</div>

<div class="chart-box">
<div class="chart-header">
<h3>RFID Scan Statistics</h3>
<button class="btn" onclick="loadRFIDChart('week')">Week</button>
<button class="btn" onclick="loadRFIDChart('month')">Month</button>
</div>
<canvas id="rfidChart"></canvas>
</div>
</div>

<!-- ===== Overdue Modal ===== -->
<div id="overdueModal" class="modal">
<div class="modal-content">
<div class="modal-header">
<h3>⚠️ Overdue Records</h3>
<span class="close-btn" onclick="closeOverdueModal()">✖</span>
</div>
<table>
<tr><th>Name</th><th>Book Title</th><th>Borrow Date</th><th>Due Date</th><th>Action</th></tr>
<?php if($overdueList->num_rows > 0): ?>
<?php while($od = $overdueList->fetch_assoc()): ?>
<tr>
<td><?= htmlspecialchars($od['member_name']) ?></td>
<td><?= htmlspecialchars($od['book_title']) ?></td>
<td><?= date("m-d-Y", strtotime($od['borrow_date'])) ?></td>
<td style="color:#c70000;font-weight:600;"><?= date("m-d-Y", strtotime($od['due_date'])) ?></td>
<td>
<button class="btn" onclick="notifyAgain(<?= $od['id'] ?>)">🔔 Send mail</button>
</td>
</tr>
<?php endwhile; ?>
<?php else: ?>
<tr><td colspan="5" style="text-align:center;color:gray;">No overdue records 🎉</td></tr>
<?php endif; ?>
</table>
</div>
</div>

<script>
// ===== JS =====
function openOverdueModal(){ document.getElementById("overdueModal").style.display="flex"; }
function closeOverdueModal(){ document.getElementById("overdueModal").style.display="none"; }
window.onclick=function(e){ var modal=document.getElementById("overdueModal"); if(e.target==modal){ modal.style.display="none"; } }

// Borrow Chart
const borrowWeekLabels = <?= json_encode($borrowWeekLabels) ?>;
const borrowWeekData = <?= json_encode($borrowWeekData) ?>;
const borrowMonthLabels = <?= json_encode($borrowMonthLabels) ?>;
const borrowMonthData = <?= json_encode($borrowMonthData) ?>;
let borrowChart;
function loadBorrowChart(type){
    let labels=[], data=[], title="";
    if(type==="week"){ labels=borrowWeekLabels; data=borrowWeekData; title="Weekly Borrowing (Mon-Sat)"; }
    if(type==="month"){ labels=borrowMonthLabels; data=borrowMonthData; title="Monthly Borrowing (Jan-Dec)"; }
    if(borrowChart){ borrowChart.destroy(); }
    borrowChart = new Chart(document.getElementById("borrowChart"),{
        type:"bar",
        data:{ labels:labels, datasets:[{label:title,data:data,backgroundColor:"#3da1ff",borderRadius:6}] },
        options:{ responsive:true, scales:{ y:{ beginAtZero:true } } }
    });
}

// RFID Chart
const rfidWeekLabels = <?= json_encode($rfidWeekLabels) ?>;
const rfidWeekData = <?= json_encode($rfidWeekData) ?>;
const rfidMonthLabels = <?= json_encode($rfidMonthLabels) ?>;
const rfidMonthData = <?= json_encode($rfidMonthData) ?>;
let rfidChart;
function loadRFIDChart(type){
    let labels=[], data=[], title="";
    if(type==="week"){ labels=rfidWeekLabels; data=rfidWeekData; title="Weekly RFID Scan (Mon-Sat)"; }
    if(type==="month"){ labels=rfidMonthLabels; data=rfidMonthData; title="Monthly RFID Scan (Jan-Dec)"; }
    if(rfidChart){ rfidChart.destroy(); }
    rfidChart = new Chart(document.getElementById("rfidChart"),{
        type:"bar",
        data:{ labels:labels, datasets:[{label:title,data:data,backgroundColor:"#1f6fd1",borderRadius:6}] },
        options:{ responsive:true, scales:{ y:{ beginAtZero:true } } }
    });
}

// Notify Again
function notifyAgain(borrowId){
    if(!confirm("Send overdue reminder again?")) return;
    fetch('notify_overdue.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'borrow_id=' + borrowId
    })
    .then(res => res.json())
    .then(data => {
        if(data.ok){ alert('Reminder sent successfully! 📧'); } 
        else { alert('Failed to send reminder: ' + data.error); }
    })
    .catch(err => alert('Error: ' + err));
}

// default chart load
loadBorrowChart("week");
loadRFIDChart("week");
</script>

</body>
</html>