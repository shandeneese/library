<?php
session_start();
include "db.php";
require_once "send_mail.php";

header('Content-Type: application/json');

if(isset($_POST['id'], $_POST['action']) && is_numeric($_POST['id'])){
    $id = intval($_POST['id']);
    $action = $_POST['action'];

    if($action === 'approve'){
        $stmt = $conn->prepare("UPDATE users SET status='Active' WHERE id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();

        // Send welcome email
        $stmt_email = $conn->prepare("SELECT email, full_name FROM users WHERE id=?");
        $stmt_email->bind_param("i", $id);
        $stmt_email->execute();
        $res_email = $stmt_email->get_result()->fetch_assoc();
        $stmt_email->close();

        sendWelcomeEmail($res_email['email'], $res_email['full_name']);

        echo json_encode(['status'=>'Active']);
        exit();
    }

    if($action === 'reject'){
        $stmt = $conn->prepare("UPDATE users SET status='Rejected' WHERE id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();

        echo json_encode(['status'=>'Rejected']);
        exit();
    }
}

echo json_encode(['status'=>false, 'msg'=>'Invalid request']);
exit();
?>