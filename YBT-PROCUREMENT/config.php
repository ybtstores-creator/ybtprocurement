<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$data_dir = getenv('YBT_DATA_DIR');
if ($data_dir && trim($data_dir) !== '') {
    $data_dir = rtrim(trim($data_dir), '/\\');
    if (!is_dir($data_dir)) {
        @mkdir($data_dir, 0777, true);
    }
    $db_file = $data_dir . DIRECTORY_SEPARATOR . 'ybt_procurement.db';
    // Seed initial database from bundled copy if it does not exist yet
    $bundled_db = __DIR__ . DIRECTORY_SEPARATOR . 'ybt_procurement.db';
    if (!file_exists($db_file) && file_exists($bundled_db)) {
        @copy($bundled_db, $db_file);
    }
} else {
    $db_file = __DIR__ . '/ybt_procurement.db';
}
try {
    $pdo = new PDO("sqlite:$db_file");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec("PRAGMA foreign_keys = ON");
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

function tableExists($name) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name=?");
    $stmt->execute([$name]);
    return (bool)$stmt->fetchColumn();
}

function hasColumn($table, $column) {
    global $pdo;
    $stmt = $pdo->query("PRAGMA table_info($table)");
    $cols = $stmt->fetchAll(PDO::FETCH_COLUMN, 1);
    return in_array($column, $cols);
}

function ensureSchema() {
    global $pdo;
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (id INTEGER PRIMARY KEY AUTOINCREMENT, exchange_rate REAL DEFAULT 1200.00, procurement_rate REAL DEFAULT 5.00, company_address TEXT, company_logo TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT, phone TEXT, address TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS invoices (id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_number TEXT UNIQUE NOT NULL, client_id INTEGER, total_goods REAL DEFAULT 0, total_procurement_fee REAL DEFAULT 0, total_express_fee REAL DEFAULT 0, total_yuan REAL DEFAULT 0, total_naira REAL DEFAULT 0, exchange_rate REAL, status TEXT DEFAULT 'draft' CHECK(status IN ('draft','sent','paid')), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (client_id) REFERENCES clients(id))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS invoice_items (id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_id INTEGER, product_image TEXT, product_url TEXT, quantity INTEGER NOT NULL DEFAULT 1, express_fee REAL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS product_specifications (id INTEGER PRIMARY KEY AUTOINCREMENT, item_id INTEGER, description TEXT NOT NULL, price REAL NOT NULL, quantity INTEGER NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (item_id) REFERENCES invoice_items(id) ON DELETE CASCADE)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, full_name TEXT NOT NULL, username TEXT UNIQUE NOT NULL, email TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, role TEXT DEFAULT 'staff' CHECK(role IN ('admin','staff')), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");

    $itemCols = $pdo->query("PRAGMA table_info(invoice_items)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('product_url', $itemCols)) {
        $pdo->exec("ALTER TABLE invoice_items ADD COLUMN product_url TEXT");
    }

    $cols = $pdo->query("PRAGMA table_info(product_specifications)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('quantity', $cols)) {
        $pdo->exec("ALTER TABLE product_specifications ADD COLUMN quantity INTEGER NOT NULL DEFAULT 1");
        $pdo->exec("UPDATE product_specifications SET quantity = 1 WHERE quantity IS NULL");
    }

    $exists = $pdo->query("SELECT COUNT(*) FROM settings")->fetchColumn();
    if (!$exists) {
        $stmt = $pdo->prepare("INSERT INTO settings (exchange_rate, procurement_rate, company_address) VALUES (?, ?, ?)");
        $stmt->execute([1200.00, 5.00, "YBT PROCUREMENT\nLagos, Nigeria\nPhone: +234-XXX-XXXX-XXX"]);
    }

    $userCount = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if (!$userCount) {
        $stmt = $pdo->prepare("INSERT INTO users (full_name, username, email, password_hash, role) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([
            'Administrator',
            'admin',
            'admin@ybtprocurement.com',
            password_hash('password123', PASSWORD_DEFAULT),
            'admin'
        ]);
    }
}

ensureSchema();

function getSettings() {
    global $pdo;
    $stmt = $pdo->query("SELECT * FROM settings ORDER BY id DESC LIMIT 1");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        $pdo->prepare("INSERT INTO settings (exchange_rate, procurement_rate, company_address) VALUES (?, ?, ?)")->execute([1200.00, 5.00, 'YBT PROCUREMENT\nLagos, Nigeria\nPhone: +234-XXX-XXXX-XXX']);
        $stmt = $pdo->query("SELECT * FROM settings ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    return $row;
}

function getUploadDir() {
    $data_dir = getenv('YBT_DATA_DIR');
    if ($data_dir && trim($data_dir) !== '') {
        $dir = rtrim(trim($data_dir), '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR;
    } else {
        $dir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR;
    }
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    return $dir;
}

function generateInvoiceNumber() {
    return 'YBT-' . date('Y') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
}

/* ==========================================================================
   Authentication & Account Helpers
   ========================================================================== */

function isLoggedIn() {
    return !empty($_SESSION['user_id']);
}

function currentUser() {
    global $pdo;
    if (!isLoggedIn()) {
        return null;
    }
    static $cachedUser = null;
    if ($cachedUser !== null && (int)$cachedUser['id'] === (int)$_SESSION['user_id']) {
        return $cachedUser;
    }
    $stmt = $pdo->prepare("SELECT id, full_name, username, email, role, created_at FROM users WHERE id = ?");
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }
    $cachedUser = $user;
    return $cachedUser;
}

function requireAuth() {
    if (!currentUser()) {
        header('Location: login.php');
        exit;
    }
}

function isAdmin() {
    $u = currentUser();
    return $u && $u['role'] === 'admin';
}

function userInitials($name) {
    $name = trim((string)$name);
    if ($name === '') return 'U';
    $parts = preg_split('/\s+/', $name);
    $initials = strtoupper(substr($parts[0], 0, 1));
    if (count($parts) > 1) {
        $initials .= strtoupper(substr(end($parts), 0, 1));
    }
    return $initials;
}
?>
