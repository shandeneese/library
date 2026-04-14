<?php
session_start();
include "db.php";

/* ===== ADD MEMBER ===== */
if(isset($_POST['add_member'])){
    $full_name = $_POST['full_name'];
    $email = $_POST['email'];
    $role = $_POST['role'];

    /* Upload Image */
    $profile_pic = null;
    if(!empty($_FILES['profile_pic']['name'])){
        $targetDir = "uploads/";
        if(!file_exists($targetDir)){
            mkdir($targetDir,0777,true);
        }
        $fileName = time()."_".basename($_FILES['profile_pic']['name']);
        $targetFile = $targetDir.$fileName;
        move_uploaded_file($_FILES['profile_pic']['tmp_name'],$targetFile);
        $profile_pic = $targetFile;
    }

    $stmt = $conn->prepare("INSERT INTO users(full_name,email,role,profile_pic,status,last_seen) VALUES(?,?,?,?, 'Offline', NOW())");
    $stmt->bind_param("ssss", $full_name, $email, $role, $profile_pic);
    $stmt->execute();
    $stmt->close();

    header("Location: members.php");
    exit();
}

/* ===== DELETE MEMBER ===== */
if(isset($_GET['delete']) && is_numeric($_GET['delete'])){
    $deleteId = intval($_GET['delete']);
    
    /* Delete profile pic from server */
    $stmt = $conn->prepare("SELECT profile_pic FROM users WHERE id=?");
    $stmt->bind_param("i",$deleteId);
    $stmt->execute();
    $res = $stmt->get_result();
    if($res->num_rows > 0){
        $row = $res->fetch_assoc();
        if(!empty($row['profile_pic']) && file_exists($row['profile_pic'])){
            unlink($row['profile_pic']);
        }
    }
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM users WHERE id=?");
    $stmt->bind_param("i", $deleteId);
    $stmt->execute();
    $stmt->close();
    header("Location: members.php");
    exit();
}

/* ===== GET MEMBER FOR EDIT ===== */
$editData = null;
if(isset($_GET['edit']) && is_numeric($_GET['edit'])){
    $editId = intval($_GET['edit']);
    $stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $resultEdit = $stmt->get_result();
    if($resultEdit->num_rows > 0){
        $editData = $resultEdit->fetch_assoc();
    }
    $stmt->close();
}

/* ===== UPDATE MEMBER ===== */
if(isset($_POST['update_member'])){
    $id = $_POST['id'];
    $full_name = $_POST['full_name'];
    $email = $_POST['email'];
    $role = $_POST['role'];
    $old_pic = $_POST['old_pic'];

    $profile_pic = $old_pic;

    /* Upload New Image */
    if(!empty($_FILES['profile_pic']['name'])){
        $targetDir = "uploads/";
        if(!file_exists($targetDir)){
            mkdir($targetDir,0777,true);
        }
        $fileName = time()."_".basename($_FILES['profile_pic']['name']);
        $targetFile = $targetDir.$fileName;
        move_uploaded_file($_FILES['profile_pic']['tmp_name'],$targetFile);
        $profile_pic = $targetFile;

        /* Delete old picture */
        if(!empty($old_pic) && file_exists($old_pic)){
            unlink($old_pic);
        }
    }

    $stmt = $conn->prepare("UPDATE users SET full_name=?, email=?, role=?, profile_pic=? WHERE id=?");
    $stmt->bind_param("ssssi", $full_name, $email, $role, $profile_pic, $id);
    $stmt->execute();
    $stmt->close();

    header("Location: members.php");
    exit();
}

/* ===== STATUS UPDATE ===== */
if(isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])){
    $userId = $_SESSION['user_id'];
    $stmt = $conn->prepare("UPDATE users SET status='Active', last_seen=NOW() WHERE id=?");
    $stmt->bind_param("i",$userId);
    $stmt->execute();
    $stmt->close();
}

/* ===== AUTO OFFLINE ===== */
$conn->query("UPDATE users SET status='Offline' WHERE last_seen IS NOT NULL AND last_seen < NOW() - INTERVAL 2 MINUTE");

/* ===== FILTERS ===== */
$filterRole = $_GET['role'] ?? '';
$search = $_GET['search'] ?? '';

$sql = "SELECT * FROM users WHERE 1=1";
$params = [];
$types = "";

if(!empty($filterRole)){
    $sql .= " AND role=?";
    $params[] = $filterRole;
    $types .= "s";
}

if(!empty($search)){
    $sql .= " AND (email LIKE ? OR full_name LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $types .= "ss";
}

$stmt = $conn->prepare($sql);
if(!empty($params)){
    $stmt->bind_param($types,...$params);
}
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html>
<head>
<title>Members</title>
<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:Poppins,sans-serif;}
body{display:flex;background:#f2f2f2;}
.sidebar {width: 240px;height: 120vh;background: #e6e6e6;padding: 25px;display: flex;flex-direction: column;justify-content: flex-start;}
.sidebar .logo {text-align: center;margin-bottom: 25px;font-weight: 600;font-size: 22px; }
.sidebar ul {list-style: none;padding: 0;display: flex;flex-direction: column;gap: 20px; }
.sidebar ul li {margin: 0; }
.sidebar ul li a {display: flex;align-items: center;padding: 14px 16px;text-decoration: none;color: #333;border-radius: 10px;font-size: 16px;font-weight: 500;transition: background 0.3s, color 0.3s;gap: 10px;}
.sidebar ul li.active a {background: #d0d0d0;color: #1f6fd1;font-weight: 600;}
.sidebar ul li a:hover {background: #d9d9d9;color: #1f6fd1;}
.main{flex:1;}
.topbar{background:linear-gradient(to right,#3da1ff,#1f6fd1);padding:15px 30px;display:flex;justify-content:space-between;align-items:center;}
.btn {border: none;padding: 10px 20px;border-radius: 20px;cursor: pointer;font-size: 14px;text-decoration: none; display: inline-flex; align-items: center; justify-content: center; transition: background 0.3s, color 0.3s;}
.search-btn, #addModal .btn.search-btn {background: linear-gradient(135deg, #3da1ff, #1f6fd1);color: white;}
.search-btn:hover, #addModal .btn.search-btn:hover {background: linear-gradient(135deg, #1f6fd1, #3da1ff); }
.clear-btn, #addModal .btn.clear-btn {background: #e5e7eb;color: #333;}
.clear-btn:hover, #addModal .btn.clear-btn:hover {background: #d1d5db;}
.search {width: 280px;padding: 8px 15px;border-radius: 20px;border: 1px solid #ccc;outline: none;font-size: 14px;}
.search:focus {border-color: #1f6fd1;box-shadow: 0 0 5px rgba(31,111,209,0.4);}
.content{padding:30px;}
.transactions{background:white;padding:20px;border-radius:15px;box-shadow:0 4px 10px rgba(0,0,0,.05);}
table{width:100%;border-collapse:collapse;}
th{text-align:left;padding:10px;font-size:14px;border-bottom:1px solid #eee;}
td{padding:15px 10px;font-size:14px;border-bottom:1px solid #f0f0f0;}
.badge{padding:5px 12px;border-radius:15px;font-size:12px;}
.green{background:#c6f7d0;color:#0a7f2e;}
.red{background:#ffd6d6;color:#c70000;}
</style>
</head>
<body>

<!-- ADD MODAL -->
<div id="addModal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,.5);z-index:999;">
<div style="background:white;width:400px;padding:20px;border-radius:15px;margin:80px auto;">
<h3>Add Member</h3>
<form method="POST" enctype="multipart/form-data">
<input type="text" name="full_name" placeholder="Full Name" required style="width:100%;padding:8px;margin:8px 0">
<input type="email" name="email" placeholder="Email" required style="width:100%;padding:8px;margin:8px 0">
<label style="font-size:14px;color:#555">Profile Picture</label>
<center>
<img id="editPreviewAdd" src="img/default.png" style="width:120px;height:120px;border-radius:50%;object-fit:cover;border:3px solid #1f6fd1;margin:10px 0;cursor:pointer" onclick="document.getElementById('profile_pic_add').click()">
<input type="file" id="profile_pic_add" name="profile_pic" accept="image/*" style="display:none" onchange="previewAddImage(event)">
</center>
<select name="role" style="width:100%;padding:8px;margin:8px 0">
<option>User</option>
<option>Faculty</option>
<option>Staff</option>
</select>
<button name="add_member" class="btn search-btn">Save Member</button>
<button type="button" onclick="document.getElementById('addModal').style.display='none'" class="btn clear-btn">Close</button>
</form>
</div>
</div>

<!-- SIDEBAR -->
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
<li class="active"><a href="members.php">👥 Members</a></li>
<li><a href="account.php">👤 Accounts</a></li>
<li><a href="signin.php">🚪 Logout</a></li>
</ul>
</div>

<div class="main">
<div class="topbar">
<form method="GET" class="search-box">
<input type="text" name="search" class="search" placeholder="Search members..." value="<?= htmlspecialchars($search) ?>">
<button class="btn search-btn">Search</button>
<a href="members.php" class="btn clear-btn">Clear</a>
</form>
<button onclick="document.getElementById('addModal').style.display='block'" class="btn search-btn">+ Add Member</button>
</div>

<div class="content">
<h2>Members Management</h2>
<br>
<div>
<a href="members.php" class="btn clear-btn" style=" background: linear-gradient(135deg, #1f6fd1, #3da1ff); color:white">All</a>
<a href="members.php?role=Faculty" class="btn clear-btn">Faculty</a>
<a href="members.php?role=Staff" class="btn clear-btn">Staff</a>
</div>
<br>

<div class="transactions">
<table>
<thead>
<tr>
<th>#</th>
<th>Picture</th>
<th>Name</th>
<th>Email</th>
<th>Role</th>
<th>Status</th>
<th>Action</th>
</tr>
</thead>
<tbody>
<?php
$count=1;
while($row=$result->fetch_assoc()){
    $statusActive = ($row['status'] ?? '') === 'Active';
?>
<tr>
<td><?= $count++ ?></td>
<td>
<img src="<?= !empty($row['profile_pic']) ? $row['profile_pic'] : 'img/default.png' ?>" style="width:45px;height:45px;border-radius:50%;object-fit:cover;border:2px solid #1f6fd1;">
</td>
<td><?= htmlspecialchars($row['full_name']) ?></td>
<td><?= htmlspecialchars($row['email']) ?></td>
<td><?= htmlspecialchars($row['role']) ?></td>
<td>
<?php if($statusActive){ ?>
<span class="badge green">Active</span>
<?php } else { ?>
<span class="badge red">Offline</span>
<?php } ?>
</td>
<td>
<a href="users.php?id=<?= $row['id'] ?>" class="btn search-btn">View</a>
<a href="members.php?delete=<?= $row['id'] ?>" class="btn clear-btn" onclick="return confirm('Delete this user?')">Delete</a>
</td>
</tr>
<?php } ?>
</tbody>
</table>
</div>
</div>
</div>

<script>
function previewAddImage(event){
    if(event.target.files.length > 0){
        const reader = new FileReader();
        reader.onload = function(){ document.getElementById('editPreviewAdd').src = reader.result; }
        reader.readAsDataURL(event.target.files[0]);
    }
}
</script>
</body>
</html>