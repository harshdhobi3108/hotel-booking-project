
document.addEventListener("DOMContentLoaded", () => {

  /* ================= SWEET ALERT HELPERS ================= */

  const toast = (icon, title) => {
    Swal.fire({
      toast: true,
      position: "top-end",
      icon,
      title,
      showConfirmButton: false,
      timer: 2500,
      timerProgressBar: true
    });
  };

  const popup = (icon, title, text = "") => {
    return Swal.fire({
      icon,
      title,
      text,
      confirmButtonColor: "#7653a3"
    });
  };

  /* ================= TYPEWRITER ================= */

  const typewriterElement = document.getElementById("typewriter");

  if (typewriterElement) {

    const texts = [
      "Luxury Stays Redefined",
      "Find Your Dream Hotel",
      "Premium Comfort Experience"
    ];

    let textIndex = 0;
    let charIndex = 0;
    let isDeleting = false;

    function typeEffect() {

      const currentText = texts[textIndex];

      typewriterElement.textContent =
        currentText.substring(0, charIndex);

      if (!isDeleting && charIndex < currentText.length) {

        charIndex++;
        setTimeout(typeEffect, 70);

      } else if (isDeleting && charIndex > 0) {

        charIndex--;
        setTimeout(typeEffect, 40);

      } else {

        isDeleting = !isDeleting;

        if (!isDeleting) {
          textIndex = (textIndex + 1) % texts.length;
        }

        setTimeout(typeEffect, 1200);
      }
    }

    typeEffect();
  }

  /* ================= DATE PICKER ================= */

  const checkIn = document.getElementById("check_in");
  const checkOut = document.getElementById("check_out");

  if (
    checkIn &&
    checkOut &&
    typeof flatpickr !== "undefined"
  ) {

    const today = new Date();

    const fpCheckOut = flatpickr(checkOut, {
      dateFormat: "Y-m-d",
      minDate: today
    });

    flatpickr(checkIn, {
      dateFormat: "Y-m-d",
      minDate: today,

      onChange: function (selectedDates, dateStr) {

        fpCheckOut.set("minDate", dateStr);

        if (checkOut.value && checkOut.value <= dateStr) {
          fpCheckOut.clear();
        }
      }
    });
  }

  /* ================= BOOKING FLOW ================= */

  const bookingForm = document.getElementById("bookingForm");

  if (bookingForm) {

    bookingForm.addEventListener("submit", async function (e) {

      e.preventDefault();

      if (bookingForm.dataset.submitting === "true") {
        return;
      }

      const roomInput = document.querySelector('[name="room_id"]');
      const checkInInput = document.querySelector('[name="check_in"]');
      const checkOutInput = document.querySelector('[name="check_out"]');
      const timeInput = document.querySelector('[name="time"]');

      if (!roomInput || !checkInInput || !checkOutInput || !timeInput) {
        popup("error", "Booking Error", "Booking form fields are missing.");
        return;
      }

      const room_id = roomInput.value;
      const check_in = checkInInput.value;
      const check_out = checkOutInput.value;
      const time = timeInput.value;

      if (!room_id || !check_in || !check_out || !time) {
        toast("warning", "Please fill all booking fields");
        return;
      }

      if (check_out <= check_in) {
        toast("warning", "Check-out must be after check-in");
        return;
      }

      bookingForm.dataset.submitting = "true";

      try {

        /* ================= PRELIMINARY AVAILABILITY ================= */

        Swal.fire({
          title: "Checking availability...",
          allowOutsideClick: false,
          didOpen: () => Swal.showLoading()
        });

        const checkRes = await fetch(
          "/hotel-booking/check_availability.php",
          {
            method: "POST",
            credentials: "include",
            headers: {
              "Content-Type": "application/json"
            },
            body: JSON.stringify({
              room_id,
              check_in,
              check_out
            })
          }
        );

        const checkData = await checkRes.json();

        if (!checkRes.ok || !checkData.available) {

          Swal.close();

          await popup(
            "error",
            "Room Unavailable",
            checkData.message || "This room is already booked for the selected dates."
          );

          bookingForm.dataset.submitting = "false";
          return;
        }

        /* ================= CREATE RAZORPAY ORDER ================= */

        const response = await fetch(
          "/hotel-booking/create_order.php",
          {
            method: "POST",
            credentials: "include",
            headers: {
              "Content-Type": "application/json"
            },
            body: JSON.stringify({
              room_id,
              check_in,
              check_out,
              time
            })
          }
        );

        const data = await response.json();

        Swal.close();

        if (!response.ok || !data.success || data.error) {
          throw new Error(data.error || "Unable to create payment order.");
        }

        if (!data.order_id || !data.amount || !data.key) {
          throw new Error("Payment gateway returned incomplete order details.");
        }

        if (typeof Razorpay === "undefined") {
          throw new Error("Razorpay checkout could not be loaded. Please refresh the page.");
        }

        /* ================= RAZORPAY CHECKOUT ================= */

        const options = {

          key: data.key,
          amount: data.amount,
          currency: "INR",

          name: "HotelLux",
          description: "Hotel Room Booking",

          order_id: data.order_id,

          handler: async function (paymentResponse) {

            try {

              Swal.fire({
                title: "Verifying payment...",
                text: "Please do not close this page.",
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: () => Swal.showLoading()
              });

              /* ================= VERIFY PAYMENT ================= */

              const verifyRes = await fetch(
                "/hotel-booking/verify_payment.php",
                {
                  method: "POST",
                  credentials: "include",
                  headers: {
                    "Content-Type": "application/json"
                  },
                  body: JSON.stringify({

                    razorpay_order_id:
                      paymentResponse.razorpay_order_id,

                    razorpay_payment_id:
                      paymentResponse.razorpay_payment_id,

                    razorpay_signature:
                      paymentResponse.razorpay_signature

                  })
                }
              );

              const verifyData = await verifyRes.json();

              Swal.close();

              /* ================= REFUND REQUIRED ================= */

              if (verifyData.status === "refund_required") {

                bookingForm.dataset.submitting = "false";

                await Swal.fire({
                  icon: "warning",
                  title: "Payment Received",
                  text: "Unfortunately, the room became unavailable before confirmation. Your payment has been recorded. Please contact HotelLux for refund assistance.",
                  confirmButtonColor: "#7653a3"
                });

                window.location.href =
                  "/hotel-booking/my-bookings.php";

                return;
              }

              /* ================= PAYMENT ERROR ================= */

              if (
                !verifyRes.ok ||
                verifyData.status !== "success"
              ) {

                throw new Error(
                  verifyData.message ||
                  "Payment verification failed."
                );
              }

              /* ================= BOOKING SUCCESS ================= */

              await Swal.fire({
                icon: "success",
                title: "Booking Confirmed!",
                text: "Your room has been booked successfully.",
                confirmButtonColor: "#7653a3"
              });

              window.location.href =
                "/hotel-booking/my-bookings.php";

            } catch (error) {

              Swal.close();

              bookingForm.dataset.submitting = "false";

              await popup(
                "error",
                "Payment Verification Issue",
                error.message + " If your money was deducted, please contact HotelLux before attempting another payment."
              );
            }
          },

          modal: {

            ondismiss: function () {

              bookingForm.dataset.submitting = "false";

              toast(
                "info",
                "Payment window closed. Your temporary room hold will expire after 15 minutes."
              );
            }
          },

          theme: {
            color: "#7653a3"
          }
        };

        const razorpay = new Razorpay(options);

        razorpay.on("payment.failed", function (response) {

          bookingForm.dataset.submitting = "false";

          popup(
            "error",
            "Payment Failed",
            response.error.description ||
            "Your payment could not be completed. Please try again."
          );
        });

        razorpay.open();

      } catch (error) {

        Swal.close();

        bookingForm.dataset.submitting = "false";

        popup(
          "error",
          "Something Went Wrong",
          error.message || "Please try again."
        );
      }
    });
  }

});
