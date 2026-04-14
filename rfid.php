<?php
session_start();
include "db.php";

// ===== HANDLE ADD STUDENT FORM =====
if(isset($_POST['add_student'])){
    $name = trim($_POST['student_name']);
    $role = $_POST['student_role'];
    $uid = trim($_POST['student_uid']);

    // IMAGE UPLOAD
    $photo = "";
    if(isset($_FILES['student_photo']) && $_FILES['student_photo']['name'] != ""){
        $targetDir = "uploads/";
        if(!file_exists($targetDir)){
            mkdir($targetDir,0777,true);
        }

        $fileName = time() . "_" . basename($_FILES["student_photo"]["name"]);
        $targetFile = $targetDir . $fileName;

        move_uploaded_file($_FILES["student_photo"]["tmp_name"], $targetFile);
        $photo = $targetFile;
    }

    if($name != "" && ($role == "Student" || $role == "Teacher") && $uid != ""){
        $stmt = $conn->prepare("INSERT INTO students(name, role, school_id, photo) VALUES(?,?,?,?)");
        $stmt->bind_param("ssss", $name, $role, $uid, $photo);
        $stmt->execute();

        $_SESSION['msg'] = "🟢 $role added: $name";
    } else {
        $_SESSION['msg'] = "❌ Please fill all fields correctly.";
    }

    header("Location: rfid.php");
    exit();
}

// ROLE FILTER
$role_filter = "";
if(isset($_GET['role'])){
    $role_filter = $_GET['role'];
}

// SEARCH FILTER
$search_term = "";
if(isset($_GET['search'])){
    $search_term = trim($_GET['search']);
}

date_default_timezone_set("Asia/Manila");

// Handle RFID scan
if(isset($_POST['rfid_uid'])){
    $uid = trim($_POST['rfid_uid']);
    $uid = str_replace(["\r","\n"], "", $uid);

    $stmt = $conn->prepare("SELECT name, photo, role FROM students WHERE school_id=?");
    $stmt->bind_param("s", $uid);
    $stmt->execute();
    $res = $stmt->get_result();

    if($res->num_rows === 0){
        $_SESSION['msg'] = "❌ UNREGISTERED CARD (UID: $uid)";
        header("Location: rfid.php");
        exit();
    }

    $student = $res->fetch_assoc();
    $name = $student['name'];
    $photo = $student['photo'];
    $role = $student['role'] ?? 'Unknown';

    $today = date("Y-m-d");
    $now = date("Y-m-d H:i:s");

    $check = $conn->prepare("SELECT * FROM rfid WHERE student_id=? AND scan_date=? AND time_out IS NULL ORDER BY id DESC LIMIT 1");
    $check->bind_param("ss", $uid, $today);
    $check->execute();
    $log = $check->get_result();

    if($log->num_rows > 0){
        $row = $log->fetch_assoc();
        $update = $conn->prepare("UPDATE rfid SET time_out=? WHERE id=?");
        $update->bind_param("si", $now, $row['id']);
        $update->execute();

        $_SESSION['msg'] = "🔵 TIME OUT — $name";

        $_SESSION['last_scan'] = [
            'name'=>$name,
            'role'=>$role,
            'student_id'=>$uid,
            'scan_date'=>$today,
            'time_in'=>$row['time_in'],
            'time_out'=>$now,
            'photo'=>$photo
        ];

    } else {
        $insert = $conn->prepare("INSERT INTO rfid(name, student_id, scan_date, time_in) VALUES(?,?,?,?)");
        $insert->bind_param("ssss", $name, $uid, $today, $now);
        $insert->execute();

        $_SESSION['msg'] = "🟢 TIME IN — $name";

        $_SESSION['last_scan'] = [
            'name'=>$name,
            'role'=>$role,
            'student_id'=>$uid,
            'scan_date'=>$today,
            'time_in'=>$now,
            'time_out'=>null,
            'photo'=>$photo
        ];
    }

    header("Location: rfid.php");
    exit();
}

// Handle manual click on attendance log
if(isset($_GET['log_id'])){
    $id = intval($_GET['log_id']);

    $logRes = $conn->query("
        SELECT rfid.*, students.photo, students.role
        FROM rfid
        LEFT JOIN students ON students.school_id = rfid.student_id
        WHERE rfid.id=$id
        LIMIT 1
    ");

    if($logRes && $logRes->num_rows > 0){
        $row = $logRes->fetch_assoc();

        $_SESSION['last_scan'] = [
            'name'=>$row['name'],
            'role'=>$row['role'] ?? 'Unknown',
            'student_id'=>$row['student_id'],
            'scan_date'=>$row['scan_date'],
            'time_in'=>$row['time_in'],
            'time_out'=>$row['time_out'],
            'photo'=>$row['photo']
        ];
    }

    header("Location: rfid.php");
    exit();
}

$lastScan = $_SESSION['last_scan'] ?? null;

// Attendance query with role filter and search
$sql = "SELECT rfid.* FROM rfid JOIN students ON students.school_id = rfid.student_id WHERE 1";
if($role_filter == "Teacher" || $role_filter == "Student"){
    $sql .= " AND students.role='$role_filter'";
}
if($search_term != ""){
    $search_term_sql = $conn->real_escape_string($search_term);
    $sql .= " AND (rfid.name LIKE '%$search_term_sql%' OR rfid.student_id LIKE '%$search_term_sql%')";
}
$sql .= " ORDER BY rfid.id DESC";

$attendance = $conn->query($sql);
?>

<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>RFID Attendance</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:'Poppins',sans-serif;}
body{display:flex;background:#f2f2f2;}
/* ===== SIDEBAR DESIGN ===== */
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
.sidebar ul li.active a {
    background: #d0d0d0;
    color: #1f6fd1;
    font-weight: 600;
}
.sidebar ul li a:hover {
    background: #d9d9d9;
    color: #1f6fd1;
}
.main{flex:1;}
.topbar{
    background:linear-gradient(to right,#3da1ff,#1f6fd1);
    padding:15px 30px;
    color:white;
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
}
.topbar form{display:flex;gap:10px;flex-wrap:wrap;}
.content{padding:30px;}
.panel{background:white;padding:10px;border-radius:15px;box-shadow:0 4px 10px rgba(0,0,0,.08);margin-bottom:30px;}
.scan-grid{display:grid;grid-template-columns:1fr 1fr;gap:25px;}
.scan-box{background:#e6f0ff;border:2px dashed #3da1ff;padding:50px;text-align:center;border-radius:15px;font-size:40px;}
.student-card{display:flex;align-items:center;background:#f9f9f9;padding:20px;border-radius:15px;gap:20px;}
.student-card img{width:120px;height:120px;border-radius:10px;object-fit:cover;border:2px solid #1f6fd1;}
.student-info{display:flex;flex-direction:column;justify-content:center;font-size:16px;}
.student-info p{margin:5px 0;}
.msg{margin-top:15px;padding:10px;border-radius:8px;text-align:center;font-weight:600;}
.msg-success{background:#c6f7d0;color:#0a7f2e;}
.msg-info{background:#dce9ff;color:#1f6fd1;}
.msg-error{background:#ffdede;color:#a00;}
table{width:100%;border-collapse:collapse;margin-top:20px;}
th,td{padding:12px;border-bottom:1px solid #eee;text-align:left;cursor:pointer;}
td img{width:40px;height:40px;border-radius:50%;object-fit:cover;margin-right:10px;vertical-align:middle;}
td span{vertical-align:middle;}
.hidden-input{opacity:0;position:absolute;left:-9999px;}
tr:hover{background:#f0f8ff;}

/* SEARCH BOX STYLES */
.search-box{display:flex;gap:10px;margin-bottom:15px;}
.search{width:280px;padding:8px 15px;border-radius:20px;border:none;outline:none;}
.btn{border:none;padding:10px 20px;border-radius:25px;cursor:pointer;font-size:13px;font-weight:500;text-decoration:none;display:inline-block;transition:0.25s ease;}
.search-btn{background:linear-gradient(135deg,#3da1ff,#1f6fd1);color:white;box-shadow:0 4px 10px rgba(0,0,0,0.1);}
.search-btn:hover{transform:translateY(-2px);box-shadow:0 6px 15px rgba(0,0,0,0.15);}
.clear-btn{background:#eef2f7;color:#333;}
.clear-btn:hover{background:#e2e8f0;}

/* ROLE FILTER BUTTONS */
.role-btn{padding:6px 14px;border-radius:20px;text-decoration:none;margin-right:8px;font-size:13px;color:#fff;transition:0.25s;}
.role-all{background:linear-gradient(135deg,#3da1ff,#1f6fd1);}
.role-teacher{background:#e5e7eb;color:#333;}
.role-student{background:#e5e7eb;color:#333;}
.role-btn:hover{opacity:0.8;}

/* ===== ADD STUDENT MODAL IMPROVED ===== */
#addStudentModal{
    display:none;
    position:fixed;
    top:0;left:0;
    width:100%;height:100%;
    background:rgba(0,0,0,0.6);
    backdrop-filter: blur(5px);
    z-index:9999;
    justify-content:center;
    align-items:center;
    animation: fadeIn 0.3s ease;
}

#addStudentModal .modal-box{
    background:white;
    padding:25px;
    border-radius:18px;
    width:90%;
    max-width:420px;
    box-shadow:0 10px 40px rgba(0,0,0,0.25);
    transform:scale(0.8);
    animation: popUp 0.25s ease forwards;
}

/* Inputs */
.modal-box input,
.modal-box select{
    width:100%;
    padding:12px;
    border-radius:10px;
    border:1px solid #ddd;
    font-size:14px;
    transition:0.2s;
}

.modal-box input:focus,
.modal-box select:focus{
    border-color:#1f6fd1;
    box-shadow:0 0 0 2px rgba(31,111,209,0.15);
    outline:none;
}

/* Buttons */
.modal-actions{
    display:flex;
    justify-content:flex-end;
    gap:10px;
    margin-top:15px;
}

.btn-cancel{
    background:#eef2f7;
    border:none;
    padding:10px 15px;
    border-radius:10px;
    cursor:pointer;
}

.btn-save{
    background:linear-gradient(135deg,#3da1ff,#1f6fd1);
    color:white;
    border:none;
    padding:10px 18px;
    border-radius:10px;
    cursor:pointer;
}

/* Animation */
@keyframes popUp{
    to{transform:scale(1);}
}

@keyframes fadeIn{
    from{opacity:0;}
    to{opacity:1;}
}
/* PRINT STYLES */
@media print{
.sidebar,
.topbar,
.scan-grid,
.scan-box,
.msg,
button{
display:none;
}
body{background:white;}
.panel{box-shadow:none;}
#attendanceTable{width:100%;}
}
</style>
</head>
<body>

<div class="sidebar">
<center>
<img src="img/logo.png" width="90">
<h3>Library System</h3>
</center>
<ul>
<li><a href="dashboard.php">📊 Dashboard</a></li>
<li class="active"><a href="rfid.php">📶 RFID Scan</a></li>
<li><a href="books.php">📚 Books</a></li>
<li><a href="borrowings.php">🔁 Borrowings</a></li>
<li><a href="reports.php">📑 Reports</a></li>
<li><a href="members.php">👥 Members</a></li>
<li><a href="account.php">👤 Accounts</a></li>
<li><a href="signin.php">🚪 Logout</a></li>
</ul>
</div>

<div class="main">
<!-- TOPBAR WITH SEARCH -->
<div class="topbar">
<form method="GET">
<input type="text" name="search" class="search" placeholder="Search by name or UID" value="<?= htmlspecialchars($search_term) ?>">
<button class="btn search-btn" type="submit">Search</button>
<a href="rfid.php" class="btn clear-btn">Clear</a>
</form>
<!-- ADD STUDENT BUTTON -->
<button id="showAddStudent" class="btn search-btn" type="button">➕ Add Student</button>
</div>

<div class="content">

<div id="addStudentModal">
<div class="modal-box">

<h3 style="color:#1f6fd1;margin-bottom:15px;text-align:center;">
    ➕ Add Student / Teacher
</h3>

<form method="POST" enctype="multipart/form-data" style="display:flex;flex-direction:column;gap:12px;">
    
    <input type="text" name="student_name" placeholder="👤 Full Name" required>

    <select name="student_role" required>
        <option value="">🎓 Select Role</option>
        <option value="Student">Student</option>
        <option value="Teacher">Teacher</option>
    </select>

    <input type="text" name="student_uid" placeholder="📶 RFID UID" required>

    <input type="file" name="student_photo" accept="image/*">

    <div class="modal-actions">
        <button type="button" id="closeAddModal" class="btn-cancel">Cancel</button>
        <button type="submit" name="add_student" class="btn-save">Save</button>
    </div>

</form>

</div>
</div>

<!-- RFID Scanner Panel -->
<div class="panel">
<h2 style="color:#1f6fd1">RFID Scanner Panel</h2>
<div class="scan-grid">
<div class="scan-box">📶<p>TAP TO SCAN</p></div>

<div class="student-card">
<?php if(isset($_SESSION['msg'])): ?>
<div class="msg <?php
    $m = $_SESSION['msg'];
    if(strpos($m,'❌') !== false) echo 'msg-error';
    elseif(strpos($m,'🔵') !== false) echo 'msg-info';
    else echo 'msg-success';
?>">
<?= $_SESSION['msg']; unset($_SESSION['msg']); ?>
</div>
<?php endif; ?>

<?php if($lastScan): ?>
    <?php if(!empty($lastScan['photo'])): ?>
        <img src="<?= htmlspecialchars($lastScan['photo']) ?>" alt="Student Photo">
    <?php else: ?>
        <div style="width:120px;height:120px;border-radius:10px;background:#ccc;display:flex;align-items:center;justify-content:center;font-size:36px;color:#fff;">?</div>
    <?php endif; ?>
    <div class="student-info">
        <p><b>Name:</b> <?= htmlspecialchars($lastScan['name']) ?></p>
        <p><b>Role:</b> <?= htmlspecialchars($lastScan['role']) ?></p>
        <p><b>UID:</b> <?= htmlspecialchars($lastScan['student_id']) ?></p>
        <p><b>Date:</b> <?= htmlspecialchars($lastScan['scan_date']) ?></p>
        <p><b>Time In:</b> <?= date("h:i:s A", strtotime($lastScan['time_in'])) ?></p>
        <p><b>Time Out:</b> <?= $lastScan['time_out'] ? date("h:i:s A", strtotime($lastScan['time_out'])) : '---' ?></p>
    </div>
<?php else: ?>
<p style="color:#999">Waiting for scan...</p>
<?php endif; ?>
</div>
</div>

<!-- Separate RFID Form -->
<form method="POST" id="rfidForm">
<input type="text" name="rfid_uid" id="rfidInput" class="hidden-input" autocomplete="off">
</form>
</div>

<!-- Attendance Log Table -->
<div class="panel">
<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;">
<h3>Attendance Log</h3>
<div style="margin-top:10px;">
<a href="rfid.php" class="role-btn role-all">All</a>
<a href="rfid.php?role=Teacher" class="role-btn role-teacher">Teacher</a>
<a href="rfid.php?role=Student" class="role-btn role-student">Student</a>
</div>
<button onclick="printAttendance()" style="background:#1f6fd1;color:white;border:none;padding:8px 16px;border-radius:6px;cursor:pointer;font-size:14px;margin-top:10px;">🖨 Print</button>
</div>

<table id="attendanceTable">
<tr>
<th>Photo</th>
<th>Name</th>
<th>Role</th>
<th>UID</th>
<th>Date</th>
<th>Time In</th>
<th>Time Out</th>
</tr>
<?php
if($attendance && $attendance->num_rows > 0):
    while($row = $attendance->fetch_assoc()):
       $studentInfo = $conn->query("SELECT photo, role FROM students WHERE school_id='{$row['student_id']}'")->fetch_assoc();
$photo = $studentInfo['photo'] ?? null;
$role = $studentInfo['role'] ?? 'Unknown';
?>
<tr onclick="window.location='?log_id=<?= $row['id'] ?>'">
<td>
<?php if($photo): ?>
<img src="<?= htmlspecialchars($photo) ?>" alt="Photo">
<?php else: ?>
<div style="width:40px;height:40px;border-radius:50%;background:#ccc;display:inline-block;"></div>
<?php endif; ?>
</td>
<td><span><?= htmlspecialchars($row['name']) ?></span></td>
<td><?= htmlspecialchars($role) ?></td>
<td><?= htmlspecialchars($row['student_id']) ?></td>
<td><?= htmlspecialchars($row['scan_date']) ?></td>
<td><?= date("h:i:s A", strtotime($row['time_in'])) ?></td>
<td><?= $row['time_out'] ? date("h:i:s A", strtotime($row['time_out'])) : '---' ?></td>
</tr>
<?php
    endwhile;
else:
?>
<tr><td colspan="7" style="text-align:center;color:#999">No attendance records found.</td></tr>
<?php endif; ?>
</table>
</div>

</div>

<script>
function printAttendance(){ 
    window.print(); 
}

const rfidInput = document.getElementById('rfidInput');
const searchInput = document.querySelector('.search');
const addModal = document.getElementById('addStudentModal');

function keepFocus() {
    // ❌ STOP RFID focus kapag modal open
    if (addModal.style.display === 'flex') return;

    // ❌ STOP kapag nagta-type sa input/select
    if (
        document.activeElement.tagName === 'INPUT' ||
        document.activeElement.tagName === 'SELECT' ||
        document.activeElement.tagName === 'TEXTAREA'
    ) return;

    if (document.activeElement !== searchInput) {
        rfidInput.focus();
    }
}

setInterval(keepFocus, 500);

document.addEventListener('click', function(e){
    if(addModal.style.display === 'flex') return;
    if(e.target !== searchInput){
        rfidInput.focus();
    }
});

// RFID ENTER
rfidInput.addEventListener('keydown', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        document.getElementById('rfidForm').submit();
    }
});

// ===== MODAL CONTROL =====
const addBtn = document.getElementById('showAddStudent');
const closeModal = document.getElementById('closeAddModal');

addBtn.addEventListener('click', () => {
    addModal.style.display = 'flex';

    // ✅ DISABLE RFID habang nag-eencode
    rfidInput.disabled = true;
});

closeModal.addEventListener('click', () => {
    addModal.style.display = 'none';

    // ✅ ENABLE ulit RFID
    rfidInput.disabled = false;
    rfidInput.focus();
});

addModal.addEventListener('click', (e) => {
    if(e.target === addModal){
        addModal.style.display = 'none';
        rfidInput.disabled = false;
        rfidInput.focus();
    }
});
</script>
</body>
</html>