-- ============================================================================
-- STAYIO — general ledger and credit customers
--
-- Run after 04_permissions_update.sql. Re-runnable: it drops and rebuilds only
-- the objects it owns, and seeds the chart of accounts idempotently.
--
-- Two additions:
--
--   1. A double-entry general ledger, so income and expense can be tracked
--      properly rather than inferred from folio_transactions. The folio ledger
--      records what a *guest* owes; the GL records what the *business* earned
--      and spent, which is a different question — a purchase of linen never
--      touches a folio but is unmistakably an expense.
--
--   2. A customers table for credit accounts: corporates, travel agents and
--      event clients who are invoiced rather than settling at the desk. Distinct
--      from `guests`, who are the people occupying rooms. A company is not a
--      guest, and conflating them is why the POS ended up with its own
--      pos_customers table.
-- ============================================================================

SET NAMES utf8mb4;

DROP VIEW  IF EXISTS gl_trial_balance;
DROP VIEW  IF EXISTS gl_account_balances;

-- Children before parents. customer_transactions references gl_journals, so it
-- has to go first or the drop fails with errno 3730 on a re-run.
DROP TABLE IF EXISTS customer_transactions;
DROP TABLE IF EXISTS gl_journal_lines;
DROP TABLE IF EXISTS gl_journals;
DROP TABLE IF EXISTS gl_accounts;

-- The ALTERs at the end of this script add these; drop them before recreating
-- the tables they point at, so a re-run is clean.
SET @drop_folio_fk = IF(
    (SELECT COUNT(*) FROM information_schema.table_constraints
      WHERE table_schema = DATABASE() AND table_name = 'folios'
        AND constraint_name = 'fk_folios_customer') > 0,
    'ALTER TABLE folios DROP FOREIGN KEY fk_folios_customer, DROP COLUMN customer_id',
    'DO 0');
PREPARE stmt FROM @drop_folio_fk; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @drop_res_fk = IF(
    (SELECT COUNT(*) FROM information_schema.table_constraints
      WHERE table_schema = DATABASE() AND table_name = 'reservations'
        AND constraint_name = 'fk_reservations_customer') > 0,
    'ALTER TABLE reservations DROP FOREIGN KEY fk_reservations_customer, DROP COLUMN customer_id',
    'DO 0');
PREPARE stmt FROM @drop_res_fk; EXECUTE stmt; DEALLOCATE PREPARE stmt;

DROP TABLE IF EXISTS customers;


-- ============================================================================
-- 1. CHART OF ACCOUNTS
-- ============================================================================

CREATE TABLE gl_accounts (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    code          VARCHAR(20) UNIQUE NOT NULL,
    name          VARCHAR(150) NOT NULL,
    -- The five classic types. `normal_balance` follows from the type and is
    -- stored so reports do not have to re-derive the sign convention.
    account_type  ENUM('ASSET','LIABILITY','EQUITY','INCOME','EXPENSE') NOT NULL,
    normal_balance ENUM('DEBIT','CREDIT') NOT NULL,
    parent_id     INT NULL,
    -- Marks the accounts the application posts to automatically, so a
    -- reconfiguration cannot leave an auto-posting rule pointing at nothing.
    system_key    VARCHAR(50) NULL,
    description   VARCHAR(255),
    is_active     BOOLEAN DEFAULT TRUE,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES gl_accounts(id) ON DELETE SET NULL,
    UNIQUE KEY uk_system_key (system_key),
    INDEX idx_type (account_type, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 2. JOURNALS
--
-- A journal is a batch of lines that must balance. Nothing enforces that in the
-- schema — it cannot, across rows — so LedgerService checks it before commit and
-- refuses an unbalanced batch. gl_trial_balance then makes any historical
-- imbalance visible rather than hidden.
-- ============================================================================

CREATE TABLE gl_journals (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    journal_number VARCHAR(30) UNIQUE NOT NULL,
    journal_date   DATE NOT NULL,
    -- MANUAL is hand-keyed; the rest are posted by the application and carry a
    -- source reference so an entry can be traced back to what caused it.
    source         ENUM('MANUAL','FOLIO','PURCHASE','PAYMENT','PAYROLL','NIGHT_AUDIT','STOCK')
                   NOT NULL DEFAULT 'MANUAL',
    source_type    VARCHAR(50) NULL,
    source_id      INT NULL,
    -- Idempotency key for automatic postings: a repeated night audit or a
    -- retried receipt must not post the same journal twice.
    source_ref     VARCHAR(100) NULL,
    memo           VARCHAR(255) NOT NULL,
    total_debit    DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total_credit   DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    -- Journals are never deleted. A mistake is reversed by a contra journal
    -- that points back at the original.
    reverses_id    INT NULL,
    posted_by      INT NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reverses_id) REFERENCES gl_journals(id) ON DELETE SET NULL,
    FOREIGN KEY (posted_by)   REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY uk_source_ref (source_ref),
    INDEX idx_date (journal_date),
    INDEX idx_source (source, source_type, source_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE gl_journal_lines (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    journal_id  INT NOT NULL,
    account_id  INT NOT NULL,
    -- One of these is zero on every line. Storing both, rather than a signed
    -- amount, is what makes a trial balance a sum rather than a case statement.
    debit       DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    credit      DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    memo        VARCHAR(255),
    -- Optional analysis dimensions, so revenue can be reported by outlet or
    -- department without a separate account per combination.
    department  VARCHAR(20) NULL,
    outlet_id   INT NULL,
    line_order  INT DEFAULT 0,
    FOREIGN KEY (journal_id) REFERENCES gl_journals(id) ON DELETE CASCADE,
    FOREIGN KEY (account_id) REFERENCES gl_accounts(id),
    FOREIGN KEY (outlet_id)  REFERENCES fb_outlets(id) ON DELETE SET NULL,
    INDEX idx_journal (journal_id, line_order),
    INDEX idx_account (account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 3. CREDIT CUSTOMERS
--
-- Companies and agents billed on account. A guest occupying a room is a
-- `guests` row; the organisation paying for them is a `customers` row, and the
-- same stay can involve both.
-- ============================================================================

CREATE TABLE customers (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    code           VARCHAR(30) UNIQUE NOT NULL,
    name           VARCHAR(200) NOT NULL,
    customer_type  ENUM('CORPORATE','TRAVEL_AGENT','NGO','GOVERNMENT','EVENT_CLIENT','INDIVIDUAL')
                   NOT NULL DEFAULT 'CORPORATE',
    contact_person VARCHAR(150),
    email          VARCHAR(255),
    phone          VARCHAR(50),
    address        TEXT,
    kra_pin        VARCHAR(30),
    -- Zero means cash-only: the credit check refuses any charge.
    credit_limit   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    payment_terms_days INT NOT NULL DEFAULT 30,
    -- Negotiated rate plan, applied when a booking is made against the account.
    rate_plan_id   INT NULL,
    discount_percent DECIMAL(5,2) DEFAULT 0.00,
    is_active      BOOLEAN DEFAULT TRUE,
    notes          TEXT,
    created_by     INT NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (rate_plan_id) REFERENCES rate_plans(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by)   REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_name (name),
    INDEX idx_type (customer_type, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The customer's account: invoices raised against them and payments received.
-- Append-only, like the folio ledger, for the same reason.
CREATE TABLE customer_transactions (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    customer_id    INT NOT NULL,
    tx_date        DATE NOT NULL,
    tx_type        ENUM('INVOICE','PAYMENT','CREDIT_NOTE','ADJUSTMENT') NOT NULL,
    reference      VARCHAR(100),
    description    VARCHAR(255) NOT NULL,
    debit          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    credit         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    due_date       DATE NULL,
    -- Where the charge came from, so an invoice line can be traced to the stay
    -- or event that generated it.
    folio_id       INT NULL,
    event_id       INT NULL,
    journal_id     INT NULL,
    posted_by      INT NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (folio_id)    REFERENCES folios(id) ON DELETE SET NULL,
    FOREIGN KEY (event_id)    REFERENCES events(id) ON DELETE SET NULL,
    FOREIGN KEY (journal_id)  REFERENCES gl_journals(id) ON DELETE SET NULL,
    FOREIGN KEY (posted_by)   REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_customer_date (customer_id, tx_date),
    INDEX idx_type (tx_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Link a folio to the account that will be invoiced for it.
ALTER TABLE folios
    ADD COLUMN customer_id INT NULL AFTER guest_id,
    ADD CONSTRAINT fk_folios_customer
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL;

ALTER TABLE reservations
    ADD COLUMN customer_id INT NULL AFTER guest_id,
    ADD CONSTRAINT fk_reservations_customer
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL;


-- ============================================================================
-- 4. VIEWS
-- ============================================================================

-- Balance per account. Signed to the account's normal balance, so an income
-- account with more credits than debits reads positive rather than negative.
CREATE VIEW gl_account_balances AS
SELECT
    a.id,
    a.code,
    a.name,
    a.account_type,
    a.normal_balance,
    a.system_key,
    COALESCE(SUM(l.debit), 0)  AS total_debit,
    COALESCE(SUM(l.credit), 0) AS total_credit,
    CASE a.normal_balance
        WHEN 'DEBIT'  THEN COALESCE(SUM(l.debit) - SUM(l.credit), 0)
        ELSE               COALESCE(SUM(l.credit) - SUM(l.debit), 0)
    END AS balance
FROM gl_accounts a
LEFT JOIN gl_journal_lines l ON l.account_id = a.id
GROUP BY a.id, a.code, a.name, a.account_type, a.normal_balance, a.system_key;

-- The whole ledger's debits against its credits. These must be equal; the
-- difference column makes it obvious the moment they are not.
CREATE VIEW gl_trial_balance AS
SELECT
    COALESCE(SUM(l.debit), 0)  AS total_debit,
    COALESCE(SUM(l.credit), 0) AS total_credit,
    COALESCE(SUM(l.debit) - SUM(l.credit), 0) AS difference,
    COUNT(DISTINCT l.journal_id) AS journals,
    -- Not `lines`: LINES is reserved in MySQL, from LOAD DATA ... LINES
    -- TERMINATED BY, and an unquoted alias by that name is a syntax error.
    COUNT(*) AS line_count
FROM gl_journal_lines l;


-- ============================================================================
-- 5. CHART OF ACCOUNTS SEED
--
-- Numbering follows the usual convention: 1000 assets, 2000 liabilities,
-- 3000 equity, 4000 income, 5000+ expense. `system_key` marks the accounts the
-- application posts to automatically.
-- ============================================================================

INSERT INTO gl_accounts (code, name, account_type, normal_balance, system_key, description) VALUES
-- Assets
('1000', 'Cash on Hand',            'ASSET', 'DEBIT', 'CASH',        'Till and petty cash floats'),
('1010', 'Bank Account',            'ASSET', 'DEBIT', 'BANK',        'Main operating account'),
('1020', 'Mobile Money',            'ASSET', 'DEBIT', 'MOBILE_MONEY','M-Pesa settlement account'),
('1030', 'Card Settlement',         'ASSET', 'DEBIT', 'CARD',        'Card acquirer clearing account'),
('1100', 'Guest Ledger',            'ASSET', 'DEBIT', 'GUEST_LEDGER','Amounts owed by in-house guests'),
('1110', 'City Ledger',             'ASSET', 'DEBIT', 'CITY_LEDGER', 'Amounts owed by credit customers'),
('1200', 'Inventory',               'ASSET', 'DEBIT', 'INVENTORY',   'Food, beverage, linen and supplies on hand'),
('1300', 'Prepayments',             'ASSET', 'DEBIT', NULL,          'Costs paid in advance'),
-- Liabilities
('2000', 'Trade Payables',          'LIABILITY', 'CREDIT', 'PAYABLES',    'Amounts owed to suppliers'),
('2100', 'VAT Payable',             'LIABILITY', 'CREDIT', 'TAX_PAYABLE', 'Output tax collected, owed to KRA'),
('2200', 'Deposits Held',           'LIABILITY', 'CREDIT', 'DEPOSITS',    'Advance deposits not yet earned'),
('2300', 'Accrued Expenses',        'LIABILITY', 'CREDIT', NULL,          'Costs incurred but not invoiced'),
-- Equity
('3000', 'Owner Capital',           'EQUITY', 'CREDIT', NULL, 'Capital introduced'),
('3900', 'Retained Earnings',       'EQUITY', 'CREDIT', 'RETAINED', 'Accumulated surplus'),
-- Income
('4000', 'Accommodation Revenue',   'INCOME', 'CREDIT', 'REV_ROOM',    'Room nights sold'),
('4100', 'Food Revenue',            'INCOME', 'CREDIT', 'REV_FOOD',    'Restaurant and room-service food'),
('4110', 'Beverage Revenue',        'INCOME', 'CREDIT', 'REV_BEVERAGE','Bar and beverage sales'),
('4200', 'Conference Revenue',      'INCOME', 'CREDIT', 'REV_CONF',    'Venue hire and banqueting'),
('4300', 'Laundry Revenue',         'INCOME', 'CREDIT', 'REV_LAUNDRY', 'Guest laundry'),
('4400', 'Minibar Revenue',         'INCOME', 'CREDIT', 'REV_MINIBAR', 'In-room minibar'),
('4900', 'Other Revenue',           'INCOME', 'CREDIT', 'REV_OTHER',   'Anything not classified above'),
-- Cost of sales
('5000', 'Food Cost',               'EXPENSE', 'DEBIT', 'COS_FOOD',     'Food consumed'),
('5010', 'Beverage Cost',           'EXPENSE', 'DEBIT', 'COS_BEVERAGE', 'Beverage consumed'),
('5020', 'Guest Supplies',          'EXPENSE', 'DEBIT', 'COS_SUPPLIES', 'Amenities and consumables'),
('5030', 'Laundry Cost',            'EXPENSE', 'DEBIT', 'COS_LAUNDRY',  'Detergent, linen replacement'),
('5090', 'Stock Losses',            'EXPENSE', 'DEBIT', 'STOCK_LOSS',   'Waste, breakage and shrinkage'),
-- Operating expenses
('6000', 'Salaries and Wages',      'EXPENSE', 'DEBIT', NULL, 'Payroll'),
('6100', 'Electricity and Water',   'EXPENSE', 'DEBIT', NULL, 'Utilities'),
('6200', 'Repairs and Maintenance', 'EXPENSE', 'DEBIT', NULL, 'Building and equipment upkeep'),
('6300', 'Marketing',               'EXPENSE', 'DEBIT', NULL, 'Advertising and promotion'),
('6400', 'OTA Commission',          'EXPENSE', 'DEBIT', 'OTA_COMMISSION', 'Channel commission'),
('6500', 'Licences and Fees',       'EXPENSE', 'DEBIT', NULL, 'Statutory licences'),
('6600', 'Telephone and Internet',  'EXPENSE', 'DEBIT', NULL, 'Communications'),
('6700', 'Insurance',               'EXPENSE', 'DEBIT', NULL, 'Property and liability cover'),
('6800', 'Professional Fees',       'EXPENSE', 'DEBIT', NULL, 'Audit, legal and consultancy'),
('6900', 'Bank Charges',            'EXPENSE', 'DEBIT', NULL, 'Bank and card processing fees'),
('7000', 'Depreciation',            'EXPENSE', 'DEBIT', NULL, 'Non-cash asset write-down'),
('7900', 'Sundry Expenses',         'EXPENSE', 'DEBIT', 'EXP_OTHER', 'Anything not classified above')
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description);


-- ============================================================================
-- 6. DEMO CREDIT CUSTOMERS
-- ============================================================================

INSERT INTO customers (code, name, customer_type, contact_person, email, phone,
                       credit_limit, payment_terms_days, discount_percent, kra_pin) VALUES
('CUS-00001', 'Christian Health Association of Kenya', 'NGO',
    'Procurement Office', 'procurement@chak.or.ke', '+254 20 8155978', 500000.00, 30, 25.00, 'P051100200A'),
('CUS-00002', 'Nairobi Corporate Travel Ltd', 'TRAVEL_AGENT',
    'Susan Kilonzo', 'bookings@nctravel.co.ke', '+254 722 445 118', 300000.00, 30, 15.00, 'P051300400B'),
('CUS-00003', 'Ministry of Health', 'GOVERNMENT',
    'Conference Desk', 'events@health.go.ke', '+254 20 2717077', 800000.00, 45, 20.00, 'P051500600C'),
('CUS-00004', 'Safari Adventures Kenya', 'TRAVEL_AGENT',
    'Daniel Mutiso', 'ops@safariadventures.co.ke', '+254 733 220 118', 150000.00, 14, 12.00, 'P051700800D')
ON DUPLICATE KEY UPDATE name = VALUES(name);


SELECT
    (SELECT COUNT(*) FROM gl_accounts)  AS chart_accounts,
    (SELECT COUNT(*) FROM customers)    AS credit_customers,
    (SELECT total_debit FROM gl_trial_balance) AS gl_debit,
    (SELECT total_credit FROM gl_trial_balance) AS gl_credit;
