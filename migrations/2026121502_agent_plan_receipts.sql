CREATE TABLE IF NOT EXISTS agent_plan_receipts (
    plan_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    tenant_id INT NOT NULL,
    user_id INT NOT NULL,
    expires_at DATETIME NOT NULL,
    response_json MEDIUMTEXT NULL,
    INDEX idx_plan_receipts_expiry (tenant_id, user_id, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
