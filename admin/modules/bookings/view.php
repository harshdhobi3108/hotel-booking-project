
<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

/* =========================================
   HELPER FUNCTIONS
========================================= */

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function formatDate($date, $format = 'd M Y') {
    if (empty($date)) {
        return '—';
    }

    $timestamp = strtotime($date);

    return $timestamp !== false ? date($format, $timestamp) : '—';
}

function money($amount) {
    return '₹' . number_format((float)$amount, 2);
}

function getReservationStatusClass($status) {
    switch (strtolower((string)$status)) {
        case 'confirmed':
            return 'confirmed';

        case 'pending':
            return 'pending';

        case 'cancelled':
            return 'cancelled';

        default:
            return 'unknown';
    }
}

function getPaymentStatusClass($status) {
    switch (strtolower((string)$status)) {
        case 'paid':
            return 'paid';

        case 'pending':
            return 'pending';

        case 'failed':
            return 'failed';

        case 'refunded':
            return 'refunded';

        default:
            return 'unknown';
    }
}

/* =========================================
   VALIDATE BOOKING ID
========================================= */

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId <= 0) {
    header('Location: list.php');
    exit;
}

/* =========================================
   FETCH RESERVATION DETAILS
========================================= */

$sql = "
    SELECT
        o.id,
        o.user_id,
        o.user_name,
        o.email,
        o.room_id,
        o.booking_date,
        o.check_out,
        o.booking_time,
        o.amount,
        o.payment_method,
        o.booking_status,
        o.cancelled_at,
        o.created_at,
        o.refund_amount,
        r.name AS room_name,
        r.price AS room_price,
        r.location AS room_location
    FROM orders o
    LEFT JOIN rooms r ON o.room_id = r.id
    WHERE o.id = ?
    LIMIT 1
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    error_log('Reservation details query failed: ' . $conn->error);
    die('Unable to load reservation details. Please try again later.');
}

$stmt->bind_param("i", $bookingId);
$stmt->execute();

$result = $stmt->get_result();
$booking = $result->fetch_assoc();

$stmt->close();

if (!$booking) {
    header('Location: list.php');
    exit;
}

/* =========================================
   FETCH PAYMENT HISTORY
========================================= */

$payments = [];

$paymentStmt = $conn->prepare("
    SELECT
        id,
        order_id,
        user_id,
        amount,
        payment_method,
        payment_status,
        created_at
    FROM payments
    WHERE order_id = ?
    ORDER BY created_at DESC, id DESC
");

if ($paymentStmt) {
    $paymentStmt->bind_param("i", $bookingId);
    $paymentStmt->execute();

    $paymentResult = $paymentStmt->get_result();

    while ($payment = $paymentResult->fetch_assoc()) {
        $payments[] = $payment;
    }

    $paymentStmt->close();
} else {
    error_log('Payment history query failed: ' . $conn->error);
}

/* =========================================
   CALCULATE FINANCIAL SUMMARY
========================================= */

$paymentTotal = 0;
$paymentCount = count($payments);

foreach ($payments as $payment) {
    if (strtolower($payment['payment_status'] ?? '') === 'paid') {
        $paymentTotal += (float)$payment['amount'];
    }
}

$bookingAmount = (float)($booking['amount'] ?? 0);
$refundAmount = (float)($booking['refund_amount'] ?? 0);

$status = strtolower($booking['booking_status'] ?? 'pending');
$statusClass = getReservationStatusClass($status);

/* =========================================
   CALCULATE STAY DURATION
========================================= */

$numberOfNights = 0;

try {
    $checkIn = new DateTime($booking['booking_date']);
    $checkOut = new DateTime($booking['check_out']);

    if ($checkOut >= $checkIn) {
        $numberOfNights = $checkIn->diff($checkOut)->days;
    }
} catch (Exception $exception) {
    $numberOfNights = 0;
}

/* =========================================
   RESERVATION INFORMATION
========================================= */

$guestName = trim((string)($booking['user_name'] ?? ''));
$guestEmail = trim((string)($booking['email'] ?? ''));

$roomName = $booking['room_name'] ?: 'Room unavailable';
$roomLocation = $booking['room_location'] ?: 'Location not available';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        Reservation #HL-<?php echo (int)$booking['id']; ?> | HotelLux Admin
    </title>

    <!-- Font Awesome -->
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

    <!-- Google Font -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <style>

/* =========================================
   GLOBAL
========================================= */

:root {
    --navy: #172235;
    --navy-light: #26364e;
    --purple: #6556b8;
    --purple-light: #f1efff;

    --text: #263247;
    --muted: #8993a3;

    --border: #e8ecf2;
    --background: #f5f7fa;
    --white: #ffffff;

    --green: #21815a;
    --orange: #a9761e;
    --red: #bf4b4b;

    --radius: 12px;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    padding: 28px;
    background: var(--background);
    color: var(--text);
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    -webkit-font-smoothing: antialiased;
}

button,
a {
    font-family: inherit;
}

.page {
    width: 100%;
    max-width: 1450px;
    margin: 0 auto;
}

/* =========================================
   PAGE HEADER
========================================= */

.page-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.page-title-area {
    min-width: 0;
}

.breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 12px;
    color: #98a1af;
    font-size: 10px;
    font-weight: 600;
}

.breadcrumb a {
    color: #6e7b90;
    text-decoration: none;
}

.breadcrumb a:hover {
    color: var(--purple);
}

.breadcrumb i {
    font-size: 9px;
}

.page-title {
    color: var(--navy);
    font-size: 27px;
    font-weight: 800;
    letter-spacing: -0.8px;
}

.page-subtitle {
    margin-top: 8px;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.6;
}

.booking-reference {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    margin-top: 13px;
    padding: 7px 10px;
    color: var(--purple);
    background: var(--purple-light);
    border: 1px solid #e7e2ff;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: 0.3px;
}

.header-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 9px;
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 39px;
    padding: 0 14px;
    border: 1px solid transparent;
    border-radius: 7px;
    text-decoration: none;
    cursor: pointer;
    font-size: 11px;
    font-weight: 700;
    transition: all 0.2s ease;
}

.btn:hover {
    transform: translateY(-1px);
}

.btn-back {
    color: #536176;
    background: #ffffff;
    border-color: var(--border);
}

.btn-back:hover {
    background: #f8f9fc;
    border-color: #d7dce5;
}

.btn-primary {
    color: #ffffff;
    background: var(--purple);
    border-color: var(--purple);
}

.btn-primary:hover {
    background: #5546a5;
}

.btn-print {
    color: #536176;
    background: #ffffff;
    border-color: var(--border);
}

.btn-print:hover {
    color: var(--purple);
    border-color: #d8d1f3;
}

/* =========================================
   MAIN LAYOUT
========================================= */

.layout {
    display: grid;
    grid-template-columns: minmax(0, 1.7fr) minmax(290px, 0.85fr);
    gap: 20px;
    align-items: start;
}

.main-column,
.side-column {
    display: flex;
    flex-direction: column;
    gap: 19px;
    min-width: 0;
}

/* =========================================
   CARDS
========================================= */

.card {
    min-width: 0;
    padding: 22px;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius);
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 21px;
}

.card-title {
    display: flex;
    align-items: center;
    gap: 10px;
    color: var(--navy);
    font-size: 14px;
    font-weight: 750;
}

.card-title-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 31px;
    height: 31px;
    color: var(--purple);
    background: var(--purple-light);
    border-radius: 8px;
    font-size: 12px;
}

.card-subtitle {
    color: #98a1af;
    font-size: 10px;
}

/* =========================================
   GUEST INFORMATION
========================================= */

.info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 23px 20px;
}

.info-item {
    min-width: 0;
}

.info-label {
    margin-bottom: 8px;
    color: #8993a3;
    font-size: 9px;
    font-weight: 750;
    letter-spacing: 0.65px;
    text-transform: uppercase;
}

.info-value {
    color: #29364b;
    font-size: 12px;
    font-weight: 650;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.info-value.muted {
    color: #929baa;
    font-weight: 500;
}

/* =========================================
   ROOM INFORMATION
========================================= */

.room-box {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 17px;
    background: #f8f7fc;
    border: 1px solid #ebe7f7;
    border-radius: 10px;
}

.room-icon {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 45px;
    height: 45px;
    color: var(--purple);
    background: #eeeaff;
    border-radius: 10px;
    font-size: 17px;
}

.room-details {
    min-width: 0;
}

.room-name {
    margin-bottom: 5px;
    color: #26344a;
    font-size: 14px;
    font-weight: 750;
    overflow-wrap: anywhere;
}

.room-location {
    color: #8791a2;
    font-size: 10px;
    line-height: 1.5;
}

/* =========================================
   STAY DETAILS
========================================= */

.stay-heading {
    margin: 21px 0 12px;
    color: #8490a1;
    font-size: 9px;
    font-weight: 750;
    letter-spacing: 0.6px;
    text-transform: uppercase;
}

.stay-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
}

.stay-item {
    min-width: 0;
    padding: 14px;
    background: #fafbfc;
    border: 1px solid #edf0f4;
    border-radius: 8px;
}

.stay-item-label {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 9px;
    color: #929baa;
    font-size: 9px;
    font-weight: 650;
}

.stay-item-label i {
    color: var(--purple);
    font-size: 10px;
}

.stay-item-value {
    color: #29364b;
    font-size: 12px;
    font-weight: 750;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.additional-details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
    margin-top: 20px;
    padding-top: 19px;
    border-top: 1px solid #edf0f4;
}

/* =========================================
   STATUS
========================================= */

.status-card-content {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 15px;
    background: #fafbfc;
    border: 1px solid #edf0f4;
    border-radius: 9px;
}

.status-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 39px;
    height: 39px;
    border-radius: 9px;
    font-size: 15px;
}

.status-icon.confirmed {
    color: var(--green);
    background: #eaf7ef;
}

.status-icon.pending {
    color: var(--orange);
    background: #fff5e2;
}

.status-icon.cancelled {
    color: var(--red);
    background: #fff0f0;
}

.status-icon.unknown {
    color: #697587;
    background: #eef0f4;
}

.status-content {
    min-width: 0;
}

.status-label {
    margin-bottom: 5px;
    color: #929baa;
    font-size: 9px;
    font-weight: 650;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 9px;
    border-radius: 5px;
    font-size: 9px;
    font-weight: 750;
    text-transform: capitalize;
}

.status-badge::before {
    content: "";
    width: 6px;
    height: 6px;
    background: currentColor;
    border-radius: 50%;
}

.status-badge.confirmed {
    color: #21815a;
    background: #eaf7ef;
}

.status-badge.pending {
    color: #a9761e;
    background: #fff5e2;
}

.status-badge.cancelled {
    color: #bf4b4b;
    background: #fff0f0;
}

.status-badge.unknown {
    color: #697587;
    background: #eef0f4;
}

.status-meta {
    display: flex;
    flex-direction: column;
    gap: 16px;
    margin-top: 21px;
}

/* =========================================
   FINANCIAL SUMMARY
========================================= */

.amount-card {
    padding: 19px;
    color: #ffffff;
    background: #202c42;
    border: 1px solid #202c42;
    border-radius: 10px;
}

.amount-card-label {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #c2cbd9;
    font-size: 10px;
    font-weight: 600;
}

.amount-card-label i {
    color: #b6aaff;
}

.amount-card-value {
    margin-top: 11px;
    font-size: 27px;
    font-weight: 800;
    letter-spacing: -0.8px;
    overflow-wrap: anywhere;
}

.amount-card-caption {
    margin-top: 7px;
    color: #aeb8c8;
    font-size: 9px;
}

.financial-list {
    margin-top: 14px;
}

.amount-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    padding: 13px 0;
    border-bottom: 1px solid #edf0f4;
    font-size: 10px;
}

.amount-row:last-child {
    border-bottom: none;
}

.amount-row-label {
    color: #8993a3;
    line-height: 1.5;
}

.amount-row-value {
    color: #29364b;
    font-size: 10px;
    font-weight: 750;
    text-align: right;
    overflow-wrap: anywhere;
}

.amount-row-value.positive {
    color: var(--green);
}

.amount-row-value.refund {
    color: var(--red);
}

/* =========================================
   PAYMENT HISTORY
========================================= */

.payment-count {
    padding: 6px 9px;
    color: var(--purple);
    background: var(--purple-light);
    border-radius: 6px;
    font-size: 9px;
    font-weight: 750;
    white-space: nowrap;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

.payment-table {
    width: 100%;
    min-width: 560px;
    border-collapse: collapse;
}

.payment-table thead th {
    padding: 12px 13px;
    color: #8590a1;
    background: #f8f9fb;
    border-bottom: 1px solid #e9edf2;
    text-align: left;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-size: 9px;
    font-weight: 750;
    white-space: nowrap;
}

.payment-table tbody td {
    padding: 14px 13px;
    color: #536176;
    border-bottom: 1px solid #edf0f4;
    font-size: 10px;
    white-space: nowrap;
}

.payment-table tbody tr:last-child td {
    border-bottom: none;
}

.payment-table tbody tr:hover {
    background: #fafaff;
}

.payment-id {
    color: var(--purple);
    font-weight: 750;
}

.payment-amount {
    color: #28364b;
    font-weight: 750;
}

.payment-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 8px;
    border-radius: 5px;
    font-size: 9px;
    font-weight: 750;
    text-transform: capitalize;
}

.payment-badge::before {
    content: "";
    width: 5px;
    height: 5px;
    background: currentColor;
    border-radius: 50%;
}

.payment-badge.paid {
    color: #21815a;
    background: #eaf7ef;
}

.payment-badge.pending {
    color: #a9761e;
    background: #fff5e2;
}

.payment-badge.failed {
    color: #bf4b4b;
    background: #fff0f0;
}

.payment-badge.refunded {
    color: #6655b4;
    background: #f1efff;
}

.payment-badge.unknown {
    color: #697587;
    background: #eef0f4;
}

/* =========================================
   EMPTY PAYMENT HISTORY
========================================= */

.empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 34px 15px;
    text-align: center;
}

.empty-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 45px;
    height: 45px;
    margin-bottom: 12px;
    color: #8172c9;
    background: #f2efff;
    border-radius: 11px;
    font-size: 16px;
}

.empty-state h3 {
    margin-bottom: 6px;
    color: #354258;
    font-size: 12px;
    font-weight: 750;
}

.empty-state p {
    color: #929baa;
    font-size: 10px;
    line-height: 1.6;
}

/* =========================================
   CANCELLATION INFORMATION
========================================= */

.cancel-box {
    padding: 16px;
    background: #fff6f6;
    border: 1px solid #f6dddd;
    border-radius: 9px;
}

.cancel-box-heading {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 9px;
    color: #b84242;
    font-size: 11px;
    font-weight: 750;
}

.cancel-box p {
    color: #8d6666;
    font-size: 10px;
    line-height: 1.7;
}

/* =========================================
   FOOTER
========================================= */

.page-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-top: 22px;
    padding: 14px 0;
    border-top: 1px solid #e7ebf1;
    color: #99a2af;
    font-size: 9px;
}

/* =========================================
   RESPONSIVE
========================================= */

@media (max-width: 1050px) {
    .layout {
        grid-template-columns: minmax(0, 1.4fr) minmax(260px, 0.9fr);
        gap: 15px;
    }

    .card {
        padding: 18px;
    }
}

@media (max-width: 850px) {
    body {
        padding: 20px;
    }

    .layout {
        grid-template-columns: 1fr;
    }

    .side-column {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        align-items: start;
    }
}

@media (max-width: 600px) {
    body {
        padding: 13px;
    }

    .page-title {
        font-size: 22px;
    }

    .page-header {
        gap: 15px;
    }

    .header-actions {
        width: 100%;
    }

    .header-actions .btn {
        flex: 1;
        padding: 0 9px;
        font-size: 10px;
    }

    .card {
        padding: 16px;
    }

    .info-grid {
        gap: 18px 12px;
    }

    .stay-grid {
        grid-template-columns: 1fr;
    }

    .stay-item {
        padding: 12px;
    }

    .side-column {
        display: flex;
    }

    .amount-card-value {
        font-size: 24px;
    }

    .page-footer {
        flex-direction: column;
        align-items: flex-start;
    }
}

@media (max-width: 370px) {
    .additional-details {
        grid-template-columns: 1fr;
    }

    .header-actions {
        flex-wrap: wrap;
    }
}

/* =========================================
   PRINT
========================================= */

@media print {

    @page {
        size: A4;
        margin: 12mm;
    }

    body {
        padding: 0;
        background: #ffffff;
        color: #222222;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .page {
        max-width: none;
    }

    .header-actions,
    .breadcrumb {
        display: none !important;
    }

    .page-header {
        margin-bottom: 15px;
    }

    .layout {
        grid-template-columns: 1.5fr 0.9fr;
        gap: 12px;
    }

    .main-column,
    .side-column {
        gap: 12px;
    }

    .card {
        padding: 14px;
        box-shadow: none;
        break-inside: avoid;
    }

    .payment-table {
        min-width: 0;
    }

    .payment-table th,
    .payment-table td {
        padding: 8px 6px;
        font-size: 8px;
    }

    .page-footer {
        margin-top: 12px;
    }
}

    </style>

</head>

<body>

<div class="page">

    <!-- =====================================
         PAGE HEADER
    ====================================== -->

    <header class="page-header">

        <div class="page-title-area">

            <div class="breadcrumb">
                <a href="../../dashboard.php">Dashboard</a>
                <i class="fa-solid fa-chevron-right"></i>
                <a href="list.php">Reservations</a>
                <i class="fa-solid fa-chevron-right"></i>
                <span>Details</span>
            </div>

            <h1 class="page-title">
                Reservation Details
            </h1>

            <p class="page-subtitle">
                Review guest information, accommodation details and payment records.
            </p>

            <div class="booking-reference">
                <i class="fa-solid fa-hashtag"></i>
                HL-<?php echo (int)$booking['id']; ?>
            </div>

        </div>

        <div class="header-actions">

            <a href="list.php" class="btn btn-back">
                <i class="fa-solid fa-arrow-left"></i>
                Back
            </a>

            <?php if ($status === 'confirmed'): ?>

                <a
                    href="edit.php?id=<?php echo (int)$booking['id']; ?>"
                    class="btn btn-primary"
                >
                    <i class="fa-solid fa-pen-to-square"></i>
                    Edit Reservation
                </a>

            <?php endif; ?>

            <button
                type="button"
                onclick="window.print()"
                class="btn btn-print"
            >
                <i class="fa-solid fa-print"></i>
                Print
            </button>

        </div>

    </header>

    <!-- =====================================
         MAIN CONTENT
    ====================================== -->

    <div class="layout">

        <main class="main-column">

            <!-- GUEST INFORMATION -->

            <section class="card">

                <div class="card-header">

                    <h2 class="card-title">
                        <span class="card-title-icon">
                            <i class="fa-solid fa-user"></i>
                        </span>
                        Guest Information
                    </h2>

                    <span class="card-subtitle">
                        Customer profile
                    </span>

                </div>

                <div class="info-grid">

                    <div class="info-item">

                        <div class="info-label">
                            Guest Name
                        </div>

                        <div class="info-value">
                            <?php echo e($guestName ?: 'Not available'); ?>
                        </div>

                    </div>

                    <div class="info-item">

                        <div class="info-label">
                            Customer ID
                        </div>

                        <div class="info-value">
                            #<?php echo (int)$booking['user_id']; ?>
                        </div>

                    </div>

                    <div class="info-item">

                        <div class="info-label">
                            Email Address
                        </div>

                        <div class="info-value">
                            <?php echo e($guestEmail ?: 'Not available'); ?>
                        </div>

                    </div>

                    <div class="info-item">

                        <div class="info-label">
                            Reservation Reference
                        </div>

                        <div class="info-value">
                            HL-<?php echo (int)$booking['id']; ?>
                        </div>

                    </div>

                </div>

            </section>

            <!-- ROOM AND STAY DETAILS -->

            <section class="card">

                <div class="card-header">

                    <h2 class="card-title">
                        <span class="card-title-icon">
                            <i class="fa-solid fa-bed"></i>
                        </span>
                        Room & Stay Details
                    </h2>

                    <span class="card-subtitle">
                        Accommodation information
                    </span>

                </div>

                <div class="room-box">

                    <div class="room-icon">
                        <i class="fa-solid fa-hotel"></i>
                    </div>

                    <div class="room-details">

                        <div class="room-name">
                            <?php echo e($roomName); ?>
                        </div>

                        <div class="room-location">
                            <i class="fa-solid fa-location-dot"></i>
                            <?php echo e($roomLocation); ?>
                            &nbsp;·&nbsp;
                            Room ID: <?php echo (int)$booking['room_id']; ?>
                        </div>

                    </div>

                </div>

                <div class="stay-heading">
                    Stay Schedule
                </div>

                <div class="stay-grid">

                    <div class="stay-item">

                        <div class="stay-item-label">
                            <i class="fa-solid fa-calendar-arrow-up"></i>
                            Check-in
                        </div>

                        <div class="stay-item-value">
                            <?php echo e(formatDate($booking['booking_date'])); ?>
                        </div>

                    </div>

                    <div class="stay-item">

                        <div class="stay-item-label">
                            <i class="fa-solid fa-calendar-arrow-down"></i>
                            Check-out
                        </div>

                        <div class="stay-item-value">
                            <?php echo e(formatDate($booking['check_out'])); ?>
                        </div>

                    </div>

                    <div class="stay-item">

                        <div class="stay-item-label">
                            <i class="fa-solid fa-moon"></i>
                            Duration
                        </div>

                        <div class="stay-item-value">
                            <?php echo (int)$numberOfNights; ?>
                            <?php echo $numberOfNights === 1 ? 'Night' : 'Nights'; ?>
                        </div>

                    </div>

                </div>

                <div class="additional-details">

                    <div class="info-item">

                        <div class="info-label">
                            Booking Time
                        </div>

                        <div class="info-value">
                            <?php echo e($booking['booking_time'] ?: '—'); ?>
                        </div>

                    </div>

                    <div class="info-item">

                        <div class="info-label">
                            Room Price
                        </div>

                        <div class="info-value">
                            <?php echo e(money($booking['room_price'])); ?>
                        </div>

                    </div>

                </div>

            </section>

            <!-- PAYMENT HISTORY -->

            <section class="card">

                <div class="card-header">

                    <h2 class="card-title">
                        <span class="card-title-icon">
                            <i class="fa-solid fa-credit-card"></i>
                        </span>
                        Payment History
                    </h2>

                    <span class="payment-count">
                        <?php echo number_format($paymentCount); ?>
                        Records
                    </span>

                </div>

                <?php if (!empty($payments)): ?>

                    <div class="table-wrap">

                        <table class="payment-table">

                            <thead>
                                <tr>
                                    <th>Payment ID</th>
                                    <th>Payment Method</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Transaction Date</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($payments as $payment): ?>

                                    <?php
                                    $paymentStatus = strtolower(
                                        $payment['payment_status'] ?? ''
                                    );

                                    $paymentClass = getPaymentStatusClass($paymentStatus);
                                    ?>

                                    <tr>

                                        <td>
                                            <span class="payment-id">
                                                #<?php echo (int)$payment['id']; ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?php echo e($payment['payment_method'] ?: '—'); ?>
                                        </td>

                                        <td>
                                            <span class="payment-amount">
                                                <?php echo e(money($payment['amount'])); ?>
                                            </span>
                                        </td>

                                        <td>

                                            <span class="payment-badge <?php echo e($paymentClass); ?>">
                                                <?php echo e($paymentStatus ?: 'Unknown'); ?>
                                            </span>

                                        </td>

                                        <td>
                                            <?php echo e(formatDate(
                                                $payment['created_at'],
                                                'd M Y, h:i A'
                                            )); ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <div class="empty-state">

                        <div class="empty-icon">
                            <i class="fa-solid fa-receipt"></i>
                        </div>

                        <h3>No Payment Records</h3>

                        <p>
                            No payment transactions are available for this reservation.
                        </p>

                    </div>

                <?php endif; ?>

            </section>

        </main>

        <!-- =====================================
             SIDEBAR INFORMATION
        ====================================== -->

        <aside class="side-column">

            <!-- RESERVATION STATUS -->

            <section class="card">

                <div class="card-header">

                    <h2 class="card-title">
                        <span class="card-title-icon">
                            <i class="fa-solid fa-clipboard-check"></i>
                        </span>
                        Reservation Status
                    </h2>

                </div>

                <div class="status-card-content">

                    <div class="status-icon <?php echo e($statusClass); ?>">

                        <?php if ($status === 'confirmed'): ?>
                            <i class="fa-solid fa-check"></i>

                        <?php elseif ($status === 'cancelled'): ?>
                            <i class="fa-solid fa-xmark"></i>

                        <?php elseif ($status === 'pending'): ?>
                            <i class="fa-solid fa-clock"></i>

                        <?php else: ?>
                            <i class="fa-solid fa-circle-info"></i>
                        <?php endif; ?>

                    </div>

                    <div class="status-content">

                        <div class="status-label">
                            Current Status
                        </div>

                        <span class="status-badge <?php echo e($statusClass); ?>">
                            <?php echo e($status); ?>
                        </span>

                    </div>

                </div>

                <div class="status-meta">

                    <div class="info-item">

                        <div class="info-label">
                            Reservation Created
                        </div>

                        <div class="info-value">
                            <?php echo e(formatDate(
                                $booking['created_at'],
                                'd M Y, h:i A'
                            )); ?>
                        </div>

                    </div>

                    <?php if (!empty($booking['cancelled_at'])): ?>

                        <div class="info-item">

                            <div class="info-label">
                                Cancellation Date
                            </div>

                            <div class="info-value">
                                <?php echo e(formatDate(
                                    $booking['cancelled_at'],
                                    'd M Y, h:i A'
                                )); ?>
                            </div>

                        </div>

                    <?php endif; ?>

                </div>

            </section>

            <!-- FINANCIAL SUMMARY -->

            <section class="card">

                <div class="card-header">

                    <h2 class="card-title">
                        <span class="card-title-icon">
                            <i class="fa-solid fa-wallet"></i>
                        </span>
                        Financial Summary
                    </h2>

                </div>

                <div class="amount-card">

                    <div class="amount-card-label">
                        <i class="fa-solid fa-indian-rupee-sign"></i>
                        Reservation Amount
                    </div>

                    <div class="amount-card-value">
                        <?php echo e(money($bookingAmount)); ?>
                    </div>

                    <div class="amount-card-caption">
                        Total amount recorded for this reservation
                    </div>

                </div>

                <div class="financial-list">

                    <div class="amount-row">

                        <span class="amount-row-label">
                            Booking Amount
                        </span>

                        <strong class="amount-row-value">
                            <?php echo e(money($bookingAmount)); ?>
                        </strong>

                    </div>

                    <div class="amount-row">

                        <span class="amount-row-label">
                            Successfully Paid
                        </span>

                        <strong class="amount-row-value positive">
                            <?php echo e(money($paymentTotal)); ?>
                        </strong>

                    </div>

                    <div class="amount-row">

                        <span class="amount-row-label">
                            Refund Amount
                        </span>

                        <strong class="amount-row-value refund">
                            <?php echo e(money($refundAmount)); ?>
                        </strong>

                    </div>

                    <div class="amount-row">

                        <span class="amount-row-label">
                            Payment Method
                        </span>

                        <strong class="amount-row-value">
                            <?php echo e($booking['payment_method'] ?: '—'); ?>
                        </strong>

                    </div>

                </div>

            </section>

            <!-- CANCELLATION INFORMATION -->

            <?php if ($status === 'cancelled'): ?>

                <section class="card">

                    <div class="cancel-box">

                        <div class="cancel-box-heading">
                            <i class="fa-solid fa-circle-exclamation"></i>
                            Reservation Cancelled
                        </div>

                        <p>
                            This reservation has been cancelled.
                            The payment and refund amounts shown here
                            reflect the records currently stored in the system.
                            Cancellation does not itself confirm that a refund
                            has been processed.
                        </p>

                    </div>

                </section>

            <?php endif; ?>

        </aside>

    </div>

    <!-- FOOTER -->

    <footer class="page-footer">

        <span>
            HotelLux Administration
        </span>

        <span>
            Reservation Reference: HL-<?php echo (int)$booking['id']; ?>
        </span>

    </footer>

</div>

</body>
</html>
