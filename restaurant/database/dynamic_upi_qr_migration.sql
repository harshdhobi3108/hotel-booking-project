-- HotelLux Restaurant: Dynamic Razorpay UPI QR payment sessions
-- Run once in the hotel_booking_new database.

CREATE TABLE IF NOT EXISTS restaurant_payment_qr_sessions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    restaurant_order_id INT(11) NOT NULL,
    restaurant_payment_id INT(11) NOT NULL,
    razorpay_qr_id VARCHAR(80) NOT NULL,
    razorpay_payment_id VARCHAR(80) DEFAULT NULL,
    image_url VARCHAR(500) NOT NULL,
    amount_paise BIGINT UNSIGNED NOT NULL,
    status ENUM('active','paid','expired','closed','failed') NOT NULL DEFAULT 'active',
    expires_at DATETIME NOT NULL,
    webhook_event_id VARCHAR(100) DEFAULT NULL,
    created_by_admin_id INT(11) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_restaurant_qr_razorpay_id (razorpay_qr_id),
    UNIQUE KEY uq_restaurant_qr_payment_record (restaurant_payment_id),
    UNIQUE KEY uq_restaurant_qr_payment_id (razorpay_payment_id),
    UNIQUE KEY uq_restaurant_qr_webhook_event (webhook_event_id),
    KEY idx_restaurant_qr_order_status (restaurant_order_id, status),
    KEY idx_restaurant_qr_expiry (status, expires_at),
    CONSTRAINT fk_restaurant_qr_order
        FOREIGN KEY (restaurant_order_id) REFERENCES restaurant_orders(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_restaurant_qr_payment
        FOREIGN KEY (restaurant_payment_id) REFERENCES restaurant_payments(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
