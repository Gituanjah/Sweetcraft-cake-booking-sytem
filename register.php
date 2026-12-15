<?php
// register.php
require_once 'config.php';

$error = '';

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['register'])) {

    $fullname = trim($_POST['fullname'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (
        empty($fullname) || empty($email) || empty($phone) ||
        empty($password) || empty($confirm_password)
    ) {

        $error = "Please fill in all fields.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } elseif ($password !== $confirm_password) {

        $error = "Passwords do not match.";

    } elseif (
        strlen($password) < 8 ||
        !preg_match('/[A-Z]/', $password) ||
        !preg_match('/[0-9]/', $password)
    ) {

        $error = "Password must contain at least 8 characters, one uppercase letter, and one number.";

    } else {

        $check_sql = "SELECT user_id FROM users WHERE email = ?";

        if ($stmt = $conn->prepare($check_sql)) {

            $stmt->bind_param("s", $email);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows > 0) {

                $error = "This email address is already registered.";

            } else {

                $stmt->close();

                $sql = "INSERT INTO users
                        (full_name, email, phone, password_hash, role)
                        VALUES (?, ?, ?, ?, 'customer')";

                if ($insert_stmt = $conn->prepare($sql)) {

                    $password_hash = password_hash($password, PASSWORD_DEFAULT);

                    $insert_stmt->bind_param(
                        "ssss",
                        $fullname,
                        $email,
                        $phone,
                        $password_hash
                    );

                    if ($insert_stmt->execute()) {

                        $insert_stmt->close();

                        echo "<script>
                            alert('Registration successful! Please login.');
                            window.location='login.php';
                        </script>";
                        exit;

                    } else {

                        $error = "An error occurred. Please try again.";
                    }

                    $insert_stmt->close();

                } else {

                    $error = "Unable to complete registration. Please try again.";
                }
            }

            if ($stmt) {
                $stmt->close();
            }

        } else {

            $error = "Unable to process registration. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SweetCraft Cakes — Register</title>
    <link rel="stylesheet" href="index.css">
</head>

<body>
    <div class="auth-container">
        <div class="auth-header">
            <div class="logo-icon">
                <svg viewBox="0 0 24 24">
                    <path
                        d="M12,6a3,3,0,0,0,3-3,1,1,0,0,0-2,0,1,1,0,0,1-2,0,1,1,0,0,0-2,0A3,3,0,0,0,12,6Zm6,5V9a1,1,0,0,0-1-1H7A1,1,0,0,0,6,9v2a3,3,0,0,0,0,6h12a3,3,0,0,0,0,-6Zm-1,4H7a1,1,0,0,1,0-2H17a1,1,0,0,1,0,2Z" />
                </svg>
            </div>
            <h2>SweetCraft Cakes</h2>
            <p>Custom Cake Booking System</p>
        </div>

        <div class="auth-nav-tabs">
            <a href="login.php" class="nav-tab">Sign In</a>
            <a href="register.php" class="nav-tab active">Create Account</a>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form action="register.php" method="POST" autocomplete="off">
            <div class="form-row">
                <div class="form-group">
                    <label>Full Name</label>
                    <div class="input-icon-wrapper">
                        <svg class="field-icon" viewBox="0 0 24 24">
                            <path
                                d="M12,12A5,5,0,1,0,7,7,5,5,0,0,0,12,12Zm0,-8a3,3,0,1,1,-3,3A3,3,0,0,1,12,4Zm7,14a7,7,0,0,0,-14,0,1,1,0,0,0,2,0,5,5,0,0,1,10,0,1,1,0,0,0,2,0Z" />
                        </svg>
                        <input type="text" name="fullname" class="form-control" placeholder="Karel Ngute"
                            autocomplete="off" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Phone</label>
                    <div class="input-icon-wrapper">
                        <svg class="field-icon" viewBox="0 0 24 24">
                            <path
                                d="M6.62,10.79a15.15,15.15,0,0,0,6.59,6.59l2.2-2.2a1,1,0,0,1,1.02-.24,11.4,11.4,0,0,0,3.58.57,1,1,0,0,1,1,1V20a1,1,0,0,1-1,1A17,17,0,0,1,3,4,1,1,0,0,1,4,3H7.5a1,1,0,0,1,1,1,11.36,11.36,0,0,0,.57,3.58,1,1,0,0,1-.24,1.02Z" />
                        </svg>
                        <input type="text" name="phone" class="form-control" placeholder="+254 7XX XXX XXX"
                            autocomplete="off" required>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label>Email Address</label>
                <div class="input-icon-wrapper">
                    <svg class="field-icon" viewBox="0 0 24 24">
                        <path
                            d="M20,4H4A2,2,0,0,0,2,6V18a2,2,0,0,0,2,2H20a2,2,0,0,0,2,-2V6A2,2,0,0,0,20,4Zm0,4l-8,5L4,8V6l8,5,8,-5Z" />
                    </svg>
                    <input type="email" name="email" class="form-control" placeholder="you@example.com"
                        autocomplete="off" required>
                </div>
            </div>

            <div class="form-group">
                <label>Password</label>
                <div class="input-icon-wrapper">
                    <svg class="field-icon" viewBox="0 0 24 24">
                        <path
                            d="M18,8H17V6A5,5,0,0,0,7,6V8H6a2,2,0,0,0,-2,2v10a2,2,0,0,0,2,2H18a2,2,0,0,0,2,-2V10A2,2,0,0,0,18,8ZM9,6a3,3,0,0,1,6,0V8H9ZM18,20H6V10H18Z" />
                    </svg>
                    <input type="password" name="password" id="passwordField" class="form-control"
                        placeholder="Min. 8 chars, 1 uppercase, 1 number" autocomplete="new-password" required>

                    <svg class="toggle-password" id="togglePasswordIcon" viewBox="0 0 24 24">
                        <path
                            d="M12,4.5C7,4.5,2.73,7.61,1,12c1.73,4.39,6,7.5,11,7.5s9.27-3.11,11-7.5C21.27,7.61,17,4.5,12,4.5ZM12,17c-2.76,0-5-2.24-5-5s2.24-5,5-5,5,2.24,5,5S14.76,17,12,17Zm0-8c-1.66,0-3,1.34-3,3s1.34,3,3,3,3-1.34,3-3-1.34-3-3-3Z" />
                    </svg>
                </div>

                <div class="strength-meter">
                    <div class="strength-bar" id="bar1"></div>
                    <div class="strength-bar" id="bar2"></div>
                    <div class="strength-bar" id="bar3"></div>
                    <div class="strength-bar" id="bar4"></div>
                </div>
                <span class="strength-text" id="strengthText">Strength</span>
            </div>

            <div class="form-group">
                <label>Confirm Password</label>
                <div class="input-icon-wrapper">
                    <svg class="field-icon" viewBox="0 0 24 24">
                        <path
                            d="M12,1L3,5v6c0,5.55,3.84,10.74,9,12,5.16,-1.26,9,-6.45,9,-12V5Zm0,19.93c-3.75,-1-6.58,-4.93,-6.93,-9H12Z" />
                    </svg>
                    <input type="password" name="confirm_password" class="form-control"
                        placeholder="Re-enter your password" autocomplete="new-password" required>
                </div>
            </div>

            <div class="terms-text">
                By creating an account, you agree to our <a href="#">Terms of Service</a> and <a href="#">Privacy
                    Policy</a>.
            </div>

            <button type="submit" name="register" class="btn-submit">Create My Account</button>
        </form>

        <div class="auth-footer">
            Already have an account? <a href="login.php">Sign in here</a>
        </div>
    </div>

    <script src="index.js"></script>
</body>

</html>