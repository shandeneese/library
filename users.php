<?php
include "db.php";

/* ===== DETERMINE WHICH MEMBER TO SHOW ===== */
$user = null;
$user_id = null;

if(isset($_GET['id']) && is_numeric($_GET['id'])){
    $user_id = intval($_GET['id']);
    $stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
}

/* ===== SAVE PROFILE ===== */
if(isset($_POST['update_profile']) && isset($user)){
    $full_name = $_POST['full_name'] ?? '';
    $email = $_POST['email'] ?? '';
    $role = $_POST['role'] ?? $user['role'];
    $profile_pic_path = $user['profile_pic'] ?? '';

    if(isset($_FILES['avatar']) && $_FILES['avatar']['name'] != ''){
        $file_name = time() . '_' . basename($_FILES['avatar']['name']);
        $target = 'uploads/' . $file_name;
        if(move_uploaded_file($_FILES['avatar']['tmp_name'], $target)){
            $profile_pic_path = $target;
        }
    }

    $stmt = $conn->prepare("
        UPDATE users
        SET full_name=?, email=?, role=?, profile_pic=?
        WHERE id=?
    ");
    $stmt->bind_param("ssssi", $full_name, $email, $role, $profile_pic_path, $user_id);
    $stmt->execute();
    $stmt->close();

    header("Location: users.php?id=".$user_id);
    exit();
}


$history_result = null;

if(isset($user)){
    $history_stmt = $conn->prepare("
    SELECT 
        COALESCE(u.full_name, b.receiver) AS receiver_name,
        b.borrow_date,
        b.due_date,
        b.status
    FROM borrowings b
    LEFT JOIN users u ON b.receiver_id = u.id
    WHERE b.receiver_id = ?
    ORDER BY b.borrow_date DESC
");
$history_stmt->bind_param("i", $user_id);
    $history_stmt->execute();
    $history_result = $history_stmt->get_result();
    $history_stmt->close();
}
?>

<!DOCTYPE html>
<html>
<head>
<title>User Profile</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:'Poppins',sans-serif;}
body{display:flex; background:#f4f6fb;}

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
.topbar{background:linear-gradient(to right,#3da1ff,#1f6fd1); padding:15px 30px; color:white; font-size:20px;}
.content{padding:40px;}

.profile-container{
background:white;
border-radius:15px;
padding:40px;
box-shadow:0 6px 18px rgba(0,0,0,0.08);
display:flex;
gap:40px;
align-items:center;
}

.profile-left{
width:220px;
text-align:center;
cursor:pointer;
}

.profile-img{
width:180px;
height:180px;
border-radius:50%;
object-fit:cover;
border:5px solid #3da1ff;
}

.profile-right{flex:1;}

.info-row{margin-bottom:15px;}

.label{font-size:14px;color:#777;}

.input-field{
width:100%;
padding:10px;
border-radius:8px;
border:1px solid #ddd;
margin-top:5px;
}

.edit-btn{
background:#1f6fd1;
color:white;
border:none;
padding:10px 20px;
border-radius:25px;
cursor:pointer;
}

.save-btn{
background:#28a745;
color:white;
border:none;
padding:10px 20px;
border-radius:25px;
cursor:pointer;
display:none;
margin-left:10px;
}

.history-container{
margin-top:40px;
background:white;
padding:25px;
border-radius:15px;
box-shadow:0 6px 18px rgba(0,0,0,0.08);
}

.history-table{
width:100%;
border-collapse:collapse;
}

.history-table th, .history-table td{
padding:12px;
border-bottom:1px solid #eee;
}

.history-table th{background:#f4f6fb;}

.status{
padding:5px 10px;
border-radius:20px;
font-size:12px;
color:white;
}

.status.ontime{background:#28a745;}
.status.overdue{background:#dc3545;}
.status.returned{background:#6c757d;}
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
<div class="topbar">User Profile</div>

<div class="content">

<div class="profile-container">
<div class="profile-left" id="profileLeft">
<img id="profileImage" src="<?= $user['profile_pic'] ?? 'https://via.placeholder.com/200'; ?>" class="profile-img">
</div>

<div class="profile-right">
<form method="POST" enctype="multipart/form-data">

<div class="info-row">
<label class="label">Full Name</label>
<input type="text" name="full_name" value="<?= $user['full_name'] ?? ''; ?>" class="input-field" disabled>
</div>

<div class="info-row">
<label class="label">Email</label>
<input type="email" name="email" value="<?= $user['email'] ?? ''; ?>" class="input-field" disabled>
</div>

<div class="info-row">
<label class="label">Role</label>
<select name="role" class="input-field" disabled>
<option value="faculty" <?= (isset($user) && $user['role']=='faculty')?'selected':'' ?>>Faculty</option>
<option value="staff" <?= (isset($user) && $user['role']=='staff')?'selected':'' ?>>Staff</option>
</select>
</div>

<input type="file" name="avatar" id="avatarInput" style="display:none;" accept="image/*" onchange="previewImage(event)">

<div class="info-row">
<label class="label">Status</label>
<input type="text" value="<?= $user['status'] ?? ''; ?>" class="input-field" disabled>
</div>

<?php if(isset($user)): ?>
<div style="margin-top:20px;">
<button type="button" class="edit-btn" onclick="enableEdit()">✏ Edit Profile</button>
<button type="submit" name="update_profile" class="save-btn" id="saveBtn">💾 Save Changes</button>
</div>
<?php endif; ?>

</form>
</div>
</div>

<div class="history-container">
<h2>📚 Receiver History</h2>

<table class="history-table">
<tr>
<th>Receiver</th>
<th>Borrow Date</th>
<th>Due Date</th>
<th>Status</th>
</tr>

<?php if($history_result && $history_result->num_rows > 0): ?>
<?php while($row = $history_result->fetch_assoc()): ?>
<tr>
<td><?= htmlspecialchars($row['receiver_name'] ?? $row['receiver']); ?></td>
<td><?= !empty($row['borrow_date']) ? date("M d, Y", strtotime($row['borrow_date'])) : 'N/A'; ?></td>
<td><?= !empty($row['due_date']) ? date("M d, Y", strtotime($row['due_date'])) : 'N/A'; ?></td>
<td>
<span class="status <?= strtolower(str_replace(' ','',$row['status'])); ?>">
<?= $row['status']; ?>
</span>
</td>
</tr>
<?php endwhile; ?>
<?php else: ?>
<tr>
<td colspan="4" style="text-align:center;">No history found.</td>
</tr>
<?php endif; ?>

</table>
</div>

</div>
</div>

<script>
function enableEdit(){
document.querySelectorAll(".input-field").forEach(i => i.disabled=false);
document.getElementById("saveBtn").style.display="inline-block";
document.getElementById('profileLeft').onclick = function(){
document.getElementById('avatarInput').click();
};
}

function previewImage(event){
document.getElementById('profileImage').src =
URL.createObjectURL(event.target.files[0]);
}
</script>

</body>
</html>