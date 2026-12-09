<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HotelLux Restaurant - Razorpay QR Helpers
|--------------------------------------------------------------------------
| File: restaurant/includes/razorpay_qr.php
|
| Features:
| - Razorpay API configuration through .env
| - Fixed amount single-use UPI QR
| - Exact outstanding balance calculation
| - Prevent multiple active QR codes per order
| - Pending payment attempt creation
| - QR expiry management
| - Remote QR cleanup on local update failure
| - Payment status synchronization
|--------------------------------------------------------------------------
*/

if (!defined('HOTELLUX_RESTAURANT_ACCESS')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

/*
|--------------------------------------------------------------------------
| ROOT AND COMPOSER
|--------------------------------------------------------------------------
*/

$rpqRoot = dirname(__DIR__, 2);

$rpqAutoload = $rpqRoot . '/vendor/autoload.php';

if (!is_file($rpqAutoload)) {
    throw new RuntimeException(
        'Composer autoload file not found.'
    );
}

require_once $rpqAutoload;

/*
|--------------------------------------------------------------------------
| LOAD ENVIRONMENT
|--------------------------------------------------------------------------
*/

if (class_exists(\Dotenv\Dotenv::class)) {
    \Dotenv\Dotenv::createImmutable($rpqRoot)->safeLoad();
}

/*
|--------------------------------------------------------------------------
| ENVIRONMENT VALUE HELPER
|--------------------------------------------------------------------------
*/

if (!function_exists('rpqEnv')) {
    function rpqEnv(string $key): string
    {
        $value = $_ENV[$key] ?? getenv($key);

        return is_string($value) ? trim($value) : '';
    }
}

/*
|--------------------------------------------------------------------------
| RAZORPAY API INSTANCE
|--------------------------------------------------------------------------
*/

function rpqApi(): \Razorpay\Api\Api
{
    static $api = null;

    if ($api instanceof \Razorpay\Api\Api) {
        return $api;
    }

    $keyId = rpqEnv('RAZORPAY_KEY_ID');
    $secret = rpqEnv('RAZORPAY_KEY_SECRET');

    if ($keyId === '' || $secret === '') {
        throw new RuntimeException(
            'Razorpay API credentials are missing in .env.'
        );
    }

    $api = new \Razorpay\Api\Api($keyId, $secret);

    return $api;
}

/*
|--------------------------------------------------------------------------
| MONEY CONVERSION
|--------------------------------------------------------------------------
*/

function rpqMoneyToPaise(mixed $amount): int
{
    if (!is_numeric($amount)) {
        throw new InvalidArgumentException(
            'Invalid payment amount.'
        );
    }

    return (int)round((float)$amount * 100);
}

/*
|--------------------------------------------------------------------------
| SYNCHRONIZE ORDER PAYMENT STATUS
|--------------------------------------------------------------------------
|
| Only payment_status = paid rows count.
|
*/

function rpqSyncOrderStatus(
    mysqli $conn,
    int $orderId
): void {

    $stmt = $conn->prepare("
        SELECT total_amount
        FROM restaurant_orders
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->bind_param('i', $orderId);
    $stmt->execute();

    $order = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$order) {
        throw new RuntimeException(
            'Restaurant order not found.'
        );
    }

    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(amount), 0) AS paid_amount
        FROM restaurant_payments
        WHERE restaurant_order_id = ?
          AND payment_status = 'paid'
    ");

    $stmt->bind_param('i', $orderId);
    $stmt->execute();

    $payment = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    $totalPaise = rpqMoneyToPaise(
        $order['total_amount']
    );

    $paidPaise = rpqMoneyToPaise(
        $payment['paid_amount'] ?? 0
    );

    if ($totalPaise > 0 && $paidPaise >= $totalPaise) {
        $status = 'paid';
    } elseif ($paidPaise > 0) {
        $status = 'partially_paid';
    } else {
        $status = 'unpaid';
    }

    $stmt = $conn->prepare("
        UPDATE restaurant_orders
        SET payment_status = ?
        WHERE id = ?
    ");

    $stmt->bind_param('si', $status, $orderId);

    $stmt->execute();
    $stmt->close();
}

/*
|--------------------------------------------------------------------------
| MARK FAILED QR ATTEMPT
|--------------------------------------------------------------------------
*/

function rpqMarkFailedAttempt(
    mysqli $conn,
    int $paymentId,
    int $qrRowId,
    bool $needsReview = false
): void {

    $conn->begin_transaction();

    try {

        if ($needsReview) {

            /*
             * Keep payment pending if remote QR closure failed.
             * A customer may still have paid using that QR.
             */

            if ($qrRowId > 0) {
                $stmt = $conn->prepare("
                    UPDATE restaurant_payment_qr
                    SET status = 'review'
                    WHERE id = ?
                      AND status = 'creating'
                ");

                $stmt->bind_param('i', $qrRowId);
                $stmt->execute();
                $stmt->close();
            }

        } else {

            if ($paymentId > 0) {
                $stmt = $conn->prepare("
                    UPDATE restaurant_payments
                    SET payment_status = 'failed'
                    WHERE id = ?
                      AND payment_status = 'pending'
                ");

                $stmt->bind_param('i', $paymentId);
                $stmt->execute();
                $stmt->close();
            }

            if ($qrRowId > 0) {
                $stmt = $conn->prepare("
                    UPDATE restaurant_payment_qr
                    SET status = 'failed'
                    WHERE id = ?
                      AND status = 'creating'
                ");

                $stmt->bind_param('i', $qrRowId);
                $stmt->execute();
                $stmt->close();
            }
        }

        $conn->commit();

    } catch (Throwable $e) {

        try {
            $conn->rollback();
        } catch (Throwable $ignored) {
        }

        throw $e;
    }
}

/*
|--------------------------------------------------------------------------
| CREATE FIXED AMOUNT SINGLE-USE UPI QR
|--------------------------------------------------------------------------
*/

function rpqCreateForOrder(
    mysqli $conn,
    int $orderId,
    int $adminId
): array {

    $paymentId = 0;
    $qrRowId = 0;

    $transactionStarted = false;

    $createdQrCodeId = '';
    $remoteQrCreated = false;

    $closeBy = time() + 900;

    $expiresAt = date(
        'Y-m-d H:i:s',
        $closeBy
    );

    try {

        /*
        |--------------------------------------------------------------------------
        | 1. LOCK ORDER
        |--------------------------------------------------------------------------
        */

        $conn->begin_transaction();

        $transactionStarted = true;

        $stmt = $conn->prepare("
            SELECT
                id,
                order_number,
                total_amount,
                order_status
            FROM restaurant_orders
            WHERE id = ?
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->bind_param('i', $orderId);
        $stmt->execute();

        $order = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$order) {
            throw new RuntimeException(
                'Restaurant order not found.'
            );
        }

        if (
            strtolower((string)$order['order_status'])
            === 'cancelled'
        ) {
            throw new RuntimeException(
                'QR cannot be generated for a cancelled order.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | 2. CHECK EXISTING ACTIVE QR
        |--------------------------------------------------------------------------
        */

        $stmt = $conn->prepare("
            SELECT
                id,
                status,
                expires_at
            FROM restaurant_payment_qr
            WHERE restaurant_order_id = ?
              AND status IN ('creating', 'active')
              AND expires_at > NOW()
            ORDER BY id DESC
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->bind_param('i', $orderId);
        $stmt->execute();

        $existingQr = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if ($existingQr) {
            throw new RuntimeException(
                'An active UPI QR already exists for this order. '
                . 'Use the existing QR or wait until it expires.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | 3. EXPIRE OLD QR ATTEMPTS
        |--------------------------------------------------------------------------
        */

        $stmt = $conn->prepare("
            UPDATE restaurant_payment_qr
            SET status = 'expired'
            WHERE restaurant_order_id = ?
              AND status IN ('creating', 'active')
              AND expires_at <= NOW()
        ");

        $stmt->bind_param('i', $orderId);

        $stmt->execute();
        $stmt->close();

        /*
        |--------------------------------------------------------------------------
        | 4. CALCULATE OUTSTANDING AMOUNT
        |--------------------------------------------------------------------------
        */

        $stmt = $conn->prepare("
            SELECT COALESCE(SUM(amount), 0) AS paid_amount
            FROM restaurant_payments
            WHERE restaurant_order_id = ?
              AND payment_status = 'paid'
        ");

        $stmt->bind_param('i', $orderId);
        $stmt->execute();

        $summary = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        $totalPaise = rpqMoneyToPaise(
            $order['total_amount']
        );

        $paidPaise = rpqMoneyToPaise(
            $summary['paid_amount'] ?? 0
        );

        $outstandingPaise = $totalPaise - $paidPaise;

        if ($outstandingPaise <= 0) {
            throw new RuntimeException(
                'This order has no outstanding balance.'
            );
        }

        $amount = $outstandingPaise / 100;

        /*
        |--------------------------------------------------------------------------
        | 5. CREATE PENDING PAYMENT
        |--------------------------------------------------------------------------
        */

        $method = 'upi';
        $status = 'pending';

        $adminId = max(0, $adminId);

        $stmt = $conn->prepare("
            INSERT INTO restaurant_payments (
                restaurant_order_id,
                amount,
                payment_method,
                payment_status,
                transaction_reference,
                received_by_admin_id,
                created_at
            )
            VALUES (?, ?, ?, ?, NULL, ?, NOW())
        ");

        $stmt->bind_param(
            'idssi',
            $orderId,
            $amount,
            $method,
            $status,
            $adminId
        );

        $stmt->execute();

        $paymentId = (int)$stmt->insert_id;

        $stmt->close();

        if ($paymentId <= 0) {
            throw new RuntimeException(
                'Unable to create pending restaurant payment.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | 6. CREATE LOCAL QR MAPPING
        |--------------------------------------------------------------------------
        */

        $stmt = $conn->prepare("
            INSERT INTO restaurant_payment_qr (
                restaurant_payment_id,
                restaurant_order_id,
                expected_amount_paise,
                status,
                expires_at,
                created_by_admin_id
            )
            VALUES (?, ?, ?, 'creating', ?, ?)
        ");

        $stmt->bind_param(
            'iiisi',
            $paymentId,
            $orderId,
            $outstandingPaise,
            $expiresAt,
            $adminId
        );

        $stmt->execute();

        $qrRowId = (int)$stmt->insert_id;

        $stmt->close();

        if ($qrRowId <= 0) {
            throw new RuntimeException(
                'Unable to create local QR mapping.'
            );
        }

        /*
         * Commit before calling Razorpay.
         */

        $conn->commit();

        $transactionStarted = false;

        /*
        |--------------------------------------------------------------------------
        | 7. CREATE QR THROUGH RAZORPAY
        |--------------------------------------------------------------------------
        */

        $api = rpqApi();

        $orderNumber = (string)$order['order_number'];

        $qr = $api->qrCode->create([
            'type' => 'upi_qr',
            'name' => 'HotelLux ' . $orderNumber,
            'usage' => 'single_use',
            'fixed_amount' => true,
            'payment_amount' => $outstandingPaise,
            'description' => 'Restaurant Order ' . $orderNumber,
            'close_by' => $closeBy,
            'notes' => [
                'restaurant_order_id' => (string)$orderId,
                'restaurant_payment_id' => (string)$paymentId,
                'restaurant_qr_row_id' => (string)$qrRowId
            ]
        ]);

        $createdQrCodeId = (string)($qr['id'] ?? '');

        $imageUrl = (string)($qr['image_url'] ?? '');

        $returnedCloseBy = (int)($qr['close_by'] ?? $closeBy);

        if ($createdQrCodeId === '') {
            throw new RuntimeException(
                'Razorpay did not return a QR code ID.'
            );
        }

        $remoteQrCreated = true;

        /*
         * Image URL is required for the staff QR display.
         */

        if ($imageUrl === '') {
            throw new RuntimeException(
                'Razorpay QR image URL is missing.'
            );
        }

        $expiresAt = date(
            'Y-m-d H:i:s',
            $returnedCloseBy > 0
                ? $returnedCloseBy
                : $closeBy
        );

        /*
        |--------------------------------------------------------------------------
        | 8. SAVE RAZORPAY QR DETAILS
        |--------------------------------------------------------------------------
        */

        $stmt = $conn->prepare("
            UPDATE restaurant_payment_qr
            SET
                qr_code_id = ?,
                image_url = ?,
                status = 'active',
                expires_at = ?
            WHERE id = ?
              AND status = 'creating'
        ");

        $stmt->bind_param(
            'sssi',
            $createdQrCodeId,
            $imageUrl,
            $expiresAt,
            $qrRowId
        );

        $stmt->execute();

        $updatedRows = $stmt->affected_rows;

        $stmt->close();

        if ($updatedRows !== 1) {
            throw new RuntimeException(
                'Unable to save Razorpay QR details locally.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | 9. RETURN QR INFORMATION
        |--------------------------------------------------------------------------
        */

        return [
            'payment_id' => $paymentId,
            'qr_row_id' => $qrRowId,
            'qr_code_id' => $createdQrCodeId,
            'image_url' => $imageUrl,
            'amount_paise' => $outstandingPaise,
            'expires_at' => $expiresAt
        ];

    } catch (Throwable $e) {

        /*
        |--------------------------------------------------------------------------
        | 10. ROLLBACK IF TRANSACTION IS OPEN
        |--------------------------------------------------------------------------
        */

        if ($transactionStarted) {
            try {
                $conn->rollback();
            } catch (Throwable $ignored) {
            }
        }

        /*
        |--------------------------------------------------------------------------
        | 11. CLOSE REMOTE QR IF IT WAS CREATED
        |--------------------------------------------------------------------------
        */

        $remoteCloseFailed = false;

        if (
            $remoteQrCreated
            && $createdQrCodeId !== ''
        ) {

            try {

                $api = rpqApi();

                $api->qrCode->close($createdQrCodeId);

            } catch (Throwable $closeError) {

                $remoteCloseFailed = true;

                error_log(
                    'HotelLux restaurant QR close failed: '
                    . $closeError->getMessage()
                    . ' QR=' . $createdQrCodeId
                );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | 12. UPDATE LOCAL ATTEMPT STATUS
        |--------------------------------------------------------------------------
        */

        if ($paymentId > 0) {

            try {

                rpqMarkFailedAttempt(
                    $conn,
                    $paymentId,
                    $qrRowId,
                    $remoteCloseFailed
                );

            } catch (Throwable $statusError) {

                error_log(
                    'HotelLux restaurant QR failure update error: '
                    . $statusError->getMessage()
                );
            }
        }

        error_log(
            'HotelLux restaurant QR creation error: '
            . $e->getMessage()
        );

        throw new RuntimeException(
            'Unable to create UPI QR. Check Razorpay configuration, '
            . 'QR activation and database logs.'
        );
    }
}