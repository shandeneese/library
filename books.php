<?php
session_start();
include "db.php";

/* ===============================
   FUNCTION: FORMAT DATE SAFELY
================================= */
function formatDate($inputDate){
    if(!empty($inputDate)){
        $timestamp = strtotime($inputDate);
        if($timestamp){
            return date("Y-m-d", $timestamp);
        }
    }
    return NULL;
}


/* ===============================
   ADD BOOK
================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_book'])) {

$accession = trim($_POST['accession']);
$call_number = trim($_POST['call_number']);
$title = trim($_POST['title']);
$author = trim($_POST['author']);
$edition = trim($_POST['edition']);
$isbn = trim($_POST['isbn']);
$imprint = trim($_POST['imprint']);
$year = intval($_POST['year']);
$pages = intval($_POST['pages']);
$volume = intval($_POST['volume']);
$category = trim($_POST['category']);
$price = floatval($_POST['price']);
$source = trim($_POST['source']);

$status = "Available";

/* IMAGE */
$imageName = "book_placeholder.png";

if (!empty($_FILES['image']['name'])) {
    if (!is_dir("uploads")) {
        mkdir("uploads", 0777, true);
    }

    $imageName = time() . "_" . basename($_FILES['image']['name']);
    move_uploaded_file($_FILES['image']['tmp_name'], "uploads/" . $imageName);
}

/* INSERT */
$stmt = $conn->prepare("
INSERT INTO books
(accession, call_number, title, author, edition, isbn, imprint, year, pages, volume, category, price, source, status, image)
VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
");

$stmt->bind_param(
"sssssssiiisdsss",
$accession,
$call_number,
$title,
$author,
$edition,
$isbn,
$imprint,
$year,
$pages,
$volume,
$category,
$price,
$source,
$status,
$imageName
);

if(!$stmt->execute()){
    die("Insert Error: " . $stmt->error);
}

$stmt->close();
header("Location: books.php");
exit();
}
/* =========================
   BORROW BOOK SYSTEM (FIXED)
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['borrow_book'])) {

$email = trim($_POST['member_email']);
$name = trim($_POST['member_name']);
$role = trim($_POST['member_role']);
$receiver = trim($_POST['receiver']);

$title = trim($_POST['book_title']);
$author = trim($_POST['author']);
$accession = trim($_POST['accession']);
$call_number = trim($_POST['call_number']);
    $borrowVolume = intval($_POST['volume']);
    $borrowDate = $_POST['borrow_date'];
    $dueDate = $_POST['due_date'];

    if(empty($borrowDate) || empty($dueDate)){
        die("Invalid Date");
    }

    $check = $conn->prepare("
        SELECT id, volume, status
        FROM books
        WHERE title=? AND author=?
        LIMIT 1
    ");
    $check->bind_param("ss",$title,$author);
    $check->execute();
    $result = $check->get_result();
    $book = $result->fetch_assoc();

    if(!$book){
        die("Book not found");
    }

    $currentStock = intval($book['volume']);

    if($currentStock <= 0){
        die("Book is not available");
    }

    if($currentStock < $borrowVolume){
        die("Not enough stock");
    }

    /* UPDATE STOCK */
    $newStock = $currentStock - $borrowVolume;
    $newStatus = ($newStock > 0) ? "Available" : "Borrowed";

    $update = $conn->prepare("
    UPDATE books
    SET volume = volume - ?,
        status = CASE 
            WHEN volume - ? > 0 THEN 'Available'
            ELSE 'Borrowed'
        END
    WHERE id=?
");

$update->bind_param(
    "iii",
    $borrowVolume,
    $borrowVolume,
    $book['id']
);
$update->execute();

    /* INSERT BORROW RECORD WITH ROLE */

$stmt = $conn->prepare("
    INSERT INTO borrowings
    (Member_Email, Member_Name, Role, Receiver, Book_Title, Author, Accession, Call_Number, Volume, Borrow_Date, Due_Date)
    VALUES (?,?,?,?,?,?,?,?,?,?,?)
");

$stmt->bind_param(
    "ssssssssiss",
    $email,
    $name,
    $role,
    $receiver, 
    $title,
    $author,
    $accession,
    $call_number,
    $borrowVolume,
    $borrowDate,
    $dueDate
);
    $stmt->execute();

    header("Location: books.php");
    exit();
}

/* =========================
   UPDATE BOOK DETAILS (FIXED STATUS AUTO CALC)
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_book'])) {

$book_id = intval($_POST['book_id']);

$title = trim($_POST['title']);
$author = trim($_POST['author']);
$call_number = trim($_POST['call_number']);
$imprint = trim($_POST['imprint']);
$year = intval($_POST['year']);
$pages = intval($_POST['pages']);
$volume = intval($_POST['volume']);
$category = trim($_POST['category']);
$accession = $_POST['accession'];
$edition = $_POST['edition'];
$isbn = $_POST['isbn'];
$price = $_POST['price'];
$source = $_POST['source'];
$current_image = $_POST['current_image'];

/* ===== IMAGE UPDATE ===== */
$imageName = $current_image;

if (!empty($_FILES['image']['name'])) {

    if (!is_dir("uploads")) {
        mkdir("uploads", 0777, true);
    }

    $imageName = time() . "_" . basename($_FILES['image']['name']);

    move_uploaded_file(
        $_FILES['image']['tmp_name'],
        "uploads/" . $imageName
    );
}

/* ⭐ AUTO STATUS BASED ON STOCK */
$status = ($volume > 0) ? "Available" : "Borrowed";

/* ===== UPDATE QUERY ===== */
$stmt = $conn->prepare("
UPDATE books SET
accession=?,
title=?,
author=?,
call_number=?,
edition=?,
isbn=?,
imprint=?,
year=?,
pages=?,
volume=?,
category=?,
price=?,
source=?,
status=?,
image=?
WHERE id=?
");

$stmt->bind_param(
"sssssssiiisdsssi",
$accession,
$title,
$author,
$call_number,
$edition,
$isbn,
$imprint,
$year,
$pages,
$volume,
$category,
$price,
$source,
$status,
$imageName,
$book_id
);

if(!$stmt->execute()){
    die("Update Error: ".$stmt->error);
}

$stmt->close();

header("Location: books.php");
exit();
}
/* =========================
   DELETE BOOK (SAME PAGE)
========================= */
if (isset($_GET['delete_id'])) {

    $deleteId = $_GET['delete_id'];

    // Get image first
    $imgCheck = $conn->prepare("SELECT image FROM books WHERE id=?");
    $imgCheck->bind_param("i", $deleteId);
    $imgCheck->execute();
    $imgResult = $imgCheck->get_result()->fetch_assoc();

    if ($imgResult && !empty($imgResult['image']) && $imgResult['image'] != "book_placeholder.png") {
        $imagePath = "uploads/" . $imgResult['image'];
        if (file_exists($imagePath)) {
            unlink($imagePath); // delete image file
        }
    }

    // Delete book record
    $stmt = $conn->prepare("DELETE FROM books WHERE id=?");
    $stmt->bind_param("i", $deleteId);
    $stmt->execute();

    header("Location: books.php");
    exit();
}
/* =========================
   FILTER LOGIC (SECURE)
========================= */

$search   = $_GET['search']   ?? '';
$category = $_GET['category'] ?? '';
$status   = $_GET['status']   ?? '';

$sql = "SELECT * FROM books WHERE 1";
$params = [];
$types  = "";

if ($search !== "") {
    $sql .= " AND title LIKE ?";
    $params[] = "%$search%";
    $types .= "s";
}
if ($category !== "") {
    $sql .= " AND category = ?";
    $params[] = $category;
    $types .= "s";
}
if ($status !== "") {
    $sql .= " AND status = ?";
    $params[] = $status;
    $types .= "s";
}$year = $_GET['year'] ?? '';
$sort = $_GET['sort'] ?? 'newest';

if ($year !== "") {
    $sql .= " AND year = ?";    
    $params[] = $year;
    $types .= "i";
}

if ($sort === "oldest") {
    $sql .= " ORDER BY id ASC";
} else {
    $sql .= " ORDER BY id DESC";
}

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

/* =========================
   SUMMARY COUNTS
========================= */
$totalBooks = $conn->query("SELECT COUNT(*) total FROM books")->fetch_assoc()['total'];
$availableBooks = $conn->query("SELECT COUNT(*) total FROM books WHERE status='Available'")->fetch_assoc()['total'];
$borrowedBooks = $conn->query("SELECT COUNT(*) total FROM books WHERE status='Borrowed'")->fetch_assoc()['total'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Books | Library System</title>

<style>
    .action-btn{
padding:10px 18px;
border:none;
border-radius:12px;
font-weight:600;
cursor:pointer;
transition:.3s;
width:100%;
}

.edit-btn{
  background: linear-gradient(135deg, #3da1ff, #1f6fd1);
  color: white;
  box-shadow: 0 4px 10px rgba(0,0,0,0.1);
}

.borrow-btn{
background:#059669;
color:white;
}

.save-btn{
  background: linear-gradient(135deg, #3da1ff, #1f6fd1);
  color: white;
  box-shadow: 0 4px 10px rgba(0,0,0,0.1);
}

.cancel-btn{
background:#9ca3af;
color:white;
}

.delete-btn{
background:#dc2626;
color:white;
}

.action-btn:hover{
transform:translateY(-2px);
}
* * { box-sizing: border-box; font-family: 'Segoe UI', sans-serif; }
/* ===== GLOBAL ===== */
*{
    margin:0;
    padding:0;
    box-sizing:border-box;
    font-family:'Poppins', sans-serif;
}

body{
    background:#f1f5f9;
}

/* ===== LAYOUT ===== */
.layout{
    display:flex;
    min-height:100vh;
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
/* RFID Box */
.rfid-box{
    margin-top:30px;
    background:white;
    padding:15px;
    border-radius:12px;
    text-align:center;
    box-shadow:0 3px 10px rgba(0,0,0,0.1);
}

/* ===== MAIN CONTENT ===== */
.main {
    flex: 1;
    display: flex;
    flex-direction: column;
}

/* ===== TOPBAR HEADER ===== */
.header {
    width: 100%;
    position: sticky;
    top: 0;
    z-index: 100;
    padding: 15px 30px;
    background: linear-gradient(to right,#3da1ff,#1f6fd1);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

/* Search box */
.header input{
    width:280px;
    padding:8px 15px;
    border-radius:20px;
    border:none;
    outline:none;
}

/* Buttons */
.header button{
    border:none;
    padding:8px 18px;
    border-radius:20px;
    cursor:pointer;
    font-size:13px;
    transition:.3s;
}

.search-btn {
  background: linear-gradient(135deg, #3da1ff, #1f6fd1);
  color: white;
  box-shadow: 0 4px 10px rgba(0,0,0,0.1);
  border: none;
  border-radius: 20px;
  padding: 8px 18px;
  cursor: pointer;
  transition: all 0.3s ease;
}

.search-btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 15px rgba(0,0,0,0.2);
}

.clear-btn{
    background:#e5e7eb;
    color:#333;
}

/* RFID */
.rfid-box{
    margin-top:30px;
    background:white;
    padding:15px;
    border-radius:12px;
    text-align:center;
    box-shadow:0 3px 10px rgba(0,0,0,0.1);
}



.content-area {
    padding: 20px;
    flex: 1;
}

/* ===== SUMMARY CARDS ===== */
.summary{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
    gap:20px;
    margin-bottom:25px;
}

.summary div{
    background:white;
    padding:22px;
    border-radius:15px;
    box-shadow:0 3px 12px rgba(0,0,0,0.05);
}

/* ===== BOOK GRID ===== */
.book-grid{
    display:grid;
    grid-template-columns:repeat(auto-fill,minmax(320px,1fr));
    gap:20px;
}
.status-connected { color: #22c55e; font-weight: bold; }
.status-disconnected { color: #ef4444; font-weight: bold; }



/* Modal */
.modal {
    display: none;
    position: fixed;
    top: 0; left: 0;
    width: 100%; height: 100%;
    background: rgba(0,0,0,0.4);
    justify-content: center;
    align-items: center;
    z-index: 999;
}
.modal-content {
    width: 800px;
    max-width: 95%;
    padding:35px;
    border-radius:28px;
    background:#ffffff;
    position: relative; 
}

.modal-close {
    position: absolute;
    top: 15px;
    right: 20px;
    font-size: 22px;
    font-weight: bold;
    cursor: pointer;
    color: #ef4444;
}
.modal-close:hover { transform: scale(1.2); }

/* Modal form - left/right layout */
.modal-form {
    display: flex;
    gap: 20px;
}

/* LEFT column - landscape image */
.modal-left {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 10px;
}
.modal-left label {
    font-weight: bold;
    color: #2563eb;
}
.modal-left input[type="file"] {
    cursor: pointer;
}
.preview-box {
    width: 250px;
    height: 140px;
    border-radius: 12px;
    overflow: hidden;
    border: 2px dashed #3b82f6;
    cursor: pointer;
    transition: 0.3s;
}

.preview-box:hover {
    background: #f0f9ff;
    transform: scale(1.02);
}
.preview-box img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

/* RIGHT column - book info */
.modal-content {
    width: 1000px;
    max-width: 95%;
}

.modal-right {
    flex: 2;
    display: grid;
    grid-template-columns: 1fr 1fr; /* 2 columns */
    gap: 12px;
}

/* Full width fields */
.modal-right .full {
    grid-column: span 2;
}
.modal-right input,
.modal-right select,
.modal-right button[type="submit"] {
    padding: 10px 14px;
    border-radius: 12px;
    border: 1px solid #cbd5e1;
    font-size: 14px;
    outline: none;
    width: 100%;
    transition: 0.3s;
}
.modal-right input:focus,
.modal-right select:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 6px rgba(59,130,246,0.3);
}
.modal-right button[type="submit"] {
    background: linear-gradient(90deg,#3b82f6,#2563eb);
    color: #fff;
    font-weight: bold;
    border: none;
    cursor: pointer;
    margin-top: 5px;
}
.modal-right button[type="submit"]:hover {
    background: linear-gradient(90deg,#2563eb,#3b82f6);
    transform: translateY(-2px);
}

/* Animations */
@keyframes popIn { from {opacity:0; transform: scale(0.9);} to {opacity:1; transform:scale(1);} }
@keyframes fadeIn { from {opacity:0;} to {opacity:1;} }

/* Summary Cards */
.summary {
    display: grid;
    grid-template-columns: repeat(3,1fr);
    gap: 20px;
    margin-bottom: 25px;
}
.summary div {
    background: #dbeafe;
    padding: 20px;
    border-radius: 15px;
    animation: popIn 0.6s ease forwards;
}
.summary p {
    font-size: 26px;
    font-weight: bold;
}

/* Filter Bar */
.filters-bar {
    display: flex;
    gap: 15px;
    margin: 30px 0 25px 0; /* mas maluwag */
    padding-left: 10px; /* hindi dikit sa gilid */
}
.filters-bar select {
    padding: 8px 14px;
    border-radius: 10px;
    border: 1px solid #ccc;
    background: #fff;
    font-size: 13px;
}
.filters-bar .right {
    margin-left: auto;
}

/* Book Grid */
.book-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(275px, 1fr));
    gap: 20px; 
    padding: 15px 5px 40px 5px;
}

/* Book Card */
.book-card {
    background: #fff;
    border-radius: 14px;
    padding: 20px;
    margin-left:5px;
    display: flex;
    gap: 25px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    transition: 0.3s;
}
.book-card:hover {
    transform: translateY(-4px);
}

/* Book Image */
.book-card img {
    width: 80px;
    height: 110px;
    object-fit: cover;
    border-radius: 10px;
}

/* Book Info */
.book-info {
    flex: 1;
}
.book-info h4 {
    margin: 0;
    font-size: 15px;
}
.book-info p {
    font-size: 12px;
    color: #555;
    margin: 4px 0;
}

/* Tags */
.tag {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 11px;
    background: #e5e7eb;
    margin-right: 5px;
}

/* Status */
.status {
    font-size: 11px;
    padding: 5px 10px;
    border-radius: 12px;
    font-weight: bold;
}
.status.available {
    background: #bbf7d0;
    color: #166534;
}
.status.borrowed {
    background: #fecaca;
    color: #7f1d1d;
}

/* View Button */
.view-btn {
    background: #9ca3af;
    border: none;
    padding: 6px 14px;
    border-radius: 10px;
    font-size: 12px;
    cursor: pointer;
    margin-top: 8px;
}

/* Table */
.card {
    background: #fff;
    padding: 20px;
    border-radius: 15px;
}
table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
}
th {
    background: #3b82f6;
    color: #fff;
    padding: 10px;
    text-align: left;
}
td {
    padding: 10px;
    border-bottom: 1px solid #ddd;
}
.status-available { color: #22c55e; font-weight: bold; }
.status-borrowed { color: #ef4444; font-weight: bold; }

/* ===== VIEW BOOK MODAL - LANDSCAPE ===== */
.modal-body {
    display: flex;
    gap: 20px;
    margin-top: 10px;
}
.modal-img {
    flex: 1;
    text-align: center;
    min-width: 180px;
}
.modal-img img {
    width: 180px;
    height: 220px;
    object-fit: cover;
    border-radius: 10px;
}
.modal-info {
    flex: 2;
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 200px;
}
@media (max-width: 700px) {
    .modal-body {
        flex-direction: column;
        align-items: center;
    }
    .modal-info {
        width: 100%;
        text-align: center;
    }
}
.button-label{
    width:100%;
    font-size:13px;
    font-weight:600;
    color:#6b7280;
    margin-bottom:8px;
    padding-left:4px;
}
/* ===== PREMIUM DEFENSE VIEW PANEL ===== */

.library-view-panel{
    display:flex;
    gap:50px;

    background:white;
    padding:40px;

    border-radius:30px;

    box-shadow:
    0 35px 80px rgba(0,0,0,.15);

    position:relative;
    overflow:hidden;
    align-items:center;
}

/* Gradient Top Floating Line */
.library-view-panel::before{
    content:"";
    position:absolute;
    top:0;
    left:0;
    width:100%;
    height:7px;
    background:linear-gradient(90deg,#2563eb,#3b82f6,#60a5fa);
}

/* LEFT IMAGE (Floating style ⭐) */
.library-book-img{
    width:220px;
    height:350px;
    border-radius:26px;
    overflow:hidden;

    flex-shrink:0;

    box-shadow:
    0 20px 45px rgba(0,0,0,.2);
}

.library-book-img img{
    width:100%;
    height:100%;
    object-fit:cover;
    transition:.4s;
}

.library-book-img img:hover{
    transform:scale(1.05);
}
/* RIGHT CONTENT PANEL */
.library-book-info{
    flex:1;
    display:flex;
    flex-direction:column;
    justify-content:space-between;
    
}

/* Book Title */
.library-book-info h3{
    font-size:24px;
    font-weight:600;
    color:#111827;
    margin-bottom:15px;
}

/* Info Grid */
.book-meta{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:12px 30px;
    font-size:14px;
    color:#374151;
}

.book-meta div span{
    display:block;
    font-weight:600;
    color:#6b7280;
    font-size:12px;
    margin-bottom:3px;
}

/* Status Badge */
.status-badge{
    display:inline-block;
    padding:6px 14px;
    border-radius:20px;
    font-size:12px;
    font-weight:600;
    margin-top:15px;
}

.status-badge.available{
    background:#dcfce7;
    color:#166534;
}

.status-badge.borrowed{
    background:#fee2e2;
    color:#991b1b;
}

/* Buttons */
.modal-buttons{
    margin-top:25px;
    display:flex;
    gap:12px;
}

.modal-buttons button{
    padding:9px 20px;
    border-radius:10px;
    border:none;
    font-weight:600;
    cursor:pointer;
    transition:.3s;
}

#btnEdit{
  background: linear-gradient(135deg, #3da1ff, #1f6fd1);
  color: white;
  box-shadow: 0 4px 10px rgba(0,0,0,0.1);
}

#btnBorrow{
    background:#059669;
    color:white;
}

#btnDelete{
    background:#b91c1c;
    color:white;
}

.modal-buttons button:hover{
    transform:translateY(-2px);
}


#editMode{
    display:none;
    flex-direction:column;
    gap:15px;
    width:100%;
    margin-top:10px;
}

.edit-landscape-grid{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:15px;
    margin-top:10px;
}

#editMode input,
#editMode select{
    padding:12px;
    border-radius:10px;
    border:1px solid #e2e8f0;
    font-size:14px;
    transition:.3s;
}

#editMode input:focus,
#editMode select:focus{
    border-color:#2563eb;
    box-shadow:0 0 10px rgba(37,99,235,.2);
    outline:none;
}
#editButtons button[type="submit"]{
      background: linear-gradient(135deg, #3da1ff, #1f6fd1);
  color: white;
  box-shadow: 0 4px 10px rgba(0,0,0,0.1);
}

#btnCancelEdit{
    background:#9ca3af;
    color:white;
}

#btnDelete{
    background:#dc2626;
    color:white;
}
/* =============================
   BORROW MODAL PREMIUM DESIGN
============================= */

.borrow-panel{
    width:500px;
    border-radius:22px;
    background:white;
    padding:30px;
    animation: fadeIn .3s ease;
    box-shadow:0 25px 60px rgba(0,0,0,.2);
}

/* Header */
.borrow-header{
    text-align:center;
    margin-bottom:25px;
}

.borrow-header h2{
    color:#1e40af;
    margin-bottom:5px;
}

.borrow-header p{
    color:#6b7280;
    font-size:14px;
}

/* Grid Form */
.borrow-form-grid{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:15px;
}

/* Input Groups */
.input-group{
    display:flex;
    flex-direction:column;
    gap:6px;
}

.input-group label{
    font-size:13px;
    font-weight:600;
    color:#374151;
}

.input-group input{
    padding:12px;
    border-radius:12px;
    border:1px solid #e5e7eb;
    transition:.3s;
}
.input-group select {
    padding: 12px;
    border-radius: 12px;
    border: 1px solid #e5e7eb;
    font-size: 14px;
    outline: none;
    transition: 0.3s;
}

.input-group select:focus {
    border-color: #2563eb;
    box-shadow: 0 0 10px rgba(37, 99, 235, 0.2);
}
.input-group input:focus{
    border-color:#2563eb;
    outline:none;
    box-shadow:0 0 10px rgba(37,99,235,.2);
}

/* Buttons */
.borrow-buttons{
    margin-top:25px;
    display:flex;
    gap:12px;
}

.btn-confirm{
    flex:1;
    padding:12px;
    border:none;
    border-radius:12px;
     background: linear-gradient(135deg, #3da1ff, #1f6fd1); 
    color:white;
    font-weight:600;
    cursor:pointer;
    transition:.3s;
}

.btn-confirm:hover{
    transform:translateY(-2px);
}

.btn-cancel{
    flex:1;
    padding:12px;
    border:none;
    border-radius:12px;
    background:#e5e7eb;
    color:#374151;
    font-weight:600;
    cursor:pointer;
}

.btn-cancel:hover{
    background:#d1d5db;
}

/* Animation */
@keyframes fadeIn{
    from{
        opacity:0;
        transform:scale(.95);
    }
    to{
        opacity:1;
        transform:scale(1);
    }
}

/* Mobile */
@media(max-width:600px){
    .borrow-form-grid{
        grid-template-columns:1fr;
    }
}
</style>
</head>

<body>
<!-- BORROW MODAL -->
<div class="modal" id="borrowModal">
<div class="modal-content borrow-panel">

<div class="borrow-header">
<h2>📚 Borrow Book Confirmation</h2>
<p>Enter borrower information carefully</p>
</div>

<form method="POST">

<input type="hidden" name="borrow_book" value="1">

<div class="borrow-form-grid">

<div class="input-group">
<label>Member Name</label>
<input 
type="text"
name="member_name"
placeholder="Enter Full Name"
required>
</div>

<div class="input-group">
<label>Email Address</label>
<input 
type="email"
name="member_email"
placeholder="Enter Email Address"
required>
</div>

<div class="input-group">
<label>Book Title</label>
<input 
type="text"
name="book_title"
id="borrowBookTitle"
readonly
required>
</div>

<div class="input-group">
<label>Author</label>
<input 
type="text"
name="author"
id="borrowBookAuthor"
readonly
required>
</div>

<div class="input-group">
<label>Volume</label>
<input 
type="number"
name="volume"
id="borrowBookVolume"
readonly
required>
</div>

<div class="input-group">
<label>Borrow Date</label>
<input 
type="date"
name="borrow_date"
required>
</div>

<div class="input-group">
<label>Due Date</label>
<input 
type="date"
name="due_date"
required>
</div>
<div class="input-group">
    <label for="member_role">Role</label>
    <select name="member_role" id="member_role" required>
        <option value="" disabled selected>Select Role</option>
        <option value="Student">Student</option>
        <option value="Teacher">Teacher</option>
    </select>
</div>
<div class="input-group">
    <label>Accession Number</label>
    <input type="text" name="accession" id="borrowAccession" readonly required>
</div>

<div class="input-group">
    <label>Call Number</label>
    <input type="text" name="call_number" id="borrowCallNumber" readonly required>
</div>

<div class="input-group">
    <label>Receiver</label>
    <input type="text" name="receiver" placeholder="Enter Receiver Name" required>
</div>
</div>

<div class="borrow-buttons">
<button type="submit" class="btn-confirm">
Confirm Borrow
</button>

<button type="button" id="cancelBorrow" class="btn-cancel">
Cancel
</button>
</div>

</form>

</div>
</div>
<div class="layout">

<!-- ===== SIDEBAR ===== -->
<div class="sidebar">
<center>
<img src="img/logo.png" width="90">
<h3>Library System</h3>
</center>

<ul>
<li ><a href="dashboard.php">📊 Dashboard</a></li>
<li><a href="rfid.php">📶 RFID Scan</a></li>
<li class="active"><a href="books.php">📚 Books</a></li>
<li><a href="borrowings.php">🔁 Borrowings</a></li>
<li><a href="reports.php">📑 Reports</a></li>
<li><a href="members.php">👥 Members</a></li>
<li><a href="account.php">👤 Accounts</a></li>
<li><a href="signin.php">🚪 Logout</a></li>
</ul>


</div>

<!-- ===== MAIN CONTENT ===== -->
<div class="main">

    <div class="header" style="display:flex; justify-content:space-between; align-items:center; gap:15px;">

    <!-- LEFT: Search -->
    <form method="GET" style="display:flex; gap:10px; align-items:center;">
        <input 
            type="text" 
            name="search" 
            placeholder="Search book title..."
            value="<?= htmlspecialchars($search) ?>"
            style="padding:8px 14px;border-radius:20px;border:none;outline:none;"
        >
        <button type="submit" class="search-btn">
Search
</button>
    </form>

   <!-- RIGHT: Add Book -->
<button id="openModal" class="search-btn">
+ Add Book
</button>

<!-- ===== ADD BOOK MODAL ===== -->
<div class="modal" id="addBookModal">
    <div class="modal-content">
        <span class="modal-close" id="closeModal">&times;</span>
        <h3>Add New Book</h3>
        <form method="POST" enctype="multipart/form-data" style="display: flex; gap: 20px;">

            <!-- LEFT: Landscape Image Input -->
<div class="modal-left">
    <label for="bookImage">Book Image</label>

    <!-- Hidden file input -->
    <input type="file" name="image" id="bookImage" accept="image/*" required style="display:none;">

    <!-- Clickable preview box -->
    <div class="preview-box" id="previewBox">
        <img id="previewImg" src="book_placeholder.png" alt="Preview">
    </div>
</div>

            <!-- RIGHT: Book Info -->
                            <div class="modal-right">

    <input type="text" name="accession" placeholder="Accession Number" required>
    <input type="text" name="call_number" placeholder="Call Number" required>

    <input type="text" name="title" placeholder="Book Title" class="full" required>

    <input type="text" name="author" placeholder="Author" required>
    <input type="text" name="edition" placeholder="Edition" required>

    <input type="text" name="isbn" placeholder="ISBN" required>
    <input type="text" name="imprint" placeholder="Imprint" required>

    <input type="number" name="year" placeholder="Year" required>
    <input type="number" name="pages" placeholder="Pages" required>

    <input type="number" name="volume" placeholder="Volume" required>
    <input type="number" step="0.01" name="price" placeholder="Price" required>

    <input type="text" name="source" placeholder="Source" class="full" required>

    <select name="category" class="full" required>
        <option value="">Select Category</option>
        <option value="FICTION">FICTION</option>
        <option value="ACT">ACT</option>
        <option value="BSOA">BSOA</option>
        <option value="HMT">HMT</option>
        <option value="GEN ED">GEN ED</option>
        <option value="THESIS">THESIS</option>
        <option value="NEW BOOKS">NEW BOOKS</option>
        <option value="SHS">SHS</option>
    </select>

    <button type="submit" name="add_book" value="1" class="full">
        Add Book
    </button>

</div>

        </form>
    </div>
</div>

</div>
    <!-- Filters -->
<form method="GET" class="filters-bar">

<select name="category" onchange="this.form.submit()">
    <option value="">All Categories</option>
    <option value="FICTION" <?= $category=='FICTION'?'selected':'' ?>>FICTION</option>
    <option value="ACT" <?= $category=='ACT'?'selected':'' ?>>ACT</option>
    <option value="BSOA" <?= $category=='BSOA'?'selected':'' ?>>BSOA</option>
    <option value="HMT" <?= $category=='HMT'?'selected':'' ?>>HMT</option>
    <option value="GEN ED" <?= $category=='GEN ED'?'selected':'' ?>>GEN ED</option>
    <option value="THESIS" <?= $category=='THESIS'?'selected':'' ?>>THESIS</option>
    <option value="NEW BOOKS" <?= $category=='NEW BOOKS'?'selected':'' ?>>NEW BOOKS</option>
    <option value="SHS" <?= $category=='SHS'?'selected':'' ?>>SHS</option>
</select>

<select name="status" onchange="this.form.submit()">
    <option value="">All Status</option>
    <option value="Available" <?= $status=='Available'?'selected':'' ?>>Available</option>
    <option value="Borrowed" <?= $status=='Borrowed'?'selected':'' ?>>Borrowed</option>
</select>
<select name="year" onchange="this.form.submit()">
    <option value="">Year</option>

    <?php
    for($y = date("Y"); $y >= 2000; $y--){
        $selected = ($year == $y) ? "selected" : "";
        echo "<option value='$y' $selected>$y</option>";
    }
    ?>
</select>

<select name="sort" class="left" onchange="this.form.submit()">
    <option value="newest">Sort By: Newest</option>
    <option value="oldest" <?= ($_GET['sort'] ?? '')=='oldest'?'selected':'' ?>>Oldest</option>
</select>

</form>
<!-- BOOK GRID -->
<div class="book-grid">
<?php if($result->num_rows): while($row = $result->fetch_assoc()): ?>
    <div class="book-card">
        <img src="<?= !empty($row['image']) 
    ? 'uploads/'.htmlspecialchars($row['image']) 
    : 'book_placeholder.png' ?>" alt="Book">

        <div class="book-info">
            <h4><?= htmlspecialchars($row['title']) ?></h4>
            <p>by <?= htmlspecialchars($row['author']) ?></p>

            <span class="tag"><?= htmlspecialchars($row['category']) ?></span>

            <div style="margin-top:6px;">
                <span class="status <?= strtolower($row['status']) ?>">
                    <?= $row['status'] ?>
                </span>
            </div>

<button class="view-btn"
data-id="<?= $row['id'] ?>"
data-accession="<?= htmlspecialchars($row['accession']) ?>"
data-edition="<?= htmlspecialchars($row['edition']) ?>"
data-isbn="<?= htmlspecialchars($row['isbn']) ?>"
data-price="<?= $row['price'] ?>"
data-source="<?= htmlspecialchars($row['source']) ?>"
data-title="<?= htmlspecialchars($row['title']) ?>"
data-author="<?= htmlspecialchars($row['author']) ?>"
data-call_number="<?= htmlspecialchars($row['call_number']) ?>"
data-imprint="<?= htmlspecialchars($row['imprint']) ?>"
data-year="<?= $row['year'] ?>"
data-pages="<?= $row['pages'] ?>"
data-volume="<?= $row['volume'] ?>"
data-category="<?= htmlspecialchars($row['category']) ?>"
data-status="<?= htmlspecialchars($row['status']) ?>"
data-image="<?= !empty($row['image']) ? 'uploads/'.$row['image'] : 'book_placeholder.png' ?>">
View
</button>
        </div>
    </div>
<?php endwhile; else: ?>
    <p>No books found</p>
<?php endif; ?>
</div>

<!-- VIEW BOOK MODAL --><!-- VIEW BOOK MODAL -->
<div class="modal" id="viewBookModal">
    <div class="modal-content">

        <span class="modal-close" id="closeViewModal">&times;</span>
        <h3>Book Details</h3>

<div class="library-view-panel">

    <!-- LEFT BOOK COVER -->
    <div class="library-book-img">
        <img id="viewBookImg" src="img/jujuts.jpg">
    </div>


    <!-- RIGHT BOOK DETAILS -->
    <div class="library-book-info">

        <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="edit_book" value="1">
        <input type="hidden" name="book_id" id="editBookId">
        <input type="hidden" name="current_image" id="current_image">

                    <!-- VIEW MODE -->
        <div id="viewMode">

        <h3 id="viewTitle"></h3>

        <div class="book-meta">
<div>
<span>📘 Accession</span>
<div id="viewAccession"></div>
</div>

<div>
<span>📖 Edition</span>
<div id="viewEdition"></div>
</div>

<div>
<span>🔢 ISBN</span>
<div id="viewISBN"></div>
</div>

<div>
<span>💰 Price</span>
<div id="viewPrice"></div>
</div>

<div style="grid-column: span 2;">
<span>🏷 Source</span>
<div id="viewSource"></div>
</div>
        <div>
        <span>📌 Call Number</span>
        <div id="viewCallNumber"></div>
        </div>

        <div>
        <span>🧾 Imprint</span>
        <div id="viewImprint"></div>
        </div>

        <div>
        <span>📅 Year</span>
        <div id="viewYear"></div>
        </div>

        <div>
        <span>📄 Pages</span>
        <div id="viewPages"></div>
        </div>

        <div>
        <span>📚 Volume</span>
        <div id="viewVolume"></div>
        </div>

        <div>
        <span>👤 Author</span>
        <div id="viewAuthor"></div>
        </div>

        <div style="grid-column: span 2;">
        <span>🏷 Category</span>
        <div id="viewCategory"></div>
        </div>

        </div>

        <div style="margin-top:20px;">
        <span id="viewStatus" class="status-badge"></span>
        </div>

        </div>

            <!-- EDIT MODE (unchanged structure) -->
            <div id="editMode">

<div class="edit-landscape-grid">
<input name="accession" id="editAccession" placeholder="Accession">
<input name="edition" id="editEdition" placeholder="Edition">
<input name="isbn" id="editISBN" placeholder="ISBN">
<input name="price" id="editPrice" type="number" step="0.01" placeholder="Price">
<input name="source" id="editSource" placeholder="Source">
<input name="title" id="editTitle" placeholder="Book Title">
<input name="author" id="editAuthor" placeholder="Author">

<input name="call_number" id="editCallNumber" placeholder="Call Number">
<input name="imprint" id="editImprint" placeholder="Imprint">

<input name="year" id="editYear" type="number" placeholder="Year">
<input name="pages" id="editPages" type="number" placeholder="Pages">

<input name="volume" id="editVolume" type="number" placeholder="Volume">

<select name="category" id="editCategory">
<option>FICTION</option>
<option>ACT</option>
<option>BSOA</option>
<option>HMT</option>
<option>GEN ED</option>
<option>THESIS</option>
<option>NEW BOOKS</option>
<option>SHS</option>
</select>

</div>

</div>

            <!-- BUTTONS -->
<div class="modal-buttons">

<!-- LABEL -->
<div class="button-label">
📌 Book Actions
</div>

<div id="viewButtons" style="display:flex; gap:12px; width:100%;">

<button type="button" id="btnEdit" class="action-btn edit-btn">
✏ Edit Book
</button>

<button type="button" id="btnBorrow" class="action-btn borrow-btn">
📚 Borrow Book
</button>

</div>

<div id="editButtons" style="display:none; gap:12px; width:100%;">

<button type="submit" name="edit_book" class="action-btn save-btn">
💾 Save Changes
</button>

<button type="button" id="btnCancelEdit" class="action-btn cancel-btn">
❌ Cancel
</button>

<button type="button" id="btnDelete" class="action-btn delete-btn">
🗑 Delete Book
</button>

</div>

</div>

        </form>

    </div>

</div>

<script>
document.addEventListener("DOMContentLoaded", function(){

/* =========================
   ADD BOOK MODAL
========================= */
const addModal = document.getElementById("addBookModal");
const openModalBtn = document.getElementById("openModal");
const closeModalBtn = document.getElementById("closeModal");

if(openModalBtn){
    openModalBtn.onclick = function(){
        addModal.style.display = "flex";
    }
}

if(closeModalBtn){
    closeModalBtn.onclick = function(){
        addModal.style.display = "none";
    }
}

/* =========================
   IMAGE PREVIEW (ADD BOOK)
========================= */
const previewBox = document.getElementById("previewBox");
const bookImageInput = document.getElementById("bookImage");
const previewImg = document.getElementById("previewImg");

if(previewBox && bookImageInput){

    previewBox.addEventListener("click", function(){
        bookImageInput.click();
    });

    bookImageInput.addEventListener("change", function(){
        if(this.files && this.files[0]){
            const reader = new FileReader();
            reader.onload = function(e){
                previewImg.src = e.target.result;
            };
            reader.readAsDataURL(this.files[0]);
        }
    });
}

/* =========================
   VIEW MODAL
========================= */
const viewModal = document.getElementById("viewBookModal");
const closeViewModal = document.getElementById("closeViewModal");
const borrowModal = document.getElementById("borrowModal");

/* VIEW BOOK BUTTON */
document.querySelectorAll(".view-btn").forEach(btn=>{
btn.addEventListener("click", function(){

viewModal.style.display="flex";

/* BASIC INFO */
document.getElementById("viewAccession").textContent = this.dataset.accession;
document.getElementById("viewEdition").textContent = this.dataset.edition;
document.getElementById("viewISBN").textContent = this.dataset.isbn;
document.getElementById("viewPrice").textContent = this.dataset.price;
document.getElementById("viewSource").textContent = this.dataset.source;
document.getElementById("viewTitle").textContent = this.dataset.title;
document.getElementById("viewAuthor").textContent = this.dataset.author;
document.getElementById("viewCallNumber").textContent = this.dataset.call_number;
document.getElementById("viewImprint").textContent = this.dataset.imprint;
document.getElementById("viewYear").textContent = this.dataset.year || "N/A";
document.getElementById("viewPages").textContent = this.dataset.pages;
document.getElementById("viewVolume").textContent = this.dataset.volume;
document.getElementById("viewCategory").textContent = this.dataset.category;

/* STATUS */
const statusEl = document.getElementById("viewStatus");

statusEl.textContent = this.dataset.status;

statusEl.className =
"status-badge " +
(this.dataset.status === "Available" ? "available" : "borrowed");

/* IMAGE */
document.getElementById("viewBookImg").src = this.dataset.image;

/* EDIT STORAGE */
document.getElementById("editBookId").value = this.dataset.id;
document.getElementById("current_image").value =
this.dataset.image.replace("uploads/","");

});
});

/* CLOSE VIEW MODAL */
if(closeViewModal){
closeViewModal.onclick = function(){
viewModal.style.display="none";
}
}

/* =========================
   EDIT MODE TOGGLE
========================= */
const btnEdit = document.getElementById("btnEdit");
const btnCancelEdit = document.getElementById("btnCancelEdit");

const viewMode = document.getElementById("viewMode");
const editMode = document.getElementById("editMode");
const viewButtons = document.getElementById("viewButtons");
const editButtons = document.getElementById("editButtons");

if(btnEdit){
btnEdit.onclick = function(){

viewMode.style.display="none";

/* Use flex column instead of grid to preserve design */
editMode.style.display="flex";

viewButtons.style.display="none";
editButtons.style.display="flex";

document.getElementById("borrowAccession").value =
document.getElementById("viewAccession").textContent;

document.getElementById("borrowCallNumber").value =
document.getElementById("viewCallNumber").textContent;
document.getElementById("editAccession").value =
document.getElementById("viewAccession").textContent;

document.getElementById("editEdition").value =
document.getElementById("viewEdition").textContent;

document.getElementById("editISBN").value =
document.getElementById("viewISBN").textContent;

document.getElementById("editPrice").value =
document.getElementById("viewPrice").textContent;

document.getElementById("editSource").value =
document.getElementById("viewSource").textContent;
document.getElementById("editTitle").value =
document.getElementById("viewTitle").textContent;

document.getElementById("editAuthor").value =
document.getElementById("viewAuthor").textContent;

document.getElementById("editCallNumber").value =
document.getElementById("viewCallNumber").textContent;

document.getElementById("editImprint").value =
document.getElementById("viewImprint").textContent;

const yearValue = document.getElementById("viewYear").textContent.trim();

document.getElementById("editYear").value = yearValue !== "" ? yearValue : "";

document.getElementById("editPages").value =
document.getElementById("viewPages").textContent;

document.getElementById("editVolume").value =
document.getElementById("viewVolume").textContent;

let cat = document.getElementById("viewCategory").textContent.trim();
document.getElementById("editCategory").value = cat;

}
}

if(btnCancelEdit){
btnCancelEdit.onclick = function(){
viewMode.style.display="block";
editMode.style.display="none";
viewButtons.style.display="flex";
editButtons.style.display="none";
}
}

/* =========================
   BORROW MODAL (USER CAN INPUT VOLUME)
========================= */
const btnBorrow = document.getElementById("btnBorrow");
const cancelBorrow = document.getElementById("cancelBorrow");

if(btnBorrow){
btnBorrow.onclick = function(){

viewModal.style.display = "none";
borrowModal.style.display = "flex";

/* PREFILL BOOK INFO */
document.getElementById("borrowBookTitle").value =
document.getElementById("viewTitle").textContent;

document.getElementById("borrowBookAuthor").value =
document.getElementById("viewAuthor").textContent;

/* ✅ ADD THIS (FIX) */
document.getElementById("borrowAccession").value =
document.getElementById("viewAccession").textContent;

document.getElementById("borrowCallNumber").value =
document.getElementById("viewCallNumber").textContent;

/* volume editable */
document.getElementById("borrowBookVolume").removeAttribute("readonly");

}
}

if(cancelBorrow){
cancelBorrow.onclick = function(){
borrowModal.style.display="none";
}
}

/* =========================
   DELETE BOOK
========================= */
const btnDelete = document.getElementById("btnDelete");

if(btnDelete){
btnDelete.onclick = function(){
if(confirm("Delete this book permanently?")){
viewModal.style.display = "none";

window.location.href =
"books.php?delete_id=" +
document.getElementById("editBookId").value;
}
}
}


window.onclick = function(e){

if(e.target===addModal) addModal.style.display="none";
if(e.target===viewModal) viewModal.style.display="none";
if(e.target===borrowModal) borrowModal.style.display="none";

}

});
</script>
</body>
</html>