<?php
$host = "127.0.0.1";
$user = "root";
$pass = "";
$db = "hotel_booking_new";

$conn = new mysqli($host, $user, $pass, $db, 3306);

if ($conn->connect_error) {
    die("DB Connection Failed: " . $conn->connect_error);
}
?>