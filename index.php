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

// Load active cakes and available size prices from database
$catalogCakes = [];
$sizesByCake = [];
$catalogReady = false;

$hasCakesTable = $conn->query("SHOW TABLES LIKE 'cakes'");
$hasSizesTable = $conn->query("SHOW TABLES LIKE 'cake_sizes'");
if ($hasCakesTable && $hasCakesTable->num_rows > 0 && $hasSizesTable && $hasSizesTable->num_rows > 0) {
    $catalogReady = true;

    $cRes = $conn->query("SELECT cake_id, name, flavor, description, image_path FROM cakes WHERE is_active = 1 ORDER BY name ASC");
    if ($cRes) {
        while ($cRow = $cRes->fetch_assoc()) {
            $catalogCakes[] = $cRow;
        }
    }

    $sRes = $conn->query("SELECT size_id, cake_id, size_label, serves_info, price FROM cake_sizes WHERE is_available = 1 ORDER BY sort_order ASC, price ASC");
    if ($sRes) {
        while ($sRow = $sRes->fetch_assoc()) {
            $sizesByCake[(int) $sRow['cake_id']][] = $sRow;
        }
    }
}

// Fallback defaults if database_admin_update.sql hasn't been imported yet
if (empty($catalogCakes)) {
    $catalogCakes = [
        ['cake_id' => 0, 'name' => 'Vanilla Premium Bean', 'flavor' => 'Vanilla Premium', 'description' => '', 'image_path' => ''],
        ['cake_id' => 0, 'name' => 'Rich Chocolate Velvet', 'flavor' => 'Rich Chocolate Velvet', 'description' => '', 'image_path' => ''],
        ['cake_id' => 0, 'name' => 'Classic Red Velvet', 'flavor' => 'Classic Red Velvet', 'description' => '', 'image_path' => ''],
        ['cake_id' => 0, 'name' => 'Tropical Passion Fruit', 'flavor' => 'Tropical Passion Fruit', 'description' => '', 'image_path' => ''],
    ];
    $defaultSizes = [
        ['size_label' => 'Small', 'serves_info' => '1Kg', 'price' => 2000.00],
        ['size_label' => 'Medium', 'serves_info' => '2Kg', 'price' => 3500.00],
        ['size_label' => 'Large', 'serves_info' => '3Kg', 'price' => 5000.00],
    ];
    foreach ($catalogCakes as $idx => $cItem) {
        $sizesByCake[$idx === 0 ? 0 : -$idx] = $defaultSizes;
    }
}

// Handle Order Submissions
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['place_order'])) {
    $user_id = (int) $_SESSION["user_id"];
    $selectedCakeId = filter_input(INPUT_POST, 'cake_id', FILTER_VALIDATE_INT);
    $cake_flavor = trim((string) ($_POST['cake_flavor'] ?? ''));
    $cake_size = trim((string) ($_POST['cake_size'] ?? ''));
    $custom_message = trim((string) ($_POST['custom_message'] ?? ''));
    $pickup_date = trim((string) ($_POST['pickup_date'] ?? ''));

    $base_price = 0.0;
    $resolvedCakeId = null;

    // Look up authoritative price & flavor from DB when catalog is active
    if ($catalogReady && $selectedCakeId && $selectedCakeId > 0) {
        $pStmt = $conn->prepare(
            "SELECT c.cake_id, c.flavor, cs.size_label, cs.price
             FROM cakes c
             INNER JOIN cake_sizes cs ON cs.cake_id = c.cake_id
             WHERE c.cake_id = ? AND c.is_active = 1
               AND cs.size_label = ? AND cs.is_available = 1
             LIMIT 1"
        );
        if ($pStmt) {
            $pStmt->bind_param("is", $selectedCakeId, $cake_size);
            $pStmt->execute();
            $found = $pStmt->get_result()->fetch_assoc();
            $pStmt->close();

            if ($found) {
                $resolvedCakeId = (int) $found['cake_id'];
                $cake_flavor = (string) $found['flavor'];
                $cake_size = (string) $found['size_label'];
                $base_price = (float) $found['price'];
            }
        }
    }

    // Fallback pricing if not resolved from DB catalog
    if ($base_price <= 0) {
        $base_price = 2000.0;
        if ($cake_size === "Medium") {
            $base_price = 3500.0;
        } elseif ($cake_size === "Large") {
            $base_price = 5000.0;
        }
    }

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
        $hasOrderCakeCol = false;
        $colRes = $conn->query("SHOW COLUMNS FROM orders LIKE 'cake_id'");
        if ($colRes && $colRes->num_rows > 0) {
            $hasOrderCakeCol = true;
        }

        if ($hasOrderCakeCol) {
            $sql = "INSERT INTO orders (user_id, cake_id, flavor, size, custom_message, price, pickup_date, image_path, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("iisssdss", $user_id, $resolvedCakeId, $cake_flavor, $cake_size, $custom_message, $base_price, $pickup_date, $target_file);
            }
        } else {
            $sql = "INSERT INTO orders (user_id, flavor, size, custom_message, price, pickup_date, image_path, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending')";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("isssdss", $user_id, $cake_flavor, $cake_size, $custom_message, $base_price, $pickup_date, $target_file);
            }
        }

        if (!empty($stmt) && $stmt->execute()) {
            $success_msg = "Order submitted successfully! Your total is KES " . number_format($base_price);
        } else {
            $error_msg = "Database communication error. Order execution failed.";
        }
        if (!empty($stmt)) {
            $stmt->close();
        }
    }
}

// Build JS payload for dynamic size options, prices, and images per cake
$jsCatalog = [];
foreach ($catalogCakes as $idx => $cItem) {
    $cid = (int) $cItem['cake_id'];
    $lookupKey = $catalogReady ? $cid : ($idx === 0 ? 0 : -$idx);
    $cSizes = $sizesByCake[$lookupKey] ?? [];
    $rawImage = trim((string) ($cItem['image_path'] ?? ''));
    $jsCatalog[] = [
        'cake_id' => $cid,
        'name' => (string) $cItem['name'],
        'flavor' => (string) $cItem['flavor'],
        'description' => (string) ($cItem['description'] ?? ''),
        'image' => $rawImage !== '' ? ltrim($rawImage, '/') : '',
        'sizes' => array_map(static function ($sz) {
            return [
                'label' => (string) $sz['size_label'],
                'serves' => (string) ($sz['serves_info'] ?? ''),
                'price' => (float) $sz['price'],
            ];
        }, $cSizes),
    ];
}

$firstCake = $jsCatalog[0] ?? ['cake_id' => 0, 'flavor' => '', 'description' => '', 'image' => '', 'sizes' => []];
$firstSizes = $firstCake['sizes'] ?? [];
$initialPrice = !empty($firstSizes) ? (float) $firstSizes[0]['price'] : 2000.0;
$initialImage = (string) ($firstCake['image'] ?? '');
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
            gap: 16px;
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

        .cake-preview-box {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .cake-preview-thumb {
            width: 64px;
            height: 64px;
            object-fit: cover;
            border-radius: 12px;
            border: 1px solid rgba(255, 10, 133, 0.45);
            flex-shrink: 0;
        }

        .cake-preview-desc {
            font-size: 0.82rem;
            color: var(--text-muted);
            text-transform: none;
            letter-spacing: normal;
            margin-top: 4px;
            max-width: 360px;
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
                <div class="cake-preview-box">
                    <img id="cakePreviewImg" class="cake-preview-thumb"
                        src="<?php echo htmlspecialchars($initialImage, ENT_QUOTES, 'UTF-8'); ?>"
                        alt="<?php echo htmlspecialchars($firstCake['name'] ?? 'Selected Cake', ENT_QUOTES, 'UTF-8'); ?>"
                        style="<?php echo $initialImage !== '' ? '' : 'display:none;'; ?>"
                        onerror="this.style.display='none';">
                    <div>
                        <span>Estimated Price Summary</span>
                        <p id="cakePreviewDesc" class="cake-preview-desc"
                            style="<?php echo !empty($firstCake['description']) ? '' : 'display:none;'; ?>">
                            <?php echo htmlspecialchars((string) ($firstCake['description'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                    </div>
                </div>
                <h3 id="livePriceDisplay">KES <?php echo number_format($initialPrice); ?></h3>
            </div>

            <form action="index.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="cake_id" id="cakeIdInput" value="<?php echo (int) $firstCake['cake_id']; ?>">
                <input type="hidden" name="cake_flavor" id="cakeFlavorInput"
                    value="<?php echo htmlspecialchars($firstCake['flavor'], ENT_QUOTES, 'UTF-8'); ?>">

                <div class="form-row">
                    <div class="form-group">
                        <label>Cake &amp; Flavor</label>
                        <select id="cakeSelect" class="form-control"
                            style="appearance: none; background-image: url('data:image/svg+xml;utf8,<svg fill=%27%23837194%27 height=%2724%27 viewBox=%270 0 24 24%27 width=%2724%27 xmlns=%27http://www.w3.org/2000/svg%27><path d=%27M7 10l5 5 5-5z%27/></svg>'); background-repeat: no-repeat; background-position: right 15px center;"
                            required>
                            <?php foreach ($jsCatalog as $idx => $cItem): ?>
                                <?php
                                $labelText = $cItem['name'] . ($cItem['flavor'] !== '' && strcasecmp($cItem['name'], $cItem['flavor']) !== 0 ? ' (' . $cItem['flavor'] . ')' : '');
                                ?>
                                <option value="<?php echo (int) $idx; ?>" <?php echo $idx === 0 ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($labelText, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Size Dimension Tier</label>
                        <select name="cake_size" id="cakeSizeSelect" class="form-control"
                            style="appearance: none; background-image: url('data:image/svg+xml;utf8,<svg fill=%27%23837194%27 height=%2724%27 viewBox=%270 0 24 24%27 width=%2724%27 xmlns=%27http://www.w3.org/2000/svg%27><path d=%27M7 10l5 5 5-5z%27/></svg>'); background-repeat: no-repeat; background-position: right 15px center;"
                            required>
                            <?php foreach ($firstSizes as $sIdx => $sz): ?>
                                <?php
                                $optionTitle = $sz['label'] . ($sz['serves'] !== '' ? ' (' . $sz['serves'] . ')' : '') . ' — KES ' . number_format((float) $sz['price']);
                                ?>
                                <option value="<?php echo htmlspecialchars($sz['label'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-cost="<?php echo htmlspecialchars((string) $sz['price'], ENT_QUOTES, 'UTF-8'); ?>"
                                    <?php echo $sIdx === 0 ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($optionTitle, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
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
            const catalog = <?php echo json_encode($jsCatalog, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
            const cakeSelect = document.getElementById("cakeSelect");
            const sizeSelect = document.getElementById("cakeSizeSelect");
            const cakeIdInput = document.getElementById("cakeIdInput");
            const cakeFlavorInput = document.getElementById("cakeFlavorInput");
            const priceDisplay = document.getElementById("livePriceDisplay");
            const previewImg = document.getElementById("cakePreviewImg");
            const previewDesc = document.getElementById("cakePreviewDesc");

            function updatePriceDisplay() {
                if (!sizeSelect || !priceDisplay) return;
                const activeOption = sizeSelect.options[sizeSelect.selectedIndex];
                if (!activeOption) return;
                const cost = parseFloat(activeOption.getAttribute("data-cost") || "0");
                priceDisplay.textContent = "KES " + cost.toLocaleString();
            }

            function populateSizesForCake(index) {
                const cake = catalog[index];
                if (!cake || !sizeSelect) return;

                if (cakeIdInput) cakeIdInput.value = cake.cake_id || 0;
                if (cakeFlavorInput) cakeFlavorInput.value = cake.flavor || cake.name || "";

                if (previewImg) {
                    if (cake.image) {
                        previewImg.src = cake.image;
                        previewImg.alt = cake.name || "Selected Cake";
                        previewImg.style.display = "block";
                    } else {
                        previewImg.removeAttribute("src");
                        previewImg.style.display = "none";
                    }
                }

                if (previewDesc) {
                    if (cake.description) {
                        previewDesc.textContent = cake.description;
                        previewDesc.style.display = "block";
                    } else {
                        previewDesc.textContent = "";
                        previewDesc.style.display = "none";
                    }
                }

                sizeSelect.innerHTML = "";
                const sizes = Array.isArray(cake.sizes) ? cake.sizes : [];

                sizes.forEach((sz, i) => {
                    const opt = document.createElement("option");
                    opt.value = sz.label;
                    opt.setAttribute("data-cost", String(sz.price));
                    const servesPart = sz.serves ? ` (${sz.serves})` : "";
                    opt.textContent = `${sz.label}${servesPart} — KES ${Number(sz.price).toLocaleString()}`;
                    if (i === 0) opt.selected = true;
                    sizeSelect.appendChild(opt);
                });

                updatePriceDisplay();
            }

            if (cakeSelect) {
                cakeSelect.addEventListener("change", () => {
                    populateSizesForCake(parseInt(cakeSelect.value, 10) || 0);
                });
            }

            if (sizeSelect) {
                sizeSelect.addEventListener("change", updatePriceDisplay);
            }

            updatePriceDisplay();
        });
    </script>
</body>

</html>