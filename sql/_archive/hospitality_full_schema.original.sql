-- ============================================================
-- HOSPITALITY MANAGEMENT SYSTEM — COMPLETE DATABASE SCHEMA
-- ExtJS + PHP + MySQL 8.0+
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
-- 1. ADMIN & SECURITY
-- ============================================================

DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS refresh_tokens;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS roles;

CREATE TABLE roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    permissions JSON NOT NULL DEFAULT '[]',
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(200),
    email VARCHAR(255),
    phone VARCHAR(50),
    role_id INT NOT NULL,
    department ENUM('FRONT_OFFICE','HOUSEKEEPING','F&B','ACCOUNTING','MANAGEMENT','IT') DEFAULT 'FRONT_OFFICE',
    outlet_id INT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES roles(id),
    INDEX idx_username (username),
    INDEX idx_department (department),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE refresh_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_jti VARCHAR(64) NOT NULL,
    token_hash VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    revoked BOOLEAN DEFAULT FALSE,
    ip_address VARCHAR(45),
    user_agent VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_jti (token_jti),
    INDEX idx_user_revoked (user_id, revoked),
    INDEX idx_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(50),
    entity_id INT,
    old_values JSON,
    new_values JSON,
    ip_address VARCHAR(45),
    user_agent VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_entity (entity_type, entity_id),
    INDEX idx_user (user_id, created_at),
    INDEX idx_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 2. PROPERTY & ROOM MANAGEMENT
-- ============================================================

DROP TABLE IF EXISTS availability_controls;
DROP TABLE IF EXISTS rate_plans;
DROP TABLE IF EXISTS room_block_items;
DROP TABLE IF EXISTS room_blocks;
DROP TABLE IF EXISTS rooms;
DROP TABLE IF EXISTS floors;
DROP TABLE IF EXISTS buildings;
DROP TABLE IF EXISTS room_types;

CREATE TABLE buildings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    code VARCHAR(20),
    address TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE floors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    building_id INT NOT NULL,
    floor_number INT NOT NULL,
    floor_plan_svg TEXT,
    FOREIGN KEY (building_id) REFERENCES buildings(id),
    INDEX idx_building_floor (building_id, floor_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE room_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) UNIQUE NOT NULL,
    name VARCHAR(100) NOT NULL,
    base_capacity INT NOT NULL DEFAULT 1,
    max_capacity INT NOT NULL DEFAULT 2,
    size_sqm DECIMAL(5,2),
    description TEXT,
    amenities JSON DEFAULT '[]',
    base_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_number VARCHAR(20) UNIQUE NOT NULL,
    room_type_id INT NOT NULL,
    floor_id INT,
    wing VARCHAR(50),
    status ENUM('VACANT_CLEAN','VACANT_DIRTY','INSPECTED','OCCUPIED','OOO','MAINTENANCE') DEFAULT 'VACANT_CLEAN',
    housekeeping_status ENUM('CLEAN','DIRTY','INSPECTED','CLEANING') DEFAULT 'DIRTY',
    is_smoking BOOLEAN DEFAULT FALSE,
    is_virtual BOOLEAN DEFAULT FALSE,
    day_use_max_hours INT NULL,
    adjoining_room_id INT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (room_type_id) REFERENCES room_types(id),
    FOREIGN KEY (floor_id) REFERENCES floors(id),
    FOREIGN KEY (adjoining_room_id) REFERENCES rooms(id),
    INDEX idx_status (status),
    INDEX idx_hk_status (housekeeping_status),
    INDEX idx_floor (floor_id),
    INDEX idx_type (room_type_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rate_plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_type_id INT NOT NULL,
    code VARCHAR(50) UNIQUE NOT NULL,
    name VARCHAR(100),
    base_rate DECIMAL(10,2) NOT NULL,
    derivation_type ENUM('FIXED','PERCENT','LINKED') DEFAULT 'FIXED',
    parent_rate_plan_id INT NULL,
    derivation_value DECIMAL(10,2) NULL,
    min_stay INT DEFAULT 1,
    max_stay INT DEFAULT 365,
    closed_to_arrival BOOLEAN DEFAULT FALSE,
    closed_to_departure BOOLEAN DEFAULT FALSE,
    cut_off_days INT DEFAULT 0,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_type_id) REFERENCES room_types(id),
    FOREIGN KEY (parent_rate_plan_id) REFERENCES rate_plans(id),
    INDEX idx_room_type (room_type_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE availability_controls (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_type_id INT NOT NULL,
    control_date DATE NOT NULL,
    total_rooms INT NOT NULL DEFAULT 0,
    sold_rooms INT NOT NULL DEFAULT 0,
    stop_sell BOOLEAN DEFAULT FALSE,
    min_stay_override INT NULL,
    max_stay_override INT NULL,
    rate_override DECIMAL(10,2) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (room_type_id) REFERENCES room_types(id),
    UNIQUE KEY uk_avail (room_type_id, control_date),
    INDEX idx_date (control_date),
    INDEX idx_stop_sell (stop_sell)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE room_blocks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    block_name VARCHAR(100),
    reservation_id INT,
    status ENUM('HOLD','DEFINITE','CANCELLED') DEFAULT 'HOLD',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE room_block_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    block_id INT NOT NULL,
    room_id INT NOT NULL,
    rate DECIMAL(10,2),
    FOREIGN KEY (block_id) REFERENCES room_blocks(id) ON DELETE CASCADE,
    FOREIGN KEY (room_id) REFERENCES rooms(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3. GUEST & RESERVATION
-- ============================================================

DROP TABLE IF EXISTS reservation_rooms;
DROP TABLE IF EXISTS reservations;
DROP TABLE IF EXISTS guests;

CREATE TABLE guests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    email VARCHAR(255),
    phone VARCHAR(50),
    nationality VARCHAR(100),
    id_type ENUM('PASSPORT','NATIONAL_ID','DRIVERS_LICENSE'),
    id_number VARCHAR(100),
    date_of_birth DATE,
    vip_level ENUM('NONE','SILVER','GOLD','PLATINUM') DEFAULT 'NONE',
    preferences JSON DEFAULT '{}',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_id (id_type, id_number),
    INDEX idx_email (email),
    INDEX idx_name (last_name, first_name),
    INDEX idx_vip (vip_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_code VARCHAR(20) UNIQUE NOT NULL,
    guest_id INT NOT NULL,
    booking_source ENUM('DIRECT','OTA','WALKIN','PHONE','AGENT') NOT NULL DEFAULT 'DIRECT',
    ota_reference VARCHAR(100),
    status ENUM('CONFIRMED','CHECKED_IN','CHECKED_OUT','CANCELLED','NO_SHOW') DEFAULT 'CONFIRMED',
    check_in DATE NOT NULL,
    check_out DATE NOT NULL,
    num_adults INT DEFAULT 1,
    num_children INT DEFAULT 0,
    total_amount DECIMAL(12,2) DEFAULT 0.00,
    deposit_amount DECIMAL(12,2) DEFAULT 0.00,
    cancellation_policy TEXT,
    special_requests TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (guest_id) REFERENCES guests(id),
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_dates (check_in, check_out),
    INDEX idx_status (status),
    INDEX idx_source (booking_source),
    INDEX idx_ota_ref (ota_reference),
    INDEX idx_code (reservation_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reservation_rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL,
    room_id INT NOT NULL,
    rate_plan_id INT,
    room_rate DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
    FOREIGN KEY (room_id) REFERENCES rooms(id),
    FOREIGN KEY (rate_plan_id) REFERENCES rate_plans(id),
    INDEX idx_reservation (reservation_id),
    INDEX idx_room (room_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 4. FOLIO & BILLING
-- ============================================================

DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS folio_transactions;
DROP TABLE IF EXISTS folios;

CREATE TABLE folios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL,
    guest_id INT NOT NULL,
    folio_type ENUM('MASTER','GUEST','GROUP') DEFAULT 'GUEST',
    status ENUM('OPEN','CLOSED','TRANSFERRED') DEFAULT 'OPEN',
    balance DECIMAL(12,2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id),
    FOREIGN KEY (guest_id) REFERENCES guests(id),
    INDEX idx_reservation (reservation_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE folio_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    folio_id INT NOT NULL,
    tx_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    department_code VARCHAR(20) NOT NULL,
    description VARCHAR(255) NOT NULL,
    debit DECIMAL(12,2) DEFAULT 0.00,
    credit DECIMAL(12,2) DEFAULT 0.00,
    payment_method ENUM('CASH','CARD','BANK_TRANSFER','COMPLEMENTARY','MOBILE_MONEY') NULL,
    reference VARCHAR(100),
    posted_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (folio_id) REFERENCES folios(id),
    FOREIGN KEY (posted_by) REFERENCES users(id),
    INDEX idx_folio_date (folio_id, tx_date),
    INDEX idx_dept (department_code),
    INDEX idx_date (tx_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    folio_id INT NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    method ENUM('CASH','CREDIT_CARD','DEBIT_CARD','MOBILE_MONEY','BANK_TRANSFER') NOT NULL,
    card_last_four VARCHAR(4),
    auth_code VARCHAR(100),
    status ENUM('PENDING','CAPTURED','REFUNDED','FAILED') DEFAULT 'PENDING',
    transaction_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (folio_id) REFERENCES folios(id),
    INDEX idx_folio (folio_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 5. F&B MODULE
-- ============================================================

DROP TABLE IF EXISTS fb_order_items;
DROP TABLE IF EXISTS fb_orders;
DROP TABLE IF EXISTS menu_items;
DROP TABLE IF EXISTS fb_outlets;

CREATE TABLE fb_outlets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    outlet_type ENUM('RESTAURANT','BAR','ROOM_SERVICE','CAFE') NOT NULL,
    opening_time TIME,
    closing_time TIME,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE menu_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    outlet_id INT,
    category_id INT,
    name VARCHAR(200) NOT NULL,
    description TEXT,
    price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    cost_price DECIMAL(10,2),
    tax_rate DECIMAL(5,2) DEFAULT 0.00,
    recipe_id INT,
    station_id INT,
    image_url VARCHAR(500),
    is_available BOOLEAN DEFAULT TRUE,
    course ENUM('STARTER','MAIN','DESSERT','BEVERAGE') DEFAULT 'MAIN',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (outlet_id) REFERENCES fb_outlets(id),
    INDEX idx_outlet (outlet_id, is_available),
    INDEX idx_course (course)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fb_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    outlet_id INT NOT NULL,
    order_type ENUM('DINE_IN','TAKEAWAY','ROOM_SERVICE','EVENT') NOT NULL,
    room_id INT NULL,
    reservation_id INT NULL,
    table_number VARCHAR(20),
    guest_name VARCHAR(200),
    status ENUM('OPEN','PREPARING','READY','SERVED','PAID','CANCELLED') DEFAULT 'OPEN',
    subtotal DECIMAL(10,2) DEFAULT 0.00,
    tax_total DECIMAL(10,2) DEFAULT 0.00,
    total DECIMAL(10,2) DEFAULT 0.00,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (outlet_id) REFERENCES fb_outlets(id),
    FOREIGN KEY (room_id) REFERENCES rooms(id),
    FOREIGN KEY (reservation_id) REFERENCES reservations(id),
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_outlet_status (outlet_id, status),
    INDEX idx_room (room_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fb_order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    menu_item_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    unit_price DECIMAL(10,2) NOT NULL,
    special_instructions TEXT,
    status ENUM('PENDING','PREPARING','READY') DEFAULT 'PENDING',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES fb_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (menu_item_id) REFERENCES menu_items(id),
    INDEX idx_order (order_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 6. KDS MODULE
-- ============================================================

DROP TABLE IF EXISTS kds_audit_log;
DROP TABLE IF EXISTS kds_print_queue;
DROP TABLE IF EXISTS kds_ticket_items;
DROP TABLE IF EXISTS kds_tickets;
DROP TABLE IF EXISTS kds_stations;

CREATE TABLE kds_stations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    code VARCHAR(50) UNIQUE NOT NULL,
    display_order INT DEFAULT 0,
    target_minutes INT DEFAULT 15,
    warning_minutes INT DEFAULT 20,
    critical_minutes INT DEFAULT 30,
    printer_ip VARCHAR(50),
    printer_port INT DEFAULT 9100,
    printer_type ENUM('THERMAL_80MM','THERMAL_58MM') DEFAULT 'THERMAL_80MM',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kds_tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fb_order_id INT NOT NULL,
    station_id INT NOT NULL,
    ticket_number VARCHAR(20) NOT NULL,
    source_type ENUM('DINE_IN','ROOM_SERVICE','TAKEAWAY','EVENT') NOT NULL,
    table_number VARCHAR(20),
    room_number VARCHAR(20),
    guest_name VARCHAR(200),
    server_name VARCHAR(100),
    priority ENUM('NORMAL','RUSH','VIP','ALLERGY') DEFAULT 'NORMAL',
    status ENUM('NEW','PREPARING','READY','SERVED','VOIDED') DEFAULT 'NEW',
    item_count INT NOT NULL DEFAULT 0,
    started_at TIMESTAMP NULL,
    ready_at TIMESTAMP NULL,
    served_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (fb_order_id) REFERENCES fb_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (station_id) REFERENCES kds_stations(id),
    INDEX idx_station_status (station_id, status),
    INDEX idx_fb_order (fb_order_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kds_ticket_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kds_ticket_id INT NOT NULL,
    fb_order_item_id INT NOT NULL,
    menu_item_name VARCHAR(200) NOT NULL,
    quantity INT NOT NULL,
    special_instructions TEXT,
    course ENUM('STARTER','MAIN','DESSERT','BEVERAGE') DEFAULT 'MAIN',
    status ENUM('PENDING','PREPARING','READY','SERVED','VOIDED') DEFAULT 'PENDING',
    started_at TIMESTAMP NULL,
    ready_at TIMESTAMP NULL,
    FOREIGN KEY (kds_ticket_id) REFERENCES kds_tickets(id) ON DELETE CASCADE,
    INDEX idx_ticket (kds_ticket_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kds_print_queue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kds_ticket_id INT NOT NULL,
    station_id INT NOT NULL,
    print_data BLOB NOT NULL,
    status ENUM('PENDING','SENT','FAILED') DEFAULT 'PENDING',
    retry_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    sent_at TIMESTAMP NULL,
    FOREIGN KEY (kds_ticket_id) REFERENCES kds_tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (station_id) REFERENCES kds_stations(id),
    INDEX idx_status (status, retry_count)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kds_audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kds_ticket_id INT NOT NULL,
    action ENUM('CREATED','STARTED','ITEM_STARTED','ITEM_READY','ALL_READY','BUMPED','VOIDED','RECALL') NOT NULL,
    action_by VARCHAR(100),
    old_status VARCHAR(50),
    new_status VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (kds_ticket_id) REFERENCES kds_tickets(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 7. CONFERENCE & BANQUETING
-- ============================================================

DROP TABLE IF EXISTS beo_line_items;
DROP TABLE IF EXISTS event_beos;
DROP TABLE IF EXISTS event_venues;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS venue_layouts;
DROP TABLE IF EXISTS venues;

CREATE TABLE venues (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    venue_type ENUM('BALLROOM','MEETING_ROOM','BOARDROOM','OUTDOOR','RESTAURANT_PRIVATE') NOT NULL,
    area_sqm DECIMAL(8,2),
    ceiling_height_m DECIMAL(4,2),
    capacity_theater INT,
    capacity_banquet INT,
    capacity_classroom INT,
    has_natural_light BOOLEAN DEFAULT FALSE,
    has_av_built_in BOOLEAN DEFAULT FALSE,
    floor_plan_svg TEXT,
    hourly_rate DECIMAL(10,2),
    daily_rate DECIMAL(10,2),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE venue_layouts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    layout_name VARCHAR(100) NOT NULL,
    capacity INT NOT NULL,
    setup_time_minutes INT DEFAULT 60,
    breakdown_time_minutes INT DEFAULT 45,
    floor_plan_config JSON,
    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_name VARCHAR(200) NOT NULL,
    client_id INT,
    event_type ENUM('CONFERENCE','WEDDING','BANQUET','MEETING','EXHIBITION') NOT NULL,
    primary_venue_id INT,
    setup_start DATETIME,
    event_start DATETIME NOT NULL,
    event_end DATETIME,
    breakdown_end DATETIME,
    status ENUM('ENQUIRY','TENTATIVE','CONFIRMED','SETUP','IN_PROGRESS','COMPLETED','CANCELLED') DEFAULT 'ENQUIRY',
    expected_pax INT,
    guaranteed_pax INT,
    total_value DECIMAL(12,2) DEFAULT 0.00,
    deposit_percent INT DEFAULT 30,
    deposit_amount DECIMAL(12,2) DEFAULT 0.00,
    deposit_paid DECIMAL(12,2) DEFAULT 0.00,
    deposit_due_date DATE,
    cancellation_date DATE NULL,
    cancellation_fee DECIMAL(12,2) DEFAULT 0.00,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (primary_venue_id) REFERENCES venues(id),
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_dates (event_start, event_end),
    INDEX idx_status (status),
    INDEX idx_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_venues (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    venue_id INT NOT NULL,
    layout_id INT,
    usage_date DATE NOT NULL,
    start_time TIME,
    end_time TIME,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (venue_id) REFERENCES venues(id),
    FOREIGN KEY (layout_id) REFERENCES venue_layouts(id),
    INDEX idx_venue_date (venue_id, usage_date, start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_beos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    beo_number VARCHAR(50) UNIQUE,
    beo_date DATE,
    revision INT DEFAULT 1,
    status ENUM('DRAFT','APPROVED','FINAL') DEFAULT 'DRAFT',
    expected_attendees INT,
    guaranteed_attendees INT,
    billing_instructions TEXT,
    created_by INT,
    approved_by INT NULL,
    approved_at TIMESTAMP NULL,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id),
    FOREIGN KEY (approved_by) REFERENCES users(id),
    INDEX idx_event (event_id, revision)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE beo_line_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    beo_id INT NOT NULL,
    line_type ENUM('FOOD','BEVERAGE','ROOM_RENTAL','AV_EQUIPMENT','STAFFING','DECORATION','MISCELLANEOUS') NOT NULL,
    description VARCHAR(255),
    quantity DECIMAL(10,2) NOT NULL DEFAULT 1,
    uom VARCHAR(20),
    unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    service_charge_percent DECIMAL(5,2) DEFAULT 10.00,
    tax_percent DECIMAL(5,2) DEFAULT 0.00,
    timing TIME NULL,
    location_note VARCHAR(255),
    FOREIGN KEY (beo_id) REFERENCES event_beos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_deposits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    deposit_number INT DEFAULT 1,
    description VARCHAR(100),
    percent_due INT,
    amount_due DECIMAL(12,2),
    due_date DATE,
    paid_amount DECIMAL(12,2) DEFAULT 0.00,
    paid_date DATE NULL,
    status ENUM('PENDING','PARTIAL','PAID','OVERDUE') DEFAULT 'PENDING',
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    INDEX idx_event (event_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 8. INVENTORY & PROCUREMENT
-- ============================================================

DROP TABLE IF EXISTS purchase_order_items;
DROP TABLE IF EXISTS purchase_orders;
DROP TABLE IF EXISTS stock_movements;
DROP TABLE IF EXISTS stock_levels;
DROP TABLE IF EXISTS inventory_locations;
DROP TABLE IF EXISTS inventory_items;
DROP TABLE IF EXISTS inventory_categories;

CREATE TABLE inventory_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    parent_id INT NULL,
    FOREIGN KEY (parent_id) REFERENCES inventory_categories(id),
    INDEX idx_parent (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sku VARCHAR(50) UNIQUE NOT NULL,
    name VARCHAR(200) NOT NULL,
    category_id INT,
    uom_purchase VARCHAR(20),
    uom_consumption VARCHAR(20),
    conversion_factor DECIMAL(10,4) DEFAULT 1.0000,
    reorder_level DECIMAL(10,2) DEFAULT 0.00,
    reorder_qty DECIMAL(10,2) DEFAULT 0.00,
    avg_cost DECIMAL(10,4) DEFAULT 0.0000,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES inventory_categories(id),
    INDEX idx_sku (sku),
    INDEX idx_category (category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_locations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    location_type ENUM('STORE','OUTLET','DEPARTMENT') NOT NULL,
    is_active BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_levels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    location_id INT NOT NULL,
    qty_on_hand DECIMAL(10,2) DEFAULT 0.00,
    qty_reserved DECIMAL(10,2) DEFAULT 0.00,
    last_counted DATE NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (item_id) REFERENCES inventory_items(id),
    FOREIGN KEY (location_id) REFERENCES inventory_locations(id),
    UNIQUE KEY uk_stock (item_id, location_id),
    INDEX idx_low_stock (qty_on_hand, reorder_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_movements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    from_location_id INT,
    to_location_id INT,
    movement_type ENUM('RECEIPT','ISSUE','TRANSFER','ADJUSTMENT','WASTE','RETURN') NOT NULL,
    qty DECIMAL(10,2) NOT NULL,
    unit_cost DECIMAL(10,4),
    reference_type VARCHAR(50),
    reference_id INT,
    notes TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (item_id) REFERENCES inventory_items(id),
    FOREIGN KEY (from_location_id) REFERENCES inventory_locations(id),
    FOREIGN KEY (to_location_id) REFERENCES inventory_locations(id),
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_item (item_id, created_at),
    INDEX idx_reference (reference_type, reference_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    po_number VARCHAR(50) UNIQUE NOT NULL,
    vendor_id INT,
    status ENUM('DRAFT','SENT','PARTIAL','RECEIVED','CLOSED') DEFAULT 'DRAFT',
    total DECIMAL(12,2) DEFAULT 0.00,
    expected_delivery DATE,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_status (status),
    INDEX idx_delivery (expected_delivery)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    po_id INT NOT NULL,
    item_id INT NOT NULL,
    qty_ordered DECIMAL(10,2) NOT NULL,
    qty_received DECIMAL(10,2) DEFAULT 0.00,
    unit_price DECIMAL(10,4) NOT NULL,
    FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (item_id) REFERENCES inventory_items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 9. LAUNDRY MODULE
-- ============================================================

DROP TABLE IF EXISTS laundry_order_items;
DROP TABLE IF EXISTS laundry_orders;
DROP TABLE IF EXISTS laundry_items;

CREATE TABLE laundry_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_name VARCHAR(100) NOT NULL,
    item_type ENUM('GUEST_GARMENT','LINEN','UNIFORM','TOWEL') NOT NULL,
    service_type ENUM('WASH_PRESS','DRY_CLEAN','IRON_ONLY') NOT NULL,
    price_guest DECIMAL(10,2),
    cost_operation DECIMAL(10,2),
    turnaround_hours INT DEFAULT 24,
    is_active BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE laundry_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_type ENUM('GUEST','HOUSEKEEPING','RESTAURANT','STAFF') NOT NULL,
    room_id INT NULL,
    guest_id INT NULL,
    status ENUM('PICKUP','WASHING','PRESSING','READY','DELIVERED') DEFAULT 'PICKUP',
    pickup_time TIMESTAMP NULL,
    delivery_time TIMESTAMP NULL,
    total_amount DECIMAL(10,2) DEFAULT 0.00,
    posted_to_folio BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id) REFERENCES rooms(id),
    FOREIGN KEY (guest_id) REFERENCES guests(id),
    INDEX idx_room (room_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE laundry_order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    laundry_order_id INT NOT NULL,
    laundry_item_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    color VARCHAR(50),
    fabric_notes TEXT,
    damage_photo_url VARCHAR(500),
    FOREIGN KEY (laundry_order_id) REFERENCES laundry_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (laundry_item_id) REFERENCES laundry_items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 10. HOUSEKEEPING MODULE
-- ============================================================

DROP TABLE IF EXISTS minibar_consumptions;
DROP TABLE IF EXISTS housekeeping_tasks;

CREATE TABLE housekeeping_tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    task_type ENUM('CLEANING','INSPECTION','MAINTENANCE','TURNDOWN') NOT NULL,
    priority ENUM('LOW','NORMAL','HIGH','URGENT') DEFAULT 'NORMAL',
    assigned_to INT,
    status ENUM('PENDING','IN_PROGRESS','COMPLETED','VERIFIED') DEFAULT 'PENDING',
    estimated_minutes INT DEFAULT 30,
    actual_minutes INT NULL,
    inspection_score INT NULL,
    photos JSON NULL,
    started_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL,
    verified_by INT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id) REFERENCES rooms(id),
    FOREIGN KEY (assigned_to) REFERENCES users(id),
    FOREIGN KEY (verified_by) REFERENCES users(id),
    INDEX idx_room (room_id),
    INDEX idx_assigned (assigned_to, status),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE minibar_consumptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    item_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    price DECIMAL(10,2),
    posted_to_folio BOOLEAN DEFAULT FALSE,
    housekeeping_task_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id) REFERENCES rooms(id),
    FOREIGN KEY (item_id) REFERENCES inventory_items(id),
    FOREIGN KEY (housekeeping_task_id) REFERENCES housekeeping_tasks(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 11. ITIMS INTEGRATION
-- ============================================================

DROP TABLE IF EXISTS itims_guest_logs;
DROP TABLE IF EXISTS itims_config;

CREATE TABLE itims_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    api_endpoint VARCHAR(500) NOT NULL,
    auth_type ENUM('API_KEY','OAUTH2','BASIC') NOT NULL,
    api_key VARCHAR(500),
    client_id VARCHAR(200),
    client_secret VARCHAR(500),
    last_sync TIMESTAMP NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE itims_guest_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL,
    guest_id INT NOT NULL,
    payload JSON NOT NULL,
    response_status VARCHAR(20),
    response_body TEXT,
    retry_count INT DEFAULT 0,
    sent_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id),
    FOREIGN KEY (guest_id) REFERENCES guests(id),
    INDEX idx_pending (sent_at, retry_count),
    INDEX idx_reservation (reservation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 12. OTA CHANNEL MANAGER
-- ============================================================

DROP TABLE IF EXISTS ota_reservations;
DROP TABLE IF EXISTS ota_mappings;

CREATE TABLE ota_mappings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ota_name ENUM('BOOKINGCOM','EXPEDIA','AGODA','TRIPCOM') NOT NULL,
    ota_room_id VARCHAR(100) NOT NULL,
    internal_room_type_id INT NOT NULL,
    internal_rate_plan_id INT,
    is_active BOOLEAN DEFAULT TRUE,
    UNIQUE KEY uk_map (ota_name, ota_room_id),
    FOREIGN KEY (internal_room_type_id) REFERENCES room_types(id),
    FOREIGN KEY (internal_rate_plan_id) REFERENCES rate_plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ota_reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ota_name VARCHAR(50),
    ota_reference VARCHAR(100) UNIQUE,
    internal_reservation_id INT NULL,
    raw_xml LONGTEXT,
    status ENUM('PENDING','IMPORTED','FAILED','CANCELLED') DEFAULT 'PENDING',
    imported_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (internal_reservation_id) REFERENCES reservations(id) ON DELETE SET NULL,
    INDEX idx_ota_ref (ota_reference),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 13. NIGHT AUDIT
-- ============================================================

DROP TABLE IF EXISTS night_audit_logs;
DROP TABLE IF EXISTS system_config;

CREATE TABLE system_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    config_key VARCHAR(100) UNIQUE NOT NULL,
    config_value TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE night_audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    run_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    run_by INT NOT NULL,
    business_date DATE NOT NULL,
    new_business_date DATE NOT NULL,
    results_json JSON,
    status ENUM('RUNNING','COMPLETED','FAILED') DEFAULT 'RUNNING',
    FOREIGN KEY (run_by) REFERENCES users(id),
    INDEX idx_business_date (business_date),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 14. BACKGROUND JOB QUEUE
-- ============================================================

DROP TABLE IF EXISTS job_queue;
DROP TABLE IF EXISTS job_queue_failed;

CREATE TABLE job_queue (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    queue VARCHAR(100) NOT NULL DEFAULT 'default',
    job_class VARCHAR(255) NOT NULL,
    job_payload JSON NOT NULL,
    priority INT DEFAULT 5, -- 1=Highest, 10=Lowest
    attempts INT DEFAULT 0,
    max_attempts INT DEFAULT 3,
    available_at TIMESTAMP NOT NULL,
    reserved_at TIMESTAMP NULL,
    reserved_by VARCHAR(100) NULL, -- worker ID
    completed_at TIMESTAMP NULL,
    failed_at TIMESTAMP NULL,
    error_message TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_queue_available (queue, available_at, reserved_at),
    INDEX idx_priority (priority, id),
    INDEX idx_reserved (reserved_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE job_queue_failed (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    queue VARCHAR(100),
    job_class VARCHAR(255),
    job_payload JSON,
    attempts INT,
    error_message TEXT,
    failed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_queue (queue)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 15. ALLERGY ALERTS
-- ============================================================

DROP TABLE IF EXISTS kds_allergy_alerts;
DROP TABLE IF EXISTS allergy_keywords;

CREATE TABLE allergy_keywords (
    id INT AUTO_INCREMENT PRIMARY KEY,
    keyword VARCHAR(100) NOT NULL,
    severity ENUM('HIGH','CRITICAL') DEFAULT 'HIGH',
    alert_color VARCHAR(20) DEFAULT '#d32f2f',
    is_active BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kds_allergy_alerts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kds_ticket_id INT NOT NULL,
    fb_order_item_id INT NOT NULL,
    detected_keyword VARCHAR(100),
    severity VARCHAR(20),
    alert_status ENUM('ACTIVE','ACKNOWLEDGED','RESOLVED') DEFAULT 'ACTIVE',
    acknowledged_by INT NULL,
    acknowledged_at TIMESTAMP NULL,
    escalated_to_manager BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (kds_ticket_id) REFERENCES kds_tickets(id),
    FOREIGN KEY (acknowledged_by) REFERENCES users(id),
    INDEX idx_status (alert_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 16. VIEWS
-- ============================================================

CREATE OR REPLACE VIEW kds_expo_view AS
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
    kt.ready_at,
    s.name AS station_name,
    s.code AS station_code,
    (SELECT COUNT(*) FROM kds_ticket_items WHERE kds_ticket_id = kt.id AND status != 'VOIDED') AS total_items,
    (SELECT COUNT(*) FROM kds_ticket_items WHERE kds_ticket_id = kt.id AND status = 'READY') AS ready_items,
    TIMESTAMPDIFF(MINUTE, kt.created_at, COALESCE(kt.ready_at, NOW())) AS elapsed_minutes
FROM kds_tickets kt
JOIN kds_stations s ON kt.station_id = s.id
WHERE kt.status IN ('NEW','PREPARING','READY');

-- ============================================================
-- 17. STORED PROCEDURES
-- ============================================================

DELIMITER //

CREATE PROCEDURE sp_night_audit_check_open_txns(
    IN p_business_date DATE,
    OUT p_has_errors BOOLEAN,
    OUT p_error_message TEXT
)
BEGIN
    DECLARE v_count INT DEFAULT 0;
    SET p_has_errors = FALSE;
    SET p_error_message = '';

    SELECT COUNT(*) INTO v_count 
    FROM folios f
    WHERE f.status = 'OPEN'
    AND EXISTS (
        SELECT 1 FROM folio_transactions ft 
        WHERE ft.folio_id = f.id 
        AND DATE(ft.tx_date) = p_business_date
    );

    IF v_count > 0 THEN
        SET p_has_errors = TRUE;
        SET p_error_message = CONCAT(p_error_message, 'Open folios with unposted transactions: ', v_count, '. ');
    END IF;

    SELECT COUNT(*) INTO v_count
    FROM rooms r
    LEFT JOIN reservation_rooms rr ON rr.room_id = r.id
    LEFT JOIN reservations res ON res.id = rr.reservation_id 
        AND res.status = 'CHECKED_IN'
        AND p_business_date BETWEEN res.check_in AND DATE_SUB(res.check_out, INTERVAL 1 DAY)
    WHERE r.status = 'OCCUPIED' AND res.id IS NULL;

    IF v_count > 0 THEN
        SET p_has_errors = TRUE;
        SET p_error_message = CONCAT(p_error_message, 'Ghost occupied rooms: ', v_count, '. ');
    END IF;

    SELECT COUNT(*) INTO v_count
    FROM reservations res
    JOIN reservation_rooms rr ON rr.reservation_id = res.id
    JOIN rooms r ON r.id = rr.room_id
    WHERE res.status = 'CHECKED_IN'
    AND r.status != 'OCCUPIED'
    AND p_business_date BETWEEN res.check_in AND DATE_SUB(res.check_out, INTERVAL 1 DAY);

    IF v_count > 0 THEN
        SET p_has_errors = TRUE;
        SET p_error_message = CONCAT(p_error_message, 'Checked-in guests without occupied rooms: ', v_count, '. ');
    END IF;
END //

CREATE PROCEDURE sp_night_audit_post_room_charges(
    IN p_business_date DATE,
    OUT p_posted_count INT,
    OUT p_total_revenue DECIMAL(12,2)
)
BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE v_reservation_id INT;
    DECLARE v_room_id INT;
    DECLARE v_folio_id INT;
    DECLARE v_rate DECIMAL(10,2);
    DECLARE v_room_number VARCHAR(20);

    DECLARE cur CURSOR FOR
        SELECT 
            res.id,
            rr.room_id,
            f.id AS folio_id,
            rr.room_rate,
            r.room_number
        FROM reservations res
        JOIN reservation_rooms rr ON rr.reservation_id = res.id
        JOIN rooms r ON r.id = rr.room_id
        JOIN folios f ON f.reservation_id = res.id
        WHERE res.status = 'CHECKED_IN'
        AND p_business_date BETWEEN res.check_in AND DATE_SUB(res.check_out, INTERVAL 1 DAY)
        AND NOT EXISTS (
            SELECT 1 FROM folio_transactions ft
            WHERE ft.folio_id = f.id
            AND ft.department_code = 'ROOM'
            AND ft.description LIKE CONCAT('Room Charge - ', p_business_date, '%')
        );

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;

    SET p_posted_count = 0;
    SET p_total_revenue = 0;

    START TRANSACTION;

    OPEN cur;
    read_loop: LOOP
        FETCH cur INTO v_reservation_id, v_room_id, v_folio_id, v_rate, v_room_number;
        IF done THEN LEAVE read_loop; END IF;

        INSERT INTO folio_transactions (folio_id, tx_date, department_code, description, debit, credit, posted_by)
        VALUES (v_folio_id, NOW(), 'ROOM', CONCAT('Room Charge - ', p_business_date, ' - Room ', v_room_number), v_rate, 0, 1);

        INSERT INTO folio_transactions (folio_id, tx_date, department_code, description, debit, credit, posted_by)
        VALUES (v_folio_id, NOW(), 'TAX', CONCAT('VAT 14% - Room ', v_room_number), ROUND(v_rate * 0.14, 2), 0, 1);

        SET p_posted_count = p_posted_count + 1;
        SET p_total_revenue = p_total_revenue + v_rate;
    END LOOP;

    CLOSE cur;
    COMMIT;
END //

CREATE PROCEDURE sp_night_audit_process_no_shows(
    IN p_business_date DATE,
    OUT p_no_show_count INT
)
BEGIN
    SET p_no_show_count = 0;

    START TRANSACTION;

    UPDATE reservations
    SET status = 'NO_SHOW', updated_at = NOW()
    WHERE status = 'CONFIRMED' AND check_in < p_business_date;

    SET p_no_show_count = ROW_COUNT();

    INSERT INTO folio_transactions (folio_id, tx_date, department_code, description, debit, credit, posted_by)
    SELECT f.id, NOW(), 'ROOM', CONCAT('No-show fee - ', p_business_date), rr.room_rate, 0, 1
    FROM reservations res
    JOIN reservation_rooms rr ON rr.reservation_id = res.id
    JOIN folios f ON f.reservation_id = res.id
    WHERE res.status = 'NO_SHOW' AND res.check_in = DATE_SUB(p_business_date, INTERVAL 1 DAY);

    COMMIT;
END //

CREATE PROCEDURE sp_night_audit_roll_availability(IN p_new_business_date DATE)
BEGIN
    START TRANSACTION;

    INSERT INTO availability_controls (room_type_id, control_date, total_rooms, sold_rooms)
    SELECT rt.id, p_new_business_date, (SELECT COUNT(*) FROM rooms WHERE room_type_id = rt.id AND is_active = TRUE), 0
    FROM room_types rt WHERE rt.is_active = TRUE
    ON DUPLICATE KEY UPDATE updated_at = NOW();

    COMMIT;
END //

DELIMITER ;

-- ============================================================
-- 18. TRIGGERS
-- ============================================================

DELIMITER //

CREATE TRIGGER trg_room_status_audit
AFTER UPDATE ON rooms
FOR EACH ROW
BEGIN
    IF OLD.status != NEW.status THEN
        INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values)
        VALUES (NULL, 'UPDATE room.status', 'room', NEW.id, 
                JSON_OBJECT('status', OLD.status), 
                JSON_OBJECT('status', NEW.status));
    END IF;
END //

CREATE TRIGGER trg_folio_balance_update
AFTER INSERT ON folio_transactions
FOR EACH ROW
BEGIN
    UPDATE folios 
    SET balance = balance + NEW.debit - NEW.credit
    WHERE id = NEW.folio_id;
END //

DELIMITER ;

-- ============================================================
-- 19. SEED DATA
-- ============================================================

INSERT INTO roles (name, permissions, description) VALUES
('System Administrator', '["*"]', 'Full system access'),
('Front Office Manager', '["reservation.view","reservation.create","reservation.checkin","reservation.checkout","folio.post","room.update","guest.manage","report.view"]', 'Manages front desk operations'),
('Front Desk Agent', '["reservation.view","reservation.create","reservation.checkin","guest.manage","folio.view"]', 'Day-to-day guest handling'),
('Housekeeping Manager', '["housekeeping.manage","room.update","inspection.verify","report.view"]', 'Oversees housekeeping'),
('Housekeeper', '["housekeeping.task","room.status"]', 'Cleans and maintains rooms'),
('F&B Manager', '["fb.manage","pos.order","inventory.view","kds.view","report.view"]', 'Manages food & beverage'),
('F&B Server', '["pos.order","fb.order"]', 'Takes orders and serves'),
('Chef', '["kds.view","kds.action","inventory.issue"]', 'Kitchen operations'),
('Accountant', '["folio.view","audit.run","payment.process","report.view"]', 'Financial management'),
('Night Auditor', '["audit.run","folio.view","report.view"]', 'End-of-day processing');

INSERT INTO system_config (config_key, config_value) VALUES
('business_date', CURDATE()),
('property_name', 'Grand Hotel'),
('property_currency', 'USD'),
('tax_rate', '14.00'),
('check_in_time', '15:00'),
('check_out_time', '11:00');

INSERT INTO inventory_locations (name, location_type) VALUES
('Main Store', 'STORE'),
('Kitchen', 'DEPARTMENT'),
('Bar-1', 'OUTLET'),
('Housekeeping', 'DEPARTMENT'),
('Laundry', 'DEPARTMENT');

INSERT INTO kds_stations (name, code, display_order, target_minutes) VALUES
('Hot Kitchen', 'HOT_KITCHEN', 1, 15),
('Cold Kitchen', 'COLD_KITCHEN', 2, 10),
('Pastry', 'PASTRY', 3, 12),
('Bar', 'BAR', 4, 5),
('Expo', 'EXPO', 5, 3);

INSERT INTO allergy_keywords (keyword, severity) VALUES
('allergy', 'CRITICAL'),
('allergic', 'CRITICAL'),
('nut', 'CRITICAL'),
('peanut', 'CRITICAL'),
('gluten', 'HIGH'),
('celiac', 'HIGH'),
('shellfish', 'CRITICAL'),
('shrimp', 'CRITICAL'),
('dairy', 'HIGH'),
('lactose', 'HIGH'),
('egg', 'HIGH'),
('soy', 'HIGH'),
('fish', 'HIGH');

SET FOREIGN_KEY_CHECKS = 1;
