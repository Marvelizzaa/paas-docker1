
CREATE DATABASE IF NOT EXISTS wedrink
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE wedrink;
ALTER DATABASE wedrink CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE products (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    category VARCHAR(50) NOT NULL,
    description TEXT,
    price_normal DECIMAL(12,2) NOT NULL,
    image_url VARCHAR(500) DEFAULT NULL,
    is_available BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CHECK (price_normal >= 0)
);

CREATE TABLE orders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_code VARCHAR(30) NOT NULL UNIQUE,
    customer_name VARCHAR(100) NOT NULL,
    customer_phone VARCHAR(25) DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    status ENUM(
        'pending',
        'processing',
        'completed',
        'cancellation_requested',
        'cancelled'
    ) NOT NULL DEFAULT 'pending',
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_orders_created (created_at),
    CHECK (total_amount >= 0)
);

CREATE TABLE order_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED DEFAULT NULL,
    product_name VARCHAR(100) NOT NULL,
    size ENUM('Normal', 'Large', 'Jumbo')
        NOT NULL DEFAULT 'Normal',
    ice_level ENUM('Normal', 'Less', 'No Ice')
        NOT NULL DEFAULT 'Normal',
    quantity INT UNSIGNED NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    subtotal DECIMAL(12,2) NOT NULL,

    FOREIGN KEY (order_id)
        REFERENCES orders(id)
        ON DELETE RESTRICT,

    FOREIGN KEY (product_id)
        REFERENCES products(id)
        ON DELETE SET NULL,

    CHECK (quantity > 0),
    CHECK (unit_price >= 0),
    CHECK (subtotal >= 0)
);

CREATE TABLE payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL UNIQUE,
    status ENUM(
        'unpaid',
        'paid',
        'refunded'
    ) NOT NULL DEFAULT 'unpaid',
    confirmed_by BIGINT UNSIGNED DEFAULT NULL,
    confirmed_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (order_id)
        REFERENCES orders(id)
        ON DELETE RESTRICT
);

CREATE TABLE staff_users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('pengelola', 'karyawan') NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY unique_staff_id_role (id, role)
);

ALTER TABLE payments
    ADD CONSTRAINT fk_payment_confirmer
    FOREIGN KEY (confirmed_by)
    REFERENCES staff_users(id)
    ON DELETE SET NULL;

-- Menu asli WEDRINK (dari daftar_menu_wedrink.md)
INSERT INTO products (name, category, description, price_normal) VALUES
('Ice Cream Original','Ice Cream & Egg Waffle',NULL,8000),
('Ice Cream Matcha','Ice Cream & Egg Waffle',NULL,8000),
('Ice Cream Coconut','Ice Cream & Egg Waffle',NULL,8000),
('Egg Waffle Ice Cream Strawberry','Ice Cream & Egg Waffle',NULL,16000),
('Egg Waffle Ice Cream Blueberry','Ice Cream & Egg Waffle',NULL,16000),
('Egg Waffle Ice Cream Mango','Ice Cream & Egg Waffle',NULL,16000),
('Brown Sugar Pearl Sundae','Sundae & Snow Top',NULL,16000),
('Red Bean Matcha Sundae','Sundae & Snow Top',NULL,16000),
('Chocolate Oreo Sundae','Sundae & Snow Top',NULL,16000),
('Strawberry Sundae','Sundae & Snow Top',NULL,16000),
('Mango Sundae','Sundae & Snow Top',NULL,16000),
('Blueberry Sundae','Sundae & Snow Top',NULL,16000),
('Fruit Sundae','Sundae & Snow Top',NULL,16000),
('Passion Mango Snow Top','Sundae & Snow Top',NULL,15000),
('Coffee Smoothie Snow Top','Sundae & Snow Top',NULL,16000),
('Mango Frukult','Frukult',NULL,13000),
('Lemon Frukult','Frukult',NULL,13000),
('Strawberry Frukult','Frukult',NULL,13000),
('Peach Frukult','Frukult',NULL,13000),
('Boba Milk Shake','Milkshake',NULL,16000),
('Grape Milk Shake','Milkshake',NULL,16000),
('Matcha Milk Shake','Milkshake',NULL,16000),
('Classic Americano Coffee','Freshly Brewed Coffee',NULL,12000),
('Iced Melatte Coffee','Freshly Brewed Coffee',NULL,12000),
('Coconut Latte','Freshly Brewed Coffee',NULL,18000),
('Signature Cappuccino','Freshly Brewed Coffee',NULL,18000),
('Iced Classic Coffee Latte','Freshly Brewed Coffee',NULL,18000),
('Matcha Cloud Latte','Freshly Brewed Coffee',NULL,18000),
('Milo Malt Latte','Freshly Brewed Coffee',NULL,22000),
('Chocolate Float Latte','Freshly Brewed Coffee',NULL,22000),
('Iced Americano Coffee (3 in 1)','3 in 1 Coffee','Tersedia di outlet tertentu saja.',12000),
('Cappuccino (3 in 1)','3 in 1 Coffee','Tersedia di outlet tertentu saja.',12000),
('Coffee Latte (3 in 1)','3 in 1 Coffee','Tersedia di outlet tertentu saja.',12000),
('Milo Golden Cup','Milo Champion Series',NULL,12000),
('Milo Power Scoop','Milo Champion Series',NULL,16000),
('Milo Champion Pudding Tea','Milo Champion Series',NULL,22000),
('Wata Velocity Slush','Milo Champion Series',NULL,20000),
('Lemonade BeesTea','Bee''sTea Series',NULL,12000),
('Passion BeesTea','Bee''sTea Series',NULL,13000),
('Oreo BeeSundae','Bee''sTea Series',NULL,16000),
('Amber Mango Float','Bee''sTea Series',NULL,22000),
('Mulberry SocieTea','SocieTea Series',NULL,15000),
('Mulberry Escape Sundae','SocieTea Series',NULL,16000),
('Peach Healing Tea','SocieTea Series',NULL,18000),
('Skyline Fruit Tea','SocieTea Series',NULL,24000);

-- Laporan harian untuk subdomain: pembeli, barang, kuantitas, jumlah per hari.
-- Total per hari: SELECT tanggal, SUM(jumlah) FROM v_laporan_harian GROUP BY tanggal;
CREATE VIEW v_laporan_harian AS
SELECT DATE(o.created_at) AS tanggal, o.order_code, o.customer_name AS pembeli,
       oi.product_name AS barang, oi.size AS ukuran,
       oi.quantity AS kuantitas, oi.subtotal AS jumlah
FROM orders o
JOIN order_items oi ON oi.order_id = o.id
WHERE o.status <> 'cancelled';

