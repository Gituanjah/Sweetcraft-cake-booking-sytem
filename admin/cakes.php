<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/admin_guard.php';
require_once __DIR__ . '/admin_helpers.php';
require_once __DIR__ . '/admin_layout.php';

$pageTitle = 'Cakes, Flavors & Size Pricing';
$csrfKey = 'admin_cakes_csrf';
$csrfToken = ensure_csrf_token($csrfKey);

$message = '';
$messageType = 'success';

$tablesReady = true;
$checkCakes = $conn->query("SHOW TABLES LIKE 'cakes'");
$checkSizes = $conn->query("SHOW TABLES LIKE 'cake_sizes'");
if (!$checkCakes || $checkCakes->num_rows === 0 || !$checkSizes || $checkSizes->num_rows === 0) {
  $tablesReady = false;
  $message = 'Please import Database/database_admin_update.sql first to create the cakes and cake_sizes tables.';
  $messageType = 'error';
}

if ($tablesReady && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $postedToken = $_POST['csrf_token'] ?? '';
  if (!verify_csrf_token($postedToken, $csrfKey)) {
    $message = 'Security check failed. Please refresh and try again.';
    $messageType = 'error';
  } else {
    // 1. Create new cake item/flavor + initial size prices
    if (isset($_POST['add_cake'])) {
      $name = trim((string) ($_POST['name'] ?? ''));
      $flavor = trim((string) ($_POST['flavor'] ?? ''));
      $category = trim((string) ($_POST['category'] ?? 'Signature'));
      $description = trim((string) ($_POST['description'] ?? ''));
      $isActive = isset($_POST['is_active']) ? 1 : 0;

      $sizeLabels = $_POST['size_label'] ?? [];
      $sizeServes = $_POST['size_serves'] ?? [];
      $sizePrices = $_POST['size_price'] ?? [];

      if ($name === '' || $flavor === '') {
        $message = 'Cake name and flavor are required.';
        $messageType = 'error';
      } else {
        $upload = upload_cake_image($_FILES['cake_image'] ?? [], __DIR__ . '/..');
        if (!$upload['ok']) {
          $message = (string) $upload['error'];
          $messageType = 'error';
        } else {
          try {
            $conn->begin_transaction();
            $imgPath = $upload['path'];

            $stmt = $conn->prepare(
              "INSERT INTO cakes (name, flavor, category, description, image_path, is_active)
               VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param('sssssi', $name, $flavor, $category, $description, $imgPath, $isActive);
            $stmt->execute();
            $cakeId = (int) $conn->insert_id;
            $stmt->close();

            $sizeStmt = $conn->prepare(
              "INSERT INTO cake_sizes (cake_id, size_label, serves_info, price, is_available, sort_order)
               VALUES (?, ?, ?, ?, 1, ?)"
            );
            $insertedSizes = 0;
            for ($i = 0; $i < count($sizeLabels); $i++) {
              $lbl = trim((string) ($sizeLabels[$i] ?? ''));
              $srv = trim((string) ($sizeServes[$i] ?? ''));
              $prc = filter_var($sizePrices[$i] ?? null, FILTER_VALIDATE_FLOAT);
              if ($lbl !== '' && $prc !== false && $prc > 0) {
                $sort = $i + 1;
                $sizeStmt->bind_param('issdi', $cakeId, $lbl, $srv, $prc, $sort);
                $sizeStmt->execute();
                $insertedSizes++;
              }
            }
            $sizeStmt->close();

            $conn->commit();
            $message = 'Added "' . $name . '" (' . $flavor . ') with ' . $insertedSizes . ' size price(s).';
          } catch (Throwable $e) {
            $conn->rollback();
            error_log('Add cake error: ' . $e->getMessage());
            $message = 'Could not save cake item. Check if duplicate size labels were entered.';
            $messageType = 'error';
          }
        }
      }
    }

    // 2. Update existing cake details & image
    if (isset($_POST['update_cake'])) {
      $cakeId = filter_input(INPUT_POST, 'cake_id', FILTER_VALIDATE_INT);
      $name = trim((string) ($_POST['name'] ?? ''));
      $flavor = trim((string) ($_POST['flavor'] ?? ''));
      $category = trim((string) ($_POST['category'] ?? 'Signature'));
      $description = trim((string) ($_POST['description'] ?? ''));
      $isActive = isset($_POST['is_active']) ? 1 : 0;

      if (!$cakeId || $cakeId < 1 || $name === '' || $flavor === '') {
        $message = 'Valid cake ID, name, and flavor are required.';
        $messageType = 'error';
      } else {
        $upload = upload_cake_image($_FILES['cake_image'] ?? [], __DIR__ . '/..');
        if (!$upload['ok']) {
          $message = (string) $upload['error'];
          $messageType = 'error';
        } else {
          if ($upload['path'] !== null) {
            $imgPath = $upload['path'];
            $stmt = $conn->prepare(
              "UPDATE cakes SET name = ?, flavor = ?, category = ?, description = ?, image_path = ?, is_active = ? WHERE cake_id = ?"
            );
            $stmt->bind_param('sssssii', $name, $flavor, $category, $description, $imgPath, $isActive, $cakeId);
          } else {
            $stmt = $conn->prepare(
              "UPDATE cakes SET name = ?, flavor = ?, category = ?, description = ?, is_active = ? WHERE cake_id = ?"
            );
            $stmt->bind_param('ssssii', $name, $flavor, $category, $description, $isActive, $cakeId);
          }
          $stmt->execute();
          $stmt->close();
          $message = 'Updated cake "' . $name . '".';
        }
      }
    }

    // 3. Toggle active/inactive status of a cake
    if (isset($_POST['toggle_cake_active'])) {
      $cakeId = filter_input(INPUT_POST, 'cake_id', FILTER_VALIDATE_INT);
      $targetActive = (int) ($_POST['target_active'] ?? 0) === 1 ? 1 : 0;
      if ($cakeId && $cakeId > 0) {
        $stmt = $conn->prepare("UPDATE cakes SET is_active = ? WHERE cake_id = ?");
        $stmt->bind_param('ii', $targetActive, $cakeId);
        $stmt->execute();
        $stmt->close();
        $message = 'Cake #' . $cakeId . ' is now ' . ($targetActive === 1 ? 'Active' : 'Inactive') . '.';
      }
    }

    // 4. Add or update a size price for a cake
    if (isset($_POST['save_size_price'])) {
      $cakeId = filter_input(INPUT_POST, 'cake_id', FILTER_VALIDATE_INT);
      $sizeId = filter_input(INPUT_POST, 'size_id', FILTER_VALIDATE_INT);
      $sizeLabel = trim((string) ($_POST['size_label'] ?? ''));
      $servesInfo = trim((string) ($_POST['serves_info'] ?? ''));
      $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
      $isAvail = isset($_POST['is_available']) ? 1 : 0;

      if (!$cakeId || $cakeId < 1 || $sizeLabel === '' || $price === false || $price <= 0) {
        $message = 'Provide a valid size name and positive price.';
        $messageType = 'error';
      } else {
        if ($sizeId && $sizeId > 0) {
          $stmt = $conn->prepare(
            "UPDATE cake_sizes SET size_label = ?, serves_info = ?, price = ?, is_available = ? WHERE size_id = ? AND cake_id = ?"
          );
          $stmt->bind_param('ssdiii', $sizeLabel, $servesInfo, $price, $isAvail, $sizeId, $cakeId);
          $stmt->execute();
          $stmt->close();
          $message = 'Updated size "' . $sizeLabel . '" price to ' . format_ksh($price) . '.';
        } else {
          $stmt = $conn->prepare(
            "INSERT INTO cake_sizes (cake_id, size_label, serves_info, price, is_available)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE serves_info = VALUES(serves_info), price = VALUES(price), is_available = VALUES(is_available)"
          );
          $stmt->bind_param('issdi', $cakeId, $sizeLabel, $servesInfo, $price, $isAvail);
          $stmt->execute();
          $stmt->close();
          $message = 'Saved size "' . $sizeLabel . '" (' . format_ksh($price) . ') for cake #' . $cakeId . '.';
        }
      }
    }

    // 5. Delete a size row
    if (isset($_POST['delete_size'])) {
      $sizeId = filter_input(INPUT_POST, 'size_id', FILTER_VALIDATE_INT);
      if ($sizeId && $sizeId > 0) {
        $stmt = $conn->prepare("DELETE FROM cake_sizes WHERE size_id = ?");
        $stmt->bind_param('i', $sizeId);
        $stmt->execute();
        $stmt->close();
        $message = 'Removed size option.';
      }
    }
  }

  $csrfToken = rotate_csrf_token($csrfKey);
}

$cakes = [];
$sizesByCake = [];

if ($tablesReady) {
  $res = $conn->query("SELECT * FROM cakes ORDER BY is_active DESC, name ASC");
  if ($res) {
    while ($row = $res->fetch_assoc()) {
      $cakes[] = $row;
    }
  }

  $sRes = $conn->query("SELECT * FROM cake_sizes ORDER BY sort_order ASC, price ASC");
  if ($sRes) {
    while ($sRow = $sRes->fetch_assoc()) {
      $sizesByCake[(int) $sRow['cake_id']][] = $sRow;
    }
  }
}

$unreadAlerts = count_admin_unread_notifications($conn);
render_admin_head($pageTitle);
?>
<main class="admin-shell">
  <header class="admin-topbar">
    <div>
      <h1 class="admin-brand-title">Cakes, Flavors &amp; Size Pricing</h1>
      <p class="admin-subtext">Manage cake items, flavors, availability, and configurable prices per size.</p>
    </div>
  </header>

  <?php render_admin_nav('cakes.php', $unreadAlerts); ?>

  <?php if ($message !== ''): ?>
    <div class="admin-alert <?= $messageType === 'error' ? 'error' : '' ?>" role="status" aria-live="polite">
      <?= h($message) ?>
    </div>
  <?php endif; ?>

  <?php if ($tablesReady): ?>
    <section class="admin-card">
      <h2>Add New Cake / Flavor</h2>
      <p class="admin-section-intro">Set initial prices per size (Small, Medium, Large, or custom sizes).</p>
      <form method="POST" action="cakes.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
        <div class="admin-form-grid">
          <div class="admin-field">
            <label for="cake_name">Cake / Item Name *</label>
            <input id="cake_name" type="text" name="name" required placeholder="e.g. Black Forest Delight">
          </div>
          <div class="admin-field">
            <label for="cake_flavor">Flavor *</label>
            <input id="cake_flavor" type="text" name="flavor" required placeholder="e.g. Black Forest">
          </div>
          <div class="admin-field">
            <label for="cake_category">Category</label>
            <input id="cake_category" type="text" name="category" value="Signature">
          </div>
          <div class="admin-field">
            <label for="cake_image">Image (Optional)</label>
            <input id="cake_image" type="file" name="cake_image" accept="image/*">
          </div>
        </div>
        <div class="admin-field" style="margin-bottom:14px;">
          <label for="cake_desc">Description</label>
          <textarea id="cake_desc" name="description"
            placeholder="Short description of sponge, frosting, or filling..."></textarea>
        </div>

        <h3>Prices Per Size</h3>
        <div class="admin-form-grid">
          <?php
          $defaultSizes = [
            ['Small', '6-8 servings', '2000'],
            ['Medium', '12-16 servings', '3500'],
            ['Large', '20-25 servings', '5000'],
          ];
          foreach ($defaultSizes as $idx => [$defLbl, $defSrv, $defPrc]):
            ?>
            <div class="admin-card" style="padding:14px;margin-bottom:0;">
              <div class="admin-field" style="margin-bottom:8px;">
                <label>Size Label</label>
                <input type="text" name="size_label[]" value="<?= h($defLbl) ?>">
              </div>
              <div class="admin-field" style="margin-bottom:8px;">
                <label>Serving Note</label>
                <input type="text" name="size_serves[]" value="<?= h($defSrv) ?>">
              </div>
              <div class="admin-field">
                <label>Price (KSh)</label>
                <input type="number" step="0.01" min="0" name="size_price[]" value="<?= h($defPrc) ?>">
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="admin-inline-form" style="margin-top:14px;">
          <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;">
            <input type="checkbox" name="is_active" value="1" checked> Active on menu
          </label>
          <button type="submit" name="add_cake" class="admin-btn admin-btn-success">Save Cake &amp; Size Prices</button>
        </div>
      </form>
    </section>

    <section class="admin-card">
      <h2>Catalog &amp; Size Pricing (<?= count($cakes) ?> Cakes)</h2>
      <?php if (empty($cakes)): ?>
        <p class="admin-empty">No cakes in catalog yet.</p>
      <?php else: ?>
        <?php foreach ($cakes as $cake): ?>
          <?php $cid = (int) $cake['cake_id']; ?>
          <?php $cSizes = $sizesByCake[$cid] ?? []; ?>
          <article class="admin-card" style="background:rgba(24,6,36,.75);">
            <div
              style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:12px;">
              <div class="admin-inline-form">
                <?php if (!empty($cake['image_path'])): ?>
                  <img class="admin-thumb" src="../<?= h(ltrim((string) $cake['image_path'], '/')) ?>"
                    alt="<?= h($cake['name']) ?>">
                <?php endif; ?>
                <div>
                  <h3 style="margin:0 0 4px;">#<?= $cid ?> · <?= h($cake['name']) ?> <span class="admin-muted">(Flavor:
                      <?= h($cake['flavor']) ?>)</span></h3>
                  <span class="admin-pill <?= (int) $cake['is_active'] === 1 ? 'pill-active' : 'pill-inactive' ?>">
                    <?= (int) $cake['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                  </span>
                  <span class="admin-muted" style="margin-left:8px;font-size:.85rem;">Category:
                    <?= h($cake['category']) ?></span>
                </div>
              </div>

              <form method="POST" action="cakes.php" class="admin-inline-form">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                <input type="hidden" name="cake_id" value="<?= $cid ?>">
                <input type="hidden" name="target_active" value="<?= (int) $cake['is_active'] === 1 ? '0' : '1' ?>">
                <button type="submit" name="toggle_cake_active"
                  class="admin-btn admin-btn-sm <?= (int) $cake['is_active'] === 1 ? 'admin-btn-danger' : 'admin-btn-success' ?>">
                  <?= (int) $cake['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                </button>
              </form>
            </div>

            <form method="POST" action="cakes.php" enctype="multipart/form-data" style="margin-bottom:16px;">
              <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
              <input type="hidden" name="cake_id" value="<?= $cid ?>">
              <div class="admin-form-grid">
                <div class="admin-field">
                  <label>Name</label>
                  <input type="text" name="name" value="<?= h($cake['name']) ?>" required>
                </div>
                <div class="admin-field">
                  <label>Flavor</label>
                  <input type="text" name="flavor" value="<?= h($cake['flavor']) ?>" required>
                </div>
                <div class="admin-field">
                  <label>Category</label>
                  <input type="text" name="category" value="<?= h($cake['category']) ?>">
                </div>
                <div class="admin-field">
                  <label>Replace Image</label>
                  <input type="file" name="cake_image" accept="image/*">
                </div>
              </div>
              <div class="admin-inline-form">
                <input type="text" name="description" value="<?= h($cake['description'] ?? '') ?>"
                  placeholder="Description..."
                  style="flex:1;min-width:220px;padding:8px 10px;border-radius:8px;background:#1a0626;color:#fff;border:1px solid rgba(255,255,255,.2);">
                <label style="display:inline-flex;align-items:center;gap:5px;font-size:.86rem;">
                  <input type="checkbox" name="is_active" value="1" <?= (int) $cake['is_active'] === 1 ? 'checked' : '' ?>>
                  Active
                </label>
                <button type="submit" name="update_cake" class="admin-btn admin-btn-sm">Update Cake</button>
              </div>
            </form>

            <h4 style="margin:0 0 8px;color:#ffcbd6;">Size Prices</h4>
            <div class="admin-table-wrap">
              <table class="admin-table" style="min-width:520px;">
                <thead>
                  <tr>
                    <th>Size</th>
                    <th>Serving Note</th>
                    <th>Price (KSh)</th>
                    <th>Available</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($cSizes as $sz): ?>
                    <tr>
                      <form method="POST" action="cakes.php">
                        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                        <input type="hidden" name="cake_id" value="<?= $cid ?>">
                        <input type="hidden" name="size_id" value="<?= (int) $sz['size_id'] ?>">
                        <td><input type="text" name="size_label" value="<?= h($sz['size_label']) ?>" required
                            style="padding:6px 8px;border-radius:6px;background:#1a0626;color:#fff;border:1px solid rgba(255,255,255,.2);width:120px;">
                        </td>
                        <td><input type="text" name="serves_info" value="<?= h($sz['serves_info'] ?? '') ?>"
                            style="padding:6px 8px;border-radius:6px;background:#1a0626;color:#fff;border:1px solid rgba(255,255,255,.2);width:150px;">
                        </td>
                        <td><input type="number" step="0.01" min="0.01" name="price" value="<?= h($sz['price']) ?>" required
                            style="padding:6px 8px;border-radius:6px;background:#1a0626;color:#fff;border:1px solid rgba(255,255,255,.2);width:120px;">
                        </td>
                        <td><input type="checkbox" name="is_available" value="1" <?= (int) $sz['is_available'] === 1 ? 'checked' : '' ?>></td>
                        <td class="admin-inline-form">
                          <button type="submit" name="save_size_price"
                            class="admin-btn admin-btn-success admin-btn-sm">Save</button>
                      </form>
                      <form method="POST" action="cakes.php" onsubmit="return confirm('Delete this size option?');">
                        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                        <input type="hidden" name="size_id" value="<?= (int) $sz['size_id'] ?>">
                        <button type="submit" name="delete_size" class="admin-btn admin-btn-danger admin-btn-sm">Delete</button>
                      </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>

                  <!-- Add new size row -->
                  <tr>
                    <form method="POST" action="cakes.php">
                      <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                      <input type="hidden" name="cake_id" value="<?= $cid ?>">
                      <td><input type="text" name="size_label" placeholder="e.g. X-Large" required
                          style="padding:6px 8px;border-radius:6px;background:#1a0626;color:#fff;border:1px solid rgba(255,255,255,.2);width:120px;">
                      </td>
                      <td><input type="text" name="serves_info" placeholder="30+ servings"
                          style="padding:6px 8px;border-radius:6px;background:#1a0626;color:#fff;border:1px solid rgba(255,255,255,.2);width:150px;">
                      </td>
                      <td><input type="number" step="0.01" min="0.01" name="price" placeholder="6500" required
                          style="padding:6px 8px;border-radius:6px;background:#1a0626;color:#fff;border:1px solid rgba(255,255,255,.2);width:120px;">
                      </td>
                      <td><input type="checkbox" name="is_available" value="1" checked></td>
                      <td>
                        <button type="submit" name="save_size_price" class="admin-btn admin-btn-sm">+ Add Size</button>
                      </td>
                    </form>
                  </tr>
                </tbody>
              </table>
            </div>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</main>
</body>

</html>