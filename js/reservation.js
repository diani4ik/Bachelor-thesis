document.addEventListener("DOMContentLoaded", () => {

    const dateField = document.querySelector('[name="date"]');
    const timeField = document.getElementById("timeSelect");
    const guestsField = document.querySelector('[name="guests"]');
    const availabilityInfo = document.getElementById("availabilityInfo");

    // This script is loaded on every page - only run where the reservation form exists
    if (!dateField || !timeField || !guestsField) return;
    // ...and only once, even if the file is included twice
    if (timeField.dataset.ready) return;
    timeField.dataset.ready = "1";

    // Minimum date = today (local date, not UTC)
    const today = new Date();
    today.setMinutes(today.getMinutes() - today.getTimezoneOffset());
    dateField.min = today.toISOString().split("T")[0];

    // Build the time dropdown: availability = can THIS group size still be seated?
    const generateTimeOptions = (availabilityData = null) => {
        const previous = timeField.value;
        timeField.innerHTML = '<option value="">Select Time</option>';

        for (let h = 11; h <= 21; h++) {
            const time = String(h).padStart(2, "0") + ":00";
            const option = document.createElement("option");
            option.value = time;

            if (availabilityData === null) {
                option.textContent = time;
            } else if (availabilityData[time]) {
                option.textContent = `${time} (available)`;
            } else {
                option.textContent = `${time} (no table free)`;
                option.disabled = true;
            }
            timeField.appendChild(option);
        }
        // keep the chosen time if it is still possible
        const keep = [...timeField.options].find(o => o.value === previous && !o.disabled);
        if (keep) timeField.value = previous;
    };

    const loadAvailability = async () => {
        const date = dateField.value;
        const guests = parseInt(guestsField.value, 10) || 0;
        availabilityInfo.textContent = "";

        if (!date || guests < 1) {
            generateTimeOptions();
            return;
        }

        try {
            const res = await fetch(`check_availability.php?date=${encodeURIComponent(date)}&guests=${guests}`);
            const data = await res.json();
            generateTimeOptions(data);

            const freeSlots = Object.values(data).filter(Boolean).length;
            if (freeSlots === 0) {
                availabilityInfo.textContent = `❌ No table for ${guests} guests on this day`;
                availabilityInfo.style.color = "red";
            } else {
                availabilityInfo.textContent = `✅ ${freeSlots} time slot(s) available for ${guests} guests`;
                availabilityInfo.style.color = "green";
            }
        } catch (err) {
            console.error("Error loading availability:", err);
            generateTimeOptions();
        }
    };

    dateField.addEventListener("change", loadAvailability);
    guestsField.addEventListener("change", loadAvailability);
    guestsField.addEventListener("input", loadAvailability);

    // Initial
    generateTimeOptions();
});
