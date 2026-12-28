-- =====================================================================
-- restaurant_db  -  Migration v2 (extension for the repeated defence)
-- Run ONCE in phpMyAdmin (tab "SQL") on the existing restaurant_db.
-- Existing tables are reused and extended; nothing existing is dropped.
-- Target: MariaDB 10.4 (XAMPP 8.2)
-- =====================================================================
USE `restaurant_db`;

-- ---------------------------------------------------------------------
-- 1. Data-integrity fixes on the existing schema
-- ---------------------------------------------------------------------
-- Remove orphan rows so the new foreign keys can be created
DELETE FROM `OrderItems` WHERE `order_id` NOT IN (SELECT `order_id` FROM `Orders`);
DELETE FROM `OrderItems` WHERE `menu_item_id` NOT IN (SELECT `menu_item_id` FROM `MenuItems`);

-- OrderItems had no foreign keys at all
ALTER TABLE `OrderItems`
  ADD CONSTRAINT `orderitems_order_fk` FOREIGN KEY (`order_id`)
      REFERENCES `Orders` (`order_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `orderitems_menuitem_fk` FOREIGN KEY (`menu_item_id`)
      REFERENCES `MenuItems` (`menu_item_id`) ON DELETE RESTRICT;

-- ---------------------------------------------------------------------
-- 2. Menu management: extend the existing MenuItems table
-- ---------------------------------------------------------------------
ALTER TABLE `MenuItems`
  ADD COLUMN `is_available`       TINYINT(1)   NOT NULL DEFAULT 1,
  ADD COLUMN `is_vegetarian`      TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN `is_vegan`           TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN `image_path`         VARCHAR(255) NULL DEFAULT NULL,
  ADD COLUMN `allergens_verified` TINYINT(1)   NOT NULL DEFAULT 0;

-- Categories used from now on: 'food', 'dessert', 'drinks'
UPDATE `MenuItems` SET `categorie` = 'dessert'
 WHERE `name` IN ('Sklandrausis', 'Rupjmaizes kārtojums');

CREATE TABLE `Ingredients` (
  `ingredient_id` INT(11)      NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(100) NOT NULL,
  PRIMARY KEY (`ingredient_id`),
  UNIQUE KEY `ingredient_name_uq` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `MenuItemIngredients` (
  `menu_item_id`  INT(11) NOT NULL,
  `ingredient_id` INT(11) NOT NULL,
  PRIMARY KEY (`menu_item_id`, `ingredient_id`),
  CONSTRAINT `mii_item_fk` FOREIGN KEY (`menu_item_id`)
      REFERENCES `MenuItems` (`menu_item_id`) ON DELETE CASCADE,
  CONSTRAINT `mii_ingredient_fk` FOREIGN KEY (`ingredient_id`)
      REFERENCES `Ingredients` (`ingredient_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- The 14 allergens that must be declared in the EU (Regulation (EU) No 1169/2011, Annex II)
CREATE TABLE `Allergens` (
  `allergen_id` INT(11)     NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(60) NOT NULL,
  PRIMARY KEY (`allergen_id`),
  UNIQUE KEY `allergen_name_uq` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `Allergens` (`name`) VALUES
('Gluten'), ('Crustaceans'), ('Eggs'), ('Fish'), ('Peanuts'), ('Soybeans'),
('Milk'), ('Nuts'), ('Celery'), ('Mustard'), ('Sesame'), ('Sulphites'),
('Lupin'), ('Molluscs');

CREATE TABLE `MenuItemAllergens` (
  `menu_item_id` INT(11) NOT NULL,
  `allergen_id`  INT(11) NOT NULL,
  PRIMARY KEY (`menu_item_id`, `allergen_id`),
  CONSTRAINT `mia_item_fk` FOREIGN KEY (`menu_item_id`)
      REFERENCES `MenuItems` (`menu_item_id`) ON DELETE CASCADE,
  CONSTRAINT `mia_allergen_fk` FOREIGN KEY (`allergen_id`)
      REFERENCES `Allergens` (`allergen_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Demo ingredients: ONLY what the existing dish descriptions already state.
-- Allergens are intentionally NOT pre-filled: they must be entered and
-- confirmed ("verified") by the administrator in the admin panel.
INSERT INTO `Ingredients` (`name`) VALUES
('grey peas'), ('bacon'), ('onion'), ('rye dough'), ('carrot'), ('potato'),
('beetroot'), ('kefir'), ('egg'), ('vegetables'), ('pork'), ('breadcrumbs'),
('rye bread'), ('whipped cream'), ('berries'), ('wheat dough'), ('cheese'),
('caraway'), ('fish');

INSERT INTO `MenuItemIngredients` (`menu_item_id`, `ingredient_id`)
SELECT m.menu_item_id, i.ingredient_id FROM `MenuItems` m JOIN `Ingredients` i
 ON (m.name = 'Pelēkie zirņi ar speķi' AND i.name IN ('grey peas','bacon','onion'))
 OR (m.name = 'Sklandrausis'           AND i.name IN ('rye dough','carrot','potato'))
 OR (m.name = 'Aukstā zupa'            AND i.name IN ('beetroot','kefir','egg','vegetables'))
 OR (m.name = 'Karbonāde'              AND i.name IN ('pork','breadcrumbs','potato'))
 OR (m.name = 'Rupjmaizes kārtojums'   AND i.name IN ('rye bread','whipped cream','berries'))
 OR (m.name = 'Piragi'                 AND i.name IN ('wheat dough','bacon','onion'))
 OR (m.name = 'Jāņu siers'             AND i.name IN ('cheese','caraway'))
 OR (m.name = 'Zivju zupa'             AND i.name IN ('fish','vegetables'));

-- Demo diet flags (to be checked by the administrator)
UPDATE `MenuItems` SET `is_vegetarian` = 1
 WHERE `name` IN ('Sklandrausis','Aukstā zupa','Rupjmaizes kārtojums','Jāņu siers');
UPDATE `MenuItems` SET `is_vegetarian` = 1, `is_vegan` = 1
 WHERE `name` IN ('Kvass','Birch Sap','Coca Cola','Gāzēts ūdens');

-- ---------------------------------------------------------------------
-- 3. Guest seating: physical tables, combinable pairs, assignments
-- ---------------------------------------------------------------------
CREATE TABLE `RestaurantTables` (
  `table_id`   INT(11)     NOT NULL AUTO_INCREMENT,
  `table_name` VARCHAR(20) NOT NULL,
  `capacity`   INT(11)     NOT NULL,
  `zone`       VARCHAR(50) NOT NULL,
  `is_active`  TINYINT(1)  NOT NULL DEFAULT 1,
  PRIMARY KEY (`table_id`),
  UNIQUE KEY `table_name_uq` (`table_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- One row = these two tables stand next to each other and can be pushed together.
-- Stored once per pair with table_a_id < table_b_id.
CREATE TABLE `TableCombinations` (
  `table_a_id` INT(11) NOT NULL,
  `table_b_id` INT(11) NOT NULL,
  PRIMARY KEY (`table_a_id`, `table_b_id`),
  CONSTRAINT `tc_a_fk` FOREIGN KEY (`table_a_id`)
      REFERENCES `RestaurantTables` (`table_id`) ON DELETE CASCADE,
  CONSTRAINT `tc_b_fk` FOREIGN KEY (`table_b_id`)
      REFERENCES `RestaurantTables` (`table_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Which physical tables a reservation occupies (1..n)
CREATE TABLE `ReservationTables` (
  `reservation_id` INT(11) NOT NULL,
  `table_id`       INT(11) NOT NULL,
  PRIMARY KEY (`reservation_id`, `table_id`),
  KEY `rt_table_idx` (`table_id`),
  CONSTRAINT `rt_reservation_fk` FOREIGN KEY (`reservation_id`)
      REFERENCES `Reservations` (`reservation_id`) ON DELETE CASCADE,
  CONSTRAINT `rt_table_fk` FOREIGN KEY (`table_id`)
      REFERENCES `RestaurantTables` (`table_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- A reservation now has a length, so overlapping time slots can be detected
ALTER TABLE `Reservations`
  ADD COLUMN `duration_minutes` INT(11) NOT NULL DEFAULT 120;

-- Demo floor plan (editable in the admin panel)
INSERT INTO `RestaurantTables` (`table_name`, `capacity`, `zone`) VALUES
('T1', 2, 'Main hall'), ('T2', 2, 'Main hall'), ('T3', 2, 'Main hall'),
('T4', 4, 'Main hall'), ('T5', 4, 'Main hall'),
('W1', 2, 'Window'),    ('W2', 2, 'Window'),
('G1', 6, 'Garden');

-- T1-T2-T3 stand in a row, T3 can also join T4, T4-T5 are neighbours, W1-W2
INSERT INTO `TableCombinations` (`table_a_id`, `table_b_id`)
SELECT a.table_id, b.table_id FROM `RestaurantTables` a JOIN `RestaurantTables` b
 ON (a.table_name, b.table_name) IN (('T1','T2'),('T2','T3'),('T3','T4'),('T4','T5'),('W1','W2'));

-- ---------------------------------------------------------------------
-- 4. Administrator accounts (the admin panel was not protected before)
-- ---------------------------------------------------------------------
CREATE TABLE `Admins` (
  `admin_id`      INT(11)      NOT NULL AUTO_INCREMENT,
  `username`      VARCHAR(50)  NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`admin_id`),
  UNIQUE KEY `admin_username_uq` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Demo login: admin / admin123  (bcrypt hash created with PHP password_hash)
INSERT INTO `Admins` (`username`, `password_hash`) VALUES
('admin', '$2y$10$BoMVkruqUVm/rl5iWxC1ueBeU9lPBg7tbo/TEioz3NP0vpFRN7jZu');
