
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
$success = false;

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
        'Y-m-d',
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

.add-expense-page * {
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
    overflow: hidden;
}

.add-expense-card-header {
    padding: 20px 23px;
    border-bottom: 1px solid #eef0f4;
    display: flex;
    align-items: center;
    gap: 13px;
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
    width: 100%;
    min-height: 43px;
    padding: 10px 12px;
    border: 1px solid #e3e6ed;
    border-radius: 8px;
    background: #fff;
    color: #354052;
    outline: none;
    font-family: inherit;
    font-size: 12px;
    transition: border .2s, box-shadow .2s;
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

.add-expense-divider {
    height: 1px;
    background: #eef0f4;
    margin: 25px 0;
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
        text-align: center;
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

                        <div class="add-expense-errors">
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

                    <form method="POST" action="" autocomplete="off">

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
                                <label>
                                    Expense Title <span>*</span>
                                </label>

                                <input
                                    type="text"
                                    name="title"
                                    maxlength="200"
                                    placeholder="e.g. AC maintenance service"
                                    value="<?= addExpenseEscape($form['title']); ?>"
                                    required
                                >
                            </div>

                            <div class="add-expense-field">
                                <label>
                                    Expense Category <span>*</span>
                                </label>

                                <select name="category" required>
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
                                <label>
                                    Expense Date <span>*</span>
                                </label>

                                <input
                                    type="date"
                                    name="expense_date"
                                    value="<?= addExpenseEscape($form['expense_date']); ?>"
                                    required
                                >
                            </div>

                            <div class="add-expense-field">
                                <label>
                                    Expense Amount <span>*</span>
                                </label>

                                <div class="add-expense-amount-wrap">
                                    <span class="currency-symbol">₹</span>

                                    <input
                                        type="number"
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
                                <label>Description</label>

                                <textarea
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
                                <label>
                                    Payment Method <span>*</span>
                                </label>

                                <select name="payment_method" required>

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
                                <label>
                                    Payment Status <span>*</span>
                                </label>

                                <select name="status" required>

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
                                <label>Transaction / Reference Number</label>

                                <input
                                    type="text"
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

                            <button type="submit" class="add-expense-submit">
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

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
