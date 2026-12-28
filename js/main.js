// main.js

document.addEventListener("DOMContentLoaded", () => {
    console.log("App loaded");

    // Highlight active link
    const links = document.querySelectorAll("a");
    links.forEach(link => {
        if (link.href === window.location.href) {
            link.style.fontWeight = "bold";
        }
    });
});