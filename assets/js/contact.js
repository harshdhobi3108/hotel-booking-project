
document.addEventListener("DOMContentLoaded", () => {
    const form = document.getElementById("contactForm");
    const btn = document.getElementById("submitBtn");

    if (!form || !btn) return;

    const originalButtonText = btn.innerHTML;

    form.addEventListener("submit", async (e) => {
        e.preventDefault();

        if (!form.reportValidity()) return;

        const formData = new FormData(form);

        btn.disabled = true;
        btn.innerHTML = "Sending...";
        btn.style.opacity = "0.7";

        try {
            const response = await fetch("send_contact.php", {
                method: "POST",
                body: formData,
                headers: {
                    "X-Requested-With": "XMLHttpRequest"
                }
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(
                    result.message || "Unable to send your message."
                );
            }

            await Swal.fire({
                icon: "success",
                title: "Message Sent",
                text: "Thank you for contacting HotelLux. Our team will get back to you within 24 hours.",
                confirmButtonText: "Continue",
                confirmButtonColor: "#7653a6",
                background: "#ffffff",
                color: "#17243a"
            });

            form.reset();

            // Update the CSRF token after successful delivery
            const tokenField = form.querySelector('[name="csrf_token"]');

            if (tokenField && result.csrf_token) {
                tokenField.value = result.csrf_token;
            }

        } catch (error) {
            await Swal.fire({
                icon: "error",
                title: "Message Not Sent",
                text: error.message || "Something went wrong. Please try again.",
                confirmButtonText: "Try Again",
                confirmButtonColor: "#7653a6",
                background: "#ffffff",
                color: "#17243a"
            });

        } finally {
            btn.disabled = false;
            btn.innerHTML = originalButtonText;
            btn.style.opacity = "1";
        }
    });
});
