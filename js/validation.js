// validation.js

function validateReservationForm() {
    const name = document.querySelector('[name="name"]').value.trim();
    const email = document.querySelector('[name="email"]').value.trim();
    const date = document.querySelector('[name="date"]').value;
    const time = document.querySelector('[name="time"]').value;
    const guests = document.querySelector('[name="guests"]').value;

    if (!name || !email || !date || !time || !guests) {
        alert("Please fill in all required fields.");
        return false;
    }

    // Email check
    const emailPattern = /^[^ ]+@[^ ]+\.[a-z]{2,3}$/;
    if (!email.match(emailPattern)) {
        alert("Invalid email address.");
        return false;
    }

    // Guests check
    if (guests <= 0) {
        alert("Guests must be at least 1.");
        return false;
    }

    return true;
}