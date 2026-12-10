<?php
/* =========================================================
   HOTELLUX RESTAURANT - MENU MANAGEMENT
   Categories + Menu Items | Secure CRUD | Image Uploads
========================================================= */

require_once __DIR__ . '/../../admin/includes/auth_check.php';

if (!function_exists('hotelLuxRequirePermission')) {
    http_response_code(403);
    exit('Access denied.');
}

hotelLuxRequirePermission('restaurant_menu');

if (!defined('HOTELLUX_RESTAURANT_ACCESS')) {
    define('HOTELLUX_RESTAURANT_ACCESS', true);
}

require_once __DIR__ . '/../config/restaurant_config.php';
require_once __DIR__ . '/../includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ---------------------------------------------------------
   HELPERS
--------------------------------------------------------- */

function menuEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function menuRedirect(string $url = 'menu.php'): void
{
    header('Location: ' . $url);
    exit;
}

function menuFlash(string $type, string $message): void
{
    $_SESSION['restaurant_menu_flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

function menuDeleteImage(?string $image): void
{
    if (!$image) {
        return;
    }

    $prefix = 'assets/images/menu/';

    if (strpos($image, $prefix) !== 0) {
        return;
    }

    $filename = basename($image);
    $path = __DIR__ . '/../assets/images/menu/' . $filename;

    if (is_file($path)) {
        @unlink($path);
    }
}

function menuUploadImage(array $file): ?string
{
    if (
        !isset($file['error']) ||
        $file['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Image upload failed. Please try again.');
    }

    if ($file['size'] > 3 * 1024 * 1024) {
        throw new RuntimeException('Image size must not exceed 3 MB.');
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Invalid image upload.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Only JPG, PNG and WebP images are allowed.');
    }

    $directory = __DIR__ . '/../assets/images/menu/';

    if (!is_dir($directory)) {
        if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create menu image directory.');
        }
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $destination = $directory . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('Unable to save uploaded image.');
    }

    return 'assets/images/menu/' . $filename;
}

function menuImageUrl(?string $image): string
{
    if (!$image) {
        return '';
    }

    $prefix = 'assets/images/menu/';

    if (strpos($image, $prefix) !== 0) {
        return '';
    }

    return '../' . $image;
}

/* ---------------------------------------------------------
   CSRF
--------------------------------------------------------- */

if (empty($_SESSION['restaurant_menu_csrf'])) {
    $_SESSION['restaurant_menu_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['restaurant_menu_csrf'];

/* ---------------------------------------------------------
   POST ACTIONS
--------------------------------------------------------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        menuFlash('error', 'Security validation failed. Please try again.');
        menuRedirect();
    }

    $action = $_POST['action'] ?? '';

    try {

        /* =============================================
           CREATE CATEGORY
        ============================================= */

        if ($action === 'create_category' || $action === 'update_category') {

            $categoryId = (int)($_POST['category_id'] ?? 0);
            $categoryName = trim($_POST['category_name'] ?? '');
            $description = trim($_POST['category_description'] ?? '');
            $sortOrder = max(0, (int)($_POST['sort_order'] ?? 0));
            $status = $_POST['category_status'] ?? 'active';

            if ($categoryName === '' || mb_strlen($categoryName) > 100) {
                throw new RuntimeException('Enter a valid category name (maximum 100 characters).');
            }

            if (!in_array($status, ['active', 'inactive'], true)) {
                throw new RuntimeException('Invalid category status.');
            }

            if ($action === 'create_category') {

                $stmt = $conn->prepare("
                    INSERT INTO restaurant_categories
                    (category_name, description, sort_order, status)
                    VALUES (?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    'ssis',
                    $categoryName,
                    $description,
                    $sortOrder,
                    $status
                );

                $stmt->execute();
                $stmt->close();

                menuFlash('success', 'Category created successfully.');

            } else {

                if ($categoryId <= 0) {
                    throw new RuntimeException('Invalid category.');
                }

                $stmt = $conn->prepare("
                    UPDATE restaurant_categories
                    SET category_name = ?,
                        description = ?,
                        sort_order = ?,
                        status = ?
                    WHERE id = ?
                ");

                $stmt->bind_param(
                    'ssisi',
                    $categoryName,
                    $description,
                    $sortOrder,
                    $status,
                    $categoryId
                );

                $stmt->execute();
                $stmt->close();

                menuFlash('success', 'Category updated successfully.');
            }

            menuRedirect();
        }

        /* =============================================
           CATEGORY STATUS
        ============================================= */

        if ($action === 'toggle_category') {

            $categoryId = (int)($_POST['category_id'] ?? 0);

            $stmt = $conn->prepare("
                UPDATE restaurant_categories
                SET status = IF(status = 'active', 'inactive', 'active')
                WHERE id = ?
            ");

            $stmt->bind_param('i', $categoryId);
            $stmt->execute();

            $changed = $stmt->affected_rows;
            $stmt->close();

            menuFlash(
                $changed > 0 ? 'success' : 'error',
                $changed > 0
                    ? 'Category status updated.'
                    : 'Category not found or no change made.'
            );

            menuRedirect();
        }

        /* =============================================
           DELETE CATEGORY
        ============================================= */

        if ($action === 'delete_category') {

            $categoryId = (int)($_POST['category_id'] ?? 0);

            $stmt = $conn->prepare("
                SELECT COUNT(*) AS total
                FROM restaurant_menu_items
                WHERE category_id = ?
            ");

            $stmt->bind_param('i', $categoryId);
            $stmt->execute();
            $count = $stmt->get_result()->fetch_assoc()['total'] ?? 0;
            $stmt->close();

            if ((int)$count > 0) {
                throw new RuntimeException(
                    'This category contains menu items. Move or remove those items before deleting it.'
                );
            }

            $stmt = $conn->prepare("
                DELETE FROM restaurant_categories WHERE id = ?
            ");

            $stmt->bind_param('i', $categoryId);
            $stmt->execute();
            $stmt->close();

            menuFlash('success', 'Category deleted successfully.');
            menuRedirect();
        }

        /* =============================================
           CREATE / UPDATE MENU ITEM
        ============================================= */

        if ($action === 'create_item' || $action === 'update_item') {

            $itemId = (int)($_POST['item_id'] ?? 0);
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $itemName = trim($_POST['item_name'] ?? '');
            $description = trim($_POST['item_description'] ?? '');
            $price = (float)($_POST['price'] ?? 0);
            $foodType = $_POST['food_type'] ?? 'veg';
            $preparationTime = (int)($_POST['preparation_time'] ?? 15);
            $isAvailable = isset($_POST['is_available']) ? 1 : 0;
            $isFeatured = isset($_POST['is_featured']) ? 1 : 0;

            if ($categoryId <= 0) {
                throw new RuntimeException('Please select a category.');
            }

            if ($itemName === '' || mb_strlen($itemName) > 150) {
                throw new RuntimeException('Enter a valid item name (maximum 150 characters).');
            }

            if (!is_numeric($_POST['price'] ?? null) || $price < 0 || $price > 99999999) {
                throw new RuntimeException('Enter a valid item price.');
            }

            if (!in_array($foodType, ['veg', 'non_veg', 'egg'], true)) {
                throw new RuntimeException('Select a valid food type.');
            }

            if ($preparationTime < 0 || $preparationTime > 600) {
                throw new RuntimeException('Preparation time must be between 0 and 600 minutes.');
            }

            $stmt = $conn->prepare("
                SELECT id FROM restaurant_categories WHERE id = ?
            ");

            $stmt->bind_param('i', $categoryId);
            $stmt->execute();
            $categoryExists = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            if (!$categoryExists) {
                throw new RuntimeException('Selected category does not exist.');
            }

            $oldImage = null;

            if ($action === 'update_item') {

                $stmt = $conn->prepare("
                    SELECT image
                    FROM restaurant_menu_items
                    WHERE id = ?
                ");

                $stmt->bind_param('i', $itemId);
                $stmt->execute();
                $existingItem = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$existingItem) {
                    throw new RuntimeException('Menu item not found.');
                }

                $oldImage = $existingItem['image'];
            }

            $newImage = menuUploadImage($_FILES['item_image'] ?? []);

            $image = $newImage ?? $oldImage;

            if ($action === 'create_item') {

                $stmt = $conn->prepare("
                    INSERT INTO restaurant_menu_items
                    (
                        category_id,
                        item_name,
                        description,
                        price,
                        image,
                        food_type,
                        preparation_time,
                        is_available,
                        is_featured
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    'issdssiii',
                    $categoryId,
                    $itemName,
                    $description,
                    $price,
                    $image,
                    $foodType,
                    $preparationTime,
                    $isAvailable,
                    $isFeatured
                );

                $stmt->execute();
                $stmt->close();

                menuFlash('success', 'Menu item added successfully.');

            } else {

                $stmt = $conn->prepare("
                    UPDATE restaurant_menu_items
                    SET category_id = ?,
                        item_name = ?,
                        description = ?,
                        price = ?,
                        image = ?,
                        food_type = ?,
                        preparation_time = ?,
                        is_available = ?,
                        is_featured = ?
                    WHERE id = ?
                ");

                $stmt->bind_param(
                    'issdssiiii',
                    $categoryId,
                    $itemName,
                    $description,
                    $price,
                    $image,
                    $foodType,
                    $preparationTime,
                    $isAvailable,
                    $isFeatured,
                    $itemId
                );

                $stmt->execute();
                $stmt->close();

                if ($newImage && $oldImage) {
                    menuDeleteImage($oldImage);
                }

                menuFlash('success', 'Menu item updated successfully.');
            }

            menuRedirect();
        }

        /* =============================================
           ITEM AVAILABILITY
        ============================================= */

        if ($action === 'toggle_item') {

            $itemId = (int)($_POST['item_id'] ?? 0);

            $stmt = $conn->prepare("
                UPDATE restaurant_menu_items
                SET is_available = IF(is_available = 1, 0, 1)
                WHERE id = ?
            ");

            $stmt->bind_param('i', $itemId);
            $stmt->execute();

            $changed = $stmt->affected_rows;
            $stmt->close();

            menuFlash(
                $changed > 0 ? 'success' : 'error',
                $changed > 0 ? 'Item availability updated.' : 'Item not found or no change made.'
            );

            menuRedirect();
        }

        /* =============================================
           FEATURED ITEM
        ============================================= */

        if ($action === 'toggle_featured') {

            $itemId = (int)($_POST['item_id'] ?? 0);

            $stmt = $conn->prepare("
                UPDATE restaurant_menu_items
                SET is_featured = IF(is_featured = 1, 0, 1)
                WHERE id = ?
            ");

            $stmt->bind_param('i', $itemId);
            $stmt->execute();

            $changed = $stmt->affected_rows;
            $stmt->close();

            menuFlash(
                $changed > 0 ? 'success' : 'error',
                $changed > 0 ? 'Featured status updated.' : 'Item not found or no change made.'
            );

            menuRedirect();
        }

        /* =============================================
           DELETE ITEM SAFELY
        ============================================= */

        if ($action === 'delete_item') {

            $itemId = (int)($_POST['item_id'] ?? 0);

            $stmt = $conn->prepare("
                SELECT image
                FROM restaurant_menu_items
                WHERE id = ?
            ");

            $stmt->bind_param('i', $itemId);
            $stmt->execute();
            $item = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$item) {
                throw new RuntimeException('Menu item not found.');
            }

            $stmt = $conn->prepare("
                SELECT COUNT(*) AS total
                FROM restaurant_order_items
                WHERE menu_item_id = ?
            ");

            $stmt->bind_param('i', $itemId);
            $stmt->execute();
            $usedInOrders = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $stmt->close();

            if ($usedInOrders > 0) {

                $stmt = $conn->prepare("
                    UPDATE restaurant_menu_items
                    SET is_available = 0
                    WHERE id = ?
                ");

                $stmt->bind_param('i', $itemId);
                $stmt->execute();
                $stmt->close();

                menuFlash(
                    'success',
                    'This item is part of order history, so it has been made unavailable instead of deleted.'
                );

            } else {

                $stmt = $conn->prepare("
                    DELETE FROM restaurant_menu_items WHERE id = ?
                ");

                $stmt->bind_param('i', $itemId);
                $stmt->execute();
                $stmt->close();

                menuDeleteImage($item['image']);

                menuFlash('success', 'Menu item deleted successfully.');
            }

            menuRedirect();
        }

        throw new RuntimeException('Invalid action.');

    } catch (Throwable $e) {

        error_log('HotelLux Restaurant Menu: ' . $e->getMessage());

        menuFlash('error', $e->getMessage());
        menuRedirect();
    }
}

/* ---------------------------------------------------------
   FLASH MESSAGE
--------------------------------------------------------- */

$flash = $_SESSION['restaurant_menu_flash'] ?? null;
unset($_SESSION['restaurant_menu_flash']);

/* ---------------------------------------------------------
   CATEGORIES
--------------------------------------------------------- */

$categories = [];

$categoryResult = $conn->query("
    SELECT
        c.id,
        c.category_name,
        c.description,
        c.image,
        c.sort_order,
        c.status,
        c.created_at,
        COUNT(m.id) AS item_count
    FROM restaurant_categories c
    LEFT JOIN restaurant_menu_items m
        ON m.category_id = c.id
    GROUP BY
        c.id,
        c.category_name,
        c.description,
        c.image,
        c.sort_order,
        c.status,
        c.created_at
    ORDER BY c.sort_order ASC, c.category_name ASC
");

while ($row = $categoryResult->fetch_assoc()) {
    $categories[] = $row;
}

/* ---------------------------------------------------------
   EDIT CATEGORY
--------------------------------------------------------- */

$editCategory = null;
$editCategoryId = (int)($_GET['edit_category'] ?? 0);

if ($editCategoryId > 0) {

    $stmt = $conn->prepare("
        SELECT * FROM restaurant_categories WHERE id = ?
    ");

    $stmt->bind_param('i', $editCategoryId);
    $stmt->execute();
    $editCategory = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

/* ---------------------------------------------------------
   EDIT ITEM
--------------------------------------------------------- */

$editItem = null;
$editItemId = (int)($_GET['edit_item'] ?? 0);

if ($editItemId > 0) {

    $stmt = $conn->prepare("
        SELECT * FROM restaurant_menu_items WHERE id = ?
    ");

    $stmt->bind_param('i', $editItemId);
    $stmt->execute();
    $editItem = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

/* ---------------------------------------------------------
   MENU ITEMS + FILTER
--------------------------------------------------------- */

$filterCategory = (int)($_GET['category'] ?? 0);
$filterStatus = $_GET['availability'] ?? 'all';

$sql = "
    SELECT
        m.*,
        c.category_name
    FROM restaurant_menu_items m
    INNER JOIN restaurant_categories c
        ON c.id = m.category_id
";

$conditions = [];
$params = [];
$types = '';

if ($filterCategory > 0) {
    $conditions[] = 'm.category_id = ?';
    $params[] = $filterCategory;
    $types .= 'i';
}

if ($filterStatus === 'available') {
    $conditions[] = 'm.is_available = 1';
} elseif ($filterStatus === 'unavailable') {
    $conditions[] = 'm.is_available = 0';
}

if ($conditions) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}

$sql .= ' ORDER BY m.created_at DESC';

$itemStmt = $conn->prepare($sql);

if ($params) {
    $itemStmt->bind_param($types, ...$params);
}

$itemStmt->execute();
$itemResult = $itemStmt->get_result();

$menuItems = [];

while ($row = $itemResult->fetch_assoc()) {
    $menuItems[] = $row;
}

$itemStmt->close();

/* ---------------------------------------------------------
   STATISTICS
--------------------------------------------------------- */

$statsResult = $conn->query("
    SELECT
        COUNT(*) AS total_items,
        SUM(is_available = 1) AS available_items,
        SUM(is_available = 0) AS unavailable_items,
        SUM(is_featured = 1) AS featured_items
    FROM restaurant_menu_items
");

$stats = $statsResult->fetch_assoc();

$activeCategories = 0;

foreach ($categories as $category) {
    if ($category['status'] === 'active') {
        $activeCategories++;
    }
}

/* ---------------------------------------------------------
   SHARED ADMIN HEADER
--------------------------------------------------------- */

require_once __DIR__ . '/../../admin/includes/header.php';
?>

<style>
/* =========================================================
   HOTELLUX RESTAURANT MENU - PREMIUM ADMIN UI
========================================================= */

.restaurant-menu-page {
    --rm-primary: #6541c1;
    --rm-primary-dark: #4f2da5;
    --rm-bg: #f6f5fa;
    --rm-border: #e9e6f0;
    --rm-text: #242238;
    --rm-muted: #858197;
    color: var(--rm-text);
    padding: 26px;
    min-height: 100vh;
    background: var(--rm-bg);
}

.restaurant-menu-page * {
    box-sizing: border-box;
}

.rm-page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 25px;
    flex-wrap: wrap;
}

.rm-heading h1 {
    margin: 0 0 7px;
    font-size: 25px;
    font-weight: 750;
    letter-spacing: -0.6px;
    color: #25213b;
}

.rm-heading p {
    margin: 0;
    color: var(--rm-muted);
    font-size: 13px;
}

.rm-header-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.rm-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 11px 17px;
    border: 1px solid transparent;
    border-radius: 9px;
    font-size: 13px;
    font-weight: 650;
    text-decoration: none !important;
    cursor: pointer;
    transition: .2s ease;
}

.rm-btn-primary {
    background: var(--rm-primary);
    color: #fff !important;
}

.rm-btn-primary:hover {
    background: var(--rm-primary-dark);
    color: #fff !important;
}

.rm-btn-light {
    background: #fff;
    border-color: var(--rm-border);
    color: #504b63 !important;
}

.rm-btn-light:hover {
    background: #f0edf8;
}

.rm-btn-danger {
    background: #fff1f1;
    color: #c43e48 !important;
    border-color: #ffe0e0;
}

.rm-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 24px;
}

.rm-stat {
    background: #fff;
    border: 1px solid var(--rm-border);
    border-radius: 13px;
    padding: 19px;
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
}

.rm-stat-icon {
    width: 43px;
    height: 43px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
    flex-shrink: 0;
    background: #f0ebff;
    color: #6541c1;
}

.rm-stat:nth-child(2) .rm-stat-icon {
    background: #e9f8f0;
    color: #239b65;
}

.rm-stat:nth-child(3) .rm-stat-icon {
    background: #fff2e7;
    color: #d17b32;
}

.rm-stat:nth-child(4) .rm-stat-icon {
    background: #eaf2ff;
    color: #3976ca;
}

.rm-stat-label {
    color: var(--rm-muted);
    font-size: 12px;
    margin-bottom: 5px;
}

.rm-stat-value {
    color: #28243c;
    font-size: 23px;
    font-weight: 750;
    line-height: 1;
}

.rm-section {
    background: #fff;
    border: 1px solid var(--rm-border);
    border-radius: 14px;
    margin-bottom: 22px;
    overflow: hidden;
}

.rm-section-header {
    padding: 19px 21px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    border-bottom: 1px solid var(--rm-border);
    flex-wrap: wrap;
}

.rm-section-title {
    margin: 0;
    font-size: 16px;
    font-weight: 750;
    color: #29253d;
}

.rm-section-subtitle {
    color: var(--rm-muted);
    font-size: 12px;
    margin: 5px 0 0;
}

.rm-section-body {
    padding: 21px;
}

.rm-alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 20px;
    font-size: 13px;
    font-weight: 600;
}

.rm-alert-success {
    background: #eaf8f0;
    color: #26764c;
    border: 1px solid #d2efdf;
}

.rm-alert-error {
    background: #fff0f0;
    color: #b83b45;
    border: 1px solid #f8d8d8;
}

.rm-category-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 13px;
}

.rm-category-card {
    border: 1px solid var(--rm-border);
    border-radius: 11px;
    padding: 15px;
    display: flex;
    flex-direction: column;
    gap: 11px;
    min-width: 0;
}

.rm-category-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
}

.rm-category-name {
    font-size: 14px;
    font-weight: 750;
    color: #302b45;
    word-break: break-word;
}

.rm-category-description {
    font-size: 12px;
    color: var(--rm-muted);
    line-height: 1.5;
    min-height: 18px;
}

.rm-category-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    font-size: 12px;
    color: var(--rm-muted);
}

.rm-category-actions {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
    padding-top: 10px;
    border-top: 1px solid #f0eef4;
}

.rm-mini-btn {
    border: 1px solid var(--rm-border);
    background: #fff;
    color: #59536d;
    border-radius: 7px;
    padding: 7px 10px;
    font-size: 11px;
    font-weight: 650;
    cursor: pointer;
    text-decoration: none !important;
}

.rm-mini-btn:hover {
    background: #f5f2fb;
    color: var(--rm-primary);
}

.rm-mini-btn.danger {
    color: #c43e48;
    background: #fff6f6;
}

.rm-badge {
    display: inline-flex;
    align-items: center;
    border-radius: 30px;
    padding: 5px 9px;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}

.rm-badge-active,
.rm-badge-available {
    background: #e8f7ee;
    color: #268454;
}

.rm-badge-inactive,
.rm-badge-unavailable {
    background: #fff0ed;
    color: #c15b48;
}

.rm-badge-featured {
    background: #fff5df;
    color: #a87818;
}

.rm-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px;
}

.rm-field {
    min-width: 0;
}

.rm-field.full {
    grid-column: 1 / -1;
}

.rm-field label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: #514c63;
    margin-bottom: 7px;
}

.rm-field input,
.rm-field select,
.rm-field textarea {
    display: block;
    width: 100%;
    min-height: 42px;
    border: 1px solid #e5e1ed;
    border-radius: 8px;
    background: #fff;
    color: #302b43;
    padding: 10px 12px;
    font-size: 13px;
    outline: none;
    transition: .2s;
}

.rm-field textarea {
    min-height: 85px;
    resize: vertical;
}

.rm-field input:focus,
.rm-field select:focus,
.rm-field textarea:focus {
    border-color: #8d70d3;
    box-shadow: 0 0 0 3px rgba(101, 65, 193, .09);
}

.rm-field small {
    display: block;
    color: var(--rm-muted);
    font-size: 11px;
    margin-top: 6px;
}

.rm-checkbox-row {
    display: flex;
    align-items: center;
    gap: 18px;
    flex-wrap: wrap;
    padding-top: 8px;
}

.rm-checkbox {
    display: flex;
    align-items: center;
    gap: 7px;
    font-size: 12px;
    font-weight: 600;
    color: #514c63;
}

.rm-checkbox input {
    accent-color: var(--rm-primary);
    width: 15px;
    height: 15px;
}

.rm-form-actions {
    display: flex;
    gap: 9px;
    margin-top: 19px;
    flex-wrap: wrap;
}

.rm-current-image {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-top: 10px;
}

.rm-current-image img {
    width: 62px;
    height: 62px;
    object-fit: cover;
    border-radius: 9px;
    border: 1px solid var(--rm-border);
}

.rm-filter-bar {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.rm-filter-bar input,
.rm-filter-bar select {
    min-height: 39px;
    border: 1px solid #e7e3ed;
    border-radius: 8px;
    padding: 8px 11px;
    background: #fff;
    color: #4b465e;
    font-size: 12px;
    outline: none;
}

.rm-filter-bar input {
    width: 220px;
}

.rm-table-wrap {
    overflow-x: auto;
}

.rm-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.rm-table th {
    padding: 13px 15px;
    text-align: left;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .6px;
    color: #89849a;
    background: #faf9fc;
    border-bottom: 1px solid var(--rm-border);
    white-space: nowrap;
}

.rm-table td {
    padding: 13px 15px;
    border-bottom: 1px solid #f0eef4;
    font-size: 12px;
    color: #514c63;
    vertical-align: middle;
}

.rm-table tbody tr:hover {
    background: #fcfbfe;
}

.rm-item-cell {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 190px;
}

.rm-item-image {
    width: 48px;
    height: 48px;
    flex-shrink: 0;
    border-radius: 9px;
    object-fit: cover;
    background: #f0edf6;
}

.rm-item-placeholder {
    width: 48px;
    height: 48px;
    flex-shrink: 0;
    border-radius: 9px;
    background: #f1eef8;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #8874bd;
    font-size: 18px;
}

.rm-item-name {
    font-size: 12px;
    font-weight: 750;
    color: #302b43;
    margin-bottom: 4px;
}

.rm-item-description {
    color: #9691a3;
    font-size: 10px;
    max-width: 220px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.rm-food-type {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 11px;
    font-weight: 650;
    text-transform: capitalize;
}

.rm-food-dot {
    width: 9px;
    height: 9px;
    display: inline-block;
    border: 2px solid #2c9a57;
    border-radius: 2px;
}

.rm-food-dot.non-veg {
    border-color: #d44c4c;
}

.rm-food-dot.egg {
    border-color: #d99a2e;
}

.rm-price {
    font-weight: 750;
    color: #302b43;
    white-space: nowrap;
}

.rm-row-actions {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}

.rm-empty {
    padding: 35px 15px;
    text-align: center;
    color: var(--rm-muted);
    font-size: 13px;
}

.rm-empty strong {
    display: block;
    color: #39344c;
    margin-bottom: 5px;
    font-size: 14px;
}

.rm-form-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.2fr) minmax(280px, .8fr);
    gap: 20px;
}

.rm-note {
    background: #f8f6fc;
    border: 1px solid #eee9f7;
    border-radius: 10px;
    padding: 15px;
    font-size: 12px;
    color: #6e6880;
    line-height: 1.7;
}

.rm-note strong {
    color: #443b5d;
}

.rm-hidden {
    display: none !important;
}


/* Premium custom dropdowns (native selects remain the form/filter source of truth) */
.rm-select-native {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    padding: 0 !important;
    margin: -1px !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    white-space: nowrap !important;
    border: 0 !important;
}
.rm-select-wrap { position: relative; width: 100%; min-width: 0; }
.rm-select-trigger {
    width: 100%; min-height: 43px; display: flex; align-items: center;
    justify-content: space-between; gap: 12px; padding: 10px 13px;
    border: 1px solid #e5e1ed; border-radius: 9px; background: #fff;
    color: #302b43; font: inherit; font-size: 13px; text-align: left;
    cursor: pointer; transition: border-color .18s, box-shadow .18s, background .18s;
}
.rm-filter-bar .rm-select-wrap { width: auto; min-width: 170px; }
.rm-filter-bar .rm-select-trigger { min-height: 39px; font-size: 12px; }
.rm-select-trigger:hover { border-color: #b8a8df; background: #fdfcff; }
.rm-select-trigger:focus-visible, .rm-select-trigger[aria-expanded="true"] {
    outline: none; border-color: #8d70d3; box-shadow: 0 0 0 3px rgba(101,65,193,.10);
}
.rm-select-trigger .rm-select-value { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rm-select-trigger .rm-select-chevron { flex: 0 0 auto; color: #817a95; transition: transform .18s; }
.rm-select-trigger[aria-expanded="true"] .rm-select-chevron { transform: rotate(180deg); }
.rm-select-menu {
    position: fixed; z-index: 100000; display: none; overflow-y: auto;
    max-height: min(280px, calc(100vh - 20px)); padding: 6px;
    background: #fff; border: 1px solid #e8e2f2; border-radius: 11px;
    box-shadow: 0 14px 38px rgba(35,25,65,.18);
    overscroll-behavior: contain; scrollbar-width: thin;
}
.rm-select-menu.is-open { display: block; }
.rm-select-option {
    width: 100%; min-height: 39px; display: flex; align-items: center;
    justify-content: space-between; gap: 12px; padding: 9px 11px;
    border: 0; border-radius: 7px; background: transparent; color: #514b64;
    font: inherit; font-size: 12px; text-align: left; cursor: pointer;
}
.rm-select-option:hover, .rm-select-option.is-active { background: #f5f1fc; color: #5634ad; }
.rm-select-option[aria-selected="true"] { background: #f0eafd; color: #5634ad; font-weight: 700; }
.rm-select-option:focus-visible { outline: 2px solid #9b83d7; outline-offset: -2px; }
.rm-select-option:disabled { opacity: .45; cursor: not-allowed; }
.rm-select-check { color: #6541c1; font-weight: 800; }
.rm-filter-bar .rm-select-wrap { flex: 0 1 190px; }
.rm-field .rm-select-wrap { width: 100%; }
.rm-field .rm-select-trigger { min-height: 42px; }

@media (max-width: 700px) {
    .rm-filter-bar .rm-select-wrap { width: 100%; min-width: 0; flex: 1 1 100%; }
    .rm-filter-bar .rm-select-trigger { min-height: 43px; font-size: 13px; }
    .rm-header-actions .rm-btn { min-width: 0; padding: 10px 11px; font-size: 12px; }
    .rm-category-actions form, .rm-row-actions form { display: inline-flex; margin: 0; }
    .rm-category-actions .rm-mini-btn, .rm-row-actions .rm-mini-btn { min-height: 34px; }
    .rm-table-wrap { position: relative; -webkit-overflow-scrolling: touch; }
    .rm-table { min-width: 820px; }
}

@media (max-width: 1100px) {
    .rm-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .rm-category-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .rm-form-layout {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 700px) {
    .restaurant-menu-page {
        padding: 15px;
    }

    .rm-heading h1 {
        font-size: 21px;
    }

    .rm-stats {
        gap: 10px;
    }

    .rm-stat {
        padding: 13px;
        gap: 9px;
    }

    .rm-stat-icon {
        width: 36px;
        height: 36px;
        font-size: 16px;
    }

    .rm-stat-value {
        font-size: 19px;
    }

    .rm-category-grid {
        grid-template-columns: 1fr;
    }

    .rm-section-body {
        padding: 15px;
    }

    .rm-section-header {
        padding: 15px;
    }

    .rm-form-grid {
        grid-template-columns: 1fr;
    }

    .rm-field.full {
        grid-column: auto;
    }

    .rm-filter-bar {
        width: 100%;
    }

    .rm-filter-bar input,
    .rm-filter-bar select {
        width: 100%;
    }

    .rm-header-actions {
        width: 100%;
    }

    .rm-header-actions .rm-btn {
        flex: 1;
    }
}

@media (max-width: 420px) {
    .rm-stats {
        grid-template-columns: 1fr 1fr;
    }

    .rm-stat {
        align-items: flex-start;
        flex-direction: column;
    }

    .rm-page-header {
        align-items: flex-start;
    }
}


/* =========================================================
   HOTEL LUX - PREMIUM VISUAL REFINEMENT
   Presentation-only overrides. Existing PHP/JS behavior intact.
========================================================= */
.restaurant-menu-page {
    --rm-primary: #6957c8;
    --rm-primary-dark: #5140ad;
    --rm-bg: #f5f6fb;
    --rm-border: #e8e9f1;
    --rm-text: #24243a;
    --rm-muted: #85869a;
    padding: clamp(17px, 2.2vw, 32px);
    background:
        radial-gradient(ellipse at 7% 0%, rgba(105,87,200,.075), transparent 30%),
        radial-gradient(ellipse at 100% 12%, rgba(120,105,190,.045), transparent 26%),
        #f5f6fb;
    color: #25253b;
}
.rm-page-header {
    position: relative;
    padding: 27px 29px;
    margin-bottom: 22px;
    border: 1px solid rgba(232,233,241,.9);
    border-radius: 18px;
    background: linear-gradient(115deg, #fff 0%, #fcfbff 65%, #f5f2ff 100%);
    box-shadow: 0 8px 28px rgba(35,31,73,.045);
}
.rm-heading { min-width: 0; }
.rm-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 10px;
    color: #7669b4;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.45px;
}
.rm-eyebrow span {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #7966d2;
    box-shadow: 0 0 0 4px rgba(121,102,210,.12);
}
.rm-heading h1 {
    margin-bottom: 8px;
    color: #24233a;
    font-size: clamp(23px, 2.2vw, 29px);
    font-weight: 780;
    letter-spacing: -.85px;
    line-height: 1.2;
}
.rm-heading p {
    max-width: 580px;
    color: #85849a;
    font-size: 13px;
    line-height: 1.65;
}
.rm-header-actions { gap: 9px; }
.rm-btn {
    min-height: 42px;
    padding: 11px 16px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 750;
    letter-spacing: .05px;
    transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
}
.rm-btn-primary {
    background: linear-gradient(135deg, #7564d4, #5946b8);
    box-shadow: 0 6px 14px rgba(91,71,183,.19);
}
.rm-btn-primary:hover {
    background: linear-gradient(135deg, #6856c8, #4f3da9);
    box-shadow: 0 9px 18px rgba(91,71,183,.24);
    transform: translateY(-1px);
}
.rm-btn-light {
    background: #fff;
    border-color: #e7e5ef;
    color: #514d68 !important;
    box-shadow: 0 2px 5px rgba(35,31,73,.025);
}
.rm-btn-light:hover {
    background: #f7f5ff;
    border-color: #d9d2f0;
}
.rm-stats {
    gap: 14px;
    margin-bottom: 23px;
}
.rm-stat {
    position: relative;
    overflow: hidden;
    min-height: 106px;
    padding: 20px;
    gap: 15px;
    border: 1px solid #e9e9f1;
    border-radius: 15px;
    background: rgba(255,255,255,.96);
    box-shadow: 0 5px 18px rgba(35,31,73,.035);
    transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
}
.rm-stat::after {
    content: "";
    position: absolute;
    right: -24px;
    top: -31px;
    width: 92px;
    height: 92px;
    border-radius: 50%;
    background: rgba(105,87,200,.035);
}
.rm-stat:hover {
    transform: translateY(-2px);
    border-color: #ddd8f0;
    box-shadow: 0 10px 24px rgba(35,31,73,.065);
}
.rm-stat-icon {
    width: 46px;
    height: 46px;
    border-radius: 13px;
    font-size: 18px;
}
.rm-stat-label {
    margin-bottom: 7px;
    color: #85849a;
    font-size: 11px;
    font-weight: 650;
    letter-spacing: .15px;
}
.rm-stat-value {
    color: #292741;
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -.6px;
}
.rm-section {
    margin-bottom: 21px;
    border: 1px solid #e8e8f0;
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 6px 22px rgba(35,31,73,.035);
}
.rm-section-header {
    padding: 20px 23px;
    background: linear-gradient(180deg, #fff, #fdfdff);
    border-bottom: 1px solid #efeff4;
}
.rm-section-title {
    color: #292740;
    font-size: 15px;
    font-weight: 800;
    letter-spacing: -.2px;
}
.rm-section-subtitle {
    margin-top: 6px;
    color: #8a899d;
    font-size: 11px;
    line-height: 1.5;
}
.rm-section-body { padding: 23px; }
.rm-alert {
    border-radius: 11px;
    padding: 14px 17px;
    box-shadow: 0 3px 10px rgba(35,31,73,.025);
}
.rm-form-layout { gap: 25px; }
.rm-field label {
    margin-bottom: 8px;
    color: #4c4962;
    font-size: 11px;
    font-weight: 750;
    letter-spacing: .12px;
}
.rm-field input,
.rm-field select,
.rm-field textarea {
    min-height: 44px;
    padding: 11px 13px;
    border: 1px solid #e4e3ed;
    border-radius: 10px;
    background: #fff;
    color: #343149;
    font-size: 12px;
    transition: border-color .18s ease, box-shadow .18s ease, background .18s ease;
}
.rm-field textarea { min-height: 96px; }
.rm-field input:hover,
.rm-field select:hover,
.rm-field textarea:hover { border-color: #cfc9e6; }
.rm-field input:focus,
.rm-field select:focus,
.rm-field textarea:focus {
    border-color: #9384d8;
    box-shadow: 0 0 0 4px rgba(105,87,200,.09);
    background: #fefeff;
}
.rm-field small { color: #9291a3; font-size: 10px; }
.rm-form-actions { margin-top: 22px; gap: 10px; }
.rm-note {
    align-self: start;
    border: 1px solid #eae6f7;
    border-radius: 13px;
    background: linear-gradient(145deg, #faf9ff, #f6f4fc);
    padding: 18px;
    color: #77738c;
    font-size: 11px;
}
.rm-note strong { color: #51467f; }
.rm-category-grid { gap: 14px; }
.rm-category-card {
    padding: 17px;
    gap: 12px;
    border: 1px solid #e9e8f0;
    border-radius: 13px;
    background: linear-gradient(160deg, #fff, #fdfcff);
    box-shadow: 0 3px 12px rgba(35,31,73,.025);
    transition: border-color .18s ease, transform .18s ease, box-shadow .18s ease;
}
.rm-category-card:hover {
    transform: translateY(-2px);
    border-color: #d9d2ef;
    box-shadow: 0 9px 20px rgba(50,39,105,.065);
}
.rm-category-name { color: #302d49; font-size: 13px; font-weight: 800; }
.rm-category-description { color: #85849a; font-size: 11px; line-height: 1.65; }
.rm-category-meta {
    padding-top: 2px;
    color: #85849a;
    font-size: 10px;
}
.rm-category-actions {
    gap: 7px;
    padding-top: 12px;
    border-top-color: #eeedf4;
}
.rm-mini-btn {
    min-height: 31px;
    padding: 7px 10px;
    border-color: #e7e5ef;
    border-radius: 8px;
    color: #5b5770;
    font-size: 10px;
    font-weight: 750;
    transition: background .16s ease, border-color .16s ease, color .16s ease;
}
.rm-mini-btn:hover {
    border-color: #d9d1f0;
    background: #f6f3ff;
    color: #5c48b3;
}
.rm-mini-btn.danger {
    border-color: #f5dddd;
    background: #fff8f8;
    color: #bd4e58;
}
.rm-mini-btn.danger:hover { background: #fff0f0; border-color: #efcaca; }
.rm-badge {
    padding: 6px 10px;
    border: 1px solid transparent;
    font-size: 9px;
    letter-spacing: .15px;
}
.rm-badge-active,
.rm-badge-available { border-color: #d8f0e2; background: #effaf3; color: #287a50; }
.rm-badge-inactive,
.rm-badge-unavailable { border-color: #f6dfdc; background: #fff5f3; color: #b95b4b; }
.rm-badge-featured { border-color: #f3e6c7; background: #fff9eb; color: #98701f; }
.rm-filter-bar { gap: 9px; }
.rm-filter-bar input,
.rm-filter-bar select {
    min-height: 40px;
    border-color: #e7e6ef;
    border-radius: 9px;
    padding: 9px 12px;
    color: #55516a;
    font-size: 11px;
}
.rm-filter-bar input:focus {
    border-color: #9384d8;
    box-shadow: 0 0 0 3px rgba(105,87,200,.08);
    outline: none;
}
.rm-filter-bar input::placeholder { color: #aaa8b8; }
.rm-table-wrap {
    overflow-x: auto;
    scrollbar-width: thin;
    scrollbar-color: #d8d4e8 transparent;
}
.rm-table { min-width: 900px; }
.rm-table th {
    padding: 14px 16px;
    background: #f9f9fc;
    color: #88879b;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .8px;
}
.rm-table td {
    padding: 15px 16px;
    border-bottom-color: #f0eff5;
    color: #5c596f;
    font-size: 11px;
}
.rm-table tbody tr { transition: background .16s ease; }
.rm-table tbody tr:hover { background: #fbfaff; }
.rm-item-cell { gap: 12px; min-width: 215px; }
.rm-item-image,
.rm-item-placeholder {
    width: 52px;
    height: 52px;
    border-radius: 11px;
    border: 1px solid #eeedf4;
}
.rm-item-name { color: #302d49; font-size: 11px; font-weight: 800; }
.rm-item-description {
    max-width: 245px;
    color: #9291a3;
    font-size: 10px;
    line-height: 1.45;
}
.rm-food-type { color: #5d596f; font-size: 10px; font-weight: 700; }
.rm-price { color: #302d49 !important; font-size: 12px !important; font-weight: 800; }
.rm-row-actions { gap: 5px; min-width: 190px; }
.rm-empty {
    padding: 42px 16px;
    color: #9291a3;
    font-size: 11px;
}
.rm-empty strong { color: #3c3953; font-size: 13px; }
.rm-select-trigger {
    min-height: 44px;
    border-color: #e4e3ed;
    border-radius: 10px;
    color: #343149;
    font-size: 12px;
}
.rm-filter-bar .rm-select-trigger {
    min-height: 40px;
    border-radius: 9px;
    font-size: 11px;
}
.rm-select-trigger:hover { border-color: #cfc8e8; background: #fdfcff; }
.rm-select-menu {
    border-color: #e7e2f1;
    border-radius: 12px;
    box-shadow: 0 18px 48px rgba(31,25,66,.2);
}
.rm-select-option { min-height: 40px; border-radius: 8px; font-size: 11px; }
.rm-current-image img {
    width: 70px;
    height: 70px;
    border-radius: 11px;
}
.rm-checkbox-row { gap: 20px; }
.rm-checkbox { color: #55516a; font-size: 11px; }

@media (max-width: 900px) {
    .rm-page-header { padding: 23px; }
    .rm-section-header { align-items: flex-start; }
}
@media (max-width: 700px) {
    .restaurant-menu-page { padding: 13px; }
    .rm-page-header {
        padding: 20px 17px;
        border-radius: 14px;
        gap: 17px;
    }
    .rm-heading h1 { font-size: 21px; letter-spacing: -.55px; }
    .rm-heading p { font-size: 11px; }
    .rm-header-actions { gap: 8px; }
    .rm-header-actions .rm-btn {
        min-height: 40px;
        padding: 9px 10px;
        font-size: 10px;
    }
    .rm-stats { gap: 9px; margin-bottom: 17px; }
    .rm-stat {
        min-height: 94px;
        padding: 12px;
        gap: 9px;
        border-radius: 12px;
    }
    .rm-stat-icon { width: 34px; height: 34px; border-radius: 10px; font-size: 14px; }
    .rm-stat-label { font-size: 9px; line-height: 1.4; }
    .rm-stat-value { font-size: 20px; }
    .rm-section { margin-bottom: 16px; border-radius: 13px; }
    .rm-section-header { padding: 16px; gap: 13px; }
    .rm-section-body { padding: 16px; }
    .rm-section-title { font-size: 14px; }
    .rm-section-subtitle { font-size: 10px; }
    .rm-category-grid { grid-template-columns: 1fr; }
    .rm-category-card { padding: 15px; }
    .rm-form-grid { gap: 13px; }
    .rm-filter-bar { gap: 8px; }
    .rm-filter-bar input { width: 100%; min-height: 43px; }
    .rm-table { min-width: 880px; }
    .rm-table th, .rm-table td { padding: 12px 13px; }
    .rm-row-actions { min-width: 185px; }
}
@media (max-width: 380px) {
    .rm-page-header { padding: 17px 14px; }
    .rm-header-actions { flex-direction: column; }
    .rm-header-actions .rm-btn { width: 100%; }
    .rm-stat { padding: 10px; }
    .rm-stat-value { font-size: 18px; }
}
@media (prefers-reduced-motion: reduce) {
    .restaurant-menu-page *,
    .restaurant-menu-page *::before,
    .restaurant-menu-page *::after {
        scroll-behavior: auto !important;
        transition-duration: .01ms !important;
        animation-duration: .01ms !important;
    }
}



/* =========================================================
   HOTEL LUX — REFINED PREMIUM LAYOUT / RESPONSIVE SYSTEM
   Final layer intentionally consolidates visual behaviour.
========================================================= */
.restaurant-menu-page{
    --rm-primary:#6957c8;--rm-primary-deep:#5140a8;--rm-ink:#24243b;
    --rm-muted:#77778d;--rm-line:#e8e8f1;--rm-canvas:#f5f6fb;
    width:100%;max-width:100%;min-width:0;padding:clamp(16px,2.2vw,30px);
    color:var(--rm-ink);background:var(--rm-canvas);overflow-x:clip;
    font-family:inherit;
}
.restaurant-menu-page a,.restaurant-menu-page button,.restaurant-menu-page input,
.restaurant-menu-page textarea{ -webkit-tap-highlight-color:transparent; }
.rm-page-header{
    position:relative;isolation:isolate;overflow:hidden;align-items:center;
    padding:clamp(22px,2.6vw,34px);margin-bottom:20px;border:1px solid #e6e5f0;
    border-radius:20px;background:linear-gradient(112deg,#fff 0%,#fff 56%,#f2efff 100%);
    box-shadow:0 10px 32px rgba(39,35,79,.055);
}
.rm-page-header:after{content:"";position:absolute;z-index:-1;width:230px;height:230px;right:-90px;top:-125px;border-radius:50%;background:rgba(105,87,200,.07)}
.rm-heading h1{font-size:clamp(24px,2.1vw,31px);line-height:1.18;letter-spacing:-1px;color:#25243d;font-weight:800}
.rm-heading p{font-size:13px;line-height:1.65;color:#77778d}
.rm-eyebrow{font-size:10px;letter-spacing:1.5px;color:#7569b5;font-weight:800}
.rm-header-actions{position:relative;z-index:1;gap:9px}
.rm-btn{min-height:43px;border-radius:11px;padding:11px 16px;font-size:12px;font-weight:750}
.rm-btn-primary{background:linear-gradient(135deg,#7666d4,#5947b8);box-shadow:0 7px 17px rgba(89,71,184,.2)}
.rm-btn-primary:hover{transform:translateY(-1px);background:linear-gradient(135deg,#6c5bc9,#4e3ca9)}
.rm-stats{gap:13px;margin-bottom:20px}
.rm-stat{min-height:108px;padding:19px;border-radius:16px;border-color:#e7e7f0;background:#fff;box-shadow:0 5px 18px rgba(39,35,79,.035)}
.rm-stat-icon{width:46px;height:46px;border-radius:14px}
.rm-stat-label{font-size:11px;font-weight:700;color:#85849a}
.rm-stat-value{font-size:26px;letter-spacing:-.7px;color:#292840}
.rm-section{border:1px solid #e6e6ef;border-radius:17px;margin-bottom:20px;box-shadow:0 7px 24px rgba(39,35,79,.04);background:#fff}
.rm-section-header{padding:20px 23px;background:linear-gradient(180deg,#fff,#fdfdff);border-bottom:1px solid #eeeef4}
.rm-section-title{font-size:15px;font-weight:800;color:#292840;letter-spacing:-.2px}
.rm-section-subtitle{font-size:11px;color:#85849a;line-height:1.55}
.rm-section-body{padding:clamp(16px,2vw,24px)}
.rm-form-layout{grid-template-columns:minmax(0,1.35fr) minmax(245px,.65fr);gap:22px;align-items:start}
.rm-form-grid{gap:17px}
.rm-field label{font-size:11px;font-weight:750;color:#4e4b64;margin-bottom:8px}
.rm-field input,.rm-field textarea{min-height:45px;border-radius:10px;border-color:#e3e3ed;padding:11px 13px;font-size:12px}
.rm-field textarea{min-height:100px;line-height:1.55}
.rm-field input:focus,.rm-field textarea:focus{border-color:#9688db;box-shadow:0 0 0 4px rgba(105,87,200,.09)}
.rm-note{position:relative;border-radius:14px;padding:19px;background:linear-gradient(145deg,#faf9ff,#f5f3fc);border-color:#e8e4f5;color:#77738d;font-size:11px;line-height:1.8}
.rm-note strong{color:#4d437c}
.rm-category-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:13px}
.rm-category-card{padding:17px;border:1px solid #e8e8f0;border-radius:14px;background:#fff;box-shadow:0 3px 12px rgba(39,35,79,.025)}
.rm-category-card:hover{border-color:#d7d0f0;box-shadow:0 10px 23px rgba(39,35,79,.065);transform:translateY(-2px)}
.rm-category-name{font-size:13px;font-weight:800;color:#302e49}
.rm-category-description{font-size:11px;line-height:1.6;color:#85849a;min-height:18px}
.rm-category-meta{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;font-size:10px;color:#88879b}
.rm-category-actions{display:flex;align-items:center;gap:7px;flex-wrap:wrap}
.rm-category-actions form,.rm-row-actions form{margin:0}
.rm-mini-btn{min-height:33px;padding:7px 10px;border-radius:8px;border:1px solid #e6e4ef;background:#fff;color:#5a5670;font-size:10px;font-weight:750;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center}
.rm-mini-btn:hover{background:#f5f2ff;border-color:#d7cff0;color:#5945b3}
.rm-mini-btn.danger{background:#fff8f8;border-color:#f1dddd;color:#b64d58}
.rm-filter-bar{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.rm-filter-bar input{width:min(310px,100%);min-height:43px;border-radius:10px;border-color:#e5e4ee;font-size:12px;padding:10px 13px}
.rm-table-wrap{overflow:visible;border:1px solid #ececf3;border-radius:13px}
.rm-table{width:100%;min-width:0;border-collapse:separate;border-spacing:0;table-layout:auto}
.rm-table th{padding:14px 13px;background:#f8f8fc;color:#838298;font-size:9px;letter-spacing:.75px;font-weight:800;border-bottom:1px solid #eaeaf2}
.rm-table td{padding:14px 13px;border-bottom:1px solid #f0f0f5;font-size:11px;color:#5e5b72;vertical-align:middle}
.rm-table tbody tr:last-child td{border-bottom:0}
.rm-table tbody tr:hover{background:#fcfbff}
.rm-item-cell{min-width:190px;gap:11px}
.rm-item-image,.rm-item-placeholder{width:50px;height:50px;border-radius:12px;border:1px solid #eeedf4}
.rm-item-name{font-size:11px;font-weight:800;color:#302e49}
.rm-item-description{max-width:230px;font-size:10px;color:#8a899c}
.rm-price{font-size:12px!important;font-weight:800;color:#302e49!important;white-space:nowrap}
.rm-row-actions{min-width:0;gap:5px}
.rm-row-actions .rm-mini-btn{white-space:nowrap}
.rm-badge{font-size:9px;font-weight:800;padding:6px 9px;border-radius:30px}
.rm-alert{border-radius:11px;padding:14px 16px;font-size:12px}
.rm-empty{padding:34px 15px;font-size:12px}

/* Custom dropdowns are portalled to body and positioned against the live viewport. */
.rm-select-wrap{width:100%;min-width:0}
.rm-select-trigger{width:100%;min-height:45px;padding:10px 13px;border:1px solid #e3e3ed;border-radius:10px;background:#fff;color:#343149;font-size:12px;font-weight:600;box-shadow:0 1px 2px rgba(30,25,60,.02)}
.rm-select-trigger:hover{border-color:#bdb2e6;background:#fdfcff}
.rm-select-trigger:focus-visible,.rm-select-trigger[aria-expanded="true"]{outline:none;border-color:#8d7bd2;box-shadow:0 0 0 4px rgba(105,87,200,.11)}
.rm-filter-bar .rm-select-wrap{flex:0 1 190px;min-width:155px}
.rm-filter-bar .rm-select-trigger{min-height:43px}
.rm-select-menu{position:fixed!important;z-index:2147483000!important;display:none;overflow-y:auto;overscroll-behavior:contain;touch-action:pan-y;-webkit-overflow-scrolling:touch;max-height:280px;padding:6px;background:#fff;border:1px solid #e5e1f0;border-radius:12px;box-shadow:0 18px 48px rgba(31,25,66,.2);scrollbar-width:thin}
.rm-select-menu.is-open{display:block}
.rm-select-option{min-height:42px;padding:10px 11px;border-radius:8px;font-size:12px;touch-action:manipulation}
.rm-select-option[aria-selected="true"]{background:#f1edfc;color:#5541ad}

@media(max-width:1100px){.rm-category-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.rm-form-layout{grid-template-columns:1fr}.rm-note{max-width:none}}
@media(max-width:760px){
 .restaurant-menu-page{padding:12px;background:#f5f6fb}
 .rm-page-header{padding:20px 17px;border-radius:16px;gap:16px;align-items:flex-start}
 .rm-heading h1{font-size:23px}.rm-heading p{font-size:11px}
 .rm-header-actions{width:100%;display:grid;grid-template-columns:1fr 1fr}
 .rm-header-actions .rm-btn{width:100%;min-width:0;padding:10px 8px;font-size:11px}
 .rm-stats{grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;margin-bottom:15px}
 .rm-stat{min-height:88px;padding:12px;gap:9px;border-radius:12px}
 .rm-stat-icon{width:35px;height:35px;border-radius:10px;font-size:14px}
 .rm-stat-label{font-size:9px;line-height:1.35}.rm-stat-value{font-size:21px}
 .rm-section{border-radius:14px;margin-bottom:15px}.rm-section-header{padding:16px}.rm-section-body{padding:14px}
 .rm-section-title{font-size:14px}.rm-section-subtitle{font-size:10px}
 .rm-form-grid{grid-template-columns:1fr;gap:13px}.rm-field.full{grid-column:auto}
 .rm-field input,.rm-field textarea,.rm-field .rm-select-trigger{min-height:46px;font-size:13px}
 .rm-category-grid{grid-template-columns:1fr;gap:10px}.rm-category-card{padding:15px}
 .rm-category-actions .rm-mini-btn{min-height:36px;padding:8px 11px}
 .rm-filter-bar{display:grid;grid-template-columns:1fr;gap:9px;width:100%}
 .rm-filter-bar input,.rm-filter-bar .rm-select-wrap{width:100%;min-width:0;max-width:none}
 .rm-filter-bar .rm-select-trigger{min-height:45px;font-size:13px}
 /* Desktop table becomes readable stacked item cards; no sideways scrolling. */
 .rm-table-wrap{overflow:visible;border:0;background:transparent}
 .rm-table{display:block;width:100%;min-width:0;border:0}
 .rm-table thead{display:none}
 .rm-table tbody{display:grid;grid-template-columns:1fr;gap:11px}
 .rm-table tbody tr.menu-item-row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0;padding:12px;border:1px solid #e8e8f0;border-radius:14px;background:#fff;box-shadow:0 4px 14px rgba(39,35,79,.035)}
 .rm-table tbody tr.menu-item-row[style*="display: none"]{display:none!important}
 .rm-table td{display:flex;align-items:center;justify-content:space-between;gap:8px;min-width:0;padding:9px 5px;border:0;border-bottom:1px solid #f1f0f6;font-size:11px;text-align:right}
 .rm-table td:before{content:attr(data-label);font-size:9px;font-weight:800;letter-spacing:.35px;text-transform:uppercase;color:#9290a4;text-align:left;flex:0 0 auto}
 .rm-table td:first-child{grid-column:1/-1;display:block;padding:3px 2px 12px;margin-bottom:4px;border-bottom:1px solid #efedf5;text-align:left}
 .rm-table td:first-child:before{display:none}
 .rm-table td:nth-child(2){grid-column:1/-1}
 .rm-table td:nth-child(7){border-bottom:0}
 .rm-table td:last-child{grid-column:1/-1;display:block;padding:11px 2px 2px;border-bottom:0;text-align:left}
 .rm-table td:last-child:before{display:block;margin-bottom:8px}
 .rm-item-cell{min-width:0;gap:11px}
 .rm-item-image,.rm-item-placeholder{width:56px;height:56px;border-radius:12px}
 .rm-item-name{font-size:12px}.rm-item-description{max-width:100%;white-space:normal;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
 .rm-row-actions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px;min-width:0}
 .rm-row-actions form,.rm-row-actions>a{width:100%;display:flex}
 .rm-row-actions .rm-mini-btn{width:100%;min-height:38px;font-size:10px}
 .rm-table tbody tr:not(.menu-item-row) td{display:block;text-align:center}
 .rm-table tbody tr:not(.menu-item-row) td:before{display:none}
 .rm-empty{padding:25px 12px}
 .rm-form-actions{display:grid;grid-template-columns:1fr 1fr}.rm-form-actions .rm-btn{width:100%}
 .rm-select-menu{max-width:calc(100vw - 16px)!important;border-radius:13px;padding:7px}
 .rm-select-option{min-height:46px;font-size:13px}
}
@media(max-width:390px){
 .rm-page-header{padding:18px 14px}.rm-heading h1{font-size:21px}
 .rm-header-actions{grid-template-columns:1fr}.rm-stat{padding:10px;gap:7px}.rm-stat-value{font-size:19px}
 .rm-table tbody tr.menu-item-row{padding:10px}.rm-table td{font-size:10px}
 .rm-row-actions{grid-template-columns:1fr 1fr}
}

</style>

<div class="restaurant-menu-page">

    <!-- PAGE HEADER -->

    <div class="rm-page-header">

        <div class="rm-heading">
            <div class="rm-eyebrow"><span></span> FOOD &amp; BEVERAGE · CONTROL CENTRE</div>
            <h1>Restaurant Menu Management</h1>
            <p>Manage food categories, menu items, pricing and availability.</p>
        </div>

        <div class="rm-header-actions">
            <a href="#categories" class="rm-btn rm-btn-light">
                Manage Categories
            </a>

            <a href="#add-item" class="rm-btn rm-btn-primary">
                + Add Menu Item
            </a>
        </div>

    </div>

    <!-- FLASH MESSAGE -->

    <?php if ($flash): ?>
        <div class="rm-alert <?= $flash['type'] === 'success' ? 'rm-alert-success' : 'rm-alert-error' ?>">
            <?= menuEscape($flash['message']) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTICS -->

    <div class="rm-stats">

        <div class="rm-stat">
            <div class="rm-stat-icon">
                <i class="fas fa-utensils"></i>
            </div>
            <div>
                <div class="rm-stat-label">Total Menu Items</div>
                <div class="rm-stat-value">
                    <?= (int)($stats['total_items'] ?? 0) ?>
                </div>
            </div>
        </div>

        <div class="rm-stat">
            <div class="rm-stat-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <div>
                <div class="rm-stat-label">Available Items</div>
                <div class="rm-stat-value">
                    <?= (int)($stats['available_items'] ?? 0) ?>
                </div>
            </div>
        </div>

        <div class="rm-stat">
            <div class="rm-stat-icon">
                <i class="fas fa-ban"></i>
            </div>
            <div>
                <div class="rm-stat-label">Unavailable Items</div>
                <div class="rm-stat-value">
                    <?= (int)($stats['unavailable_items'] ?? 0) ?>
                </div>
            </div>
        </div>

        <div class="rm-stat">
            <div class="rm-stat-icon">
                <i class="fas fa-star"></i>
            </div>
            <div>
                <div class="rm-stat-label">Featured Items</div>
                <div class="rm-stat-value">
                    <?= (int)($stats['featured_items'] ?? 0) ?>
                </div>
            </div>
        </div>

    </div>

    <!-- CATEGORY MANAGEMENT -->

    <section class="rm-section" id="categories">

        <div class="rm-section-header">
            <div>
                <h2 class="rm-section-title">Food Categories</h2>
                <p class="rm-section-subtitle">
                    <?= count($categories) ?> categories · <?= $activeCategories ?> active
                </p>
            </div>
        </div>

        <div class="rm-section-body">

            <div class="rm-form-layout">

                <!-- CATEGORY FORM -->

                <div>

                    <h3 class="rm-section-title" style="margin-bottom:16px;">
                        <?= $editCategory ? 'Edit Category' : 'Create New Category' ?>
                    </h3>

                    <form method="POST">

                        <input type="hidden" name="csrf_token" value="<?= menuEscape($csrfToken) ?>">

                        <input
                            type="hidden"
                            name="action"
                            value="<?= $editCategory ? 'update_category' : 'create_category' ?>"
                        >

                        <?php if ($editCategory): ?>
                            <input
                                type="hidden"
                                name="category_id"
                                value="<?= (int)$editCategory['id'] ?>"
                            >
                        <?php endif; ?>

                        <div class="rm-form-grid">

                            <div class="rm-field full">
                                <label>Category Name *</label>
                                <input
                                    type="text"
                                    name="category_name"
                                    maxlength="100"
                                    required
                                    placeholder="Example: Starters, Main Course, Desserts"
                                    value="<?= menuEscape($editCategory['category_name'] ?? '') ?>"
                                >
                            </div>

                            <div class="rm-field full">
                                <label>Description</label>
                                <textarea
                                    name="category_description"
                                    placeholder="Short description about this category..."
                                ><?= menuEscape($editCategory['description'] ?? '') ?></textarea>
                            </div>

                            <div class="rm-field">
                                <label>Display Order</label>
                                <input
                                    type="number"
                                    name="sort_order"
                                    min="0"
                                    value="<?= (int)($editCategory['sort_order'] ?? 0) ?>"
                                >
                            </div>

                            <div class="rm-field">
                                <label>Status</label>
                                <select name="category_status" aria-label="Category status">
                                    <option
                                        value="active"
                                        <?= ($editCategory['status'] ?? 'active') === 'active' ? 'selected' : '' ?>
                                    >
                                        Active
                                    </option>

                                    <option
                                        value="inactive"
                                        <?= ($editCategory['status'] ?? '') === 'inactive' ? 'selected' : '' ?>
                                    >
                                        Inactive
                                    </option>
                                </select>
                            </div>

                        </div>

                        <div class="rm-form-actions">

                            <button type="submit" class="rm-btn rm-btn-primary">
                                <?= $editCategory ? 'Update Category' : 'Create Category' ?>
                            </button>

                            <?php if ($editCategory): ?>
                                <a href="menu.php#categories" class="rm-btn rm-btn-light">
                                    Cancel
                                </a>
                            <?php endif; ?>

                        </div>

                    </form>

                </div>

                <!-- CATEGORY INFORMATION -->

                <div class="rm-note">
                    <strong>Category management</strong>
                    <br><br>
                    Create categories to organise your restaurant menu.
                    <br><br>
                    <strong>Display Order:</strong> Lower numbers appear first.
                    <br><br>
                    <strong>Inactive Category:</strong> It can be hidden from the customer-facing menu.
                    <br><br>
                    <strong>Delete Protection:</strong> Categories containing menu items cannot be deleted.
                </div>

            </div>

            <div style="margin:25px 0 15px;border-top:1px solid #eeeaf3;"></div>

            <h3 class="rm-section-title" style="margin-bottom:15px;">
                Existing Categories
            </h3>

            <?php if (empty($categories)): ?>

                <div class="rm-empty">
                    <strong>No categories created yet</strong>
                    Create your first restaurant food category above.
                </div>

            <?php else: ?>

                <div class="rm-category-grid">

                    <?php foreach ($categories as $category): ?>

                        <div class="rm-category-card">

                            <div class="rm-category-top">

                                <div class="rm-category-name">
                                    <?= menuEscape($category['category_name']) ?>
                                </div>

                                <span class="rm-badge <?= $category['status'] === 'active' ? 'rm-badge-active' : 'rm-badge-inactive' ?>">
                                    <?= ucfirst(menuEscape($category['status'])) ?>
                                </span>

                            </div>

                            <div class="rm-category-description">
                                <?= menuEscape($category['description'] ?: 'No description added.') ?>
                            </div>

                            <div class="rm-category-meta">
                                <span><?= (int)$category['item_count'] ?> menu items</span>
                                <span>Order: <?= (int)$category['sort_order'] ?></span>
                            </div>

                            <div class="rm-category-actions">

                                <a
                                    href="menu.php?edit_category=<?= (int)$category['id'] ?>#categories"
                                    class="rm-mini-btn"
                                >
                                    Edit
                                </a>

                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?= menuEscape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="toggle_category">
                                    <input type="hidden" name="category_id" value="<?= (int)$category['id'] ?>">

                                    <button type="submit" class="rm-mini-btn">
                                        <?= $category['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                    </button>
                                </form>

                                <form
                                    method="POST"
                                    style="display:inline;"
                                    onsubmit="return confirm('Delete this category?');"
                                >
                                    <input type="hidden" name="csrf_token" value="<?= menuEscape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="delete_category">
                                    <input type="hidden" name="category_id" value="<?= (int)$category['id'] ?>">

                                    <button type="submit" class="rm-mini-btn danger">
                                        Delete
                                    </button>
                                </form>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

    </section>

    <!-- ADD / EDIT MENU ITEM -->

    <section class="rm-section" id="add-item">

        <div class="rm-section-header">
            <div>
                <h2 class="rm-section-title">
                    <?= $editItem ? 'Edit Menu Item' : 'Add New Menu Item' ?>
                </h2>

                <p class="rm-section-subtitle">
                    Add food details, pricing, images and availability.
                </p>
            </div>
        </div>

        <div class="rm-section-body">

            <?php if (empty($categories)): ?>

                <div class="rm-alert rm-alert-error">
                    Create a category first. You cannot add a menu item without a category.
                </div>

            <?php else: ?>

                <form method="POST" enctype="multipart/form-data">

                    <input type="hidden" name="csrf_token" value="<?= menuEscape($csrfToken) ?>">

                    <input
                        type="hidden"
                        name="action"
                        value="<?= $editItem ? 'update_item' : 'create_item' ?>"
                    >

                    <?php if ($editItem): ?>
                        <input
                            type="hidden"
                            name="item_id"
                            value="<?= (int)$editItem['id'] ?>"
                        >
                    <?php endif; ?>

                    <div class="rm-form-grid">

                        <div class="rm-field">
                            <label>Item Name *</label>
                            <input
                                type="text"
                                name="item_name"
                                maxlength="150"
                                required
                                placeholder="Example: Paneer Tikka"
                                value="<?= menuEscape($editItem['item_name'] ?? '') ?>"
                            >
                        </div>

                        <div class="rm-field">
                            <label>Category *</label>

                            <select name="category_id" required aria-label="Menu item category">
                                <option value="">Select Category</option>

                                <?php foreach ($categories as $category): ?>

                                    <option
                                        value="<?= (int)$category['id'] ?>"
                                        <?= (int)($editItem['category_id'] ?? 0) === (int)$category['id'] ? 'selected' : '' ?>
                                    >
                                        <?= menuEscape($category['category_name']) ?>
                                        <?= $category['status'] === 'inactive' ? ' (Inactive)' : '' ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="rm-field">
                            <label>Price (INR) *</label>
                            <input
                                type="number"
                                name="price"
                                min="0"
                                max="99999999"
                                step="0.01"
                                required
                                placeholder="250.00"
                                value="<?= menuEscape($editItem['price'] ?? '') ?>"
                            >
                        </div>

                        <div class="rm-field">
                            <label>Food Type *</label>

                            <select name="food_type" required>
                                <option value="veg" <?= ($editItem['food_type'] ?? 'veg') === 'veg' ? 'selected' : '' ?>>
                                    Vegetarian
                                </option>

                                <option value="non_veg" <?= ($editItem['food_type'] ?? '') === 'non_veg' ? 'selected' : '' ?>>
                                    Non-Vegetarian
                                </option>

                                <option value="egg" <?= ($editItem['food_type'] ?? '') === 'egg' ? 'selected' : '' ?>>
                                    Egg
                                </option>
                            </select>
                        </div>

                        <div class="rm-field">
                            <label>Preparation Time (Minutes)</label>
                            <input
                                type="number"
                                name="preparation_time"
                                min="0"
                                max="600"
                                value="<?= (int)($editItem['preparation_time'] ?? 15) ?>"
                            >
                        </div>

                        <div class="rm-field">
                            <label>Food Image</label>
                            <input
                                type="file"
                                name="item_image"
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            >
                            <small>JPG, PNG or WebP. Maximum 3 MB.</small>

                            <?php if (!empty($editItem['image'])): ?>

                                <div class="rm-current-image">
                                    <?php if (menuImageUrl($editItem['image'])): ?>
                                        <img
                                            src="<?= menuEscape(menuImageUrl($editItem['image'])) ?>"
                                            alt="Current menu image"
                                        >
                                    <?php endif; ?>

                                    <span style="font-size:11px;color:#858197;">
                                        Current image. Upload a new image to replace it.
                                    </span>
                                </div>

                            <?php endif; ?>

                        </div>

                        <div class="rm-field full">
                            <label>Description</label>
                            <textarea
                                name="item_description"
                                placeholder="Describe ingredients, taste or serving details..."
                            ><?= menuEscape($editItem['description'] ?? '') ?></textarea>
                        </div>

                        <div class="rm-field full">

                            <label>Item Settings</label>

                            <div class="rm-checkbox-row">

                                <label class="rm-checkbox">
                                    <input
                                        type="checkbox"
                                        name="is_available"
                                        value="1"
                                        <?= !isset($editItem) || (int)$editItem['is_available'] === 1 ? 'checked' : '' ?>
                                    >
                                    Available for ordering
                                </label>

                                <label class="rm-checkbox">
                                    <input
                                        type="checkbox"
                                        name="is_featured"
                                        value="1"
                                        <?= isset($editItem) && (int)$editItem['is_featured'] === 1 ? 'checked' : '' ?>
                                    >
                                    Mark as featured
                                </label>

                            </div>

                        </div>

                    </div>

                    <div class="rm-form-actions">

                        <button type="submit" class="rm-btn rm-btn-primary">
                            <?= $editItem ? 'Update Menu Item' : 'Save Menu Item' ?>
                        </button>

                        <?php if ($editItem): ?>
                            <a href="menu.php#add-item" class="rm-btn rm-btn-light">
                                Cancel
                            </a>
                        <?php endif; ?>

                    </div>

                </form>

            <?php endif; ?>

        </div>

    </section>

    <!-- MENU ITEMS LIST -->

    <section class="rm-section" id="menu-items">

        <div class="rm-section-header">

            <div>
                <h2 class="rm-section-title">Restaurant Menu Items</h2>
                <p class="rm-section-subtitle">
                    View and manage all restaurant food items.
                </p>
            </div>

            <div class="rm-filter-bar">

                <input
                    type="search"
                    id="menuSearch"
                    placeholder="Search menu items..."
                >

                <select id="categoryFilter">
                    <option value="0">All Categories</option>

                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int)$category['id'] ?>">
                            <?= menuEscape($category['category_name']) ?>
                        </option>
                    <?php endforeach; ?>

                </select>

                <select id="availabilityFilter">
                    <option value="all">All Status</option>
                    <option value="available">Available</option>
                    <option value="unavailable">Unavailable</option>
                </select>

            </div>

        </div>

        <div class="rm-table-wrap">

            <table class="rm-table" id="menuItemsTable">

                <thead>
                    <tr>
                        <th>Menu Item</th>
                        <th>Category</th>
                        <th>Food Type</th>
                        <th>Price</th>
                        <th>Prep. Time</th>
                        <th>Status</th>
                        <th>Featured</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($menuItems)): ?>

                        <tr>
                            <td colspan="8">
                                <div class="rm-empty">
                                    <strong>No menu items found</strong>
                                    Add your first restaurant menu item above.
                                </div>
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($menuItems as $item): ?>

                            <?php
                                $imageUrl = menuImageUrl($item['image']);
                                $foodType = $item['food_type'];
                            ?>

                            <tr
                                class="menu-item-row"
                                data-name="<?= menuEscape(strtolower($item['item_name'])) ?>"
                                data-category="<?= (int)$item['category_id'] ?>"
                                data-status="<?= (int)$item['is_available'] === 1 ? 'available' : 'unavailable' ?>"
                            >

                                <td data-label="Menu item">

                                    <div class="rm-item-cell">

                                        <?php if ($imageUrl): ?>

                                            <img
                                                class="rm-item-image"
                                                src="<?= menuEscape($imageUrl) ?>"
                                                alt="<?= menuEscape($item['item_name']) ?>"
                                            >

                                        <?php else: ?>

                                            <div class="rm-item-placeholder">
                                                <i class="fas fa-utensils"></i>
                                            </div>

                                        <?php endif; ?>

                                        <div>
                                            <div class="rm-item-name">
                                                <?= menuEscape($item['item_name']) ?>
                                            </div>

                                            <div class="rm-item-description">
                                                <?= menuEscape($item['description'] ?: 'No description') ?>
                                            </div>
                                        </div>

                                    </div>

                                </td>

                                <td data-label="Category"><?= menuEscape($item['category_name']) ?></td>

                                <td data-label="Food type">
                                    <span class="rm-food-type">
                                        <span class="rm-food-dot <?= menuEscape($foodType) ?>"></span>
                                        <?= menuEscape(str_replace('_', ' ', $foodType)) ?>
                                    </span>
                                </td>

                                <td class="rm-price" data-label="Price">
                                    ₹<?= number_format((float)$item['price'], 2) ?>
                                </td>

                                <td data-label="Prep. time">
                                    <?= (int)$item['preparation_time'] ?> min
                                </td>

                                <td data-label="Availability">
                                    <span class="rm-badge <?= (int)$item['is_available'] === 1 ? 'rm-badge-available' : 'rm-badge-unavailable' ?>">
                                        <?= (int)$item['is_available'] === 1 ? 'Available' : 'Unavailable' ?>
                                    </span>
                                </td>

                                <td data-label="Featured">
                                    <?php if ((int)$item['is_featured'] === 1): ?>
                                        <span class="rm-badge rm-badge-featured">Featured</span>
                                    <?php else: ?>
                                        <span style="color:#aaa;font-size:11px;">—</span>
                                    <?php endif; ?>
                                </td>

                                <td data-label="Actions">

                                    <div class="rm-row-actions">

                                        <a
                                            href="menu.php?edit_item=<?= (int)$item['id'] ?>#add-item"
                                            class="rm-mini-btn"
                                        >
                                            Edit
                                        </a>

                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?= menuEscape($csrfToken) ?>">
                                            <input type="hidden" name="action" value="toggle_item">
                                            <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">

                                            <button type="submit" class="rm-mini-btn">
                                                <?= (int)$item['is_available'] === 1 ? 'Disable' : 'Enable' ?>
                                            </button>
                                        </form>

                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?= menuEscape($csrfToken) ?>">
                                            <input type="hidden" name="action" value="toggle_featured">
                                            <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">

                                            <button type="submit" class="rm-mini-btn">
                                                <?= (int)$item['is_featured'] === 1 ? 'Unfeature' : 'Feature' ?>
                                            </button>
                                        </form>

                                        <form
                                            method="POST"
                                            onsubmit="return confirm('Delete this menu item? If it is linked to an order, it will be made unavailable instead.');"
                                        >
                                            <input type="hidden" name="csrf_token" value="<?= menuEscape($csrfToken) ?>">
                                            <input type="hidden" name="action" value="delete_item">
                                            <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">

                                            <button type="submit" class="rm-mini-btn danger">
                                                Delete
                                            </button>
                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

            <div class="rm-empty rm-hidden" id="noMenuResults">
                <strong>No matching menu items</strong>
                Try another search or filter.
            </div>

        </div>

    </section>

</div>

<script>
/* =========================================================
   MENU SEARCH + FILTER
========================================================= */

(function () {

    const searchInput = document.getElementById('menuSearch');
    const categoryFilter = document.getElementById('categoryFilter');
    const availabilityFilter = document.getElementById('availabilityFilter');
    const rows = document.querySelectorAll('.menu-item-row');
    const noResults = document.getElementById('noMenuResults');
    const table = document.getElementById('menuItemsTable');

    if (!searchInput || !categoryFilter || !availabilityFilter) {
        return;
    }

    function filterMenuItems() {

        const search = searchInput.value.trim().toLowerCase();
        const category = categoryFilter.value;
        const availability = availabilityFilter.value;

        let visibleCount = 0;

        rows.forEach(function (row) {

            const name = row.dataset.name || '';
            const rowCategory = row.dataset.category || '';
            const rowStatus = row.dataset.status || '';

            const matchesSearch = name.includes(search);

            const matchesCategory =
                category === '0' || rowCategory === category;

            const matchesAvailability =
                availability === 'all' || rowStatus === availability;

            const visible =
                matchesSearch &&
                matchesCategory &&
                matchesAvailability;

            row.style.display = visible ? '' : 'none';

            if (visible) {
                visibleCount++;
            }
        });

        if (noResults) {
            noResults.classList.toggle('rm-hidden', visibleCount !== 0);
        }

        if (table) {
            table.style.display = rows.length > 0 && visibleCount === 0 ? 'none' : '';
        }
    }

    searchInput.addEventListener('input', filterMenuItems);
    categoryFilter.addEventListener('change', filterMenuItems);
    availabilityFilter.addEventListener('change', filterMenuItems);

})();

/* =========================================================
   VIEWPORT-AWARE CUSTOM SELECTS
   Keeps the original select controls active for PHP forms
   and existing filter logic.
========================================================= */
(function () {
    const page = document.querySelector('.restaurant-menu-page');
    if (!page) return;

    let openControl = null;

    function closeDropdown() {
        if (!openControl) return;
        openControl.menu.classList.remove('is-open');
        openControl.trigger.setAttribute('aria-expanded', 'false');
        openControl = null;
    }

    function positionMenu(control) {
        const rect = control.trigger.getBoundingClientRect();
        const vv = window.visualViewport;
        const viewportW = vv ? vv.width : document.documentElement.clientWidth;
        const viewportH = vv ? vv.height : window.innerHeight;
        const offsetLeft = vv ? vv.offsetLeft : 0;
        const offsetTop = vv ? vv.offsetTop : 0;
        const margin = 8;
        const width = Math.max(120, Math.min(Math.max(rect.width, 180), viewportW - margin * 2));
        const left = Math.max(margin, Math.min(rect.left - offsetLeft, viewportW - width - margin));

        control.menu.style.width = width + 'px';
        control.menu.style.left = (left + offsetLeft) + 'px';
        control.menu.style.top = (offsetTop + margin) + 'px';
        control.menu.style.maxHeight = Math.max(100, viewportH - margin * 2) + 'px';

        const menuRect = control.menu.getBoundingClientRect();
        const topInViewport = rect.top - offsetTop;
        const bottomInViewport = rect.bottom - offsetTop;
        const below = viewportH - bottomInViewport - margin;
        const above = topInViewport - margin;
        const desired = Math.min(menuRect.height, 300);
        const openAbove = below < Math.min(desired, 190) && above > below;
        const available = Math.max(100, openAbove ? above : below);
        const finalHeight = Math.min(desired, available);
        const top = openAbove ? topInViewport - finalHeight - 6 : bottomInViewport + 6;
        control.menu.style.maxHeight = finalHeight + 'px';
        control.menu.style.top = (offsetTop + Math.max(margin, Math.min(top, viewportH - finalHeight - margin))) + 'px';
    }

    function syncOptions(control) {
        const selected = control.select.value;
        control.options.forEach(function (entry) {
            const active = entry.option.value === selected;
            entry.button.setAttribute('aria-selected', active ? 'true' : 'false');
            entry.check.textContent = active ? '✓' : '';
        });
        const option = control.select.options[control.select.selectedIndex];
        control.value.textContent = option ? option.textContent.trim() : 'Select an option';
    }

    page.querySelectorAll('select').forEach(function (select, index) {
        if (select.dataset.rmEnhanced === '1') return;
        select.dataset.rmEnhanced = '1';
        select.classList.add('rm-select-native');

        const wrap = document.createElement('div');
        wrap.className = 'rm-select-wrap';
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(select);

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'rm-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.setAttribute('aria-label', select.getAttribute('aria-label') || select.name || 'Choose an option');
        trigger.innerHTML = '<span class="rm-select-value"></span><span class="rm-select-chevron" aria-hidden="true">▾</span>';
        wrap.appendChild(trigger);

        const menu = document.createElement('div');
        menu.className = 'rm-select-menu';
        menu.id = 'rm-select-menu-' + index;
        menu.setAttribute('role', 'listbox');
        document.body.appendChild(menu);
        trigger.setAttribute('aria-controls', menu.id);

        const control = { select, wrap, trigger, menu, value: trigger.querySelector('.rm-select-value'), options: [], activeIndex: 0 };

        Array.from(select.options).forEach(function (option, optionIndex) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'rm-select-option';
            button.setAttribute('role', 'option');
            button.disabled = option.disabled;
            const label = document.createElement('span');
            label.textContent = option.textContent.trim();
            const check = document.createElement('span');
            check.className = 'rm-select-check';
            check.setAttribute('aria-hidden', 'true');
            button.append(label, check);
            menu.appendChild(button);
            const entry = { button, option, check, index: optionIndex };
            control.options.push(entry);

            button.addEventListener('click', function () {
                if (option.disabled) return;
                select.value = option.value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
                syncOptions(control);
                closeDropdown();
                trigger.focus();
            });
        });

        function openDropdown() {
            if (openControl && openControl !== control) closeDropdown();
            openControl = control;
            menu.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            syncOptions(control);
            positionMenu(control);
            const selectedIndex = control.options.findIndex(x => x.option.value === select.value && !x.button.disabled);
            control.activeIndex = selectedIndex >= 0 ? selectedIndex : control.options.findIndex(x => !x.button.disabled);
            control.options.forEach((entry, i) => entry.button.classList.toggle('is-active', i === control.activeIndex));
        }

        trigger.addEventListener('click', function () {
            if (openControl === control) closeDropdown();
            else openDropdown();
        });

        trigger.addEventListener('keydown', function (event) {
            if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(event.key)) {
                event.preventDefault();
                if (openControl !== control) openDropdown();
                else moveActive(event.key === 'ArrowUp' ? -1 : 1);
            }
        });

        function moveActive(direction) {
            const enabled = control.options.map((x, i) => x.button.disabled ? -1 : i).filter(i => i >= 0);
            if (!enabled.length) return;
            let position = enabled.indexOf(control.activeIndex);
            position = (position + direction + enabled.length) % enabled.length;
            control.activeIndex = enabled[position];
            control.options.forEach((entry, i) => entry.button.classList.toggle('is-active', i === control.activeIndex));
            control.options[control.activeIndex].button.focus();
            control.options[control.activeIndex].button.scrollIntoView({ block: 'nearest' });
        }

        menu.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault(); moveActive(event.key === 'ArrowDown' ? 1 : -1);
            } else if (event.key === 'Home' || event.key === 'End') {
                event.preventDefault();
                const enabled = control.options.map((x, i) => x.button.disabled ? -1 : i).filter(i => i >= 0);
                if (enabled.length) {
                    control.activeIndex = event.key === 'Home' ? enabled[0] : enabled[enabled.length - 1];
                    control.options[control.activeIndex].button.focus();
                }
            } else if (event.key === 'Escape' || event.key === 'Tab') {
                closeDropdown(); trigger.focus();
            }
        });

        select.addEventListener('change', function () { syncOptions(control); });
        syncOptions(control);
    });

    document.addEventListener('pointerdown', function (event) {
        if (!openControl) return;
        if (!openControl.wrap.contains(event.target) && !openControl.menu.contains(event.target)) closeDropdown();
    });
    window.addEventListener('resize', function () { if (openControl) positionMenu(openControl); });
    window.addEventListener('scroll', function () { if (openControl) positionMenu(openControl); }, true);
    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', function () { if (openControl) positionMenu(openControl); });
        window.visualViewport.addEventListener('scroll', function () { if (openControl) positionMenu(openControl); });
    }
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') closeDropdown(); });
})();
</script>

</div>
</div>
</body>
</html>