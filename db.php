<?php
$host = "localhost";      // usually localhost
$user = "root";           // default XAMPP username
$pass = "";               // default XAMPP password is empty
$db   = "library";   // your database name

$conn = new mysqli("localhost", "root", "", "library", 3307);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Optional: Set charset
$conn->set_charset("utf8"); 


date_default_timezone_set("Asia/Manila");

if(function_exists('sendOverdueEmail')){

    $today = date("Y-m-d");

    $sql = "
    SELECT *
    FROM borrowings
    WHERE due_date < ?
    AND overdue_notified = 0
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $today);
    $stmt->execute();
    $result = $stmt->get_result();

    while($row = $result->fetch_assoc()){

        $dueDate = new DateTime($row['due_date']);
        $todayDate = new DateTime($today);

        // Calculate overdue days
        $daysOverdue = $todayDate->diff($dueDate)->days;
        $penalty = $daysOverdue * 10;

        // Send overdue email
        $send = sendOverdueEmail(
            $row['member_email'],   // updated column
            $row['member_name'],    // updated column
            $row['book_title'],     // updated column
            $row['due_date'],
            $daysOverdue,
            $penalty
        );

        // Mark as notified if email sent successfully
        if($send['ok']){
            $update = $conn->prepare("
                UPDATE borrowings 
                SET overdue_notified = 1
                WHERE id = ?
            ");
            $update->bind_param("i", $row['id']);
            $update->execute();
        }
    }
}
?>