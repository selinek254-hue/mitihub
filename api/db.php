<?php
declare(strict_types=1);

// Database helpers for MitiHub API (MySQL via PDO)

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $host = getenv('MITIHUB_DB_HOST') ?: '127.0.0.1';
    $port = getenv('MITIHUB_DB_PORT') ?: '3306';
    $name = getenv('MITIHUB_DB_NAME') ?: 'mitihub';
    $user = getenv('MITIHUB_DB_USER') ?: 'root';
    $pass = getenv('MITIHUB_DB_PASS') ?: '';

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $hostsToTry = [$host];
    if ($host === '127.0.0.1') $hostsToTry[] = 'localhost';
    elseif ($host === 'localhost') $hostsToTry[] = '127.0.0.1';

    $lastError = null;
    foreach ($hostsToTry as $h) {
        try {
            // Connect without db to ensure database exists
            $pdoTmp = new PDO("mysql:host={$h};port={$port};charset=utf8mb4", $user, $pass, $options);
            $pdoTmp->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo = new PDO("mysql:host={$h};port={$port};dbname={$name};charset=utf8mb4", $user, $pass, $options);
            return $pdo;
        } catch (Throwable $e) {
            $lastError = $e;
            continue;
        }
    }

    throw new Exception(
        'Database connection failed: ' . ($lastError ? $lastError->getMessage() : 'Unknown error') .
        " (host={$host}, port={$port}, db={$name}). Ensure MySQL is running and credentials/port are correct.",
        500
    );
}

function migrate(): void
{
    $pdo = db();

    // users table with roles
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(191) NULL UNIQUE,
        phone VARCHAR(32) NULL,
        password_hash VARCHAR(255) NULL,
        role ENUM('admin','sponsor','school') NOT NULL,
        name VARCHAR(191) NOT NULL,
        status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        locale VARCHAR(8) NOT NULL DEFAULT 'sw',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // OTPs for login/verification
    $pdo->exec("CREATE TABLE IF NOT EXISTS otps (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        channel ENUM('sms','email') NOT NULL,
        code VARCHAR(10) NOT NULL,
        expires_at DATETIME NOT NULL,
        used TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (user_id),
        CONSTRAINT fk_otps_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // refresh tokens
    $pdo->exec("CREATE TABLE IF NOT EXISTS refresh_tokens (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token VARCHAR(255) NOT NULL,
        expires_at DATETIME NOT NULL,
        revoked TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (user_id),
        UNIQUE KEY token_unique (token),
        CONSTRAINT fk_refresh_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // domain tables (simplified)
    $pdo->exec("CREATE TABLE IF NOT EXISTS species (
        id INT AUTO_INCREMENT PRIMARY KEY,
        common_name VARCHAR(191) NOT NULL,
        scientific_name VARCHAR(191) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS adoptions (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        sponsor_id INT NOT NULL,
        school_id INT NULL,
        species_id INT NULL,
        adopted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        trees_count INT NOT NULL DEFAULT 1,
        CONSTRAINT fk_adopt_sponsor FOREIGN KEY (sponsor_id) REFERENCES users(id),
        CONSTRAINT fk_adopt_school FOREIGN KEY (school_id) REFERENCES users(id),
        CONSTRAINT fk_adopt_species FOREIGN KEY (species_id) REFERENCES species(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS monitoring_logs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        school_id INT NOT NULL,
        adoption_id BIGINT NULL,
        height_cm DECIMAL(8,2) NULL,
        health VARCHAR(64) NULL,
        notes TEXT NULL,
        logged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        offline_guid VARCHAR(64) NULL,
        CONSTRAINT fk_log_school FOREIGN KEY (school_id) REFERENCES users(id),
        CONSTRAINT fk_log_adoption FOREIGN KEY (adoption_id) REFERENCES adoptions(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS announcements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(191) NOT NULL,
        body TEXT NOT NULL,
        created_by INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_ann_user FOREIGN KEY (created_by) REFERENCES users(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS badges (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(64) NOT NULL UNIQUE,
        name VARCHAR(191) NOT NULL,
        description TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS user_badges (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        badge_id INT NOT NULL,
        awarded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY user_badge_unique (user_id, badge_id),
        CONSTRAINT fk_user_badge_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_user_badge_badge FOREIGN KEY (badge_id) REFERENCES badges(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Additional platform tables and schema migrations for Super Admin features

    // Global key-value settings
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        `key` VARCHAR(100) PRIMARY KEY,
        `value` TEXT NULL,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Counties catalog
    $pdo->exec("CREATE TABLE IF NOT EXISTS counties (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(191) NOT NULL UNIQUE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Conditional column additions on users for 2FA and county linkage
    $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'twofa_enabled'")->fetch();
    if (!$col) {
        $pdo->exec("ALTER TABLE users ADD COLUMN twofa_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER password_hash");
    }
    $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'twofa_channel'")->fetch();
    if (!$col) {
        $pdo->exec("ALTER TABLE users ADD COLUMN twofa_channel ENUM('sms','email') NULL AFTER twofa_enabled");
    }
    $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'county_id'")->fetch();
    if (!$col) {
        $pdo->exec("ALTER TABLE users ADD COLUMN county_id INT NULL");
        // Add FK separately to avoid failure if column existed without FK
        try { $pdo->exec("ALTER TABLE users ADD CONSTRAINT fk_users_county FOREIGN KEY (county_id) REFERENCES counties(id)"); } catch (Throwable $e) { /* ignore if exists */ }
    }

    // Extend role enum to include super_admin and guardian if missing
    $type = $pdo->query("SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'")->fetchColumn();
    if ($type === false || strpos($type, "'super_admin'") === false || strpos($type, "'guardian'") === false) {
        $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('super_admin','admin','sponsor','school','guardian') NOT NULL");
    }

    // Monetization: plans
    $pdo->exec("CREATE TABLE IF NOT EXISTS plans (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        description TEXT NULL,
        price_cents INT NOT NULL DEFAULT 0,
        currency CHAR(3) NOT NULL DEFAULT 'USD',
        period ENUM('monthly','yearly') NOT NULL DEFAULT 'monthly',
        trial_days INT NOT NULL DEFAULT 0,
        applies_to ENUM('sponsor','school','both') NOT NULL DEFAULT 'both',
        features JSON NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Monetization: subscriptions
    $pdo->exec("CREATE TABLE IF NOT EXISTS subscriptions (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        plan_id INT NOT NULL,
        status ENUM('trialing','active','canceled','past_due') NOT NULL DEFAULT 'trialing',
        started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        trial_end DATETIME NULL,
        current_period_end DATETIME NULL,
        canceled_at DATETIME NULL,
        meta JSON NULL,
        INDEX (user_id),
        INDEX (plan_id),
        CONSTRAINT fk_sub_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_sub_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Trees management
    $pdo->exec("CREATE TABLE IF NOT EXISTS trees (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        owner_user_id INT NOT NULL,
        species_id INT NULL,
        planted_date DATE NULL,
        health_status VARCHAR(64) NULL,
        watering_schedule TEXT NULL,
        growth_soil TEXT NULL,
        growth_light TEXT NULL,
        growth_climate TEXT NULL,
        independence_days INT NULL,
        qr_token VARCHAR(64) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (owner_user_id),
        INDEX (species_id),
        CONSTRAINT fk_tree_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_tree_species FOREIGN KEY (species_id) REFERENCES species(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Extend species with growth data if missing
    $cols = $pdo->query("SHOW COLUMNS FROM species LIKE 'soil'")->fetch();
    if (!$cols) { try { $pdo->exec("ALTER TABLE species ADD COLUMN soil TEXT NULL"); } catch (Throwable $e) { /* ignore */ } }
    $cols = $pdo->query("SHOW COLUMNS FROM species LIKE 'light'")->fetch();
    if (!$cols) { try { $pdo->exec("ALTER TABLE species ADD COLUMN light TEXT NULL"); } catch (Throwable $e) { /* ignore */ } }
    $cols = $pdo->query("SHOW COLUMNS FROM species LIKE 'climate'")->fetch();
    if (!$cols) { try { $pdo->exec("ALTER TABLE species ADD COLUMN climate TEXT NULL"); } catch (Throwable $e) { /* ignore */ } }
    $cols = $pdo->query("SHOW COLUMNS FROM species LIKE 'watering_schedule'")->fetch();
    if (!$cols) { try { $pdo->exec("ALTER TABLE species ADD COLUMN watering_schedule TEXT NULL"); } catch (Throwable $e) { /* ignore */ } }
    $cols = $pdo->query("SHOW COLUMNS FROM species LIKE 'independence_days'")->fetch();
    if (!$cols) { try { $pdo->exec("ALTER TABLE species ADD COLUMN independence_days INT NULL"); } catch (Throwable $e) { /* ignore */ } }

    // monitoring_logs: link to tree if provided
    $col = $pdo->query("SHOW COLUMNS FROM monitoring_logs LIKE 'tree_id'")->fetch();
    if (!$col) {
        try { $pdo->exec("ALTER TABLE monitoring_logs ADD COLUMN tree_id BIGINT NULL AFTER school_id"); } catch (Throwable $e) { /* ignore */ }
        try { $pdo->exec("ALTER TABLE monitoring_logs ADD CONSTRAINT fk_log_tree FOREIGN KEY (tree_id) REFERENCES trees(id) ON DELETE SET NULL"); } catch (Throwable $e) { /* ignore */ }
    }
}

function hash_password(?string $plain): ?string
{
    if (!$plain) return null;
    return password_hash($plain, PASSWORD_DEFAULT);
}

function verify_password(?string $plain, ?string $hash): bool
{
    if (!$plain || !$hash) return false;
    return password_verify($plain, $hash);
}
