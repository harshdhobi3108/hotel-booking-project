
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
    'expense_date'  => $expense['expense_date'],
    'category'      => $expense['category'],
    'title'         => $expense['title'],
    'description'   => $expense['description'] ?? '',
    'amount'        => $expense['amount'],
    'payment_method'=> $expense['payment_method'],
    'reference_no'  => $expense['reference_no'] ?? '',
    'status'        => $expense['status']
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

    /* Collect form values */
    $form['expense_date'] = trim($_POST['expense_date'] ?? '');
    $form['category'] = trim($_POST['category'] ?? '');
    $form['title'] = trim($_POST['title'] ?? '');
    $form['description'] = trim($_POST['description'] ?? '');
    $form['amount'] = trim($_POST['amount'] ?? '');
    $form['payment_method'] = trim($_POST['payment_method'] ?? '');
    $form['reference_no'] = trim($_POST['reference_no'] ?? '');
    $form['status'] = trim($_POST['status'] ?? '');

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

<style>
.expense-edit-page {
    max-width: 1180px;
    margin: 0 auto;
    padding: 24px 0 40px;
    color: #25243a;
}

.expense-edit-page * {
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
}

.expense-field {
    min-width: 0;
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
    transition: .2s;
}

.expense-field textarea {
    min-height: 115px;
    resize: vertical;
    line-height: 1.6;
}

.expense-field input:focus,
.expense-field select:focus,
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
        padding-top: 15px;
    }

    .expense-form-card {
        padding: 18px;
    }

    .expense-page-heading h2 {
        font-size: 21px;
    }

    .expense-form-grid {
        grid-template-columns: 1fr;
        gap: 16px;
    }

    .expense-field.full-width {
        grid-column: auto;
    }

    .expense-form-actions {
        flex-direction: column-reverse;
    }

    .expense-btn {
        width: 100%;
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
                <div class="expense-errors">
                    <strong>Please correct the following:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= expenseEditEscape($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="edit.php?id=<?= (int)$expenseId ?>">

                <input type="hidden" name="id" value="<?= (int)$expenseId ?>">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= expenseEditEscape($csrfToken) ?>"
                >

                <div class="expense-form-grid">

                    <!-- Expense Date -->
                    <div class="expense-field">
                        <label>Expense Date <span>*</span></label>
                        <input
                            type="date"
                            name="expense_date"
                            value="<?= expenseEditEscape($form['expense_date']) ?>"
                            required
                        >
                    </div>

                    <!-- Category -->
                    <div class="expense-field">
                        <label>Expense Category <span>*</span></label>
                        <select name="category" required>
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
                    </div>

                    <!-- Title -->
                    <div class="expense-field full-width">
                        <label>Expense Title <span>*</span></label>
                        <input
                            type="text"
                            name="title"
                            maxlength="200"
                            placeholder="e.g. Monthly Electricity Bill"
                            value="<?= expenseEditEscape($form['title']) ?>"
                            required
                        >
                    </div>

                    <!-- Amount -->
                    <div class="expense-field">
                        <label>Amount (INR) <span>*</span></label>
                        <input
                            type="number"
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

                    <!-- Payment Method -->
                    <div class="expense-field">
                        <label>Payment Method <span>*</span></label>
                        <select name="payment_method" required>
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
                    </div>

                    <!-- Reference -->
                    <div class="expense-field">
                        <label>Reference Number</label>
                        <input
                            type="text"
                            name="reference_no"
                            maxlength="100"
                            placeholder="e.g. ELEC-DEC-2026"
                            value="<?= expenseEditEscape($form['reference_no']) ?>"
                        >
                    </div>

                    <!-- Status -->
                    <div class="expense-field">
                        <label>Payment Status <span>*</span></label>
                        <select name="status" required>
                            <?php foreach ($statuses as $key => $label): ?>
                                <option
                                    value="<?= expenseEditEscape($key) ?>"
                                    <?= $form['status'] === $key ? 'selected' : '' ?>
                                >
                                    <?= expenseEditEscape($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Description -->
                    <div class="expense-field full-width">
                        <label>Expense Description</label>
                        <textarea
                            name="description"
                            maxlength="5000"
                            placeholder="Write additional details about this expense..."
                        ><?= expenseEditEscape($form['description']) ?></textarea>
                        <small>Provide details to maintain accurate hotel expense records.</small>
                    </div>

                </div>

                <div class="expense-form-actions">

                    <a href="index.php" class="expense-btn expense-btn-cancel">
                        Cancel
                    </a>

                    <button type="submit" class="expense-btn expense-btn-save">
                        Save Changes &nbsp; &#8594;
                    </button>

                </div>

            </form>

        </div>

        <!-- Information Panel -->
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

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
