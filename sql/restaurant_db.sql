-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Server-Version: 10.4.28-MariaDB
-- PHP-Version: 8.2.4

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `restaurant_db`
--
CREATE DATABASE IF NOT EXISTS `restaurant_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `restaurant_db`;

-- --------------------------------------------------------

--
-- Table  `Customers`
--

CREATE TABLE `Customers` (
  `customer_id` int(11) NOT NULL,
  `name` varchar(100) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table `MenuItems`
--

CREATE TABLE `MenuItems` (
  `menu_item_id` int(11) NOT NULL,
  `name` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `categorie` varchar(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Data Table `MenuItems`
--

INSERT INTO `MenuItems` (`menu_item_id`, `name`, `description`, `price`, `categorie`) VALUES
(1, 'Pelēkie zirņi ar speķi', 'Traditional Latvian grey peas with bacon and onions', 8.50, 'food'),
(2, 'Sklandrausis', 'Sweet rye pastry filled with carrot and potato', 4.50, 'food'),
(3, 'Aukstā zupa', 'Cold beet soup with kefir, eggs, and vegetables', 6.00, 'food'),
(4, 'Karbonāde', 'Breaded pork schnitzel served with potatoes', 11.50, 'food'),
(5, 'Rupjmaizes kārtojums', 'Layered rye bread dessert with whipped cream and berries', 5.50, 'food'),
(6, 'Piragi', 'Small baked buns filled with bacon and onions', 7.00, 'food'),
(7, 'Jāņu siers', 'Traditional Latvian caraway cheese', 6.50, 'food'),
(8, 'Zivju zupa', 'Latvian-style fish soup with vegetables', 7.50, 'food'),
(9, 'Kvass', 'Traditional fermented rye bread drink, slightly sweet and refreshing', 3.50, 'drinks'),
(10, 'Riga Black Balsam', 'Famous Latvian herbal liqueur with a strong, bittersweet taste', 5.50, 'drinks'),
(11, 'Birch Sap', 'Natural spring drink tapped from birch trees, lightly sweet and fresh', 4.00, 'drinks'),
(12, 'Coca Cola', 'Classic carbonated soft drink, sweet and refreshing', 3.50, 'drinks'),
(13, 'Gāzēts ūdens', 'Sparkling mineral water, crisp and refreshing', 2.80, 'drinks');

-- --------------------------------------------------------

--
-- Table `OrderItems`
--

CREATE TABLE `OrderItems` (
  `order_item_id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `menu_item_id` int(11) DEFAULT NULL,
  `quantity` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table `Orders`
--

CREATE TABLE `Orders` (
  `order_id` int(11) NOT NULL,
  `reservation_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table `Reservations`
--

CREATE TABLE `Reservations` (
  `reservation_id` int(11) NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `reservation_date` date DEFAULT NULL,
  `reservation_time` time DEFAULT NULL,
  `guests` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes
--

ALTER TABLE `Customers`
  ADD PRIMARY KEY (`customer_id`);

--
--
ALTER TABLE `MenuItems`
  ADD PRIMARY KEY (`menu_item_id`);

--
--
ALTER TABLE `OrderItems`
  ADD PRIMARY KEY (`order_item_id`);

--
--
ALTER TABLE `Orders`
  ADD PRIMARY KEY (`order_id`),
  ADD KEY `reservation_id` (`reservation_id`);

--
--
ALTER TABLE `Reservations`
  ADD PRIMARY KEY (`reservation_id`),
  ADD KEY `customer_id` (`customer_id`);


--
-- AUTO_INCREMENT for tables
--
ALTER TABLE `Customers`
  MODIFY `customer_id` int(11) NOT NULL AUTO_INCREMENT;

--
--
ALTER TABLE `MenuItems`
  MODIFY `menu_item_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
--
ALTER TABLE `OrderItems`
  MODIFY `order_item_id` int(11) NOT NULL AUTO_INCREMENT;

--
--
ALTER TABLE `Orders`
  MODIFY `order_id` int(11) NOT NULL AUTO_INCREMENT;

--
--
ALTER TABLE `Reservations`
  MODIFY `reservation_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints 
--

ALTER TABLE `Orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`reservation_id`) REFERENCES `Reservations` (`reservation_id`);

--
--
ALTER TABLE `Reservations`
  ADD CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `Customers` (`customer_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
