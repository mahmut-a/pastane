<?php
/**
 * Database helper
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db_maintenance.php';

/**
 * Initialize database schema and lightweight migrations.
 */
function db_init(): void {
    $db = get_db();

    $db->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            email TEXT,
            password_hash TEXT NOT NULL,
            role TEXT DEFAULT 'admin',
            last_login DATETIME,
            login_attempts INTEGER DEFAULT 0,
            locked_until DATETIME,
            password_changed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            must_change_password INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            slug TEXT UNIQUE NOT NULL,
            icon TEXT,
            name_tr TEXT NOT NULL,
            name_en TEXT,
            name_de TEXT,
            description_tr TEXT,
            description_en TEXT,
            description_de TEXT,
            image TEXT,
            featured INTEGER DEFAULT 0,
            sort_order INTEGER DEFAULT 0,
            is_active INTEGER DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            category_id INTEGER NOT NULL,
            slug TEXT UNIQUE NOT NULL,
            name_tr TEXT NOT NULL,
            name_en TEXT,
            name_de TEXT,
            description_tr TEXT,
            description_en TEXT,
            description_de TEXT,
            price REAL NOT NULL,
            unit_tr TEXT DEFAULT 'Adet',
            unit_en TEXT DEFAULT 'Piece',
            unit_de TEXT DEFAULT 'Stuck',
            image TEXT,
            featured INTEGER DEFAULT 0,
            best_seller INTEGER DEFAULT 0,
            is_new INTEGER DEFAULT 0,
            rating REAL DEFAULT 0,
            is_active INTEGER DEFAULT 1,
            sort_order INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (category_id) REFERENCES categories(id)
        );

        CREATE TABLE IF NOT EXISTS reference_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title_tr TEXT NOT NULL,
            title_en TEXT,
            title_de TEXT,
            description_tr TEXT,
            description_en TEXT,
            description_de TEXT,
            client TEXT,
            category TEXT,
            event_date DATE,
            image TEXT,
            is_active INTEGER DEFAULT 1,
            sort_order INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS reference_categories (
            id TEXT PRIMARY KEY,
            name_tr TEXT NOT NULL,
            name_en TEXT,
            name_de TEXT
        );

        CREATE TABLE IF NOT EXISTS reviews (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            author_name TEXT NOT NULL,
            content TEXT NOT NULL,
            rating INTEGER DEFAULT 5 CHECK(rating BETWEEN 1 AND 5),
            status TEXT DEFAULT 'pending',
            ip_address TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            moderated_at DATETIME,
            moderated_by INTEGER,
            FOREIGN KEY (moderated_by) REFERENCES users(id)
        );

        CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_code TEXT UNIQUE,
            customer_name TEXT NOT NULL,
            customer_phone TEXT NOT NULL,
            customer_note TEXT,
            items TEXT NOT NULL,
            total REAL NOT NULL,
            status TEXT DEFAULT 'new',
            source TEXT DEFAULT 'web',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS login_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT,
            ip_address TEXT,
            success INTEGER,
            user_agent TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS password_reset_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            token_hash TEXT NOT NULL,
            expires_at DATETIME NOT NULL,
            used INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id)
        );

        CREATE TABLE IF NOT EXISTS security_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_type TEXT NOT NULL,
            severity TEXT DEFAULT 'info',
            user_id INTEGER,
            ip_address TEXT,
            details TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS rate_limits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            action_key TEXT NOT NULL,
            ip_address TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE INDEX IF NOT EXISTS idx_rate_limits_lookup ON rate_limits(action_key, ip_address, created_at);
        CREATE INDEX IF NOT EXISTS idx_security_events_type ON security_events(event_type, created_at);
        CREATE INDEX IF NOT EXISTS idx_login_logs_lookup ON login_logs(ip_address, created_at);
        CREATE INDEX IF NOT EXISTS idx_password_reset ON password_reset_tokens(token_hash, used, expires_at);
        CREATE INDEX IF NOT EXISTS idx_orders_status ON orders(status, created_at);
        CREATE INDEX IF NOT EXISTS idx_orders_date ON orders(created_at);
        CREATE INDEX IF NOT EXISTS idx_orders_customer ON orders(customer_phone);
    ");

    $stmt = $db->query("SELECT COUNT(*) FROM users");
    if ((int) $stmt->fetchColumn() === 0) {
        $hash = password_hash(DEFAULT_ADMIN_PASS, PASSWORD_BCRYPT, ['cost' => 12]);
        $stmt = $db->prepare("INSERT INTO users (username, password_hash, role, must_change_password) VALUES (:u, :p, 'admin', 1)");
        $stmt->execute([':u' => DEFAULT_ADMIN_USER, ':p' => $hash]);
    }

    $defaultRefCats = [
        ['id' => 'kurumsal', 'name_tr' => 'Kurumsal Etkinlik', 'name_en' => 'Corporate Event', 'name_de' => 'Firmenveranstaltung'],
        ['id' => 'dugun', 'name_tr' => 'Dugun', 'name_en' => 'Wedding', 'name_de' => 'Hochzeit'],
        ['id' => 'nisan', 'name_tr' => 'Nisan', 'name_en' => 'Engagement', 'name_de' => 'Verlobung'],
        ['id' => 'ozel', 'name_tr' => 'Ozel Gun', 'name_en' => 'Special Day', 'name_de' => 'Besonderer Tag'],
    ];

    foreach ($defaultRefCats as $cat) {
        $cols = ['id', 'name_tr'];
        $params = [':id' => $cat['id'], ':name_tr' => $cat['name_tr']];
        foreach (['en', 'de'] as $lang) {
            $col = 'name_' . $lang;
            $cols[] = $col;
            $params[':' . $col] = $cat[$col] ?? '';
        }
        $colStr = implode(', ', $cols);
        $paramStr = implode(', ', array_map(fn($col) => ':' . $col, $cols));
        try {
            $stmt = $db->prepare("INSERT OR IGNORE INTO reference_categories ({$colStr}) VALUES ({$paramStr})");
            $stmt->execute($params);
        } catch (PDOException $e) {
        }
    }

    $migrationStatements = [
        "ALTER TABLE orders ADD COLUMN order_code TEXT UNIQUE",
        "ALTER TABLE users ADD COLUMN remember_token TEXT",
        "ALTER TABLE users ADD COLUMN remember_expires DATETIME",
        "ALTER TABLE users ADD COLUMN recovery_key_hash TEXT",
        "ALTER TABLE users ADD COLUMN permissions TEXT DEFAULT NULL",
    ];

    foreach ($migrationStatements as $sql) {
        try {
            $db->exec($sql);
        } catch (PDOException $e) {
        }
    }

    try {
        $existing = $db->query("SELECT id FROM orders WHERE order_code IS NULL")->fetchAll();
        foreach ($existing as $row) {
            $code = generate_order_code($db);
            $db->prepare("UPDATE orders SET order_code = :code WHERE id = :id")->execute([
                ':code' => $code,
                ':id' => $row['id'],
            ]);
        }
    } catch (PDOException $e) {
    }

    db_ensure_lang_columns($db);
    db_maybe_run_maintenance($db);
}

/**
 * Ensure dynamic language columns exist.
 */
function db_ensure_lang_columns(PDO $db): void {
    $multiLangSchema = [
        'categories' => ['name', 'description'],
        'products' => ['name', 'description', 'unit'],
        'reference_items' => ['title', 'description'],
        'reference_categories' => ['name'],
    ];

    foreach ($multiLangSchema as $table => $fields) {
        foreach ($fields as $field) {
            foreach (get_supported_langs() as $lang) {
                $col = $field . '_' . $lang;
                try {
                    $db->exec("ALTER TABLE {$table} ADD COLUMN {$col} TEXT");
                } catch (PDOException $e) {
                }
            }
        }
    }
}

function db_build_lang_data(string $field, array $post, string $sanitizer = 'sanitize_text', string $paramPrefix = ''): array {
    $data = [];
    $prefix = $paramPrefix ?: $field;
    foreach (get_supported_langs() as $lang) {
        $postKey = $field . '_' . $lang;
        $paramKey = ':' . $prefix . '_' . $lang;
        $value = $post[$postKey] ?? '';
        $data[$paramKey] = $sanitizer($value);
    }
    return $data;
}

function db_build_lang_sql(string $field, string $mode = 'set', string $paramPrefix = ''): string {
    $prefix = $paramPrefix ?: $field;
    $parts = [];
    foreach (get_supported_langs() as $lang) {
        $col = $field . '_' . $lang;
        $param = ':' . $prefix . '_' . $lang;
        switch ($mode) {
            case 'set':
                $parts[] = "{$col}={$param}";
                break;
            case 'cols':
                $parts[] = $col;
                break;
            case 'params':
                $parts[] = $param;
                break;
        }
    }
    return implode(', ', $parts);
}

function db_fetch(string $sql, array $params = []): ?array {
    $db = get_db();
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $result = $stmt->fetch();
    return $result ?: null;
}

function db_fetch_all(string $sql, array $params = []): array {
    $db = get_db();
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function db_execute(string $sql, array $params = []): int {
    $db = get_db();
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}

function db_insert(string $sql, array $params = []): int {
    $db = get_db();
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return (int) $db->lastInsertId();
}

function db_scalar(string $sql, array $params = []) {
    $db = get_db();
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

if (!function_exists('get_setting')) {
    function get_setting(string $key, string $default = ''): string {
        $row = db_fetch("SELECT value FROM settings WHERE key = :k", [':k' => $key]);
        return $row ? $row['value'] : $default;
    }
}

if (!function_exists('db_set_setting')) {
    function db_set_setting(string $key, string $value): void {
        db_execute(
            "INSERT OR REPLACE INTO settings (key, value, updated_at) VALUES (:k, :v, datetime('now'))",
            [':k' => $key, ':v' => $value]
        );
    }
}

function log_security_event(string $type, string $severity, ?int $userId, string $details): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    db_insert(
        "INSERT INTO security_events (event_type, severity, user_id, ip_address, details) VALUES (:t, :s, :u, :ip, :d)",
        [':t' => $type, ':s' => $severity, ':u' => $userId, ':ip' => $ip, ':d' => $details]
    );
}

function check_rate_limit(string $action, int $maxPerMinute = 10): bool {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $count = db_scalar(
        "SELECT COUNT(*) FROM rate_limits WHERE action_key = :a AND ip_address = :ip AND created_at > datetime('now', '-1 minute')",
        [':a' => $action, ':ip' => $ip]
    );

    if ($count >= $maxPerMinute) {
        log_security_event('rate_limit_exceeded', 'warning', null, "Action: $action, IP: $ip, Count: $count");
        return false;
    }

    db_insert("INSERT INTO rate_limits (action_key, ip_address) VALUES (:a, :ip)", [':a' => $action, ':ip' => $ip]);
    return true;
}

function generate_order_code(?PDO $dbConn = null): string {
    $db = $dbConn ?? get_db();
    $maxAttempts = 20;

    for ($i = 0; $i < $maxAttempts; $i++) {
        $code = strtoupper(bin2hex(random_bytes(3)));
        $exists = db_scalar("SELECT COUNT(*) FROM orders WHERE order_code = :c", [':c' => $code]);
        if (!$exists) {
            return $code;
        }
    }

    return strtoupper(substr(dechex(time()), -6));
}

db_init();
