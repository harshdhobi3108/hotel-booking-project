
<?php
require_once("../../includes/auth_check.php");
require_once("../../includes/db.php");

/* =========================================
   SESSION & CSRF
========================================= */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['add_room_csrf'])) {
    $_SESSION['add_room_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['add_room_csrf'];

$errors = [];

$name = '';
$price = '';
$rating = '';
$location = '';
$features = '';

/* =========================================
   HANDLE FORM SUBMISSION
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $price = trim($_POST['price'] ?? '');
    $rating = trim($_POST['rating'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $features = trim($_POST['features'] ?? '');

    /* CSRF VALIDATION */

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['add_room_csrf'], $submittedToken)
    ) {
        $errors[] = "Your session has expired. Please refresh the page and try again.";
    }

    /* BASIC VALIDATION */

    if ($name === '') {
        $errors[] = "Please enter a room name.";
    }

    if ($price === '' || !is_numeric($price) || (float)$price <= 0) {
        $errors[] = "Please enter a valid room price greater than zero.";
    }

    /* IMAGE VALIDATION */

    if (
        !isset($_FILES['image']) ||
        !is_array($_FILES['image']) ||
        $_FILES['image']['error'] !== UPLOAD_ERR_OK
    ) {
        $errors[] = "Please select a room image to upload.";
    }

    $tmpName = '';
    $imageExtension = '';

    if (empty($errors)) {

        $file = $_FILES['image'];

        $maxFileSize = 5 * 1024 * 1024;

        if ($file['size'] > $maxFileSize) {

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

            } else {

                $imageInfo = @getimagesize($file['tmp_name']);

                if ($imageInfo === false) {

                    $errors[] = "The uploaded file is not a valid image.";

                } else {

                    $tmpName = $file['tmp_name'];
                    $imageExtension = $allowedTypes[$mimeType];

                }
            }
        }
    }

    /* =====================================
       UPLOAD & DATABASE INSERT
    ===================================== */

    if (empty($errors)) {

        // Project root: hotel-booking/
        $projectRoot = dirname(__DIR__, 3);

        $uploadDir = $projectRoot
            . DIRECTORY_SEPARATOR
            . 'uploads'
            . DIRECTORY_SEPARATOR
            . 'rooms'
            . DIRECTORY_SEPARATOR;

        if (!is_dir($uploadDir)) {

            if (!mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                $errors[] = "Unable to create the room image upload directory.";
            }

        }

        if (empty($errors) && !is_writable($uploadDir)) {
            $errors[] = "The room image upload directory is not writable.";
        }

        if (empty($errors)) {

            $imageName = 'room_' . bin2hex(random_bytes(16))
                . '.' . $imageExtension;

            $destination = $uploadDir . $imageName;

            $imagePath = 'uploads/rooms/' . $imageName;

            if (!move_uploaded_file($tmpName, $destination)) {

                $errors[] = "Image upload failed. Please try again.";

            } else {

                try {

                    $stmt = $conn->prepare("
                        INSERT INTO rooms
                        (
                            name,
                            price,
                            image,
                            rating,
                            location,
                            features,
                            status
                        )
                        VALUES (?, ?, ?, ?, ?, ?, 'available')
                    ");

                    if (!$stmt) {
                        throw new Exception("Unable to prepare room information.");
                    }

                    $roomPrice = (float)$price;

                    $stmt->bind_param(
                        "sdssss",
                        $name,
                        $roomPrice,
                        $imagePath,
                        $rating,
                        $location,
                        $features
                    );

                    if (!$stmt->execute()) {
                        throw new Exception("Unable to save room information.");
                    }

                    $stmt->close();

                    // Rotate CSRF token after successful submission.
                    $_SESSION['add_room_csrf'] = bin2hex(random_bytes(32));

                    $_SESSION['room_success'] = "New room has been added successfully.";

                    header("Location: list.php");
                    exit();

                } catch (Throwable $e) {

                    // Remove uploaded file if database insert fails.
                    if (file_exists($destination)) {
                        unlink($destination);
                    }

                    error_log("HotelLux Add Room Error: " . $e->getMessage());

                    $errors[] = "Something went wrong while saving the room. Please try again.";
                }
            }
        }
    }
}

?>

<?php include(__DIR__ . "/../../includes/header.php"); ?>

<style>

/* =========================================
   ADD ROOM PAGE
========================================= */

.add-room-page {
    max-width: 1100px;
    margin: 0 auto;
    color: #252a3a;
}

.add-room-header {
    margin-bottom: 25px;
}

.add-room-header h1 {
    font-size: 24px;
    font-weight: 800;
    color: #20243a;
    letter-spacing: -.6px;
}

.add-room-header p {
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

/* =========================================
   FORM LAYOUT
========================================= */

.add-room-layout {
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

textarea.form-control {
    min-height: 95px;
    resize: vertical;
    line-height: 1.6;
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
    padding: 23px 15px;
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

.upload-preview {
    display: none;
    margin-top: 14px;
    border: 1px solid #eaebf1;
    border-radius: 10px;
    padding: 9px;
    background: #fff;
}

.upload-preview img {
    width: 100%;
    max-height: 210px;
    object-fit: cover;
    border-radius: 7px;
}

.upload-file-info {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-top: 9px;
    color: #777e90;
    font-size: 10px;
}

.remove-image {
    border: none;
    background: #fff0f0;
    color: #d34e58;
    padding: 7px 9px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
}

/* =========================================
   ERROR MESSAGES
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

/* =========================================
   SIDE INFORMATION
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

.preview-placeholder {
    height: 150px;
    border-radius: 9px;
    background: #f5f4fb;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    color: #aaa6c8;
    gap: 9px;
}

.preview-placeholder i {
    font-size: 30px;
}

.preview-placeholder span {
    font-size: 10px;
}

.preview-card-image {
    display: none;
    width: 100%;
    height: 150px;
    object-fit: cover;
    border-radius: 9px;
}

.info-list {
    margin-top: 19px;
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

@media (max-width: 900px) {

    .add-room-layout {
        grid-template-columns: 1fr;
    }

    .preview-card {
        order: -1;
    }

    .preview-placeholder,
    .preview-card-image {
        height: 190px;
    }

}

@media (max-width: 600px) {

    .add-room-header h1 {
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


<div class="add-room-page">

    <!-- PAGE HEADER -->

    <div class="add-room-header">

        <div class="breadcrumb">
            <a href="list.php">Room Management</a>
            <i class="fa-solid fa-chevron-right"></i>
            <span>Add New Room</span>
        </div>

        <h1>Add New Room</h1>

        <p>Add room details, pricing and images to your hotel inventory.</p>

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


    <div class="add-room-layout">

        <!-- MAIN FORM -->

        <div class="form-card">

            <div class="form-card-header">

                <h2>Room Information</h2>

                <p>Enter the details below to register a new room.</p>

            </div>


            <div class="form-card-body">

                <form
                    method="POST"
                    enctype="multipart/form-data"
                    id="addRoomForm"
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
                                        placeholder="e.g. Deluxe Double Room"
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
                                        placeholder="e.g. 3500"
                                        value="<?= htmlspecialchars($price, ENT_QUOTES, 'UTF-8') ?>"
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
                                <p>Upload a high-quality room photograph</p>
                            </div>

                        </div>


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
                            required
                        >

                        <div class="upload-preview" id="uploadPreview">

                            <img src="" id="previewImage" alt="Room image preview">

                            <div class="upload-file-info">

                                <span id="fileName">Selected image</span>

                                <button
                                    type="button"
                                    class="remove-image"
                                    id="removeImage"
                                >
                                    <i class="fa-solid fa-trash"></i>
                                    Remove
                                </button>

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
                                        placeholder="e.g. 4.5"
                                        value="<?= htmlspecialchars($rating, ENT_QUOTES, 'UTF-8') ?>"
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
                                        placeholder="e.g. First Floor"
                                        value="<?= htmlspecialchars($location, ENT_QUOTES, 'UTF-8') ?>"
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
                                        placeholder="e.g. WiFi, AC, King Bed, Smart TV"
                                        value="<?= htmlspecialchars($features, ENT_QUOTES, 'UTF-8') ?>"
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

                        <button type="submit" class="submit-btn" id="submitBtn">
                            <i class="fa-solid fa-plus"></i>
                            Add Room
                        </button>

                    </div>

                </form>

            </div>

        </div>


        <!-- SIDE PANEL -->

        <div class="preview-card">

            <h3>Room Image Preview</h3>

            <div class="preview-placeholder" id="sidePlaceholder">

                <i class="fa-solid fa-image"></i>

                <span>Your room image will appear here</span>

            </div>

            <img
                src=""
                alt="Room preview"
                class="preview-card-image"
                id="sidePreviewImage"
            >


            <div class="info-list">

                <div class="info-item">

                    <i class="fa-solid fa-shield-halved"></i>

                    <div>
                        <strong>Secure Upload</strong>
                        <span>Only supported image formats are accepted.</span>
                    </div>

                </div>


                <div class="info-item">

                    <i class="fa-solid fa-indian-rupee-sign"></i>

                    <div>
                        <strong>Room Pricing</strong>
                        <span>Set the price charged per night.</span>
                    </div>

                </div>


                <div class="info-item">

                    <i class="fa-solid fa-circle-check"></i>

                    <div>
                        <strong>Initial Status</strong>
                        <span>New rooms are registered as available.</span>
                    </div>

                </div>

            </div>

        </div>

    </div>

</div>


<script>

/* =========================================
   IMAGE UPLOAD & PREVIEW
========================================= */

const imageInput = document.getElementById('imageInput');
const uploadZone = document.getElementById('uploadZone');

const uploadPreview = document.getElementById('uploadPreview');
const previewImage = document.getElementById('previewImage');

const fileName = document.getElementById('fileName');
const removeImage = document.getElementById('removeImage');

const sidePreviewImage = document.getElementById('sidePreviewImage');
const sidePlaceholder = document.getElementById('sidePlaceholder');

let currentObjectURL = null;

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

    fileName.textContent = file.name;

    uploadPreview.style.display = 'block';
    sidePreviewImage.style.display = 'block';
    sidePlaceholder.style.display = 'none';
}

imageInput.addEventListener('change', function () {

    const file = this.files[0];

    if (file) {
        showImagePreview(file);
    }

});


/* REMOVE IMAGE */

removeImage.addEventListener('click', function () {

    imageInput.value = '';

    uploadPreview.style.display = 'none';
    sidePreviewImage.style.display = 'none';
    sidePlaceholder.style.display = 'flex';

    previewImage.src = '';
    sidePreviewImage.src = '';

    if (currentObjectURL) {
        URL.revokeObjectURL(currentObjectURL);
        currentObjectURL = null;
    }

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

document.getElementById('addRoomForm').addEventListener('submit', function () {

    const submitBtn = document.getElementById('submitBtn');

    if (!this.checkValidity()) {
        return;
    }

    submitBtn.disabled = true;
    submitBtn.innerHTML =
        '<i class="fa-solid fa-spinner fa-spin"></i> Saving Room...';

});

</script>

<?php include(__DIR__ . "/../../includes/footer.php"); ?>
