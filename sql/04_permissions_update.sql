-- ============================================================================
-- STAYIO — permission additions
--
-- Run after 02_seed.sql. Idempotent: it rewrites each role's permission array
-- wholesale rather than appending, so running it twice is harmless.
--
-- Adds the grants introduced with the promoted Inventory and Accounting
-- modules, the dashboard, and the events, laundry, OTA and ITIMS modules:
--
--   report.view       the cross-module dashboard
--   report.financial  system-wide accounting (was implicitly POS-only)
--   event.*, beo.*, venue.view
--   laundry.view / laundry.manage
--   ota.manage        channel mappings and booking import
--   itims.manage      government reporting configuration and retries
-- ============================================================================

SET NAMES utf8mb4;

-- Front Office Manager: needs the dashboard, laundry intake and event visibility.
UPDATE roles SET permissions = JSON_ARRAY(
    'reservation.view','reservation.create','reservation.update','reservation.cancel',
    'reservation.checkin','reservation.checkout','reservation.assign',
    'guest.view','guest.manage','room.view','room.update','room.status',
    'rate.view','rate.manage','availability.view','availability.manage',
    'folio.view','folio.post','folio.payment','folio.close','folio.adjust',
    'laundry.view','laundry.manage','event.view','venue.view',
    'inventory.view','report.view','audit.view'
) WHERE name = 'Front Office Manager';

-- Front Desk Agent: the dashboard and taking in guest laundry.
UPDATE roles SET permissions = JSON_ARRAY(
    'reservation.view','reservation.create','reservation.update',
    'reservation.checkin','reservation.checkout',
    'guest.view','guest.manage','room.view','availability.view',
    'folio.view','folio.post','folio.payment',
    'laundry.view','laundry.manage','event.view','report.view'
) WHERE name = 'Front Desk Agent';

-- Housekeeping Manager: property stock, and the linen side of laundry.
UPDATE roles SET permissions = JSON_ARRAY(
    'housekeeping.view','housekeeping.manage','housekeeping.assign','housekeeping.verify',
    'housekeeping.task','room.view','room.update','room.status',
    'maintenance.view','maintenance.create','maintenance.assign',
    'minibar.post','laundry.view','laundry.manage',
    'inventory.view','inventory.manage','report.view'
) WHERE name = 'Housekeeping Manager';

-- Accountant: the property's books, not just the POS ledger.
UPDATE roles SET permissions = JSON_ARRAY(
    'folio.view','folio.post','folio.payment','folio.adjust','folio.close',
    'payment.process','audit.view','audit.run',
    'report.view','report.financial',
    'inventory.view','purchase.view','event.view','laundry.view'
) WHERE name = 'Accountant';

-- Night Auditor: add the dashboard and the financial summary they close on.
UPDATE roles SET permissions = JSON_ARRAY(
    'audit.view','audit.run','folio.view','folio.post',
    'reservation.view','reservation.checkout','room.view',
    'report.view','report.financial','housekeeping.view'
) WHERE name = 'Night Auditor';

-- Events Coordinator: full banqueting, plus charging events to a folio.
UPDATE roles SET permissions = JSON_ARRAY(
    'event.view','event.manage','beo.view','beo.manage',
    'venue.view','venue.manage','guest.view','guest.manage',
    'folio.view','folio.post','folio.payment','report.view'
) WHERE name = 'Events Coordinator';

-- Storekeeper: property-wide stock now that inventory left the POS.
UPDATE roles SET permissions = JSON_ARRAY(
    'inventory.view','inventory.manage','inventory.issue','inventory.count',
    'purchase.view','purchase.create','purchase.receive','report.view'
) WHERE name = 'Storekeeper';

-- F&B Manager: keeps POS stock visibility, gains the dashboard.
UPDATE roles SET permissions = JSON_ARRAY(
    'fb.view','fb.manage','menu.view','menu.manage',
    'pos.order','pos.discount','pos.void','pos.settle',
    'kds.view','kds.action','kds.expo',
    'inventory.view','inventory.manage','inventory.issue',
    'event.view','report.view','report.financial'
) WHERE name = 'F&B Manager';

-- General Manager and System Administrator already hold '*', which covers
-- everything above; they are deliberately left alone.

SELECT r.name,
       JSON_LENGTH(r.permissions) AS grants,
       (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id AND u.is_active = 1) AS users
  FROM roles r
 ORDER BY grants DESC, r.name;
