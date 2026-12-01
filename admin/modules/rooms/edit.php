
<?php
require_once("../../includes/auth_check.php");
require_once("../../includes/db.php");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================
   VALIDATE ROOM ID
========================================= */

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header("Location: list.php");
    exit();
}

/* =========================================
   CSRF TOKEN
========================================= */

if (empty($_SESSION['edit_room_csrf'])) {
    $_SESSION['edit_room_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['edit_room_csrf'];

/* =========================================
   FETCH ROOM
========================================= */

$stmt = $conn->prepare("SELECT * FROM rooms WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();

$room = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$room) {
    header("Location: list.php");
    exit();
}

/* =========================================
   FORM VALUES
========================================= */

$name = $room['name'] ?? '';
$price = $room['price'] ?? '';
$rating = $room['rating'] ?? '';
$location = $room['location'] ?? '';
$features = $room['features'] ?? '';

$currentImage = $room['image'] ?? '';

$errors = [];

/* =========================================
   HANDLE UPDATE
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $price = trim($_POST['price'] ?? '');
    $rating = trim($_POST['rating'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $features = trim($_POST['features'] ?? '');

    /* CSRF */

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['edit_room_csrf'], $submittedToken)
    ) {
        $errors[] = "Your session has expired. Please refresh and try again.";
    }

    /* BASIC VALIDATION */

    if ($name === '') {
        $errors[] = "Room name is required.";
    }

    if (strlen($name) > 150) {
        $errors[] = "Room name cannot exceed 150 characters.";
    }

    if ($price === '' || !is_numeric($price) || (float)$price <= 0) {
        $errors[] = "Please enter a valid room price greater than zero.";
    }

    /* =====================================
       OPTIONAL IMAGE VALIDATION
    ===================================== */

    $newImagePath = $currentImage;
    $newImageDestination = null;

    $hasNewImage = isset($_FILES['image'])
        && is_array($_FILES['image'])
        && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE;

    if ($hasNewImage) {

        $file = $_FILES['image'];

        if ($file['error'] !== UPLOAD_ERR_OK) {

            $errors[] = "Image upload failed. Please select the image again.";

        } elseif ($file['size'] > 5 * 1024 * 1024) {

            $errors[] = "Image size must not exceed 5 MB.";

        } elseif (!is_uploaded_file($file['tmp_name'])) {

            $errors[] = "Invalid image upload.";

        } else {

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($file['tmp_name']);

            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($allowedTypes[$mimeType])) {

                $errors[] = "Only JPG, PNG and WEBP images are allowed.";

            } elseif (@getimagesize($file['tmp_name']) === false) {

                $errors[] = "The uploaded file is not a valid image.";

            }
        }
    }

    /* =====================================
       UPLOAD NEW IMAGE
    ===================================== */

    if (empty($errors) && $hasNewImage) {

        $projectRoot = dirname(__DIR__, 3);

        $uploadDir = $projectRoot
            . DIRECTORY_SEPARATOR
            . 'uploads'
            . DIRECTORY_SEPARATOR
            . 'rooms'
            . DIRECTORY_SEPARATOR;

        if (!is_dir($uploadDir)) {

            if (!mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                $errors[] = "Unable to create the image upload directory.";
            }

        }

        if (empty($errors) && !is_writable($uploadDir)) {
            $errors[] = "The image upload directory is not writable.";
        }

        if (empty($errors)) {

            $imageName = 'room_' . bin2hex(random_bytes(16))
                . '.' . $allowedTypes[$mimeType];

            $newImageDestination = $uploadDir . $imageName;

            $newImagePath = 'uploads/rooms/' . $imageName;

            if (!move_uploaded_file(
                $file['tmp_name'],
                $newImageDestination
            )) {

                $errors[] = "Unable to save the uploaded image.";

                $newImageDestination = null;
            }
        }
    }

    /* =====================================
       UPDATE DATABASE
    ===================================== */

    if (empty($errors)) {

        try {

            if ($hasNewImage) {

                $stmt = $conn->prepare("
                    UPDATE rooms
                    SET
                        name = ?,
                        price = ?,
                        image = ?,
                        rating = ?,
                        location = ?,
                        features = ?
                    WHERE id = ?
                ");

                if (!$stmt) {
                    throw new Exception("Unable to prepare room update.");
                }

                $roomPrice = (float)$price;

                $stmt->bind_param(
                    "sdssssi",
                    $name,
                    $roomPrice,
                    $newImagePath,
                    $rating,
                    $location,
                    $features,
                    $id
                );

            } else {

                $stmt = $conn->prepare("
                    UPDATE rooms
                    SET
                        name = ?,
                        price = ?,
                        rating = ?,
                        location = ?,
                        features = ?
                    WHERE id = ?
                ");

                if (!$stmt) {
                    throw new Exception("Unable to prepare room update.");
                }

                $roomPrice = (float)$price;

                $stmt->bind_param(
                    "sdsssi",
                    $name,
                    $roomPrice,
                    $rating,
                    $location,
                    $features,
                    $id
                );
            }

            if (!$stmt->execute()) {
                throw new Exception("Unable to update room information.");
            }

            $stmt->close();

            /* =================================
               DELETE OLD IMAGE AFTER SUCCESS
            ================================= */

            if ($hasNewImage && $currentImage !== '') {

                $projectRoot = dirname(__DIR__, 3);

                $oldImagePath = $projectRoot
                    . DIRECTORY_SEPARATOR
                    . str_replace(
                        '/',
                        DIRECTORY_SEPARATOR,
                        ltrim($currentImage, '/')
                    );

                $oldImagePrefix = 'uploads/rooms/';

                if (
                    strpos($currentImage, $oldImagePrefix) === 0 &&
                    is_file($oldImagePath) &&
                    realpath(dirname($oldImagePath)) ===
                    realpath($projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'rooms')
                ) {
                    @unlink($oldImagePath);
                }
            }

            $_SESSION['edit_room_csrf'] = bin2hex(random_bytes(32));

            $_SESSION['room_success'] = "Room information updated successfully.";

            header("Location: list.php");
            exit();

        } catch (Throwable $e) {

            // Remove new image if database update fails.
            if (
                $newImageDestination !== null &&
                is_file($newImageDestination)
            ) {
                @unlink($newImageDestination);
            }

            error_log("HotelLux Edit Room Error: " . $e->getMessage());

            $errors[] = "Something went wrong while updating the room. Please try again.";
        }
    }
}

/* =========================================
   IMAGE URL
========================================= */

$imageUrl = '';

if ($currentImage !== '') {

    if (
        strpos($currentImage, 'http://') === 0 ||
        strpos($currentImage, 'https://') === 0
    ) {
        $imageUrl = $currentImage;
    } else {
        $imageUrl = '/hotel-booking/' . ltrim($currentImage, '/');
    }
}

?>

<?php include(__DIR__ . "/../../includes/header.php"); ?>

<style>

/* =========================================
   EDIT ROOM PAGE
========================================= */

.edit-room-page {
    max-width: 1100px;
    margin: 0 auto;
    color: #252a3a;
}

.edit-room-header {
    margin-bottom: 25px;
}

.edit-room-header h1 {
    font-size: 24px;
    font-weight: 800;
    color: #20243a;
    letter-spacing: -.6px;
}

.edit-room-header p {
    color: #9299aa;
    font-size: 12px;
    margin-top: 7px;
}

.breadcrumb {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 13px;
    color: #9a9eae;
    font-size: 11px;
}

.breadcrumb a {
    color: #7565c9;
    text-decoration: none;
    font-weight: 700;
}

/* ROOM ID LABEL */

.room-reference {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 11px;
    background: #f0edfc;
    color: #6957c8;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 700;
    margin-top: 12px;
}

/* =========================================
   LAYOUT
========================================= */

.edit-room-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 320px;
    align-items: start;
    gap: 20px;
}

.form-card,
.preview-card {
    background: #fff;
    border: 1px solid #eaebf1;
    border-radius: 13px;
    overflow: hidden;
}

.form-card-header {
    padding: 20px 23px;
    border-bottom: 1px solid #eff0f4;
}

.form-card-header h2 {
    font-size: 14px;
    font-weight: 800;
    color: #30364b;
}

.form-card-header p {
    font-size: 10px;
    color: #969daf;
    margin-top: 5px;
}

.form-card-body {
    padding: 24px;
}

/* =========================================
   FORM SECTIONS
========================================= */

.form-section {
    margin-bottom: 27px;
}

.section-heading {
    display: flex;
    align-items: center;
    gap: 10px;
    padding-bottom: 13px;
    margin-bottom: 18px;
    border-bottom: 1px solid #f0f1f5;
}

.section-icon {
    width: 32px;
    height: 32px;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f0edfc;
    color: #705dc8;
    font-size: 13px;
}

.section-heading h3 {
    font-size: 12px;
    color: #30364b;
    font-weight: 800;
}

.section-heading p {
    font-size: 10px;
    color: #9a9eae;
    margin-top: 3px;
}

/* =========================================
   INPUTS
========================================= */

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.form-group {
    margin-bottom: 17px;
    min-width: 0;
}

.form-group.full-width {
    grid-column: 1 / -1;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    color: #4a5063;
    font-size: 11px;
    font-weight: 700;
}

.required {
    color: #e15a65;
}

.input-wrapper {
    position: relative;
}

.input-wrapper i {
    position: absolute;
    top: 50%;
    left: 13px;
    transform: translateY(-50%);
    color: #a0a5b4;
    font-size: 12px;
    pointer-events: none;
}

.form-control {
    width: 100%;
    min-height: 43px;
    padding: 11px 13px;
    border: 1px solid #e5e7ee;
    border-radius: 8px;
    background: #fafbfc;
    color: #30364b;
    outline: none;
    font-family: inherit;
    font-size: 11px;
    transition: .2s ease;
}

.input-wrapper .form-control {
    padding-left: 37px;
}

.form-control:focus {
    border-color: #8879dc;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(112,93,200,.09);
}

.form-control::placeholder {
    color: #b2b6c2;
}

.field-hint {
    color: #a0a5b4;
    font-size: 10px;
    margin-top: 7px;
}

/* =========================================
   IMAGE UPLOAD
========================================= */

.upload-zone {
    border: 1.5px dashed #d8d5ed;
    background: #faf9ff;
    border-radius: 11px;
    padding: 22px 15px;
    text-align: center;
    cursor: pointer;
    transition: .2s ease;
}

.upload-zone:hover,
.upload-zone.drag-over {
    background: #f2efff;
    border-color: #8b7ce0;
}

.upload-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: #eeebfc;
    color: #7563c8;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 12px;
    font-size: 18px;
}

.upload-zone h4 {
    color: #42485c;
    font-size: 12px;
    margin-bottom: 6px;
}

.upload-zone p {
    color: #a0a5b4;
    font-size: 10px;
}

.upload-zone strong {
    color: #7563c8;
}

.upload-input {
    display: none;
}

.current-image-label {
    color: #777e90;
    font-size: 10px;
    font-weight: 700;
    margin-bottom: 9px;
}

.image-preview-box {
    display: block;
    margin-bottom: 14px;
    border: 1px solid #eaebf1;
    border-radius: 10px;
    padding: 9px;
    background: #fff;
}

.image-preview-box img {
    width: 100%;
    max-height: 210px;
    object-fit: cover;
    border-radius: 7px;
}

.image-preview-box img[src=""] {
    display: none;
}

.image-file-info {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-top: 9px;
    color: #777e90;
    font-size: 10px;
}

.new-image-preview {
    display: none;
    margin-top: 14px;
}

.new-image-preview img {
    width: 100%;
    max-height: 210px;
    object-fit: cover;
    border-radius: 8px;
}

/* =========================================
   ALERTS
========================================= */

.error-alert {
    padding: 13px 15px;
    margin-bottom: 20px;
    border-radius: 9px;
    background: #fff1f1;
    border: 1px solid #ffdada;
    color: #b83e48;
    font-size: 11px;
}

.error-alert ul {
    padding-left: 18px;
    margin-top: 7px;
}

.error-alert li {
    margin-bottom: 4px;
}

/* =========================================
   BUTTONS
========================================= */

.form-actions {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 10px;
    padding-top: 19px;
    border-top: 1px solid #eff0f4;
}

.cancel-btn,
.submit-btn {
    min-height: 42px;
    padding: 0 17px;
    border-radius: 8px;
    font-family: inherit;
    font-size: 11px;
    font-weight: 700;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    cursor: pointer;
    transition: .2s ease;
}

.cancel-btn {
    background: #f3f4f7;
    color: #666d80;
}

.cancel-btn:hover {
    background: #e9eaf0;
}

.submit-btn {
    border: none;
    background: #6857c8;
    color: #fff;
    box-shadow: 0 5px 12px rgba(104,87,200,.15);
}

.submit-btn:hover {
    background: #5544b4;
    transform: translateY(-1px);
}

.submit-btn:disabled {
    opacity: .7;
    cursor: not-allowed;
    transform: none;
}

/* =========================================
   SIDE PANEL
========================================= */

.preview-card {
    padding: 19px;
}

.preview-card h3 {
    font-size: 12px;
    font-weight: 800;
    color: #30364b;
    margin-bottom: 15px;
}

.side-image {
    width: 100%;
    height: 175px;
    object-fit: cover;
    border-radius: 9px;
    background: #f3f2fa;
}

.side-image-placeholder {
    height: 175px;
    border-radius: 9px;
    background: #f5f4fb;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    color: #aaa6c8;
    gap: 9px;
}

.side-image-placeholder i {
    font-size: 30px;
}

.side-image-placeholder span {
    font-size: 10px;
}

.room-summary {
    padding: 14px 0;
    border-bottom: 1px solid #f0f1f5;
}

.room-summary-label {
    color: #9a9eae;
    font-size: 10px;
    margin-bottom: 5px;
}

.room-summary-value {
    color: #30364b;
    font-size: 12px;
    font-weight: 800;
    word-break: break-word;
}

.info-list {
    margin-top: 12px;
}

.info-item {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 11px 0;
    border-bottom: 1px solid #f0f1f5;
}

.info-item:last-child {
    border-bottom: none;
}

.info-item i {
    color: #7563c8;
    font-size: 12px;
    margin-top: 2px;
}

.info-item strong {
    display: block;
    color: #454b60;
    font-size: 10px;
    margin-bottom: 4px;
}

.info-item span {
    display: block;
    color: #9a9eae;
    font-size: 10px;
    line-height: 1.5;
}

/* =========================================
   RESPONSIVE
========================================= */

@media (max-width: 900px) {

    .edit-room-layout {
        grid-template-columns: 1fr;
    }

    .preview-card {
        order: -1;
    }

}

@media (max-width: 600px) {

    .edit-room-header h1 {
        font-size: 21px;
    }

    .form-card-body {
        padding: 17px;
    }

    .form-card-header {
        padding: 17px;
    }

    .form-grid {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .form-group.full-width {
        grid-column: auto;
    }

    .form-actions {
        flex-direction: column-reverse;
    }

    .cancel-btn,
    .submit-btn {
        width: 100%;
    }

}

</style>


<div class="edit-room-page">

    <!-- PAGE HEADER -->

    <div class="edit-room-header">

        <div class="breadcrumb">
            <a href="list.php">Room Management</a>
            <i class="fa-solid fa-chevron-right"></i>
            <span>Edit Room</span>
        </div>

        <h1>Edit Room</h1>

        <p>Update room details, pricing, facilities and images.</p>

        <div class="room-reference">
            <i class="fa-solid fa-hashtag"></i>
            Room ID: <?= (int)$id ?>
        </div>

    </div>


    <?php if (!empty($errors)): ?>

        <div class="error-alert">

            <strong>
                <i class="fa-solid fa-circle-exclamation"></i>
                Please check the following:
            </strong>

            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>

        </div>

    <?php endif; ?>


    <div class="edit-room-layout">

        <!-- MAIN FORM -->

        <div class="form-card">

            <div class="form-card-header">

                <h2>Room Information</h2>

                <p>Make changes to the selected room.</p>

            </div>


            <div class="form-card-body">

                <form
                    method="POST"
                    enctype="multipart/form-data"
                    id="editRoomForm"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
                    >


                    <!-- BASIC DETAILS -->

                    <div class="form-section">

                        <div class="section-heading">

                            <div class="section-icon">
                                <i class="fa-solid fa-bed"></i>
                            </div>

                            <div>
                                <h3>Basic Details</h3>
                                <p>Room name and nightly pricing</p>
                            </div>

                        </div>


                        <div class="form-grid">

                            <div class="form-group">

                                <label>
                                    Room Name <span class="required">*</span>
                                </label>

                                <div class="input-wrapper">

                                    <i class="fa-solid fa-door-open"></i>

                                    <input
                                        type="text"
                                        name="name"
                                        class="form-control"
                                        value="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
                                        maxlength="150"
                                        required
                                    >

                                </div>

                            </div>


                            <div class="form-group">

                                <label>
                                    Price Per Night (₹) <span class="required">*</span>
                                </label>

                                <div class="input-wrapper">

                                    <i class="fa-solid fa-indian-rupee-sign"></i>

                                    <input
                                        type="number"
                                        name="price"
                                        class="form-control"
                                        value="<?= htmlspecialchars((string)$price, ENT_QUOTES, 'UTF-8') ?>"
                                        min="0.01"
                                        step="0.01"
                                        required
                                    >

                                </div>

                            </div>

                        </div>

                    </div>


                    <!-- ROOM IMAGE -->

                    <div class="form-section">

                        <div class="section-heading">

                            <div class="section-icon">
                                <i class="fa-solid fa-image"></i>
                            </div>

                            <div>
                                <h3>Room Image</h3>
                                <p>Keep the current image or upload a replacement</p>
                            </div>

                        </div>


                        <?php if ($imageUrl !== ''): ?>

                            <div class="current-image-label">
                                Current Room Image
                            </div>

                            <div class="image-preview-box" id="currentImageBox">

                                <img
                                    src="<?= htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8') ?>"
                                    id="currentPreviewImage"
                                    alt="Current room image"
                                    onerror="this.style.display='none';document.getElementById('imageLoadError').style.display='block';"
                                >

                                <div
                                    id="imageLoadError"
                                    style="display:none;color:#b83e48;font-size:11px;padding:12px;"
                                >
                                    Unable to load the current room image.
                                </div>

                                <div class="image-file-info">
                                    <span>Currently saved image</span>
                                    <span><i class="fa-solid fa-check-circle"></i> Active</span>
                                </div>

                            </div>

                        <?php endif; ?>


                        <label class="upload-zone" id="uploadZone" for="imageInput">

                            <div class="upload-icon">
                                <i class="fa-solid fa-cloud-arrow-up"></i>
                            </div>

                            <h4>Click to upload or drag and drop</h4>

                            <p>JPG, PNG or WEBP · Maximum 5 MB</p>

                        </label>


                        <input
                            type="file"
                            name="image"
                            id="imageInput"
                            class="upload-input"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        >


                        <div class="new-image-preview" id="newImagePreview">

                            <div class="current-image-label">
                                New Image Preview
                            </div>

                            <div class="image-preview-box">

                                <img
                                    src=""
                                    id="previewImage"
                                    alt="New room image preview"
                                >

                                <div class="image-file-info">

                                    <span id="fileName">Selected image</span>

                                    <button
                                        type="button"
                                        id="removeImage"
                                        style="border:none;background:#fff0f0;color:#d34e58;padding:7px 9px;border-radius:6px;font-size:10px;font-weight:700;cursor:pointer;"
                                    >
                                        <i class="fa-solid fa-trash"></i>
                                        Remove
                                    </button>

                                </div>

                            </div>

                        </div>

                    </div>


                    <!-- ADDITIONAL DETAILS -->

                    <div class="form-section">

                        <div class="section-heading">

                            <div class="section-icon">
                                <i class="fa-solid fa-list-check"></i>
                            </div>

                            <div>
                                <h3>Additional Information</h3>
                                <p>Rating, location and room facilities</p>
                            </div>

                        </div>


                        <div class="form-grid">

                            <div class="form-group">

                                <label>Rating</label>

                                <div class="input-wrapper">

                                    <i class="fa-solid fa-star"></i>

                                    <input
                                        type="text"
                                        name="rating"
                                        class="form-control"
                                        value="<?= htmlspecialchars($rating, ENT_QUOTES, 'UTF-8') ?>"
                                        placeholder="e.g. 4.5"
                                    >

                                </div>

                            </div>


                            <div class="form-group">

                                <label>Location</label>

                                <div class="input-wrapper">

                                    <i class="fa-solid fa-location-dot"></i>

                                    <input
                                        type="text"
                                        name="location"
                                        class="form-control"
                                        value="<?= htmlspecialchars($location, ENT_QUOTES, 'UTF-8') ?>"
                                        placeholder="e.g. First Floor"
                                    >

                                </div>

                            </div>


                            <div class="form-group full-width">

                                <label>Room Features</label>

                                <div class="input-wrapper">

                                    <i class="fa-solid fa-wifi"></i>

                                    <input
                                        type="text"
                                        name="features"
                                        class="form-control"
                                        value="<?= htmlspecialchars($features, ENT_QUOTES, 'UTF-8') ?>"
                                        placeholder="e.g. WiFi, AC, King Bed, Smart TV"
                                    >

                                </div>

                                <div class="field-hint">
                                    Enter the facilities and amenities available in this room.
                                </div>

                            </div>

                        </div>

                    </div>


                    <!-- ACTIONS -->

                    <div class="form-actions">

                        <a href="list.php" class="cancel-btn">
                            Cancel
                        </a>

                        <button
                            type="submit"
                            class="submit-btn"
                            id="submitBtn"
                        >
                            <i class="fa-solid fa-floppy-disk"></i>
                            Save Changes
                        </button>

                    </div>

                </form>

            </div>

        </div>


        <!-- SIDE PANEL -->

        <div class="preview-card">

            <h3>Room Overview</h3>


            <?php if ($imageUrl !== ''): ?>

                <img
                    src="<?= htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8') ?>"
                    class="side-image"
                    id="sidePreviewImage"
                    alt="Room overview image"
                >

                <div
                    class="side-image-placeholder"
                    id="sidePlaceholder"
                    style="display:none;"
                >
                    <i class="fa-solid fa-image"></i>
                    <span>Image preview unavailable</span>
                </div>

            <?php else: ?>

                <div class="side-image-placeholder" id="sidePlaceholder">
                    <i class="fa-solid fa-image"></i>
                    <span>No room image available</span>
                </div>

                <img
                    src=""
                    class="side-image"
                    id="sidePreviewImage"
                    alt="Room overview image"
                    style="display:none;"
                >

            <?php endif; ?>


            <div class="room-summary">

                <div class="room-summary-label">Room Name</div>

                <div class="room-summary-value">
                    <?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>
                </div>

            </div>


            <div class="room-summary">

                <div class="room-summary-label">Room ID</div>

                <div class="room-summary-value">
                    #<?= (int)$id ?>
                </div>

            </div>


            <div class="info-list">

                <div class="info-item">

                    <i class="fa-solid fa-shield-halved"></i>

                    <div>
                        <strong>Secure Image Upload</strong>
                        <span>Supported image formats are validated before saving.</span>
                    </div>

                </div>


                <div class="info-item">

                    <i class="fa-solid fa-image"></i>

                    <div>
                        <strong>Existing Image Protected</strong>
                        <span>Your current image remains unchanged unless you upload a replacement.</span>
                    </div>

                </div>


                <div class="info-item">

                    <i class="fa-solid fa-database"></i>

                    <div>
                        <strong>Database Update</strong>
                        <span>Only the selected room's information is updated.</span>
                    </div>

                </div>

            </div>

        </div>

    </div>

</div>


<script>

/* =========================================
   IMAGE PREVIEW
========================================= */

const imageInput = document.getElementById('imageInput');
const uploadZone = document.getElementById('uploadZone');

const newImagePreview = document.getElementById('newImagePreview');
const previewImage = document.getElementById('previewImage');

const fileName = document.getElementById('fileName');
const removeImage = document.getElementById('removeImage');

const sidePreviewImage = document.getElementById('sidePreviewImage');
const sidePlaceholder = document.getElementById('sidePlaceholder');

const currentImageBox = document.getElementById('currentImageBox');

let currentObjectURL = null;


/* SHOW SELECTED IMAGE */

function showImagePreview(file) {

    if (!file) return;

    const allowedTypes = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    if (!allowedTypes.includes(file.type)) {
        alert('Please select a JPG, PNG or WEBP image.');
        imageInput.value = '';
        return;
    }

    if (file.size > 5 * 1024 * 1024) {
        alert('Image size must not exceed 5 MB.');
        imageInput.value = '';
        return;
    }

    if (currentObjectURL) {
        URL.revokeObjectURL(currentObjectURL);
    }

    currentObjectURL = URL.createObjectURL(file);

    previewImage.src = currentObjectURL;
    sidePreviewImage.src = currentObjectURL;

    previewImage.style.display = 'block';
    sidePreviewImage.style.display = 'block';

    fileName.textContent = file.name;

    newImagePreview.style.display = 'block';

    if (currentImageBox) {
        currentImageBox.style.display = 'none';
    }

    sidePlaceholder.style.display = 'none';
}


/* FILE INPUT */

imageInput.addEventListener('change', function () {

    const file = this.files[0];

    if (file) {
        showImagePreview(file);
    }

});


/* REMOVE NEW IMAGE */

removeImage.addEventListener('click', function () {

    imageInput.value = '';

    newImagePreview.style.display = 'none';

    if (currentImageBox) {
        currentImageBox.style.display = 'block';
    }

    if (currentObjectURL) {
        URL.revokeObjectURL(currentObjectURL);
        currentObjectURL = null;
    }

    <?php if ($imageUrl !== ''): ?>
        sidePreviewImage.src = <?= json_encode($imageUrl) ?>;
        sidePreviewImage.style.display = 'block';
        sidePlaceholder.style.display = 'none';
    <?php else: ?>
        sidePreviewImage.src = '';
        sidePreviewImage.style.display = 'none';
        sidePlaceholder.style.display = 'flex';
    <?php endif; ?>

});


/* DRAG AND DROP */

uploadZone.addEventListener('dragover', function (event) {

    event.preventDefault();
    uploadZone.classList.add('drag-over');

});

uploadZone.addEventListener('dragleave', function () {

    uploadZone.classList.remove('drag-over');

});

uploadZone.addEventListener('drop', function (event) {

    event.preventDefault();

    uploadZone.classList.remove('drag-over');

    const file = event.dataTransfer.files[0];

    if (!file) return;

    const transfer = new DataTransfer();
    transfer.items.add(file);

    imageInput.files = transfer.files;

    showImagePreview(file);

});


/* CLEANUP */

window.addEventListener('beforeunload', function () {

    if (currentObjectURL) {
        URL.revokeObjectURL(currentObjectURL);
    }

});


/* PREVENT DOUBLE SUBMISSION */

document.getElementById('editRoomForm').addEventListener('submit', function () {

    if (!this.checkValidity()) {
        return;
    }

    const submitBtn = document.getElementById('submitBtn');

    submitBtn.disabled = true;

    submitBtn.innerHTML =
        '<i class="fa-solid fa-spinner fa-spin"></i> Updating Room...';

});

</script>


<?php include(__DIR__ . "/../../includes/footer.php"); ?>
