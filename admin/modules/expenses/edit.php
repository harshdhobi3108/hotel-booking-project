<?php
/* =========================================================
   HOTEL LUX - EDIT EXPENSE
========================================================= */

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

hotelLuxRequirePermission('expenses_manage');

date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================================
   DATABASE CONNECTION CHECK
========================================================= */

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Database connection is unavailable.');
}

/* =========================================================
   HELPERS
========================================================= */

function expenseEditEscape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function expenseEditRedirect($message)
{
    $_SESSION['expense_flash_success'] = $message;
    header('Location: index.php');
    exit;
}

/* =========================================================
   CSRF TOKEN
========================================================= */

if (empty($_SESSION['expense_csrf_token'])) {
    $_SESSION['expense_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['expense_csrf_token'];

/* =========================================================
   EXPENSE CATEGORIES
========================================================= */

$categories = [
    'Maintenance & Repairs',
    'Housekeeping & Cleaning',
    'Electricity & Utilities',
    'Food & Beverage',
    'Staff Salaries & Wages',
    'Staff Uniforms',
    'Internet & Telephone',
    'Office Supplies',
    'Furniture & Equipment',
    'Marketing & Advertising',
    'Transportation',
    'Taxes & Government Fees',
    'Security & Safety',
    'Laundry & Linen',
    'Software & Subscriptions',
    'Guest Amenities',
    'Insurance',
    'Other Expenses',

    // Legacy categories used by earlier expense records
    'Maintenance',
    'Housekeeping',
    'Utilities',
    'Staff Salary',
    'Marketing',
    'Taxes & Fees',
    'Other'
];

$paymentMethods = [
    'cash'          => 'Cash',
    'upi'           => 'UPI',
    'bank_transfer' => 'Bank Transfer',
    'card'          => 'Card',
    'cheque'        => 'Cheque',
    'other'         => 'Other'
];

$statuses = [
    'paid'    => 'Paid',
    'pending' => 'Pending'
];

/* =========================================================
   GET EXPENSE ID
========================================================= */

$expenseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

    if ($postedId) {
        $expenseId = $postedId;
    }
}

if (!$expenseId || $expenseId <= 0) {
    header('Location: index.php');
    exit;
}

/* =========================================================
   FETCH EXISTING EXPENSE
========================================================= */

$stmt = $conn->prepare("
    SELECT
        id,
        expense_date,
        category,
        title,
        description,
        amount,
        payment_method,
        reference_no,
        status
    FROM expenses
    WHERE id = ?
    LIMIT 1
");

if (!$stmt) {
    die('Unable to prepare expense query.');
}

$stmt->bind_param('i', $expenseId);
$stmt->execute();

$result = $stmt->get_result();
$expense = $result->fetch_assoc();

$stmt->close();

if (!$expense) {
    header('Location: index.php');
    exit;
}

/*
 * Preserve older category values when editing existing records.
 */
if (
    !in_array($expense['category'], $categories, true) &&
    !empty($expense['category'])
) {
    $categories[] = $expense['category'];
}

/* =========================================================
   FORM DEFAULT VALUES
========================================================= */

$form = [
    'expense_date'   => $expense['expense_date'],
    'category'       => $expense['category'],
    'title'          => $expense['title'],
    'description'    => $expense['description'] ?? '',
    'amount'         => $expense['amount'],
    'payment_method' => $expense['payment_method'],
    'reference_no'   => $expense['reference_no'] ?? '',
    'status'         => $expense['status']
];

$errors = [];

/* =========================================================
   PROCESS FORM SUBMISSION
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* CSRF validation */
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        $errors[] = 'Your session has expired. Please refresh the page and try again.';
    }

    /* Collect form values safely */
    $postFields = [
        'expense_date',
        'category',
        'title',
        'description',
        'amount',
        'payment_method',
        'reference_no',
        'status'
    ];

    foreach ($postFields as $field) {
        if (isset($_POST[$field]) && !is_array($_POST[$field])) {
            $form[$field] = trim((string)$_POST[$field]);
        }
    }

    /* Date validation */
    $dateObject = DateTime::createFromFormat(
        '!Y-m-d',
        $form['expense_date']
    );

    if (
        !$dateObject ||
        $dateObject->format('Y-m-d') !== $form['expense_date']
    ) {
        $errors[] = 'Please select a valid expense date.';
    }

    /* Category validation */
    if (!in_array($form['category'], $categories, true)) {
        $errors[] = 'Please select a valid expense category.';
    }

    /* Title validation */
    if ($form['title'] === '') {
        $errors[] = 'Expense title is required.';
    } elseif (strlen($form['title']) > 200) {
        $errors[] = 'Expense title cannot exceed 200 characters.';
    }

    /* Description validation */
    if (strlen($form['description']) > 5000) {
        $errors[] = 'Description cannot exceed 5000 characters.';
    }

    /* Amount validation */
    if (
        $form['amount'] === '' ||
        !is_numeric($form['amount']) ||
        (float)$form['amount'] <= 0 ||
        (float)$form['amount'] > 99999999.99
    ) {
        $errors[] = 'Please enter a valid expense amount.';
    }

    /* Payment method validation */
    if (!array_key_exists($form['payment_method'], $paymentMethods)) {
        $errors[] = 'Please select a valid payment method.';
    }

    /* Reference number validation */
    if (strlen($form['reference_no']) > 100) {
        $errors[] = 'Reference number cannot exceed 100 characters.';
    }

    /* Status validation */
    if (!array_key_exists($form['status'], $statuses)) {
        $errors[] = 'Please select a valid payment status.';
    }

    /* =====================================================
       UPDATE EXPENSE
    ===================================================== */

    if (empty($errors)) {

        $amount = (float)$form['amount'];

        $updateStmt = $conn->prepare("
            UPDATE expenses
            SET
                expense_date = ?,
                category = ?,
                title = ?,
                description = ?,
                amount = ?,
                payment_method = ?,
                reference_no = ?,
                status = ?
            WHERE id = ?
            LIMIT 1
        ");

        if (!$updateStmt) {
            $errors[] = 'Unable to prepare expense update.';
        } else {

            $updateStmt->bind_param(
                'ssssdsssi',
                $form['expense_date'],
                $form['category'],
                $form['title'],
                $form['description'],
                $amount,
                $form['payment_method'],
                $form['reference_no'],
                $form['status'],
                $expenseId
            );

            if ($updateStmt->execute()) {
                $updateStmt->close();

                expenseEditRedirect(
                    'Expense has been updated successfully.'
                );
            } else {
                $errors[] = 'Something went wrong while updating the expense.';
                $updateStmt->close();
            }
        }
    }
}

/* =========================================================
   PAGE LAYOUT
========================================================= */

$pageTitle = 'Edit Expense';

require_once __DIR__ . '/../../includes/header.php';
?>

<!-- FLATPICKR -->
<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css"
>

<style>
/* =========================================================
   HOTEL LUX - EDIT EXPENSE
========================================================= */

.expense-edit-page {
    max-width: 1180px;
    margin: 0 auto;
    padding: 24px 0 40px;
    color: #25243a;
}

.expense-edit-page *,
.expense-edit-page *::before,
.expense-edit-page *::after {
    box-sizing: border-box;
}

.expense-page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    margin-bottom: 25px;
    flex-wrap: wrap;
}

.expense-heading-left {
    display: flex;
    align-items: center;
    gap: 14px;
}

.expense-back-link {
    width: 43px;
    height: 43px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: #f0edff;
    color: #6957c8;
    text-decoration: none;
    font-size: 19px;
    transition: .2s;
    flex-shrink: 0;
}

.expense-back-link:hover {
    background: #6957c8;
    color: #fff;
}

.expense-page-heading h2 {
    margin: 0 0 5px;
    font-size: 25px;
    font-weight: 750;
    color: #242239;
}

.expense-page-heading p {
    margin: 0;
    color: #88879a;
    font-size: 13px;
}

.expense-id-label {
    padding: 9px 14px;
    background: #f4f2ff;
    border: 1px solid #e8e3ff;
    border-radius: 9px;
    color: #6957c8;
    font-size: 12px;
    font-weight: 700;
}

.expense-edit-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 290px;
    gap: 22px;
    align-items: start;
}

.expense-form-card,
.expense-info-card {
    background: #fff;
    border: 1px solid #eeedf3;
    border-radius: 16px;
    box-shadow: 0 5px 22px rgba(35, 30, 70, .045);
}

.expense-form-card {
    padding: 26px;
    min-width: 0;
    overflow: visible;
}

.expense-card-title {
    margin-bottom: 23px;
    padding-bottom: 17px;
    border-bottom: 1px solid #f0eff4;
}

.expense-card-title h3 {
    margin: 0 0 5px;
    color: #29273d;
    font-size: 17px;
    font-weight: 750;
}

.expense-card-title p {
    margin: 0;
    color: #9694a5;
    font-size: 12px;
}

.expense-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px;
    align-items: start;
}

.expense-field {
    min-width: 0;
    position: relative;
}

.expense-field.full-width {
    grid-column: 1 / -1;
}

.expense-field label {
    display: block;
    margin-bottom: 8px;
    color: #454358;
    font-size: 12px;
    font-weight: 700;
}

.expense-field label span {
    color: #e15c69;
}

.expense-field input,
.expense-field select,
.expense-field textarea {
    width: 100%;
    min-height: 45px;
    padding: 11px 13px;
    border: 1px solid #e7e6ed;
    border-radius: 9px;
    background: #fff;
    color: #343247;
    font-family: inherit;
    font-size: 13px;
    outline: none;
    transition: border-color .2s, box-shadow .2s;
}

.expense-field textarea {
    min-height: 115px;
    resize: vertical;
    line-height: 1.6;
}

.expense-field input:focus,
.expense-field textarea:focus {
    border-color: #8878dc;
    box-shadow: 0 0 0 3px rgba(105, 87, 200, .10);
}

.expense-field input::placeholder,
.expense-field textarea::placeholder {
    color: #b1afbd;
}

.expense-field small {
    display: block;
    margin-top: 6px;
    color: #a09eac;
    font-size: 11px;
}

/* =========================================================
   CUSTOM SELECT DROPDOWN
========================================================= */

.expense-custom-select {
    position: relative;
    width: 100%;
    min-width: 0;
}

.expense-custom-select select.expense-native-select {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    padding: 0 !important;
    margin: -1px !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    white-space: nowrap !important;
    border: 0 !important;
    opacity: 0 !important;
    pointer-events: none !important;
}

.expense-select-trigger {
    width: 100%;
    min-height: 46px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 0 14px;
    border: 1px solid #e7e6ed;
    border-radius: 9px;
    background: #fff;
    color: #343247;
    font-family: inherit;
    font-size: 13px;
    text-align: left;
    cursor: pointer;
    transition: border-color .2s, box-shadow .2s, background .2s;
}

.expense-select-trigger:hover {
    border-color: #c9c2ec;
}

.expense-select-trigger:focus-visible,
.expense-custom-select.is-open .expense-select-trigger {
    outline: none;
    border-color: #8878dc;
    box-shadow: 0 0 0 3px rgba(105, 87, 200, .10);
}

.expense-select-trigger .expense-select-value {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.expense-select-trigger .expense-select-value.is-placeholder {
    color: #a4a2b0;
}

.expense-select-chevron {
    flex-shrink: 0;
    color: #858197;
    font-size: 12px;
    transition: transform .2s;
}

.expense-custom-select.is-open .expense-select-chevron {
    transform: rotate(180deg);
}

.expense-select-menu {
    position: absolute;
    top: calc(100% + 7px);
    left: 0;
    width: 100%;
    min-width: 100%;
    max-height: 270px;
    display: none;
    flex-direction: column;
    background: #fff;
    border: 1px solid #e7e3f4;
    border-radius: 11px;
    box-shadow: 0 12px 32px rgba(35, 30, 70, .16);
    z-index: 1000;
    overflow: hidden;
}

.expense-custom-select.is-open .expense-select-menu {
    display: flex;
}

.expense-custom-select.dropdown-up .expense-select-menu {
    top: auto;
    bottom: calc(100% + 7px);
}

.expense-select-search-wrap {
    position: relative;
    padding: 10px;
    border-bottom: 1px solid #f0eef6;
    background: #fff;
    flex-shrink: 0;
}

.expense-select-search-icon {
    position: absolute;
    top: 50%;
    left: 22px;
    transform: translateY(-50%);
    color: #9994b0;
    font-size: 12px;
    pointer-events: none;
}

.expense-select-search {
    width: 100%;
    min-height: 38px !important;
    padding: 8px 10px 8px 31px !important;
    border: 1px solid #e9e6f1 !important;
    border-radius: 7px !important;
    background: #faf9fd !important;
    color: #343247 !important;
    font-family: inherit;
    font-size: 12px !important;
    outline: none;
}

.expense-select-search:focus {
    border-color: #8878dc !important;
    box-shadow: 0 0 0 2px rgba(105, 87, 200, .08) !important;
}

.expense-select-options {
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 5px;
    scrollbar-width: thin;
    scrollbar-color: #d7d2eb transparent;
}

.expense-select-option {
    width: 100%;
    min-height: 39px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 9px 11px;
    border: 0;
    border-radius: 7px;
    background: transparent;
    color: #4c495e;
    font-family: inherit;
    font-size: 12px;
    text-align: left;
    cursor: pointer;
    transition: background .15s, color .15s;
}

.expense-select-option:hover,
.expense-select-option.is-highlighted {
    background: #f4f1ff;
    color: #5e4bb9;
}

.expense-select-option.is-selected {
    background: #efecff;
    color: #5d4ab8;
    font-weight: 700;
}

.expense-select-option[hidden] {
    display: none !important;
}

.expense-select-option i {
    flex-shrink: 0;
    font-size: 11px;
}

.expense-select-empty {
    padding: 15px 10px;
    color: #9995a7;
    font-size: 12px;
    text-align: center;
}

.expense-select-overlay {
    display: none;
}

/* Keep dropdown above adjacent fields */
.expense-field.dropdown-active {
    z-index: 1002;
}

.expense-form-grid {
    overflow: visible;
}

/* =========================================================
   DATE PICKER
========================================================= */

.expense-date-wrap {
    position: relative;
}

.expense-date-wrap input {
    padding-right: 42px;
    cursor: pointer;
    background: #fff;
}

.expense-date-wrap::after {
    content: "\f073";
    font-family: "Font Awesome 6 Free";
    font-weight: 400;
    position: absolute;
    top: 50%;
    right: 14px;
    transform: translateY(-50%);
    color: #7566cc;
    pointer-events: none;
    font-size: 13px;
}

/* Flatpickr */

.flatpickr-calendar {
    z-index: 999999 !important;
    border: 1px solid #e8e5f5 !important;
    border-radius: 12px !important;
    box-shadow: 0 12px 35px rgba(31, 41, 65, .16) !important;
    font-family: inherit !important;
    overflow: hidden;
}

.flatpickr-calendar.open {
    z-index: 999999 !important;
}

.flatpickr-months {
    padding-top: 5px;
}

.flatpickr-current-month {
    font-size: 14px !important;
    font-weight: 750 !important;
}

.flatpickr-weekdays {
    background: #f8f7ff;
}

span.flatpickr-weekday {
    background: #f8f7ff !important;
    color: #7c719f !important;
    font-size: 11px !important;
    font-weight: 700 !important;
}

.flatpickr-day {
    border-radius: 7px !important;
    font-size: 11px !important;
}

.flatpickr-day.selected,
.flatpickr-day.startRange,
.flatpickr-day.endRange {
    background: #6957c8 !important;
    border-color: #6957c8 !important;
}

.flatpickr-day.today {
    border-color: #9385df !important;
}

.flatpickr-day:hover {
    background: #f0edff !important;
    border-color: #f0edff !important;
}

.flatpickr-months .flatpickr-prev-month:hover svg,
.flatpickr-months .flatpickr-next-month:hover svg {
    fill: #6957c8 !important;
}

/* =========================================================
   ERRORS
========================================================= */

.expense-errors {
    margin-bottom: 20px;
    padding: 14px 17px;
    border: 1px solid #f5d5d8;
    border-radius: 10px;
    background: #fff5f5;
    color: #b63c4b;
    font-size: 13px;
}

.expense-errors ul {
    margin: 7px 0 0;
    padding-left: 19px;
}

/* =========================================================
   FORM ACTIONS
========================================================= */

.expense-form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 11px;
    margin-top: 25px;
    padding-top: 20px;
    border-top: 1px solid #f0eff4;
    flex-wrap: wrap;
}

.expense-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 43px;
    padding: 0 19px;
    border: 0;
    border-radius: 9px;
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
    transition: .2s;
}

.expense-btn-cancel {
    background: #f2f1f6;
    color: #666477;
}

.expense-btn-cancel:hover {
    background: #e8e7ee;
    color: #343247;
}

.expense-btn-save {
    background: #6957c8;
    color: #fff;
    box-shadow: 0 4px 12px rgba(105, 87, 200, .19);
}

.expense-btn-save:hover {
    background: #5947b6;
    transform: translateY(-1px);
}

.expense-btn-save:disabled {
    opacity: .65;
    cursor: not-allowed;
    transform: none;
}

/* =========================================================
   INFORMATION PANEL
========================================================= */

.expense-info-card {
    padding: 22px;
}

.expense-info-icon {
    width: 43px;
    height: 43px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 15px;
    border-radius: 12px;
    background: #f0edff;
    color: #6957c8;
    font-size: 19px;
}

.expense-info-card h3 {
    margin: 0 0 8px;
    font-size: 15px;
    color: #29273d;
}

.expense-info-card > p {
    margin: 0 0 20px;
    color: #8d8b9c;
    font-size: 12px;
    line-height: 1.7;
}

.expense-info-item {
    display: flex;
    gap: 10px;
    margin-bottom: 17px;
    align-items: flex-start;
}

.expense-info-item:last-child {
    margin-bottom: 0;
}

.expense-info-item .check {
    color: #269b70;
    font-weight: 800;
    font-size: 14px;
}

.expense-info-item strong {
    display: block;
    margin-bottom: 3px;
    color: #4b495e;
    font-size: 12px;
}

.expense-info-item span {
    display: block;
    color: #9997a7;
    font-size: 11px;
    line-height: 1.5;
}

.expense-record-summary {
    margin-top: 17px;
    padding: 15px;
    border-radius: 11px;
    background: #f8f7fc;
}

.expense-record-summary small {
    display: block;
    margin-bottom: 5px;
    color: #9997a7;
    font-size: 10px;
}

.expense-record-summary strong {
    color: #6957c8;
    font-size: 20px;
    font-weight: 800;
}

/* =========================================================
   RESPONSIVE
========================================================= */

@media (max-width: 900px) {
    .expense-edit-layout {
        grid-template-columns: 1fr;
    }

    .expense-info-card {
        order: 2;
    }
}

@media (max-width: 600px) {
    .expense-edit-page {
        padding: 15px 12px 30px;
    }

    .expense-form-card {
        padding: 18px 15px;
    }

    .expense-page-heading h2 {
        font-size: 21px;
    }

    .expense-page-heading p {
        font-size: 11px;
    }

    .expense-form-grid {
        grid-template-columns: 1fr;
        gap: 16px;
    }

    .expense-field.full-width {
        grid-column: auto;
    }

    .expense-field input,
    .expense-field textarea {
        font-size: 13px;
    }

    .expense-select-trigger {
        min-height: 47px;
        font-size: 13px;
    }

    .expense-select-menu {
        max-height: min(260px, 48vh);
    }

    .expense-select-option {
        min-height: 43px;
        font-size: 13px;
    }

    .expense-form-actions {
        flex-direction: column-reverse;
    }

    .expense-btn {
        width: 100%;
        min-height: 46px;
    }

    .expense-info-card {
        padding: 18px;
    }

    .flatpickr-calendar {
        width: 290px !important;
        max-width: calc(100vw - 24px) !important;
    }
}

@media (max-width: 360px) {
    .expense-edit-page {
        padding-left: 9px;
        padding-right: 9px;
    }

    .expense-form-card {
        padding: 15px 12px;
    }

    .expense-page-heading h2 {
        font-size: 19px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .expense-edit-page *,
    .expense-edit-page *::before,
    .expense-edit-page *::after {
        transition: none !important;
    }
}
</style>

<div class="expense-edit-page">

    <div class="expense-page-heading">

        <div class="expense-heading-left">

            <a href="index.php" class="expense-back-link" title="Back to expenses">
                &#8592;
            </a>

            <div>
                <h2>Edit Expense</h2>
                <p>Update and manage your hotel expense record.</p>
            </div>

        </div>

        <div class="expense-id-label">
            EXPENSE #<?= (int)$expenseId ?>
        </div>

    </div>

    <div class="expense-edit-layout">

        <div class="expense-form-card">

            <div class="expense-card-title">
                <h3>Expense Information</h3>
                <p>Update the details below and save your changes.</p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="expense-errors" role="alert">
                    <strong>Please correct the following:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= expenseEditEscape($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form
                method="POST"
                action="edit.php?id=<?= (int)$expenseId ?>"
                id="expenseEditForm"
                autocomplete="off"
            >

                <input type="hidden" name="id" value="<?= (int)$expenseId ?>">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= expenseEditEscape($csrfToken) ?>"
                >

                <div class="expense-form-grid">

                    <!-- EXPENSE DATE -->
                    <div class="expense-field">
                        <label for="expense-date">
                            Expense Date <span>*</span>
                        </label>

                        <div class="expense-date-wrap">
                            <input
                                type="text"
                                id="expense-date"
                                name="expense_date"
                                value="<?= expenseEditEscape($form['expense_date']) ?>"
                                placeholder="Select expense date"
                                readonly
                                inputmode="none"
                                required
                            >
                        </div>
                    </div>

                    <!-- CATEGORY -->
                    <div class="expense-field">
                        <label for="expense-category">
                            Expense Category <span>*</span>
                        </label>

                        <div class="expense-custom-select" data-select-id="expense-category">

                            <select
                                class="expense-native-select"
                                id="expense-category"
                                name="category"
                                required
                                tabindex="-1"
                                aria-hidden="true"
                            >
                                <option value="">Select Category</option>

                                <?php foreach ($categories as $category): ?>
                                    <option
                                        value="<?= expenseEditEscape($category) ?>"
                                        <?= $form['category'] === $category ? 'selected' : '' ?>
                                    >
                                        <?= expenseEditEscape($category) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>

                            <button
                                type="button"
                                class="expense-select-trigger"
                                aria-haspopup="listbox"
                                aria-expanded="false"
                            >
                                <span class="expense-select-value"></span>
                                <i class="fa-solid fa-chevron-down expense-select-chevron"></i>
                            </button>

                            <div class="expense-select-menu">
                                <div class="expense-select-search-wrap">
                                    <i class="fa-solid fa-magnifying-glass expense-select-search-icon"></i>
                                    <input
                                        type="search"
                                        class="expense-select-search"
                                        placeholder="Search category..."
                                        autocomplete="off"
                                        aria-label="Search categories"
                                    >
                                </div>

                                <div class="expense-select-options" role="listbox"></div>

                            </div>

                        </div>
                    </div>

                    <!-- TITLE -->
                    <div class="expense-field full-width">
                        <label for="expense-title">
                            Expense Title <span>*</span>
                        </label>

                        <input
                            type="text"
                            id="expense-title"
                            name="title"
                            maxlength="200"
                            placeholder="e.g. Monthly Electricity Bill"
                            value="<?= expenseEditEscape($form['title']) ?>"
                            required
                        >
                    </div>

                    <!-- AMOUNT -->
                    <div class="expense-field">
                        <label for="expense-amount">
                            Amount (INR) <span>*</span>
                        </label>

                        <input
                            type="number"
                            id="expense-amount"
                            name="amount"
                            min="0.01"
                            max="99999999.99"
                            step="0.01"
                            placeholder="Enter amount"
                            value="<?= expenseEditEscape($form['amount']) ?>"
                            required
                        >

                        <small>Enter the amount in Indian Rupees (₹).</small>
                    </div>

                    <!-- PAYMENT METHOD -->
                    <div class="expense-field">
                        <label for="expense-payment-method">
                            Payment Method <span>*</span>
                        </label>

                        <div class="expense-custom-select" data-select-id="expense-payment-method">

                            <select
                                class="expense-native-select"
                                id="expense-payment-method"
                                name="payment_method"
                                required
                                tabindex="-1"
                                aria-hidden="true"
                            >
                                <option value="">Select Payment Method</option>

                                <?php foreach ($paymentMethods as $key => $label): ?>
                                    <option
                                        value="<?= expenseEditEscape($key) ?>"
                                        <?= $form['payment_method'] === $key ? 'selected' : '' ?>
                                    >
                                        <?= expenseEditEscape($label) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>

                            <button
                                type="button"
                                class="expense-select-trigger"
                                aria-haspopup="listbox"
                                aria-expanded="false"
                            >
                                <span class="expense-select-value"></span>
                                <i class="fa-solid fa-chevron-down expense-select-chevron"></i>
                            </button>

                            <div class="expense-select-menu">
                                <div class="expense-select-search-wrap">
                                    <i class="fa-solid fa-magnifying-glass expense-select-search-icon"></i>
                                    <input
                                        type="search"
                                        class="expense-select-search"
                                        placeholder="Search payment method..."
                                        autocomplete="off"
                                        aria-label="Search payment methods"
                                    >
                                </div>

                                <div class="expense-select-options" role="listbox"></div>
                            </div>

                        </div>
                    </div>

                    <!-- REFERENCE -->
                    <div class="expense-field">
                        <label for="expense-reference">
                            Reference Number
                        </label>

                        <input
                            type="text"
                            id="expense-reference"
                            name="reference_no"
                            maxlength="100"
                            placeholder="e.g. ELEC-DEC-2026"
                            value="<?= expenseEditEscape($form['reference_no']) ?>"
                        >
                    </div>

                    <!-- STATUS -->
                    <div class="expense-field">
                        <label for="expense-status">
                            Payment Status <span>*</span>
                        </label>

                        <div class="expense-custom-select" data-select-id="expense-status">

                            <select
                                class="expense-native-select"
                                id="expense-status"
                                name="status"
                                required
                                tabindex="-1"
                                aria-hidden="true"
                            >
                                <?php foreach ($statuses as $key => $label): ?>
                                    <option
                                        value="<?= expenseEditEscape($key) ?>"
                                        <?= $form['status'] === $key ? 'selected' : '' ?>
                                    >
                                        <?= expenseEditEscape($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <button
                                type="button"
                                class="expense-select-trigger"
                                aria-haspopup="listbox"
                                aria-expanded="false"
                            >
                                <span class="expense-select-value"></span>
                                <i class="fa-solid fa-chevron-down expense-select-chevron"></i>
                            </button>

                            <div class="expense-select-menu">
                                <div class="expense-select-search-wrap">
                                    <i class="fa-solid fa-magnifying-glass expense-select-search-icon"></i>
                                    <input
                                        type="search"
                                        class="expense-select-search"
                                        placeholder="Search status..."
                                        autocomplete="off"
                                        aria-label="Search payment status"
                                    >
                                </div>

                                <div class="expense-select-options" role="listbox"></div>
                            </div>

                        </div>
                    </div>

                    <!-- DESCRIPTION -->
                    <div class="expense-field full-width">
                        <label for="expense-description">
                            Expense Description
                        </label>

                        <textarea
                            id="expense-description"
                            name="description"
                            maxlength="5000"
                            placeholder="Write additional details about this expense..."
                        ><?= expenseEditEscape($form['description']) ?></textarea>

                        <small>
                            Provide details to maintain accurate hotel expense records.
                        </small>
                    </div>

                </div>

                <div class="expense-form-actions">

                    <a href="index.php" class="expense-btn expense-btn-cancel">
                        Cancel
                    </a>

                    <button
                        type="submit"
                        class="expense-btn expense-btn-save"
                        id="expenseSaveButton"
                    >
                        Save Changes &nbsp; &#8594;
                    </button>

                </div>

            </form>

        </div>

        <!-- INFORMATION PANEL -->
        <aside class="expense-info-card">

            <div class="expense-info-icon">&#9998;</div>

            <h3>Expense Management</h3>

            <p>
                Keep HotelLux financial records accurate by maintaining
                updated expense information.
            </p>

            <div class="expense-info-item">
                <span class="check">&#10003;</span>
                <div>
                    <strong>Accurate Records</strong>
                    <span>Update the correct expense date, category and amount.</span>
                </div>
            </div>

            <div class="expense-info-item">
                <span class="check">&#10003;</span>
                <div>
                    <strong>Payment Tracking</strong>
                    <span>Change payment status when an expense is settled.</span>
                </div>
            </div>

            <div class="expense-info-item">
                <span class="check">&#10003;</span>
                <div>
                    <strong>Secure Updates</strong>
                    <span>Only authorised staff can modify expense records.</span>
                </div>
            </div>

            <div class="expense-record-summary">
                <small>Current Expense Amount</small>
                <strong>
                    ₹<?= number_format((float)$expense['amount'], 2) ?>
                </strong>
            </div>

        </aside>

    </div>

</div>

<!-- FLATPICKR SCRIPT -->
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* =====================================================
       CUSTOM DROPDOWN INITIALIZATION
    ===================================================== */

    const customSelects = Array.from(
        document.querySelectorAll('.expense-custom-select')
    );

    function closeAllDropdowns(except = null) {

        customSelects.forEach(function (wrapper) {

            if (wrapper === except) {
                return;
            }

            wrapper.classList.remove('is-open', 'dropdown-up');

            const trigger = wrapper.querySelector('.expense-select-trigger');
            const search = wrapper.querySelector('.expense-select-search');
            const field = wrapper.closest('.expense-field');

            if (trigger) {
                trigger.setAttribute('aria-expanded', 'false');
            }

            if (field) {
                field.classList.remove('dropdown-active');
            }

            if (search) {
                search.value = '';
                filterDropdownOptions(wrapper, '');
            }

        });
    }

    function filterDropdownOptions(wrapper, searchTerm) {

        const options = wrapper.querySelectorAll('.expense-select-option');
        const emptyMessage = wrapper.querySelector('.expense-select-empty');

        const normalizedSearch = searchTerm.toLowerCase().trim();
        let visibleCount = 0;

        options.forEach(function (option) {

            const text = option.textContent.toLowerCase();
            const matches = text.includes(normalizedSearch);

            option.hidden = !matches;

            if (matches) {
                visibleCount++;
            }

        });

        if (emptyMessage) {
            emptyMessage.hidden = visibleCount > 0;
        }
    }

    function refreshDropdown(wrapper) {

        const select = wrapper.querySelector('.expense-native-select');
        const trigger = wrapper.querySelector('.expense-select-trigger');
        const valueDisplay = wrapper.querySelector('.expense-select-value');
        const optionsContainer = wrapper.querySelector('.expense-select-options');
        const searchInput = wrapper.querySelector('.expense-select-search');

        if (!select || !trigger || !valueDisplay || !optionsContainer) {
            return;
        }

        optionsContainer.innerHTML = '';

        Array.from(select.options).forEach(function (option) {

            if (option.value === '') {
                return;
            }

            const button = document.createElement('button');

            button.type = 'button';
            button.className = 'expense-select-option';
            button.setAttribute('role', 'option');
            button.dataset.value = option.value;
            button.textContent = option.textContent.trim();

            if (option.selected) {
                button.classList.add('is-selected');
                button.setAttribute('aria-selected', 'true');
            } else {
                button.setAttribute('aria-selected', 'false');
            }

            button.addEventListener('click', function () {
                selectDropdownOption(wrapper, option.value);
            });

            optionsContainer.appendChild(button);

        });

        let emptyMessage = wrapper.querySelector('.expense-select-empty');

        if (!emptyMessage) {
            emptyMessage = document.createElement('div');
            emptyMessage.className = 'expense-select-empty';
            emptyMessage.textContent = 'No matching options found.';
            emptyMessage.hidden = true;
            optionsContainer.appendChild(emptyMessage);
        }

        const selectedOption = select.options[select.selectedIndex];

        if (selectedOption && selectedOption.value !== '') {
            valueDisplay.textContent = selectedOption.textContent.trim();
            valueDisplay.classList.remove('is-placeholder');
        } else {
            valueDisplay.textContent = 'Select an option';
            valueDisplay.classList.add('is-placeholder');
        }

        if (searchInput) {
            searchInput.value = '';
            filterDropdownOptions(wrapper, '');
        }
    }

    function selectDropdownOption(wrapper, value) {

        const select = wrapper.querySelector('.expense-native-select');

        if (!select) {
            return;
        }

        select.value = value;

        select.dispatchEvent(
            new Event('change', { bubbles: true })
        );

        refreshDropdown(wrapper);
        closeAllDropdowns();

        const trigger = wrapper.querySelector('.expense-select-trigger');

        if (trigger) {
            trigger.focus();
        }
    }

    function positionDropdown(wrapper) {

        const menu = wrapper.querySelector('.expense-select-menu');
        const trigger = wrapper.querySelector('.expense-select-trigger');

        if (!menu || !trigger) {
            return;
        }

        wrapper.classList.remove('dropdown-up');

        const rect = trigger.getBoundingClientRect();
        const viewportHeight = window.innerHeight;

        const spaceBelow = viewportHeight - rect.bottom;
        const spaceAbove = rect.top;

        const estimatedMenuHeight = Math.min(
            menu.scrollHeight || 260,
            window.innerWidth <= 600 ? window.innerHeight * 0.48 : 270
        );

        if (
            spaceBelow < estimatedMenuHeight &&
            spaceAbove > spaceBelow
        ) {
            wrapper.classList.add('dropdown-up');
        }
    }

    function openDropdown(wrapper) {

        closeAllDropdowns(wrapper);

        wrapper.classList.add('is-open');

        const trigger = wrapper.querySelector('.expense-select-trigger');
        const search = wrapper.querySelector('.expense-select-search');
        const field = wrapper.closest('.expense-field');

        if (trigger) {
            trigger.setAttribute('aria-expanded', 'true');
        }

        if (field) {
            field.classList.add('dropdown-active');
        }

        positionDropdown(wrapper);

        if (search) {
            search.value = '';
            filterDropdownOptions(wrapper, '');

            setTimeout(function () {
                search.focus({ preventScroll: true });
            }, 50);
        }
    }

    customSelects.forEach(function (wrapper) {

        const select = wrapper.querySelector('.expense-native-select');
        const trigger = wrapper.querySelector('.expense-select-trigger');
        const search = wrapper.querySelector('.expense-select-search');

        if (!select || !trigger) {
            return;
        }

        refreshDropdown(wrapper);

        trigger.addEventListener('click', function () {

            if (wrapper.classList.contains('is-open')) {
                closeAllDropdowns();
            } else {
                openDropdown(wrapper);
            }

        });

        if (search) {

            search.addEventListener('input', function () {
                filterDropdownOptions(wrapper, search.value);
            });

            search.addEventListener('keydown', function (event) {

                if (event.key === 'Escape') {
                    event.preventDefault();
                    closeAllDropdowns();
                    trigger.focus();
                }

                if (event.key === 'ArrowDown') {
                    event.preventDefault();

                    const firstVisible = wrapper.querySelector(
                        '.expense-select-option:not([hidden])'
                    );

                    if (firstVisible) {
                        firstVisible.focus();
                    }
                }

            });
        }

        select.addEventListener('change', function () {
            refreshDropdown(wrapper);
        });

        wrapper.addEventListener('keydown', function (event) {

            if (event.key === 'Escape') {
                closeAllDropdowns();
                trigger.focus();
            }

        });

    });

    /* Keyboard navigation inside dropdown options */
    document.addEventListener('keydown', function (event) {

        const activeWrapper = document.querySelector(
            '.expense-custom-select.is-open'
        );

        if (!activeWrapper) {
            return;
        }

        const visibleOptions = Array.from(
            activeWrapper.querySelectorAll(
                '.expense-select-option:not([hidden])'
            )
        );

        const currentIndex = visibleOptions.indexOf(document.activeElement);

        if (event.key === 'ArrowDown') {
            event.preventDefault();

            const nextIndex = Math.min(
                currentIndex + 1,
                visibleOptions.length - 1
            );

            if (visibleOptions[nextIndex]) {
                visibleOptions[nextIndex].focus();
            }
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();

            if (currentIndex > 0 && visibleOptions[currentIndex - 1]) {
                visibleOptions[currentIndex - 1].focus();
            } else {
                activeWrapper.querySelector('.expense-select-search').focus();
            }
        }

        if (event.key === 'Enter' && currentIndex >= 0) {
            event.preventDefault();
            visibleOptions[currentIndex].click();
        }

    });

    /* Close dropdown on outside click */
    document.addEventListener('click', function (event) {

        if (!event.target.closest('.expense-custom-select')) {
            closeAllDropdowns();
        }

    });

    /* Close and reposition on viewport changes */
    window.addEventListener('resize', function () {
        closeAllDropdowns();
    });

    window.addEventListener('scroll', function () {
        closeAllDropdowns();
    }, true);

    /* =====================================================
       FLATPICKR DATE PICKER
    ===================================================== */

    const dateInput = document.getElementById('expense-date');

    if (dateInput && typeof flatpickr !== 'undefined') {

        flatpickr(dateInput, {
            dateFormat: 'Y-m-d',
            defaultDate: dateInput.value || 'today',
            allowInput: false,
            disableMobile: true,
            clickOpens: true,
            position: 'auto',
            monthSelectorType: 'dropdown',
            animate: true,
            appendTo: document.body,
            locale: {
                firstDayOfWeek: 1
            },
            onReady: function (selectedDates, dateStr, instance) {
                instance.calendarContainer.setAttribute(
                    'aria-label',
                    'Expense date calendar'
                );
            }
        });

    } else if (dateInput) {

        /* Fallback when Flatpickr CDN is unavailable */
        dateInput.type = 'date';
        dateInput.removeAttribute('readonly');
        dateInput.removeAttribute('inputmode');

    }

    /* =====================================================
       PREVENT DOUBLE SUBMISSION
    ===================================================== */

    const expenseForm = document.getElementById('expenseEditForm');
    const saveButton = document.getElementById('expenseSaveButton');

    if (expenseForm && saveButton) {

        expenseForm.addEventListener('submit', function (event) {

            if (!expenseForm.checkValidity()) {
                return;
            }

            if (saveButton.disabled) {
                event.preventDefault();
                return;
            }

            saveButton.disabled = true;

            saveButton.innerHTML =
                'Saving Changes...';

        });

    }

});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
