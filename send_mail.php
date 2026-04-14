<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require __DIR__ . '/vendor/autoload.php';
} else {
    require __DIR__ . '/phpmailer/src/Exception.php';
    require __DIR__ . '/phpmailer/src/PHPMailer.php';
    require __DIR__ . '/phpmailer/src/SMTP.php';
}

/* SMTP CONFIG */
const SMTP_HOST   = 'smtp.gmail.com';
const SMTP_PORT   = 587;
const SMTP_SECURE = PHPMailer::ENCRYPTION_STARTTLS;

const SMTP_USER   = 'shanedeneese@gmail.com';
const SMTP_PASS   = 'njpk lxdc kuyi rzco'; // NOTE: Use an app password for Gmail accounts with 2FA enabled

const FROM_EMAIL  = 'shanedeneese@gmail.com';
const FROM_NAME   = 'CCST Library System';


function send_mail(string $to, string $name, string $subject, string $htmlBody): array
{
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = SMTP_SECURE;
        $mail->Port       = SMTP_PORT;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom(FROM_EMAIL, FROM_NAME);
        $mail->addReplyTo(FROM_EMAIL, FROM_NAME);
        $mail->addAddress($to, $name);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = strip_tags($htmlBody);

        $mail->send();

        return ['ok' => true];

    } catch (Exception $e) {
        return ['ok' => false, 'error' => $mail->ErrorInfo];
    }
}


/* LOGIN NOTICE (SAFER VERSION) */

function sendLoginNoticeEmail(string $toEmail, string $toName): array
{
    $safeName = htmlspecialchars($toName ?: $toEmail, ENT_QUOTES, 'UTF-8');

    $time = (new DateTime("now", new DateTimeZone("Asia/Manila")))
        ->format('F d, Y h:i A');

    $body = "
    <div style='font-family:Segoe UI, Arial, sans-serif;
        max-width:520px;
        margin:auto;
        border:1px solid #e3e8ef;
        border-radius:10px;
        padding:25px;'>

        <h2 style='color:#1e73be; margin-top:0;'>
            CCST Library Management System
        </h2>

        <p>Hello <strong>{$safeName}</strong>,</p>

        <p>
           Your library account was successfully logged in on:
        </p>

        <div style='background:#f4f8fc;
            padding:15px;
            border-radius:6px;
            text-align:center;
            font-weight:bold;
            color:#1e73be;
            margin:20px 0;'>

            {$time}
        </div>

        <p style='font-size:14px; color:#555;'>
            If this activity was not initiated by you,
            please update your password and contact the administrator.
        </p>

        <hr>

        <small style='color:#888;'>
            © 2026 CCST Library Management System
        </small>

    </div>";

    return send_mail(
        $toEmail,
        $toName,
        'Account Activity Notification - CCST Library Management System',
        $body
    );
}
function sendWelcomeEmail(string $toEmail, string $toName = ''): array
{
    $safeName = htmlspecialchars($toName ?: $toEmail, ENT_QUOTES, 'UTF-8');

    $body = "
    <div style='font-family:Arial;text-align:center; border:1px solid #ddd; padding:20px; border-radius:8px;'>
        <h2 style='color:#2c3e50;'>📚 Welcome to CCST Library Management System!</h2>
        
        <p>Hello <strong>{$safeName}</strong>,</p>
        
        <p>Your library account has been successfully created.</p>
        <p>You can now log in to:</p>
        
        <ul style='list-style:none; padding:0;'>
            <li>✔ Borrow Books</li>
            <li>✔ Return Books</li>
            <li>✔ View Borrowing History</li>
            <li>✔ Manage Your Library Profile</li>
        </ul>
        
        <hr>
        
        <small style='color:#777;'>
            © 2026 CCST Library Management System <br>
            Smart. Simple. Secure.
        </small>
    </div>";

    return send_mail(
        $toEmail,
        $toName,
        'Welcome to CCST Library Management System',
        $body
    );
}
/* ===============================
   OVERDUE EMAIL FUNCTION
================================= */

function sendOverdueEmail(
    string $toEmail,
    string $toName,
    string $bookTitle,
    string $dueDate,
    int $daysOverdue,
    int $penalty
): array
{
    $safeName = htmlspecialchars($toName ?: $toEmail, ENT_QUOTES, 'UTF-8');
    $safeBook = htmlspecialchars($bookTitle, ENT_QUOTES, 'UTF-8');
    $safeDate = htmlspecialchars($dueDate, ENT_QUOTES, 'UTF-8');

    $body = "
    <html>
    <body style='font-family:Arial,sans-serif; font-size:14px; color:#333; background-color:#f9f9f9; margin:0; padding:20px;'>

        <table align='center' width='100%' cellpadding='0' cellspacing='0' style='max-width:600px; background:#ffffff; border:1px solid #ddd; border-radius:10px; padding:20px;'>
            <tr>
                <td>
                    <h2 style='color:#c0392b; margin-bottom:10px;'>📚 Library Overdue Notice</h2>
                    <p>Hello <strong>{$safeName}</strong>,</p>
                    <p>The following borrowed book is now <strong>OVERDUE</strong>:</p>

                    <table width='100%' cellpadding='10' cellspacing='0' style='border:1px solid #eee; border-radius:8px; background:#fafafa;'>
                        <tr>
                            <td><strong>Book Title:</strong></td>
                            <td>{$safeBook}</td>
                        </tr>
                        <tr>
                            <td><strong>Due Date:</strong></td>
                            <td>{$safeDate}</td>
                        </tr>
                        <tr>
                            <td><strong>Days Overdue:</strong></td>
                            <td>{$daysOverdue} day(s)</td>
                        </tr>
                        <tr>
                            <td><strong>Penalty:</strong></td>
                            <td>₱{$penalty} (₱10 per day)</td>
                        </tr>
                    </table>

                    <p style='margin-top:15px;'>Please return the book immediately to avoid additional penalties.</p>

                    <p style='color:#555; font-size:12px; margin-top:20px;'>© 2026 CCST Library Management System</p>
                </td>
            </tr>
        </table>

    </body>
    </html>";

    // Plain text fallback
    $plainText = "Library Overdue Notice\n\n".
                 "Hello {$safeName},\n".
                 "The following borrowed book is now OVERDUE:\n".
                 "Book Title: {$bookTitle}\n".
                 "Due Date: {$dueDate}\n".
                 "Days Overdue: {$daysOverdue}\n".
                 "Penalty: ₱{$penalty} (₱10 per day)\n\n".
                 "Please return the book immediately to avoid additional penalties.\n".
                 "© 2026 CCST Library Management System";

    return send_mail(
        $toEmail,
        $toName,
        'Library Overdue Notice - CCST Library',
        $body,
        $plainText
    );
}