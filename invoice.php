
<?php

require_once __DIR__ . '/includes/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

/*
|--------------------------------------------------------------------------
| HotelLux - Premium Invoice Generator
|--------------------------------------------------------------------------
| Original invoice UI preserved.
| Safe to include from verify_payment.php.
|--------------------------------------------------------------------------
*/

/* ================= HELPERS ================= */

if (!function_exists('invoiceEscape')) {
    function invoiceEscape($value)
    {
        return htmlspecialchars(
            (string) ($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('invoiceDate')) {
    function invoiceDate($date)
    {
        if (empty($date)) {
            return '—';
        }

        $timestamp = strtotime($date);

        return $timestamp
            ? date('d M Y', $timestamp)
            : '—';
    }
}

/* =========================================================
   GENERATE INVOICE FUNCTION
========================================================= */

if (!function_exists('generateInvoice')) {

    function generateInvoice($conn, $order_id, $download = false)
    {
        $order_id = (int) $order_id;

        $user_id = (int) ($_SESSION['user_id'] ?? 0);

        if ($order_id <= 0 || $user_id <= 0) {
            return false;
        }

        /* ================= FETCH ORDER ================= */

        $sql = "
            SELECT
                o.*,
                r.name AS room_name,
                r.location AS room_location
            FROM orders o
            INNER JOIN rooms r ON o.room_id = r.id
            WHERE o.id = ?
            AND o.user_id = ?
            LIMIT 1
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("ii", $order_id, $user_id);
        $stmt->execute();

        $order = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$order) {
            return false;
        }

        /* ================= FETCH PAYMENT ================= */

        $paySql = "
            SELECT
                id,
                amount,
                payment_method,
                payment_status,
                created_at
            FROM payments
            WHERE order_id = ?
            AND user_id = ?
            ORDER BY id DESC
            LIMIT 1
        ";

        $stmt2 = $conn->prepare($paySql);

        if (!$stmt2) {
            return false;
        }

        $stmt2->bind_param("ii", $order_id, $user_id);
        $stmt2->execute();

        $payment = $stmt2->get_result()->fetch_assoc();

        $stmt2->close();

        /* ================= INVOICE DETAILS ================= */

        $invoiceNumber = 'HL-' . str_pad(
            $order_id,
            6,
            '0',
            STR_PAD_LEFT
        );

        $invoiceDateValue = invoiceDate(
            $order['created_at'] ?? date('Y-m-d')
        );

        $guestName = invoiceEscape($order['user_name'] ?? 'HotelLux Guest');
        $guestEmail = invoiceEscape($order['email'] ?? '—');

        $roomName = invoiceEscape($order['room_name'] ?? 'Hotel Room');
        $roomLocation = invoiceEscape($order['room_location'] ?? '—');

        $bookingStatus = ucfirst(
            strtolower($order['booking_status'] ?? 'pending')
        );

        $bookingId = (int) $order['id'];

        /* ================= AMOUNT ================= */

        $amount = (float) ($order['amount'] ?? 0);

        $formattedAmount = number_format($amount, 2);

        /*
         * GST is not separately calculated because the existing
         * database schema does not contain a verified tax breakdown.
         */

        /* ================= STAY DURATION ================= */

        $checkIn = new DateTime($order['booking_date']);
        $checkOut = new DateTime($order['check_out']);

        $nights = max(0, $checkIn->diff($checkOut)->days);

        /* ================= PAYMENT STATUS ================= */

        $paymentStatus = strtolower(
            $payment['payment_status'] ?? 'not recorded'
        );

        $isPaid = ($paymentStatus === 'paid');

        if ($isPaid) {
            $paymentLabel = 'PAID';
            $paymentColor = '#20794a';
            $paymentBackground = '#e9f6ee';
        } elseif ($paymentStatus === 'pending') {
            $paymentLabel = 'PENDING';
            $paymentColor = '#a66b16';
            $paymentBackground = '#fff5df';
        } elseif ($paymentStatus === 'failed') {
            $paymentLabel = 'FAILED';
            $paymentColor = '#b64242';
            $paymentBackground = '#fff0ef';
        } else {
            $paymentLabel = 'NOT RECORDED';
            $paymentColor = '#647084';
            $paymentBackground = '#eef0f4';
        }

        $paymentMethod = invoiceEscape(
            $payment['payment_method']
            ?? $order['payment_method']
            ?? 'Not specified'
        );

        $paidDate = $isPaid
            ? invoiceDate($payment['created_at'] ?? '')
            : '—';

        $paymentReference = !empty($payment['id'])
            ? 'PAY-' . str_pad((int) $payment['id'], 6, '0', STR_PAD_LEFT)
            : '—';

        /* ================= PAYMENT NOTE ================= */

        if ($isPaid) {
            $paymentNote = 'Payment has been recorded as successful.';
        } elseif ($paymentStatus === 'pending') {
            $paymentNote = 'Payment is currently pending confirmation.';
        } elseif ($paymentStatus === 'failed') {
            $paymentNote = 'Payment was not recorded as successful.';
        } else {
            $paymentNote = 'No successful payment record was found for this booking.';
        }

        /* ================= HTML ================= */

        $html = '
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">

            <style>

                @page {
                    margin: 35px 42px 55px 42px;
                }

                * {
                    box-sizing: border-box;
                }

                body {
                    font-family: DejaVu Sans, sans-serif;
                    color: #263247;
                    font-size: 10px;
                    margin: 0;
                    padding: 0;
                    line-height: 1.55;
                }

                .top-accent {
                    height: 5px;
                    background: #7054a3;
                    margin-bottom: 25px;
                }

                .header-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 28px;
                }

                .header-table td {
                    vertical-align: top;
                    border: none;
                    padding: 0;
                }

                .brand {
                    color: #17243a;
                    font-size: 27px;
                    font-weight: bold;
                    letter-spacing: 1px;
                }

                .brand-accent {
                    color: #7054a3;
                }

                .tagline {
                    color: #8992a1;
                    font-size: 9px;
                    margin-top: 4px;
                    letter-spacing: .5px;
                }

                .company-details {
                    color: #687386;
                    font-size: 9px;
                    margin-top: 12px;
                    line-height: 1.8;
                }

                .invoice-title {
                    text-align: right;
                    color: #17243a;
                    font-size: 24px;
                    font-weight: bold;
                    letter-spacing: 1px;
                }

                .invoice-number {
                    text-align: right;
                    color: #7054a3;
                    font-size: 10px;
                    font-weight: bold;
                    margin-top: 6px;
                }

                .invoice-date {
                    text-align: right;
                    color: #778195;
                    font-size: 9px;
                    margin-top: 5px;
                }

                .divider {
                    border-top: 1px solid #e9ebf1;
                    margin: 20px 0;
                }

                .section-label {
                    color: #8a93a3;
                    font-size: 8px;
                    font-weight: bold;
                    letter-spacing: 1.3px;
                    text-transform: uppercase;
                    margin-bottom: 9px;
                }

                .details-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 22px;
                }

                .details-table td {
                    width: 50%;
                    vertical-align: top;
                    padding: 0 12px 0 0;
                    border: none;
                }

                .detail-box {
                    background: #f7f8fb;
                    border: 1px solid #eceef3;
                    border-radius: 5px;
                    padding: 14px;
                    min-height: 95px;
                }

                .detail-title {
                    color: #17243a;
                    font-size: 11px;
                    font-weight: bold;
                    margin-bottom: 7px;
                }

                .detail-text {
                    color: #687386;
                    font-size: 9px;
                    line-height: 1.8;
                }

                .status {
                    display: inline-block;
                    background: ' . $paymentBackground . ';
                    color: ' . $paymentColor . ';
                    padding: 5px 10px;
                    border-radius: 3px;
                    font-size: 8px;
                    font-weight: bold;
                    letter-spacing: .5px;
                    margin-top: 5px;
                }

                .booking-heading {
                    color: #17243a;
                    font-size: 14px;
                    font-weight: bold;
                    margin-bottom: 12px;
                }

                .booking-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-top: 8px;
                }

                .booking-table th {
                    background: #17243a;
                    color: #ffffff;
                    padding: 11px 9px;
                    font-size: 8px;
                    text-align: left;
                    font-weight: bold;
                    border: none;
                }

                .booking-table td {
                    padding: 13px 9px;
                    border-bottom: 1px solid #e9ebf1;
                    color: #4f5c70;
                    font-size: 9px;
                    vertical-align: top;
                }

                .room-title {
                    color: #17243a;
                    font-size: 10px;
                    font-weight: bold;
                }

                .room-subtitle {
                    color: #8992a1;
                    font-size: 8px;
                    margin-top: 4px;
                }

                .amount {
                    color: #17243a;
                    font-weight: bold;
                    white-space: nowrap;
                }

                .summary-wrapper {
                    width: 100%;
                    margin-top: 22px;
                }

                .summary-table {
                    width: 48%;
                    margin-left: auto;
                    border-collapse: collapse;
                }

                .summary-table td {
                    border: none;
                    padding: 8px 4px;
                    color: #687386;
                    font-size: 9px;
                }

                .summary-table td:last-child {
                    text-align: right;
                    color: #17243a;
                    font-weight: bold;
                }

                .summary-total td {
                    border-top: 1px solid #dfe2e9;
                    padding-top: 13px;
                    color: #17243a;
                    font-size: 12px;
                    font-weight: bold;
                }

                .summary-total td:last-child {
                    color: #7054a3;
                    font-size: 14px;
                }

                .payment-note {
                    background: #f7f5fb;
                    border-left: 3px solid #7054a3;
                    padding: 12px 14px;
                    margin-top: 25px;
                    color: #687386;
                    font-size: 9px;
                }

                .payment-note strong {
                    color: #17243a;
                }

                .thank-you {
                    text-align: center;
                    color: #17243a;
                    font-size: 15px;
                    font-weight: bold;
                    margin-top: 38px;
                }

                .thank-you-sub {
                    text-align: center;
                    color: #8992a1;
                    font-size: 9px;
                    margin-top: 6px;
                }

                .footer {
                    border-top: 1px solid #e9ebf1;
                    margin-top: 30px;
                    padding-top: 14px;
                    text-align: center;
                    color: #929aaa;
                    font-size: 8px;
                    line-height: 1.8;
                }

                .footer strong {
                    color: #7054a3;
                }

            </style>
        </head>

        <body>

            <div class="top-accent"></div>

            <!-- HEADER -->

            <table class="header-table">
                <tr>
                    <td style="width:55%;">

                        <div class="brand">
                            Hotel<span class="brand-accent">Lux</span>
                        </div>

                        <div class="tagline">
                            LUXURY STAYS. AFFORDABLE COMFORT.
                        </div>

                        <div class="company-details">
                            Ahmedabad, Gujarat, India<br>
                            support@hotellux.com<br>
                            +91 98765 43210
                        </div>

                    </td>

                    <td style="width:45%;">

                        <div class="invoice-title">INVOICE</div>

                        <div class="invoice-number">
                            ' . invoiceEscape($invoiceNumber) . '
                        </div>

                        <div class="invoice-date">
                            Invoice Date: ' . invoiceEscape($invoiceDateValue) . '
                        </div>

                        <div style="text-align:right;">
                            <span class="status">' . invoiceEscape($paymentLabel) . '</span>
                        </div>

                    </td>
                </tr>
            </table>

            <div class="divider"></div>

            <!-- GUEST AND PAYMENT DETAILS -->

            <table class="details-table">
                <tr>

                    <td>
                        <div class="section-label">BILLED TO</div>

                        <div class="detail-box">

                            <div class="detail-title">
                                ' . $guestName . '
                            </div>

                            <div class="detail-text">
                                ' . $guestEmail . '<br>
                                Booking Reference: #' . $bookingId . '
                            </div>

                        </div>
                    </td>

                    <td>
                        <div class="section-label">PAYMENT INFORMATION</div>

                        <div class="detail-box">

                            <div class="detail-title">
                                ' . invoiceEscape($paymentLabel) . '
                            </div>

                            <div class="detail-text">
                                Method: ' . $paymentMethod . '<br>
                                Payment Reference: ' . invoiceEscape($paymentReference) . '<br>
                                Payment Date: ' . invoiceEscape($paidDate) . '
                            </div>

                        </div>
                    </td>

                </tr>
            </table>

            <!-- BOOKING SUMMARY -->

            <div class="booking-heading">
                Booking Summary
            </div>

            <table class="booking-table">

                <thead>
                    <tr>
                        <th style="width:31%;">ROOM DETAILS</th>
                        <th style="width:17%;">CHECK-IN</th>
                        <th style="width:17%;">CHECK-OUT</th>
                        <th style="width:12%;">NIGHTS</th>
                        <th style="width:23%; text-align:right;">AMOUNT</th>
                    </tr>
                </thead>

                <tbody>

                    <tr>
                        <td>
                            <div class="room-title">' . $roomName . '</div>
                            <div class="room-subtitle">' . $roomLocation . '</div>
                        </td>

                        <td>' . invoiceEscape(invoiceDate($order['booking_date'])) . '</td>

                        <td>' . invoiceEscape(invoiceDate($order['check_out'])) . '</td>

                        <td>' . $nights . '</td>

                        <td style="text-align:right;" class="amount">
                            ₹' . $formattedAmount . '
                        </td>
                    </tr>

                </tbody>

            </table>

            <!-- TOTALS -->

            <div class="summary-wrapper">

                <table class="summary-table">

                    <tr>
                        <td>Booking Amount</td>
                        <td>₹' . $formattedAmount . '</td>
                    </tr>

                    <tr class="summary-total">
                        <td>Grand Total</td>
                        <td>₹' . $formattedAmount . '</td>
                    </tr>

                </table>

            </div>

            <!-- PAYMENT NOTE -->

            <div class="payment-note">
                <strong>Payment Information</strong><br>
                ' . invoiceEscape($paymentNote) . '
                The amount shown is the booking amount recorded in HotelLux.
                Any applicable tax breakdown should be based on the actual tax invoice.
            </div>

            <!-- FOOTER -->

            <div class="thank-you">
                Thank You for Choosing HotelLux
            </div>

            <div class="thank-you-sub">
                We appreciate your trust and look forward to welcoming you.
            </div>

            <div class="footer">
                <strong>HotelLux</strong> · Ahmedabad, Gujarat, India<br>
                support@hotellux.com · +91 98765 43210<br>
                This document is digitally generated by the HotelLux booking system.
            </div>

        </body>
        </html>
        ';

        /* ================= DOMPDF ================= */

        $options = new Options();

        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        /* ================= SAVE PDF ================= */

        $folder = __DIR__ . '/uploads/invoices/';

        if (!is_dir($folder)) {
            if (!mkdir($folder, 0755, true) && !is_dir($folder)) {
                return false;
            }
        }

        if (!is_writable($folder)) {
            return false;
        }

        $filePath = $folder . 'HotelLux_Invoice_' . $order_id . '.pdf';

        $pdfOutput = $dompdf->output();

        if (file_put_contents($filePath, $pdfOutput) === false) {
            return false;
        }

        /* ================= DOWNLOAD ================= */

        if ($download) {

            if (headers_sent()) {
                return false;
            }

            header('Content-Type: application/pdf');
            header(
                'Content-Disposition: attachment; filename="HotelLux_Invoice_' . $order_id . '.pdf"'
            );
            header('Content-Length: ' . strlen($pdfOutput));
            header('Cache-Control: private, no-store, no-cache, must-revalidate');
            header('Pragma: no-cache');

            echo $pdfOutput;
            exit;
        }

        return $filePath;
    }
}

/* =========================================================
   DIRECT REQUEST HANDLER
   This block runs only when invoice.php is opened directly.
   It does NOT run when included by verify_payment.php.
========================================================= */

$isDirectInvoiceRequest = (
    isset($_SERVER['SCRIPT_FILENAME']) &&
    realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)
);

if ($isDirectInvoiceRequest) {

    /* ================= AUTHENTICATION ================= */

    if (empty($_SESSION['user_id'])) {
        header("Location: auth/login.php");
        exit();
    }

    /* ================= DOWNLOAD MODE ================= */

    if (!isset($_GET['id'])) {
        http_response_code(400);
        exit("Invoice reference is missing.");
    }

    $order_id = filter_var(
        $_GET['id'],
        FILTER_VALIDATE_INT
    );

    if (!$order_id || $order_id <= 0) {
        http_response_code(400);
        exit("Invalid invoice reference.");
    }

    try {

        $file = generateInvoice($conn, $order_id, true);

        if (!$file) {
            http_response_code(404);
            exit("Invoice not found or you are not authorized to access it.");
        }

    } catch (Throwable $e) {

        error_log("HotelLux Invoice Error: " . $e->getMessage());

        http_response_code(500);
        exit("Unable to generate invoice. Please try again.");

    }
}
