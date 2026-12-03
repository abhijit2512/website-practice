<?php
/* DigitTech Portal — database tables (works on MySQL/MariaDB and SQLite) */
declare(strict_types=1);

function schema_statements(): array
{
    $mysql = cfg('db_driver', 'mysql') !== 'sqlite';
    $id = $mysql ? 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $ref = $mysql ? 'INT UNSIGNED' : 'INTEGER';
    $tail = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    $t = [];
    $t[] = "CREATE TABLE IF NOT EXISTS users (
        id $id,
        name VARCHAR(120) NOT NULL,
        username VARCHAR(60) NOT NULL UNIQUE,
        email VARCHAR(190) NULL,
        phone VARCHAR(30) NULL,
        role VARCHAR(10) NOT NULL DEFAULT 'employee',
        designation VARCHAR(120) NULL,
        department VARCHAR(120) NULL,
        join_date DATE NULL,
        address VARCHAR(255) NULL,
        shift VARCHAR(10) NULL,
        otp_hash CHAR(64) NULL,
        otp_expires DATETIME NULL,
        otp_tries INT NOT NULL DEFAULT 0,
        password_hash VARCHAR(255) NOT NULL,
        active TINYINT NOT NULL DEFAULT 1,
        last_login_at DATETIME NULL,
        created_at DATETIME NOT NULL
    )$tail";
    $t[] = "CREATE TABLE IF NOT EXISTS tasks (
        id $id,
        user_id $ref NOT NULL,
        title VARCHAR(255) NOT NULL,
        details TEXT NULL,
        due_date DATE NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        source VARCHAR(20) NOT NULL DEFAULT 'manual',
        created_by $ref NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        completed_at DATETIME NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )$tail";
    $t[] = "CREATE TABLE IF NOT EXISTS attendance (
        id $id,
        user_id $ref NOT NULL,
        kind VARCHAR(5) NOT NULL,
        at DATETIME NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'pending',
        ip VARCHAR(45) NULL,
        note VARCHAR(255) NULL,
        token_hash CHAR(64) NULL,
        notified VARCHAR(40) NULL,
        decided_at DATETIME NULL,
        decided_by $ref NULL,
        decided_via VARCHAR(10) NULL,
        urgent TINYINT NOT NULL DEFAULT 0,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )$tail";
    $t[] = "CREATE TABLE IF NOT EXISTS holidays (
        id $id,
        day DATE NOT NULL,
        name VARCHAR(150) NOT NULL
    )$tail";
    $t[] = "CREATE TABLE IF NOT EXISTS posts (
        id $id,
        slug VARCHAR(150) NOT NULL UNIQUE,
        title VARCHAR(200) NOT NULL,
        excerpt TEXT NULL,
        body TEXT NOT NULL,
        meta_description VARCHAR(300) NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'draft',
        published_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL
    )$tail";
    $t[] = "CREATE TABLE IF NOT EXISTS login_attempts (
        id $id,
        ident VARCHAR(190) NOT NULL,
        ip VARCHAR(45) NOT NULL,
        at DATETIME NOT NULL
    )$tail";
    $t[] = "CREATE TABLE IF NOT EXISTS voice_logs (
        id $id,
        admin_id $ref NOT NULL,
        transcript TEXT NOT NULL,
        result TEXT NULL,
        applied INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL
    )$tail";
    $t[] = "CREATE TABLE IF NOT EXISTS leaves (
        id $id,
        user_id $ref NOT NULL,
        from_date DATE NOT NULL,
        to_date DATE NOT NULL,
        type VARCHAR(20) NOT NULL DEFAULT 'casual',
        reason TEXT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'pending',
        admin_note VARCHAR(255) NULL,
        token_hash CHAR(64) NULL,
        created_at DATETIME NOT NULL,
        decided_at DATETIME NULL,
        decided_by $ref NULL,
        decided_via VARCHAR(10) NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )$tail";
    $t[] = "CREATE TABLE IF NOT EXISTS wa_inbox (
        id $id,
        msg_id VARCHAR(190) NOT NULL UNIQUE,
        sender VARCHAR(30) NOT NULL,
        kind VARCHAR(10) NOT NULL,
        transcript TEXT NULL,
        result TEXT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'new',
        created_at DATETIME NOT NULL
    )$tail";
    $t[] = "CREATE INDEX idx_tasks_user ON tasks (user_id, status)";
    $t[] = "CREATE INDEX idx_att_user ON attendance (user_id, at)";
    $t[] = "CREATE INDEX idx_att_token ON attendance (token_hash)";
    $t[] = "CREATE INDEX idx_login_ip ON login_attempts (ip, at)";
    $t[] = "CREATE INDEX idx_holiday_day ON holidays (day)";
    $t[] = "CREATE INDEX idx_leave_user ON leaves (user_id, from_date)";
    $t[] = "CREATE INDEX idx_leave_token ON leaves (token_hash)";
    // Upgrades for databases created by an earlier version (ignored if the column already exists)
    foreach (['shift VARCHAR(10) NULL', 'otp_hash CHAR(64) NULL', 'otp_expires DATETIME NULL', 'otp_tries INT NOT NULL DEFAULT 0'] as $col) {
        $t[] = "ALTER TABLE users ADD COLUMN $col";
    }
    $t[] = "ALTER TABLE attendance ADD COLUMN urgent TINYINT NOT NULL DEFAULT 0";
    return $t;
}

function install_schema(): void
{
    foreach (schema_statements() as $sql) {
        try {
            db()->exec($sql);
        } catch (PDOException $ex) {
            // indexes/columns that already exist on re-run: ignore only those
            if (stripos($sql, 'CREATE INDEX') !== 0 && stripos($sql, 'ALTER TABLE') !== 0) throw $ex;
        }
    }
}
