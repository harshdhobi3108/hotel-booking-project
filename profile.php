
<?php
require_once("includes/config.php");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_email'])) {
    header("Location: /hotel-booking/auth/login.php");
    exit();
}

$name    = $_SESSION['user_name'] ?? 'Guest';
$email   = $_SESSION['user_email'];
$user_id = (int)($_SESSION['user_id'] ?? 0);
$picture = $_SESSION['user_picture'] ?? 'https://ui-avatars.com/api/?name=' . urlencode($name) . '&background=29234b&color=ffffff&size=160';

include("includes/header.php");

// ================= USER DATA =================
$accountType = $_SESSION['login_type'] ?? 'HotelLux Member';

// ================= BOOKINGS =================
$query = "
SELECT
    o.id AS order_id,
    r.name,
    r.price,
    o.amount,
    o.booking_status,
    o.refund_amount,
    o.created_at,
    o.booking_date,
    o.check_out,
    o.booking_time
FROM orders o
JOIN rooms r ON o.room_id = r.id
WHERE o.user_id = ?
AND (
    o.booking_status = 'confirmed'
    OR (o.booking_status = 'cancelled' AND o.booking_date >= CURDATE())
)
ORDER BY o.created_at DESC
";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$totalBookings = 0;
$totalSpent = 0;
$confirmedBookings = 0;
$cancelledBookings = 0;
$bookings = [];

while ($row = $result->fetch_assoc()) {
    $bookings[] = $row;
    $totalBookings++;

    // Booking amount, not the room's current listed price
    $totalSpent += (float)$row['amount'];

    if ($row['booking_status'] === 'confirmed') {
        $confirmedBookings++;
    } elseif ($row['booking_status'] === 'cancelled') {
        $cancelledBookings++;
    }
}
?>

<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap');

#hl-profile {
    --navy: #17152d;
    --purple: #7161a8;
    --purple-dark: #554582;
    --text: #25243a;
    --muted: #77768a;
    --border: #eae9f0;
    --surface: #ffffff;
    --page: #f7f7fa;
    font-family: 'DM Sans', sans-serif;
    color: var(--text);
    background: var(--page);
    min-height: 80vh;
    padding: 42px 20px 75px;
}

#hl-profile * {
    box-sizing: border-box;
}

#hl-profile .profile-container {
    width: 100%;
    max-width: 1240px;
    margin: 0 auto;
}

#hl-profile .page-heading {
    margin-bottom: 25px;
}

#hl-profile .eyebrow {
    color: var(--purple);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
    margin-bottom: 8px;
}

#hl-profile .page-heading h1 {
    font-family: 'Playfair Display', serif;
    font-size: clamp(30px, 4vw, 40px);
    font-weight: 600;
    margin: 0 0 7px;
    color: var(--navy);
}

#hl-profile .page-heading p {
    margin: 0;
    color: var(--muted);
    font-size: 14px;
}

/* PROFILE HERO */
#hl-profile .profile-hero {
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
    padding: 32px 36px;
    border-radius: 17px;
    color: #fff;
    background: linear-gradient(115deg, #19172f 0%, #292344 62%, #514477 100%);
    box-shadow: 0 12px 35px rgba(30, 25, 58, .12);
    margin-bottom: 25px;
}

#hl-profile .profile-hero::after {
    content: "";
    position: absolute;
    width: 320px;
    height: 320px;
    border: 1px solid rgba(255,255,255,.09);
    border-radius: 50%;
    right: 12%;
    top: -205px;
    box-shadow: 0 0 0 35px rgba(255,255,255,.025),
                0 0 0 70px rgba(255,255,255,.02);
    pointer-events: none;
}

#hl-profile .hero-user {
    display: flex;
    align-items: center;
    gap: 22px;
    min-width: 0;
    position: relative;
    z-index: 1;
}

#hl-profile .avatar-wrap {
    width: 86px;
    height: 86px;
    flex-shrink: 0;
    padding: 4px;
    border-radius: 50%;
    background: rgba(255,255,255,.2);
}

#hl-profile .avatar {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 50%;
    border: 3px solid rgba(255,255,255,.9);
}

#hl-profile .hero-user h2 {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 600;
    margin: 0 0 6px;
    color: #fff;
    overflow-wrap: anywhere;
}

#hl-profile .hero-user p {
    color: rgba(255,255,255,.75);
    margin: 0 0 12px;
    font-size: 13px;
    overflow-wrap: anywhere;
}

#hl-profile .member-badge {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    border: 1px solid rgba(255,255,255,.22);
    background: rgba(255,255,255,.1);
    color: #fff;
    padding: 6px 11px;
    border-radius: 30px;
    font-size: 11px;
    font-weight: 700;
}

#hl-profile .member-badge span {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #8de0b1;
}

#hl-profile .hero-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    position: relative;
    z-index: 1;
}

#hl-profile .btn {
    border: 0;
    text-decoration: none;
    cursor: pointer;
    border-radius: 8px;
    padding: 12px 17px;
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: .2s ease;
}

#hl-profile .btn-edit {
    background: #fff;
    color: var(--navy);
}

#hl-profile .btn-edit:hover {
    background: #efedf6;
    transform: translateY(-2px);
}

#hl-profile .btn-logout {
    color: #fff;
    border: 1px solid rgba(255,255,255,.3);
    background: rgba(255,255,255,.08);
}

#hl-profile .btn-logout:hover {
    background: rgba(255,255,255,.17);
}

/* STATS */
#hl-profile .stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 25px;
}

#hl-profile .stat-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 21px;
    display: flex;
    align-items: center;
    gap: 15px;
    min-width: 0;
    box-shadow: 0 3px 12px rgba(30,25,58,.025);
}

#hl-profile .stat-icon {
    width: 45px;
    height: 45px;
    border-radius: 12px;
    display: grid;
    place-items: center;
    background: #f0edf8;
    color: var(--purple-dark);
    font-size: 19px;
    flex-shrink: 0;
}

#hl-profile .stat-card:nth-child(2) .stat-icon {
    background: #eaf6ef;
    color: #32865b;
}

#hl-profile .stat-card:nth-child(3) .stat-icon {
    background: #fff4e8;
    color: #b9782d;
}

#hl-profile .stat-card:nth-child(4) .stat-icon {
    background: #fceeee;
    color: #ba5a60;
}

#hl-profile .stat-card strong {
    display: block;
    color: var(--navy);
    font-size: 23px;
    line-height: 1.2;
    font-weight: 800;
    overflow-wrap: anywhere;
}

#hl-profile .stat-card p {
    color: var(--muted);
    font-size: 11px;
    font-weight: 600;
    margin: 5px 0 0;
}

/* MAIN GRID */
#hl-profile .content-grid {
    display: grid;
    grid-template-columns: 320px minmax(0, 1fr);
    gap: 22px;
    align-items: start;
}

#hl-profile .left-column,
#hl-profile .right-column {
    display: grid;
    gap: 20px;
    min-width: 0;
}

#hl-profile .panel {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 23px;
    box-shadow: 0 3px 12px rgba(30,25,58,.025);
    min-width: 0;
}

#hl-profile .panel-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 21px;
}

#hl-profile .panel-heading h3 {
    margin: 0;
    color: var(--navy);
    font-size: 16px;
    font-weight: 800;
}

#hl-profile .panel-heading p {
    margin: 5px 0 0;
    color: var(--muted);
    font-size: 11px;
}

#hl-profile .account-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 0;
    border-bottom: 1px solid #f0eff4;
}

#hl-profile .account-row:last-child {
    border-bottom: 0;
    padding-bottom: 0;
}

#hl-profile .account-label {
    color: var(--muted);
    font-size: 12px;
}

#hl-profile .account-value {
    color: var(--text);
    font-size: 12px;
    font-weight: 700;
    text-align: right;
    overflow-wrap: anywhere;
    max-width: 65%;
}

#hl-profile .active-status {
    color: #278653;
    background: #eaf7ef;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 10px;
}

/* SETTINGS */
#hl-profile .settings-item {
    width: 100%;
    border: 1px solid var(--border);
    background: #fff;
    border-radius: 9px;
    padding: 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    cursor: pointer;
    font-family: inherit;
    color: var(--text);
    text-align: left;
    transition: .2s ease;
    margin-bottom: 10px;
}

#hl-profile .settings-item:last-child {
    margin-bottom: 0;
}

#hl-profile .settings-item:hover {
    border-color: #c9c1dd;
    background: #faf9fd;
}

#hl-profile .settings-item strong {
    display: block;
    font-size: 12px;
    margin-bottom: 4px;
}

#hl-profile .settings-item small {
    display: block;
    color: var(--muted);
    font-size: 10px;
}

#hl-profile .settings-item .arrow {
    color: var(--purple);
    font-size: 19px;
}

/* BOOKING CARDS */
#hl-profile .booking-card {
    border: 1px solid var(--border);
    border-radius: 11px;
    padding: 19px;
    margin-bottom: 13px;
    transition: .2s ease;
}

#hl-profile .booking-card:last-child {
    margin-bottom: 0;
}

#hl-profile .booking-card:hover {
    border-color: #d5cee5;
    box-shadow: 0 6px 18px rgba(30,25,58,.045);
}

#hl-profile .booking-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 17px;
}

#hl-profile .booking-title {
    min-width: 0;
}

#hl-profile .booking-title h4 {
    color: var(--navy);
    font-size: 15px;
    font-weight: 800;
    margin: 0 0 6px;
    overflow-wrap: anywhere;
}

#hl-profile .booking-reference {
    color: var(--muted);
    font-size: 10px;
}

#hl-profile .status {
    padding: 6px 10px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

#hl-profile .status.confirmed {
    color: #247a4d;
    background: #eaf7ef;
}

#hl-profile .status.cancelled {
    color: #a9474d;
    background: #fceeee;
}

#hl-profile .stay-details {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    padding: 15px 0;
    border-top: 1px solid #f0eff4;
    border-bottom: 1px solid #f0eff4;
}

#hl-profile .stay-detail span {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-bottom: 6px;
}

#hl-profile .stay-detail strong {
    display: block;
    color: var(--text);
    font-size: 12px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

#hl-profile .booking-bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-top: 15px;
}

#hl-profile .booking-price span {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-bottom: 4px;
}

#hl-profile .booking-price strong {
    font-size: 17px;
    color: var(--navy);
    font-weight: 800;
}

#hl-profile .booking-actions {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
    justify-content: flex-end;
}

#hl-profile .action-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid var(--border);
    color: var(--text);
    text-decoration: none;
    border-radius: 7px;
    padding: 9px 11px;
    font-size: 10px;
    font-weight: 700;
    transition: .2s ease;
}

#hl-profile .action-link:hover {
    border-color: var(--purple);
    color: var(--purple-dark);
    background: #faf9fd;
}

#hl-profile .action-link.primary {
    color: #fff;
    background: var(--purple-dark);
    border-color: var(--purple-dark);
}

#hl-profile .action-link.primary:hover {
    background: #403465;
}

#hl-profile .action-link.cancel {
    color: #b64b51;
    border-color: #f0dada;
}

#hl-profile .action-link.cancel:hover {
    background: #fff5f5;
}

#hl-profile .cancel-policy {
    margin-top: 12px;
    padding: 10px 12px;
    border-radius: 7px;
    font-size: 10px;
    line-height: 1.6;
}

#hl-profile .cancel-policy.free {
    background: #edf8f1;
    color: #28764c;
}

#hl-profile .cancel-policy.warning {
    background: #fff5e9;
    color: #9a692b;
}

#hl-profile .refund-note {
    color: #a9474d;
    font-size: 11px;
    margin-top: 10px;
}

#hl-profile .empty-state {
    text-align: center;
    padding: 42px 15px;
}

#hl-profile .empty-icon {
    width: 58px;
    height: 58px;
    display: grid;
    place-items: center;
    margin: 0 auto 15px;
    border-radius: 50%;
    background: #f0edf8;
    color: var(--purple-dark);
    font-size: 24px;
}

#hl-profile .empty-state h4 {
    color: var(--navy);
    font-size: 16px;
    margin: 0 0 7px;
}

#hl-profile .empty-state p {
    color: var(--muted);
    font-size: 12px;
    margin: 0 0 18px;
}

#hl-profile .empty-state a {
    display: inline-block;
    background: var(--purple-dark);
    color: #fff;
    padding: 11px 17px;
    border-radius: 7px;
    text-decoration: none;
    font-size: 11px;
    font-weight: 700;
}

/* ALERT */
#hl-profile .success-alert {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px 17px;
    border: 1px solid #cce8d5;
    background: #edf8f1;
    color: #28764c;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 20px;
}

/* MODAL */
#hl-profile-modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 99999;
    background: rgba(17, 15, 33, .66);
    backdrop-filter: blur(5px);
    padding: 20px;
    align-items: center;
    justify-content: center;
    overflow-y: auto;
}

#hl-profile-modal.show {
    display: flex;
}

#hl-profile-modal .modal-box {
    width: 100%;
    max-width: 540px;
    max-height: 90vh;
    overflow-y: auto;
    background: #fff;
    border-radius: 15px;
    box-shadow: 0 20px 70px rgba(0,0,0,.2);
    animation: profileModalIn .2s ease;
}

@keyframes profileModalIn {
    from { opacity: 0; transform: translateY(12px); }
    to { opacity: 1; transform: translateY(0); }
}

#hl-profile-modal .modal-header {
    padding: 22px 25px;
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
}

#hl-profile-modal .modal-header h2 {
    color: var(--navy);
    font-family: 'Playfair Display', serif;
    font-size: 23px;
    margin: 0;
}

#hl-profile-modal .close-modal {
    width: 34px;
    height: 34px;
    border: 0;
    background: #f3f2f6;
    border-radius: 50%;
    cursor: pointer;
    font-size: 19px;
    color: var(--text);
}

#hl-profile-modal .modal-body {
    padding: 24px 25px;
}

#hl-profile-modal .form-section + .form-section {
    border-top: 1px solid var(--border);
    margin-top: 24px;
    padding-top: 22px;
}

#hl-profile-modal .form-section h3 {
    font-size: 14px;
    color: var(--navy);
    margin: 0 0 5px;
}

#hl-profile-modal .form-section > p {
    font-size: 11px;
    color: var(--muted);
    margin: 0 0 16px;
}

#hl-profile-modal .form-group {
    margin-bottom: 14px;
}

#hl-profile-modal label {
    display: block;
    font-size: 11px;
    color: var(--text);
    font-weight: 700;
    margin-bottom: 7px;
}

#hl-profile-modal input {
    width: 100%;
    border: 1px solid #e4e2eb;
    border-radius: 8px;
    padding: 12px 13px;
    font-family: inherit;
    font-size: 12px;
    outline: none;
    background: #fff;
    color: var(--text);
}

#hl-profile-modal input:focus {
    border-color: var(--purple);
    box-shadow: 0 0 0 3px rgba(113,97,168,.1);
}

#hl-profile-modal input[type="file"] {
    background: #faf9fc;
}

#hl-profile-modal .modal-submit {
    width: 100%;
    border: 0;
    background: var(--purple-dark);
    color: #fff;
    padding: 12px 15px;
    border-radius: 8px;
    font-family: inherit;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s ease;
}

#hl-profile-modal .modal-submit:hover {
    background: #403465;
}

#hl-profile-modal .modal-footer {
    padding: 0 25px 24px;
}

#hl-profile-modal .modal-close-btn {
    width: 100%;
    background: #f3f2f6;
    border: 0;
    border-radius: 8px;
    padding: 11px;
    color: var(--text);
    font-family: inherit;
    font-weight: 700;
    font-size: 11px;
    cursor: pointer;
}

/* RESPONSIVE */
@media (max-width: 1000px) {
    #hl-profile .content-grid {
        grid-template-columns: 280px minmax(0, 1fr);
    }

    #hl-profile .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 760px) {
    #hl-profile {
        padding: 28px 14px 55px;
    }

    #hl-profile .profile-hero {
        align-items: flex-start;
        flex-direction: column;
        padding: 25px 22px;
    }

    #hl-profile .hero-actions {
        width: 100%;
    }

    #hl-profile .hero-actions .btn {
        flex: 1;
    }

    #hl-profile .content-grid {
        grid-template-columns: 1fr;
    }

    #hl-profile .left-column {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 520px) {
    #hl-profile .left-column {
        grid-template-columns: 1fr;
    }

    #hl-profile .hero-user {
        align-items: flex-start;
        gap: 14px;
    }

    #hl-profile .avatar-wrap {
        width: 66px;
        height: 66px;
    }

    #hl-profile .hero-user h2 {
        font-size: 22px;
    }

    #hl-profile .stats-grid {
        gap: 10px;
    }

    #hl-profile .stat-card {
        padding: 14px 11px;
        gap: 10px;
    }

    #hl-profile .stat-icon {
        width: 37px;
        height: 37px;
        font-size: 15px;
    }

    #hl-profile .stat-card strong {
        font-size: 19px;
    }

    #hl-profile .stat-card p {
        font-size: 10px;
    }

    #hl-profile .panel {
        padding: 17px;
    }

    #hl-profile .booking-top {
        flex-direction: column;
        gap: 9px;
    }

    #hl-profile .stay-details {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    #hl-profile .booking-bottom {
        align-items: flex-start;
        flex-direction: column;
    }

    #hl-profile .booking-actions {
        justify-content: flex-start;
        width: 100%;
    }

    #hl-profile .action-link {
        flex: 1;
    }

    #hl-profile-modal .modal-body {
        padding: 20px;
    }

    #hl-profile-modal .modal-header {
        padding: 18px 20px;
    }

    #hl-profile-modal .modal-footer {
        padding: 0 20px 20px;
    }
}
</style>

<div id="hl-profile">
    <div class="profile-container">

        <div class="page-heading">
            <div class="eyebrow">Guest Account</div>
            <h1>My Profile</h1>
            <p>Manage your account, view your reservations and stay information.</p>
        </div>

        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'cancel_success') { ?>
            <div class="success-alert">
                <span>✓</span>
                Your reservation has been cancelled successfully.
            </div>
        <?php } ?>

        <!-- PROFILE HERO -->
        <section class="profile-hero">

            <div class="hero-user">
                <div class="avatar-wrap">
                    <img
                        src="<?php echo htmlspecialchars($picture, ENT_QUOTES, 'UTF-8'); ?>"
                        class="avatar"
                        alt="Profile photo"
                    >
                </div>

                <div>
                    <h2><?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?></h2>
                    <p><?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?></p>

                    <span class="member-badge">
                        <span></span>
                        HotelLux Guest
                    </span>
                </div>
            </div>

            <div class="hero-actions">
                <button type="button" class="btn btn-edit" onclick="openProfileModal()">
                    ✎ Edit Profile
                </button>

                <a href="/hotel-booking/auth/logout.php" class="btn btn-logout">
                    ↗ Logout
                </a>
            </div>

        </section>

        <!-- STATISTICS -->
        <section class="stats-grid">

            <div class="stat-card">
                <div class="stat-icon">▤</div>
                <div>
                    <strong><?php echo $totalBookings; ?></strong>
                    <p>Total Reservations</p>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">✓</div>
                <div>
                    <strong><?php echo $confirmedBookings; ?></strong>
                    <p>Confirmed</p>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">₹</div>
                <div>
                    <strong>₹<?php echo number_format($totalSpent, 0); ?></strong>
                    <p>Total Booking Value</p>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">↶</div>
                <div>
                    <strong><?php echo $cancelledBookings; ?></strong>
                    <p>Cancelled</p>
                </div>
            </div>

        </section>

        <!-- MAIN CONTENT -->
        <div class="content-grid">

            <!-- LEFT COLUMN -->
            <div class="left-column">

                <section class="panel">
                    <div class="panel-heading">
                        <div>
                            <h3>Account Information</h3>
                            <p>Your registered account details</p>
                        </div>
                    </div>

                    <div class="account-row">
                        <span class="account-label">Full Name</span>
                        <span class="account-value">
                            <?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>

                    <div class="account-row">
                        <span class="account-label">Email Address</span>
                        <span class="account-value">
                            <?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>

                    <div class="account-row">
                        <span class="account-label">Account Type</span>
                        <span class="account-value">
                            <?php echo htmlspecialchars($accountType, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>

                    <div class="account-row">
                        <span class="account-label">Account Status</span>
                        <span class="account-value">
                            <span class="active-status">Active</span>
                        </span>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-heading">
                        <div>
                            <h3>Account Settings</h3>
                            <p>Manage your personal information</p>
                        </div>
                    </div>

                    <button type="button" class="settings-item" onclick="openProfileModal()">
                        <span>
                            <strong>Edit Personal Details</strong>
                            <small>Update your name and profile photo</small>
                        </span>
                        <span class="arrow">›</span>
                    </button>

                    <button type="button" class="settings-item" onclick="openProfileModal('password')">
                        <span>
                            <strong>Change Password</strong>
                            <small>Update your account password</small>
                        </span>
                        <span class="arrow">›</span>
                    </button>
                </section>

            </div>

            <!-- RIGHT COLUMN -->
            <div class="right-column">

                <section class="panel">

                    <div class="panel-heading">
                        <div>
                            <h3>Your Reservations</h3>
                            <p>View and manage your hotel bookings</p>
                        </div>
                    </div>

                    <?php if (empty($bookings)) { ?>

                        <div class="empty-state">
                            <div class="empty-icon">▤</div>
                            <h4>No reservations yet</h4>
                            <p>Your hotel reservations will appear here once you make a booking.</p>
                            <a href="/hotel-booking/rooms.php">Explore Our Rooms</a>
                        </div>

                    <?php } else { ?>

                        <?php foreach ($bookings as $b) { ?>

                            <?php
                            $checkin_datetime = $b['booking_date'] . ' ' . $b['booking_time'];
                            $checkin = strtotime($checkin_datetime);
                            $free_cancel_deadline = $checkin - (48 * 3600);
                            $current_time = time();
                            $is_free_cancel = $current_time <= $free_cancel_deadline;

                            $bookingAmount = (float)$b['amount'];
                            ?>

                            <article class="booking-card">

                                <div class="booking-top">
                                    <div class="booking-title">
                                        <h4><?php echo htmlspecialchars($b['name'], ENT_QUOTES, 'UTF-8'); ?></h4>
                                        <span class="booking-reference">
                                            Reservation #<?php echo (int)$b['order_id']; ?>
                                            · Booked <?php echo date("d M Y", strtotime($b['created_at'])); ?>
                                        </span>
                                    </div>

                                    <?php if ($b['booking_status'] === 'cancelled') { ?>
                                        <span class="status cancelled">Cancelled</span>
                                    <?php } else { ?>
                                        <span class="status confirmed">Confirmed</span>
                                    <?php } ?>
                                </div>

                                <div class="stay-details">

                                    <div class="stay-detail">
                                        <span>Check-in</span>
                                        <strong><?php echo date("d M Y", strtotime($b['booking_date'])); ?></strong>
                                    </div>

                                    <div class="stay-detail">
                                        <span>Check-out</span>
                                        <strong><?php echo date("d M Y", strtotime($b['check_out'])); ?></strong>
                                    </div>

                                    <div class="stay-detail">
                                        <span>Check-in Time</span>
                                        <strong><?php echo htmlspecialchars(date("h:i A", strtotime($b['booking_time'])), ENT_QUOTES, 'UTF-8'); ?></strong>
                                    </div>

                                </div>

                                <?php if ($b['booking_status'] === 'confirmed') { ?>

                                    <?php if ($is_free_cancel) { ?>
                                        <div class="cancel-policy free">
                                            Free cancellation available until
                                            <strong><?php echo date("d M Y, h:i A", $free_cancel_deadline); ?></strong>
                                        </div>
                                    <?php } else { ?>
                                        <div class="cancel-policy warning">
                                            The free cancellation window has passed. A partial refund may apply according to the cancellation policy.
                                        </div>
                                    <?php } ?>

                                <?php } else { ?>

                                    <div class="refund-note">
                                        Refund amount: ₹<?php echo number_format((float)$b['refund_amount'], 2); ?>
                                    </div>

                                <?php } ?>

                                <div class="booking-bottom">

                                    <div class="booking-price">
                                        <span>Booking Amount</span>
                                        <strong>₹<?php echo number_format($bookingAmount, 2); ?></strong>
                                    </div>

                                    <div class="booking-actions">

                                        <a
                                            href="/hotel-booking/my-bookings.php?id=<?php echo (int)$b['order_id']; ?>"
                                            class="action-link primary"
                                        >
                                            View Booking →
                                        </a>

                                        <a
                                            href="/hotel-booking/invoice.php?id=<?php echo (int)$b['order_id']; ?>"
                                            class="action-link"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            Invoice
                                        </a>

                                        <?php if ($b['booking_status'] === 'confirmed') { ?>
                                            <a
                                                href="/hotel-booking/cancel_booking.php?id=<?php echo (int)$b['order_id']; ?>"
                                                onclick="return confirm('Are you sure you want to cancel this reservation?')"
                                                class="action-link cancel"
                                            >
                                                Cancel
                                            </a>
                                        <?php } ?>

                                    </div>

                                </div>

                            </article>

                        <?php } ?>

                    <?php } ?>

                </section>

            </div>

        </div>

    </div>
</div>

<!-- EDIT PROFILE MODAL -->
<div id="hl-profile-modal" onclick="if(event.target === this) closeProfileModal()">

    <div class="modal-box">

        <div class="modal-header">
            <h2>Account Settings</h2>
            <button type="button" class="close-modal" onclick="closeProfileModal()">×</button>
        </div>

        <div class="modal-body">

            <!-- UPDATE PROFILE -->
            <div class="form-section" id="profileEditSection">

                <h3>Personal Information</h3>
                <p>Update your profile details and profile photo.</p>

                <form action="/hotel-booking/update_profile.php" method="POST" enctype="multipart/form-data">

                    <div class="form-group">
                        <label for="profileName">Full Name</label>
                        <input
                            type="text"
                            id="profileName"
                            name="name"
                            value="<?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="profilePhoto">Profile Photo</label>
                        <input
                            type="file"
                            id="profilePhoto"
                            name="profile_pic"
                            accept="image/jpeg,image/png,image/webp"
                        >
                    </div>

                    <button type="submit" class="modal-submit">
                        Save Profile Changes
                    </button>

                </form>

            </div>

            <!-- CHANGE PASSWORD -->
            <div class="form-section" id="passwordEditSection">

                <h3>Change Password</h3>
                <p>Enter your current password and choose a new one.</p>

                <form action="/hotel-booking/change_password.php" method="POST">

                    <div class="form-group">
                        <label for="oldPassword">Current Password</label>
                        <input
                            type="password"
                            id="oldPassword"
                            name="old_password"
                            placeholder="Enter current password"
                            autocomplete="current-password"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="newPassword">New Password</label>
                        <input
                            type="password"
                            id="newPassword"
                            name="new_password"
                            placeholder="Enter new password"
                            autocomplete="new-password"
                            required
                        >
                    </div>

                    <button type="submit" class="modal-submit">
                        Update Password
                    </button>

                </form>

            </div>

        </div>

        <div class="modal-footer">
            <button type="button" class="modal-close-btn" onclick="closeProfileModal()">
                Close
            </button>
        </div>

    </div>
</div>

<script>
function openProfileModal(section = 'profile') {
    const modal = document.getElementById('hl-profile-modal');
    const profileSection = document.getElementById('profileEditSection');
    const passwordSection = document.getElementById('passwordEditSection');

    modal.classList.add('show');

    if (section === 'password') {
        passwordSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } else {
        profileSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    document.body.style.overflow = 'hidden';
}

function closeProfileModal() {
    document.getElementById('hl-profile-modal').classList.remove('show');
    document.body.style.overflow = '';
}

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeProfileModal();
    }
});
</script>

<?php include("includes/footer.php"); ?>
