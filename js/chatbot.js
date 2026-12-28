// Chat widget: sends the question to chatbot_api.php and shows the answer.
// All text is inserted with textContent (never innerHTML), so nothing typed
// by a user or stored in the database can inject HTML or scripts.
document.addEventListener("DOMContentLoaded", () => {
    const root = document.getElementById("chatbot");
    if (!root || root.dataset.ready) return;
    root.dataset.ready = "1";

    const log = document.getElementById("chat-log");
    const form = document.getElementById("chat-form");
    const input = document.getElementById("chat-input");
    let greeted = false;

    const addMessage = (who, text, list = []) => {
        const msg = document.createElement("div");
        msg.className = "chat-msg " + who;
        msg.textContent = text;
        if (list.length) {
            const ul = document.createElement("ul");
            list.forEach(line => {
                const li = document.createElement("li");
                li.textContent = line;
                ul.appendChild(li);
            });
            msg.appendChild(ul);
        }
        log.appendChild(msg);
        log.scrollTop = log.scrollHeight;
    };

    const ask = async (question) => {
        question = question.trim();
        if (!question) return;
        addMessage("user", question);
        input.value = "";
        try {
            const res = await fetch("chatbot_api.php", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ message: question })
            });
            const data = await res.json();
            addMessage("bot", data.reply, data.list || []);
        } catch (err) {
            addMessage("bot", "Sorry, I can't reach the menu right now. Please ask our staff.");
        }
    };

    const toggle = (open) => {
        root.classList.toggle("open", open);
        if (open && !greeted) {
            greeted = true;
            addMessage("bot", "Hi! 👋 Ask me about our dishes – ingredients, vegetarian options, desserts or prices.");
        }
        if (open) input.focus();
    };

    document.getElementById("chatbot-toggle").addEventListener("click", () => toggle(!root.classList.contains("open")));
    document.getElementById("chatbot-close").addEventListener("click", () => toggle(false));
    form.addEventListener("submit", (e) => { e.preventDefault(); ask(input.value); });
    document.querySelectorAll("#chat-chips button").forEach(b => b.addEventListener("click", () => ask(b.textContent)));
});
