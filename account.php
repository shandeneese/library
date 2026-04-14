<?php
session_start();
include "db.php";
require_once "phpqrcode/qrlib.php";
require_once "send_mail.php"; // For sending emails

// ===== HANDLE APPROVE / REJECT =====
if(isset($_GET['action'], $_GET['id']) && is_numeric($_GET['id'])){
    $id = intval($_GET['id']);

    if($_GET['action'] === 'approve'){
        $stmt = $conn->prepare("UPDATE users SET status='Active' WHERE id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();

        // Send Welcome Email
        $stmt_email = $conn->prepare("SELECT email, full_name FROM users WHERE id=?");
        $stmt_email->bind_param("i", $id);
        $stmt_email->execute();
        $res_email = $stmt_email->get_result()->fetch_assoc();
        $stmt_email->close();

        sendWelcomeEmail($res_email['email'], $res_email['full_name']);

    } elseif($_GET['action'] === 'reject'){
        $stmt = $conn->prepare("UPDATE users SET status='Rejected' WHERE id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
    }

    header("Location: account.php");
    exit();
}

// ===== FETCH ACCOUNTS =====
$stmt = $conn->prepare("SELECT id, full_name, username, email, role, status, login_token, school_id, number, address 
FROM users 
WHERE role IN ('Student','Teacher')
ORDER BY id DESC");
$stmt->execute();
$result = $stmt->get_result();
$accounts = $result->fetch_all(MYSQLI_ASSOC) ?: []; // <-- ensures $accounts is always an array
$stmt->close();

// ===== QR CODE =====
$qrFolder = 'qr_codes/';
if(!file_exists($qrFolder)) mkdir($qrFolder, 0777, true);
$registerURL = "https://tromometrical-unsuicidal-gage.ngrok-free.dev/library_system/signup_users.php";
$registerQR = $qrFolder . "register.png";
QRcode::png($registerURL, $registerQR, 'L', 6, 2);

// ===== COUNTS =====
// Separate array for rejected & active/pending
$activePendingAccounts = array_filter($accounts, fn($a)=>$a['status']!='Rejected');
$rejectedAccountsArray = array_filter($accounts, fn($a)=>$a['status']=='Rejected');

// Counts
$totalAccounts = count($accounts);
$approvedAccounts = count(array_filter($accounts, fn($a)=>$a['status']=='Active'));
$pendingAccounts = count(array_filter($accounts, fn($a)=>$a['status']=='Pending'));
$rejectedAccounts = count($rejectedAccountsArray); // <-- keep integer for cards
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>CCST Library - Accounts</title>
<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:'Poppins',sans-serif;}
body{display:flex;background:#f2f2f2;}
.sidebar{width:240px;height:120vh;background:#e6e6e6;padding:25px;display:flex;flex-direction:column;}
.sidebar .logo{text-align:center;margin-bottom:25px;font-size:22px;font-weight:600;}
.sidebar ul{list-style:none;display:flex;flex-direction:column;gap:20px;}
.sidebar ul li a{display:flex;padding:14px;text-decoration:none;color:#333;border-radius:10px;}
.sidebar ul li a:hover{background:#d9d9d9;color:#1f6fd1;}
.sidebar ul li.active a{background:#d0d0d0;color:#1f6fd1;}
.main{flex:1;}
/* ===== Modal overlay ===== */
.modal {
    display: none;
    position: fixed;
    z-index: 9999;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.5); /* darker semi-transparent gray */
    justify-content: center;
    align-items: center;
}

/* ===== Modal content (floating card) ===== */
.modal-content {
    background: white;
    width: 90%;
    max-width: 800px;
    max-height: 80vh;
    overflow-y: auto;
    padding: 25px;
    border-radius: 20px;
    box-shadow: 0 12px 35px rgba(0,0,0,0.25);
    transform: scale(0.95);
    transition: all 0.3s ease;
    opacity: 0;
}

/* show modal animation */
.modal.show .modal-content {
    transform: scale(1);
    opacity: 1;
}
.topbar{background: linear-gradient(to right, #3da1ff, #1f6fd1);padding:30px;color:white;font-size:24px;}
.cards{display:grid;grid-template-columns:repeat(4,1fr);gap:20px;margin:20px;}
.card{background:white;padding:20px;border-radius:15px;box-shadow:0 4px 10px rgba(0,0,0,0.08);cursor:pointer;transition:0.3s;}
.card:hover{box-shadow:0 6px 15px rgba(0,0,0,0.15);}
.card p{margin-top:5px;font-weight:500;}
.card small{font-size:12px;color:#555;}
.chart-box{background:white;margin:20px;padding:20px;border-radius:15px;}
table{width:100%;border-collapse:collapse;}
th,td{padding:10px;border-bottom:1px solid #eee;}
th{background:#f5f5f5;}
.badge{padding:5px 12px;border-radius:15px;font-size:12px;}
.green{background:#c6f7d0;color:#0a7f2e;}
.orange{background:#ffe7c2;color:#d97706;}
.red{background:#ffd6d6;color:#c70000;}
.btn{padding:6px 12px;border:none;border-radius:8px;font-size:12px;font-weight:bold;cursor:pointer;transition:0.3s;margin:2px;}
.btn-approve{background:#28a745;color:white;}
.btn-approve:hover{background:#218838;}
.btn-reject{background:#dc3545;color:white;}
.btn-reject:hover{background:#c82333;}
.qr-container{display:flex;justify-content:center;margin:20px;}
.qr-card{background:white;padding:15px;border-radius:12px;text-align:center;box-shadow:0 4px 10px rgba(0,0,0,0.1);}
.floating-card h3{margin-bottom:10px;}
.close-btn{float:right;cursor:pointer;color:#c70000;font-weight:bold;}
/* overlay */
.overlay{
    display:none;
    position:fixed;
    top:0;
    left:0;
    width:100%;
    height:100%;
    background:rgba(0,0,0,0.5);
    z-index:998;
}

/* improved floating */
.floating-card{
    position:fixed;
    top:50%;
    left:50%;
    transform:translate(-50%,-50%) scale(0.9);
    background:white;
    padding:25px;
    border-radius:15px;
    box-shadow:0 15px 40px rgba(0,0,0,0.3);
    max-height:80vh;
    overflow:auto;
    z-index:999;
    width:90%;
    max-width:1500px;
    display:none;
    opacity:0;
    transition:0.3s ease;
}

.floating-card.show{
    display:block;
    opacity:1;
    transform:translate(-50%,-50%) scale(1);
}
</style>
<script>
function showRejected(){document.getElementById('rejectedCard').style.display='block';}
function closeRejected(){document.getElementById('rejectedCard').style.display='none';}
</script>
</head>
<body>

<div class="sidebar">
<center>
<img src="img/logo.png" width="90">
<h3>Library System</h3>
</center>
<ul>
<li ><a href="dashboard.php">📊 Dashboard</a></li>
<li><a href="rfid.php">📶 RFID Scan</a></li>
<li><a href="books.php">📚 Books</a></li>
<li><a href="borrowings.php">🔁 Borrowings</a></li>
<li><a href="reports.php">📑 Reports</a></li>
<li><a href="members.php">👥 Members</a></li>
<li class="active"><a href="account.php">👤 Accounts</a></li>
<li><a href="signin.php">🚪 Logout</a></li>
</ul>
</div>

<div class="main">
<div class="topbar">Accounts Management</div>

<div class="qr-container">
    <div class="qr-card">
        <img src="<?= $registerQR ?>" width="120" style="display:block;margin:auto;">
        <p style="margin-top:10px;font-weight:600;">Scan to Register</p>
        <small>Students & Teachers Only</small>
    </div>
</div>

<!-- CARDS -->
<div class="cards">
    <div class="card">
        <h2><?= $totalAccounts ?></h2>
        <p>Total Accounts</p>
    </div>
    <div class="card">
        <h2><?= $approvedAccounts ?></h2>
        <p>Approved</p>
    </div>
    <div class="card">
        <h2><?= $pendingAccounts ?></h2>
        <p>Pending</p>
    </div>
    <div class="card" onclick="showRejected()">
        <p>Rejected Accounts</p>
        <h2><?= $rejectedAccounts ?></h2>
        <small style="color:#c70000;font-weight:600;">👉 Click here to view rejected</small>
    </div>
</div>

<!-- TABLE -->
<div class="chart-box">
<h3>All Accounts</h3>
<table>
    <div style="margin-bottom:10px;">
    <input type="text" id="searchInput" placeholder="🔍 Search accounts..." style="padding:6px 10px;width:250px;border-radius:8px;border:1px solid #ccc;">
    
    <select id="roleFilter" style="padding:6px 10px;border-radius:8px;border:1px solid #ccc;margin-left:10px;">
        <option value="All">All Roles</option>
        <option value="Student">Student</option>
        <option value="Teacher">Teacher</option>
    </select>

    <select id="statusFilter" style="padding:6px 10px;border-radius:8px;border:1px solid #ccc;margin-left:10px;">
        <option value="All">All Status</option>
        <option value="Active">Active</option>
        <option value="Pending">Pending</option>
        <option value="Rejected">Rejected</option>
    </select>
</div>
<thead>
<tr>
<th>Full Name</th>
<th>Username</th>
<th>Email</th>
<th>Role</th>
<th>School ID</th>
<th>Phone</th>
<th>Address</th>
<th>Status</th>
<th>Action</th>
</tr>
</thead>
<tbody>
<?php foreach($activePendingAccounts as $a): ?>
<tr data-id="<?= $a['id'] ?>" data-status="<?= $a['status'] ?>" data-role="<?= $a['role'] ?>">
    <td><?= htmlspecialchars($a['full_name']) ?></td>
    <td><?= htmlspecialchars($a['username']) ?></td>
    <td><?= htmlspecialchars($a['email']) ?></td>
    <td><?= $a['role'] ?></td>
    <td><?= htmlspecialchars($a['school_id'] ?? '-') ?></td>
    <td><?= htmlspecialchars($a['number'] ?? '-') ?></td>
    <td><?= htmlspecialchars($a['address'] ?? '-') ?></td>
    <td>
        <span class="badge <?= $a['status']=='Active'?'green':'orange' ?>">
            <?= $a['status'] ?>
        </span>
    </td>
    <td>
        <?php if($a['status'] == 'Pending'): ?>
            <a class="btn btn-approve" onclick="handleAction(<?= $a['id'] ?>,'approve')">✔ Approve</a>
            <a class="btn btn-reject" onclick="handleAction(<?= $a['id'] ?>,'reject')">✖ Reject</a>
        <?php elseif($a['status'] == 'Active'): ?>
            <a class="btn btn-reject" onclick="handleAction(<?= $a['id'] ?>,'reject')">✖ Reject</a>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<!-- OVERLAY -->
<div id="overlay" class="overlay"></div>

<!-- FLOATING REJECTED CARD -->
<div class="floating-card" id="rejectedCard">
    <span class="close-btn" onclick="closeRejected()">✖ Close</span>
    <h3>Rejected Accounts</h3>

    <table style="width:100%;border-collapse:collapse;">
        <thead>
            <tr>
                <th>Full Name</th>
                <th>Username</th>
                <th>Email</th>
                <th>Role</th>
                <th>School ID</th>
                <th>Phone</th>
                <th>Address</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
<?php foreach($rejectedAccountsArray as $r): ?>
<tr data-id="<?= $r['id'] ?>" data-status="Rejected" data-role="<?= $r['role'] ?>">
    <td><?= htmlspecialchars($r['full_name']) ?></td>
    <td><?= htmlspecialchars($r['username']) ?></td>
    <td><?= htmlspecialchars($r['email']) ?></td>
    <td><?= $r['role'] ?></td>
    <td><?= htmlspecialchars($r['school_id'] ?? '-') ?></td>
    <td><?= htmlspecialchars($r['number'] ?? '-') ?></td>
    <td><?= htmlspecialchars($r['address'] ?? '-') ?></td>
    <td><span class="badge red">Rejected</span></td>
    <td>
        <a class="btn btn-approve" onclick="handleAction(<?= $r['id'] ?>,'approve')">✔ Approve</a>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
    </table>
</div>

</div>
<script>
// SEARCH & FILTER
const searchInput = document.getElementById("searchInput");
const roleFilter = document.getElementById("roleFilter");
const statusFilter = document.getElementById("statusFilter");

function filterAccounts(){
    let searchVal = searchInput.value.toLowerCase();
    let roleVal = roleFilter.value;
    let statusVal = statusFilter.value;

    document.querySelectorAll(".chart-box tbody tr, #rejectedCard tbody tr").forEach(row=>{
        let textMatch = row.innerText.toLowerCase().includes(searchVal);
        let roleMatch = (roleVal==='All' || row.dataset.role===roleVal);
        let statusMatch = (statusVal==='All' || row.dataset.status===statusVal);
        row.style.display = (textMatch && roleMatch && statusMatch) ? "" : "none";
    });
}

searchInput?.addEventListener("keyup", filterAccounts);
roleFilter?.addEventListener("change", filterAccounts);
statusFilter?.addEventListener("change", filterAccounts);

// MODAL
function showRejected(){
    document.getElementById('overlay').style.display='block';
    document.getElementById('rejectedCard').classList.add('show');
}
function closeRejected(){
    document.getElementById('overlay').style.display='none';
    document.getElementById('rejectedCard').classList.remove('show');
}
window.onclick = function(e){
    if(e.target.id==='overlay'){ closeRejected(); }
}

// HANDLE APPROVE / REJECT
function handleAction(id, action){
    fetch('account_action.php',{
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body:`id=${id}&action=${action}`
    })
    .then(res=>res.json())
    .then(data=>{
        if(!data.status) return alert('Error: '+(data.msg||'Action failed'));

        // Remove the row from wherever it is
        let row = document.querySelector(`tr[data-id='${id}']`);
        if(row) row.remove();

        // Re-add to correct table
        if(data.status==='Rejected'){
            let clone = row.cloneNode(true);
            clone.dataset.status = 'Rejected';
            clone.querySelector('.badge').textContent = 'Rejected';
            clone.querySelector('.badge').className = 'badge red';
            clone.querySelector('.btn-approve').setAttribute('onclick', `handleAction(${id},'approve')`);
            document.querySelector('#rejectedCard tbody').appendChild(clone);
        } else { // Active or Pending
            let clone = row.cloneNode(true);
            clone.dataset.status = data.status;
            clone.querySelector('.badge').textContent = data.status;
            clone.querySelector('.badge').className = 'badge ' + (data.status==='Active'?'green':'orange');

            // Set buttons
            if(data.status==='Active'){
                clone.querySelector('.btn-reject').setAttribute('onclick', `handleAction(${id},'reject')`);
            } else { // Pending
                clone.querySelector('.btn-approve').setAttribute('onclick', `handleAction(${id},'approve')`);
                clone.querySelector('.btn-reject').setAttribute('onclick', `handleAction(${id},'reject')`);
            }

            document.querySelector('.chart-box tbody').appendChild(clone);
        }

        updateCounters();
        filterAccounts();
    });
}

// UPDATE COUNTERS
function updateCounters(){
    let allRows = document.querySelectorAll('.chart-box tbody tr');
    let rejectedRows = document.querySelectorAll('#rejectedCard tbody tr');

    let total = allRows.length + rejectedRows.length;
    let approved = [...allRows].filter(r=>r.dataset.status==='Active').length;
    let pending = [...allRows].filter(r=>r.dataset.status==='Pending').length;
    let rejected = rejectedRows.length;

    document.querySelector('.cards .card:nth-child(1) h2').textContent = total;
    document.querySelector('.cards .card:nth-child(2) h2').textContent = approved;
    document.querySelector('.cards .card:nth-child(3) h2').textContent = pending;
    document.querySelector('.cards .card:nth-child(4) h2').textContent = rejected;
}
</script>
</body>
</html>