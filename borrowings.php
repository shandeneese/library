<?php
session_start();
include "db.php";

/* ===== ROLE FILTER ===== */
$role_filter = $_GET['role'] ?? '';

if(isset($_GET['toggle']) && is_numeric($_GET['toggle'])){
    $id = intval($_GET['toggle']);

    $stmt = $conn->prepare("SELECT status, due_date, accession, volume FROM borrowings WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if($data){
        $current = $data['status'];
        $due = $data['due_date'];
        $accession = $data['accession'];
        $borrowed_volume = (int)$data['volume'];
        $today = date("Y-m-d");

        if($current == "Returned"){
            // 👉 BORROW AGAIN
            $new_status = ($due < $today) ? "Overdue" : "On Time";

            // ❗ CHECK STOCK FIRST
            $check = $conn->prepare("SELECT volume FROM books WHERE accession=?");
            $check->bind_param("s", $accession);
            $check->execute();
            $book = $check->get_result()->fetch_assoc();
            $check->close();

            if($book && $book['volume'] >= $borrowed_volume){
                $stmt2 = $conn->prepare("UPDATE books SET volume = volume - ? WHERE accession=?");
                $stmt2->bind_param("is", $borrowed_volume, $accession);
                $stmt2->execute();
                $stmt2->close();
            } else {
                // ❌ prevent negative
                header("Location: borrowings.php?error=nostock");
                exit();
            }

        } else {
            // 👉 RETURN
            $new_status = "Returned";

            // 👉 RETURN
$new_status = "Returned";

/* ADD BACK STOCK */
$stmt2 = $conn->prepare("UPDATE books SET volume = volume + ? WHERE accession=?");
$stmt2->bind_param("is", $borrowed_volume, $accession);
$stmt2->execute();
$stmt2->close();

/* ✅ AUTO UPDATE STATUS */
$updateStatus = $conn->prepare("
    UPDATE books 
    SET status = CASE 
        WHEN volume > 0 THEN 'Available'
        ELSE 'Borrowed'
    END
    WHERE accession=?
");
$updateStatus->bind_param("s", $accession);
$updateStatus->execute();
$updateStatus->close();
        }

        $stmt = $conn->prepare("UPDATE borrowings SET status=? WHERE id=?");
        $stmt->bind_param("si", $new_status, $id);
        $stmt->execute();
        $stmt->close();
    }

    header("Location: borrowings.php");
    exit();
}

/* ===== ADD NEW BORROWING ===== */
if(isset($_POST['add'])){
    $member_email = $_POST['member_email'];
    $member_name = $_POST['member_name'];
    $role = $_POST['role'];
    $receiver = $_SESSION['email'];
    $book_title = $_POST['book_title'];
    $author = $_POST['author'];
    $volume = intval($_POST['volume']);
    $accession = $_POST['accession'] ?? '';
$call_number = $_POST['call_number'] ?? '';

if(empty($accession) || empty($call_number)){
    die("Accession and Call Number are required.");
}
    $borrow_date = $_POST['borrow_date'];
    $due = $_POST['due'];

    $today = date("Y-m-d");
    $status = ($due < $today) ? "Overdue" : "On Time";

    $stmt = $conn->prepare("
        INSERT INTO borrowings
        (member_email, member_name, role, receiver, book_title, author, accession, call_number, volume, borrow_date, due_date, status)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
    ");
    $stmt->bind_param(
        "ssssssssisss",
        $member_email,
        $member_name,
        $role,
        $receiver,
        $book_title,
        $author,
        $accession,
        $call_number,
        $volume,
        $borrow_date,
        $due,
        $status
    );
    $stmt->execute();
    $stmt->close();

    // Decrease stock in books table
    $stmt2 = $conn->prepare("UPDATE books SET volume = volume - ? WHERE accession=?");
    $stmt2->bind_param("is", $volume, $accession);
    $stmt2->execute();
    $stmt2->close();

    header("Location: borrowings.php");
    exit();
}

/* ===== UPDATE BORROWING ===== */
if(isset($_POST['update'])){
    $id = $_POST['id'];
    $member_email = $_POST['member_email'];
    $member_name = $_POST['member_name'];
    $role = $_POST['role'];
    $receiver = $_POST['receiver'];
    $book_title = $_POST['book_title'];
    $author = $_POST['author'];
    $volume = intval($_POST['volume']);
    $accession = $_POST['accession'];
    $call_number = $_POST['call_number'];
    $borrow_date = $_POST['borrow_date'];
    $due = $_POST['due'];

    $today = date("Y-m-d");
    $status = ($due < $today) ? "Overdue" : "On Time";

    $stmt = $conn->prepare("
        UPDATE borrowings
        SET member_email=?, member_name=?, role=?, receiver=?, book_title=?, author=?, accession=?, call_number=?, volume=?, borrow_date=?, due_date=?, status=?
        WHERE id=?
    ");
    $stmt->bind_param(
        "ssssssssisssi",
        $member_email,
        $member_name,
        $role,
        $receiver,
        $book_title,
        $author,
        $accession,
        $call_number,
        $volume,
        $borrow_date,
        $due,
        $status,
        $id
    );
    $stmt->execute();
    $stmt->close();

    header("Location: borrowings.php");
    exit();
}

/* ===== SEARCH + ROLE FILTER ===== */
$search = $_GET['search'] ?? '';
$query = "SELECT * FROM borrowings WHERE 1";
$params = [];
$types = "";

if(!empty($search)){
    $query .= " AND (member_email LIKE ? OR member_name LIKE ? OR book_title LIKE ?)";
    $like = "%".$search."%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "sss";
}

if(!empty($role_filter)){
    $query .= " AND role=?";
    $params[] = $role_filter;
    $types .= "s";
}

$query .= " ORDER BY id DESC";
$stmt = $conn->prepare($query);
if(!empty($params)){
    $stmt->bind_param($types,...$params);
}
$stmt->execute();
$result = $stmt->get_result();

/* ===== LOAD EDIT DATA ===== */
$editData = null;
if(isset($_GET['id']) && is_numeric($_GET['id'])){
    $id = intval($_GET['id']);
    $stmt = $conn->prepare("SELECT * FROM borrowings WHERE id=?");
    $stmt->bind_param("i",$id);
    $stmt->execute();
    $editData = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Borrowings</title>

<style>
*{
margin:0;
padding:0;
box-sizing:border-box;
font-family: Poppins,sans-serif;
}

body{
display:flex;
background:#f2f2f2;
}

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
justify-content:space-between;
align-items:center;
}

.search{
width:280px;
padding:8px 15px;
border-radius:20px;
border:none;
}

.btn {
  border: none;
  padding: 10px 20px;
  border-radius: 25px;
  cursor: pointer;
  font-size: 13px;
  font-weight: 500;
  text-decoration: none; /* no underline */
  display: inline-block;
  transition: 0.25s ease;
}

.search-btn {
  background: linear-gradient(135deg, #3da1ff, #1f6fd1);
  color: white;
  box-shadow: 0 4px 10px rgba(0,0,0,0.1);
}

.search-btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 15px rgba(0,0,0,0.15);
}

.clear-btn {
  background: #eef2f7;
  color: #333;
}

.clear-btn:hover {
  background: #e2e8f0;
}

.content{padding:30px;}

.transactions{
background:white;
padding:4px;
border-radius:12px;
box-shadow:0 4px 10px rgba(0,0,0,.05);
}

.filter{
margin-bottom:15px;
}

.filter a {
  padding: 8px 15px;
  border-radius: 20px;
  text-decoration: none; /* remove underline */
  margin-right: 10px;
  font-size: 13px;
  display: inline-block;
  transition: 0.25s ease;
}

table{
width:100%;
border-collapse:collapse;
}

th{
text-align:left;
padding:10px;
border-bottom:1px solid #eee;
}

td{
padding:15px 10px;
border-bottom:1px solid #f0f0f0;
}

.badge{
padding:5px 12px;
border-radius:15px;
font-size:12px;
}

.green{background:#c6f7d0;color:#0a7f2e;}
.red{background:#ffd6d6;color:#c70000;}
.orange{background:#fff4cc;color:#d48806;}

.modal{
display:none;
position:fixed;
top:0;
left:0;
width:100%;
height:100%;
background:rgba(0,0,0,.4);
justify-content:center;
align-items:center;
}

.modal-box{
    background:white;
    padding:30px;
    width:700px; /* ⭐ mas wide */
    max-width:95%;
    border-radius:20px;
}

/* ⭐ NEW GRID LAYOUT */
.form-grid{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:15px;
}

/* full width fields */
.full{
    grid-column: span 2;
}

.modal-box input,
.modal-box select{
width:100%;
padding:10px;
border-radius:8px;
border:1px solid #ddd;
}

.modal-buttons{
display:flex;
justify-content:space-between;
margin-top:15px;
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
<li><a href="rfid.php">📶 RFID Scan</a></li>
<li><a href="books.php">📚 Books</a></li>
<li class="active"><a href="borrowings.php">🔁 Borrowings</a></li>
<li><a href="reports.php">📑 Reports</a></li>
<li><a href="members.php">👥 Members</a></li>
<li><a href="account.php">👤 Accounts</a></li>
<li><a href="signin.php">🚪 Logout</a></li>
</ul>

</div>

<div class="main">

<div class="topbar">

<form method="GET" style="display:flex;gap:10px;">
<input type="text" name="search" class="search"
placeholder="Search..."
value="<?= htmlspecialchars($search) ?>">
<button class="btn search-btn">Search</button>
<a href="borrowings.php" class="btn clear-btn">Clear</a>
</form>



</div>

<div class="content">

<h2>Borrowings </h2>
<br>
<div class="filter" style="display:flex; gap:10px; margin-bottom:15px;">
  <a href="borrowings.php" class="btn search-btn">All</a>
  <a href="borrowings.php?role=Teacher" class="btn clear-btn">Teacher</a>
  <a href="borrowings.php?role=Student" class="btn clear-btn">Student</a>
</div>

<div class="transactions">

<table>

<tr>
<th>Email</th>
<th>Name</th>
<th>Role</th>
<th>Receiver</th>
<th>Book Title</th>
<th>Author</th>
<th>Volume</th>
<th>Borrow Date</th>
<th>Due Date</th>
<th>Status</th>
<th>Action</th>
</tr>

<?php
if($result->num_rows>0){

while($row=$result->fetch_assoc()){

if($row['status']=="Returned"){
$status="<span class='badge green'>Return</span>";
}
elseif($row['status']=="Overdue"){
$status="<span class='badge red'>Overdue</span>";
}
else{
$status="<span class='badge orange'>On Time</span>";
}
?>

<tr>

<td><?= htmlspecialchars($row['member_email']) ?></td>
<td><?= htmlspecialchars($row['member_name']) ?></td>
<td><?= htmlspecialchars($row['role']) ?></td>
<td><?= htmlspecialchars($row['receiver']) ?></td>
<td><?= htmlspecialchars($row['book_title']) ?></td>
<td><?= htmlspecialchars($row['author']) ?></td>
<td><?= htmlspecialchars($row['volume']) ?></td>
<td><?= date("M d, Y",strtotime($row['borrow_date'])) ?></td>
<td><?= date("M d, Y",strtotime($row['due_date'])) ?></td>
<td><?= $status ?></td>

<td>

<a href="borrowings.php?id=<?= $row['id'] ?>" class="btn search-btn">Edit</a>

<a href="borrowings.php?toggle=<?= $row['id'] ?>" class="btn clear-btn">
<?= $row['status']=="Returned" ? "Borrow" : "Return" ?>
</a>

</td>

</tr>

<?php
}

}else{

echo "<tr><td colspan='10'>No borrowings found.</td></tr>";

}
?>

</table>

</div>
</div>
</div>

<!-- MODAL -->

<div class="modal" id="modal" style="display:<?= $editData ? 'flex':'none' ?>">

<div class="modal-box">

<form method="POST">

<input type="hidden" name="id" value="<?= $editData['id'] ?? '' ?>">

<div class="form-grid">

<div class="form-group">
<label>Member Email</label>
<input type="email" name="member_email" value="<?= $editData['member_email'] ?? '' ?>" required>
</div>

<div class="form-group">
<label>Member Name</label>
<input type="text" name="member_name" value="<?= $editData['member_name'] ?? '' ?>" required>
</div>

<div class="form-group">
<label>Role</label>
<select name="role" required>
<option value="Teacher">Teacher</option>
<option value="Student">Student</option>
</select>
</div>

<div class="form-group">
<label>Receiver</label>
<input type="text" name="receiver" value="<?= $editData['receiver'] ?? '' ?>" required>
</div>

<div class="form-group full">
<label>Book Title</label>
<input type="text" name="book_title" value="<?= $editData['book_title'] ?? '' ?>" required>
</div>

<div class="form-group">
<label>Author</label>
<input type="text" name="author" value="<?= $editData['author'] ?? '' ?>" required>
</div>

<div class="form-group">
<label>Volume</label>
<input type="number" name="volume" value="<?= $editData['volume'] ?? '' ?>">
</div>

<div class="form-group">
<label>Accession</label>
<input type="text" name="accession" value="<?= $editData['accession'] ?? '' ?>" required>
</div>

<div class="form-group">
<label>Call Number</label>
<input type="text" name="call_number" value="<?= $editData['call_number'] ?? '' ?>" required>
</div>

<div class="form-group">
<label>Borrow Date</label>
<input type="date" name="borrow_date" value="<?= $editData['borrow_date'] ?? '' ?>" required>
</div>

<div class="form-group">
<label>Due Date</label>
<input type="date" name="due" value="<?= $editData['due_date'] ?? '' ?>" required>
</div>

</div>

<div class="modal-buttons">

<?php if($editData){ ?>
<button type="submit" name="update" class="btn search-btn">Update</button>
<?php }else{ ?>
<button type="submit" name="add" class="btn search-btn">Save Borrowing</button>
<?php } ?>

<button type="button" onclick="closeModal()" class="btn clear-btn">Cancel</button>

</div>

</form>

</div>
</div>

<script>

function openModal(){
document.getElementById("modal").style.display="flex";
}

function closeModal(){
document.getElementById("modal").style.display="none";
}

window.onclick=function(e){
if(e.target==document.getElementById("modal")){
closeModal();
}
}

</script>

</body>
</html>