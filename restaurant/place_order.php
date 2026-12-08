<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - RESTAURANT ORDER PLACEMENT
|--------------------------------------------------------------------------
| File: restaurant/place_order.php
| Purpose:
| - Secure restaurant order placement
| - Multiple orders per QR table session
| - Server-side cart and price verification
| - Database transaction protection
| - Customer session order history
|--------------------------------------------------------------------------
*/

define('HOTELLUX_RESTAURANT_ACCESS', true);

require_once __DIR__ . '/config/restaurant_config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function placeOrderEscape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function placeOrderRedirect(string $token): void
{
    header(
        'Location: ' . RESTAURANT_BASE_URL .
        '/checkout.php?token=' . urlencode($token),
        true,
        303
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| Order placement error page
|--------------------------------------------------------------------------
*/

function placeOrderFail(
    string $message,
    int $statusCode = 400
): void {

    http_response_code($statusCode);

    $safeMessage = placeOrderEscape($message);

    $menuUrl = RESTAURANT_BASE_URL . '/index.php';

    $customerPageTitle = 'Order Unsuccessful';
    $customerPageSubtitle = 'We could not complete your request.';
    $tableNumber = '';

    $customerFooterText =
        'Thank you for choosing HotelLux.';

    echo '<!DOCTYPE html>';
    echo '<html lang="en">';
    echo '<head>';

    echo '<meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="theme-color" content="#30213b">';

    echo '<title>Order Could Not Be Placed | HotelLux</title>';

    echo '<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">';

    echo '<style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: #fbf8f2;
            color: #302b32;
            font-family: "DM Sans", sans-serif;
        }

        .hl-order-error {
            min-height: 55vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 20px;
        }

        .hl-order-error__card {
            width: 100%;
            max-width: 480px;
            padding: 40px 30px;
            background: #fffefa;
            border: 1px solid #eae3d9;
            border-radius: 20px;
            text-align: center;
            box-shadow: 0 18px 50px rgba(47, 34, 44, .08);
        }

        .hl-order-error__symbol {
            width: 62px;
            height: 62px;
            margin: 0 auto 22px;
            display: grid;
            place-items: center;
            border: 1px solid #edc9c2;
            border-radius: 50%;
            background: #fbefec;
            color: #ad4c48;
            font-size: 27px;
            font-weight: 600;
        }

        .hl-order-error__title {
            margin: 0 0 12px;
            color: #30213b;
            font: 600 29px "Playfair Display", Georgia, serif;
        }

        .hl-order-error__message {
            margin: 0;
            color: #827b78;
            font-size: 14px;
            line-height: 1.75;
        }

        .hl-order-error__button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-top: 24px;
            padding: 13px 23px;
            border: 1px solid #30213b;
            border-radius: 10px;
            background: #30213b;
            color: #fffaf2;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            transition: background .2s ease, transform .2s ease;
        }

        .hl-order-error__button:hover {
            background: #493653;
            transform: translateY(-1px);
        }

        @media (max-width: 480px) {
            .hl-order-error {
                min-height: 50vh;
                padding: 28px 16px;
            }

            .hl-order-error__card {
                padding: 32px 22px;
                border-radius: 17px;
            }

            .hl-order-error__title {
                font-size: 25px;
            }
        }
    </style>';

    echo '</head>';
    echo '<body>';

    require __DIR__ . '/includes/customer-header.php';

    echo '<main class="hl-order-error">';
    echo '<section class="hl-order-error__card" role="alert">';

    echo '<div class="hl-order-error__symbol" aria-hidden="true">!</div>';

    echo '<h1 class="hl-order-error__title">';
    echo 'Order Could Not Be Placed';
    echo '</h1>';

    echo '<p class="hl-order-error__message">';
    echo $safeMessage;
    echo '</p>';

    echo '<a class="hl-order-error__button" href="' .
        placeOrderEscape($menuUrl) .
        '">Return to Restaurant</a>';

    echo '</section>';
    echo '</main>';

    require __DIR__ . '/includes/customer-footer.php';

    echo '</body>';
    echo '</html>';

    exit;
}

/*
|--------------------------------------------------------------------------
| Validate request method
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    $getToken = trim(
        (string)($_GET['token'] ?? '')
    );

    if (preg_match('/^[a-f0-9]{64}$/i', $getToken)) {
        placeOrderRedirect($getToken);
    }

    placeOrderFail(
        'Invalid request. Please scan your table QR code again.',
        405
    );
}

/*
|--------------------------------------------------------------------------
| Validate QR table token
|--------------------------------------------------------------------------
*/

$token = trim(
    (string)($_POST['table_token'] ?? '')
);

if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {

    placeOrderFail(
        'The QR code is invalid. Please scan your table QR code again.'
    );
}

/*
|--------------------------------------------------------------------------
| Verify restaurant table
|--------------------------------------------------------------------------
*/

$tableStatement = $conn->prepare(
    "SELECT id, table_number, table_name, status
     FROM restaurant_tables
     WHERE qr_token = ?
     LIMIT 1"
);

if (!$tableStatement) {

    error_log(
        'HotelLux table prepare error: ' . $conn->error
    );

    placeOrderFail(
        'We could not verify your table. Please try again later.',
        500
    );
}

$tableStatement->bind_param('s', $token);

$tableStatement->execute();

$tableStatement->bind_result(
    $tableId,
    $tableNumber,
    $tableName,
    $tableStatus
);

$tableFound = $tableStatement->fetch();

$tableStatement->close();

if (
    !$tableFound ||
    strtolower((string)$tableStatus) !== 'active'
) {

    placeOrderFail(
        'This restaurant table is currently unavailable. Please contact our staff.'
    );
}

$tableId = (int)$tableId;
$tableNumber = (string)$tableNumber;

/*
|--------------------------------------------------------------------------
| Verify CSRF token
|--------------------------------------------------------------------------
*/

$submittedCsrf = (string)(
    $_POST['csrf_token'] ?? ''
);

$sessionCsrf = (string)(
    $_SESSION['restaurant_checkout_csrf'] ?? ''
);

if (
    $submittedCsrf === '' ||
    $sessionCsrf === '' ||
    !hash_equals($sessionCsrf, $submittedCsrf)
) {

    placeOrderFail(
        'Your checkout session has expired. Please return to checkout and try again.',
        403
    );
}

/*
|--------------------------------------------------------------------------
| Validate customer information
|--------------------------------------------------------------------------
*/

$customerType = strtoupper(
    trim((string)($_POST['customer_type'] ?? 'WALK_IN'))
);

if (!in_array(
    $customerType,
    ['WALK_IN', 'HOTEL_GUEST'],
    true
)) {

    placeOrderFail(
        'Invalid customer type selected.'
    );
}

$customerName = trim(
    (string)($_POST['customer_name'] ?? '')
);

$customerPhone = trim(
    (string)($_POST['customer_phone'] ?? '')
);

if (
    $customerName === '' ||
    mb_strlen($customerName) > 150
) {

    placeOrderFail(
        'Please enter a valid customer name.'
    );
}

if (!preg_match(
    '/^[\p{L}\p{M}0-9 .\'-]{2,150}$/u',
    $customerName
)) {

    placeOrderFail(
        'The customer name contains invalid characters.'
    );
}

$phoneDigits = preg_replace(
    '/\D+/',
    '',
    $customerPhone
);

if (
    $customerPhone === '' ||
    strlen($phoneDigits) < 7 ||
    strlen($phoneDigits) > 15 ||
    strlen($customerPhone) > 30
) {

    placeOrderFail(
        'Please enter a valid contact phone number.'
    );
}

/*
|--------------------------------------------------------------------------
| Validate payment method
|--------------------------------------------------------------------------
| Online payment processing is not performed here.
|--------------------------------------------------------------------------
*/

$paymentMode = strtolower(
    trim((string)($_POST['payment_mode'] ?? ''))
);

$allowedPaymentModes = [
    'cash',
    'upi',
    'card'
];

if (!in_array(
    $paymentMode,
    $allowedPaymentModes,
    true
)) {

    placeOrderFail(
        'Please select a valid payment method.'
    );
}

/*
|--------------------------------------------------------------------------
| Validate special instructions
|--------------------------------------------------------------------------
*/

$specialInstructions = trim(
    (string)($_POST['special_instructions'] ?? '')
);

if (mb_strlen($specialInstructions) > 5000) {

    placeOrderFail(
        'Special instructions are too long.'
    );
}

/*
|--------------------------------------------------------------------------
| Validate submitted cart
|--------------------------------------------------------------------------
| Only item IDs and quantities are trusted as input.
| All prices are fetched from the database.
|--------------------------------------------------------------------------
*/

$cartJson = (string)(
    $_POST['cart_items'] ?? ''
);

if (
    $cartJson === '' ||
    strlen($cartJson) > 50000
) {

    placeOrderFail(
        'Your cart is empty or invalid. Please add items again.'
    );
}

$cart = json_decode(
    $cartJson,
    true
);

if (!is_array($cart) || empty($cart)) {

    placeOrderFail(
        'Your cart is empty. Please return to the menu and add items.'
    );
}

if (count($cart) > 30) {

    placeOrderFail(
        'Your cart contains too many different items.'
    );
}

/*
|--------------------------------------------------------------------------
| Normalize cart and combine duplicate IDs
|--------------------------------------------------------------------------
*/

$normalizedCart = [];

foreach ($cart as $cartItem) {

    if (!is_array($cartItem)) {

        placeOrderFail(
            'Your cart contains an invalid item.'
        );
    }

    $itemId = filter_var(
        $cartItem['id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $quantity = filter_var(
        $cartItem['quantity'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (
        $itemId === false ||
        $itemId < 1
    ) {

        placeOrderFail(
            'Your cart contains an invalid menu item.'
        );
    }

    if (
        $quantity === false ||
        $quantity < 1 ||
        $quantity > 20
    ) {

        placeOrderFail(
            'Each menu item quantity must be between 1 and 20.'
        );
    }

    if (!isset($normalizedCart[$itemId])) {
        $normalizedCart[$itemId] = 0;
    }

    $normalizedCart[$itemId] += $quantity;

    if ($normalizedCart[$itemId] > 20) {

        placeOrderFail(
            'Maximum quantity for each item is 20.'
        );
    }
}

if (empty($normalizedCart)) {

    placeOrderFail(
        'Your cart is empty.'
    );
}

/*
|--------------------------------------------------------------------------
| Generate unique order number
|--------------------------------------------------------------------------
*/

try {

    $orderNumber = 'HLR-' .
        date('Ymd') . '-' .
        strtoupper(bin2hex(random_bytes(4)));

} catch (Throwable $e) {

    error_log(
        'HotelLux order number error: ' .
        $e->getMessage()
    );

    placeOrderFail(
        'We could not generate your order reference. Please try again.',
        500
    );
}

/*
|--------------------------------------------------------------------------
| Database transaction
|--------------------------------------------------------------------------
*/

$transactionStarted = false;

try {

    $conn->begin_transaction();

    $transactionStarted = true;

    /*
    |--------------------------------------------------------------------------
    | Lock and revalidate table
    |--------------------------------------------------------------------------
    */

    $lockTable = $conn->prepare(
        "SELECT id
         FROM restaurant_tables
         WHERE id = ?
           AND qr_token = ?
           AND status = 'active'
         LIMIT 1
         FOR UPDATE"
    );

    if (!$lockTable) {

        throw new RuntimeException(
            'Could not prepare table verification.'
        );
    }

    $lockTable->bind_param(
        'is',
        $tableId,
        $token
    );

    $lockTable->execute();

    $lockTable->store_result();

    if ($lockTable->num_rows !== 1) {

        $lockTable->close();

        throw new RuntimeException(
            'This table is no longer available. Please contact staff.'
        );
    }

    $lockTable->close();

    /*
    |--------------------------------------------------------------------------
    | Fetch current menu prices and availability
    |--------------------------------------------------------------------------
    */

    $menuQuery = $conn->prepare(
        "SELECT id, item_name, price, is_available
         FROM restaurant_menu_items
         WHERE id = ?
         LIMIT 1
         FOR UPDATE"
    );

    if (!$menuQuery) {

        throw new RuntimeException(
            'Could not prepare menu verification.'
        );
    }

    $verifiedItems = [];

    $subtotal = 0.00;

    foreach ($normalizedCart as $itemId => $quantity) {

        $itemId = (int)$itemId;
        $quantity = (int)$quantity;

        $menuQuery->bind_param(
            'i',
            $itemId
        );

        $menuQuery->execute();

        $menuQuery->bind_result(
            $dbItemId,
            $dbItemName,
            $dbItemPrice,
            $dbAvailability
        );

        $itemFound = $menuQuery->fetch();

        if (!$itemFound) {

            $menuQuery->free_result();

            throw new RuntimeException(
                'One of the selected menu items no longer exists. Please review your cart.'
            );
        }

        $dbItemId = (int)$dbItemId;

        $dbItemName = (string)$dbItemName;

        $dbItemPrice = (float)$dbItemPrice;

        $dbAvailability = (int)$dbAvailability;

        $menuQuery->free_result();

        if ($dbAvailability !== 1) {

            throw new RuntimeException(
                $dbItemName .
                ' is currently unavailable. Please remove it from your cart.'
            );
        }

        if (
            !is_finite($dbItemPrice) ||
            $dbItemPrice < 0 ||
            $dbItemPrice > 1000000
        ) {

            throw new RuntimeException(
                'A menu item has an invalid price. Please contact staff.'
            );
        }

        $lineTotal = round(
            $dbItemPrice * $quantity,
            2
        );

        $subtotal = round(
            $subtotal + $lineTotal,
            2
        );

        $verifiedItems[] = [
            'id' => $dbItemId,
            'name' => $dbItemName,
            'price' => $dbItemPrice,
            'quantity' => $quantity,
            'line_total' => $lineTotal
        ];
    }

    $menuQuery->close();

    if (
        empty($verifiedItems) ||
        $subtotal <= 0
    ) {

        throw new RuntimeException(
            'Your order total is invalid. Please review your cart.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Calculate order totals
    |--------------------------------------------------------------------------
    */

    $taxAmount = 0.00;

    $discountAmount = 0.00;

    $totalAmount = round(
        $subtotal + $taxAmount - $discountAmount,
        2
    );

    /*
    |--------------------------------------------------------------------------
    | Insert restaurant order
    |--------------------------------------------------------------------------
    */

    $insertOrder = $conn->prepare(
        "INSERT INTO restaurant_orders (
            order_number,
            table_id,
            customer_type,
            user_id,
            booking_id,
            room_id,
            customer_name,
            customer_phone,
            subtotal,
            tax_amount,
            discount_amount,
            total_amount,
            order_status,
            payment_status,
            payment_mode,
            special_instructions
        ) VALUES (
            ?, ?, ?, NULL, NULL, NULL, ?, ?,
            ?, ?, ?, ?, 'pending', 'unpaid', ?, ?
        )"
    );

    if (!$insertOrder) {

        throw new RuntimeException(
            'Could not prepare order creation.'
        );
    }

    $insertOrder->bind_param(
        'sisssddddss',
        $orderNumber,
        $tableId,
        $customerType,
        $customerName,
        $customerPhone,
        $subtotal,
        $taxAmount,
        $discountAmount,
        $totalAmount,
        $paymentMode,
        $specialInstructions
    );

    if (!$insertOrder->execute()) {

        throw new RuntimeException(
            'Could not save your order.'
        );
    }

    $restaurantOrderId = (int)$conn->insert_id;

    $insertOrder->close();

    if ($restaurantOrderId < 1) {

        throw new RuntimeException(
            'The order reference could not be created.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Insert restaurant order items
    |--------------------------------------------------------------------------
    */

    $insertItem = $conn->prepare(
        "INSERT INTO restaurant_order_items (
            restaurant_order_id,
            menu_item_id,
            item_name,
            item_price,
            quantity,
            line_total,
            special_instructions
        ) VALUES (?, ?, ?, ?, ?, ?, NULL)"
    );

    if (!$insertItem) {

        throw new RuntimeException(
            'Could not prepare order items.'
        );
    }

    foreach ($verifiedItems as $item) {

        $itemMenuId = (int)$item['id'];

        $itemName = (string)$item['name'];

        $itemPrice = (float)$item['price'];

        $itemQuantity = (int)$item['quantity'];

        $itemLineTotal = (float)$item['line_total'];

        $insertItem->bind_param(
            'iisdid',
            $restaurantOrderId,
            $itemMenuId,
            $itemName,
            $itemPrice,
            $itemQuantity,
            $itemLineTotal
        );

        if (!$insertItem->execute()) {

            throw new RuntimeException(
                'Could not save an order item.'
            );
        }
    }

    $insertItem->close();

    /*
    |--------------------------------------------------------------------------
    | Insert initial order status log
    |--------------------------------------------------------------------------
    */

    $initialStatus = 'pending';

    $statusNote =
        'Order placed by customer through restaurant QR menu.';

    $insertStatus = $conn->prepare(
        "INSERT INTO restaurant_order_status_logs (
            restaurant_order_id,
            old_status,
            new_status,
            changed_by_admin_id,
            note
        ) VALUES (?, NULL, ?, NULL, ?)"
    );

    if (!$insertStatus) {

        throw new RuntimeException(
            'Could not prepare order status history.'
        );
    }

    $insertStatus->bind_param(
        'iss',
        $restaurantOrderId,
        $initialStatus,
        $statusNote
    );

    if (!$insertStatus->execute()) {

        throw new RuntimeException(
            'Could not save order status history.'
        );
    }

    $insertStatus->close();

    /*
    |--------------------------------------------------------------------------
    | Insert payment record
    |--------------------------------------------------------------------------
    | UPI and card selections are recorded only.
    | Actual online payment processing is not performed here.
    |--------------------------------------------------------------------------
    */

    $paymentStatus = 'pending';

    $insertPayment = $conn->prepare(
        "INSERT INTO restaurant_payments (
            restaurant_order_id,
            amount,
            payment_method,
            payment_status,
            transaction_reference,
            received_by_admin_id
        ) VALUES (?, ?, ?, ?, NULL, NULL)"
    );

    if (!$insertPayment) {

        throw new RuntimeException(
            'Could not prepare payment record.'
        );
    }

    $insertPayment->bind_param(
        'idss',
        $restaurantOrderId,
        $totalAmount,
        $paymentMode,
        $paymentStatus
    );

    if (!$insertPayment->execute()) {

        throw new RuntimeException(
            'Could not save payment information.'
        );
    }

    $insertPayment->close();

    /*
    |--------------------------------------------------------------------------
    | Commit transaction
    |--------------------------------------------------------------------------
    */

    $conn->commit();

    $transactionStarted = false;

    /*
    |--------------------------------------------------------------------------
    | MULTIPLE CUSTOMER ORDERS SESSION
    |--------------------------------------------------------------------------
    | A customer can place multiple orders using the same table QR token.
    | Previous order IDs are preserved.
    |--------------------------------------------------------------------------
    */

    $_SESSION['restaurant_customer_table_token'] = $token;

    if (
        !isset($_SESSION['restaurant_customer_order_ids']) ||
        !is_array($_SESSION['restaurant_customer_order_ids'])
    ) {

        $_SESSION['restaurant_customer_order_ids'] = [];
    }

    // Normalize previously stored order IDs.
    $existingOrderIds = array_filter(
        array_map(
            'intval',
            $_SESSION['restaurant_customer_order_ids']
        ),
        static function (int $id): bool {
            return $id > 0;
        }
    );

    // Preserve earlier orders and append the latest order.
    $existingOrderIds[] = $restaurantOrderId;

    $_SESSION['restaurant_customer_order_ids'] = array_values(
        array_unique($existingOrderIds)
    );

    // Keep the latest order ID for older confirmation-page compatibility.
    $_SESSION['restaurant_customer_order_id'] = $restaurantOrderId;

    // Store the latest order number for convenience.
    $_SESSION['restaurant_customer_order_number'] = $orderNumber;

    // Prevent accidental reuse of the checkout form.
    unset($_SESSION['restaurant_checkout_csrf']);

    /*
    |--------------------------------------------------------------------------
    | Redirect to order confirmation
    |--------------------------------------------------------------------------
    */

    header(
        'Location: ' .
        RESTAURANT_BASE_URL .
        '/order-confirmation.php',
        true,
        303
    );

    exit;

} catch (Throwable $e) {

    /*
    |--------------------------------------------------------------------------
    | Roll back incomplete transaction
    |--------------------------------------------------------------------------
    */

    if ($transactionStarted) {

        try {

            $conn->rollback();

        } catch (Throwable $rollbackError) {

            error_log(
                'HotelLux rollback error: ' .
                $rollbackError->getMessage()
            );
        }
    }

    error_log(
        'HotelLux order placement error: ' .
        $e->getMessage()
    );

    $message = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'Something went wrong while placing your order. Please try again.';

    placeOrderFail(
        $message,
        400
    );
}