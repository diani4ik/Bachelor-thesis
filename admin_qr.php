<?php
require 'php/auth.php';
requireAdmin();

// ---------------------------------------------------------------
// Which address must the QR code contain?
// "localhost" only works on this laptop. A phone in the same Wi-Fi
// needs the laptop's network (LAN) IP address, e.g. 192.168.1.23.
// ---------------------------------------------------------------
$detectedIp = gethostbyname(gethostname());           // LAN IP of this computer (works on Windows/XAMPP)
$requestHost = $_SERVER['HTTP_HOST'] ?? 'localhost';  // host used in the browser right now
$isLocal = preg_match('/^(localhost|127\.|\[?::1)/', $requestHost);

$host = trim($_GET['host'] ?? '');
if ($host === '' || !preg_match('/^[A-Za-z0-9.\-:\[\]]{1,100}$/', $host)) {
    // Default: the IP the browser already uses, or the detected LAN IP when opened via localhost
    $host = $isLocal ? $detectedIp : $requestHost;
}

$projectPath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$menuUrl = 'http://' . $host . $projectPath . '/qr-menu.php';

include 'partials/header.php';
include 'partials/admin_nav.php';
?>

<section class="container admin-section">
    <div class="qr-box">
        <h2>Scan to open our menu</h2>
        <div id="qrcode" data-url="<?= h($menuUrl) ?>"></div>
        <p class="qr-url"><?= h($menuUrl) ?></p>

        <div class="qr-no-print">
            <form method="GET" class="inline-fields" style="justify-content:center; margin-top:15px;">
                <label>Host / IP address
                    <input type="text" name="host" value="<?= h($host) ?>" size="22">
                </label>
                <button type="submit" class="btn small primary">Update QR code</button>
            </form>

            <div class="success-actions" style="margin-top:15px; justify-content:center;">
                <a id="qr-download" class="btn small secondary" download="menu-qr.png">⬇ Download PNG</a>
                <button type="button" class="btn small secondary" onclick="window.print()">🖨 Print</button>
                <a href="<?= h($menuUrl) ?>" class="btn small secondary" target="_blank">Open menu</a>
            </div>

            <ul class="qr-hint">
                <?php if (str_starts_with($detectedIp, '127.')): ?>
                    <li class="error-msg">The network address of this computer could not be detected.
                        Open the Windows command prompt, type <code>ipconfig</code> and enter the
                        "IPv4 Address" of the Wi-Fi adapter above (e.g. 192.168.1.23).</li>
                <?php else: ?>
                    <li>Detected address of this computer: <strong><?= h($detectedIp) ?></strong></li>
                <?php endif; ?>
                <li>The phone must be in the <strong>same Wi-Fi</strong> as this laptop (tip for the presentation: use your phone's hotspot for both devices).</li>
                <li>If the phone cannot open the page, allow <em>Apache HTTP Server</em> for private networks in the Windows Firewall.</li>
                <li>The menu page always shows the current dishes from the database – no new QR code is needed after menu changes.</li>
            </ul>
        </div>
    </div>
</section>

<!-- QR code is generated in the browser, offline, by a local MIT-licensed library -->
<script src="js/vendor/qrcode-generator.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const box = document.getElementById('qrcode');
    const qr = qrcode(0, 'M');           // 0 = choose size automatically, M = 15% error correction
    qr.addData(box.dataset.url);
    qr.make();
    const dataUrl = qr.createDataURL(8, 4);  // 8 px per module, 4 modules quiet zone
    const img = new Image();
    img.src = dataUrl;
    img.alt = 'QR code for ' + box.dataset.url;
    box.appendChild(img);
    document.getElementById('qr-download').href = dataUrl;
});
</script>

<?php include 'partials/footer.php'; ?>
