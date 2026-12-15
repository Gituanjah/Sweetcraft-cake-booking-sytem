<?php
// index.php
require_once 'config.php';

// Check session lifecycle - Redirect unauthorized access back to login
if (!isset($_SESSION["user_id"])) {
    header("location: login.php");
    exit;
}

if (isset($_SESSION["user_role"]) && $_SESSION["user_role"] === "admin") {
    header("Location: admin/index.php");
    exit;
}

if (!isset($_SESSION["user_role"]) || $_SESSION["user_role"] !== "customer") {
    http_response_code(403);
    exit("Access denied. Customer privileges are required.");
}

$userName = htmlspecialchars($_SESSION["user_name"]);
$userRole = htmlspecialchars($_SESSION["user_role"]);
$success_msg = "";
$error_msg = "";

// Handle Order Submissions
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['place_order'])) {
    $user_id = $_SESSION["user_id"];
    $cake_flavor = $_POST['cake_flavor'];
    $cake_size = $_POST['cake_size'];
    $custom_message = trim($_POST['custom_message']);
    $pickup_date = $_POST['pickup_date'];

    // Base pricing math matching your proposal specs
    $base_price = 2000;
    if ($cake_size == "Medium")
        $base_price = 3500;
    if ($cake_size == "Large")
        $base_price = 5000;

    // Simple script file handling for reference design images
    $target_dir = "uploads/";
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0777, true);
    }

    $image_name = time() . "_" . basename($_FILES["cake_image"]["name"]);
    $target_file = $target_dir . $image_name;
    $upload_ok = 1;

    if (!empty($_FILES["cake_image"]["name"])) {
        $check = getimagesize($_FILES["cake_image"]["tmp_name"]);
        if ($check !== false) {
            move_uploaded_file($_FILES["cake_image"]["tmp_name"], $target_file);
        } else {
            $upload_ok = 0;
            $error_msg = "Invalid image file extension detected.";
        }
    } else {
        $target_file = ""; // No image uploaded
    }

    if ($upload_ok) {
        // Insert order directly into database using safe prepared statements
        $sql = "INSERT INTO orders (user_id, flavor, size, custom_message, price, pickup_date, image_path, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending')";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("isssdss", $user_id, $cake_flavor, $cake_size, $custom_message, $base_price, $pickup_date, $target_file);
            if ($stmt->execute()) {
                $success_msg = "Order submitted successfully! Your total is KES " . number_format($base_price);
            } else {
                $error_msg = "Database communication error. Order execution failed.";
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SweetCraft Cakes — Custom Order Center</title>
    <link rel="stylesheet" href="index.css">
    <style>
        body {
            align-items: flex-start;
            /* Allows smooth vertical document scrolling */
        }

        .dashboard-layout {
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 30px;
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
        }

        /* Glassmorphic Side Panel Layout */
        .sidebar {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            backdrop-filter: blur(30px);
            padding: 2rem;
            border-radius: 24px;
            height: fit-content;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.5);
        }

        .profile-zone {
            text-align: center;
            padding-bottom: 1.5rem;
            margin-bottom: 1.5rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        }

        .profile-zone h3 {
            font-size: 1.3rem;
            color: #fff;
        }

        .role-tag {
            font-size: 0.7rem;
            color: #ff0a85;
            text-transform: uppercase;
            letter-spacing: 2px;
            font-weight: 700;
        }

        .nav-links {
            list-style: none;
        }

        .nav-links li a {
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--text-muted);
            text-decoration: none;
            padding: 12px 16px;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .nav-links li a.active,
        .nav-links li a:hover {
            background: rgba(255, 10, 133, 0.1);
            color: #fff;
        }

        .logout-link {
            margin-top: 2rem;
            border-top: 1px solid rgba(255, 255, 255, 0.08);
            padding-top: 1rem;
        }

        /* Customizer Workspace Main Area */
        .workspace {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            backdrop-filter: blur(30px);
            padding: 3rem;
            border-radius: 24px;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.6);
        }

        .workspace-header h2 {
            font-size: 2.2rem;
            background: linear-gradient(to right, #ffffff, #ffcbd6);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            font-weight: 700;
        }

        .workspace-header p {
            color: var(--text-muted);
            margin-bottom: 2rem;
        }

        .price-tracker {
            background: rgba(4, 0, 8, 0.6);
            border: 1px solid rgba(255, 10, 133, 0.2);
            padding: 1.5rem;
            border-radius: 16px;
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .price-tracker span {
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            color: var(--text-muted);
        }

        .price-tracker h3 {
            font-size: 1.8rem;
            color: #ff0a85;
            text-shadow: 0 0 15px rgba(255, 10, 133, 0.4);
        }

        textarea.form-control {
            resize: none;
            height: 100px;
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.15);
            color: #34d399;
            border: 1px solid rgba(16, 185, 129, 0.2);
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            font-size: 0.9rem;
        }
    </style>
</head>

<body>

    <?php require __DIR__ . '/customer_notification_widget.php'; ?>

    <div class="dashboard-layout">
        <aside class="sidebar">
            <div class="profile-zone">
                <h3><?php echo $userName; ?></h3>
                <span class="role-tag"><?php echo $userRole; ?></span>
            </div>
            <ul class="nav-links">
                <li><a href="index.php" class="active">🎂 Customizer Studio</a></li>
                <li><a href="orders.php">📦 Order Records</a></li>
                <li><a href="payments.php">💳 Payments</a></li>
                <div class="logout-link">
                    <li><a href="logout.php" style="color: #f87171;">🚪 Exit System</a></li>
                </div>
            </ul>
        </aside>

        <main class="workspace">
            <div class="workspace-header">
                <h2>Design Your Custom Cake</h2>
                <p>Specify your dimensions, flavors, templates, and delivery schedules below.</p>
            </div>

            <?php if (!empty($success_msg))
                echo '<div class="alert alert-success">' . $success_msg . '</div>'; ?>
            <?php if (!empty($error_msg))
                echo '<div class="alert alert-danger">' . $error_msg . '</div>'; ?>

            <div class="price-tracker">
                <span>Estimated Price Summary</span>
                <h3 id="livePriceDisplay">KES 2,000</h3>
            </div>

            <form action="index.php" method="POST" enctype="multipart/form-data">
                <div class="form-row">
                    <div class="form-group">
                        <label>Cake Base Flavor</label>
                        <select name="cake_flavor" class="form-control"
                            style="appearance: none; background-image: url('data:image/svg+xml;utf8,<svg fill=%27%23837194%27 height=%2724%27 viewBox=%270 0 24 24%27 width=%2724%27 xmlns=%27http://www.w3.org/2000/svg%27><path d=%27M7 10l5 5 5-5z%27/></svg>'); background-repeat: no-repeat; background-position: right 15px center;"
                            required>
                            <option value="Vanilla Premium">Vanilla Premium Bean</option>
                            <option value="Rich Chocolate Velvet">Rich Chocolate Velvet</option>
                            <option value="Classic Red Velvet">Classic Red Velvet</option>
                            <option value="Tropical Passion Fruit">Tropical Passion Fruit</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Size Dimension Tier</label>
                        <select name="cake_size" id="cakeSizeSelect" class="form-control"
                            style="appearance: none; background-image: url('data:image/svg+xml;utf8,<svg fill=%27%23837194%27 height=%2724%27 viewBox=%270 0 24 24%27 width=%2724%27 xmlns=%27http://www.w3.org/2000/svg%27><path d=%27M7 10l5 5 5-5z%27/></svg>'); background-repeat: no-repeat; background-position: right 15px center;"
                            required>
                            <option value="Small" data-cost="2000">Small Tier (1Kg) — KES 2,000</option>
                            <option value="Medium" data-cost="3500">Medium Tier (2Kg) — KES 3,500</option>
                            <option value="Large" data-cost="5000">Large Tier (3Kg) — KES 5,000</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>Custom Icing Text Message</label>
                    <textarea name="custom_message" class="form-control"
                        placeholder="Write text to display on the cake (e.g., 'Happy 21st Birthday Karel!')"></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Target Delivery / Pickup Date</label>
                        <input type="date" name="pickup_date" class="form-control" style="color-scheme: dark;" required>
                    </div>
                    <div class="form-group">
                        <label>Upload Reference Concept Image</label>
                        <input type="file" name="cake_image" class="form-control"
                            style="padding-left: 1rem; padding-top: 0.75rem;" accept="image/*">
                    </div>
                </div>

                <button type="submit" name="place_order" class="btn-submit" style="margin-top: 1rem;">Confirm and Book
                    Order</button>
            </form>
        </main>
    </div>

    <script>
        document.addEventListener("DOMContentLoaded", () => {
            const sizeSelect = document.getElementById("cakeSizeSelect");
            const priceDisplay = document.getElementById("livePriceDisplay");

            if (sizeSelect && priceDisplay) {
                sizeSelect.addEventListener("change", () => {
                    const activeOption = sizeSelect.options[sizeSelect.selectedIndex];
                    const computationalCost = activeOption.getAttribute("data-cost");
                    priceDisplay.textContent = "KES " + parseInt(computationalCost).toLocaleString();
                });
            }
        });
    </script>
</body>

</html>