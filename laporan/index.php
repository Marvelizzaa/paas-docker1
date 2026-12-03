<?php
declare(strict_types=1);

// Laporan ditampilkan untuk host laporan.* (atau ?laporan=1 sebagai cadangan/uji).
$requestHost = strtolower(trim(explode(',', ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? '') ?: ($_SERVER['HTTP_HOST'] ?? ''))[0]));
if (str_starts_with($requestHost, 'laporan.') || isset($_GET['laporan'])) {

$tanggal = (string) ($_GET['tanggal'] ?? '');
$parsed = DateTime::createFromFormat('Y-m-d', $tanggal);
if (!$parsed || $parsed->format('Y-m-d') !== $tanggal) {
    $tanggal = '';
}

try {
    $pdo = new PDO(
        'mysql:host=' . (getenv('DB_HOST') ?: 'database') . ';dbname=' . getenv('MARIADB_DATABASE') . ';charset=utf8mb4',
        getenv('MARIADB_USER'),
        getenv('MARIADB_PASSWORD'),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
    if ($tanggal === '') {
        $tanggal = (string) $pdo->query('SELECT CURDATE()')->fetchColumn();
    }
    $stmt = $pdo->prepare(
        "SELECT o.customer_name, oi.product_name, oi.size, oi.quantity, oi.subtotal
         FROM orders o
         JOIN order_items oi ON oi.order_id = o.id
         WHERE o.created_at >= ? AND o.created_at < DATE_ADD(?, INTERVAL 1 DAY)
           AND o.status <> 'cancelled'
         ORDER BY o.created_at, o.id, oi.id"
    );
    $stmt->execute([$tanggal, $tanggal]);
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Laporan belum dapat dimuat.');
}

$totalQty = (int) array_sum(array_column($rows, 'quantity'));
$totalAmount = array_sum(array_map(fn($r) => (float) $r['subtotal'], $rows));

if (!function_exists('e')) {
    function e(?string $v): string { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
}
function rp(float|int|string $n): string { return 'Rp' . number_format((float) $n, 0, ',', '.'); }

$host = $requestHost;
$shopUrl = preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host)
    ? '//' . preg_replace('/^laporan\./i', '', $host)
    : '#';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Laporan Penjualan WEDRINK</title>
<style>
:root{--bg:#eaf7ff;--s:#fff;--tx:#0d2230;--mut:#5b7587;--line:#cfe3ef;--acc:#1493d1;--on:#fff}
@media(prefers-color-scheme:dark){:root{--bg:#0d1a22;--s:#14252f;--tx:#e7f1f7;--mut:#9fb5c3;--line:#2a4555;--acc:#5cc8f5;--on:#06202c;color-scheme:dark}}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--tx);font-family:system-ui,sans-serif;padding:24px 16px}
main{max-width:880px;margin:0 auto}
h1{margin:0 0 4px;font-size:1.8rem}
.sub{color:var(--mut);margin:0 0 20px}
.bar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:16px}
.bar form{margin-right:auto}
input[type=date],.btn{font:inherit;padding:9px 14px;border-radius:10px;border:1px solid var(--line);background:var(--s);color:var(--tx)}
.btn{cursor:pointer;text-decoration:none;font-weight:600}
.btn.main{background:var(--acc);border-color:var(--acc);color:var(--on)}
.btn:disabled{opacity:.45;cursor:not-allowed}
:focus-visible{outline:3px solid var(--acc);outline-offset:2px}
.wrap{overflow-x:auto;background:var(--s);border:1px solid var(--line);border-radius:14px}
table{width:100%;border-collapse:collapse;min-width:560px}
th,td{padding:12px 14px;text-align:left;border-bottom:1px solid var(--line)}
th{color:var(--mut);font-weight:600;font-size:.9rem}
td.n,th.n{text-align:right}
tfoot td{font-weight:700;border-bottom:0}
.empty{padding:28px;text-align:center;color:var(--mut)}
</style>
</head>
<body>
<main>
    <h1>Laporan Penjualan</h1>
    <p class="sub">Pembeli, barang, kuantitas, dan jumlah untuk tanggal <?= e($tanggal) ?>.</p>

    <div class="bar">
        <form method="get">
            <?php if (isset($_GET['laporan'])): ?><input type="hidden" name="laporan" value="1"><?php endif; ?>
            <input type="date" name="tanggal" value="<?= e($tanggal) ?>"
                   aria-label="Pilih tanggal" onchange="this.form.submit()">
        </form>
        <button class="btn main" id="export-pdf" type="button" <?= $rows ? '' : 'disabled' ?>>Ekspor PDF</button>
        <a class="btn" href="<?= e($shopUrl) ?>">Kembali ke toko</a>
    </div>

    <div class="wrap">
        <?php if (!$rows): ?>
            <p class="empty">Belum ada pesanan pada tanggal ini.</p>
        <?php else: ?>
        <table>
            <thead><tr><th>Pembeli</th><th>Barang</th><th>Ukuran</th><th class="n">Kuantitas</th><th class="n">Jumlah</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e($r['customer_name']) ?></td>
                    <td><?= e($r['product_name']) ?></td>
                    <td><?= e($r['size']) ?></td>
                    <td class="n"><?= (int) $r['quantity'] ?></td>
                    <td class="n"><?= rp($r['subtotal']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><td colspan="3">Total</td><td class="n"><?= $totalQty ?></td><td class="n"><?= rp($totalAmount) ?></td></tr></tfoot>
        </table>
        <?php endif; ?>
    </div>
</main>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.31/jspdf.plugin.autotable.min.js"></script>
<script>
const D = <?= json_encode(['tanggal' => $tanggal, 'rows' => $rows, 'qty' => $totalQty, 'total' => $totalAmount], JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const rp = n => 'Rp' + Math.round(Number(n)).toLocaleString('id-ID');

function exportPdf() {
    const doc = new window.jspdf.jsPDF();
    doc.setFontSize(16);
    doc.text('Laporan Penjualan WEDRINK', 14, 18);
    doc.setFontSize(11);
    doc.text('Tanggal: ' + D.tanggal, 14, 26);
    doc.autoTable({
        startY: 32,
        head: [['Pembeli', 'Barang', 'Ukuran', 'Kuantitas', 'Jumlah']],
        body: D.rows.map(r => [r.customer_name, r.product_name, r.size, r.quantity, rp(r.subtotal)]),
        foot: [['Total', '', '', D.qty, rp(D.total)]]
    });
    doc.save('laporan-wedrink-' + D.tanggal + '.pdf');
}
document.getElementById('export-pdf').addEventListener('click', exportPdf);
if (new URLSearchParams(location.search).has('unduh') && D.rows.length) {
    window.addEventListener('load', exportPdf);
}
</script>
</body>
</html>
<?php
    exit;
}

$dbName = getenv('MARIADB_DATABASE');
$dbUser = getenv('MARIADB_USER');
$dbPass = getenv('MARIADB_PASSWORD');

try {
    $pdo = new PDO(
        "mysql:host=database;dbname={$dbName};charset=utf8mb4",
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $stmt = $pdo->query(
        'SELECT id, name, category, description, price_normal, image_url
         FROM products
         WHERE is_available = 1
         ORDER BY id ASC'
    );

    $products = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Maaf, katalog sedang tidak tersedia. Silakan coba lagi nanti.');
}

function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function rupiah(float|int|string $amount): string {
    return 'Rp' . number_format((float) $amount, 0, ',', '.');
}

function productIcon(string $category): string {
    $category = strtolower($category);

    if (str_contains($category, 'ice cream') || str_contains($category, 'es krim')) {
        return '🍦';
    }
    if (str_contains($category, 'fruit')) {
        return '🧊';
    }
    if (str_contains($category, 'latte')) {
        return '🥤';
    }
    return '🧋';
}

$categories = array_values(array_unique(
    array_column($products, 'category')
));
sort($categories);

$host = $requestHost;
$reportUrl = preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host)
    ? '//laporan.' . preg_replace('/^www\./i', '', $host) . '/'
    : '#';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#eaf7ff">
    <meta name="description" content="Temukan minuman dan es krim favoritmu di WEDRINK.">
    <title>WEDRINK — Segarnya Bikin Harimu Cerah</title>
    <script>
        try {
            document.documentElement.dataset.theme = localStorage.getItem('theme') ||
                (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        } catch (e) {}
    </script>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="assets/dark.css">
</head>
<body>

<header class="navbar">
    <a class="brand" href="#">
        <span class="brand-icon">❄</span>
        WEDRINK<span class="brand-dot">.</span>
    </a>

    <nav class="nav-links">
        <a class="nav-active" href="#beranda">Beranda</a>
        <a href="#menu">Menu</a>
        <a href="#tentang">Tentang Kami</a>
    </nav>

    <button class="theme-toggle" id="theme-toggle" type="button"
            aria-label="Ganti mode gelap" aria-pressed="false">🌙</button>

    <button class="cart-button" id="open-cart" type="button">
        <span>🛍</span> Keranjang
        <span class="cart-count" id="cart-count">0</span>
    </button>
</header>

<main>
    <section class="hero" id="beranda">
        <div class="hero-copy">
            <span class="eyebrow">✦ YOUR DAILY FRESHNESS</span>
            <h1>Segarnya bikin<br>harimu <span>cerah.</span></h1>
            <p>
                Dari minuman creamy sampai es krim favorit,
                selalu ada yang menyegarkan harimu di WEDRINK.
            </p>
            <a class="primary-button" href="#menu">
                Jelajahi Menu <span>↗</span>
            </a>

            <div class="hero-note">
                <span class="note-icon">❄</span>
                <span>Dibuat untuk menemani hari-harimu.</span>
            </div>
        </div>

        <div class="hero-art" aria-label="Ilustrasi minuman dingin">
            <div class="bubble bubble-one"></div>
            <div class="bubble bubble-two"></div>
            <div class="ice ice-one"></div>
            <div class="ice ice-two"></div>

            <div class="drink drink-blue">
                <div class="drink-lid"></div>
                <div class="drink-straw"></div>
                <div class="drink-liquid"></div>
                <div class="drink-label">FRESH<br>DAY</div>
            </div>

            <div class="drink drink-milk">
                <div class="drink-lid"></div>
                <div class="drink-straw"></div>
                <div class="drink-liquid"></div>
                <div class="drink-label">MILKY<br>MOOD</div>
            </div>

            <div class="ice-cream">🍦</div>
            <span class="art-sparkle sparkle-one">✦</span>
            <span class="art-sparkle sparkle-two">✧</span>
            <span class="art-caption">STAY COOL, STAY FRESH!</span>
        </div>
    </section>

    <section class="menu-section" id="menu">
        <div class="section-heading">
            <div>
                <span class="eyebrow">FIND YOUR FAVORITE</span>
                <h2>Menu <span>favoritmu.</span></h2>
                <p>Pilih yang kamu suka, nikmati kesegarannya.</p>
            </div>

            <label class="search-box">
                <span>⌕</span>
                <input type="search" id="product-search"
                       placeholder="Cari minuman..." aria-label="Cari produk">
            </label>
        </div>

        <div class="category-list" id="category-list">
            <button class="category-chip active" data-category="all">✦ Semua</button>
            <?php foreach ($categories as $category): ?>
                <button class="category-chip"
                        data-category="<?= e($category) ?>">
                    <?= e($category) ?>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="product-grid" id="product-grid">
            <?php foreach ($products as $product): ?>
                <article class="product-card"
                         data-name="<?= e(strtolower($product['name'])) ?>"
                         data-category="<?= e($product['category']) ?>">

                    <div class="product-visual">
                        <?php if (!empty($product['image_url'])): ?>
                            <img src="<?= e($product['image_url']) ?>"
                                 alt="<?= e($product['name']) ?>"
                                 loading="lazy">
                        <?php else: ?>
                            <span class="product-emoji">
                                <?= productIcon($product['category']) ?>
                            </span>
                            <span class="visual-sparkle">✦</span>
                            <span class="visual-caption">FRESH PICK</span>
                        <?php endif; ?>
                    </div>

                    <div class="product-info">
                        <span class="product-category">
                            <?= e($product['category']) ?>
                        </span>
                        <h3><?= e($product['name']) ?></h3>
                        <p class="product-description">
                            <?= e($product['description'] ?: 'Kesegaran favoritmu, setiap hari.') ?>
                        </p>

                        <div class="product-options">
                            <label>
                                <span>Ukuran</span>
                                <select class="size-select" aria-label="Ukuran produk">
                                    <option value="Normal">Normal</option>
                                    <option value="Large">Large (+Rp1.000)</option>
                                    <option value="Jumbo">Jumbo (+Rp5.000)</option>
                                </select>
                            </label>
                        </div>

                        <div class="product-bottom">
                            <div>
                                <span class="price-label">Mulai dari</span>
                                <strong class="product-price"
                                        data-base-price="<?= e((string) $product['price_normal']) ?>">
                                    <?= rupiah($product['price_normal']) ?>
                                </strong>
                            </div>
                            <button class="add-button"
                                    type="button"
                                    data-id="<?= (int) $product['id'] ?>"
                                    data-name="<?= e($product['name']) ?>"
                                    data-price="<?= e((string) $product['price_normal']) ?>">
                                +
                            </button>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if (!$products): ?>
            <div class="empty-catalog">
                <span>🧊</span>
                <h3>Menu favoritmu sedang disiapkan!</h3>
                <p>Produk akan segera hadir. Coba cek lagi nanti, ya.</p>
            </div>
        <?php endif; ?>

        <p class="no-results" id="no-results" hidden>
            Produk yang kamu cari belum ditemukan.
        </p>
    </section>

    <section class="about-section" id="tentang">
        <span class="about-icon">❄</span>
        <div>
            <span class="eyebrow">A LITTLE REFRESHMENT</span>
            <h2>Take a sip.<br><span>Feel refreshed.</span></h2>
            <p>Temukan minuman dan es krim yang bikin harimu lebih menyenangkan.</p>
        </div>
    </section>
</main>

<footer class="footer">
    <a class="brand" href="#">WEDRINK<span class="brand-dot">.</span></a>
    <p>Made with a little splash of happiness. 🩵</p>
    <span>© <?= date('Y') ?> WEDRINK</span>
</footer>

<div class="cart-overlay" id="cart-overlay" hidden>
    <section class="cart-panel" role="dialog"
             aria-modal="true" aria-labelledby="cart-title">
        <div class="cart-heading">
            <div>
                <span class="eyebrow">YOUR SELECTION</span>
                <h2 id="cart-title">Keranjang <span>belanja</span></h2>
            </div>
            <button class="close-cart" id="close-cart"
                    type="button" aria-label="Tutup keranjang">×</button>
        </div>

        <div class="cart-items" id="cart-items"></div>

        <div class="cart-empty" id="cart-empty">
            <span>🧋</span>
            <h3>Keranjangmu masih kosong</h3>
            <p>Yuk, pilih minuman favoritmu dulu!</p>
        </div>

        <div class="cart-footer">
            <div class="cart-total">
                <span>Subtotal</span>
                <strong id="cart-total">Rp0</strong>
            </div>
            <input class="checkout-field" id="customer-name" maxlength="100"
                   placeholder="Nama pemesan" aria-label="Nama pemesan" required>
            <input class="checkout-field" id="customer-phone" maxlength="25" inputmode="tel"
                   placeholder="Nomor telepon (opsional)" aria-label="Nomor telepon">
            <textarea class="checkout-field" id="customer-notes" maxlength="500" rows="2"
                      placeholder="Catatan (opsional)" aria-label="Catatan"></textarea>
            <p class="checkout-msg" id="checkout-msg" role="status"></p>
            <button class="primary-button checkout-button" id="checkout-button"
                    type="button" disabled>
                Lanjut ke checkout ↗
            </button>
            <div class="after-checkout" id="after-checkout" hidden>
                <a class="primary-button report-button" href="<?= e($reportUrl) ?>">Lihat laporan ↗</a>
                <a class="report-pdf" href="<?= e($reportUrl) ?>?unduh=1">Unduh laporan PDF</a>
            </div>
            <p class="cart-disclaimer">
                Pesanan dikirim ke server saat kamu menekan checkout.
            </p>
        </div>
    </section>
</div>

<script>
const SIZE_EXTRA = { Normal: 0, Large: 1000, Jumbo: 5000 };

const themeToggle = document.getElementById('theme-toggle');
function applyTheme(theme) {
    document.documentElement.dataset.theme = theme;
    themeToggle.textContent = theme === 'dark' ? '☀️' : '🌙';
    themeToggle.setAttribute('aria-pressed', String(theme === 'dark'));
    document.querySelector('meta[name="theme-color"]').content =
        theme === 'dark' ? '#0d1a22' : '#eaf7ff';
}
applyTheme(document.documentElement.dataset.theme || 'light');
function switchTheme(next) {
    const root = document.documentElement;
    const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (reduce) {
        applyTheme(next);
    } else if (document.startViewTransition) {
        // Tema baru melebar dari tombol dan "mengejar" tema lama sampai menutupi layar.
        const box = themeToggle.getBoundingClientRect();
        const x = box.left + box.width / 2;
        const y = box.top + box.height / 2;
        const radius = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y));
        document.startViewTransition(() => applyTheme(next)).ready.then(() => {
            root.animate(
                { clipPath: [`circle(0px at ${x}px ${y}px)`, `circle(${radius}px at ${x}px ${y}px)`] },
                { duration: 700, easing: 'cubic-bezier(.65, 0, .35, 1)', pseudoElement: '::view-transition-new(root)' }
            );
        });
    } else {
        root.classList.add('theme-anim');
        applyTheme(next);
        setTimeout(() => root.classList.remove('theme-anim'), 600);
    }
}

themeToggle.addEventListener('click', () => {
    const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    switchTheme(next);
    try { localStorage.setItem('theme', next); } catch (e) {}
});

const cart = new Map();
const rupiah = amount => new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0
}).format(amount);

const cartCount = document.getElementById('cart-count');
const cartItems = document.getElementById('cart-items');
const cartTotal = document.getElementById('cart-total');
const cartEmpty = document.getElementById('cart-empty');
const overlay = document.getElementById('cart-overlay');
const checkoutButton = document.getElementById('checkout-button');

function updatePrice(card) {
    const base = Number(card.querySelector('.add-button').dataset.price);
    const size = card.querySelector('.size-select').value;
    const price = base + SIZE_EXTRA[size];
    card.querySelector('.product-price').textContent = rupiah(price);
}

document.querySelectorAll('.size-select').forEach(select => {
    select.addEventListener('change', () => updatePrice(select.closest('.product-card')));
});

document.querySelectorAll('.add-button').forEach(button => {
    button.addEventListener('click', () => {
        const card = button.closest('.product-card');
        const size = card.querySelector('.size-select').value;
        const base = Number(button.dataset.price);
        const price = base + SIZE_EXTRA[size];
        const key = `${button.dataset.id}-${size}`;

        if (cart.has(key)) {
            cart.get(key).quantity++;
        } else {
            cart.set(key, {
                id: button.dataset.id,
                name: button.dataset.name,
                size,
                price,
                quantity: 1
            });
        }

        renderCart();
        button.textContent = '✓';
        setTimeout(() => button.textContent = '+', 700);
    });
});

function renderCart() {
    cartItems.replaceChildren();
    let count = 0;
    let total = 0;

    cart.forEach((item, key) => {
        count += item.quantity;
        total += item.price * item.quantity;

        const row = document.createElement('div');
        row.className = 'cart-item';

        const details = document.createElement('div');
        details.className = 'cart-item-details';

        const name = document.createElement('strong');
        name.textContent = item.name;

        const meta = document.createElement('span');
        meta.textContent = `${item.size} · ${rupiah(item.price)}`;

        details.append(name, meta);

        const controls = document.createElement('div');
        controls.className = 'quantity-controls';

        const minus = document.createElement('button');
        minus.type = 'button';
        minus.textContent = '−';
        minus.setAttribute('aria-label', 'Kurangi jumlah');
        minus.addEventListener('click', () => {
            if (item.quantity <= 1) cart.delete(key);
            else item.quantity--;
            renderCart();
        });

        const qty = document.createElement('span');
        qty.textContent = item.quantity;

        const plus = document.createElement('button');
        plus.type = 'button';
        plus.textContent = '+';
        plus.setAttribute('aria-label', 'Tambah jumlah');
        plus.addEventListener('click', () => {
            item.quantity++;
            renderCart();
        });

        controls.append(minus, qty, plus);
        row.append(details, controls);
        cartItems.append(row);
    });

    cartCount.textContent = count;
    cartTotal.textContent = rupiah(total);
    cartEmpty.hidden = count > 0;
    checkoutButton.disabled = count === 0;
}

function openCart() {
    overlay.hidden = false;
    document.body.classList.add('cart-open');
    document.getElementById('close-cart').focus();
}

function closeCart() {
    overlay.hidden = true;
    document.body.classList.remove('cart-open');
    document.getElementById('open-cart').focus();
}

document.getElementById('open-cart').addEventListener('click', openCart);
document.getElementById('close-cart').addEventListener('click', closeCart);

overlay.addEventListener('click', event => {
    if (event.target === overlay) closeCart();
});

document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !overlay.hidden) closeCart();
});

const checkoutMsg = document.getElementById('checkout-msg');

checkoutButton.addEventListener('click', async () => {
    const name = document.getElementById('customer-name').value.trim();
    if (!name) {
        checkoutMsg.textContent = 'Isi nama pemesan dulu, ya.';
        return;
    }

    checkoutButton.disabled = true;
    checkoutMsg.textContent = 'Mengirim pesanan...';

    try {
        const response = await fetch('checkout.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                customer_name: name,
                customer_phone: document.getElementById('customer-phone').value.trim(),
                notes: document.getElementById('customer-notes').value.trim(),
                items: [...cart.values()].map(item => ({
                    id: Number(item.id),
                    quantity: item.quantity,
                    size: item.size,
                    ice_level: 'Normal'
                }))
            })
        });
        const raw = await response.text();
        let result;
        try {
            result = JSON.parse(raw);
        } catch (parseError) {
            throw new Error(`Server mengembalikan respons tak terduga (HTTP ${response.status}). Cek log container.`);
        }
        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Checkout gagal.');
        }

        cart.clear();
        document.getElementById('after-checkout').hidden = false;
        renderCart();
        document.querySelectorAll('.checkout-field').forEach(field => field.value = '');
        checkoutMsg.textContent =
            `Pesanan ${result.order.code} berhasil dibuat. Total ${rupiah(Number(result.order.total_amount))}.`;
    } catch (error) {
        checkoutMsg.textContent = error.message;
        checkoutButton.disabled = cart.size === 0;
    }
});

const searchInput = document.getElementById('product-search');
let activeCategory = 'all';

function filterProducts() {
    const query = searchInput.value.trim().toLowerCase();
    let visible = 0;

    document.querySelectorAll('.product-card').forEach(card => {
        const matchesName = card.dataset.name.includes(query);
        const matchesCategory = activeCategory === 'all' ||
            card.dataset.category === activeCategory;

        card.hidden = !(matchesName && matchesCategory);
        if (!card.hidden) visible++;
    });

    document.getElementById('no-results').hidden = visible > 0;
}

searchInput.addEventListener('input', filterProducts);

document.querySelectorAll('.category-chip').forEach(chip => {
    chip.addEventListener('click', () => {
        activeCategory = chip.dataset.category;

        document.querySelectorAll('.category-chip').forEach(item => {
            item.classList.toggle('active', item === chip);
        });

        filterProducts();
    });
});
</script>

</body>
</html>
