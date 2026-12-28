// menu.js

document.addEventListener("DOMContentLoaded", () => {
    const checkboxes = document.querySelectorAll('input[type="checkbox"]');

    checkboxes.forEach(box => {
        box.addEventListener("change", () => {
            if (box.checked) {
                box.parentElement.style.backgroundColor = "#d4edda";
            } else {
                box.parentElement.style.backgroundColor = "";
            }
        });
    });
});