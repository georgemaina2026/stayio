-- room_types: defines categories independent of physical rooms
CREATE TABLE room_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) UNIQUE NOT NULL, -- 'DLX-KG'
    name VARCHAR(100) NOT NULL,       -- 'Deluxe King'
    base_capacity INT NOT NULL,
    max_capacity INT NOT NULL,
    size_sqm DECIMAL(5,2),
    description TEXT,
    amenities JSON,                   -- ['wifi','minibar','jacuzzi']
    base_rate DECIMAL(10,2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by INT,
    is_active BOOLEAN DEFAULT TRUE
);

-- rooms: physical inventory
CREATE TABLE rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_number VARCHAR(20) UNIQUE NOT NULL,
    room_type_id INT NOT NULL,
    floor INT NOT NULL,
    wing VARCHAR(50),
    status ENUM('VACANT_CLEAN','VACANT_DIRTY','INSPECTED','OCCUPIED','OOO','MAINTENANCE') DEFAULT 'VACANT_CLEAN',
    housekeeping_status ENUM('CLEAN','DIRTY','INSPECTED','CLEANING') DEFAULT 'DIRTY',
    is_smoking BOOLEAN DEFAULT FALSE,
    notes TEXT,
    FOREIGN KEY (room_type_id) REFERENCES room_types(id),
    INDEX idx_status (status),
    INDEX idx_floor (floor)
);

-- rate_plans: dynamic pricing engine
CREATE TABLE rate_plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_type_id INT NOT NULL,
    plan_name VARCHAR(100) NOT NULL, -- 'Weekend Promo', 'Corporate'
    rate DECIMAL(10,2) NOT NULL,
    start_date DATE,
    end_date DATE,
    day_of_week SET('Mon','Tue','Wed','Thu','Fri','Sat','Sun'),
    min_los INT DEFAULT 1,            -- minimum length of stay
    FOREIGN KEY (room_type_id) REFERENCES room_types(id)
);

CREATE TABLE reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_code VARCHAR(20) UNIQUE NOT NULL, -- 'RES-260726-001'
    guest_id INT NOT NULL,
    booking_source ENUM('DIRECT','OTA','WALKIN','PHONE','AGENT') NOT NULL,
    ota_reference VARCHAR(100),                    -- Booking.com ref
    status ENUM('CONFIRMED','CHECKED_IN','CHECKED_OUT','CANCELLED','NO_SHOW') DEFAULT 'CONFIRMED',
    check_in DATE NOT NULL,
    check_out DATE NOT NULL,
    num_adults INT DEFAULT 1,
    num_children INT DEFAULT 0,
    total_amount DECIMAL(12,2),
    deposit_amount DECIMAL(12,2) DEFAULT 0,
    cancellation_policy TEXT,
    special_requests TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (guest_id) REFERENCES guests(id),
    INDEX idx_dates (check_in, check_out),
    INDEX idx_status (status)
);

-- reservation_rooms: supports multi-room bookings under one reservation
CREATE TABLE reservation_rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL,
    room_id INT NOT NULL,
    rate_plan_id INT,
    room_rate DECIMAL(10,2) NOT NULL, -- snapshot of rate at booking
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
    FOREIGN KEY (room_id) REFERENCES rooms(id),
    FOREIGN KEY (rate_plan_id) REFERENCES rate_plans(id)
);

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
    preferences JSON, -- {"smoking":false,"bed_type":"king","high_floor":true}
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_id (id_type, id_number)
);

CREATE TABLE folios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL,
    guest_id INT NOT NULL,
    folio_type ENUM('MASTER','GUEST','GROUP') DEFAULT 'GUEST',
    status ENUM('OPEN','CLOSED','TRANSFERRED') DEFAULT 'OPEN',
    balance DECIMAL(12,2) DEFAULT 0,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id)
);

CREATE TABLE folio_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    folio_id INT NOT NULL,
    tx_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    department_code VARCHAR(20) NOT NULL, -- 'ROOM', 'F&B', 'LAUNDRY', 'CONF'
    description VARCHAR(255) NOT NULL,
    debit DECIMAL(12,2) DEFAULT 0,
    credit DECIMAL(12,2) DEFAULT 0,
    payment_method ENUM('CASH','CARD','BANK_TRANSFER','COMPLEMENTARY') NULL,
    reference VARCHAR(100), -- invoice #, card auth code
    posted_by INT NOT NULL,
    FOREIGN KEY (folio_id) REFERENCES folios(id),
    INDEX idx_folio (folio_id, tx_date)
);

CREATE TABLE payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    folio_id INT NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    method ENUM('CASH','CREDIT_CARD','DEBIT_CARD','MOBILE_MONEY','BANK_TRANSFER'),
    card_last_four VARCHAR(4),
    auth_code VARCHAR(100),
    status ENUM('PENDING','CAPTURED','REFUNDED','FAILED') DEFAULT 'PENDING',
    transaction_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (folio_id) REFERENCES folios(id)
);

CREATE TABLE fb_outlets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL, -- 'Main Restaurant', 'Pool Bar', 'Room Service'
    outlet_type ENUM('RESTAURANT','BAR','ROOM_SERVICE','CAFE'),
    opening_time TIME,
    closing_time TIME
);

CREATE TABLE menu_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    outlet_id INT,
    category_id INT,
    name VARCHAR(200) NOT NULL,
    description TEXT,
    price DECIMAL(10,2) NOT NULL,
    cost_price DECIMAL(10,2),           -- for COGS reporting
    tax_rate DECIMAL(5,2) DEFAULT 0,
    recipe_id INT,                      -- links to inventory BOM
    image_url VARCHAR(500),
    is_available BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (outlet_id) REFERENCES fb_outlets(id)
);

CREATE TABLE fb_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    outlet_id INT NOT NULL,
    order_type ENUM('DINE_IN','TAKEAWAY','ROOM_SERVICE','EVENT') NOT NULL,
    room_id INT NULL,                   -- for room service / charge to folio
    reservation_id INT NULL,            -- for dine-in guest charge
    table_number VARCHAR(20),
    guest_name VARCHAR(200),
    status ENUM('OPEN','PREPARING','READY','SERVED','PAID','CANCELLED') DEFAULT 'OPEN',
    subtotal DECIMAL(10,2),
    tax_total DECIMAL(10,2),
    total DECIMAL(10,2),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id) REFERENCES rooms(id),
    FOREIGN KEY (reservation_id) REFERENCES reservations(id)
);

CREATE TABLE fb_order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    menu_item_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    special_instructions TEXT,
    status ENUM('PENDING','PREPARING','READY') DEFAULT 'PENDING',
    FOREIGN KEY (order_id) REFERENCES fb_orders(id) ON DELETE CASCADE
);

CREATE TABLE venues (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    venue_type ENUM('BALLROOM','MEETING_ROOM','BOARDROOM','OUTDOOR') NOT NULL,
    capacity_theater INT,
    capacity_banquet INT,
    capacity_classroom INT,
    area_sqm DECIMAL(6,2),
    floor_plan_image VARCHAR(500),
    hourly_rate DECIMAL(10,2),
    daily_rate DECIMAL(10,2)
);

CREATE TABLE events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_name VARCHAR(200) NOT NULL,
    client_id INT NOT NULL,             -- links to guests (corporate) or custom clients table
    venue_id INT NOT NULL,
    event_type ENUM('CONFERENCE','WEDDING','BANQUET','MEETING') NOT NULL,
    setup_date DATE NOT NULL,
    event_date DATE NOT NULL,
    end_date DATE,
    start_time TIME,
    end_time TIME,
    expected_pax INT,
    guaranteed_pax INT,
    status ENUM('TENTATIVE','CONFIRMED','SETUP','IN_PROGRESS','COMPLETED','CANCELLED') DEFAULT 'TENTATIVE',
    total_value DECIMAL(12,2),
    deposit_paid DECIMAL(12,2) DEFAULT 0,
    FOREIGN KEY (venue_id) REFERENCES venues(id)
);

CREATE TABLE event_beos (              -- Banquet Event Orders
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    beo_date DATE NOT NULL,
    menu_package_id INT,
    av_requirements TEXT,
    room_setup VARCHAR(100),
    special_instructions TEXT,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
);

CREATE TABLE event_staffing (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    staff_role ENUM('SERVER','BARTENDER','SECURITY','TECHNICIAN','MANAGER') NOT NULL,
    quantity INT NOT NULL,
    cost_per_unit DECIMAL(10,2),
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
);

CREATE TABLE laundry_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_name VARCHAR(100) NOT NULL,    -- 'Shirt', 'Dress', 'Bed Sheet'
    item_type ENUM('GUEST_GARMENT','LINEN','UNIFORM','TOWEL') NOT NULL,
    service_type ENUM('WASH_PRESS','DRY_CLEAN','IRON_ONLY') NOT NULL,
    price_guest DECIMAL(10,2),          -- what guest pays
    cost_operation DECIMAL(10,2),       -- internal cost
    turnaround_hours INT DEFAULT 24
);

CREATE TABLE laundry_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_type ENUM('GUEST','HOUSEKEEPING','RESTAURANT','STAFF') NOT NULL,
    room_id INT NULL,                   -- for guest laundry
    guest_id INT NULL,
    status ENUM('PICKUP','WASHING','PRESSING','READY','DELIVERED') DEFAULT 'PICKUP',
    pickup_time TIMESTAMP,
    delivery_time TIMESTAMP,
    total_amount DECIMAL(10,2),
    posted_to_folio BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (room_id) REFERENCES rooms(id)
);

CREATE TABLE laundry_order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    laundry_order_id INT NOT NULL,
    laundry_item_id INT NOT NULL,
    quantity INT NOT NULL,
    color VARCHAR(50),
    fabric_notes TEXT,
    damage_photo_url VARCHAR(500),
    FOREIGN KEY (laundry_order_id) REFERENCES laundry_orders(id) ON DELETE CASCADE
);

CREATE TABLE inventory_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    parent_id INT NULL,
    FOREIGN KEY (parent_id) REFERENCES inventory_categories(id)
);

CREATE TABLE inventory_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sku VARCHAR(50) UNIQUE NOT NULL,
    name VARCHAR(200) NOT NULL,
    category_id INT,
    uom_purchase VARCHAR(20),           -- 'case', 'kg'
    uom_consumption VARCHAR(20),        -- 'bottle', 'gram'
    conversion_factor DECIMAL(10,4) DEFAULT 1, -- 1 case = 24 bottles
    reorder_level DECIMAL(10,2),
    reorder_qty DECIMAL(10,2),
    avg_cost DECIMAL(10,4),
    FOREIGN KEY (category_id) REFERENCES inventory_categories(id)
);

CREATE TABLE inventory_locations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,         -- 'Main Store', 'Kitchen', 'Bar-1', 'Housekeeping'
    location_type ENUM('STORE','OUTLET','DEPARTMENT') NOT NULL
);

CREATE TABLE stock_levels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    location_id INT NOT NULL,
    qty_on_hand DECIMAL(10,2) DEFAULT 0,
    qty_reserved DECIMAL(10,2) DEFAULT 0, -- committed to orders/events
    last_counted DATE,
    UNIQUE KEY uk_stock (item_id, location_id),
    FOREIGN KEY (item_id) REFERENCES inventory_items(id),
    FOREIGN KEY (location_id) REFERENCES inventory_locations(id)
);

CREATE TABLE stock_movements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    from_location_id INT,
    to_location_id INT,
    movement_type ENUM('RECEIPT','ISSUE','TRANSFER','ADJUSTMENT','WASTE','RETURN') NOT NULL,
    qty DECIMAL(10,2) NOT NULL,
    unit_cost DECIMAL(10,4),
    reference_type VARCHAR(50),         -- 'PO', 'FB_ORDER', 'LAUNDRY'
    reference_id INT,
    notes TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (item_id) REFERENCES inventory_items(id)
);

CREATE TABLE purchase_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    po_number VARCHAR(50) UNIQUE NOT NULL,
    vendor_id INT NOT NULL,
    status ENUM('DRAFT','SENT','PARTIAL','RECEIVED','CLOSED') DEFAULT 'DRAFT',
    total DECIMAL(12,2),
    expected_delivery DATE
);

CREATE TABLE purchase_order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    po_id INT NOT NULL,
    item_id INT NOT NULL,
    qty_ordered DECIMAL(10,2) NOT NULL,
    qty_received DECIMAL(10,2) DEFAULT 0,
    unit_price DECIMAL(10,4) NOT NULL,
    FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE CASCADE
);

CREATE TABLE itims_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    api_endpoint VARCHAR(500) NOT NULL,
    auth_type ENUM('API_KEY','OAUTH2','BASIC') NOT NULL,
    api_key VARCHAR(500),
    client_id VARCHAR(200),
    client_secret VARCHAR(500),
    last_sync TIMESTAMP NULL,
    is_active BOOLEAN DEFAULT TRUE
);

CREATE TABLE itims_guest_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL,
    guest_id INT NOT NULL,
    payload JSON NOT NULL,              -- exact JSON sent to ITIMS
    response_status VARCHAR(20),        -- '200 OK', 'FAILED'
    response_body TEXT,
    retry_count INT DEFAULT 0,
    sent_at TIMESTAMP NULL,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id)
);

CREATE TABLE housekeeping_tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    task_type ENUM('CLEANING','INSPECTION','MAINTENANCE','TURNDOWN') NOT NULL,
    priority ENUM('LOW','NORMAL','HIGH','URGENT') DEFAULT 'NORMAL',
    assigned_to INT,                    -- user_id of housekeeper
    status ENUM('PENDING','IN_PROGRESS','COMPLETED','VERIFIED') DEFAULT 'PENDING',
    started_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL,
    verified_by INT NULL,
    notes TEXT,
    FOREIGN KEY (room_id) REFERENCES rooms(id),
    FOREIGN KEY (assigned_to) REFERENCES users(id)
);

CREATE TABLE maintenance_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    issue_category ENUM('PLUMBING','ELECTRICAL','HVAC','FURNITURE','APPLIANCE','OTHER') NOT NULL,
    description TEXT NOT NULL,
    reported_by INT NOT NULL,
    assigned_to INT,
    status ENUM('OPEN','IN_PROGRESS','RESOLVED','VERIFIED') DEFAULT 'OPEN',
    resolution_notes TEXT,
    FOREIGN KEY (room_id) REFERENCES rooms(id)
);

-- Stations: HOT_KITCHEN, COLD_KITCHEN, PASTRY, BAR, EXPO
CREATE TABLE kds_stations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,           -- 'Hot Kitchen'
    code VARCHAR(50) UNIQUE NOT NULL,     -- 'HOT_KITCHEN'
    display_order INT DEFAULT 0,
    target_minutes INT DEFAULT 15,        -- SLA target
    warning_minutes INT DEFAULT 20,       -- Turn yellow
    critical_minutes INT DEFAULT 30,      -- Turn red + alert
    printer_ip VARCHAR(50),               -- Network kitchen printer
    is_active BOOLEAN DEFAULT TRUE
);

-- KDS Tickets (mirrors fb_orders but optimized for kitchen flow)
CREATE TABLE kds_tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fb_order_id INT NOT NULL,
    station_id INT NOT NULL,
    ticket_number VARCHAR(20) NOT NULL,   -- 'K-042'
    source_type ENUM('DINE_IN','ROOM_SERVICE','TAKEAWAY','EVENT') NOT NULL,
    table_number VARCHAR(20),
    room_number VARCHAR(20),
    guest_name VARCHAR(200),
    server_name VARCHAR(100),
    priority ENUM('NORMAL','RUSH','VIP','ALLERGY') DEFAULT 'NORMAL',
    status ENUM('NEW','PREPARING','READY','SERVED','VOIDED') DEFAULT 'NEW',
    item_count INT NOT NULL,
    started_at TIMESTAMP NULL,            -- When chef hit START
    ready_at TIMESTAMP NULL,              -- When chef hit READY
    served_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (fb_order_id) REFERENCES fb_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (station_id) REFERENCES kds_stations(id),
    INDEX idx_station_status (station_id, status),
    INDEX idx_created (created_at)
);

-- Individual items within a ticket (allows item-level tracking)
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
);

-- Audit trail for ticket lifecycle
CREATE TABLE kds_audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kds_ticket_id INT NOT NULL,
    action ENUM('CREATED','STARTED','ITEM_STARTED','ITEM_READY','ALL_READY','BUMPED','VOIDED','RECALL') NOT NULL,
    action_by VARCHAR(100),               -- 'Chef John', 'System'
    old_status VARCHAR(50),
    new_status VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (kds_ticket_id) REFERENCES kds_tickets(id)
);

CREATE TABLE menu_item_stations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    menu_item_id INT NOT NULL,
    station_id INT NOT NULL,
    is_primary BOOLEAN DEFAULT TRUE,      -- Primary station vs. copy station
    UNIQUE KEY uk_mapping (menu_item_id, station_id)
);

-- Printer configuration per station
ALTER TABLE kds_stations ADD COLUMN printer_ip VARCHAR(50);
ALTER TABLE kds_stations ADD COLUMN printer_port INT DEFAULT 9100;
ALTER TABLE kds_stations ADD COLUMN printer_type ENUM('THERMAL_80MM','THERMAL_58MM') DEFAULT 'THERMAL_80MM';

-- Print queue for offline resilience
CREATE TABLE kds_print_queue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kds_ticket_id INT NOT NULL,
    station_id INT NOT NULL,
    print_data BLOB NOT NULL,           -- Raw ESC/POS bytes
    status ENUM('PENDING','SENT','FAILED') DEFAULT 'PENDING',
    retry_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    sent_at TIMESTAMP NULL,
    FOREIGN KEY (kds_ticket_id) REFERENCES kds_tickets(id)
);

-- Expo consolidates all stations; no schema change needed, but we add a view:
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
    kt.status as ticket_status,
    kt.created_at,
    kt.ready_at,
    s.name as station_name,
    s.code as station_code,
    (SELECT COUNT(*) FROM kds_ticket_items WHERE kds_ticket_id = kt.id AND status != 'VOIDED') as total_items,
    (SELECT COUNT(*) FROM kds_ticket_items WHERE kds_ticket_id = kt.id AND status = 'READY') as ready_items,
    (SELECT JSON_ARRAYAGG(
        JSON_OBJECT(
            'item_id', kti.id,
            'name', kti.menu_item_name,
            'qty', kti.quantity,
            'station', s2.name,
            'item_status', kti.status,
            'instructions', kti.special_instructions
        )
    ) FROM kds_ticket_items kti
    JOIN kds_tickets kt2 ON kti.kds_ticket_id = kt2.id
    JOIN kds_stations s2 ON kt2.station_id = s2.id
    WHERE kt2.fb_order_id = kt.fb_order_id) as all_items_json
FROM kds_tickets kt
JOIN kds_stations s ON kt.station_id = s.id
WHERE kt.status IN ('NEW','PREPARING','READY')
ORDER BY kt.created_at ASC;

-- Allergy keywords auto-detection
CREATE TABLE allergy_keywords (
    id INT AUTO_INCREMENT PRIMARY KEY,
    keyword VARCHAR(100) NOT NULL,        -- 'nut', 'gluten', 'shellfish', 'dairy'
    severity ENUM('HIGH','CRITICAL') DEFAULT 'HIGH',
    alert_color VARCHAR(20) DEFAULT '#d32f2f'
);

-- Alert log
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
    FOREIGN KEY (kds_ticket_id) REFERENCES kds_tickets(id)
);

-- Insert default keywords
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

CREATE TABLE buildings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100),
    code VARCHAR(20),
    is_active BOOLEAN DEFAULT TRUE
);

CREATE TABLE floors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    building_id INT,
    floor_number INT,
    floor_plan_svg TEXT,
    FOREIGN KEY (building_id) REFERENCES buildings(id)
);

ALTER TABLE rooms ADD COLUMN floor_id INT;
ALTER TABLE rooms ADD COLUMN adjoining_room_id INT NULL;
ALTER TABLE rooms ADD COLUMN is_virtual BOOLEAN DEFAULT FALSE;
ALTER TABLE rooms ADD COLUMN day_use_max_hours INT NULL;

-- Room blocks (groups sold together)
CREATE TABLE room_blocks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    block_name VARCHAR(100),
    reservation_id INT,
    status ENUM('HOLD','DEFINITE','CANCELLED') DEFAULT 'HOLD',
    FOREIGN KEY (reservation_id) REFERENCES reservations(id)
);

CREATE TABLE room_block_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    block_id INT,
    room_id INT,
    rate DECIMAL(10,2),
    FOREIGN KEY (block_id) REFERENCES room_blocks(id) ON DELETE CASCADE
);

CREATE TABLE rate_plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_type_id INT NOT NULL,
    code VARCHAR(50) UNIQUE NOT NULL,
    name VARCHAR(100),
    base_rate DECIMAL(10,2) NOT NULL,
    -- Derived rate logic
    derivation_type ENUM('FIXED','PERCENT','LINKED') DEFAULT 'FIXED',
    parent_rate_plan_id INT NULL,
    derivation_value DECIMAL(10,2) NULL, -- +20.00 or -10%
    -- Restrictions
    min_stay INT DEFAULT 1,
    max_stay INT DEFAULT 365,
    closed_to_arrival BOOLEAN DEFAULT FALSE,
    closed_to_departure BOOLEAN DEFAULT FALSE,
    cut_off_days INT DEFAULT 0, -- days before arrival booking closes
    FOREIGN KEY (parent_rate_plan_id) REFERENCES rate_plans(id)
);

-- Daily inventory controls
CREATE TABLE availability_controls (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_type_id INT NOT NULL,
    control_date DATE NOT NULL,
    total_rooms INT NOT NULL, -- can overbook: 105 rooms for 100 physical
    sold_rooms INT DEFAULT 0,
    stop_sell BOOLEAN DEFAULT FALSE,
    min_stay_override INT NULL,
    max_stay_override INT NULL,
    rate_override DECIMAL(10,2) NULL,
    UNIQUE KEY uk_avail (room_type_id, control_date)
);

CREATE TABLE venues (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100),
    venue_type ENUM('BALLROOM','MEETING_ROOM','BOARDROOM','OUTDOOR','RESTAURANT_PRIVATE'),
    area_sqm DECIMAL(8,2),
    ceiling_height_m DECIMAL(4,2),
    has_natural_light BOOLEAN,
    has_av_built_in BOOLEAN,
    floor_plan_svg TEXT,
    is_active BOOLEAN DEFAULT TRUE
);

-- Multiple layouts per venue
CREATE TABLE venue_layouts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    layout_name VARCHAR(100), -- 'Theater', 'Classroom', 'Banquet', 'Cocktail', 'U-Shape'
    capacity INT NOT NULL,
    setup_time_minutes INT DEFAULT 60,
    breakdown_time_minutes INT DEFAULT 45,
    floor_plan_config JSON, -- {"tables": 10, "chairs_per_table": 8, "stage": true}
    FOREIGN KEY (venue_id) REFERENCES venues(id)
);

-- Venue inventory items (chairs, tables, AV)
CREATE TABLE venue_inventory (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100),
    item_type ENUM('FURNITURE','AV_EQUIPMENT','DECORATION','LINEN'),
    total_quantity INT,
    storage_location VARCHAR(100)
);

CREATE TABLE venue_layout_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    layout_id INT,
    inventory_item_id INT,
    quantity_needed INT,
    FOREIGN KEY (layout_id) REFERENCES venue_layouts(id)
);

CREATE TABLE events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_name VARCHAR(200),
    client_id INT, -- links to guests or corporate accounts
    event_type ENUM('CONFERENCE','WEDDING','BANQUET','MEETING','EXHIBITION'),
    
    -- Multi-venue events supported
    primary_venue_id INT,
    
    -- Event dates (can span multiple days)
    setup_start DATETIME,
    event_start DATETIME,
    event_end DATETIME,
    breakdown_end DATETIME,
    
    -- Status pipeline
    status ENUM('ENQUIRY','TENTATIVE','CONFIRMED','SETUP','IN_PROGRESS','COMPLETED','CANCELLED') DEFAULT 'ENQUIRY',
    
    -- Financials
    total_value DECIMAL(12,2),
    deposit_percent INT DEFAULT 30,
    deposit_amount DECIMAL(12,2),
    deposit_paid DECIMAL(12,2) DEFAULT 0,
    deposit_due_date DATE,
    
    -- Cancellation
    cancellation_date DATE NULL,
    cancellation_fee DECIMAL(12,2) DEFAULT 0,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Event venue assignments (one event can use multiple rooms)
CREATE TABLE event_venues (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT,
    venue_id INT,
    layout_id INT,
    usage_date DATE,
    start_time TIME,
    end_time TIME,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (venue_id) REFERENCES venues(id),
    FOREIGN KEY (layout_id) REFERENCES venue_layouts(id)
);

CREATE TABLE event_beos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    beo_number VARCHAR(50) UNIQUE,
    beo_date DATE, -- BEOs can be revised daily
    revision INT DEFAULT 1,
    status ENUM('DRAFT','APPROVED','FINAL') DEFAULT 'DRAFT',
    
    -- Event details
    expected_attendees INT,
    guaranteed_attendees INT,
    billing_instructions TEXT,
    
    created_by INT,
    approved_by INT NULL,
    approved_at TIMESTAMP NULL
);

-- BEO Line items (menu, AV, staffing, room rental)
CREATE TABLE beo_line_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    beo_id INT NOT NULL,
    line_type ENUM('FOOD','BEVERAGE','ROOM_RENTAL','AV_EQUIPMENT','STAFFING','DECORATION','MISCELLANEOUS'),
    description VARCHAR(255),
    quantity DECIMAL(10,2),
    uom VARCHAR(20), -- 'person', 'hour', 'unit', 'table'
    unit_price DECIMAL(10,2),
    total_price DECIMAL(12,2),
    service_charge_percent DECIMAL(5,2) DEFAULT 10,
    tax_percent DECIMAL(5,2),
    timing TIME NULL, -- e.g., Coffee break at 10:30
    location_note VARCHAR(255),
    FOREIGN KEY (beo_id) REFERENCES event_beos(id) ON DELETE CASCADE
);

-- Menu package linking
CREATE TABLE beo_menu_packages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    beo_id INT,
    package_id INT,
    course_type ENUM('BREAKFAST','COFFEE_BREAK','LUNCH','DINNER','COCKTAIL'),
    service_time TIME,
    FOREIGN KEY (beo_id) REFERENCES event_beos(id) ON DELETE CASCADE
);

CREATE TABLE event_deposits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    deposit_number INT, -- 1st, 2nd, 3rd deposit
    description VARCHAR(100),
    percent_due INT,
    amount_due DECIMAL(12,2),
    due_date DATE,
    paid_amount DECIMAL(12,2) DEFAULT 0,
    paid_date DATE NULL,
    status ENUM('PENDING','PARTIAL','PAID','OVERDUE') DEFAULT 'PENDING',
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
);

-- STEP 1: Verify no open transactions from previous business date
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
    
    -- Check for unbalanced folios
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
    
    -- Check for rooms marked occupied but no active reservation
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
    
    -- Check for reservations checked in but room not occupied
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
DELIMITER ;

-- STEP 2: Post Room Charges and Tax for current business date
DELIMITER //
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
            f.id as folio_id,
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
        IF done THEN
            LEAVE read_loop;
        END IF;
        
        -- Post room charge
        INSERT INTO folio_transactions (
            folio_id, tx_date, department_code, description,
            debit, credit, posted_by
        ) VALUES (
            v_folio_id, NOW(), 'ROOM',
            CONCAT('Room Charge - ', p_business_date, ' - Room ', v_room_number),
            v_rate, 0, 1 -- system user
        );
        
        -- Post tax (assuming 14% VAT configurable per property)
        INSERT INTO folio_transactions (
            folio_id, tx_date, department_code, description,
            debit, credit, posted_by
        ) VALUES (
            v_folio_id, NOW(), 'TAX',
            CONCAT('VAT 14% - Room ', v_room_number),
            ROUND(v_rate * 0.14, 2), 0, 1
        );
        
        SET p_posted_count = p_posted_count + 1;
        SET p_total_revenue = p_total_revenue + v_rate;
        
    END LOOP;
    
    CLOSE cur;
    COMMIT;
END //
DELIMITER ;

-- STEP 3: Auto-check out no-shows and expired day-use
DELIMITER //
CREATE PROCEDURE sp_night_audit_process_no_shows(
    IN p_business_date DATE,
    OUT p_no_show_count INT
)
BEGIN
    SET p_no_show_count = 0;
    
    START TRANSACTION;
    
    -- Mark no-shows: reservation was for yesterday, not checked in, not cancelled
    UPDATE reservations
    SET status = 'NO_SHOW',
        updated_at = NOW()
    WHERE status = 'CONFIRMED'
    AND check_in < p_business_date;
    
    SET p_no_show_count = ROW_COUNT();
    
    -- Post no-show fee (1 night charge) to folio
    INSERT INTO folio_transactions (folio_id, tx_date, department_code, description, debit, credit, posted_by)
    SELECT 
        f.id, NOW(), 'ROOM', 
        CONCAT('No-show fee - ', p_business_date),
        rr.room_rate, 0, 1
    FROM reservations res
    JOIN reservation_rooms rr ON rr.reservation_id = res.id
    JOIN folios f ON f.reservation_id = res.id
    WHERE res.status = 'NO_SHOW'
    AND res.check_in = DATE_SUB(p_business_date, INTERVAL 1 DAY);
    
    COMMIT;
END //
DELIMITER ;

-- STEP 4: Update availability controls for new business date
DELIMITER //
CREATE PROCEDURE sp_night_audit_roll_availability(
    IN p_new_business_date DATE
)
BEGIN
    START TRANSACTION;
    
    -- Insert next day's availability if not exists
    INSERT INTO availability_controls (room_type_id, control_date, total_rooms, sold_rooms)
    SELECT 
        rt.id,
        p_new_business_date,
        (SELECT COUNT(*) FROM rooms WHERE room_type_id = rt.id AND is_active = TRUE),
        0
    FROM room_types rt
    WHERE rt.is_active = TRUE
    ON DUPLICATE KEY UPDATE updated_at = NOW();
    
    COMMIT;
END //
DELIMITER ;

ALTER TABLE housekeeping_tasks ADD COLUMN estimated_minutes INT DEFAULT 30;
ALTER TABLE housekeeping_tasks ADD COLUMN actual_minutes INT NULL;
ALTER TABLE housekeeping_tasks ADD COLUMN inspection_score INT NULL; -- 1-5
ALTER TABLE housekeeping_tasks ADD COLUMN photos JSON NULL;

-- Minibar consumption tracking
CREATE TABLE minibar_consumptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    item_id INT NOT NULL, -- inventory_items
    quantity INT NOT NULL,
    price DECIMAL(10,2),
    posted_to_folio BOOLEAN DEFAULT FALSE,
    housekeeping_task_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (housekeeping_task_id) REFERENCES housekeeping_tasks(id)
);

CREATE TABLE ota_mappings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ota_name ENUM('BOOKINGCOM','EXPEDIA','AGODA','TRIPCOM') NOT NULL,
    ota_room_id VARCHAR(100) NOT NULL,
    internal_room_type_id INT NOT NULL,
    internal_rate_plan_id INT,
    is_active BOOLEAN DEFAULT TRUE,
    UNIQUE KEY uk_map (ota_name, ota_room_id)
);

CREATE TABLE ota_reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ota_name VARCHAR(50),
    ota_reference VARCHAR(100) UNIQUE,
    internal_reservation_id INT NULL,
    raw_xml TEXT,
    status ENUM('PENDING','IMPORTED','FAILED','CANCELLED') DEFAULT 'PENDING',
    imported_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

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
    INDEX idx_user (user_id, revoked)
);