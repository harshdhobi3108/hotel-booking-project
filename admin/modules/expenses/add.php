<?php
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';

hotelLuxRequirePermission('expenses_manage');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['expense_csrf_token'])) {
    $_SESSION['expense_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['expense_csrf_token'];

$baseUrl = '/hotel-booking/admin/modules/expenses/';

function addExpenseEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$errors = [];

/*
|--------------------------------------------------------------------------
| CURRENT STAFF
|--------------------------------------------------------------------------
*/

$recordedBy = (int)($_SESSION['admin_id'] ?? 0);

if ($recordedBy <= 0) {
    die('Unable to identify the logged-in staff member.');
}

/*
|--------------------------------------------------------------------------
| FORM DEFAULTS
|--------------------------------------------------------------------------
*/

$form = [
    'expense_date' => date('Y-m-d'),
    'category' => '',
    'title' => '',
    'description' => '',
    'amount' => '',
    'payment_method' => 'cash',
    'reference_no' => '',
    'status' => 'paid'
];

$allowedCategories = [
    'Maintenance',
    'Housekeeping',
    'Utilities',
    'Food & Beverage',
    'Staff Salary',
    'Office Supplies',
    'Marketing',
    'Transportation',
    'Internet & Telephone',
    'Furniture & Equipment',
    'Taxes & Fees',
    'Other'
];

$allowedPaymentMethods = [
    'cash',
    'upi',
    'bank_transfer',
    'card',
    'cheque',
    'other'
];

$allowedStatuses = [
    'paid',
    'pending'
];

/*
|--------------------------------------------------------------------------
| HANDLE FORM SUBMISSION
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($form as $key => $value) {
        if (isset($_POST[$key]) && !is_array($_POST[$key])) {
            $form[$key] = trim($_POST[$key]);
        }
    }

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        $errors[] = 'Your session verification failed. Please refresh the page and try again.';
    }

    // Date validation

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

    // Category validation

    if (!in_array($form['category'], $allowedCategories, true)) {
        $errors[] = 'Please select a valid expense category.';
    }

    // Title validation

    if ($form['title'] === '') {
        $errors[] = 'Expense title is required.';
    } elseif (strlen($form['title']) > 200) {
        $errors[] = 'Expense title cannot exceed 200 characters.';
    }

    // Description validation

    if (strlen($form['description']) > 5000) {
        $errors[] = 'Description cannot exceed 5000 characters.';
    }

    // Amount validation

    if (
        $form['amount'] === '' ||
        !is_numeric($form['amount']) ||
        (float)$form['amount'] <= 0 ||
        (float)$form['amount'] > 99999999.99
    ) {
        $errors[] = 'Enter a valid expense amount greater than zero.';
    }

    // Payment method validation

    if (!in_array($form['payment_method'], $allowedPaymentMethods, true)) {
        $errors[] = 'Please select a valid payment method.';
    }

    // Reference validation

    if (strlen($form['reference_no']) > 100) {
        $errors[] = 'Reference number cannot exceed 100 characters.';
    }

    // Status validation

    if (!in_array($form['status'], $allowedStatuses, true)) {
        $errors[] = 'Please select a valid payment status.';
    }

    /*
    |--------------------------------------------------------------------------
    | INSERT EXPENSE
    |--------------------------------------------------------------------------
    */

    if (empty($errors)) {

        $amount = (float)$form['amount'];

        $insertStmt = $conn->prepare("
            INSERT INTO expenses (
                expense_date,
                category,
                title,
                description,
                amount,
                payment_method,
                reference_no,
                status,
                recorded_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        if (!$insertStmt) {
            $errors[] = 'Unable to prepare the expense record. Please try again.';
        } else {

            $insertStmt->bind_param(
                'ssssdsssi',
                $form['expense_date'],
                $form['category'],
                $form['title'],
                $form['description'],
                $amount,
                $form['payment_method'],
                $form['reference_no'],
                $form['status'],
                $recordedBy
            );

            if ($insertStmt->execute()) {

                $insertStmt->close();

                $_SESSION['expense_flash_success'] =
                    'Expense has been recorded successfully.';

                header('Location: ' . $baseUrl . 'index.php');
                exit;

            } else {
                $errors[] = 'Unable to save the expense. Please try again.';
                $insertStmt->close();
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| PAGE HEADER
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../includes/header.php';
?>

<!-- FLATPICKR CALENDAR -->
<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css"
>

<style>
/* =========================================================
   HOTEL LUX - ADD EXPENSE
========================================================= */

.add-expense-page {
    max-width: 1250px;
    margin: 0 auto;
    padding: 26px;
    color: #202a3d;
}

.add-expense-page *,
.add-expense-page *::before,
.add-expense-page *::after {
    box-sizing: border-box;
}

.add-expense-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 24px;
}

.add-expense-heading h1 {
    margin: 0;
    color: #172033;
    font-size: 26px;
    font-weight: 750;
    letter-spacing: -.6px;
}

.add-expense-heading p {
    margin: 7px 0 0;
    color: #8791a2;
    font-size: 13px;
}

.add-expense-back {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 14px;
    border: 1px solid #e6e8ef;
    border-radius: 8px;
    color: #647084;
    background: #fff;
    text-decoration: none;
    font-size: 12px;
    font-weight: 650;
    transition: .2s;
}

.add-expense-back:hover {
    border-color: #c9c1f4;
    color: #6957c8;
    background: #faf9ff;
}

/* Layout */

.add-expense-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 285px;
    gap: 20px;
    align-items: start;
}

.add-expense-main {
    min-width: 0;
}

.add-expense-card {
    background: #fff;
    border: 1px solid #e9ebf1;
    border-radius: 13px;
    overflow: visible;
}

.add-expense-card-header {
    padding: 20px 23px;
    border-bottom: 1px solid #eef0f4;
    display: flex;
    align-items: center;
    gap: 13px;
    border-radius: 13px 13px 0 0;
}

.add-expense-header-icon {
    width: 42px;
    height: 42px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    background: #f0edff;
    color: #6957c8;
    font-size: 16px;
}

.add-expense-card-header h2 {
    margin: 0;
    font-size: 15px;
    font-weight: 720;
    color: #202a3d;
}

.add-expense-card-header p {
    margin: 5px 0 0;
    color: #969eac;
    font-size: 11px;
}

.add-expense-card-body {
    padding: 24px;
}

/* Form fields */

.add-expense-section-title {
    margin: 0 0 17px;
    color: #293449;
    font-size: 12px;
    font-weight: 750;
    display: flex;
    align-items: center;
    gap: 8px;
}

.add-expense-section-title i {
    color: #7566cc;
    font-size: 12px;
}

.add-expense-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px 16px;
}

.add-expense-field {
    min-width: 0;
    position: relative;
}

.add-expense-field.full {
    grid-column: 1 / -1;
}

.add-expense-field label {
    display: block;
    margin-bottom: 8px;
    color: #566175;
    font-size: 11.5px;
    font-weight: 700;
}

.add-expense-field label span {
    color: #df5a5a;
}

.add-expense-field input,
.add-expense-field select,
.add-expense-field textarea {
    display: block;
    width: 100%;
    min-height: 43px;
    padding: 10px 12px;
    border: 1px solid #e3e6ed;
    border-radius: 8px;
    background-color: #fff;
    color: #354052;
    outline: none;
    font-family: inherit;
    font-size: 12px;
    transition: border .2s, box-shadow .2s;
}

/* Native select fallback */

.add-expense-field select {
    appearance: none;
    -webkit-appearance: none;
    -moz-appearance: none;
    padding-right: 40px;
    cursor: pointer;
    line-height: 1.4;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%23798598' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 13px center;
    background-size: 14px;
}

.add-expense-field select option {
    padding: 10px;
    color: #354052;
    background: #fff;
}

.add-expense-field textarea {
    min-height: 105px;
    resize: vertical;
    line-height: 1.6;
}

.add-expense-field input:focus,
.add-expense-field select:focus,
.add-expense-field textarea:focus {
    border-color: #897bd8;
    box-shadow: 0 0 0 3px rgba(105, 87, 200, .09);
}

.add-expense-field small {
    display: block;
    margin-top: 6px;
    color: #9aa2af;
    font-size: 10px;
}

/* =========================================================
   CUSTOM DROPDOWN
   Menu is attached to body through JavaScript.
   This prevents clipping from parent overflow containers.
========================================================= */

.add-expense-field .custom-select-native {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    min-height: 1px !important;
    padding: 0 !important;
    margin: 0 !important;
    opacity: 0 !important;
    pointer-events: none !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    clip-path: inset(50%) !important;
    white-space: nowrap !important;
    border: 0 !important;
}

.custom-select {
    position: relative;
    width: 100%;
}

.custom-select-trigger {
    width: 100%;
    min-height: 43px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 13px;
    border: 1px solid #e3e6ed;
    border-radius: 8px;
    background: #fff;
    color: #354052;
    font-family: inherit;
    font-size: 12px;
    font-weight: 500;
    text-align: left;
    cursor: pointer;
    transition: border .2s, box-shadow .2s, background .2s;
    -webkit-tap-highlight-color: transparent;
}

.custom-select-trigger:hover {
    border-color: #c8c0ed;
    background: #fdfcff;
}

.custom-select-trigger:focus-visible,
.custom-select.is-open .custom-select-trigger {
    outline: none;
    border-color: #897bd8;
    box-shadow: 0 0 0 3px rgba(105, 87, 200, .10);
}

.custom-select-trigger:disabled {
    opacity: .6;
    cursor: not-allowed;
}

.custom-select-value {
    min-width: 0;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}

.custom-select-placeholder {
    color: #9aa2af;
}

.custom-select-arrow {
    width: 14px;
    height: 14px;
    flex: 0 0 14px;
    color: #798598;
    transition: transform .2s;
}

.custom-select.is-open .custom-select-arrow {
    transform: rotate(180deg);
    color: #6957c8;
}

/* Dropdown menu - appended directly to body */

.custom-select-menu {
    position: fixed;
    z-index: 2147483000;
    display: none;
    padding: 5px;
    margin: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    background: #fff;
    border: 1px solid #e8e5f5;
    border-radius: 10px;
    box-shadow: 0 12px 35px rgba(31, 41, 65, .17);
    scrollbar-width: thin;
    scrollbar-color: #d7d1f0 transparent;
    -webkit-overflow-scrolling: touch;
}

.custom-select-menu.is-visible {
    display: block;
    animation: customSelectOpen .14s ease-out;
}

@keyframes customSelectOpen {
    from {
        opacity: 0;
        transform: translateY(-4px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.custom-select-option {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    min-height: 39px;
    padding: 9px 11px;
    border: none;
    border-radius: 7px;
    background: transparent;
    color: #475267;
    font-family: inherit;
    font-size: 12px;
    font-weight: 500;
    text-align: left;
    cursor: pointer;
    transition: background .15s, color .15s;
}

.custom-select-option:hover,
.custom-select-option.is-active {
    background: #f3f1ff;
    color: #5f50b8;
}

.custom-select-option.is-selected {
    background: #f0edff;
    color: #5f50b8;
    font-weight: 700;
}

.custom-select-option:focus {
    outline: none;
    background: #f3f1ff;
    color: #5f50b8;
}

.custom-select-option:disabled {
    opacity: .45;
    cursor: not-allowed;
}

.custom-select-option-check {
    color: #6957c8;
    font-size: 11px;
    flex: 0 0 auto;
}

.custom-select-menu::-webkit-scrollbar {
    width: 5px;
}

.custom-select-menu::-webkit-scrollbar-thumb {
    background: #d7d1f0;
    border-radius: 10px;
}

.custom-select-menu::-webkit-scrollbar-track {
    background: transparent;
}

/* Date input */

.add-expense-date-wrap {
    position: relative;
}

.add-expense-date-wrap input {
    cursor: pointer;
    padding-right: 40px;
    min-height: 43px;
    color-scheme: light;
}

.add-expense-date-wrap::after {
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

/* Flatpickr calendar */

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

/* Amount field */

.add-expense-amount-wrap {
    position: relative;
}

.add-expense-amount-wrap .currency-symbol {
    position: absolute;
    top: 50%;
    left: 13px;
    transform: translateY(-50%);
    color: #788294;
    font-size: 13px;
    font-weight: 700;
    pointer-events: none;
}

.add-expense-amount-wrap input {
    padding-left: 32px;
}

/* Divider */

.add-expense-divider {
    height: 1px;
    margin: 25px 0;
    background: #eef0f4;
}

/* Alerts */

.add-expense-errors {
    padding: 15px 17px;
    border: 1px solid #ffdada;
    background: #fff6f6;
    border-radius: 9px;
    margin-bottom: 19px;
}

.add-expense-errors strong {
    color: #c74646;
    font-size: 12px;
}

.add-expense-errors ul {
    padding-left: 18px;
    margin: 8px 0 0;
    color: #a94a4a;
    font-size: 11.5px;
    line-height: 1.8;
}

/* Buttons */

.add-expense-form-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 25px;
    padding-top: 20px;
    border-top: 1px solid #eef0f4;
}

.add-expense-cancel {
    padding: 11px 17px;
    border: 1px solid #e4e7ee;
    border-radius: 8px;
    color: #6c7688;
    text-decoration: none;
    background: #fff;
    font-size: 12px;
    font-weight: 650;
    transition: .2s;
}

.add-expense-cancel:hover {
    background: #f8f9fc;
    color: #4b566b;
}

.add-expense-submit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 12px 20px;
    border: none;
    border-radius: 8px;
    background: #6957c8;
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 5px 14px rgba(105, 87, 200, .17);
    transition: .2s;
}

.add-expense-submit:hover {
    background: #5745b4;
    transform: translateY(-1px);
}

.add-expense-submit:disabled {
    opacity: .65;
    cursor: not-allowed;
    transform: none;
}

/* Right information panel */

.add-expense-side {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.add-expense-info-card {
    background: #fff;
    border: 1px solid #e9ebf1;
    border-radius: 12px;
    padding: 19px;
}

.add-expense-info-card h3 {
    margin: 0 0 14px;
    font-size: 13px;
    font-weight: 750;
    color: #273247;
}

.add-expense-info-card p {
    color: #858fa0;
    font-size: 11px;
    line-height: 1.7;
    margin: 0;
}

.add-expense-tip {
    display: flex;
    gap: 11px;
    margin-top: 15px;
    align-items: flex-start;
}

.add-expense-tip-icon {
    width: 31px;
    height: 31px;
    flex-shrink: 0;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f1efff;
    color: #6957c8;
    font-size: 12px;
}

.add-expense-tip strong {
    display: block;
    color: #465166;
    font-size: 11px;
    margin-bottom: 4px;
}

.add-expense-tip span {
    display: block;
    color: #939bab;
    font-size: 10px;
    line-height: 1.5;
}

.add-expense-security {
    background: #f7f6ff;
    border: 1px solid #e9e5ff;
}

.add-expense-security h3 {
    color: #5f51b2;
}

.add-expense-security p {
    color: #7973a5;
}

/* Responsive */

@media (max-width: 1050px) {
    .add-expense-layout {
        grid-template-columns: minmax(0, 1fr) 245px;
    }
}

@media (max-width: 850px) {
    .add-expense-layout {
        grid-template-columns: 1fr;
    }

    .add-expense-side {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .add-expense-security {
        grid-column: 1 / -1;
    }
}

@media (max-width: 600px) {
    .add-expense-page {
        padding: 17px 12px;
    }

    .add-expense-heading h1 {
        font-size: 22px;
    }

    .add-expense-heading {
        align-items: flex-start;
    }

    .add-expense-back {
        padding: 9px 11px;
    }

    .add-expense-card-body {
        padding: 18px 15px;
    }

    .add-expense-card-header {
        padding: 16px;
    }

    .add-expense-grid {
        grid-template-columns: 1fr;
        gap: 15px;
    }

    .add-expense-field.full {
        grid-column: auto;
    }

    .add-expense-field input,
    .add-expense-field select,
    .add-expense-field textarea {
        font-size: 13px;
        min-height: 46px;
    }

    .custom-select-trigger {
        min-height: 46px;
        font-size: 13px;
        padding: 11px 13px;
    }

    .custom-select-option {
        min-height: 44px;
        font-size: 13px;
        padding: 11px;
    }

    .add-expense-field select {
        padding-right: 42px;
    }

    .add-expense-field textarea {
        min-height: 110px;
    }

    .add-expense-side {
        grid-template-columns: 1fr;
    }

    .add-expense-security {
        grid-column: auto;
    }

    .add-expense-form-actions {
        flex-direction: column-reverse;
    }

    .add-expense-submit,
    .add-expense-cancel {
        width: 100%;
        min-height: 44px;
        text-align: center;
        justify-content: center;
    }

    .flatpickr-calendar {
        width: 290px !important;
        max-width: calc(100vw - 24px) !important;
    }
}

@media (max-width: 360px) {
    .add-expense-page {
        padding: 14px 9px;
    }

    .add-expense-card-body {
        padding: 16px 12px;
    }

    .add-expense-heading h1 {
        font-size: 20px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .add-expense-page *,
    .add-expense-page *::before,
    .add-expense-page *::after {
        transition: none !important;
    }
}
</style>

<div class="add-expense-page">

    <!-- PAGE HEADING -->

    <div class="add-expense-heading">
        <div>
            <h1>Add New Expense</h1>
            <p>Record a new hotel expense with accurate payment and reference details.</p>
        </div>

        <a href="<?= $baseUrl; ?>index.php" class="add-expense-back">
            <i class="fa-solid fa-arrow-left"></i>
            Back to Expenses
        </a>
    </div>

    <div class="add-expense-layout">

        <div class="add-expense-main">

            <div class="add-expense-card">

                <div class="add-expense-card-header">

                    <div class="add-expense-header-icon">
                        <i class="fa-solid fa-file-invoice-dollar"></i>
                    </div>

                    <div>
                        <h2>Expense Information</h2>
                        <p>Complete the details below to record an expense.</p>
                    </div>

                </div>

                <div class="add-expense-card-body">

                    <?php if (!empty($errors)): ?>

                        <div class="add-expense-errors" role="alert">
                            <strong>
                                <i class="fa-solid fa-circle-exclamation"></i>
                                Please review the following:
                            </strong>

                            <ul>
                                <?php foreach ($errors as $error): ?>
                                    <li><?= addExpenseEscape($error); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>

                    <?php endif; ?>

                    <form
                        method="POST"
                        action=""
                        autocomplete="off"
                        id="addExpenseForm"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= addExpenseEscape($csrfToken); ?>"
                        >

                        <!-- BASIC INFORMATION -->

                        <h3 class="add-expense-section-title">
                            <i class="fa-solid fa-clipboard-list"></i>
                            Basic Information
                        </h3>

                        <div class="add-expense-grid">

                            <div class="add-expense-field">
                                <label for="expense-title">
                                    Expense Title <span>*</span>
                                </label>

                                <input
                                    type="text"
                                    id="expense-title"
                                    name="title"
                                    maxlength="200"
                                    placeholder="e.g. AC maintenance service"
                                    value="<?= addExpenseEscape($form['title']); ?>"
                                    required
                                >
                            </div>

                            <div class="add-expense-field">
                                <label for="expense-category">
                                    Expense Category <span>*</span>
                                </label>

                                <select
                                    id="expense-category"
                                    name="category"
                                    required
                                >
                                    <option value="">Select category</option>

                                    <?php foreach ($allowedCategories as $category): ?>
                                        <option
                                            value="<?= addExpenseEscape($category); ?>"
                                            <?= $form['category'] === $category ? 'selected' : ''; ?>
                                        >
                                            <?= addExpenseEscape($category); ?>
                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div class="add-expense-field">
                                <label for="expense-date">
                                    Expense Date <span>*</span>
                                </label>

                                <div class="add-expense-date-wrap">
                                    <input
                                        type="text"
                                        id="expense-date"
                                        name="expense_date"
                                        class="expense-date-picker"
                                        value="<?= addExpenseEscape($form['expense_date']); ?>"
                                        placeholder="Select expense date"
                                        inputmode="none"
                                        readonly
                                        required
                                    >
                                </div>

                                <small>Select the date on which the expense occurred.</small>
                            </div>

                            <div class="add-expense-field">
                                <label for="expense-amount">
                                    Expense Amount <span>*</span>
                                </label>

                                <div class="add-expense-amount-wrap">
                                    <span class="currency-symbol">₹</span>

                                    <input
                                        type="number"
                                        id="expense-amount"
                                        name="amount"
                                        min="0.01"
                                        max="99999999.99"
                                        step="0.01"
                                        placeholder="0.00"
                                        value="<?= addExpenseEscape($form['amount']); ?>"
                                        required
                                    >
                                </div>
                            </div>

                            <div class="add-expense-field full">
                                <label for="expense-description">Description</label>

                                <textarea
                                    id="expense-description"
                                    name="description"
                                    maxlength="5000"
                                    placeholder="Add additional information about this expense..."
                                ><?= addExpenseEscape($form['description']); ?></textarea>

                                <small>
                                    Optional. Include useful details for future reference.
                                </small>
                            </div>

                        </div>

                        <div class="add-expense-divider"></div>

                        <!-- PAYMENT INFORMATION -->

                        <h3 class="add-expense-section-title">
                            <i class="fa-solid fa-credit-card"></i>
                            Payment Information
                        </h3>

                        <div class="add-expense-grid">

                            <div class="add-expense-field">
                                <label for="expense-payment-method">
                                    Payment Method <span>*</span>
                                </label>

                                <select
                                    id="expense-payment-method"
                                    name="payment_method"
                                    required
                                >

                                    <option value="cash" <?= $form['payment_method'] === 'cash' ? 'selected' : ''; ?>>
                                        Cash
                                    </option>

                                    <option value="upi" <?= $form['payment_method'] === 'upi' ? 'selected' : ''; ?>>
                                        UPI
                                    </option>

                                    <option value="bank_transfer" <?= $form['payment_method'] === 'bank_transfer' ? 'selected' : ''; ?>>
                                        Bank Transfer
                                    </option>

                                    <option value="card" <?= $form['payment_method'] === 'card' ? 'selected' : ''; ?>>
                                        Debit / Credit Card
                                    </option>

                                    <option value="cheque" <?= $form['payment_method'] === 'cheque' ? 'selected' : ''; ?>>
                                        Cheque
                                    </option>

                                    <option value="other" <?= $form['payment_method'] === 'other' ? 'selected' : ''; ?>>
                                        Other
                                    </option>

                                </select>
                            </div>

                            <div class="add-expense-field">
                                <label for="expense-status">
                                    Payment Status <span>*</span>
                                </label>

                                <select
                                    id="expense-status"
                                    name="status"
                                    required
                                >

                                    <option
                                        value="paid"
                                        <?= $form['status'] === 'paid' ? 'selected' : ''; ?>
                                    >
                                        Paid
                                    </option>

                                    <option
                                        value="pending"
                                        <?= $form['status'] === 'pending' ? 'selected' : ''; ?>
                                    >
                                        Pending
                                    </option>

                                </select>
                            </div>

                            <div class="add-expense-field full">
                                <label for="expense-reference">
                                    Transaction / Reference Number
                                </label>

                                <input
                                    type="text"
                                    id="expense-reference"
                                    name="reference_no"
                                    maxlength="100"
                                    placeholder="Enter transaction ID, receipt number or cheque number"
                                    value="<?= addExpenseEscape($form['reference_no']); ?>"
                                >

                                <small>
                                    Optional. Recommended for UPI, bank transfers and cheque payments.
                                </small>
                            </div>

                        </div>

                        <!-- FORM ACTIONS -->

                        <div class="add-expense-form-actions">

                            <a
                                href="<?= $baseUrl; ?>index.php"
                                class="add-expense-cancel"
                            >
                                Cancel
                            </a>

                            <button
                                type="submit"
                                class="add-expense-submit"
                                id="saveExpenseButton"
                            >
                                <i class="fa-solid fa-check"></i>
                                Save Expense
                            </button>

                        </div>

                    </form>

                </div>

            </div>

        </div>

        <!-- INFORMATION PANEL -->

        <aside class="add-expense-side">

            <div class="add-expense-info-card">

                <h3>Expense Recording Guide</h3>

                <p>
                    Keep expense records accurate and organized to support
                    better financial tracking and reporting.
                </p>

                <div class="add-expense-tip">
                    <div class="add-expense-tip-icon">
                        <i class="fa-solid fa-tags"></i>
                    </div>

                    <div>
                        <strong>Choose the right category</strong>
                        <span>
                            Use the most relevant category for each expense.
                        </span>
                    </div>
                </div>

                <div class="add-expense-tip">
                    <div class="add-expense-tip-icon">
                        <i class="fa-solid fa-receipt"></i>
                    </div>

                    <div>
                        <strong>Keep transaction references</strong>
                        <span>
                            Add a reference number whenever one is available.
                        </span>
                    </div>
                </div>

                <div class="add-expense-tip">
                    <div class="add-expense-tip-icon">
                        <i class="fa-solid fa-calendar-check"></i>
                    </div>

                    <div>
                        <strong>Enter the correct date</strong>
                        <span>
                            Record the actual date the expense occurred.
                        </span>
                    </div>
                </div>

            </div>

            <div class="add-expense-info-card add-expense-security">

                <h3>
                    <i class="fa-solid fa-shield-halved"></i>
                    Secure Staff Tracking
                </h3>

                <p>
                    Your logged-in staff account is automatically associated
                    with this expense. Staff identity is not manually editable.
                </p>

            </div>

            <div class="add-expense-info-card">

                <h3>Important Note</h3>

                <p>
                    Pending expenses are included in the pending total.
                    Only expenses marked as paid are counted toward paid
                    expenses in the financial report.
                </p>

            </div>

        </aside>

    </div>

</div>

<!-- FLATPICKR SCRIPT -->
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /*
    |--------------------------------------------------------------------------
    | CUSTOM DROPDOWN ENGINE
    |--------------------------------------------------------------------------
    | Native select remains the actual form field.
    | Custom menus are appended to BODY to prevent overflow clipping.
    |--------------------------------------------------------------------------
    */

    const nativeSelects = document.querySelectorAll(
        '.add-expense-page .add-expense-field select'
    );

    let activeDropdown = null;

    function closeDropdown() {
        if (!activeDropdown) {
            return;
        }

        const current = activeDropdown;

        current.menu.classList.remove('is-visible');
        current.wrapper.classList.remove('is-open');

        current.trigger.setAttribute('aria-expanded', 'false');

        if (current.menu.parentNode) {
            current.menu.parentNode.removeChild(current.menu);
        }

        activeDropdown = null;
    }

    function updateDropdownPosition(dropdown) {
        if (!dropdown || !dropdown.menu.isConnected) {
            return;
        }

        const rect = dropdown.trigger.getBoundingClientRect();

        const viewportWidth = window.innerWidth;
        const viewportHeight = window.innerHeight;

        const margin = 8;
        const gap = 5;

        const availableBelow = viewportHeight - rect.bottom - margin - gap;
        const availableAbove = rect.top - margin - gap;

        const shouldOpenAbove =
            availableBelow < 180 &&
            availableAbove > availableBelow;

        const availableHeight = shouldOpenAbove
            ? availableAbove
            : availableBelow;

        const menuHeight = Math.min(
            dropdown.desiredHeight,
            Math.max(90, availableHeight)
        );

        const menuWidth = Math.min(
            rect.width,
            viewportWidth - (margin * 2)
        );

        let left = rect.left;

        left = Math.max(
            margin,
            Math.min(left, viewportWidth - menuWidth - margin)
        );

        let top;

        if (shouldOpenAbove) {
            top = rect.top - menuHeight - gap;
        } else {
            top = rect.bottom + gap;
        }

        top = Math.max(
            margin,
            Math.min(top, viewportHeight - menuHeight - margin)
        );

        dropdown.menu.style.left = left + 'px';
        dropdown.menu.style.top = top + 'px';
        dropdown.menu.style.width = menuWidth + 'px';
        dropdown.menu.style.maxHeight = menuHeight + 'px';
    }

    function getEnabledOptions(dropdown) {
        return Array.from(
            dropdown.menu.querySelectorAll(
                '.custom-select-option:not(:disabled)'
            )
        );
    }

    function focusOption(dropdown, index) {
        const options = getEnabledOptions(dropdown);

        if (!options.length) {
            return;
        }

        const safeIndex = Math.max(
            0,
            Math.min(index, options.length - 1)
        );

        dropdown.activeIndex = safeIndex;

        options.forEach(function (option, optionIndex) {
            option.classList.toggle(
                'is-active',
                optionIndex === safeIndex
            );
        });

        options[safeIndex].focus({
            preventScroll: true
        });

        options[safeIndex].scrollIntoView({
            block: 'nearest'
        });
    }

    function updateDropdownSelection(dropdown, selectedValue) {
        const selectedOption = Array.from(
            dropdown.select.options
        ).find(function (option) {
            return option.value === selectedValue;
        });

        dropdown.valueText.textContent = selectedOption
            ? selectedOption.textContent.trim()
            : '';

        dropdown.valueText.classList.toggle(
            'custom-select-placeholder',
            !selectedOption || selectedOption.value === ''
        );

        dropdown.menu.querySelectorAll(
            '.custom-select-option'
        ).forEach(function (optionElement) {

            const isSelected =
                optionElement.dataset.value === selectedValue;

            optionElement.classList.toggle(
                'is-selected',
                isSelected
            );

            optionElement.setAttribute(
                'aria-selected',
                isSelected ? 'true' : 'false'
            );

            const check = optionElement.querySelector(
                '.custom-select-option-check'
            );

            if (check) {
                check.textContent = isSelected ? '✓' : '';
            }
        });
    }

    function chooseDropdownOption(dropdown, option) {
        if (!dropdown || !option || option.disabled) {
            return;
        }

        dropdown.select.value = option.value;

        dropdown.select.dispatchEvent(
            new Event('change', {
                bubbles: true
            })
        );

        updateDropdownSelection(
            dropdown,
            dropdown.select.value
        );

        closeDropdown();

        dropdown.trigger.focus();
    }

    function openDropdown(dropdown, focusSelected = false) {

        if (dropdown.select.disabled) {
            return;
        }

        if (activeDropdown === dropdown) {
            closeDropdown();
            return;
        }

        closeDropdown();

        activeDropdown = dropdown;

        dropdown.wrapper.classList.add('is-open');

        dropdown.trigger.setAttribute(
            'aria-expanded',
            'true'
        );

        document.body.appendChild(dropdown.menu);

        dropdown.menu.classList.add('is-visible');

        updateDropdownPosition(dropdown);

        const options = getEnabledOptions(dropdown);

        if (options.length) {

            let selectedIndex = options.findIndex(function (option) {
                return option.dataset.value === dropdown.select.value;
            });

            if (selectedIndex < 0) {
                selectedIndex = 0;
            }

            if (focusSelected) {
                focusOption(dropdown, selectedIndex);
            }
        }
    }

    function buildCustomDropdown(select) {

        if (
            !select ||
            select.dataset.customDropdownInitialized === 'true'
        ) {
            return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'custom-select';

        const trigger = document.createElement('button');

        trigger.type = 'button';
        trigger.className = 'custom-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        const valueText = document.createElement('span');
        valueText.className = 'custom-select-value';

        const arrow = document.createElementNS(
            'http://www.w3.org/2000/svg',
            'svg'
        );

        arrow.setAttribute('viewBox', '0 0 24 24');
        arrow.setAttribute('fill', 'none');
        arrow.setAttribute('stroke', 'currentColor');
        arrow.setAttribute('stroke-width', '2');
        arrow.setAttribute('stroke-linecap', 'round');
        arrow.setAttribute('stroke-linejoin', 'round');
        arrow.classList.add('custom-select-arrow');
        arrow.setAttribute('aria-hidden', 'true');

        const arrowPath = document.createElementNS(
            'http://www.w3.org/2000/svg',
            'path'
        );

        arrowPath.setAttribute('d', 'm6 9 6 6 6-6');

        arrow.appendChild(arrowPath);

        trigger.appendChild(valueText);
        trigger.appendChild(arrow);

        const menu = document.createElement('div');

        menu.className = 'custom-select-menu';
        menu.setAttribute('role', 'listbox');

        const dropdown = {
            select: select,
            wrapper: wrapper,
            trigger: trigger,
            valueText: valueText,
            menu: menu,
            activeIndex: 0,
            desiredHeight: 260
        };

        if (select.id) {
            trigger.id = select.id + '-custom-trigger';
            trigger.setAttribute(
                'aria-labelledby',
                select.id + '-custom-trigger'
            );
        }

        menu.id = select.id
            ? select.id + '-custom-menu'
            : 'custom-select-menu-' + Math.random().toString(36).slice(2);

        trigger.setAttribute('aria-controls', menu.id);

        Array.from(select.options).forEach(function (option, index) {

            const optionElement = document.createElement('div');

            optionElement.className = 'custom-select-option';
            optionElement.setAttribute('role', 'option');
            optionElement.setAttribute('tabindex', '-1');

            optionElement.dataset.value = option.value;

            optionElement.textContent = option.textContent.trim();

            optionElement.setAttribute(
                'aria-selected',
                option.selected ? 'true' : 'false'
            );

            if (option.disabled) {
                optionElement.setAttribute('aria-disabled', 'true');
            }

            const check = document.createElement('span');

            check.className = 'custom-select-option-check';
            check.setAttribute('aria-hidden', 'true');

            optionElement.appendChild(check);

            optionElement.addEventListener('click', function () {
                chooseDropdownOption(dropdown, option);
            });

            optionElement.addEventListener('mousemove', function () {

                if (activeDropdown !== dropdown) {
                    return;
                }

                const options = getEnabledOptions(dropdown);

                const optionIndex = options.indexOf(optionElement);

                if (optionIndex !== -1) {
                    dropdown.activeIndex = optionIndex;

                    options.forEach(function (item, itemIndex) {
                        item.classList.toggle(
                            'is-active',
                            itemIndex === optionIndex
                        );
                    });
                }
            });

            menu.appendChild(optionElement);
        });

        // Replace the visible native select with the custom control.

        select.parentNode.insertBefore(wrapper, select);

        wrapper.appendChild(trigger);
        wrapper.appendChild(select);

        select.classList.add('custom-select-native');
        select.setAttribute('aria-hidden', 'true');
        select.tabIndex = -1;
        select.dataset.customDropdownInitialized = 'true';

        updateDropdownSelection(dropdown, select.value);

        trigger.addEventListener('click', function () {
            openDropdown(dropdown, false);
        });

        trigger.addEventListener('keydown', function (event) {

            const key = event.key;

            if (
                key === 'ArrowDown' ||
                key === 'ArrowUp' ||
                key === 'Enter' ||
                key === ' '
            ) {
                event.preventDefault();

                if (activeDropdown !== dropdown) {
                    openDropdown(dropdown, true);
                    return;
                }

                const options = getEnabledOptions(dropdown);

                if (!options.length) {
                    return;
                }

                if (key === 'ArrowDown') {
                    focusOption(
                        dropdown,
                        dropdown.activeIndex + 1
                    );
                }

                if (key === 'ArrowUp') {
                    focusOption(
                        dropdown,
                        dropdown.activeIndex - 1
                    );
                }

                if (key === 'Enter' || key === ' ') {
                    const selectedOption = options[
                        dropdown.activeIndex
                    ];

                    if (selectedOption) {
                        const matchingOption = Array.from(
                            select.options
                        ).find(function (item) {
                            return item.value === selectedOption.dataset.value;
                        });

                        chooseDropdownOption(
                            dropdown,
                            matchingOption
                        );
                    }
                }
            }

            if (key === 'Escape' && activeDropdown === dropdown) {
                event.preventDefault();
                closeDropdown();
            }

            if (key === 'Tab') {
                closeDropdown();
            }

            if (key === 'Home' || key === 'End') {

                event.preventDefault();

                if (activeDropdown !== dropdown) {
                    openDropdown(dropdown, true);
                }

                const options = getEnabledOptions(dropdown);

                if (options.length) {
                    focusOption(
                        dropdown,
                        key === 'Home' ? 0 : options.length - 1
                    );
                }
            }
        });

        menu.addEventListener('keydown', function (event) {

            const options = getEnabledOptions(dropdown);

            if (!options.length) {
                return;
            }

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                focusOption(dropdown, dropdown.activeIndex + 1);
            }

            if (event.key === 'ArrowUp') {
                event.preventDefault();
                focusOption(dropdown, dropdown.activeIndex - 1);
            }

            if (event.key === 'Home') {
                event.preventDefault();
                focusOption(dropdown, 0);
            }

            if (event.key === 'End') {
                event.preventDefault();
                focusOption(dropdown, options.length - 1);
            }

            if (event.key === 'Enter' || event.key === ' ') {

                event.preventDefault();

                const focusedOption = options[
                    dropdown.activeIndex
                ];

                if (focusedOption) {

                    const matchingOption = Array.from(
                        select.options
                    ).find(function (item) {
                        return item.value === focusedOption.dataset.value;
                    });

                    chooseDropdownOption(
                        dropdown,
                        matchingOption
                    );
                }
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                closeDropdown();
                trigger.focus();
            }

            if (event.key === 'Tab') {
                closeDropdown();
            }
        });

        select.addEventListener('change', function () {
            updateDropdownSelection(dropdown, select.value);
        });

        // Keep custom control synchronized with any external changes.

        select.addEventListener('input', function () {
            updateDropdownSelection(dropdown, select.value);
        });

        select.addEventListener('invalid', function () {
            trigger.focus();
        });

        select.addEventListener('focus', function () {
            trigger.focus();
        });

        // Store dropdown reference for responsive repositioning.

        select._customDropdown = dropdown;
    }

    nativeSelects.forEach(buildCustomDropdown);

    /*
    |--------------------------------------------------------------------------
    | CLOSE ON OUTSIDE CLICK
    |--------------------------------------------------------------------------
    */

    document.addEventListener('pointerdown', function (event) {

        if (!activeDropdown) {
            return;
        }

        const clickedInsideTrigger =
            activeDropdown.wrapper.contains(event.target);

        const clickedInsideMenu =
            activeDropdown.menu.contains(event.target);

        if (!clickedInsideTrigger && !clickedInsideMenu) {
            closeDropdown();
        }
    });

    /*
    |--------------------------------------------------------------------------
    | CLOSE ON ESCAPE
    |--------------------------------------------------------------------------
    */

    document.addEventListener('keydown', function (event) {

        if (event.key === 'Escape' && activeDropdown) {
            closeDropdown();
        }
    });

    /*
    |--------------------------------------------------------------------------
    | REPOSITION OPEN MENU ON SCROLL / RESIZE
    |--------------------------------------------------------------------------
    */

    window.addEventListener('resize', function () {

        if (activeDropdown) {
            updateDropdownPosition(activeDropdown);
        }
    });

    window.addEventListener('scroll', function () {

        if (activeDropdown) {
            updateDropdownPosition(activeDropdown);
        }

    }, true);

    /*
    |--------------------------------------------------------------------------
    | FORM RESET SUPPORT
    |--------------------------------------------------------------------------
    */

    const expenseForm = document.getElementById('addExpenseForm');

    if (expenseForm) {

        expenseForm.addEventListener('reset', function () {

            window.setTimeout(function () {

                nativeSelects.forEach(function (select) {

                    if (select._customDropdown) {
                        updateDropdownSelection(
                            select._customDropdown,
                            select.value
                        );
                    }

                });

            }, 0);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | DATE PICKER
    |--------------------------------------------------------------------------
    */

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

        // Fallback if Flatpickr CDN is unavailable.

        dateInput.type = 'date';
        dateInput.removeAttribute('readonly');
        dateInput.removeAttribute('inputmode');
    }

    /*
    |--------------------------------------------------------------------------
    | PREVENT DOUBLE FORM SUBMISSION
    |--------------------------------------------------------------------------
    */

    const saveButton = document.getElementById('saveExpenseButton');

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
                '<i class="fa-solid fa-spinner fa-spin"></i> Saving Expense...';

        });
    }

});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>