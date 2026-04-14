<?php
session_start();
include "db.php"; // database connection
require_once "send_mail.php"; // PHPMailer helper

$error = "";
$success = "";

// Initialize variables
$username = "";
$school_id = "";
$full_name = "";
$email = "";
$number = "";
$address = "";
$role = "Student"; // default role for registration
$password = "";
$confirm_password = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $username = trim($_POST['username']);
    $school_id = trim($_POST['school_id']);
    $full_name = trim($_POST['full_name']);
    $number = trim($_POST['number'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $email = trim($_POST['email']);
    $role = $_POST['role'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    // VALIDATION
    if (empty($username) || empty($school_id) || empty($full_name) || empty($email) || empty($password) || empty($confirm_password) || empty($role)) {
        $error = "All required fields must be filled.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
        $password = "";
        $confirm_password = "";
    } else {

        // CHECK IF USERNAME OR EMAIL EXISTS
        $stmt = $conn->prepare("SELECT id FROM users WHERE username=? OR email=?");
        $stmt->bind_param("ss", $username, $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $error = "Username or email already registered.";
            $password = "";
            $confirm_password = "";
        } else {

            // HASH PASSWORD
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            // INSERT USER
            $stmt_insert = $conn->prepare("
                INSERT INTO users 
                (username, school_id, full_name, number, address, email, password, role, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')
            ");
            $stmt_insert->bind_param("ssssssss", $username, $school_id, $full_name, $number, $address, $email, $hashed_password, $role);

            if ($stmt_insert->execute()) {

                // SEND WELCOME EMAIL
                $emailResult = sendWelcomeEmail($email, $full_name);
                if (!$emailResult['ok']) {
                    error_log("Welcome email failed: " . $emailResult['error']);
                }

                // ADMIN NOTIFICATION
                send_mail(
                    'shanedeneese@gmail.com',
                    'Admin',
                    'New Library Registration',
                    "<p>New user registered:</p>
                    <ul>
                        <li>Username: {$username}</li>
                        <li>Full Name: {$full_name}</li>
                        <li>School ID: {$school_id}</li>
                        <li>Number: {$number}</li>
                        <li>Address: {$address}</li>
                        <li>Email: {$email}</li>
                        <li>Role: {$role}</li>
                        <li>Status: Pending Approval</li>
                    </ul>"
                );

                // SHOW PENDING MESSAGE
                $success = "Thank you for registering! Your account is pending admin approval. You will be notified once approved.";

                // clear inputs
                $username = "";
                $school_id = "";
                $full_name = "";
                $number = "";
                $address = "";
                $email = "";
                $role = "Student";
                $password = "";
                $confirm_password = "";

            } else {
                $error = "Error: " . $stmt_insert->error;
            }

            $stmt_insert->close();
        }

        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>CCST Library System | Signup</title>
<style>
*{box-sizing:border-box;font-family:Arial,sans-serif;}
body{
    margin:0;
    background:#2fa4f5;
    display:flex;
    align-items:center;
    justify-content:center;
    height:100vh;
}
.container{
    background:#fff;
    width:480px;
    border-radius:12px;
    padding:25px 20px;
    text-align:center;
    box-shadow:0 10px 25px rgba(0,0,0,0.2);
}
.logo img{
    width:90px;
    margin-bottom:10px;
}
h2{
    margin:5px 0 15px;
}
.form-box{
    background:#f0f0f0;
    border-radius:12px;
    padding:20px;
    text-align:left; 
}
.form-box h3{
    margin-bottom:5px;
    text-align:center; 
}
.form-box p{
    font-size:13px;
    color:#555;
    margin-bottom:15px;
    text-align:center;
}
.form-grid{
    display:grid;
    grid-template-columns: 1fr 1fr;
    gap:10px;
}
.grid-full{grid-column:1 / -1;}
input, select{
    width:100%;
    padding:10px;
    border-radius:6px;
    border:none;
    outline:none;
}
.show-pass{
    display:inline-flex;
    align-items:center;
    font-size:13px;
    color:#444;
    margin-bottom:10px;
    gap:5px;
}
.show-pass input{margin:0; cursor:pointer;}
button{
    width:100%;
    padding:10px;
    background:#2fa4f5;
    border:none;
    border-radius:6px;
    color:white;
    font-weight:bold;
    cursor:pointer;
}
button:hover{background:#1e90e0;}
.link{
    font-size:12px;
    margin-top:10px;
    text-align:center;
}
.link a{
    color:#2fa4f5;
    text-decoration:none;
    font-weight:bold;
}
.error{color:red;margin-bottom:10px;text-align:center;}
.success{color:green;margin-bottom:10px;text-align:center;}
</style>
</head>
<body>

<div class="container">
<div class="logo">
<img src="img/logo.png" alt="CCST Logo">
</div>

<h2>CCST Library System</h2>

<div class="form-box">
<h3>Sign Up</h3>
<p>Create a new Student or Teacher account</p>

<?php if($error){ echo "<div class='error'>$error</div>"; } ?>
<?php if($success){ echo "<div class='success'>$success</div>"; } ?>

<form method="POST" action="">
<div class="form-grid">
    <div><input type="text" name="username" placeholder="Username" value="<?php echo htmlspecialchars($username); ?>" required></div>
    <div><input type="text" name="school_id" placeholder="School ID" value="<?php echo htmlspecialchars($school_id); ?>" required></div>

    <div class="grid-full"><input type="text" name="full_name" placeholder="Full Name" value="<?php echo htmlspecialchars($full_name); ?>" required></div>
    <div class="grid-full"><input type="text" name="number" placeholder="Number" value="<?php echo htmlspecialchars($number); ?>"></div>
    <div class="grid-full"><input type="text" name="address" placeholder="Address" value="<?php echo htmlspecialchars($address); ?>"></div>
    <div class="grid-full"><input type="email" name="email" placeholder="Email Address" value="<?php echo htmlspecialchars($email); ?>" required></div>

    <div><input type="password" name="password" placeholder="Password" required></div>
    <div><select name="role" required>
        <option value="Student" <?php echo $role=="Student"?"selected":""; ?>>Student</option>
        <option value="Teacher" <?php echo $role=="Teacher"?"selected":""; ?>>Teacher</option>
    </select></div>

    <div class="grid-full"><input type="password" name="confirm_password" placeholder="Confirm Password" required></div>
</div>

<label class="show-pass"><input type="checkbox" id="show_password"> Show Password</label>
<button type="submit">SIGN UP</button>
</form>

<div class="link">
Already have an account? <a href="signin_users.php">Sign In</a>
</div>
</div>
</div>

<script>
const showPassword = document.getElementById('show_password');
const password = document.querySelector('input[name="password"]');
const confirmPassword = document.querySelector('input[name="confirm_password"]');
showPassword.addEventListener('change', function() {
    const type = this.checked ? 'text' : 'password';
    password.type = type;
    confirmPassword.type = type;
});
</script>

</body>
</html>