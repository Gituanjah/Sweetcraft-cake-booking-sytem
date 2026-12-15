<?php
// login.php
require_once 'config.php';

// Redirect already logged-in users according to their account role.
if (isset($_SESSION["user_id"])) {
    if (isset($_SESSION["user_role"]) && $_SESSION["user_role"] === "admin") {
        header("Location: admin/index.php");
        exit;
    }

    if (isset($_SESSION["user_role"]) && $_SESSION["user_role"] === "customer") {
        header("Location: index.php");
        exit;
    }
}

$error = '';

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['login'])) {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $selectedRole = $_POST['login_role'] ?? '';

    if (
        empty($email) ||
        empty($password) ||
        !in_array($selectedRole, ['admin', 'customer'], true)
    ) {
        $error = "Please enter your email, password, and select an account type.";
    } else {

        $sql = "SELECT user_id, full_name, email, password_hash, role
                FROM users
                WHERE email = ?";

        if ($stmt = $conn->prepare($sql)) {

            $stmt->bind_param("s", $email);

            if ($stmt->execute()) {

                $result = $stmt->get_result();

                if ($result && $result->num_rows === 1) {

                    $row = $result->fetch_assoc();

                    // Verify password and selected account type against database.
                    if (
                        password_verify($password, $row['password_hash']) &&
                        $row['role'] === $selectedRole
                    ) {

                        if (!in_array($row['role'], ['admin', 'customer'], true)) {
                            $error = "Invalid email or password.";
                        } else {

                            session_regenerate_id(true);

                            $_SESSION["user_id"] = $row['user_id'];
                            $_SESSION["user_name"] = $row['full_name'];
                            $_SESSION["user_role"] = $row['role'];

                            if ($row['role'] === 'admin') {
                                header("Location: admin/index.php");
                            } else {
                                header("Location: index.php");
                            }

                            exit;
                        }

                    } else {
                        $error = "Invalid email, password, or account type.";
                    }

                } else {
                    $error = "Invalid email, password, or account type.";
                }

            } else {
                $error = "Something went wrong. Please try again.";
            }

            $stmt->close();

        } else {
            $error = "Something went wrong. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SweetCraft Cakes — Sign In</title>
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
            <a href="login.php" class="nav-tab active">Sign In</a>
            <a href="register.php" class="nav-tab">Create Account</a>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST" autocomplete="off">

            <!-- Account Type Selection -->
            <div class="form-group">
                <label>Sign In As</label>
                <div class="input-icon-wrapper">
                    <select name="login_role" class="form-control" required>
                        <option value="">Choose account type</option>
                        <option value="customer" <?php echo (($_POST['login_role'] ?? '') === 'customer') ? 'selected' : ''; ?>>
                            Customer
                        </option>
                        <option value="admin" <?php echo (($_POST['login_role'] ?? '') === 'admin') ? 'selected' : ''; ?>>
                            Administrator
                        </option>
                    </select>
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
                        autocomplete="off" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                </div>
            </div>

            <div class="form-group">
                <label>Password</label>
                <div class="input-icon-wrapper">
                    <svg class="field-icon" viewBox="0 0 24 24">
                        <path
                            d="M18,8H17V6A5,5,0,0,0,7,6V8H6a2,2,0,0,0,-2,2v10a2,2,0,0,0,2,2H18a2,2,0,0,0,2,-2V10A2,2,0,0,0,18,8ZM9,6a3,3,0,0,1,6,0V8H9ZM18,20H6V10H18Z" />
                    </svg>
                    <input type="password" name="password" class="form-control" placeholder="Enter your password"
                        autocomplete="new-password" required>
                </div>
            </div>

            <button type="submit" name="login" class="btn-submit">Sign In</button>
        </form>

        <div class="auth-footer">
            Don't have an account? <a href="register.php">Sign Up here</a>
        </div>
    </div>
</body>

</html>