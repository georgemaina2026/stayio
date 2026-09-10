-- ============================================================================
-- STAYIO — SEED DATA
--
-- Run after 01_schema.sql. Two kinds of data live here:
--   * Reference data the application genuinely needs (roles, stations,
--     allergy keywords, system_config) — required in every environment.
--   * A worked property setup for Hotel Protech, Nairobi, so the system is
--     demonstrable the moment it starts. Safe to replace for another property.
--
-- Passwords are Argon2id. The demo credentials are listed in README.md; they
-- are development values and must be rotated before go-live.
-- ============================================================================

SET NAMES utf8mb4;

-- ============================================================================
-- 1. ROLES & PERMISSIONS
--
-- permissions is a JSON array. '["*"]' grants everything; anything else is
-- matched literally, or by 'module.*' prefix, by the auth layer.
-- ============================================================================

INSERT INTO roles (id, name, permissions, description) VALUES
(1, 'System Administrator', JSON_ARRAY('*'),
    'Unrestricted access. Reserved for IT.'),

(2, 'General Manager', JSON_ARRAY('*'),
    'Full operational oversight across all departments.'),

(3, 'Front Office Manager', JSON_ARRAY(
    'reservation.view','reservation.create','reservation.update','reservation.cancel',
    'reservation.checkin','reservation.checkout','reservation.assign',
    'guest.view','guest.manage','room.view','room.update','rate.view','rate.manage',
    'availability.view','availability.manage',
    'folio.view','folio.post','folio.payment','folio.close','folio.adjust',
    'report.view'),
    'Runs the front desk; may adjust folios and override rates.'),

(4, 'Front Desk Agent', JSON_ARRAY(
    'reservation.view','reservation.create','reservation.update',
    'reservation.checkin','reservation.checkout',
    'guest.view','guest.manage','room.view','availability.view',
    'folio.view','folio.post','folio.payment'),
    'Day-to-day guest handling. Cannot adjust or reopen folios.'),

(5, 'Housekeeping Manager', JSON_ARRAY(
    'housekeeping.view','housekeeping.manage','housekeeping.assign','housekeeping.verify',
    'room.view','room.update','maintenance.view','maintenance.create','maintenance.assign',
    'minibar.post','laundry.view','laundry.manage','inventory.view','report.view'),
    'Allocates and inspects room attendant work.'),

(6, 'Room Attendant', JSON_ARRAY(
    'housekeeping.view','housekeeping.task','room.view','room.status',
    'minibar.post','maintenance.create'),
    'Mobile task list; updates room status and posts minibar.'),

(7, 'F&B Manager', JSON_ARRAY(
    'fb.view','fb.manage','menu.manage','pos.order','pos.discount','pos.void',
    'pos.settle','kds.view','kds.action','inventory.view','inventory.manage',
    'inventory.issue','event.view','report.view'),
    'Owns outlets, menus and F&B stock. May discount and void.'),

(8, 'F&B Server', JSON_ARRAY(
    'fb.view','pos.order','pos.settle','kds.view','room.view','folio.view'),
    'Takes and settles orders. No discounts, no voids.'),

(9, 'Head Chef', JSON_ARRAY(
    'kds.view','kds.action','kds.expo','menu.view','inventory.view','inventory.issue',
    'fb.view','report.view'),
    'Kitchen throughput and station management.'),

(10, 'Kitchen Staff', JSON_ARRAY('kds.view','kds.action'),
    'Station terminal only: start, ready and bump tickets.'),

(11, 'Accountant', JSON_ARRAY(
    'folio.view','folio.post','folio.payment','folio.adjust','payment.process',
    'audit.view','audit.run','report.view','report.financial'),
    'Financial control and revenue reconciliation.'),

(12, 'Night Auditor', JSON_ARRAY(
    'audit.view','audit.run','folio.view','folio.post','reservation.view',
    'reservation.checkout','room.view','report.view'),
    'Runs end-of-day close and rolls the business date.'),

(13, 'Events Coordinator', JSON_ARRAY(
    'event.view','event.manage','beo.view','beo.manage','venue.view','venue.manage',
    'guest.view','guest.manage','folio.view','report.view'),
    'Conference and banqueting bookings, BEOs and deposits.'),

(14, 'Storekeeper', JSON_ARRAY(
    'inventory.view','inventory.manage','inventory.issue','inventory.count',
    'purchase.view','purchase.create','purchase.receive','report.view'),
    'Goods receiving, issues and stock counts.');


-- ============================================================================
-- 2. F&B OUTLETS
--
-- Declared before users because users.outlet_id references them.
-- ============================================================================

INSERT INTO fb_outlets (id, name, code, outlet_type, opening_time, closing_time,
                        tax_rate, service_charge_percent) VALUES
(1, 'Garden Restaurant', 'REST',   'RESTAURANT',   '06:30:00', '22:00:00', 16.00, 0.00),
(2, 'Lobby Cafe',        'CAFE',   'CAFE',         '07:00:00', '20:00:00', 16.00, 0.00),
(3, 'Terrace Bar',       'BAR',    'BAR',          '11:00:00', '23:00:00', 16.00, 0.00),
(4, 'Room Service',      'RMSVC',  'ROOM_SERVICE', '06:00:00', '23:00:00', 16.00, 5.00);


-- ============================================================================
-- 3. USERS
--
-- No account here can be signed in to. Each password_hash is Argon2id over a
-- random secret that was generated, hashed and discarded, so it corresponds to
-- no password anyone holds -- including whoever wrote this file.
--
-- This file used to carry hashes of documented development passwords, which
-- made every one of them a published credential the moment the repository went
-- public. Rotating them would have achieved nothing while the replacements
-- lived here too, so the seed stopped shipping usable credentials instead.
--
-- Assign real passwords after importing:
--
--     php tools/set-password.php --all --random
--     php tools/set-password.php --all --random --sql   # for phpMyAdmin
--
-- A real hash rather than a sentinel like '!' so that verification takes the
-- same time for a locked account as for a live one; a fast rejection would
-- distinguish the two and enumerate which accounts are configured.
--
-- pin_hash is NULL throughout. A PIN is a full credential -- /api/auth/pin
-- issues the same token pair as a password login -- and a six-digit secret
-- should be turned on deliberately, per account, not seeded:
--
--     php tools/set-password.php admin --random --pin=random
--
-- User 1 (system) is the account the night audit posts under; the night-audit
-- procedures take the posting user as a parameter but default to this row.
-- ============================================================================

INSERT INTO users (id, username, password_hash, full_name, email, role_id, department, outlet_id, pin_hash) VALUES
(1, 'admin',
 '$argon2id$v=19$m=65536,t=4,p=1$TUdVa1pUR0JKZjcxOGwxWA$WUYjjKzCtfbyyihsBl+sNnJArlRgjlwN39IDnC9BmCQ',
 'System Administrator', 'it@protechconcepts.co.ke', 1, 'IT', NULL, NULL),

(2, 'fdesk',
 '$argon2id$v=19$m=65536,t=4,p=1$TU1jR3Z3Zll5Vm91b3lQMg$Cp62fxdTUoE5pElgmsfrcFdLcDJpeQg7sKl9lNlt7kI',
 'Grace Wanjiru', 'frontdesk@protechconcepts.co.ke', 4, 'FRONT_OFFICE', NULL, NULL),

(3, 'fbmgr',
 '$argon2id$v=19$m=65536,t=4,p=1$M1d0akZWbmpzeVBWVFJ4SQ$W5m1wvdNX78SUqLGsuKcYwk2tiLYbUQ1MOrbQ6SRKHI',
 'Daniel Kimani', NULL, 7, 'F&B', 1, NULL),

(4, 'chef',
 '$argon2id$v=19$m=65536,t=4,p=1$eWtjay51Sy5uaXd2SlJXOQ$Mc4EmjMy66fSxj5/6jHW4WO06dNIE8RN7UM9RnW6iKY',
 'Peter Otieno', NULL, 9, 'F&B', 1, NULL),

(5, 'server',
 '$argon2id$v=19$m=65536,t=4,p=1$UGlBNVh4clc3RTNCQzhkMw$XKfxpfeYJNQ5vJ8FfSWVBCp77RDg8D+WqCuCYaEVh7Y',
 'Mary Achieng', NULL, 8, 'F&B', 1, NULL),

(6, 'hk',
 '$argon2id$v=19$m=65536,t=4,p=1$dFZLYXM3WHNyRC94bkdKbw$nq3ZLiNTCtLgnfLX8nfnFUvI2k7UlKTMZdcgfkTkuNU',
 'Esther Njeri', NULL, 5, 'HOUSEKEEPING', NULL, NULL),

(7, 'audit',
 '$argon2id$v=19$m=65536,t=4,p=1$YVNOQTFpV1lDcW5nbEtWUg$2NBa6gRjUMPT7LP52tP87fL8idbsEd2Dm8wbr61tU5k',
 'Joseph Mwangi', NULL, 12, 'ACCOUNTING', NULL, NULL);


-- ============================================================================
-- 4. SYSTEM CONFIGURATION
--
-- business_date is the property's operating date and is advanced only by the
-- night audit — never by the wall clock. Everything date-sensitive reads it.
-- ============================================================================

INSERT INTO system_config (config_key, config_value, description) VALUES
-- The address, phone and email below are sample values. They appear on
-- folios, invoices and receipts, so set them in Admin -> Settings before
-- issuing anything to a real guest.
('property_name',        'Hotel Protech',           'Trading name on documents and receipts'),
('property_code',        'HTLPRO',                  'Short code for references'),
('property_address',     'Nairobi, Kenya',          'Postal/physical address'),
('property_phone',       '+254 700 000 000',        'Reception direct line'),
('property_email',       'reservations@protechconcepts.co.ke', 'Guest-facing email'),
('property_website',     'www.protechconcepts.co.ke', 'Website'),
('property_currency',    'KES',                     'ISO currency code'),
('currency_symbol',      'KSh',                     'Symbol used in the UI'),
('tax_rate',             '16.00',                   'Kenyan VAT percentage applied to room and F&B'),
('tax_label',            'VAT',                     'Tax name shown on folios and bills'),
('service_charge_rate',  '0.00',                    'Property-wide service charge percentage'),
('business_date',        CAST(CURDATE() AS CHAR),   'Current operating date; advanced by night audit only'),
('check_in_time',        '12:00',                   'Standard arrival time'),
('check_out_time',       '10:00',                   'Standard departure time'),
('early_checkin_fee',    '0.00',                    'Charge for arrival before check_in_time'),
('late_checkout_fee',    '0.00',                    'Charge for departure after check_out_time'),
('no_show_charge_nights','1',                       'Nights charged when a guest fails to arrive'),
('overbooking_percent',  '0',                       'Percentage above physical inventory that may be sold'),
('reservation_prefix',   'RES',                     'Reservation code prefix'),
('folio_prefix',         'FOL',                     'Folio number prefix'),
('order_prefix',         'ORD',                     'F&B order number prefix'),
('invoice_footer',       'Your Stay. Our Priority.','Line printed at the foot of guest bills');


-- ============================================================================
-- 5. PROPERTY LAYOUT — BUILDINGS, FLOORS, ROOM TYPES, ROOMS
-- ============================================================================

INSERT INTO buildings (id, name, code, address) VALUES
(1, 'Main Wing',  'MW', 'Musa Gitau Road, New Lavington, Nairobi'),
(2, 'Garden Wing','GW', 'Musa Gitau Road, New Lavington, Nairobi');

INSERT INTO floors (id, building_id, floor_number, name) VALUES
(1, 1, 0, 'Ground Floor'),
(2, 1, 1, 'First Floor'),
(3, 1, 2, 'Second Floor'),
(4, 2, 0, 'Garden Level'),
(5, 2, 1, 'Garden Upper');

INSERT INTO room_types (id, code, name, base_capacity, max_capacity, size_sqm, description, amenities, base_rate) VALUES
(1, 'SGL', 'Single Room', 1, 1, 16.00,
   'Compact single with work desk. Ideal for the solo business traveller.',
   JSON_ARRAY('wifi','desk','ensuite','tv'), 4500.00),

(2, 'DBL', 'Double Room', 2, 2, 22.00,
   'Double bed, seating corner and ensuite bathroom.',
   JSON_ARRAY('wifi','desk','ensuite','tv','kettle'), 6500.00),

(3, 'TWN', 'Twin Room', 2, 2, 24.00,
   'Two single beds. Popular for colleagues travelling together.',
   JSON_ARRAY('wifi','desk','ensuite','tv','kettle'), 6800.00),

(4, 'DLX', 'Deluxe Room', 2, 3, 30.00,
   'Larger room with lounge chair, garden view and minibar.',
   JSON_ARRAY('wifi','desk','ensuite','tv','kettle','minibar','garden_view'), 9000.00),

(5, 'STE', 'Executive Suite', 2, 4, 42.00,
   'Separate sitting room, dining table and full minibar.',
   JSON_ARRAY('wifi','desk','ensuite','tv','kettle','minibar','lounge','garden_view'), 14000.00);

-- 34 keys. Numbering is floor-prefixed: 1xx first floor, 2xx second, G1x garden.
INSERT INTO rooms (room_number, room_type_id, floor_id, wing, status, housekeeping_status) VALUES
-- Ground floor, Main Wing — singles and doubles
('001', 1, 1, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('002', 1, 1, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('003', 2, 1, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('004', 2, 1, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('005', 3, 1, 'Main',   'VACANT_CLEAN', 'CLEAN'),
-- First floor, Main Wing
('101', 1, 2, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('102', 1, 2, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('103', 2, 2, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('104', 2, 2, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('105', 2, 2, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('106', 3, 2, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('107', 3, 2, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('108', 4, 2, 'Main',   'VACANT_CLEAN', 'CLEAN'),
-- Second floor, Main Wing
('201', 2, 3, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('202', 2, 3, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('203', 2, 3, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('204', 3, 3, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('205', 3, 3, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('206', 4, 3, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('207', 4, 3, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('208', 5, 3, 'Main',   'VACANT_CLEAN', 'CLEAN'),
('209', 5, 3, 'Main',   'VACANT_CLEAN', 'CLEAN'),
-- Garden Wing, ground
('G01', 2, 4, 'Garden', 'VACANT_CLEAN', 'CLEAN'),
('G02', 2, 4, 'Garden', 'VACANT_CLEAN', 'CLEAN'),
('G03', 3, 4, 'Garden', 'VACANT_CLEAN', 'CLEAN'),
('G04', 4, 4, 'Garden', 'VACANT_CLEAN', 'CLEAN'),
('G05', 4, 4, 'Garden', 'VACANT_CLEAN', 'CLEAN'),
-- Garden Wing, upper
('G11', 2, 5, 'Garden', 'VACANT_CLEAN', 'CLEAN'),
('G12', 2, 5, 'Garden', 'VACANT_CLEAN', 'CLEAN'),
('G13', 3, 5, 'Garden', 'VACANT_CLEAN', 'CLEAN'),
('G14', 4, 5, 'Garden', 'VACANT_CLEAN', 'CLEAN'),
('G15', 5, 5, 'Garden', 'VACANT_CLEAN', 'CLEAN'),
-- Held out of inventory
('106A', 1, 2, 'Main',  'OOO',          'DIRTY'),
('G06',  2, 4, 'Garden','MAINTENANCE',  'DIRTY');

-- Adjoining pairs, set after insert so both rows exist.
UPDATE rooms a JOIN rooms b ON b.room_number = '105'
   SET a.adjoining_room_id = b.id WHERE a.room_number = '104';
UPDATE rooms a JOIN rooms b ON b.room_number = '104'
   SET a.adjoining_room_id = b.id WHERE a.room_number = '105';
UPDATE rooms a JOIN rooms b ON b.room_number = '209'
   SET a.adjoining_room_id = b.id WHERE a.room_number = '208';
UPDATE rooms a JOIN rooms b ON b.room_number = '208'
   SET a.adjoining_room_id = b.id WHERE a.room_number = '209';


-- ============================================================================
-- 6. RATE PLANS
--
-- RACK is the published rate. CORP and NGO derive from it, so a single RACK
-- change repositions the whole structure.
-- ============================================================================

INSERT INTO rate_plans (id, room_type_id, code, name, base_rate, derivation_type,
                        parent_rate_plan_id, derivation_value, min_stay, is_active) VALUES
-- Published rack rates
(1, 1, 'RACK-SGL', 'Rack — Single',          4500.00,  'FIXED', NULL, NULL, 1, TRUE),
(2, 2, 'RACK-DBL', 'Rack — Double',          6500.00,  'FIXED', NULL, NULL, 1, TRUE),
(3, 3, 'RACK-TWN', 'Rack — Twin',            6800.00,  'FIXED', NULL, NULL, 1, TRUE),
(4, 4, 'RACK-DLX', 'Rack — Deluxe',          9000.00,  'FIXED', NULL, NULL, 1, TRUE),
(5, 5, 'RACK-STE', 'Rack — Suite',          14000.00,  'FIXED', NULL, NULL, 1, TRUE),
-- Corporate: 15% off rack
(6, 1, 'CORP-SGL', 'Corporate — Single',        0.00, 'PERCENT', 1, -15.00, 1, TRUE),
(7, 2, 'CORP-DBL', 'Corporate — Double',        0.00, 'PERCENT', 2, -15.00, 1, TRUE),
(8, 4, 'CORP-DLX', 'Corporate — Deluxe',        0.00, 'PERCENT', 4, -15.00, 1, TRUE),
-- NGOs and member organisations: 25% off rack, two-night minimum
(9,  2, 'NGO-DBL', 'NGO / Member — Double',     0.00, 'PERCENT', 2, -25.00, 2, TRUE),
(10, 3, 'NGO-TWN', 'NGO / Member — Twin',       0.00, 'PERCENT', 3, -25.00, 2, TRUE),
-- Long stay: flat reduction, seven-night minimum
(11, 2, 'LONG-DBL','Long Stay — Double',        0.00, 'LINKED',  2, -1500.00, 7, TRUE),
(12, 1, 'LONG-SGL','Long Stay — Single',        0.00, 'LINKED',  1, -1000.00, 7, TRUE);


-- ============================================================================
-- 7. AVAILABILITY — open the next 120 nights
--
-- Generated from a recursive CTE rather than 120 literal rows per type.
-- The night audit maintains this going forward.
-- ============================================================================

INSERT INTO availability_controls (room_type_id, control_date, total_rooms, sold_rooms)
WITH RECURSIVE dates (d) AS (
    SELECT CURDATE()
    UNION ALL
    SELECT d + INTERVAL 1 DAY FROM dates WHERE d < CURDATE() + INTERVAL 119 DAY
)
SELECT
    rt.id,
    dates.d,
    (SELECT COUNT(*) FROM rooms r
      WHERE r.room_type_id = rt.id
        AND r.is_active = TRUE
        AND r.status NOT IN ('OOO','MAINTENANCE')),
    0
FROM room_types rt
CROSS JOIN dates
WHERE rt.is_active = TRUE;


-- ============================================================================
-- 8. KITCHEN STATIONS
--
-- EXPO is the pass. It consolidates the other stations and owns no items.
-- ============================================================================

INSERT INTO kds_stations (id, name, code, station_type, display_order,
                          target_minutes, warning_minutes, critical_minutes) VALUES
(1, 'Hot Kitchen',  'HOT_KITCHEN',  'PREP', 1, 15, 20, 30),
(2, 'Cold Kitchen', 'COLD_KITCHEN', 'PREP', 2, 10, 14, 20),
(3, 'Pastry',       'PASTRY',       'PREP', 3, 12, 18, 25),
(4, 'Bar',          'BAR',          'PREP', 4,  5,  8, 12),
(5, 'Expo',         'EXPO',         'EXPO', 5,  3,  5,  8);


-- ============================================================================
-- 9. ALLERGY KEYWORDS
--
-- Matched case-insensitively against special_instructions when an order is
-- sent. A CRITICAL hit escalates the ticket to ALLERGY priority.
-- ============================================================================

INSERT INTO allergy_keywords (keyword, severity) VALUES
('allergy',    'CRITICAL'),
('allergic',   'CRITICAL'),
('anaphyla',   'CRITICAL'),
('nut',        'CRITICAL'),
('peanut',     'CRITICAL'),
('cashew',     'CRITICAL'),
('shellfish',  'CRITICAL'),
('shrimp',     'CRITICAL'),
('prawn',      'CRITICAL'),
('crab',       'CRITICAL'),
('gluten',     'HIGH'),
('celiac',     'HIGH'),
('coeliac',    'HIGH'),
('wheat',      'HIGH'),
('dairy',      'HIGH'),
('lactose',    'HIGH'),
('milk',       'HIGH'),
('egg',        'HIGH'),
('soy',        'HIGH'),
('sesame',     'HIGH'),
('fish',       'HIGH'),
('intolerant', 'HIGH');


-- ============================================================================
-- 10. MENU
-- ============================================================================

INSERT INTO menu_categories (id, name, outlet_id, display_order, colour) VALUES
(1,  'Breakfast',      1, 1, '#F5A03C'),
(2,  'Starters',       1, 2, '#1B3A5C'),
(3,  'Main Courses',   1, 3, '#1B3A5C'),
(4,  'Grills',         1, 4, '#8B4513'),
(5,  'Vegetarian',     1, 5, '#2E7D32'),
(6,  'Desserts',       1, 6, '#C2185B'),
(7,  'Hot Drinks',     2, 7, '#6D4C41'),
(8,  'Cold Drinks',    2, 8, '#0288D1'),
(9,  'Snacks',         2, 9, '#F5A03C'),
(10, 'Beers & Ciders', 3, 10, '#F9A825'),
(11, 'Wines',          3, 11, '#7B1FA2'),
(12, 'Spirits',        3, 12, '#455A64'),
(13, 'Soft Drinks',    3, 13, '#0288D1');

INSERT INTO menu_items (outlet_id, category_id, code, name, description, price, cost_price, course, display_order) VALUES
-- Breakfast (Garden Restaurant)
(1, 1, 'BF01', 'Full English Breakfast', 'Eggs, sausage, bacon, baked beans, grilled tomato, toast', 950.00, 380.00, 'MAIN', 1),
(1, 1, 'BF02', 'Continental Breakfast',  'Pastries, fresh fruit, yoghurt, juice and coffee',           750.00, 260.00, 'MAIN', 2),
(1, 1, 'BF03', 'Spanish Omelette',       'Three-egg omelette with peppers, onion and potato',          650.00, 210.00, 'MAIN', 3),
(1, 1, 'BF04', 'Fruit Platter',          'Seasonal Kenyan fruit, generously cut',                      450.00, 160.00, 'STARTER', 4),
(1, 1, 'BF05', 'Uji / Porridge',         'Traditional millet porridge served hot',                     250.00,  70.00, 'STARTER', 5),
-- Starters
(1, 2, 'ST01', 'Sweet Corn Soup',        'Creamed sweet corn with coriander',                          420.00, 130.00, 'STARTER', 1),
(1, 2, 'ST02', 'Tomato Basil Soup',      'Roast tomato, basil, croutons',                              420.00, 120.00, 'STARTER', 2),
(1, 2, 'ST03', 'Chicken Wings',          'Six wings, peri-peri or barbecue glaze',                     680.00, 260.00, 'STARTER', 3),
(1, 2, 'ST04', 'Samosas (3 pcs)',        'Beef or vegetable, tamarind chutney',                        380.00, 110.00, 'STARTER', 4),
(1, 2, 'ST05', 'Garden Salad',           'Mixed leaves, cucumber, tomato, house dressing',             450.00, 140.00, 'STARTER', 5),
-- Mains
(1, 3, 'MC01', 'Grilled Tilapia',        'Whole tilapia, kachumbari, ugali or chips',                 1250.00, 520.00, 'MAIN', 1),
(1, 3, 'MC02', 'Chicken Curry',          'Coconut chicken curry with steamed rice',                   1050.00, 400.00, 'MAIN', 2),
(1, 3, 'MC03', 'Beef Stew',              'Slow-braised beef, seasonal greens, ugali',                  980.00, 380.00, 'MAIN', 3),
(1, 3, 'MC04', 'Fish and Chips',         'Battered fillet, hand-cut chips, tartare',                  1100.00, 430.00, 'MAIN', 4),
(1, 3, 'MC05', 'Pilau with Beef',        'Spiced rice, tender beef, kachumbari',                       950.00, 350.00, 'MAIN', 5),
-- Grills
(1, 4, 'GR01', 'Beef Steak (300g)',      'Sirloin, pepper sauce, vegetables, chips',                  1850.00, 760.00, 'MAIN', 1),
(1, 4, 'GR02', 'Half Chicken',           'Marinated and charcoal grilled',                            1350.00, 520.00, 'MAIN', 2),
(1, 4, 'GR03', 'Nyama Choma (500g)',     'Grilled goat, kachumbari and ugali',                        1650.00, 700.00, 'MAIN', 3),
(1, 4, 'GR04', 'Mixed Grill Platter',    'Beef, chicken, sausage — serves two',                       2900.00,1250.00, 'MAIN', 4),
-- Vegetarian
(1, 5, 'VG01', 'Vegetable Biryani',      'Spiced rice with seasonal vegetables',                       780.00, 240.00, 'MAIN', 1),
(1, 5, 'VG02', 'Githeri Special',        'Maize and beans with vegetables and avocado',                620.00, 180.00, 'MAIN', 2),
(1, 5, 'VG03', 'Paneer Masala',          'Cottage cheese in tomato gravy, chapati',                    850.00, 300.00, 'MAIN', 3),
-- Desserts
(1, 6, 'DS01', 'Chocolate Fudge Cake',   'Warm, with vanilla ice cream',                               480.00, 150.00, 'DESSERT', 1),
(1, 6, 'DS02', 'Fruit Salad & Ice Cream','Seasonal fruit, two scoops',                                 420.00, 130.00, 'DESSERT', 2),
(1, 6, 'DS03', 'Creme Caramel',          'Classic baked custard',                                      450.00, 140.00, 'DESSERT', 3),
-- Cafe hot drinks
(2, 7, 'HD01', 'Kenyan Coffee',          'Single-origin AA, filter or press',                          280.00,  70.00, 'BEVERAGE', 1),
(2, 7, 'HD02', 'Cappuccino',             NULL,                                                         320.00,  90.00, 'BEVERAGE', 2),
(2, 7, 'HD03', 'Latte',                  NULL,                                                         320.00,  90.00, 'BEVERAGE', 3),
(2, 7, 'HD04', 'Kenyan Tea',             'Loose leaf, milk or black',                                  200.00,  45.00, 'BEVERAGE', 4),
(2, 7, 'HD05', 'Masala Chai',            'Spiced milk tea',                                            250.00,  60.00, 'BEVERAGE', 5),
(2, 7, 'HD06', 'Hot Chocolate',          NULL,                                                         300.00,  85.00, 'BEVERAGE', 6),
-- Cafe cold drinks
(2, 8, 'CD01', 'Fresh Passion Juice',    'Pressed to order',                                           300.00,  90.00, 'BEVERAGE', 1),
(2, 8, 'CD02', 'Fresh Mango Juice',      'Pressed to order',                                           300.00,  95.00, 'BEVERAGE', 2),
(2, 8, 'CD03', 'Iced Coffee',            NULL,                                                         350.00, 100.00, 'BEVERAGE', 3),
(2, 8, 'CD04', 'Dawa',                   'Honey, lemon and ginger',                                    280.00,  70.00, 'BEVERAGE', 4),
-- Cafe snacks
(2, 9, 'SN01', 'Beef Samosa',            NULL,                                                         130.00,  40.00, 'STARTER', 1),
(2, 9, 'SN02', 'Sausage Roll',           NULL,                                                         160.00,  50.00, 'STARTER', 2),
(2, 9, 'SN03', 'Mandazi (2 pcs)',        NULL,                                                         120.00,  35.00, 'STARTER', 3),
(2, 9, 'SN04', 'Club Sandwich',          'Chicken, bacon, egg, chips',                                 780.00, 280.00, 'MAIN', 4),
-- Bar
(3, 10, 'BR01', 'Tusker Lager',          '500ml',                                                      350.00, 160.00, 'BEVERAGE', 1),
(3, 10, 'BR02', 'White Cap',             '500ml',                                                      350.00, 160.00, 'BEVERAGE', 2),
(3, 10, 'BR03', 'Guinness',              '500ml',                                                      400.00, 190.00, 'BEVERAGE', 3),
(3, 10, 'BR04', 'Savanna Dry Cider',     '330ml',                                                      420.00, 200.00, 'BEVERAGE', 4),
(3, 11, 'WN01', 'House Red (glass)',     NULL,                                                         550.00, 220.00, 'BEVERAGE', 1),
(3, 11, 'WN02', 'House White (glass)',   NULL,                                                         550.00, 220.00, 'BEVERAGE', 2),
(3, 11, 'WN03', 'House Red (bottle)',    NULL,                                                        2600.00,1100.00, 'BEVERAGE', 3),
(3, 12, 'SP01', 'Kenya Cane (shot)',     NULL,                                                         280.00, 110.00, 'BEVERAGE', 1),
(3, 12, 'SP02', 'Gin & Tonic',           NULL,                                                         520.00, 190.00, 'BEVERAGE', 2),
(3, 12, 'SP03', 'Whisky (shot)',         'House blend',                                                 480.00, 200.00, 'BEVERAGE', 3),
(3, 13, 'SD01', 'Soda (300ml)',          'Coke, Fanta or Sprite',                                      150.00,  55.00, 'BEVERAGE', 1),
(3, 13, 'SD02', 'Bottled Water (500ml)', NULL,                                                         120.00,  40.00, 'BEVERAGE', 2),
(3, 13, 'SD03', 'Tonic Water',           NULL,                                                         180.00,  65.00, 'BEVERAGE', 3);

-- Route each item to the station that cooks it. Without these rows an order
-- has nowhere to fire, so KitchenRoutingService treats a missing mapping as a
-- configuration error rather than silently dropping the item.
INSERT INTO menu_item_stations (menu_item_id, station_id, is_primary)
SELECT mi.id,
       CASE
           WHEN mc.name IN ('Hot Drinks')                          THEN 4  -- Bar makes coffee
           WHEN mc.name IN ('Beers & Ciders','Wines','Spirits',
                            'Soft Drinks','Cold Drinks')           THEN 4  -- Bar
           WHEN mc.name IN ('Desserts')                            THEN 3  -- Pastry
           WHEN mc.name IN ('Starters','Vegetarian')
                AND mi.course = 'STARTER'                          THEN 2  -- Cold line
           WHEN mc.name IN ('Snacks')                              THEN 2
           ELSE 1                                                          -- Hot Kitchen
       END,
       TRUE
FROM menu_items mi
JOIN menu_categories mc ON mc.id = mi.category_id;

-- Soups and wings are plated hot even though they sit in Starters.
UPDATE menu_item_stations mis
JOIN menu_items mi ON mi.id = mis.menu_item_id
SET mis.station_id = 1
WHERE mi.code IN ('ST01','ST02','ST03','SN02','SN04');


-- ============================================================================
-- 11. INVENTORY
-- ============================================================================

INSERT INTO inventory_categories (id, name, parent_id) VALUES
(1, 'Food',           NULL),
(2, 'Beverage',       NULL),
(3, 'Housekeeping',   NULL),
(4, 'Meat & Poultry', 1),
(5, 'Fish',           1),
(6, 'Dry Goods',      1),
(7, 'Fresh Produce',  1),
(8, 'Dairy',          1),
(9, 'Beer',           2),
(10,'Wine & Spirits', 2),
(11,'Soft Drinks',    2),
(12,'Linen',          3),
(13,'Cleaning',       3),
(14,'Guest Amenities',3);

INSERT INTO inventory_locations (id, name, location_type, outlet_id) VALUES
(1, 'Main Store',    'STORE',      NULL),
(2, 'Kitchen',       'DEPARTMENT', NULL),
(3, 'Terrace Bar',   'OUTLET',     3),
(4, 'Lobby Cafe',    'OUTLET',     2),
(5, 'Housekeeping',  'DEPARTMENT', NULL),
(6, 'Laundry',       'DEPARTMENT', NULL);

INSERT INTO inventory_items (id, sku, name, category_id, uom_purchase, uom_consumption,
                             conversion_factor, reorder_level, reorder_qty, avg_cost, sale_price) VALUES
-- Food
(1,  'FD-BEEF-01',  'Beef, stewing',           4, 'kg',   'kg',    1,      20.00,  40.00, 620.0000, NULL),
(2,  'FD-BEEF-02',  'Beef sirloin',            4, 'kg',   'kg',    1,      10.00,  20.00, 980.0000, NULL),
(3,  'FD-CHKN-01',  'Chicken, whole',          4, 'kg',   'kg',    1,      25.00,  50.00, 420.0000, NULL),
(4,  'FD-GOAT-01',  'Goat meat',               4, 'kg',   'kg',    1,      15.00,  30.00, 720.0000, NULL),
(5,  'FD-TILP-01',  'Tilapia, whole',          5, 'kg',   'kg',    1,      12.00,  25.00, 550.0000, NULL),
(6,  'FD-RICE-01',  'Rice, pishori',           6, 'bag',  'kg',   25,       2.00,   4.00,3800.0000, NULL),
(7,  'FD-MAIZ-01',  'Maize flour',             6, 'bale', 'kg',   12,       3.00,   6.00,1560.0000, NULL),
(8,  'FD-OIL-01',   'Cooking oil',             6, 'jerry','litre', 20,      2.00,   4.00,3400.0000, NULL),
(9,  'FD-TOMA-01',  'Tomatoes',                7, 'crate','kg',   64,       1.00,   3.00,3200.0000, NULL),
(10, 'FD-ONIO-01',  'Onions',                  7, 'net',  'kg',   13,       2.00,   4.00, 910.0000, NULL),
(11, 'FD-POTA-01',  'Potatoes',                7, 'bag',  'kg',   50,       1.00,   2.00,2750.0000, NULL),
(12, 'FD-MILK-01',  'Fresh milk',              8, 'crate','litre', 12,      4.00,   8.00, 720.0000, NULL),
(13, 'FD-EGGS-01',  'Eggs',                    8, 'tray', 'piece', 30,      5.00,  10.00, 480.0000, NULL),
-- Beverage; minibar lines carry a sale_price so housekeeping can post them
(14, 'BV-TUSK-01',  'Tusker Lager 500ml',      9, 'crate','bottle', 24,     4.00,   8.00,3840.0000, 350.00),
(15, 'BV-WCAP-01',  'White Cap 500ml',         9, 'crate','bottle', 24,     3.00,   6.00,3840.0000, 350.00),
(16, 'BV-GUIN-01',  'Guinness 500ml',          9, 'crate','bottle', 24,     2.00,   4.00,4560.0000, 400.00),
(17, 'BV-SAVA-01',  'Savanna Dry 330ml',       9, 'crate','bottle', 24,     2.00,   4.00,4800.0000, 420.00),
(18, 'BV-WINE-01',  'House Red 750ml',        10, 'case', 'bottle',  6,     2.00,   4.00,6600.0000,2600.00),
(19, 'BV-WINE-02',  'House White 750ml',      10, 'case', 'bottle',  6,     2.00,   4.00,6600.0000,2600.00),
(20, 'BV-KCAN-01',  'Kenya Cane 750ml',       10, 'case', 'bottle', 12,     1.00,   2.00,9600.0000, NULL),
(21, 'BV-SODA-01',  'Soda 300ml assorted',    11, 'crate','bottle', 24,     6.00,  12.00,1320.0000, 150.00),
(22, 'BV-WATR-01',  'Bottled water 500ml',    11, 'pack', 'bottle', 24,     8.00,  16.00, 720.0000, 120.00),
(23, 'BV-COFF-01',  'Coffee beans AA',         2, 'kg',   'gram', 1000,     2.00,   5.00,1800.0000, NULL),
(24, 'BV-TEA-01',   'Tea leaves',              2, 'kg',   'gram', 1000,     2.00,   4.00, 950.0000, NULL),
-- Housekeeping
(25, 'HK-SHET-01',  'Bed sheet, double',      12, 'piece','piece',   1,    20.00,  40.00,1250.0000, NULL),
(26, 'HK-TOWL-01',  'Bath towel',             12, 'piece','piece',   1,    30.00,  60.00, 680.0000, NULL),
(27, 'HK-TOWL-02',  'Hand towel',             12, 'piece','piece',   1,    30.00,  60.00, 320.0000, NULL),
(28, 'HK-SOAP-01',  'Guest soap 25g',         14, 'carton','piece', 100,    3.00,   6.00,1500.0000, NULL),
(29, 'HK-SHMP-01',  'Shampoo sachet',         14, 'carton','piece', 200,    2.00,   4.00,2400.0000, NULL),
(30, 'HK-TISS-01',  'Toilet tissue',          14, 'bale', 'roll',   48,     4.00,   8.00,1680.0000, NULL),
(31, 'HK-DTGT-01',  'Laundry detergent',      13, 'drum', 'litre',   20,    1.00,   2.00,4200.0000, NULL),
(32, 'HK-DSNF-01',  'Surface disinfectant',   13, 'jerry','litre',    5,    3.00,   6.00,1450.0000, NULL);

-- Opening stock. Deliberately leaves several lines under reorder_level so the
-- low-stock view has something to report on a fresh install.
INSERT INTO stock_levels (item_id, location_id, qty_on_hand, last_counted)
SELECT id, 1,
       CASE WHEN id % 7 = 0 THEN reorder_level - 1 ELSE reorder_level * 3 END,
       CURDATE()
FROM inventory_items;

-- Bar and kitchen working stock
INSERT INTO stock_levels (item_id, location_id, qty_on_hand, last_counted) VALUES
(14, 3, 48.00, CURDATE()), (15, 3, 36.00, CURDATE()), (16, 3, 24.00, CURDATE()),
(17, 3, 24.00, CURDATE()), (18, 3,  8.00, CURDATE()), (19, 3,  8.00, CURDATE()),
(20, 3,  4.00, CURDATE()), (21, 3, 72.00, CURDATE()), (22, 3, 96.00, CURDATE()),
(23, 4,  4.00, CURDATE()), (24, 4,  3.00, CURDATE()), (22, 4, 48.00, CURDATE()),
(1,  2, 25.00, CURDATE()), (3,  2, 30.00, CURDATE()), (5,  2, 14.00, CURDATE()),
(6,  2, 40.00, CURDATE()), (9,  2, 18.00, CURDATE()), (13, 2, 90.00, CURDATE()),
(25, 5, 60.00, CURDATE()), (26, 5, 80.00, CURDATE()), (28, 5,120.00, CURDATE()),
(30, 5, 96.00, CURDATE()), (31, 6, 12.00, CURDATE()),
-- Minibar par held at Housekeeping. Without these rows the minibar posting
-- decrements a stock level that does not exist, so the drinks are charged to
-- the guest but never leave the books.
(14, 5, 24.00, CURDATE()), (16, 5, 12.00, CURDATE()), (17, 5, 12.00, CURDATE()),
(21, 5, 36.00, CURDATE()), (22, 5, 48.00, CURDATE()),
(18, 5,  6.00, CURDATE()), (19, 5,  6.00, CURDATE());

INSERT INTO vendors (id, name, contact_person, phone, email, payment_terms, kra_pin) VALUES
(1, 'Nairobi Fresh Produce Ltd', 'Alice Muthoni', '+254 722 114 550', 'sales@nairobifresh.co.ke', '30 days', 'P051234567A'),
(2, 'Kenya Breweries Distributor','James Kariuki', '+254 733 908 112', 'orders@kbdist.co.ke',      '14 days', 'P051987654B'),
(3, 'Highland Meats',             'Samuel Kipruto','+254 720 445 118', 'info@highlandmeats.co.ke', '30 days', 'P052233445C'),
(4, 'CleanPro Supplies',          'Faith Nduta',   '+254 711 226 337', 'faith@cleanpro.co.ke',     '45 days', 'P053344556D');


-- ============================================================================
-- 12. LAUNDRY PRICE LIST
-- ============================================================================

INSERT INTO laundry_items (item_name, item_type, service_type, price_guest, cost_operation, turnaround_hours) VALUES
('Shirt',            'GUEST_GARMENT', 'WASH_PRESS', 250.00,  70.00, 24),
('Trousers',         'GUEST_GARMENT', 'WASH_PRESS', 300.00,  85.00, 24),
('Suit, two-piece',  'GUEST_GARMENT', 'DRY_CLEAN',  850.00, 300.00, 48),
('Dress',            'GUEST_GARMENT', 'DRY_CLEAN',  650.00, 220.00, 48),
('Skirt',            'GUEST_GARMENT', 'WASH_PRESS', 280.00,  80.00, 24),
('Jacket',           'GUEST_GARMENT', 'DRY_CLEAN',  550.00, 190.00, 48),
('Socks, pair',      'GUEST_GARMENT', 'WASH_PRESS',  80.00,  20.00, 24),
('Shirt, press only','GUEST_GARMENT', 'IRON_ONLY',  120.00,  35.00, 12),
('Bed sheet',        'LINEN',         'WASH_PRESS',   0.00,  45.00, 24),
('Duvet cover',      'LINEN',         'WASH_PRESS',   0.00,  70.00, 24),
('Pillow case',      'LINEN',         'WASH_PRESS',   0.00,  18.00, 24),
('Bath towel',       'TOWEL',         'WASH_PRESS',   0.00,  30.00, 24),
('Hand towel',       'TOWEL',         'WASH_PRESS',   0.00,  18.00, 24),
('Table cloth',      'LINEN',         'WASH_PRESS',   0.00,  55.00, 24),
('Staff uniform',    'UNIFORM',       'WASH_PRESS',   0.00,  60.00, 24);


-- ============================================================================
-- 13. VENUES & CONFERENCE
-- ============================================================================

INSERT INTO venues (id, name, code, venue_type, area_sqm, ceiling_height_m,
                    capacity_theater, capacity_banquet, capacity_classroom, capacity_cocktail,
                    has_natural_light, has_av_built_in, hourly_rate, daily_rate) VALUES
(1, 'Ufalme Hall',       'UFALME', 'BALLROOM',     220.00, 4.50, 250, 180, 120, 300, TRUE,  TRUE,  8000.00,  55000.00),
(2, 'Amani Conference',  'AMANI',  'MEETING_ROOM',  95.00, 3.20, 100,  70,  60, 120, TRUE,  TRUE,  4500.00,  30000.00),
(3, 'Tumaini Room',      'TUMAIN', 'MEETING_ROOM',  55.00, 3.00,  50,  36,  30,  60, TRUE,  FALSE, 3000.00,  18000.00),
(4, 'Baraka Boardroom',  'BARAKA', 'BOARDROOM',     32.00, 3.00,  NULL, NULL, NULL, NULL, TRUE, TRUE, 2500.00, 15000.00),
(5, 'Garden Pavilion',   'GARDEN', 'OUTDOOR',      300.00, NULL,  200, 150, NULL, 250, TRUE,  FALSE, 6000.00,  40000.00);

INSERT INTO venue_layouts (venue_id, layout_name, capacity, setup_time_minutes, breakdown_time_minutes, floor_plan_config) VALUES
(1, 'Theatre',    250, 90, 60, JSON_OBJECT('rows', 25, 'seats_per_row', 10, 'stage', true, 'aisles', 2)),
(1, 'Banquet',    180,120, 90, JSON_OBJECT('tables', 18, 'chairs_per_table', 10, 'stage', true, 'dance_floor', true)),
(1, 'Classroom',  120,100, 70, JSON_OBJECT('tables', 30, 'chairs_per_table', 4, 'stage', true)),
(1, 'Cocktail',   300, 60, 45, JSON_OBJECT('high_tables', 20, 'bar_stations', 2, 'stage', false)),
(2, 'Theatre',    100, 60, 45, JSON_OBJECT('rows', 10, 'seats_per_row', 10, 'stage', true)),
(2, 'U-Shape',     40, 60, 40, JSON_OBJECT('tables', 10, 'open_end', true)),
(2, 'Classroom',   60, 60, 45, JSON_OBJECT('tables', 15, 'chairs_per_table', 4)),
(3, 'Theatre',     50, 45, 30, JSON_OBJECT('rows', 7, 'seats_per_row', 8)),
(3, 'U-Shape',     26, 45, 30, JSON_OBJECT('tables', 7, 'open_end', true)),
(3, 'Banquet',     36, 60, 45, JSON_OBJECT('tables', 4, 'chairs_per_table', 9)),
(4, 'Boardroom',   16, 20, 15, JSON_OBJECT('fixed_table', true, 'seats', 16)),
(5, 'Banquet',    150,150,120, JSON_OBJECT('tables', 15, 'chairs_per_table', 10, 'marquee', true)),
(5, 'Cocktail',   250, 90, 60, JSON_OBJECT('high_tables', 18, 'bar_stations', 3, 'marquee', true));

INSERT INTO venue_inventory (name, item_type, total_quantity, storage_location) VALUES
('Banquet chair',        'FURNITURE',    350, 'Store B'),
('Round table, 10 seat', 'FURNITURE',     40, 'Store B'),
('Trestle table',        'FURNITURE',     60, 'Store B'),
('Staging deck 2x1m',    'FURNITURE',     24, 'Store B'),
('Data projector',       'AV_EQUIPMENT',   6, 'AV Room'),
('Projection screen',    'AV_EQUIPMENT',   6, 'AV Room'),
('Wireless microphone',  'AV_EQUIPMENT',  12, 'AV Room'),
('Lectern',              'AV_EQUIPMENT',   4, 'AV Room'),
('PA speaker',           'AV_EQUIPMENT',   8, 'AV Room'),
('Flipchart stand',      'AV_EQUIPMENT',  10, 'AV Room'),
('Table linen, white',   'LINEN',        120, 'Linen Store'),
('Chair cover',          'LINEN',        300, 'Linen Store'),
('Stage skirting',       'DECORATION',    20, 'Store B'),
('Floral centrepiece',   'DECORATION',    40, 'Store B');


-- ============================================================================
-- 14. ITIMS PLACEHOLDER
--
-- Inactive by design: the row exists so the admin screen has something to
-- edit, but no submissions are attempted until real credentials are supplied
-- and is_active is set.
-- ============================================================================

INSERT INTO itims_config (api_endpoint, auth_type, property_code, is_active) VALUES
('https://itims.tourism.go.ke/api/v1', 'API_KEY', 'HTLPRO', FALSE);
