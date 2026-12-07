CREATE TABLE IF NOT EXISTS finance_installments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sale_id BIGINT UNSIGNED NOT NULL,
    due_on DATE NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    notes VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY finance_installments_sale_due_index (sale_id, status, due_on, id),
    CONSTRAINT finance_installments_sale_fk FOREIGN KEY (sale_id) REFERENCES student_sales (id),
    CONSTRAINT finance_installments_creator_fk FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT finance_installments_updater_fk FOREIGN KEY (updated_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_statement_entries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    kassa_id BIGINT UNSIGNED NOT NULL,
    period_from DATE NOT NULL,
    period_to DATE NOT NULL,
    reference VARCHAR(120) NOT NULL,
    received_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    spent_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    status VARCHAR(16) NOT NULL DEFAULT 'pending',
    notes VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY finance_statement_reference_unique (kassa_id, period_from, period_to, reference),
    CONSTRAINT finance_statement_kassa_fk FOREIGN KEY (kassa_id) REFERENCES kassas (id),
    CONSTRAINT finance_statement_creator_fk FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT finance_statement_updater_fk FOREIGN KEY (updated_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    direction VARCHAR(12) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    notes VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY finance_categories_name_unique (direction, name),
    CONSTRAINT finance_categories_creator_fk FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT finance_categories_updater_fk FOREIGN KEY (updated_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_cash_movements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    kassa_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NULL,
    direction VARCHAR(12) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    occurred_at DATETIME NOT NULL,
    counterparty VARCHAR(190) NULL,
    notes VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY finance_movements_kassa_date_index (kassa_id, occurred_at, id),
    CONSTRAINT finance_movements_kassa_fk FOREIGN KEY (kassa_id) REFERENCES kassas (id),
    CONSTRAINT finance_movements_category_fk FOREIGN KEY (category_id) REFERENCES finance_categories (id),
    CONSTRAINT finance_movements_creator_fk FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_staff_postings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_id BIGINT UNSIGNED NOT NULL,
    kind VARCHAR(12) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    occurred_at DATETIME NOT NULL,
    reason VARCHAR(190) NOT NULL,
    notes VARCHAR(255) NULL,
    kassa_id BIGINT UNSIGNED NULL,
    category_id BIGINT UNSIGNED NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY finance_postings_employee_index (employee_id, kind, occurred_at),
    KEY finance_postings_kassa_date_index (kassa_id, occurred_at, id),
    CONSTRAINT finance_postings_employee_fk FOREIGN KEY (employee_id) REFERENCES users (id),
    CONSTRAINT finance_postings_kassa_fk FOREIGN KEY (kassa_id) REFERENCES kassas (id),
    CONSTRAINT finance_postings_category_fk FOREIGN KEY (category_id) REFERENCES finance_categories (id),
    CONSTRAINT finance_postings_creator_fk FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_piecework_rates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    activity VARCHAR(12) NOT NULL,
    employee_id BIGINT UNSIGNED NULL,
    qualification VARCHAR(120) NULL,
    rate_basis VARCHAR(12) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    starts_on DATE NULL,
    ends_on DATE NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    notes VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT finance_rates_employee_fk FOREIGN KEY (employee_id) REFERENCES users (id),
    CONSTRAINT finance_rates_creator_fk FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT finance_rates_updater_fk FOREIGN KEY (updated_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE kassas ADD COLUMN kind VARCHAR(12) NOT NULL DEFAULT 'cash' AFTER description;
