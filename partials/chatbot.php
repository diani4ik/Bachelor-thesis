<!-- Menu chatbot widget (answers come from chatbot_api.php / the database) -->
<div id="chatbot">
    <div id="chatbot-panel" role="dialog" aria-label="Menu assistant">
        <div class="chat-head">
            <div>Menu Assistant<small>Answers from our current menu</small></div>
            <button type="button" id="chatbot-close" aria-label="Close">×</button>
        </div>
        <div class="chat-log" id="chat-log" aria-live="polite"></div>
        <div class="chat-chips" id="chat-chips">
            <button type="button">Vegetarian dishes</button>
            <button type="button">Desserts</button>
            <button type="button">Dishes under 7 euro</button>
            <button type="button">Gluten-free dishes</button>
        </div>
        <form class="chat-form" id="chat-form">
            <input type="text" id="chat-input" maxlength="300" placeholder="Ask about our dishes…" autocomplete="off">
            <button type="submit">Send</button>
        </form>
    </div>
    <button type="button" id="chatbot-toggle" aria-label="Open menu assistant">💬</button>
</div>
<script src="js/chatbot.js?v=1" defer></script>
