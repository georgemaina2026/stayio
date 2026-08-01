-- ============================================================================
-- STAYIO — demo in-house guests
--
-- Optional. Run after 02_seed.sql to put three guests in house so the front
-- desk, the folio ledger and the POS room-charge flow have something real to
-- work against on a fresh install.
--
--     mysql stayio < sql/03_demo_inhouse.sql
--
-- Re-runnable: it removes anything it created previously first, matching on the
-- DEMO- reservation code prefix.
-- ============================================================================

SET NAMES utf8mb4;

-- --------------------------------------------------------------------------
-- Align the business date with today.
--
-- The business date is the property's operating date and in normal running is
-- advanced ONLY by the night audit — never from the wall clock. That is
-- deliberate: a bar tab rung up at 01:00 belongs to the previous trading day.
--
-- The consequence is that on a database seeded days ago, everything
-- date-sensitive still reads the seeded date, and the guests created below —
-- whose dates are relative to today — would not appear as in house at all.
--
-- Setting it here is a demo convenience so the sample data lines up. Do not do
-- this on a live property; run the night audit instead.
-- --------------------------------------------------------------------------
UPDATE system_config SET config_value = CAST(CURDATE() AS CHAR)
 WHERE config_key = 'business_date';

-- Clear a previous run. Children first; folio_transactions has no cascade
-- because the ledger must never be deleted by accident.
DELETE ft FROM folio_transactions ft
  JOIN folios f      ON f.id = ft.folio_id
  JOIN reservations r ON r.id = f.reservation_id
 WHERE r.reservation_code LIKE 'DEMO-%';

DELETE f FROM folios f
  JOIN reservations r ON r.id = f.reservation_id
 WHERE r.reservation_code LIKE 'DEMO-%';

DELETE rr FROM reservation_rooms rr
  JOIN reservations r ON r.id = rr.reservation_id
 WHERE r.reservation_code LIKE 'DEMO-%';

-- Release rooms held by a previous run before the reservations go.
UPDATE rooms SET status = 'VACANT_CLEAN', housekeeping_status = 'CLEAN'
 WHERE room_number IN ('103', '206', 'G04');

DELETE FROM reservations WHERE reservation_code LIKE 'DEMO-%';
DELETE FROM guests WHERE email LIKE '%@demo.stayio.local';


-- --------------------------------------------------------------------------
-- Guests
-- --------------------------------------------------------------------------

INSERT INTO guests (first_name, last_name, email, phone, nationality, id_type, id_number, vip_level) VALUES
('Alice',  'Mwangi',   'alice.mwangi@demo.stayio.local',  '+254 722 110 234', 'Kenyan',  'NATIONAL_ID', 'DEMO-24118834', 'GOLD'),
('Thomas', 'Bergman',  'thomas.bergman@demo.stayio.local','+46 70 555 1180',  'Swedish', 'PASSPORT',    'DEMO-SE9921martin', 'NONE'),
('Grace',  'Otieno',   'grace.otieno@demo.stayio.local',  '+254 733 884 019', 'Kenyan',  'NATIONAL_ID', 'DEMO-31220945', 'SILVER');


-- --------------------------------------------------------------------------
-- Reservations — all currently in house
--
-- check_in is in the past and check_out in the future relative to the business
-- date, which is what Folio::inHouse() and the night audit both test on.
-- --------------------------------------------------------------------------

INSERT INTO reservations
    (reservation_code, guest_id, booking_source, status, check_in, check_out,
     checked_in_at, num_adults, total_amount, created_by)
SELECT
    'DEMO-0001', g.id, 'DIRECT', 'CHECKED_IN',
    DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 2 DAY),
    DATE_SUB(NOW(), INTERVAL 1 DAY), 2, 19500.00, 2
FROM guests g WHERE g.email = 'alice.mwangi@demo.stayio.local';

INSERT INTO reservations
    (reservation_code, guest_id, booking_source, status, check_in, check_out,
     checked_in_at, num_adults, total_amount, created_by)
SELECT
    'DEMO-0002', g.id, 'OTA', 'CHECKED_IN',
    CURDATE(), DATE_ADD(CURDATE(), INTERVAL 4 DAY),
    NOW(), 1, 56000.00, 2
FROM guests g WHERE g.email = 'thomas.bergman@demo.stayio.local';

INSERT INTO reservations
    (reservation_code, guest_id, booking_source, status, check_in, check_out,
     checked_in_at, num_adults, total_amount, created_by)
SELECT
    'DEMO-0003', g.id, 'PHONE', 'CHECKED_IN',
    DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 1 DAY),
    DATE_SUB(NOW(), INTERVAL 2 DAY), 1, 27000.00, 2
FROM guests g WHERE g.email = 'grace.otieno@demo.stayio.local';


-- --------------------------------------------------------------------------
-- Room assignments
-- --------------------------------------------------------------------------

INSERT INTO reservation_rooms (reservation_id, room_id, room_type_id, rate_plan_id, room_rate, adults)
SELECT res.id, r.id, r.room_type_id, rp.id, rt.base_rate, 2
  FROM reservations res
  JOIN rooms r      ON r.room_number = '103'
  JOIN room_types rt ON rt.id = r.room_type_id
  LEFT JOIN rate_plans rp ON rp.code = 'RACK-DBL'
 WHERE res.reservation_code = 'DEMO-0001';

INSERT INTO reservation_rooms (reservation_id, room_id, room_type_id, rate_plan_id, room_rate, adults)
SELECT res.id, r.id, r.room_type_id, rp.id, rt.base_rate, 1
  FROM reservations res
  JOIN rooms r      ON r.room_number = '206'
  JOIN room_types rt ON rt.id = r.room_type_id
  LEFT JOIN rate_plans rp ON rp.code = 'RACK-DLX'
 WHERE res.reservation_code = 'DEMO-0002';

INSERT INTO reservation_rooms (reservation_id, room_id, room_type_id, rate_plan_id, room_rate, adults)
SELECT res.id, r.id, r.room_type_id, rp.id, rt.base_rate, 1
  FROM reservations res
  JOIN rooms r      ON r.room_number = 'G04'
  JOIN room_types rt ON rt.id = r.room_type_id
  LEFT JOIN rate_plans rp ON rp.code = 'RACK-DLX'
 WHERE res.reservation_code = 'DEMO-0003';

-- Those rooms are now occupied.
UPDATE rooms SET status = 'OCCUPIED', housekeeping_status = 'CLEAN'
 WHERE room_number IN ('103', '206', 'G04');


-- --------------------------------------------------------------------------
-- Folios
-- --------------------------------------------------------------------------

INSERT INTO folios (folio_number, reservation_id, guest_id, folio_type, status)
SELECT CONCAT('FOL-', LPAD(res.id, 6, '0')), res.id, res.guest_id, 'GUEST', 'OPEN'
  FROM reservations res
 WHERE res.reservation_code LIKE 'DEMO-%';


-- --------------------------------------------------------------------------
-- One night already posted, so the folios are not empty.
--
-- Posted through folio_transactions so trg_folio_balance_insert maintains
-- folios.balance — writing that column directly would put the cached total out
-- of step with the ledger, which folio_balance_view exists to detect.
--
-- Each value is resolved into a session variable first. An INSERT ... SELECT
-- that joins `folios` fails with MySQL error 1442: the trigger cannot update a
-- table the invoking statement is already reading. Reading it in a separate
-- SET statement sidesteps that entirely.
-- --------------------------------------------------------------------------

-- DEMO-0001, room 103
SET @fid  = (SELECT f.id FROM folios f
               JOIN reservations r ON r.id = f.reservation_id
              WHERE r.reservation_code = 'DEMO-0001');
SET @rate = (SELECT rr.room_rate FROM reservation_rooms rr
               JOIN reservations r ON r.id = rr.reservation_id
              WHERE r.reservation_code = 'DEMO-0001');
SET @room = '103';

INSERT INTO folio_transactions
    (folio_id, tx_date, department_code, description, debit, credit, reference, posted_by)
VALUES
    (@fid, DATE_SUB(NOW(), INTERVAL 12 HOUR), 'ROOM',
     CONCAT('Room charge - Room ', @room), @rate, 0, 'DEMO-ROOM-DEMO-0001', 1),
    (@fid, DATE_SUB(NOW(), INTERVAL 12 HOUR), 'TAX',
     CONCAT('VAT 16% - Room ', @room), ROUND(@rate * 0.16, 2), 0, 'DEMO-TAX-DEMO-0001', 1);

-- DEMO-0003, room G04 — two nights in house, so two nights posted.
SET @fid  = (SELECT f.id FROM folios f
               JOIN reservations r ON r.id = f.reservation_id
              WHERE r.reservation_code = 'DEMO-0003');
SET @rate = (SELECT rr.room_rate FROM reservation_rooms rr
               JOIN reservations r ON r.id = rr.reservation_id
              WHERE r.reservation_code = 'DEMO-0003');
SET @room = 'G04';

INSERT INTO folio_transactions
    (folio_id, tx_date, department_code, description, debit, credit, reference, posted_by)
VALUES
    (@fid, DATE_SUB(NOW(), INTERVAL 36 HOUR), 'ROOM',
     CONCAT('Room charge - Room ', @room), @rate, 0, 'DEMO-ROOM-DEMO-0003-1', 1),
    (@fid, DATE_SUB(NOW(), INTERVAL 36 HOUR), 'TAX',
     CONCAT('VAT 16% - Room ', @room), ROUND(@rate * 0.16, 2), 0, 'DEMO-TAX-DEMO-0003-1', 1),
    (@fid, DATE_SUB(NOW(), INTERVAL 12 HOUR), 'ROOM',
     CONCAT('Room charge - Room ', @room), @rate, 0, 'DEMO-ROOM-DEMO-0003-2', 1),
    (@fid, DATE_SUB(NOW(), INTERVAL 12 HOUR), 'TAX',
     CONCAT('VAT 16% - Room ', @room), ROUND(@rate * 0.16, 2), 0, 'DEMO-TAX-DEMO-0003-2', 1),
    -- A deposit already taken, so one folio shows a credit as well.
    (@fid, DATE_SUB(NOW(), INTERVAL 30 HOUR), 'PAYMENT',
     'Deposit - M-Pesa', 0, 10000.00, 'DEMO-PAY-DEMO-0003', 1);


SELECT
    res.reservation_code,
    TRIM(CONCAT(g.first_name, ' ', g.last_name)) AS guest,
    r.room_number,
    f.folio_number,
    f.balance
FROM reservations res
JOIN guests g              ON g.id = res.guest_id
JOIN reservation_rooms rr  ON rr.reservation_id = res.id
JOIN rooms r               ON r.id = rr.room_id
JOIN folios f              ON f.reservation_id = res.id
WHERE res.reservation_code LIKE 'DEMO-%'
ORDER BY r.room_number;
