<?php
session_start();
include "db.php";

/* Update user status if logged in */
if(isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])){

$stmt = $conn->prepare("
UPDATE users 
SET status='offline' 
WHERE id=?
");

$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();

}

/* Clear session */
$_SESSION = [];
session_unset();
session_destroy();

/* Redirect to login page */
header("Location: signin.php");
exit();
?>