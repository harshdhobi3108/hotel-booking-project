<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HotelLux Restaurant - Payment Receipt
|--------------------------------------------------------------------------
| File: restaurant/admin/receipt.php
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../admin/includes/auth_check.php';

if (!function_exists('hotelLuxRequirePermission')) {
    http_response_code(403);
    exit('Access denied.');
}

hotelLuxRequirePermission('restaurant_payments');

if (!defined('HOTELLUX_RESTAURANT_ACCESS')) {
    define('HOTELLUX_RESTAURANT_ACCESS', true);
}

require_once __DIR__ . '/../config/restaurant_config.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit('Database connection unavailable.');
}

$paymentId = filter_input(
    INPUT_GET,
    'payment_id',
    FILTER_VALIDATE_INT
);

if (!$paymentId || $paymentId <= 0) {
    http_response_code(400);
    exit('Invalid payment reference.');
}

$stmt = $conn->prepare("
    SELECT
        p.id AS payment_id,
        p.amount,
        p.payment_method,
        p.payment_status,
        p.transaction_reference,
        p.created_at,

        o.id AS order_id,
        o.order_number,
        o.customer_name,
        o.customer_phone,
        o.total_amount,

        t.table_number

    FROM restaurant_payments p

    INNER JOIN restaurant_orders o
        ON o.id = p.restaurant_order_id

    LEFT JOIN restaurant_tables t
        ON t.id = o.table_id

    WHERE p.id = ?
    LIMIT 1
");

$stmt->bind_param('i', $paymentId);
$stmt->execute();

$payment = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$payment) {
    http_response_code(404);
    exit('Payment record not found.');
}

/*
 * Never generate a receipt for a pending, failed or refunded payment.
 */
if ($payment['payment_status'] !== 'paid') {
    http_response_code(403);
    exit('Receipt is available only for successful payments.');
}

function restaurantReceiptEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

$receiptNumber = 'HLR-' . str_pad(
    (string)$payment['payment_id'],
    7,
    '0',
    STR_PAD_LEFT
);

$amount = number_format((float)$payment['amount'], 2);

$orderTotal = number_format(
    (float)$payment['total_amount'],
    2
);

$method = ucwords(
    str_replace('_', ' ', (string)$payment['payment_method'])
);

$customer = restaurantReceiptEscape(
    $payment['customer_name'] ?: 'Walk-in Customer'
);

$phone = restaurantReceiptEscape(
    $payment['customer_phone'] ?: '—'
);

$orderNumber = restaurantReceiptEscape(
    $payment['order_number']
);

$tableNumber = restaurantReceiptEscape(
    $payment['table_number'] ?: '—'
);

$reference = restaurantReceiptEscape(
    $payment['transaction_reference'] ?: '—'
);

$date = date(
    'd M Y, h:i A',
    strtotime($payment['created_at'])
);

$html = '
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">

<style>
    @page {
        margin: 35px;
    }

    body {
        font-family: DejaVu Sans, sans-serif;
        color: #25243a;
        font-size: 11px;
        line-height: 1.6;
    }

    .top {
        height: 5px;
        background: #6957c8;
        margin-bottom: 25px;
    }

    .header {
        width: 100%;
        border-collapse: collapse;
    }

    .brand {
        font-size: 26px;
        font-weight: bold;
        color: #25243a;
    }

    .accent {
        color: #6957c8;
    }

    .muted {
        color: #85849a;
        font-size: 9px;
    }

    .right {
        text-align: right;
    }

    .receipt-title {
        font-size: 22px;
        font-weight: bold;
        letter-spacing: 1px;
    }

    .divider {
        border-top: 1px solid #eae9f1;
        margin: 23px 0;
    }

    .label {
        font-size: 9px;
        color: #85849a;
        font-weight: bold;
        letter-spacing: 1px;
        margin-bottom: 7px;
    }

    .box {
        background: #f7f7fb;
        border: 1px solid #eae9f1;
        padding: 15px;
        border-radius: 6px;
    }

    .details {
        width: 100%;
        border-collapse: collapse;
    }

    .details td {
        width: 50%;
        vertical-align: top;
        padding: 8px 10px 8px 0;
    }

    .status {
        color: #16865b;
        background: #eaf7f0;
        padding: 5px 10px;
        font-size: 9px;
        font-weight: bold;
        border-radius: 4px;
    }

    .items {
        width: 100%;
        border-collapse: collapse;
        margin-top: 15px;
    }

    .items th {
        background: #25243a;
        color: white;
        text-align: left;
        padding: 11px;
        font-size: 9px;
    }

    .items td {
        border-bottom: 1px solid #eae9f1;
        padding: 12px 11px;
    }

    .amount {
        text-align: right;
        font-weight: bold;
        white-space: nowrap;
    }

    .total {
        margin-top: 20px;
        margin-left: auto;
        width: 48%;
        border-collapse: collapse;
    }

    .total td {
        padding: 8px;
        border-bottom: 1px solid #eae9f1;
    }

    .grand td {
        color: #6957c8;
        font-size: 14px;
        font-weight: bold;
        border-top: 1px solid #cfc9ed;
    }

    .note {
        margin-top: 25px;
        background: #f5f3ff;
        border-left: 3px solid #6957c8;
        padding: 13px;
        color: #625f78;
    }

    .footer {
        text-align: center;
        border-top: 1px solid #eae9f1;
        padding-top: 15px;
        margin-top: 35px;
        color: #85849a;
        font-size: 9px;
    }
</style>
</head>

<body>

<div class="top"></div>

<table class="header">
<tr>
<td style="width:55%;">
    <div class="brand">
        Hotel<span class="accent">Lux</span>
    </div>

    <div class="muted">
        RESTAURANT · AHMEDABAD, GUJARAT
    </div>

    <div class="muted" style="margin-top:10px;">
        HotelLux Restaurant<br>
        Ahmedabad, Gujarat, India
    </div>
</td>

<td class="right" style="width:45%;">
    <div class="receipt-title">PAYMENT RECEIPT</div>

    <div class="accent" style="font-weight:bold;margin-top:7px;">
        ' . restaurantReceiptEscape($receiptNumber) . '
    </div>

    <div class="muted" style="margin-top:5px;">
        ' . restaurantReceiptEscape($date) . '
    </div>

    <div style="margin-top:12px;">
        <span class="status">PAYMENT SUCCESSFUL</span>
    </div>
</td>
</tr>
</table>

<div class="divider"></div>

<table class="details">
<tr>
<td>
    <div class="label">RECEIVED FROM</div>

    <div class="box">
        <strong>' . $customer . '</strong><br>
        <span class="muted">' . $phone . '</span>
    </div>
</td>

<td>
    <div class="label">ORDER DETAILS</div>

    <div class="box">
        <strong>' . $orderNumber . '</strong><br>
        <span class="muted">
            Order ID: #' . (int)$payment['order_id'] . '<br>
            Table: ' . $tableNumber . '
        </span>
    </div>
</td>
</tr>
</table>

<div class="label" style="margin-top:20px;">
    PAYMENT DETAILS
</div>

<table class="items">
<thead>
<tr>
    <th>DESCRIPTION</th>
    <th>METHOD</th>
    <th>REFERENCE</th>
    <th style="text-align:right;">AMOUNT</th>
</tr>
</thead>

<tbody>
<tr>
    <td>Restaurant Order Payment</td>
    <td>' . restaurantReceiptEscape($method) . '</td>
    <td>' . $reference . '</td>
    <td class="amount">₹' . $amount . '</td>
</tr>
</tbody>
</table>

<table class="total">
<tr>
    <td>Order Total</td>
    <td class="amount">₹' . $orderTotal . '</td>
</tr>

<tr class="grand">
    <td>Payment Received</td>
    <td class="amount">₹' . $amount . '</td>
</tr>
</table>

<div class="note">
    <strong>Payment Confirmation</strong><br>
    This receipt confirms that the above payment has been recorded
    successfully by HotelLux Restaurant.
    For UPI payments, the record is confirmed through Razorpay
    server-side payment verification.
</div>

<div class="footer">
    <strong>HotelLux Restaurant</strong><br>
    Ahmedabad, Gujarat, India<br>
    This is a digitally generated payment receipt.
</div>

</body>
</html>
';

$options = new Options();
$options->set('isRemoteEnabled', false);
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);

$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$dompdf->stream(
    $receiptNumber . '.pdf',
    ['Attachment' => true]
);

exit;