<?php
declare(strict_types=1);

ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function textLength(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['success' => false, 'message' => 'Metode tidak diizinkan.']);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!is_array($data)) {
    respond(400, ['success' => false, 'message' => 'Data checkout tidak valid.']);
}

$name = trim((string) ($data['customer_name'] ?? ''));
$phone = trim((string) ($data['customer_phone'] ?? ''));
$notes = trim((string) ($data['notes'] ?? ''));
$items = $data['items'] ?? null;

if (
    $name === '' ||
    textLength($name) > 100 ||
    textLength($phone) > 25 ||
    strlen($notes) > 4000
) {
    respond(422, ['success' => false, 'message' => 'Nama, nomor telepon, atau catatan tidak valid.']);
}

if (!is_array($items) || count($items) < 1 || count($items) > 30) {
    respond(422, ['success' => false, 'message' => 'Keranjang kosong atau jumlah item tidak valid.']);
}

$allowedSizes = ['Normal', 'Large', 'Jumbo'];
$allowedIce = ['Normal', 'Less', 'No Ice'];

$sizeExtra = [
    'Normal' => 0,
    'Large' => 1000,
    'Jumbo' => 5000,
];

$pdo = null;

try {
    $host = getenv('DB_HOST') ?: 'database';
    $dbName = getenv('MARIADB_DATABASE');
    $dbUser = getenv('MARIADB_USER');
    $dbPass = getenv('MARIADB_PASSWORD');

    if (!$dbName || !$dbUser || $dbPass === false) {
        throw new RuntimeException('Konfigurasi database tidak lengkap.');
    }

    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbName};charset=utf8mb4",
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    // Validasi keranjang dan hitung harga hanya dari database.
    $pdo->beginTransaction();

    $findProduct = $pdo->prepare(
        'SELECT id, name, price_normal
         FROM products
         WHERE id = ? AND is_available = 1'
    );

    $validatedItems = [];
    $totalCents = 0;

    foreach ($items as $item) {
        if (!is_array($item)) {
            throw new InvalidArgumentException('Item keranjang tidak valid.');
        }

        $productId = filter_var(
            $item['id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        $quantity = filter_var(
            $item['quantity'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 99]]
        );

        $size = $item['size'] ?? 'Normal';
        $ice = $item['ice_level'] ?? 'Normal';

        if (
            $productId === false ||
            $quantity === false ||
            !in_array($size, $allowedSizes, true) ||
            !in_array($ice, $allowedIce, true)
        ) {
            throw new InvalidArgumentException('Produk, jumlah, ukuran, atau tingkat es tidak valid.');
        }

        $findProduct->execute([$productId]);
        $product = $findProduct->fetch();

        if (!$product) {
            throw new InvalidArgumentException('Produk tidak ditemukan atau sedang tidak tersedia.');
        }

        // Gunakan satuan sen agar perhitungan uang tidak bergantung
        // pada aritmetika pecahan floating-point.
        $baseCents = (int) round((float) $product['price_normal'] * 100);
        $unitCents = $baseCents + ($sizeExtra[$size] * 100);
        $subtotalCents = $unitCents * $quantity;

        $totalCents += $subtotalCents;

        if ($totalCents > 999999999999) {
            throw new InvalidArgumentException('Total pesanan terlalu besar.');
        }

        $validatedItems[] = [
            'product_id' => (int) $product['id'],
            'product_name' => $product['name'],
            'size' => $size,
            'ice_level' => $ice,
            'quantity' => $quantity,
            'unit_price' => number_format($unitCents / 100, 2, '.', ''),
            'subtotal' => number_format($subtotalCents / 100, 2, '.', ''),
        ];
    }

    // Kode unik dibuat oleh server.
    $orderCode = 'WD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));

    $insertOrder = $pdo->prepare(
        'INSERT INTO orders
            (order_code, customer_name, customer_phone, notes, status, total_amount)
         VALUES (?, ?, ?, ?, ?, ?)'
    );

    $insertOrder->execute([
        $orderCode,
        $name,
        $phone !== '' ? $phone : null,
        $notes !== '' ? $notes : null,
        'pending',
        number_format($totalCents / 100, 2, '.', ''),
    ]);

    $orderId = (int) $pdo->lastInsertId();

    $insertItem = $pdo->prepare(
        'INSERT INTO order_items
            (order_id, product_id, product_name, size, ice_level,
             quantity, unit_price, subtotal)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($validatedItems as $line) {
        $insertItem->execute([
            $orderId,
            $line['product_id'],
            $line['product_name'],
            $line['size'],
            $line['ice_level'],
            $line['quantity'],
            $line['unit_price'],
            $line['subtotal'],
        ]);
    }

    $insertPayment = $pdo->prepare(
        'INSERT INTO payments (order_id, status) VALUES (?, ?)'
    );

    $insertPayment->execute([$orderId, 'unpaid']);

    $pdo->commit();

    respond(201, [
        'success' => true,
        'message' => 'Pesanan berhasil dibuat.',
        'order' => [
            'code' => $orderCode,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'total_amount' => number_format($totalCents / 100, 2, '.', ''),
        ],
    ]);
} catch (InvalidArgumentException $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    respond(422, [
        'success' => false,
        'message' => $e->getMessage(),
    ]);
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('WEDRINK checkout error: ' . $e->getMessage());

    respond(500, [
        'success' => false,
        'message' => 'Pesanan belum dapat diproses. Silakan coba lagi.',
    ]);
}
