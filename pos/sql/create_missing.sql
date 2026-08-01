-- Tables referenced by the POS code (getPosFunctions.php) that did NOT exist in
-- care2x. Schemas derived from the INSERT/SELECT column usage in the source.

CREATE TABLE IF NOT EXISTS `posproducts` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `productName` VARCHAR(255) DEFAULT NULL,
  `imageUrl` VARCHAR(500) DEFAULT NULL,
  `price` DECIMAL(12,2) DEFAULT 0.00,
  `availableStock` DECIMAL(12,2) DEFAULT 0.00,
  `category` VARCHAR(150) DEFAULT NULL,
  `qtyMeasure` VARCHAR(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_posproducts_name` (`productName`),
  KEY `idx_posproducts_cat` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `care_ke_hospitality_payments` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `bill_number` VARCHAR(50) DEFAULT NULL,
  `payment_date` DATETIME DEFAULT NULL,
  `payment_method` VARCHAR(50) DEFAULT NULL,
  `amount_paid` DECIMAL(12,2) DEFAULT 0.00,
  `paid_by` VARCHAR(150) DEFAULT NULL,
  `reference_code` VARCHAR(100) DEFAULT NULL,
  `servedBy` VARCHAR(150) DEFAULT NULL,
  `cashPaid` DECIMAL(12,2) DEFAULT 0.00,
  `mpesaPaid` DECIMAL(12,2) DEFAULT 0.00,
  `eftPaid` DECIMAL(12,2) DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_hosp_pay_bill` (`bill_number`),
  KEY `idx_hosp_pay_date` (`payment_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `care_ke_hospitality_dailyMenu` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `package_name` VARCHAR(255) DEFAULT NULL,
  `product_name` VARCHAR(255) DEFAULT NULL,
  `menu_date` DATE DEFAULT NULL,
  `option_name` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_dailymenu` (`package_name`,`menu_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `pos_breakfast` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `itemName` VARCHAR(255) DEFAULT NULL,
  `price` DECIMAL(12,2) DEFAULT 0.00,
  `category` VARCHAR(150) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_breakfast_name` (`itemName`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
