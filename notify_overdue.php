<?php
session_start();
include "send_mail.php";
include "db.php";

if(!isset($_POST['borrow_id'])) {
    echo json_encode(['ok'=>false, 'error'=>'No borrow ID provided']);
    exit;
}

$borrowId = (int)$_POST['borrow_id'];

$q = $conn->prepare("
    SELECT member_name, member_email, book_title, due_date
    FROM borrowings
    WHERE id=?
");
$q->bind_param("i", $borrowId);
$q->execute();
$result = $q->get_result();

if($result->num_rows === 0){
    echo json_encode(['ok'=>false, 'error'=>'Record not found']);
    exit;
}

$row = $result->fetch_assoc();
$dueDate = new DateTime($row['due_date']);
$today = new DateTime(date("Y-m-d"));
$daysOverdue = $today->diff($dueDate)->days;
$penalty = $daysOverdue * 10;

// send email
$send = sendOverdueEmail(
    $row['member_email'],
    $row['member_name'],
    $row['book_title'],
    $row['due_date'],
    $daysOverdue,
    $penalty
);

if($send['ok']){
    echo json_encode(['ok'=>true]);
} else {
    echo json_encode(['ok'=>false,'error'=>$send['error'] ?? 'Unknown error']);
}