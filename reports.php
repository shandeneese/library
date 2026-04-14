<?php
session_start();
include "db.php";

/* AUTO UPDATE OVERDUE */
$conn->query("
UPDATE borrowings 
SET status='Overdue'
WHERE due_date < CURDATE() 
AND status='on Time'
");

/* GET SEARCH AND FILTER VALUES */
$search = $_GET['search'] ?? '';
$roleFilter = $_GET['role'] ?? '';

/* QUERY ALL BORROW RECORDS */
$query = "
SELECT 
    member_name,
    member_email,
    role,
    book_title,
    author,
    volume,
    borrow_date,
    due_date,
    status
FROM borrowings
WHERE status IN ('on Time','Overdue','Returned')
";

$params = [];
if(!empty($search)){
    $query .= " AND (member_name LIKE ? OR member_email LIKE ? OR book_title LIKE ? OR author LIKE ?)";
    $like = "%$search%";
    $params = [$like,$like,$like,$like];
}

if(!empty($roleFilter) && $roleFilter != 'All'){
    $query .= " AND role=?";
    $params[] = $roleFilter;
}

$query .= " ORDER BY borrow_date DESC";

$stmt = $conn->prepare($query);

if(!empty($params)){
    $types = str_repeat('s', count($params));
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Reports</title>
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
    display:flex;
    align-items:center;
    gap:10px;
    flex-wrap:wrap;
    color:white;
}
.topbar h2{margin:0;font-size:18px;flex:1;}
.search-container {
  display: flex;
  align-items: center;
  gap: 10px;
}

.search-container input {
  padding: 10px 15px;
  border-radius: 25px;
  border: 1px solid #ddd;
  outline: none;
  font-size: 14px;
  min-width: 280px;
  transition: 0.2s;
}

.search-container input:focus {
  border-color: #1f6fd1;
  box-shadow: 0 0 5px rgba(31,111,209,0.3);
}

.search-container button {
  padding: 10px 20px;
  border: none;
  border-radius: 25px;
  background: linear-gradient(135deg, #3da1ff, #1f6fd1);
  color: white;
  cursor: pointer;
  font-weight: 500;
  transition: 0.25s ease;
}

.search-container button:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 10px rgba(0,0,0,0.15);
}

.search-container .clear-btn {
  padding: 10px 20px;
  border-radius: 25px;
  background: #e5e7eb;
  color: #333;
  text-decoration: none;
  display: inline-block;
  font-weight: 500;
}

.search-container .clear-btn:hover {
  background: #cbd5e1;
}
.clear-btn{background:#e5e7eb;
}
.content{padding:30px;}
.filter {
  margin: 20px 0 15px 0;
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
}
.filter a {
  padding: 8px 15px;
  border-radius: 25px;
  text-decoration: none;
  font-size: 13px;
  font-weight: 500;
  display: inline-block;
  transition: 0.25s ease;
  cursor: pointer;
}

/* Default colors */
.filter a.active {
  background: linear-gradient(135deg, #3da1ff, #1f6fd1);
  color: white;
}

.filter a:not(.active) {
  background: #e5e7eb;
  color: #333;
}

.filter a:hover {
  background: #cbd5e1;
  color: #1f6fd1;
}
.table-box{background:white;padding:10px;border-radius:15px;box-shadow:0 4px 10px rgba(0,0,0,.05);}
table{width:100%;border-collapse:collapse;}
th{text-align:left;padding:12px;font-size:14px;color:#444;background:#f1f5fb;}
td{padding:15px 12px;font-size:14px;border-bottom:1px solid #f0f0f0;}
.badge{padding:5px 12px;border-radius:15px;font-size:12px;font-weight:500;}
.green{background:#c6f7d0;color:#0a7f2e;}
.orange{background:#ffe7c2;color:#d97706;}
.red{background:#ffd6d6;color:#c70000;}
</style>
</head>
<body>

<div class="sidebar">
<center>
<img src="img/logo.png" width="90" style="border-radius:50%;">
<h3 style="margin-top:10px;margin-bottom:20px;">Library System</h3>
</center>
<ul>
<li><a href="dashboard.php">📊 Dashboard</a></li>
<li><a href="rfid.php">📶 RFID Scan</a></li>
<li><a href="books.php">📚 Books</a></li>
<li><a href="borrowings.php">🔁 Borrowings</a></li>
<li class="active"><a href="reports.php">📑 Reports(Overdue)</a></li>
<li><a href="members.php">👥 Members</a></li>
<li><a href="account.php">👤 Accounts</a></li>
<li><a href="signin.php">🚪 Logout</a></li>
</ul>
</div>

<div class="main">
<div class="topbar">
  <form method="GET" class="search-container">
      <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search member, book or author...">
      <button type="submit">Search</button>
      <a href="reports.php" class="clear-btn">Clear</a>
  </form>
</div>


<div class="content">
<h2>Borrowing Overdue Reports</h2><br>

<div class="filter">
    <?php
    $roles = ['All','Student','Teacher'];
    foreach($roles as $role){
        $active = ($roleFilter==$role || ($role=='All' && empty($roleFilter))) ? 'active':'';
        echo "<a href='reports.php?role=$role' class='$active'>$role</a>";
    }
    ?>
</div>

<div class="table-box">
<table>
<thead>
<tr>
<th>#</th>
<th>Member Name</th>
<th>Email</th>
<th>Role</th>
<th>Book Title</th>
<th>Author</th>
<th>Volume</th>
<th>Borrow Date</th>
<th>Due Date</th>
<th>Days Left</th>
<th>Status</th>
<th>Payment</th>
</tr>
</thead>
<tbody>
<?php
$count = 1;
if($result && $result->num_rows > 0):
while($row = $result->fetch_assoc()):
$statusClass = "orange";
if($row['status']=="Returned") $statusClass="green";
elseif($row['status']=="on Time") $statusClass="orange";
elseif($row['status']=="Overdue") $statusClass="red";

$today = new DateTime();
$due = !empty($row['due_date']) ? new DateTime($row['due_date']) : null;
$daysLeft = "-";
$payment = "-";
if($due){
    $diff = $today->diff($due)->format("%r%a");
    $daysLeft = (int)$diff;
    $payment = ($daysLeft < 0) ? abs($daysLeft) * 10 . " PHP" : "0 PHP";
}
?>
<tr>
<td><?= $count++ ?></td>
<td><?= htmlspecialchars($row['member_name']) ?></td>
<td><?= htmlspecialchars($row['member_email']) ?></td>
<td><?= htmlspecialchars($row['role']) ?></td>
<td><?= htmlspecialchars($row['book_title']) ?></td>
<td><?= htmlspecialchars($row['author']) ?></td>
<td><?= htmlspecialchars($row['volume']) ?></td>
<td><?= !empty($row['borrow_date']) ? date("M d, Y", strtotime($row['borrow_date'])) : '-' ?></td>
<td><?= !empty($row['due_date']) ? date("M d, Y", strtotime($row['due_date'])) : '-' ?></td>
<td><?= $daysLeft ?></td>
<td><span class="badge <?= $statusClass ?>"><?= htmlspecialchars($row['status']) ?></span></td>
<td><?= $payment ?></td>
</tr>
<?php endwhile; else: ?>
<tr>
<td colspan="12" style="padding:20px;text-align:center;color:gray;">No records found</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>
</div>

</body>
</html>