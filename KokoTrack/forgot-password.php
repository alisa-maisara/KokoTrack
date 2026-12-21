<?php
session_start();
require_once 'db_conn.php';

$role = (isset($_GET['role']) && $_GET['role'] === 'teacher') ? 'teacher' : 'student';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role       = (($_POST['role'] ?? '') === 'teacher') ? 'teacher' : 'student';
    $loginId    = trim($_POST['loginId'] ?? '');
    $fullName   = trim($_POST['fullName'] ?? '');
    $newPass    = $_POST['newPassword'] ?? '';
    $confirm    = $_POST['confirmPassword'] ?? '';

    if ($loginId === '' || $fullName === '' || $newPass === '' || $confirm === '') {
        $error = "Please fill in all fields.";
    } elseif (strlen($newPass) < 6) {
        $error = "New password must be at least 6 characters.";
    } elseif ($newPass !== $confirm) {
        $error = "Passwords do not match.";
    } else {
        // Identity check: ID (username or matrix/staff ID) AND full name must match the records
        if ($role === 'teacher') {
            $query = "SELECT u.username
                      FROM USER u
                      JOIN TEACHER t ON u.username = t.username
                      WHERE (u.username = ? OR t.staff_id = ?)
                        AND LOWER(TRIM(t.teacher_name)) = LOWER(?)
                        AND u.role = 'teacher'";
        } else {
            $query = "SELECT u.username
                      FROM USER u
                      JOIN STUDENT s ON u.username = s.username
                      WHERE (u.username = ? OR s.matrix_number = ?)
                        AND LOWER(TRIM(s.student_name)) = LOWER(?)
                        AND u.role = 'student'";
        }

        $stmt = $conn->prepare($query);
        $stmt->bind_param("sss", $loginId, $loginId, $fullName);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user) {
            // Stored as plain text to match login.php. See note about hashing.
            $upd = $conn->prepare("UPDATE USER SET password = ? WHERE username = ?");
            $upd->bind_param("ss", $newPass, $user['username']);
            $upd->execute();
            $upd->close();

            $_SESSION['successMessage'] = "Password updated. You can now log in.";
            header("Location: login.php?role=" . urlencode($role));
            exit();
        }

        // Same message whether the ID or the name was wrong
        $error = "The details you entered do not match our records.";
    }
}

$idLabel = ($role === 'teacher') ? 'TEACHER ID' : 'USERNAME / MATRIX NUMBER';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - Forgot Password</title>
    <link rel="stylesheet" href="css/login.css">
</head>

<body>

    <div class="login-page">
        <div class="login-background"></div>
        <div class="login-overlay"></div>

        <main class="login-container">

            <div class="login-header">
                <img src="images/kokotrack_navy_transparent.png" alt="KokoTrack Logo" class="login-logo">
                <p>System Management and PAJSK Analysis</p>
                <span>Secondary Schools</span>
            </div>

            <div class="login-title">
                <h2>Forgot Password</h2>
                <p>Confirm your details, then choose a new password</p>
            </div>

            <div class="role-toggle">
                <a class="role-btn <?= $role === 'student' ? 'active' : '' ?>" href="forgot-password.php?role=student" style="text-align:center; text-decoration:none;">STUDENT</a>
                <a class="role-btn <?= $role === 'teacher' ? 'active' : '' ?>" href="forgot-password.php?role=teacher" style="text-align:center; text-decoration:none;">TEACHER</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="error-message"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form class="login-form" action="forgot-password.php" method="POST">
                <input type="hidden" name="role" value="<?= htmlspecialchars($role) ?>">

                <div class="form-group">
                    <label for="loginId"><?= $idLabel ?></label>
                    <input type="text" id="loginId" name="loginId" placeholder="Please enter your ID"
                           value="<?= htmlspecialchars($_POST['loginId'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="fullName">FULL NAME</label>
                    <input type="text" id="fullName" name="fullName" placeholder="As registered in the system"
                           value="<?= htmlspecialchars($_POST['fullName'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="newPassword">NEW PASSWORD</label>
                    <input type="password" id="newPassword" name="newPassword" placeholder="At least 6 characters"
                           autocomplete="new-password" minlength="6" required>
                </div>

                <div class="form-group">
                    <label for="confirmPassword">CONFIRM NEW PASSWORD</label>
                    <input type="password" id="confirmPassword" name="confirmPassword" placeholder="Re-enter new password"
                           autocomplete="new-password" minlength="6" required>
                </div>

                <button type="submit" class="login-button">RESET PASSWORD</button>

                <div class="forgot-password" style="margin-top:12px; text-align:center;">
                    <a href="login.php?role=<?= htmlspecialchars($role) ?>">&larr; Back to login</a>
                </div>
            </form>

        </main>

        <div class="login-footer">
            © 2026 KokoTrack · PAJSK Management System
        </div>
    </div>

</body>
</html>