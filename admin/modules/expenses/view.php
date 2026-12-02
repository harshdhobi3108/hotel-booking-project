
<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

hotelLuxRequirePermission('expenses');

date_default_timezone_set('Asia/Kolkata');

/* -------------------------------------------------
   Helpers
------------------------------------------------- */

if (!function_exists('expenseViewEscape')) {
    function expenseViewEscape($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('expenseViewMoney')) {
    function expenseViewMoney($amount): string
    {
        return '₹' . number_format((float)$amount, 2);
    }
}

if (!function_exists('expenseViewDate')) {
    function expenseViewDate($date, string $format = 'd M Y'): string
    {
        if (empty($date)) {
            return '—';
        }

        $timestamp = strtotime($date);

        return $timestamp ? date($format, $timestamp) : '—';
    }
}

/* -------------------------------------------------
   Validate expense ID
------------------------------------------------- */

$expenseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$expenseId || $expenseId < 1) {
    header('Location: index.php');
    exit;
}

/* -------------------------------------------------
   Fetch expense
------------------------------------------------- */

$sql = "
    SELECT
        e.id,
        e.expense_date,
        e.category,
        e.title,
        e.description,
        e.amount,
        e.payment_method,
        e.reference_no,
        e.status,
        e.recorded_by,
        e.created_at,
        e.updated_at,
        a.name AS recorder_name
    FROM expenses AS e
    LEFT JOIN admins AS a ON e.recorded_by = a.id
    WHERE e.id = ?
    LIMIT 1
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    error_log('Expense view prepare error: ' . $conn->error);
    http_response_code(500);
    exit('Unable to load expense details.');
}

$stmt->bind_param('i', $expenseId);
$stmt->execute();

$result = $stmt->get_result();
$expense = $result->fetch_assoc();

$stmt->close();

/* -------------------------------------------------
   Shared admin layout
------------------------------------------------- */

require_once __DIR__ . '/../../includes/header.php';

/* -------------------------------------------------
   Missing record
------------------------------------------------- */

if (!$expense):
?>

<div class="expense-detail-page">
    <div class="expense-empty-state">
        <div class="empty-icon">!</div>
        <h2>Expense Not Found</h2>
        <p>The expense record may have been deleted or the requested ID is invalid.</p>
        <a href="index.php" class="expense-btn expense-btn-primary">
            <span>←</span> Back to Expenses
        </a>
    </div>
</div>

<?php
else:

$isPaid = strtolower((string)$expense['status']) === 'paid';
$canEdit = function_exists('hotelLuxCanAccess')
    && hotelLuxCanAccess('expenses_manage');

$statusLabel = $isPaid ? 'Paid' : 'Pending';

$paymentMethod = !empty($expense['payment_method'])
    ? ucwords(str_replace('_', ' ', $expense['payment_method']))
    : 'Not specified';

$recorderName = !empty($expense['recorder_name'])
    ? $expense['recorder_name']
    : 'System / Unknown';

$description = trim((string)($expense['description'] ?? ''));

$createdAt = expenseViewDate($expense['created_at'], 'd M Y, h:i A');
$updatedAt = expenseViewDate($expense['updated_at'], 'd M Y, h:i A');
?>

<style>
/* =========================================
   HOTEL LUX — PREMIUM EXPENSE DETAIL
========================================= */

.expense-detail-page {
    --expense-primary: #6254d9;
    --expense-primary-dark: #493bb8;
    --expense-ink: #172033;
    --expense-muted: #778198;
    --expense-border: #e9ebf2;
    --expense-surface: #ffffff;

    width: 100%;
    max-width: 1500px;
    margin: 0 auto;
    padding: 26px 28px 42px;
    color: var(--expense-ink);
    font-family: inherit;
}

.expense-detail-page *,
.expense-detail-page *::before,
.expense-detail-page *::after {
    box-sizing: border-box;
}

.expense-detail-page a {
    text-decoration: none;
}

/* Page heading */

.expense-page-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 25px;
}

.expense-heading-content {
    min-width: 0;
}

.expense-heading-content h1 {
    margin: 0;
    color: #172033;
    font-size: 25px;
    font-weight: 750;
    letter-spacing: -0.7px;
}

.expense-heading-content p {
    margin: 7px 0 0;
    color: #8991a4;
    font-size: 13px;
}

.expense-heading-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.expense-btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 9px;
    min-height: 42px;
    padding: 0 17px;
    border: 1px solid transparent;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 650;
    transition: all .2s ease;
    cursor: pointer;
}

.expense-btn-back {
    background: #fff;
    border-color: #e5e7ef;
    color: #4b5568;
}

.expense-btn-back:hover {
    background: #f7f7fb;
    border-color: #d6d8e4;
    color: #252d40;
}

.expense-btn-primary {
    color: #fff;
    background: linear-gradient(135deg, #7062e8, #5545c7);
    box-shadow: 0 5px 14px rgba(98, 84, 217, .19);
}

.expense-btn-primary:hover {
    color: #fff;
    transform: translateY(-1px);
    box-shadow: 0 8px 18px rgba(98, 84, 217, .25);
}

/* Hero card */

.expense-hero {
    position: relative;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 25px;
    overflow: hidden;
    min-height: 205px;
    padding: 31px 35px;
    margin-bottom: 23px;
    border-radius: 18px;
    color: #fff;
    background:
        radial-gradient(circle at 85% 15%, rgba(255,255,255,.16), transparent 28%),
        radial-gradient(circle at 65% 110%, rgba(157,144,255,.22), transparent 35%),
        linear-gradient(120deg, #211d49 0%, #39316e 52%, #5146a5 100%);
    box-shadow: 0 12px 30px rgba(37, 31, 88, .13);
}

.expense-hero::after {
    content: "";
    position: absolute;
    width: 240px;
    height: 240px;
    right: 90px;
    top: -145px;
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 50%;
    box-shadow:
        0 0 0 25px rgba(255,255,255,.025),
        0 0 0 55px rgba(255,255,255,.02);
    pointer-events: none;
}

.expense-hero-main,
.expense-hero-side {
    position: relative;
    z-index: 1;
}

.expense-hero-label {
    display: flex;
    align-items: center;
    gap: 9px;
    color: rgba(255,255,255,.7);
    font-size: 12px;
    font-weight: 650;
    letter-spacing: 1.1px;
    text-transform: uppercase;
}

.expense-hero-label span {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #b5aaff;
    box-shadow: 0 0 10px rgba(181,170,255,.8);
}

.expense-hero-amount {
    margin: 15px 0 12px;
    color: #fff;
    font-size: clamp(30px, 4vw, 43px);
    font-weight: 800;
    letter-spacing: -1.5px;
    line-height: 1.1;
    overflow-wrap: anywhere;
}

.expense-hero-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 9px;
    color: rgba(255,255,255,.72);
    font-size: 12px;
}

.expense-hero-meta .meta-divider {
    width: 3px;
    height: 3px;
    border-radius: 50%;
    background: rgba(255,255,255,.55);
}

.expense-status {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 15px;
    border-radius: 30px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.expense-status.paid {
    color: #d5ffe9;
    border: 1px solid rgba(117, 235, 176, .27);
    background: rgba(30, 183, 112, .17);
}

.expense-status.pending {
    color: #ffedc1;
    border: 1px solid rgba(255, 214, 120, .28);
    background: rgba(222, 157, 34, .18);
}

.expense-status-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
}

/* Main layout */

.expense-content-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.65fr) minmax(280px, .85fr);
    align-items: start;
    gap: 22px;
}

.expense-main-column,
.expense-side-column {
    display: grid;
    gap: 22px;
    min-width: 0;
}

.expense-card {
    overflow: hidden;
    border: 1px solid var(--expense-border);
    border-radius: 15px;
    background: var(--expense-surface);
    box-shadow: 0 4px 15px rgba(25, 35, 65, .035);
}

.expense-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 19px 22px;
    border-bottom: 1px solid #f0f1f5;
}

.expense-card-title {
    display: flex;
    align-items: center;
    gap: 11px;
    margin: 0;
    color: #202a3d;
    font-size: 14px;
    font-weight: 750;
}

.expense-card-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 10px;
    color: #6658d6;
    background: #f0eeff;
    font-size: 15px;
    font-weight: 750;
}

.expense-card-content {
    padding: 22px;
}

/* Detail fields */

.expense-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    column-gap: 25px;
    row-gap: 25px;
}

.expense-info-item {
    min-width: 0;
}

.expense-info-item.full {
    grid-column: 1 / -1;
}

.expense-info-label {
    display: block;
    margin-bottom: 8px;
    color: #9299aa;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: .85px;
    text-transform: uppercase;
}

.expense-info-value {
    color: #283247;
    font-size: 13px;
    font-weight: 650;
    line-height: 1.55;
    overflow-wrap: anywhere;
}

.expense-info-value.subtle {
    color: #69748a;
    font-weight: 550;
}

.expense-reference {
    display: inline-flex;
    padding: 5px 9px;
    border: 1px solid #e9e8f5;
    border-radius: 6px;
    color: #5c50bf;
    background: #f8f7ff;
    font-family: monospace;
    font-size: 12px;
    font-weight: 650;
}

/* Description */

.expense-description {
    padding: 17px;
    border: 1px solid #ececf4;
    border-radius: 10px;
    color: #667187;
    background: #fafaff;
    font-size: 13px;
    line-height: 1.8;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.expense-no-description {
    color: #a0a6b5;
    font-size: 13px;
    font-style: italic;
}

/* Right column */

.expense-side-stat {
    padding: 21px;
}

.expense-side-stat-label {
    color: #9299aa;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: .8px;
    text-transform: uppercase;
}

.expense-side-stat-value {
    margin-top: 10px;
    color: #283247;
    font-size: 20px;
    font-weight: 750;
    letter-spacing: -.5px;
    overflow-wrap: anywhere;
}

.expense-side-stat-note {
    margin-top: 7px;
    color: #9299aa;
    font-size: 11px;
}

.expense-side-divider {
    height: 1px;
    margin: 0 21px;
    background: #f0f1f5;
}

/* Audit information */

.expense-audit-list {
    display: grid;
    gap: 20px;
}

.expense-audit-item {
    display: flex;
    gap: 12px;
    align-items: flex-start;
}

.expense-audit-marker {
    display: flex;
    justify-content: center;
    align-items: center;
    flex: 0 0 30px;
    width: 30px;
    height: 30px;
    border-radius: 9px;
    color: #6254d9;
    background: #f0eeff;
    font-size: 12px;
    font-weight: 750;
}

.expense-audit-text {
    min-width: 0;
}

.expense-audit-title {
    color: #354057;
    font-size: 12px;
    font-weight: 700;
}

.expense-audit-date {
    margin-top: 5px;
    color: #8b93a5;
    font-size: 11px;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

/* Empty state */

.expense-empty-state {
    max-width: 560px;
    margin: 65px auto;
    padding: 45px 25px;
    border: 1px solid #e9ebf2;
    border-radius: 16px;
    background: #fff;
    text-align: center;
    box-shadow: 0 8px 25px rgba(25,35,65,.05);
}

.expense-empty-state .empty-icon {
    display: flex;
    justify-content: center;
    align-items: center;
    width: 55px;
    height: 55px;
    margin: 0 auto 18px;
    border-radius: 16px;
    color: #6658d6;
    background: #f0eeff;
    font-size: 24px;
    font-weight: 800;
}

.expense-empty-state h2 {
    margin: 0;
    color: #202a3d;
    font-size: 20px;
}

.expense-empty-state p {
    margin: 10px 0 22px;
    color: #8991a4;
    font-size: 13px;
    line-height: 1.7;
}

/* Responsive */

@media (max-width: 1050px) {
    .expense-content-grid {
        grid-template-columns: minmax(0, 1.3fr) minmax(250px, .8fr);
    }

    .expense-detail-page {
        padding: 22px 20px 35px;
    }
}

@media (max-width: 800px) {
    .expense-content-grid {
        grid-template-columns: 1fr;
    }

    .expense-side-column {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .expense-side-column .expense-card:last-child {
        grid-column: 1 / -1;
    }
}

@media (max-width: 600px) {
    .expense-detail-page {
        padding: 18px 13px 30px;
    }

    .expense-page-heading {
        align-items: flex-start;
        flex-direction: column;
        gap: 15px;
    }

    .expense-heading-content h1 {
        font-size: 22px;
    }

    .expense-heading-actions {
        width: 100%;
    }

    .expense-heading-actions .expense-btn {
        flex: 1;
        padding: 0 11px;
    }

    .expense-hero {
        min-height: 180px;
        align-items: flex-start;
        flex-direction: column;
        padding: 25px 22px;
        gap: 17px;
    }

    .expense-hero-amount {
        font-size: 34px;
    }

    .expense-card-header {
        padding: 16px;
    }

    .expense-card-content {
        padding: 18px 16px;
    }

    .expense-info-grid {
        column-gap: 14px;
        row-gap: 21px;
    }

    .expense-side-column {
        grid-template-columns: 1fr;
    }

    .expense-side-column .expense-card:last-child {
        grid-column: auto;
    }
}

@media (max-width: 380px) {
    .expense-info-grid {
        grid-template-columns: 1fr;
    }

    .expense-info-item.full {
        grid-column: auto;
    }
}

/* Print */

@media print {
    .expense-detail-page {
        max-width: none;
        padding: 0;
    }

    .expense-heading-actions {
        display: none !important;
    }

    .expense-hero {
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
        box-shadow: none;
    }

    .expense-card {
        break-inside: avoid;
        box-shadow: none;
    }

    body {
        background: #fff !important;
    }
}
</style>

<div class="expense-detail-page">

    <!-- Page heading: breadcrumb intentionally removed -->
    <div class="expense-page-heading">

        <div class="expense-heading-content">
            <h1>Expense Overview</h1>
            <p>Review the financial record, payment information and audit details.</p>
        </div>

        <div class="expense-heading-actions">

            <a href="index.php" class="expense-btn expense-btn-back">
                <span>←</span>
                Back to Expenses
            </a>

            <?php if ($canEdit): ?>
                <a
                    href="edit.php?id=<?= (int)$expense['id'] ?>"
                    class="expense-btn expense-btn-primary"
                >
                    <span>✎</span>
                    Edit Expense
                </a>
            <?php endif; ?>

        </div>
    </div>

    <!-- Financial hero -->
    <section class="expense-hero">

        <div class="expense-hero-main">

            <div class="expense-hero-label">
                <span></span>
                Total Expense Amount
            </div>

            <div class="expense-hero-amount">
                <?= expenseViewEscape(expenseViewMoney($expense['amount'])) ?>
            </div>

            <div class="expense-hero-meta">
                <span><?= expenseViewEscape($expense['title']) ?></span>
                <span class="meta-divider"></span>
                <span><?= expenseViewEscape($expense['category']) ?></span>
                <span class="meta-divider"></span>
                <span>Record #<?= (int)$expense['id'] ?></span>
            </div>

        </div>

        <div class="expense-hero-side">
            <div class="expense-status <?= $isPaid ? 'paid' : 'pending' ?>">
                <span class="expense-status-dot"></span>
                <?= expenseViewEscape($statusLabel) ?>
            </div>
        </div>

    </section>

    <!-- Details layout -->
    <div class="expense-content-grid">

        <div class="expense-main-column">

            <!-- General information -->
            <section class="expense-card">

                <div class="expense-card-header">
                    <h2 class="expense-card-title">
                        <span class="expense-card-icon">▤</span>
                        General Information
                    </h2>
                </div>

                <div class="expense-card-content">

                    <div class="expense-info-grid">

                        <div class="expense-info-item">
                            <span class="expense-info-label">Expense Title</span>
                            <div class="expense-info-value">
                                <?= expenseViewEscape($expense['title']) ?>
                            </div>
                        </div>

                        <div class="expense-info-item">
                            <span class="expense-info-label">Category</span>
                            <div class="expense-info-value">
                                <?= expenseViewEscape($expense['category']) ?>
                            </div>
                        </div>

                        <div class="expense-info-item">
                            <span class="expense-info-label">Expense Date</span>
                            <div class="expense-info-value">
                                <?= expenseViewEscape(expenseViewDate($expense['expense_date'])) ?>
                            </div>
                        </div>

                        <div class="expense-info-item">
                            <span class="expense-info-label">Payment Status</span>
                            <div class="expense-info-value">
                                <?= expenseViewEscape($statusLabel) ?>
                            </div>
                        </div>

                        <div class="expense-info-item full">
                            <span class="expense-info-label">Description</span>

                            <?php if ($description !== ''): ?>
                                <div class="expense-description"><?= expenseViewEscape($description) ?></div>
                            <?php else: ?>
                                <div class="expense-no-description">
                                    No additional description was provided for this expense.
                                </div>
                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            </section>

            <!-- Payment information -->
            <section class="expense-card">

                <div class="expense-card-header">
                    <h2 class="expense-card-title">
                        <span class="expense-card-icon">₹</span>
                        Payment Information
                    </h2>
                </div>

                <div class="expense-card-content">

                    <div class="expense-info-grid">

                        <div class="expense-info-item">
                            <span class="expense-info-label">Payment Method</span>
                            <div class="expense-info-value">
                                <?= expenseViewEscape($paymentMethod) ?>
                            </div>
                        </div>

                        <div class="expense-info-item">
                            <span class="expense-info-label">Payment Status</span>
                            <div class="expense-info-value">
                                <?= expenseViewEscape($statusLabel) ?>
                            </div>
                        </div>

                        <div class="expense-info-item full">
                            <span class="expense-info-label">Transaction / Reference Number</span>

                            <div class="expense-info-value">
                                <?php if (!empty($expense['reference_no'])): ?>
                                    <span class="expense-reference">
                                        <?= expenseViewEscape($expense['reference_no']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="expense-info-value subtle">
                                        No reference number recorded
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                    </div>

                </div>

            </section>

        </div>

        <!-- Sidebar information -->
        <aside class="expense-side-column">

            <!-- Amount card -->
            <section class="expense-card">

                <div class="expense-side-stat">

                    <div class="expense-side-stat-label">Recorded Amount</div>

                    <div class="expense-side-stat-value">
                        <?= expenseViewEscape(expenseViewMoney($expense['amount'])) ?>
                    </div>

                    <div class="expense-side-stat-note">
                        Expense record #<?= (int)$expense['id'] ?>
                    </div>

                </div>

                <div class="expense-side-divider"></div>

                <div class="expense-side-stat">

                    <div class="expense-side-stat-label">Recorded By</div>

                    <div class="expense-side-stat-value" style="font-size:16px;">
                        <?= expenseViewEscape($recorderName) ?>
                    </div>

                    <div class="expense-side-stat-note">
                        Staff member responsible for this entry
                    </div>

                </div>

            </section>

            <!-- Audit information -->
            <section class="expense-card">

                <div class="expense-card-header">
                    <h2 class="expense-card-title">
                        <span class="expense-card-icon">◷</span>
                        Record History
                    </h2>
                </div>

                <div class="expense-card-content">

                    <div class="expense-audit-list">

                        <div class="expense-audit-item">

                            <div class="expense-audit-marker">＋</div>

                            <div class="expense-audit-text">
                                <div class="expense-audit-title">Record Created</div>
                                <div class="expense-audit-date">
                                    <?= expenseViewEscape($createdAt) ?>
                                </div>
                            </div>

                        </div>

                        <div class="expense-audit-item">

                            <div class="expense-audit-marker">↻</div>

                            <div class="expense-audit-text">
                                <div class="expense-audit-title">Last Updated</div>
                                <div class="expense-audit-date">
                                    <?= expenseViewEscape($updatedAt) ?>
                                </div>
                            </div>

                        </div>

                    </div>

                </div>

            </section>

        </aside>

    </div>

</div>

<script>
(function () {
    // Print only the current expense record.
    // The browser's print dialog handles the final output.
    const printButton = document.querySelector('[data-expense-print]');

    if (printButton) {
        printButton.addEventListener('click', function () {
            window.print();
        });
    }
})();
</script>

<?php endif; ?>
