<?php
session_start();
include "db.php"; // Database connection
require_once "send_mail.php"; // PHPMailer helper

$error = "";
$success = "";
$show_reset_form = false;
$show_newpass_form = false;
$username_reset = "";

/* ===============================
   LOGIN USING USERNAME
================================ */
if(isset($_POST['signin'])){
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    $stmt = $conn->prepare("SELECT * FROM users WHERE username=?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if($result->num_rows > 0){
        $user = $result->fetch_assoc();

        // 1. BLOCK if account is pending
        if($user['status'] === 'Pending'){
            $error = "Your account is still pending admin approval. Please wait for confirmation.";
        }
        // 2. BLOCK if account is inactive (any other reason)
        elseif($user['status'] !== 'Active'){
            $error = "Your account is not active. Please contact the administrator.";
        }
        // 3. VERIFY password only if Active
        elseif(password_verify($password, $user['password'])){
            // LOGIN SUCCESS
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'] ?? '';
            $_SESSION['email'] = $user['email'] ?? '';
            $_SESSION['role'] = $user['role'];

            // Optional: Update last_seen only
            $update = $conn->prepare("UPDATE users SET last_seen=NOW() WHERE id=?");
            $update->bind_param("i", $user['id']);
            $update->execute();

            // Send login notification
            if(!empty($user['email']) && !empty($user['full_name'])){
                send_mail(
                    $user['email'],
                    $user['full_name'],
                    'CCST Library - Login Notification',
                    "<p>Hello <b>{$user['full_name']}</b>,</p>
                     <p>You have successfully logged in on " . date("Y-m-d H:i:s") . ".</p>
                     <p>If this wasn't you, contact admin immediately.</p>
                     <p>IP: {$_SERVER['REMOTE_ADDR']}</p>"
                );
            }

            header("Location: dashboard.php");
            exit();
        } else {
            $error = "Invalid username or password.";
        }

    } else {
        $error = "Invalid username or password.";
    }

    $stmt->close();
}
/* ===============================
   FORGOT PASSWORD - STEP 1
================================ */
if(isset($_POST['reset'])){
    $username_reset = trim($_POST['username_reset']);
    if(empty($username_reset)){
        $error = "Username is required.";
        $show_reset_form = true;
    } else {
        $stmt = $conn->prepare("SELECT id, full_name, email FROM users WHERE username=?");
        $stmt->bind_param("s", $username_reset);
        $stmt->execute();
        $result = $stmt->get_result();

        if($result->num_rows > 0){
            $user = $result->fetch_assoc();
            $_SESSION['reset_user_id'] = $user['id'];
            $_SESSION['reset_username'] = $username_reset;
            $show_reset_form = false;
            $show_newpass_form = true;
        } else {
            $error = "Username not found.";
            $show_reset_form = true;
        }
        $stmt->close();
    }
}

/* ===============================
   FORGOT PASSWORD - STEP 2
================================ */
if(isset($_POST['update_password'])){
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if(empty($new_password) || empty($confirm_password)){
        $error = "Both fields are required.";
        $show_newpass_form = true;
    } elseif($new_password !== $confirm_password){
        $error = "Passwords do not match.";
        $show_newpass_form = true;
    } elseif(empty($_SESSION['reset_user_id'])){
        $error = "Session expired. Please try again.";
        $show_reset_form = true;
    } else {
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

        // Get user info
        $stmt_user = $conn->prepare("SELECT full_name, email FROM users WHERE id=?");
        $stmt_user->bind_param("i", $_SESSION['reset_user_id']);
        $stmt_user->execute();
        $result_user = $stmt_user->get_result();
        $user_info = $result_user->fetch_assoc();
        $stmt_user->close();

        // Update password
        $stmt = $conn->prepare("UPDATE users SET password=? WHERE id=?");
        $stmt->bind_param("si", $hashed_password, $_SESSION['reset_user_id']);
        if($stmt->execute()){
            // Send new password to email
            if(!empty($user_info['email']) && !empty($user_info['full_name'])){
                send_mail(
                    $user_info['email'],
                    $user_info['full_name'],
                    'CCST Library - Password Updated',
                    "
                    <p>Hello <b>{$user_info['full_name']}</b>,</p>
                    <p>Your password has been updated successfully.</p>
                    <p>Please login immediately with your new password.</p>
                    "
                );
            }

            $success = "Password updated successfully! You can now sign in.";
            unset($_SESSION['reset_user_id']);
            unset($_SESSION['reset_username']);
            $show_reset_form = false;
            $show_newpass_form = false;
        } else {
            $error = "Failed to update password.";
            $show_newpass_form = true;
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>CCST Library System | Sign In</title>
<style>
*{box-sizing:border-box;font-family:Arial,sans-serif;}
body{margin:0;background:#2fa4f5;display:flex;justify-content:center;align-items:center;height:100vh;}
.container{background:#fff;width:420px;border-radius:12px;padding:25px 20px;text-align:center;box-shadow:0 10px 25px rgba(0,0,0,0.2);position:relative;}
.logo img{width:90px;margin-bottom:10px;}
h2{margin:5px 0 15px;}
.form-box{background:#e0e0e0;border-radius:12px;padding:20px;text-align:center;}
input{width:100%;padding:10px;margin-bottom:10px;border-radius:6px;border:1px solid #ccc;outline:none;background-color:#fff;color:#000;font-size:14px;}
button{width:100%;padding:10px;background:#2fa4f5;border:none;border-radius:6px;color:white;font-weight:bold;cursor:pointer;font-size:14px;margin-top:5px;}
button:hover{background:#1e90e0;}
a{color:#2fa4f5;text-decoration:none;cursor:pointer;font-weight:bold;}
.error{color:red;font-size:13px;margin-bottom:10px;}
.toast{position:absolute;top:10px;left:50%;transform:translateX(-50%);background:green;color:#fff;padding:10px 20px;border-radius:8px;font-size:14px;display:none;z-index:100;}
.checkbox{display:flex;align-items:center;font-size:12px;margin-bottom:10px;gap:5px;}
.checkbox input{width:auto;height:auto;margin:0;}
</style>
</head>
<body>

<div class="container">
    <div class="logo">
        <img src="img/logo.png" alt="CCST Logo">
    </div>

    <h2>CCST Library System</h2>

    <?php if($error) echo "<div class='error'>$error</div>"; ?>
    <?php if($success) echo "<div class='toast' id='toast'>$success</div>"; ?>

    <div class="form-box">

        <!-- Sign In Form -->
        <form method="POST" id="signin-form" style="<?php echo ($show_reset_form || $show_newpass_form)?'display:none;':''; ?>">
            <p>Sign In to your account</p>
            <input type="text" name="username" placeholder="Username" required>
            <input type="password" name="password" id="password" placeholder="Password" required>

            <div style="display:flex; justify-content:space-between; align-items:center; font-size:12px; margin-bottom:10px;">
                <label class="checkbox">
                    <input type="checkbox" onclick="togglePassword()"> Show Password
                </label>
                <a onclick="showResetForm()">Forgot Password?</a>
            </div>

            <button type="submit" name="signin">SIGN IN</button>
            <p style="margin-top:10px;">Don’t have an account? <a href="signup_users.php">Sign Up</a></p>
        </form>

        <!-- Reset Password - Step 1 -->
        <form method="POST" id="reset-form" style="<?php echo $show_reset_form?'display:block;':'display:none;'; ?>">
            <p>Enter your username to reset password</p>
            <input type="text" name="username_reset" placeholder="Username" value="<?php echo htmlspecialchars($username_reset); ?>" required>
            <button type="submit" name="reset">Next</button>
            <button type="button" onclick="returnToSignIn()" style="background:#2fa4f5; color:#fff;">Return to Sign In</button>
        </form>

        <!-- Reset Password - Step 2 -->
        <form method="POST" id="newpass-form" style="<?php echo $show_newpass_form?'display:block;':'display:none;'; ?>">
            <p>Enter your new password</p>
            <input type="password" name="new_password" placeholder="New Password" required>
            <input type="password" name="confirm_password" placeholder="Confirm Password" required>
            <button type="submit" name="update_password">Update Password</button>
            <button type="button" onclick="returnToSignIn()" style="background:#2fa4f5; color:#fff;">Return to Sign In</button>
        </form>

    </div>
</div>

<script>
function togglePassword() {
    const pass = document.getElementById("password");
    pass.type = pass.type === "password" ? "text" : "password";
}

function showResetForm() {
    document.getElementById('signin-form').style.display = 'none';
    document.getElementById('reset-form').style.display = 'block';
    document.getElementById('newpass-form').style.display = 'none';
}

function returnToSignIn() {
    document.getElementById('signin-form').style.display = 'block';
    document.getElementById('reset-form').style.display = 'none';
    document.getElementById('newpass-form').style.display = 'none';
}

// Show success toast
<?php if($success): ?>
const toast = document.getElementById("toast");
toast.style.display = "block";
setTimeout(()=>{ toast.style.display = "none"; }, 3500);
<?php endif; ?>
</script>

</body>
</html>