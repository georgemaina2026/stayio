-- ============================================================================
-- STAYIO — HOSPITALITY MANAGEMENT SYSTEM
-- Canonical database schema (MySQL 8.0+ / verified on 8.4)
--
-- Merged from the two partial drafts now kept in sql/_archive/:
--   hospitality_full_schema.original.sql  — used as the structural base
--   stayio.original.sql                   — contributed 6 tables it lacked
--
-- Import order:  01_schema.sql  ->  02_seed.sql
--
-- Corrections applied against the drafts (each broke import or runtime):
--   1. JSON columns cannot take a literal DEFAULT in MySQL 8. Every
--      `JSON DEFAULT '[]'` is now `DEFAULT (JSON_ARRAY())`.
--   2. stock_levels indexed a `reorder_level` column it does not own; the
--      reorder index belongs on inventory_items.
--   3. rooms gained the `is_active` flag that
--      sp_night_audit_roll_availability already filtered on.
--   4. Added the `vendors` table that purchase_orders.vendor_id referenced.
--   5. Tables are declared in dependency order so every FK resolves without
--      relying on FOREIGN_KEY_CHECKS being off.
--   6. Night-audit VAT is read from system_config instead of being hardcoded
--      at 14%, and the posting user is resolved rather than assumed to be 1.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+03:00';

-- Dropped children-first so the script is re-runnable without FK juggling.
DROP VIEW  IF EXISTS kds_expo_view;
DROP VIEW  IF EXISTS room_availability_view;
DROP VIEW  IF EXISTS folio_balance_view;

DROP TRIGGER IF EXISTS trg_room_status_audit;
DROP TRIGGER IF EXISTS trg_folio_balance_insert;

DROP PROCEDURE IF EXISTS sp_night_audit_check_open_txns;
DROP PROCEDURE IF EXISTS sp_night_audit_post_room_charges;
DROP PROCEDURE IF EXISTS sp_night_audit_process_no_shows;
DROP PROCEDURE IF EXISTS sp_night_audit_roll_availability;

DROP TABLE IF EXISTS job_queue_failed;
DROP TABLE IF EXISTS job_queue;
DROP TABLE IF EXISTS night_audit_logs;
DROP TABLE IF EXISTS system_config;
DROP TABLE IF EXISTS itims_guest_logs;
DROP TABLE IF EXISTS itims_config;
DROP TABLE IF EXISTS ota_reservations;
DROP TABLE IF EXISTS ota_mappings;
DROP TABLE IF EXISTS kds_allergy_alerts;
DROP TABLE IF EXISTS allergy_keywords;
DROP TABLE IF EXISTS kds_audit_log;
DROP TABLE IF EXISTS kds_print_queue;
DROP TABLE IF EXISTS kds_ticket_items;
DROP TABLE IF EXISTS kds_tickets;
DROP TABLE IF EXISTS menu_item_stations;
DROP TABLE IF EXISTS kds_stations;
DROP TABLE IF EXISTS minibar_consumptions;
DROP TABLE IF EXISTS housekeeping_tasks;
DROP TABLE IF EXISTS maintenance_requests;
DROP TABLE IF EXISTS laundry_order_items;
DROP TABLE IF EXISTS laundry_orders;
DROP TABLE IF EXISTS laundry_items;
DROP TABLE IF EXISTS purchase_order_items;
DROP TABLE IF EXISTS purchase_orders;
DROP TABLE IF EXISTS vendors;
DROP TABLE IF EXISTS stock_movements;
DROP TABLE IF EXISTS stock_levels;
DROP TABLE IF EXISTS inventory_locations;
DROP TABLE IF EXISTS inventory_items;
DROP TABLE IF EXISTS inventory_categories;
DROP TABLE IF EXISTS event_deposits;
DROP TABLE IF EXISTS beo_menu_packages;
DROP TABLE IF EXISTS beo_line_items;
DROP TABLE IF EXISTS event_beos;
DROP TABLE IF EXISTS event_staffing;
DROP TABLE IF EXISTS event_venues;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS venue_layout_items;
DROP TABLE IF EXISTS venue_inventory;
DROP TABLE IF EXISTS venue_layouts;
DROP TABLE IF EXISTS venues;
DROP TABLE IF EXISTS fb_order_items;
DROP TABLE IF EXISTS fb_orders;
DROP TABLE IF EXISTS menu_items;
DROP TABLE IF EXISTS menu_categories;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS folio_transactions;
DROP TABLE IF EXISTS folios;
DROP TABLE IF EXISTS room_block_items;
DROP TABLE IF EXISTS room_blocks;
DROP TABLE IF EXISTS reservation_rooms;
DROP TABLE IF EXISTS reservations;
DROP TABLE IF EXISTS guests;
DROP TABLE IF EXISTS availability_controls;
DROP TABLE IF EXISTS rate_plans;
DROP TABLE IF EXISTS rooms;
DROP TABLE IF EXISTS floors;
DROP TABLE IF EXISTS buildings;
DROP TABLE IF EXISTS room_types;
DROP TABLE IF EXISTS fb_outlets;
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS refresh_tokens;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS roles;


-- ============================================================================
-- 1. ADMIN, SECURITY & AUDIT
-- ============================================================================

CREATE TABLE roles (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    -- A JSON array of permission strings. '["*"]' means every permission.
    permissions JSON NOT NULL DEFAULT (JSON_ARRAY()),
    description TEXT,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_role_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Declared before `users` so users.outlet_id can reference it: an F&B server is
-- pinned to the outlet they take orders for.
CREATE TABLE fb_outlets (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(100) NOT NULL,
    code         VARCHAR(30) UNIQUE NOT NULL,
    outlet_type  ENUM('RESTAURANT','BAR','ROOM_SERVICE','CAFE') NOT NULL,
    opening_time TIME,
    closing_time TIME,
    -- Default tax rate applied to this outlet's lines; NULL falls back to the
    -- property-wide system_config tax_rate.
    tax_rate     DECIMAL(5,2) NULL,
    service_charge_percent DECIMAL(5,2) DEFAULT 0.00,
    is_active    BOOLEAN DEFAULT TRUE,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50) UNIQUE NOT NULL,
    -- Argon2id hashes are ~96 chars; 255 leaves room for a future algorithm.
    password_hash VARCHAR(255) NOT NULL,
    full_name     VARCHAR(200),
    email         VARCHAR(255),
    phone         VARCHAR(50),
    role_id       INT NOT NULL,
    department    ENUM('FRONT_OFFICE','HOUSEKEEPING','F&B','ACCOUNTING','MANAGEMENT','IT')
                  NOT NULL DEFAULT 'FRONT_OFFICE',
    outlet_id     INT NULL,
    -- Short numeric PIN for POS/KDS terminal login; hashed, never plaintext.
    pin_hash      VARCHAR(255) NULL,
    is_active     BOOLEAN DEFAULT TRUE,
    last_login    TIMESTAMP NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id)   REFERENCES roles(id),
    FOREIGN KEY (outlet_id) REFERENCES fb_outlets(id) ON DELETE SET NULL,
    INDEX idx_username (username),
    INDEX idx_department (department),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE refresh_tokens (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    token_jti  VARCHAR(64) NOT NULL,
    -- SHA-256 of the token. The token itself is never stored, so a database
    -- leak cannot be replayed as a session.
    token_hash VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    revoked    BOOLEAN DEFAULT FALSE,
    ip_address VARCHAR(45),
    user_agent VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY uk_jti (token_jti),
    INDEX idx_user_revoked (user_id, revoked),
    INDEX idx_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only. Nothing in the application issues UPDATE or DELETE here.
CREATE TABLE audit_logs (
    id          BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NULL,
    action      VARCHAR(100) NOT NULL,
    entity_type VARCHAR(50),
    entity_id   INT,
    old_values  JSON NULL,
    new_values  JSON NULL,
    ip_address  VARCHAR(45),
    user_agent  VARCHAR(255),
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- No FK to users: audit rows must outlive the account that created them.
    INDEX idx_entity (entity_type, entity_id),
    INDEX idx_user (user_id, created_at),
    INDEX idx_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Failed authentication attempts, for rate limiting. See sql/06_rate_limiting.sql
-- for the reasoning; that file exists so an already-deployed database can gain
-- this table without a full re-import, and is a no-op on a fresh install.
CREATE TABLE auth_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- 'login', 'login_ip', 'pin' or 'refresh'.
    scope        VARCHAR(32)  NOT NULL,
    -- An address, or an address and username together.
    identifier   VARCHAR(190) NOT NULL,
    attempted_at DATETIME     NOT NULL,
    PRIMARY KEY (id),
    INDEX idx_lookup (scope, identifier, attempted_at),
    INDEX idx_pruning (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 2. PROPERTY & ROOMS
-- ============================================================================

CREATE TABLE buildings (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL,
    code       VARCHAR(20),
    address    TEXT,
    is_active  BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE floors (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    building_id    INT NOT NULL,
    floor_number   INT NOT NULL,
    name           VARCHAR(50),
    floor_plan_svg TEXT,
    FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE CASCADE,
    UNIQUE KEY uk_building_floor (building_id, floor_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE room_types (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    code          VARCHAR(20) UNIQUE NOT NULL,
    name          VARCHAR(100) NOT NULL,
    base_capacity INT NOT NULL DEFAULT 1,
    max_capacity  INT NOT NULL DEFAULT 2,
    size_sqm      DECIMAL(5,2),
    description   TEXT,
    amenities     JSON DEFAULT (JSON_ARRAY()),
    base_rate     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    is_active     BOOLEAN DEFAULT TRUE,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rooms (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    room_number         VARCHAR(20) UNIQUE NOT NULL,
    room_type_id        INT NOT NULL,
    floor_id            INT NULL,
    wing                VARCHAR(50),
    -- `status` is the front-office view (can I sell it?); housekeeping_status is
    -- the operational view (is it clean?). They move independently.
    status              ENUM('VACANT_CLEAN','VACANT_DIRTY','INSPECTED','OCCUPIED','OOO','MAINTENANCE')
                        NOT NULL DEFAULT 'VACANT_CLEAN',
    housekeeping_status ENUM('CLEAN','DIRTY','INSPECTED','CLEANING')
                        NOT NULL DEFAULT 'CLEAN',
    is_smoking          BOOLEAN DEFAULT FALSE,
    is_virtual          BOOLEAN DEFAULT FALSE,
    day_use_max_hours   INT NULL,
    adjoining_room_id   INT NULL,
    -- Added here: sp_night_audit_roll_availability filters on it, and the
    -- original schema never declared it.
    is_active           BOOLEAN DEFAULT TRUE,
    notes               TEXT,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (room_type_id)      REFERENCES room_types(id),
    FOREIGN KEY (floor_id)          REFERENCES floors(id) ON DELETE SET NULL,
    FOREIGN KEY (adjoining_room_id) REFERENCES rooms(id)  ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_hk_status (housekeeping_status),
    INDEX idx_floor (floor_id),
    INDEX idx_type_active (room_type_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rate_plans (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    room_type_id         INT NOT NULL,
    code                 VARCHAR(50) UNIQUE NOT NULL,
    name                 VARCHAR(100),
    base_rate            DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    -- FIXED  = use base_rate as-is
    -- PERCENT= parent.rate * (1 + derivation_value/100)
    -- LINKED = parent.rate + derivation_value
    derivation_type      ENUM('FIXED','PERCENT','LINKED') NOT NULL DEFAULT 'FIXED',
    parent_rate_plan_id  INT NULL,
    derivation_value     DECIMAL(10,2) NULL,
    -- Restrictions
    min_stay             INT DEFAULT 1,
    max_stay             INT DEFAULT 365,
    closed_to_arrival    BOOLEAN DEFAULT FALSE,
    closed_to_departure  BOOLEAN DEFAULT FALSE,
    cut_off_days         INT DEFAULT 0,
    -- Optional seasonal window; NULL/NULL means always applicable.
    valid_from           DATE NULL,
    valid_to             DATE NULL,
    -- Days this plan may be sold on. NULL = all days.
    day_of_week          SET('Mon','Tue','Wed','Thu','Fri','Sat','Sun') NULL,
    is_active            BOOLEAN DEFAULT TRUE,
    created_at           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_type_id)        REFERENCES room_types(id),
    FOREIGN KEY (parent_rate_plan_id) REFERENCES rate_plans(id) ON DELETE SET NULL,
    INDEX idx_room_type (room_type_id, is_active),
    INDEX idx_validity (valid_from, valid_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per room type per date. total_rooms may exceed the physical count to
-- permit controlled overbooking (105 sellable against 100 built).
CREATE TABLE availability_controls (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    room_type_id      INT NOT NULL,
    control_date      DATE NOT NULL,
    total_rooms       INT NOT NULL DEFAULT 0,
    sold_rooms        INT NOT NULL DEFAULT 0,
    stop_sell         BOOLEAN DEFAULT FALSE,
    min_stay_override INT NULL,
    max_stay_override INT NULL,
    rate_override     DECIMAL(10,2) NULL,
    updated_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (room_type_id) REFERENCES room_types(id) ON DELETE CASCADE,
    UNIQUE KEY uk_avail (room_type_id, control_date),
    INDEX idx_date (control_date),
    INDEX idx_stop_sell (stop_sell)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 3. GUESTS & RESERVATIONS
-- ============================================================================

CREATE TABLE guests (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    first_name    VARCHAR(100) NOT NULL,
    last_name     VARCHAR(100) NOT NULL,
    email         VARCHAR(255),
    phone         VARCHAR(50),
    nationality   VARCHAR(100),
    id_type       ENUM('PASSPORT','NATIONAL_ID','DRIVERS_LICENSE') NULL,
    id_number     VARCHAR(100) NULL,
    date_of_birth DATE,
    address       TEXT,
    vip_level     ENUM('NONE','SILVER','GOLD','PLATINUM') DEFAULT 'NONE',
    preferences   JSON DEFAULT (JSON_OBJECT()),
    notes         TEXT,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    -- MySQL permits repeated NULLs in a UNIQUE key, so walk-ins without ID
    -- documents do not collide with each other.
    UNIQUE KEY uk_guest_id_doc (id_type, id_number),
    INDEX idx_email (email),
    INDEX idx_name (last_name, first_name),
    INDEX idx_phone (phone),
    INDEX idx_vip (vip_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reservations (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    reservation_code    VARCHAR(20) UNIQUE NOT NULL,
    guest_id            INT NOT NULL,
    booking_source      ENUM('DIRECT','OTA','WALKIN','PHONE','AGENT') NOT NULL DEFAULT 'DIRECT',
    ota_reference       VARCHAR(100),
    status              ENUM('TENTATIVE','CONFIRMED','CHECKED_IN','CHECKED_OUT','CANCELLED','NO_SHOW')
                        NOT NULL DEFAULT 'CONFIRMED',
    check_in            DATE NOT NULL,
    check_out           DATE NOT NULL,
    -- Actual timestamps, as distinct from the booked dates above.
    checked_in_at       DATETIME NULL,
    checked_out_at      DATETIME NULL,
    num_adults          INT DEFAULT 1,
    num_children        INT DEFAULT 0,
    total_amount        DECIMAL(12,2) DEFAULT 0.00,
    deposit_amount      DECIMAL(12,2) DEFAULT 0.00,
    cancellation_policy TEXT,
    cancelled_at        DATETIME NULL,
    cancellation_reason VARCHAR(255),
    special_requests    TEXT,
    created_by          INT NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (guest_id)   REFERENCES guests(id),
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_dates (check_in, check_out),
    INDEX idx_status (status),
    INDEX idx_status_dates (status, check_in, check_out),
    INDEX idx_source (booking_source),
    INDEX idx_ota_ref (ota_reference)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reservation_rooms (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL,
    room_id        INT NULL,               -- NULL until a room is assigned
    room_type_id   INT NOT NULL,           -- what was sold, even pre-assignment
    rate_plan_id   INT NULL,
    -- Rate snapshot at booking time. Never recalculated: the guest is owed the
    -- price they were quoted even if the rate plan changes later.
    room_rate      DECIMAL(10,2) NOT NULL,
    adults         INT DEFAULT 1,
    children       INT DEFAULT 0,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
    FOREIGN KEY (room_id)        REFERENCES rooms(id)        ON DELETE SET NULL,
    FOREIGN KEY (room_type_id)   REFERENCES room_types(id),
    FOREIGN KEY (rate_plan_id)   REFERENCES rate_plans(id)   ON DELETE SET NULL,
    INDEX idx_reservation (reservation_id),
    INDEX idx_room (room_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Group inventory held under one reservation (conference blocks, tour groups).
CREATE TABLE room_blocks (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    block_name     VARCHAR(100) NOT NULL,
    reservation_id INT NULL,
    status         ENUM('HOLD','DEFINITE','CANCELLED') DEFAULT 'HOLD',
    cutoff_date    DATE NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE room_block_items (
    id       INT AUTO_INCREMENT PRIMARY KEY,
    block_id INT NOT NULL,
    room_id  INT NOT NULL,
    rate     DECIMAL(10,2),
    FOREIGN KEY (block_id) REFERENCES room_blocks(id) ON DELETE CASCADE,
    FOREIGN KEY (room_id)  REFERENCES rooms(id),
    UNIQUE KEY uk_block_room (block_id, room_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 4. FOLIO & BILLING
-- ============================================================================

CREATE TABLE folios (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    folio_number   VARCHAR(30) UNIQUE NOT NULL,
    reservation_id INT NULL,        -- NULL for a walk-in F&B or event folio
    guest_id       INT NULL,
    folio_type     ENUM('MASTER','GUEST','GROUP') DEFAULT 'GUEST',
    status         ENUM('OPEN','CLOSED','TRANSFERRED') DEFAULT 'OPEN',
    -- Maintained by trg_folio_balance_insert. Debits raise it, credits lower it,
    -- so a positive balance is money the guest owes.
    balance        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    closed_at      DATETIME NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE SET NULL,
    FOREIGN KEY (guest_id)       REFERENCES guests(id)       ON DELETE SET NULL,
    INDEX idx_reservation (reservation_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only ledger. Corrections are posted as reversing entries; rows are
-- never updated or deleted, which is what makes the night audit trustworthy.
CREATE TABLE folio_transactions (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    folio_id        INT NOT NULL,
    tx_date         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- ROOM, TAX, F&B, LAUNDRY, CONF, MINIBAR, PAYMENT, ADJUSTMENT
    department_code VARCHAR(20) NOT NULL,
    description     VARCHAR(255) NOT NULL,
    debit           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    credit          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    payment_method  ENUM('CASH','CARD','BANK_TRANSFER','MOBILE_MONEY','COMPLIMENTARY') NULL,
    reference       VARCHAR(100),
    -- Set when this row reverses an earlier one, so corrections are traceable.
    reverses_id     INT NULL,
    posted_by       INT NOT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (folio_id)    REFERENCES folios(id),
    FOREIGN KEY (posted_by)   REFERENCES users(id),
    FOREIGN KEY (reverses_id) REFERENCES folio_transactions(id) ON DELETE SET NULL,
    INDEX idx_folio_date (folio_id, tx_date),
    INDEX idx_dept (department_code),
    INDEX idx_date (tx_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    folio_id         INT NOT NULL,
    amount           DECIMAL(12,2) NOT NULL,
    method           ENUM('CASH','CREDIT_CARD','DEBIT_CARD','MOBILE_MONEY','BANK_TRANSFER') NOT NULL,
    card_last_four   VARCHAR(4),
    auth_code        VARCHAR(100),
    -- M-Pesa / mobile money confirmation code.
    mobile_reference VARCHAR(50),
    status           ENUM('PENDING','CAPTURED','REFUNDED','FAILED') DEFAULT 'PENDING',
    -- The credit line this payment created on the folio.
    transaction_id   INT NULL,
    received_by      INT NULL,
    transaction_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (folio_id)       REFERENCES folios(id),
    FOREIGN KEY (transaction_id) REFERENCES folio_transactions(id) ON DELETE SET NULL,
    FOREIGN KEY (received_by)    REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_folio (folio_id),
    INDEX idx_status (status),
    INDEX idx_date (transaction_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 5. F&B / POS
-- ============================================================================

CREATE TABLE menu_categories (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    outlet_id     INT NULL,          -- NULL = shared across outlets
    display_order INT DEFAULT 0,
    colour        VARCHAR(20),       -- POS tile tint
    is_active     BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (outlet_id) REFERENCES fb_outlets(id) ON DELETE CASCADE,
    INDEX idx_outlet_order (outlet_id, display_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE menu_items (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    outlet_id     INT NULL,
    category_id   INT NULL,
    code          VARCHAR(30),
    name          VARCHAR(200) NOT NULL,
    description   TEXT,
    price         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    cost_price    DECIMAL(10,2),     -- for COGS / margin reporting
    tax_rate      DECIMAL(5,2) NULL, -- NULL inherits the outlet then property rate
    recipe_id     INT NULL,          -- future BOM link into inventory
    image_url     VARCHAR(500),
    course        ENUM('STARTER','MAIN','DESSERT','BEVERAGE') DEFAULT 'MAIN',
    display_order INT DEFAULT 0,
    is_available  BOOLEAN DEFAULT TRUE,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (outlet_id)   REFERENCES fb_outlets(id)      ON DELETE SET NULL,
    FOREIGN KEY (category_id) REFERENCES menu_categories(id) ON DELETE SET NULL,
    INDEX idx_outlet (outlet_id, is_available),
    INDEX idx_category (category_id, display_order),
    INDEX idx_course (course)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fb_orders (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    order_number   VARCHAR(30) UNIQUE NOT NULL,
    outlet_id      INT NOT NULL,
    order_type     ENUM('DINE_IN','TAKEAWAY','ROOM_SERVICE','EVENT') NOT NULL,
    room_id        INT NULL,
    reservation_id INT NULL,
    -- Set when the bill is charged to a guest folio rather than settled at
    -- the till.
    folio_id       INT NULL,
    event_id       INT NULL,
    table_number   VARCHAR(20),
    guest_name     VARCHAR(200),
    covers         INT DEFAULT 1,
    status         ENUM('OPEN','SENT','PREPARING','READY','SERVED','BILLED','PAID','CANCELLED')
                   NOT NULL DEFAULT 'OPEN',
    -- Set once the order has been pushed to the kitchen, so a re-send cannot
    -- silently duplicate tickets.
    sent_at        DATETIME NULL,
    subtotal       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    discount_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    service_charge DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    tax_total      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    settled_method ENUM('CASH','CARD','MOBILE_MONEY','ROOM_CHARGE','COMPLIMENTARY') NULL,
    server_id      INT NULL,
    created_by     INT NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (outlet_id)      REFERENCES fb_outlets(id),
    FOREIGN KEY (room_id)        REFERENCES rooms(id)        ON DELETE SET NULL,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE SET NULL,
    FOREIGN KEY (folio_id)       REFERENCES folios(id)       ON DELETE SET NULL,
    FOREIGN KEY (server_id)      REFERENCES users(id)        ON DELETE SET NULL,
    FOREIGN KEY (created_by)     REFERENCES users(id)        ON DELETE SET NULL,
    INDEX idx_outlet_status (outlet_id, status),
    INDEX idx_room (room_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fb_order_items (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    order_id             INT NOT NULL,
    menu_item_id         INT NOT NULL,
    -- Name and price are denormalised so a reprinted bill matches what the
    -- guest was charged, even after the menu is re-priced.
    item_name            VARCHAR(200) NOT NULL,
    quantity             INT NOT NULL DEFAULT 1,
    unit_price           DECIMAL(10,2) NOT NULL,
    discount_amount      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    tax_amount           DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    line_total           DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    special_instructions TEXT,
    course               ENUM('STARTER','MAIN','DESSERT','BEVERAGE') DEFAULT 'MAIN',
    status               ENUM('PENDING','SENT','PREPARING','READY','SERVED','VOIDED')
                         NOT NULL DEFAULT 'PENDING',
    voided_by            INT NULL,
    void_reason          VARCHAR(255),
    created_at           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id)     REFERENCES fb_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (menu_item_id) REFERENCES menu_items(id),
    FOREIGN KEY (voided_by)    REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_order (order_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 6. KITCHEN DISPLAY SYSTEM
-- ============================================================================

CREATE TABLE kds_stations (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    name             VARCHAR(100) NOT NULL,
    code             VARCHAR(50) UNIQUE NOT NULL,
    -- EXPO consolidates every station rather than owning items of its own.
    station_type     ENUM('PREP','EXPO') NOT NULL DEFAULT 'PREP',
    display_order    INT DEFAULT 0,
    -- SLA thresholds the KDS colours cells by.
    target_minutes   INT DEFAULT 15,
    warning_minutes  INT DEFAULT 20,
    critical_minutes INT DEFAULT 30,
    printer_ip       VARCHAR(50),
    printer_port     INT DEFAULT 9100,
    printer_type     ENUM('THERMAL_80MM','THERMAL_58MM') DEFAULT 'THERMAL_80MM',
    is_active        BOOLEAN DEFAULT TRUE,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Routes a menu item to one or more stations. A steak with a side salad fires
-- at both the hot and cold line, so is_primary marks which owns the ticket.
CREATE TABLE menu_item_stations (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    menu_item_id INT NOT NULL,
    station_id   INT NOT NULL,
    is_primary   BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (menu_item_id) REFERENCES menu_items(id)   ON DELETE CASCADE,
    FOREIGN KEY (station_id)   REFERENCES kds_stations(id) ON DELETE CASCADE,
    UNIQUE KEY uk_item_station (menu_item_id, station_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kds_tickets (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    fb_order_id   INT NOT NULL,
    station_id    INT NOT NULL,
    ticket_number VARCHAR(20) NOT NULL,
    source_type   ENUM('DINE_IN','ROOM_SERVICE','TAKEAWAY','EVENT') NOT NULL,
    table_number  VARCHAR(20),
    room_number   VARCHAR(20),
    guest_name    VARCHAR(200),
    server_name   VARCHAR(100),
    priority      ENUM('NORMAL','RUSH','VIP','ALLERGY') NOT NULL DEFAULT 'NORMAL',
    status        ENUM('NEW','PREPARING','READY','SERVED','VOIDED') NOT NULL DEFAULT 'NEW',
    item_count    INT NOT NULL DEFAULT 0,
    started_at    TIMESTAMP NULL,
    ready_at      TIMESTAMP NULL,
    served_at     TIMESTAMP NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (fb_order_id) REFERENCES fb_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (station_id)  REFERENCES kds_stations(id),
    UNIQUE KEY uk_order_station (fb_order_id, station_id, ticket_number),
    INDEX idx_station_status (station_id, status),
    INDEX idx_fb_order (fb_order_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kds_ticket_items (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    kds_ticket_id        INT NOT NULL,
    fb_order_item_id     INT NOT NULL,
    menu_item_name       VARCHAR(200) NOT NULL,
    quantity             INT NOT NULL,
    special_instructions TEXT,
    course               ENUM('STARTER','MAIN','DESSERT','BEVERAGE') DEFAULT 'MAIN',
    status               ENUM('PENDING','PREPARING','READY','SERVED','VOIDED')
                         NOT NULL DEFAULT 'PENDING',
    started_at           TIMESTAMP NULL,
    ready_at             TIMESTAMP NULL,
    FOREIGN KEY (kds_ticket_id)    REFERENCES kds_tickets(id)    ON DELETE CASCADE,
    FOREIGN KEY (fb_order_item_id) REFERENCES fb_order_items(id) ON DELETE CASCADE,
    INDEX idx_ticket (kds_ticket_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Buffers ESC/POS payloads so a printer being offline never blocks the order.
CREATE TABLE kds_print_queue (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    kds_ticket_id INT NOT NULL,
    station_id    INT NOT NULL,
    print_data    BLOB NOT NULL,
    status        ENUM('PENDING','SENT','FAILED') DEFAULT 'PENDING',
    retry_count   INT DEFAULT 0,
    last_error    VARCHAR(255),
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    sent_at       TIMESTAMP NULL,
    FOREIGN KEY (kds_ticket_id) REFERENCES kds_tickets(id)  ON DELETE CASCADE,
    FOREIGN KEY (station_id)    REFERENCES kds_stations(id),
    INDEX idx_status (status, retry_count)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kds_audit_log (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    kds_ticket_id INT NOT NULL,
    action        ENUM('CREATED','STARTED','ITEM_STARTED','ITEM_READY','ALL_READY',
                       'BUMPED','VOIDED','RECALL') NOT NULL,
    action_by     VARCHAR(100),
    old_status    VARCHAR(50),
    new_status    VARCHAR(50),
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (kds_ticket_id) REFERENCES kds_tickets(id) ON DELETE CASCADE,
    INDEX idx_ticket (kds_ticket_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE allergy_keywords (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    keyword     VARCHAR(100) NOT NULL,
    severity    ENUM('HIGH','CRITICAL') DEFAULT 'HIGH',
    alert_color VARCHAR(20) DEFAULT '#d32f2f',
    is_active   BOOLEAN DEFAULT TRUE,
    UNIQUE KEY uk_keyword (keyword)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kds_allergy_alerts (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    kds_ticket_id        INT NOT NULL,
    fb_order_item_id     INT NULL,
    detected_keyword     VARCHAR(100),
    severity             VARCHAR(20),
    alert_status         ENUM('ACTIVE','ACKNOWLEDGED','RESOLVED') DEFAULT 'ACTIVE',
    acknowledged_by      INT NULL,
    acknowledged_at      TIMESTAMP NULL,
    escalated_to_manager BOOLEAN DEFAULT FALSE,
    created_at           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (kds_ticket_id)    REFERENCES kds_tickets(id)    ON DELETE CASCADE,
    FOREIGN KEY (fb_order_item_id) REFERENCES fb_order_items(id) ON DELETE SET NULL,
    FOREIGN KEY (acknowledged_by)  REFERENCES users(id)          ON DELETE SET NULL,
    INDEX idx_status (alert_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 7. VENUES, CONFERENCE & BANQUETING
-- ============================================================================

CREATE TABLE venues (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    name              VARCHAR(100) NOT NULL,
    code              VARCHAR(30),
    venue_type        ENUM('BALLROOM','MEETING_ROOM','BOARDROOM','OUTDOOR','RESTAURANT_PRIVATE') NOT NULL,
    area_sqm          DECIMAL(8,2),
    ceiling_height_m  DECIMAL(4,2),
    capacity_theater   INT,
    capacity_banquet   INT,
    capacity_classroom INT,
    capacity_cocktail  INT,
    has_natural_light BOOLEAN DEFAULT FALSE,
    has_av_built_in   BOOLEAN DEFAULT FALSE,
    floor_plan_svg    TEXT,
    hourly_rate       DECIMAL(10,2),
    daily_rate        DECIMAL(10,2),
    is_active         BOOLEAN DEFAULT TRUE,
    created_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE venue_layouts (
    id                     INT AUTO_INCREMENT PRIMARY KEY,
    venue_id               INT NOT NULL,
    layout_name            VARCHAR(100) NOT NULL,
    capacity               INT NOT NULL,
    setup_time_minutes     INT DEFAULT 60,
    breakdown_time_minutes INT DEFAULT 45,
    floor_plan_config      JSON NULL,
    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE,
    UNIQUE KEY uk_venue_layout (venue_id, layout_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Physical kit a layout consumes (chairs, staging, AV). Tracked apart from F&B
-- inventory because it is returned rather than consumed.
CREATE TABLE venue_inventory (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    name             VARCHAR(100) NOT NULL,
    item_type        ENUM('FURNITURE','AV_EQUIPMENT','DECORATION','LINEN') NOT NULL,
    total_quantity   INT NOT NULL DEFAULT 0,
    storage_location VARCHAR(100),
    is_active        BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE venue_layout_items (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    layout_id         INT NOT NULL,
    inventory_item_id INT NOT NULL,
    quantity_needed   INT NOT NULL DEFAULT 1,
    FOREIGN KEY (layout_id)         REFERENCES venue_layouts(id)  ON DELETE CASCADE,
    FOREIGN KEY (inventory_item_id) REFERENCES venue_inventory(id) ON DELETE CASCADE,
    UNIQUE KEY uk_layout_item (layout_id, inventory_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE events (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    event_code         VARCHAR(30) UNIQUE NOT NULL,
    event_name         VARCHAR(200) NOT NULL,
    client_id          INT NULL,        -- a guests row acting as the account
    event_type         ENUM('CONFERENCE','WEDDING','BANQUET','MEETING','EXHIBITION') NOT NULL,
    primary_venue_id   INT NULL,
    setup_start        DATETIME,
    event_start        DATETIME NOT NULL,
    event_end          DATETIME,
    breakdown_end      DATETIME,
    status             ENUM('ENQUIRY','TENTATIVE','CONFIRMED','SETUP','IN_PROGRESS','COMPLETED','CANCELLED')
                       NOT NULL DEFAULT 'ENQUIRY',
    expected_pax       INT,
    -- The number billed for, whatever the actual turnout.
    guaranteed_pax     INT,
    folio_id           INT NULL,
    total_value        DECIMAL(12,2) DEFAULT 0.00,
    deposit_percent    INT DEFAULT 30,
    deposit_amount     DECIMAL(12,2) DEFAULT 0.00,
    deposit_paid       DECIMAL(12,2) DEFAULT 0.00,
    deposit_due_date   DATE,
    cancellation_date  DATE NULL,
    cancellation_fee   DECIMAL(12,2) DEFAULT 0.00,
    created_by         INT NULL,
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id)        REFERENCES guests(id) ON DELETE SET NULL,
    FOREIGN KEY (primary_venue_id) REFERENCES venues(id) ON DELETE SET NULL,
    FOREIGN KEY (folio_id)         REFERENCES folios(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by)       REFERENCES users(id)  ON DELETE SET NULL,
    INDEX idx_dates (event_start, event_end),
    INDEX idx_status (status),
    INDEX idx_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_venues (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    event_id   INT NOT NULL,
    venue_id   INT NOT NULL,
    layout_id  INT NULL,
    usage_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time   TIME NOT NULL,
    FOREIGN KEY (event_id)  REFERENCES events(id)        ON DELETE CASCADE,
    FOREIGN KEY (venue_id)  REFERENCES venues(id),
    FOREIGN KEY (layout_id) REFERENCES venue_layouts(id) ON DELETE SET NULL,
    INDEX idx_venue_date (venue_id, usage_date, start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_staffing (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    event_id      INT NOT NULL,
    staff_role    ENUM('SERVER','BARTENDER','SECURITY','TECHNICIAN','MANAGER') NOT NULL,
    quantity      INT NOT NULL DEFAULT 1,
    cost_per_unit DECIMAL(10,2) DEFAULT 0.00,
    hours         DECIMAL(5,2) DEFAULT 1.00,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    INDEX idx_event (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Banquet Event Order. Revised in place by bumping `revision`; the latest
-- revision for an event is the operative one.
CREATE TABLE event_beos (
    id                    INT AUTO_INCREMENT PRIMARY KEY,
    event_id              INT NOT NULL,
    beo_number            VARCHAR(50) UNIQUE NOT NULL,
    beo_date              DATE,
    revision              INT NOT NULL DEFAULT 1,
    status                ENUM('DRAFT','APPROVED','FINAL') DEFAULT 'DRAFT',
    expected_attendees    INT,
    guaranteed_attendees  INT,
    room_setup            VARCHAR(100),
    av_requirements       TEXT,
    special_instructions  TEXT,
    billing_instructions  TEXT,
    created_by            INT NULL,
    approved_by           INT NULL,
    approved_at           TIMESTAMP NULL,
    created_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id)    REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by)  REFERENCES users(id)  ON DELETE SET NULL,
    FOREIGN KEY (approved_by) REFERENCES users(id)  ON DELETE SET NULL,
    INDEX idx_event (event_id, revision)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE beo_line_items (
    id                     INT AUTO_INCREMENT PRIMARY KEY,
    beo_id                 INT NOT NULL,
    line_type              ENUM('FOOD','BEVERAGE','ROOM_RENTAL','AV_EQUIPMENT','STAFFING',
                                'DECORATION','MISCELLANEOUS') NOT NULL,
    description            VARCHAR(255) NOT NULL,
    quantity               DECIMAL(10,2) NOT NULL DEFAULT 1,
    uom                    VARCHAR(20),        -- person, hour, unit, table
    unit_price             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_price            DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    service_charge_percent DECIMAL(5,2) DEFAULT 10.00,
    tax_percent            DECIMAL(5,2) DEFAULT 0.00,
    timing                 TIME NULL,          -- e.g. coffee break at 10:30
    location_note          VARCHAR(255),
    display_order          INT DEFAULT 0,
    FOREIGN KEY (beo_id) REFERENCES event_beos(id) ON DELETE CASCADE,
    INDEX idx_beo (beo_id, display_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE beo_menu_packages (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    beo_id       INT NOT NULL,
    package_name VARCHAR(150) NOT NULL,
    course_type  ENUM('BREAKFAST','COFFEE_BREAK','LUNCH','DINNER','COCKTAIL') NOT NULL,
    service_time TIME,
    pax          INT,
    price_per_pax DECIMAL(10,2) DEFAULT 0.00,
    menu_details TEXT,
    FOREIGN KEY (beo_id) REFERENCES event_beos(id) ON DELETE CASCADE,
    INDEX idx_beo (beo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_deposits (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    event_id       INT NOT NULL,
    deposit_number INT NOT NULL DEFAULT 1,
    description    VARCHAR(100),
    percent_due    INT,
    amount_due     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    due_date       DATE,
    paid_amount    DECIMAL(12,2) DEFAULT 0.00,
    paid_date      DATE NULL,
    status         ENUM('PENDING','PARTIAL','PAID','OVERDUE') DEFAULT 'PENDING',
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    UNIQUE KEY uk_event_deposit (event_id, deposit_number),
    INDEX idx_event (event_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 8. INVENTORY & PROCUREMENT
-- ============================================================================

CREATE TABLE inventory_categories (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    name      VARCHAR(100) NOT NULL,
    parent_id INT NULL,
    FOREIGN KEY (parent_id) REFERENCES inventory_categories(id) ON DELETE SET NULL,
    INDEX idx_parent (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_items (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    sku               VARCHAR(50) UNIQUE NOT NULL,
    name              VARCHAR(200) NOT NULL,
    category_id       INT NULL,
    uom_purchase      VARCHAR(20),   -- case, kg
    uom_consumption   VARCHAR(20),   -- bottle, gram
    -- 1 purchase unit = conversion_factor consumption units.
    conversion_factor DECIMAL(10,4) NOT NULL DEFAULT 1.0000,
    reorder_level     DECIMAL(10,2) DEFAULT 0.00,
    reorder_qty       DECIMAL(10,2) DEFAULT 0.00,
    avg_cost          DECIMAL(10,4) DEFAULT 0.0000,
    -- Set for minibar/retail lines so housekeeping can post a sale price.
    sale_price        DECIMAL(10,2) NULL,
    is_active         BOOLEAN DEFAULT TRUE,
    created_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES inventory_categories(id) ON DELETE SET NULL,
    INDEX idx_category (category_id),
    -- The reorder comparison lives here, where both columns exist. The original
    -- schema put this index on stock_levels, which has no reorder_level.
    INDEX idx_reorder (is_active, reorder_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_locations (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    location_type ENUM('STORE','OUTLET','DEPARTMENT') NOT NULL,
    outlet_id     INT NULL,
    is_active     BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (outlet_id) REFERENCES fb_outlets(id) ON DELETE SET NULL,
    UNIQUE KEY uk_location_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_levels (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    item_id      INT NOT NULL,
    location_id  INT NOT NULL,
    qty_on_hand  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    -- Committed to an open order or event but not yet issued.
    qty_reserved DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    last_counted DATE NULL,
    updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (item_id)     REFERENCES inventory_items(id)     ON DELETE CASCADE,
    FOREIGN KEY (location_id) REFERENCES inventory_locations(id) ON DELETE CASCADE,
    UNIQUE KEY uk_stock (item_id, location_id),
    INDEX idx_on_hand (qty_on_hand)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only movement log. stock_levels is the running total derived from it.
CREATE TABLE stock_movements (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    item_id          INT NOT NULL,
    from_location_id INT NULL,
    to_location_id   INT NULL,
    movement_type    ENUM('RECEIPT','ISSUE','TRANSFER','ADJUSTMENT','WASTE','RETURN') NOT NULL,
    qty              DECIMAL(10,2) NOT NULL,
    unit_cost        DECIMAL(10,4),
    reference_type   VARCHAR(50),   -- PO, FB_ORDER, MINIBAR, EVENT
    reference_id     INT,
    notes            TEXT,
    created_by       INT NULL,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (item_id)          REFERENCES inventory_items(id),
    FOREIGN KEY (from_location_id) REFERENCES inventory_locations(id) ON DELETE SET NULL,
    FOREIGN KEY (to_location_id)   REFERENCES inventory_locations(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by)       REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_item (item_id, created_at),
    INDEX idx_reference (reference_type, reference_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Added: purchase_orders.vendor_id referenced a table that did not exist.
CREATE TABLE vendors (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    name           VARCHAR(200) NOT NULL,
    contact_person VARCHAR(150),
    phone          VARCHAR(50),
    email          VARCHAR(255),
    address        TEXT,
    payment_terms  VARCHAR(100),
    kra_pin        VARCHAR(30),
    is_active      BOOLEAN DEFAULT TRUE,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_orders (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    po_number         VARCHAR(50) UNIQUE NOT NULL,
    vendor_id         INT NOT NULL,
    location_id       INT NULL,        -- receiving store
    status            ENUM('DRAFT','SENT','PARTIAL','RECEIVED','CLOSED','CANCELLED') DEFAULT 'DRAFT',
    subtotal          DECIMAL(12,2) DEFAULT 0.00,
    tax_total         DECIMAL(12,2) DEFAULT 0.00,
    total             DECIMAL(12,2) DEFAULT 0.00,
    expected_delivery DATE,
    notes             TEXT,
    created_by        INT NULL,
    approved_by       INT NULL,
    created_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (vendor_id)   REFERENCES vendors(id),
    FOREIGN KEY (location_id) REFERENCES inventory_locations(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by)  REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_delivery (expected_delivery)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_order_items (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    po_id        INT NOT NULL,
    item_id      INT NOT NULL,
    qty_ordered  DECIMAL(10,2) NOT NULL,
    qty_received DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    unit_price   DECIMAL(10,4) NOT NULL,
    line_total   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    FOREIGN KEY (po_id)   REFERENCES purchase_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (item_id) REFERENCES inventory_items(id),
    INDEX idx_po (po_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 9. HOUSEKEEPING, MAINTENANCE & LAUNDRY
-- ============================================================================

CREATE TABLE housekeeping_tasks (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    room_id           INT NOT NULL,
    task_type         ENUM('CLEANING','INSPECTION','MAINTENANCE','TURNDOWN') NOT NULL,
    priority          ENUM('LOW','NORMAL','HIGH','URGENT') DEFAULT 'NORMAL',
    assigned_to       INT NULL,
    status            ENUM('PENDING','IN_PROGRESS','COMPLETED','VERIFIED') NOT NULL DEFAULT 'PENDING',
    estimated_minutes INT DEFAULT 30,
    actual_minutes    INT NULL,
    inspection_score  TINYINT NULL,     -- 1..5, set by the supervisor
    photos            JSON NULL,
    task_date         DATE NOT NULL,
    started_at        TIMESTAMP NULL,
    completed_at      TIMESTAMP NULL,
    verified_by       INT NULL,
    verified_at       TIMESTAMP NULL,
    notes             TEXT,
    created_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id)     REFERENCES rooms(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_room (room_id),
    INDEX idx_assigned (assigned_to, status),
    INDEX idx_status_date (status, task_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE minibar_consumptions (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    room_id              INT NOT NULL,
    item_id              INT NOT NULL,
    quantity             INT NOT NULL DEFAULT 1,
    price                DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    posted_to_folio      BOOLEAN DEFAULT FALSE,
    folio_transaction_id INT NULL,
    housekeeping_task_id INT NULL,
    recorded_by          INT NULL,
    created_at           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id)              REFERENCES rooms(id),
    FOREIGN KEY (item_id)              REFERENCES inventory_items(id),
    FOREIGN KEY (folio_transaction_id) REFERENCES folio_transactions(id) ON DELETE SET NULL,
    FOREIGN KEY (housekeeping_task_id) REFERENCES housekeeping_tasks(id) ON DELETE SET NULL,
    FOREIGN KEY (recorded_by)          REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_unposted (posted_to_folio, room_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE maintenance_requests (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    room_id          INT NULL,
    venue_id         INT NULL,
    issue_category   ENUM('PLUMBING','ELECTRICAL','HVAC','FURNITURE','APPLIANCE','OTHER') NOT NULL,
    description      TEXT NOT NULL,
    priority         ENUM('LOW','NORMAL','HIGH','URGENT') DEFAULT 'NORMAL',
    reported_by      INT NULL,
    assigned_to      INT NULL,
    status           ENUM('OPEN','IN_PROGRESS','RESOLVED','VERIFIED','CANCELLED') DEFAULT 'OPEN',
    -- Set when the fault takes the room out of inventory.
    takes_room_ooo   BOOLEAN DEFAULT FALSE,
    resolution_notes TEXT,
    resolved_at      TIMESTAMP NULL,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id)     REFERENCES rooms(id)  ON DELETE CASCADE,
    FOREIGN KEY (venue_id)    REFERENCES venues(id) ON DELETE CASCADE,
    FOREIGN KEY (reported_by) REFERENCES users(id)  ON DELETE SET NULL,
    FOREIGN KEY (assigned_to) REFERENCES users(id)  ON DELETE SET NULL,
    INDEX idx_status (status, priority),
    INDEX idx_room (room_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE laundry_items (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    item_name        VARCHAR(100) NOT NULL,
    item_type        ENUM('GUEST_GARMENT','LINEN','UNIFORM','TOWEL') NOT NULL,
    service_type     ENUM('WASH_PRESS','DRY_CLEAN','IRON_ONLY') NOT NULL,
    price_guest      DECIMAL(10,2) DEFAULT 0.00,
    cost_operation   DECIMAL(10,2) DEFAULT 0.00,
    turnaround_hours INT DEFAULT 24,
    is_active        BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE laundry_orders (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    order_number         VARCHAR(30) UNIQUE NOT NULL,
    order_type           ENUM('GUEST','HOUSEKEEPING','RESTAURANT','STAFF') NOT NULL,
    room_id              INT NULL,
    guest_id             INT NULL,
    status               ENUM('PICKUP','WASHING','PRESSING','READY','DELIVERED','CANCELLED')
                         NOT NULL DEFAULT 'PICKUP',
    is_express           BOOLEAN DEFAULT FALSE,
    pickup_time          TIMESTAMP NULL,
    promised_time        TIMESTAMP NULL,
    delivery_time        TIMESTAMP NULL,
    total_amount         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    posted_to_folio      BOOLEAN DEFAULT FALSE,
    folio_transaction_id INT NULL,
    created_at           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id)              REFERENCES rooms(id)  ON DELETE SET NULL,
    FOREIGN KEY (guest_id)             REFERENCES guests(id) ON DELETE SET NULL,
    FOREIGN KEY (folio_transaction_id) REFERENCES folio_transactions(id) ON DELETE SET NULL,
    INDEX idx_room (room_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE laundry_order_items (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    laundry_order_id INT NOT NULL,
    laundry_item_id  INT NOT NULL,
    quantity         INT NOT NULL DEFAULT 1,
    unit_price       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    color            VARCHAR(50),
    fabric_notes     TEXT,
    damage_photo_url VARCHAR(500),
    FOREIGN KEY (laundry_order_id) REFERENCES laundry_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (laundry_item_id)  REFERENCES laundry_items(id),
    INDEX idx_order (laundry_order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 10. INTEGRATIONS — OTA & ITIMS
-- ============================================================================

CREATE TABLE ota_mappings (
    id                    INT AUTO_INCREMENT PRIMARY KEY,
    ota_name              ENUM('BOOKINGCOM','EXPEDIA','AGODA','TRIPCOM') NOT NULL,
    ota_room_id           VARCHAR(100) NOT NULL,
    internal_room_type_id INT NOT NULL,
    internal_rate_plan_id INT NULL,
    is_active             BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (internal_room_type_id) REFERENCES room_types(id) ON DELETE CASCADE,
    FOREIGN KEY (internal_rate_plan_id) REFERENCES rate_plans(id) ON DELETE SET NULL,
    UNIQUE KEY uk_map (ota_name, ota_room_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ota_reservations (
    id                      INT AUTO_INCREMENT PRIMARY KEY,
    ota_name                VARCHAR(50) NOT NULL,
    ota_reference           VARCHAR(100) UNIQUE NOT NULL,
    internal_reservation_id INT NULL,
    -- Raw payload retained verbatim: an import that maps wrong can be replayed
    -- without asking the channel to resend.
    raw_payload             LONGTEXT,
    status                  ENUM('PENDING','IMPORTED','FAILED','CANCELLED') DEFAULT 'PENDING',
    error_message           TEXT,
    imported_at             TIMESTAMP NULL,
    created_at              TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (internal_reservation_id) REFERENCES reservations(id) ON DELETE SET NULL,
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE itims_config (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    api_endpoint  VARCHAR(500) NOT NULL,
    auth_type     ENUM('API_KEY','OAUTH2','BASIC') NOT NULL,
    api_key       VARCHAR(500),
    client_id     VARCHAR(200),
    client_secret VARCHAR(500),
    property_code VARCHAR(50),
    last_sync     TIMESTAMP NULL,
    is_active     BOOLEAN DEFAULT TRUE,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Check-in is never blocked on ITIMS. Failures stay here and are retried with
-- backoff, which is what makes the integration safe to depend on.
CREATE TABLE itims_guest_logs (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id  INT NOT NULL,
    guest_id        INT NOT NULL,
    payload_type    ENUM('ARRIVAL','DEPARTURE','AMENDMENT') NOT NULL DEFAULT 'ARRIVAL',
    payload         JSON NOT NULL,
    response_status VARCHAR(20),
    response_body   TEXT,
    sync_status     ENUM('PENDING','SENT','ACKNOWLEDGED','FAILED') NOT NULL DEFAULT 'PENDING',
    retry_count     INT DEFAULT 0,
    next_retry_at   TIMESTAMP NULL,
    sent_at         TIMESTAMP NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
    FOREIGN KEY (guest_id)       REFERENCES guests(id)       ON DELETE CASCADE,
    INDEX idx_pending (sync_status, next_retry_at),
    INDEX idx_reservation (reservation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 11. SYSTEM, NIGHT AUDIT & JOB QUEUE
-- ============================================================================

CREATE TABLE system_config (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    config_key   VARCHAR(100) UNIQUE NOT NULL,
    config_value TEXT,
    description  VARCHAR(255),
    updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE night_audit_logs (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    run_date          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    run_by            INT NOT NULL,
    business_date     DATE NOT NULL,
    new_business_date DATE NOT NULL,
    results_json      JSON NULL,
    error_message     TEXT,
    status            ENUM('RUNNING','COMPLETED','FAILED') DEFAULT 'RUNNING',
    FOREIGN KEY (run_by) REFERENCES users(id),
    INDEX idx_business_date (business_date),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE job_queue (
    id            BIGINT AUTO_INCREMENT PRIMARY KEY,
    queue         VARCHAR(100) NOT NULL DEFAULT 'default',
    job_class     VARCHAR(255) NOT NULL,
    job_payload   JSON NOT NULL,
    priority      INT DEFAULT 5,        -- 1 highest .. 10 lowest
    attempts      INT DEFAULT 0,
    max_attempts  INT DEFAULT 3,
    available_at  TIMESTAMP NOT NULL,
    reserved_at   TIMESTAMP NULL,
    reserved_by   VARCHAR(100) NULL,    -- worker id holding the lease
    completed_at  TIMESTAMP NULL,
    failed_at     TIMESTAMP NULL,
    error_message TEXT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_queue_available (queue, available_at, reserved_at),
    INDEX idx_priority (priority, id),
    INDEX idx_reserved (reserved_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE job_queue_failed (
    id            BIGINT AUTO_INCREMENT PRIMARY KEY,
    queue         VARCHAR(100),
    job_class     VARCHAR(255),
    job_payload   JSON,
    attempts      INT,
    error_message TEXT,
    failed_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_queue (queue)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 12. VIEWS
-- ============================================================================

-- Expo board: every live ticket with cross-station progress, so the pass can
-- see when an entire order (not just one station) is ready to go out.
CREATE VIEW kds_expo_view AS
SELECT
    kt.id,
    kt.fb_order_id,
    kt.ticket_number,
    kt.source_type,
    kt.table_number,
    kt.room_number,
    kt.guest_name,
    kt.server_name,
    kt.priority,
    kt.status AS ticket_status,
    kt.created_at,
    kt.started_at,
    kt.ready_at,
    s.id   AS station_id,
    s.name AS station_name,
    s.code AS station_code,
    s.target_minutes,
    s.warning_minutes,
    s.critical_minutes,
    (SELECT COUNT(*) FROM kds_ticket_items i
       WHERE i.kds_ticket_id = kt.id AND i.status <> 'VOIDED')  AS total_items,
    (SELECT COUNT(*) FROM kds_ticket_items i
       WHERE i.kds_ticket_id = kt.id AND i.status = 'READY')    AS ready_items,
    TIMESTAMPDIFF(MINUTE, kt.created_at, NOW())                 AS elapsed_minutes,
    TIMESTAMPDIFF(MINUTE, kt.started_at, NOW())                 AS cooking_minutes
FROM kds_tickets kt
JOIN kds_stations s ON s.id = kt.station_id
WHERE kt.status IN ('NEW','PREPARING','READY');

-- Sellable rooms per type per night, after subtracting what is already sold.
CREATE VIEW room_availability_view AS
SELECT
    ac.room_type_id,
    rt.code       AS room_type_code,
    rt.name       AS room_type_name,
    ac.control_date,
    ac.total_rooms,
    ac.sold_rooms,
    GREATEST(ac.total_rooms - ac.sold_rooms, 0) AS available_rooms,
    ac.stop_sell,
    COALESCE(ac.rate_override, rt.base_rate)    AS effective_rate,
    ac.min_stay_override,
    ac.max_stay_override
FROM availability_controls ac
JOIN room_types rt ON rt.id = ac.room_type_id
WHERE rt.is_active = TRUE;

-- Folio balance recomputed from the ledger. Used by the night audit to prove
-- the cached folios.balance has not drifted from its transactions.
CREATE VIEW folio_balance_view AS
SELECT
    f.id AS folio_id,
    f.folio_number,
    f.reservation_id,
    f.status,
    f.balance                                         AS cached_balance,
    COALESCE(SUM(ft.debit), 0)                        AS total_debit,
    COALESCE(SUM(ft.credit), 0)                        AS total_credit,
    COALESCE(SUM(ft.debit) - SUM(ft.credit), 0)        AS computed_balance,
    f.balance - COALESCE(SUM(ft.debit) - SUM(ft.credit), 0) AS drift
FROM folios f
LEFT JOIN folio_transactions ft ON ft.folio_id = f.id
GROUP BY f.id, f.folio_number, f.reservation_id, f.status, f.balance;


-- ============================================================================
-- 13. TRIGGERS
-- ============================================================================

DELIMITER //

CREATE TRIGGER trg_room_status_audit
AFTER UPDATE ON rooms
FOR EACH ROW
BEGIN
    IF OLD.status <> NEW.status OR OLD.housekeeping_status <> NEW.housekeeping_status THEN
        INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values)
        VALUES (
            NULL,
            'UPDATE room.status',
            'room',
            NEW.id,
            JSON_OBJECT('status', OLD.status, 'housekeeping_status', OLD.housekeeping_status),
            JSON_OBJECT('status', NEW.status, 'housekeeping_status', NEW.housekeeping_status)
        );
    END IF;
END //

-- Keeps folios.balance in step with the ledger. Because folio_transactions is
-- append-only, an INSERT trigger is sufficient; there is no UPDATE or DELETE
-- path that could put the cached total out of date.
CREATE TRIGGER trg_folio_balance_insert
AFTER INSERT ON folio_transactions
FOR EACH ROW
BEGIN
    UPDATE folios
    SET balance = balance + NEW.debit - NEW.credit
    WHERE id = NEW.folio_id;
END //

DELIMITER ;


-- ============================================================================
-- 14. NIGHT AUDIT PROCEDURES
--
-- The tax rate and the posting user are resolved from system_config and the
-- users table rather than hardcoded, so a property on 16% VAT does not need
-- the procedures rewritten.
-- ============================================================================

DELIMITER //

-- Pre-flight. Reports rather than fixes: the auditor decides what to do.
CREATE PROCEDURE sp_night_audit_check_open_txns(
    IN  p_business_date DATE,
    OUT p_has_errors    BOOLEAN,
    OUT p_error_message TEXT
)
BEGIN
    DECLARE v_count INT DEFAULT 0;

    SET p_has_errors    = FALSE;
    SET p_error_message = '';

    -- Rooms flagged occupied with no matching in-house reservation.
    SELECT COUNT(*) INTO v_count
    FROM rooms r
    WHERE r.status = 'OCCUPIED'
      AND NOT EXISTS (
          SELECT 1
          FROM reservation_rooms rr
          JOIN reservations res ON res.id = rr.reservation_id
          WHERE rr.room_id = r.id
            AND res.status = 'CHECKED_IN'
            AND p_business_date >= res.check_in
            AND p_business_date <  res.check_out
      );

    IF v_count > 0 THEN
        SET p_has_errors    = TRUE;
        SET p_error_message = CONCAT(p_error_message, 'Ghost occupied rooms: ', v_count, '. ');
    END IF;

    -- In-house reservations whose room is not marked occupied.
    SELECT COUNT(*) INTO v_count
    FROM reservations res
    JOIN reservation_rooms rr ON rr.reservation_id = res.id
    JOIN rooms r             ON r.id = rr.room_id
    WHERE res.status = 'CHECKED_IN'
      AND r.status <> 'OCCUPIED'
      AND p_business_date >= res.check_in
      AND p_business_date <  res.check_out;

    IF v_count > 0 THEN
        SET p_has_errors    = TRUE;
        SET p_error_message = CONCAT(p_error_message, 'Checked-in guests without occupied rooms: ', v_count, '. ');
    END IF;

    -- Folios whose cached balance has drifted from the ledger.
    SELECT COUNT(*) INTO v_count
    FROM folio_balance_view
    WHERE ABS(drift) > 0.01;

    IF v_count > 0 THEN
        SET p_has_errors    = TRUE;
        SET p_error_message = CONCAT(p_error_message, 'Folios with balance drift: ', v_count, '. ');
    END IF;

    -- Departures still in-house on the date being closed.
    SELECT COUNT(*) INTO v_count
    FROM reservations res
    WHERE res.status = 'CHECKED_IN'
      AND res.check_out <= p_business_date;

    IF v_count > 0 THEN
        SET p_has_errors    = TRUE;
        SET p_error_message = CONCAT(p_error_message, 'Overdue departures not checked out: ', v_count, '. ');
    END IF;

    IF p_has_errors = FALSE THEN
        SET p_error_message = 'All pre-flight checks passed.';
    END IF;
END //

-- Posts one night of room revenue plus tax for every in-house reservation.
-- Idempotent: the NOT EXISTS guard means a re-run on the same business date
-- posts nothing twice.
CREATE PROCEDURE sp_night_audit_post_room_charges(
    IN  p_business_date DATE,
    IN  p_posted_by     INT,
    OUT p_posted_count  INT,
    OUT p_total_revenue DECIMAL(12,2)
)
BEGIN
    DECLARE v_done        INT DEFAULT FALSE;
    DECLARE v_folio_id    INT;
    DECLARE v_rate        DECIMAL(10,2);
    DECLARE v_room_number VARCHAR(20);
    DECLARE v_tax_rate    DECIMAL(5,2) DEFAULT 0.00;
    DECLARE v_tax_amount  DECIMAL(12,2);

    DECLARE cur CURSOR FOR
        SELECT f.id, rr.room_rate, r.room_number
        FROM reservations res
        JOIN reservation_rooms rr ON rr.reservation_id = res.id
        JOIN rooms r             ON r.id = rr.room_id
        JOIN folios f            ON f.reservation_id = res.id AND f.status = 'OPEN'
        WHERE res.status = 'CHECKED_IN'
          AND p_business_date >= res.check_in
          AND p_business_date <  res.check_out
          AND NOT EXISTS (
              SELECT 1 FROM folio_transactions ft
              WHERE ft.folio_id = f.id
                AND ft.department_code = 'ROOM'
                AND ft.reference = CONCAT('NA-ROOM-', p_business_date, '-', r.room_number)
          );

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = TRUE;

    SET p_posted_count  = 0;
    SET p_total_revenue = 0;

    SELECT COALESCE(CAST(config_value AS DECIMAL(5,2)), 0)
      INTO v_tax_rate
      FROM system_config WHERE config_key = 'tax_rate';

    OPEN cur;
    post_loop: LOOP
        FETCH cur INTO v_folio_id, v_rate, v_room_number;
        IF v_done THEN
            LEAVE post_loop;
        END IF;

        INSERT INTO folio_transactions
            (folio_id, tx_date, department_code, description, debit, credit, reference, posted_by)
        VALUES
            (v_folio_id, NOW(), 'ROOM',
             CONCAT('Room charge ', p_business_date, ' - Room ', v_room_number),
             v_rate, 0,
             CONCAT('NA-ROOM-', p_business_date, '-', v_room_number),
             p_posted_by);

        SET v_tax_amount = ROUND(v_rate * v_tax_rate / 100, 2);

        IF v_tax_amount > 0 THEN
            INSERT INTO folio_transactions
                (folio_id, tx_date, department_code, description, debit, credit, reference, posted_by)
            VALUES
                (v_folio_id, NOW(), 'TAX',
                 CONCAT('VAT ', v_tax_rate, '% - Room ', v_room_number),
                 v_tax_amount, 0,
                 CONCAT('NA-TAX-', p_business_date, '-', v_room_number),
                 p_posted_by);
        END IF;

        SET p_posted_count  = p_posted_count + 1;
        SET p_total_revenue = p_total_revenue + v_rate;
    END LOOP;
    CLOSE cur;
END //

-- Marks arrivals that never showed and posts the one-night penalty.
CREATE PROCEDURE sp_night_audit_process_no_shows(
    IN  p_business_date DATE,
    IN  p_posted_by     INT,
    OUT p_no_show_count INT
)
BEGIN
    SET p_no_show_count = 0;

    -- Penalty is posted before the status flips, so the WHERE clause still
    -- identifies exactly the rows about to become no-shows.
    INSERT INTO folio_transactions
        (folio_id, tx_date, department_code, description, debit, credit, reference, posted_by)
    SELECT
        f.id, NOW(), 'ROOM',
        CONCAT('No-show fee - ', res.reservation_code),
        rr.room_rate, 0,
        CONCAT('NA-NOSHOW-', res.id),
        p_posted_by
    FROM reservations res
    JOIN reservation_rooms rr ON rr.reservation_id = res.id
    JOIN folios f             ON f.reservation_id = res.id AND f.status = 'OPEN'
    WHERE res.status = 'CONFIRMED'
      AND res.check_in <= p_business_date
      AND NOT EXISTS (
          SELECT 1 FROM folio_transactions ft
          WHERE ft.folio_id = f.id
            AND ft.reference = CONCAT('NA-NOSHOW-', res.id)
      );

    UPDATE reservations
    SET status = 'NO_SHOW'
    WHERE status = 'CONFIRMED'
      AND check_in <= p_business_date;

    SET p_no_show_count = ROW_COUNT();
END //

-- Opens inventory for the next business date. Re-runnable: existing rows have
-- their sellable count refreshed rather than duplicated.
CREATE PROCEDURE sp_night_audit_roll_availability(
    IN  p_new_business_date DATE,
    OUT p_rows_affected     INT
)
BEGIN
    INSERT INTO availability_controls (room_type_id, control_date, total_rooms, sold_rooms)
    SELECT
        rt.id,
        p_new_business_date,
        (SELECT COUNT(*) FROM rooms r
          WHERE r.room_type_id = rt.id
            AND r.is_active = TRUE
            AND r.status NOT IN ('OOO','MAINTENANCE')),
        (SELECT COUNT(*)
           FROM reservation_rooms rr
           JOIN reservations res ON res.id = rr.reservation_id
          WHERE rr.room_type_id = rt.id
            AND res.status IN ('CONFIRMED','CHECKED_IN')
            AND p_new_business_date >= res.check_in
            AND p_new_business_date <  res.check_out)
    FROM room_types rt
    WHERE rt.is_active = TRUE
    ON DUPLICATE KEY UPDATE
        total_rooms = VALUES(total_rooms),
        sold_rooms  = VALUES(sold_rooms);

    SET p_rows_affected = ROW_COUNT();
END //

DELIMITER ;
