<?php
session_start();

// Include database connection
require_once 'db_conn.php';

// Check default tab from URL (e.g. login.php?role=teacher)
$defaultRole = (isset($_GET['role']) && $_GET['role'] === 'teacher') ? 'teacher' : 'student';

// Retrieve session error message if redirected, then clear it so it doesn't persist on refresh
$errorMessage = $_SESSION['errorMessage'] ?? '';
unset($_SESSION['errorMessage']);

// Success message (e.g. after resetting a password)
$successMessage = $_SESSION['successMessage'] ?? '';
unset($_SESSION['successMessage']);

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginId = trim($_POST['loginId'] ?? '');
    $inputPassword = $_POST['password'] ?? '';
    $role = trim($_POST['role'] ?? 'student');

    $error = '';

    if (!empty($loginId) && !empty($inputPassword)) {

        if ($role === 'teacher') {
            // Join USER with TEACHER table to allow login using username OR staff_id
            $query = "SELECT u.username, u.password, u.role, t.staff_id, t.teacher_name 
                      FROM USER u 
                      JOIN TEACHER t ON u.username = t.username 
                      WHERE (u.username = ? OR t.staff_id = ?) AND u.role = 'teacher'";
        } else {
            // Join USER with STUDENT table to allow login using username OR matrix_number
            $query = "SELECT u.username, u.password, u.role, s.matrix_number, s.student_name 
                      FROM USER u 
                      JOIN STUDENT s ON u.username = s.username 
                      WHERE (u.username = ? OR s.matrix_number = ?) AND u.role = 'student'";
        }

        $stmt = $conn->prepare($query);
        $stmt->bind_param("ss", $loginId, $loginId);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($user = $result->fetch_assoc()) {
            // Plain text password check
            if ($inputPassword === $user['password']) {

                // New session ID after login (prevents session fixation)
                session_regenerate_id(true);

                // --- SET SESSION VARIABLES ---
                $_SESSION['username'] = $user['username'];
                $_SESSION['role']     = $user['role'];

                if ($user['role'] === 'teacher') {
                    $_SESSION['staff_id'] = $user['staff_id'];
                    $_SESSION['name']     = $user['teacher_name'];
                    header("Location: teacher-dashboard.php");
                } else {
                    $_SESSION['matrix_number'] = $user['matrix_number'];
                    $_SESSION['name']          = $user['student_name'];
                    header("Location: student-dashboard.php");
                }
                exit();
            } else {
                $error = "Invalid password.";
            }
        } else {
            $error = "Account not found for the selected role.";
        }
        $stmt->close();
    } else {
        $error = "Please fill in all fields.";
    }

    // If an error occurred, save to session and redirect to convert POST into GET
    if (!empty($error)) {
        $_SESSION['errorMessage'] = $error;
        header("Location: login.php?role=" . urlencode($role));
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - LogIn</title>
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
                <h2>Login</h2>
                <p>Please enter your account details</p>
            </div>

            <!-- Role Toggle Buttons -->
            <div class="role-toggle">
                <button type="button" class="role-btn <?php echo ($defaultRole === 'student') ? 'active' : ''; ?>" id="studentBtn">
                    STUDENT
                </button>
                <button type="button" class="role-btn <?php echo ($defaultRole === 'teacher') ? 'active' : ''; ?>" id="teacherBtn">
                    TEACHER
                </button>
            </div>

            <!-- Display Error Message -->
            <?php if (!empty($errorMessage)): ?>
                <div class="error-message">
                    <?php echo htmlspecialchars($errorMessage); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($successMessage)): ?>
                <div class="error-message" style="background:#F0FDF4; color:#15803D; border-color:#BBF7D0;">
                    <?php echo htmlspecialchars($successMessage); ?>
                </div>
            <?php endif; ?>

            <!-- LOGIN FORM -->
            <form class="login-form" id="loginForm" action="login.php" method="POST">

                <!-- Hidden Input for Selected Role -->
                <input type="hidden" name="role" id="roleInput" value="<?php echo htmlspecialchars($defaultRole); ?>">

                <!-- USERNAME / TEACHER ID -->
                <div class="form-group">
                    <label for="loginId" id="loginIdLabel">
                        <?php echo ($defaultRole === 'teacher') ? 'TEACHER ID' : 'USERNAME'; ?>
                    </label>
                    <input type="text" id="loginId" name="loginId"
                           placeholder="<?php echo ($defaultRole === 'teacher') ? 'Please enter your teacher ID' : 'Please enter your username'; ?>"
                           autocomplete="username" required>
                </div>

                <!-- PASSWORD -->
                <div class="form-group">
                    <label for="password">PASSWORD</label>
                    <div class="password-wrapper">
                        <input type="password" id="password" name="password" placeholder="Please enter your password" autocomplete="current-password" required>

                        <button type="button" class="password-toggle" id="passwordToggle" aria-label="Show password">
                            <!-- NORMAL EYE -->
                            <svg class="eye-icon eye-normal" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M2.5 12C4.5 8.5 7.8 6.5 12 6.5C16.2 6.5 19.5 8.5 21.5 12C19.5 15.5 16.2 17.5 12 17.5C7.8 17.5 4.5 15.5 2.5 12Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                <circle cx="12" cy="12" r="2.8" stroke="currentColor" stroke-width="1.8"/>
                            </svg>
                            <!-- EYE WITH SLASH -->
                            <svg class="eye-icon eye-slash" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M2.5 12C4.5 8.5 7.8 6.5 12 6.5C16.2 6.5 19.5 8.5 21.5 12C19.5 15.5 16.2 17.5 12 17.5C7.8 17.5 4.5 15.5 2.5 12Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                <circle cx="12" cy="12" r="2.8" stroke="currentColor" stroke-width="1.8"/>
                                <line x1="4" y1="4" x2="20" y2="20" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="forgot-password">
                    <a href="forgot-password.php?role=<?php echo htmlspecialchars($defaultRole); ?>" id="forgotLink">Forgot Password?</a>
                </div>

                <button type="submit" class="login-button">LOG IN</button>
            </form>

            <div class="login-notice">
                <span class="notice-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="9"/>
                        <line x1="12" y1="11" x2="12" y2="16"/>
                        <circle cx="12" cy="8" r="0.6" fill="currentColor"/>
                    </svg>
                </span>
                <p>System access is limited to registered users.</p>
            </div>

        </main>

        <div class="login-footer">
            © 2026 KokoTrack · PAJSK Management System
        </div>
    </div>

    <script>
        const studentBtn = document.getElementById("studentBtn");
        const teacherBtn = document.getElementById("teacherBtn");
        const loginIdLabel = document.getElementById("loginIdLabel");
        const loginId = document.getElementById("loginId");
        const password = document.getElementById("password");
        const passwordToggle = document.getElementById("passwordToggle");
        const roleInput = document.getElementById("roleInput");
        const forgotLink = document.getElementById("forgotLink");

        /* STUDENT BUTTON CLICK */
        studentBtn.addEventListener("click", function () {
            roleInput.value = "student";
            forgotLink.href = "forgot-password.php?role=student";
            studentBtn.classList.add("active");
            teacherBtn.classList.remove("active");
            loginIdLabel.textContent = "USERNAME";
            loginId.placeholder = "Please enter your username";
            loginId.value = "";
            loginId.focus();
        });

        /* TEACHER BUTTON CLICK */
        teacherBtn.addEventListener("click", function () {
            roleInput.value = "teacher";
            forgotLink.href = "forgot-password.php?role=teacher";
            teacherBtn.classList.add("active");
            studentBtn.classList.remove("active");
            loginIdLabel.textContent = "TEACHER ID";
            loginId.placeholder = "Please enter your teacher ID";
            loginId.value = "";
            loginId.focus();
        });

        /* PASSWORD SHOW / HIDE */
        passwordToggle.addEventListener("click", function () {
            if (password.type === "password") {
                password.type = "text";
                passwordToggle.classList.add("show-password");
                passwordToggle.setAttribute("aria-label", "Hide password");
            } else {
                password.type = "password";
                passwordToggle.classList.remove("show-password");
                passwordToggle.setAttribute("aria-label", "Show password");
            }
        });
    </script>
</body>
</html>