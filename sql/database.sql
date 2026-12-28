CREATE DATABASE restaurant_db;
USE restaurant_db;

CREATE TABLE Customers (
    customer_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100),
    email VARCHAR(100),
    phone VARCHAR(20)
);

CREATE TABLE Reservations (
    reservation_id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT,
    reservation_date DATE,
    reservation_time TIME,
    guests INT,
    FOREIGN KEY (customer_id) REFERENCES Customers(customer_id)
);

CREATE TABLE MenuItems (
    menu_item_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100),
    description TEXT,
    price DECIMAL(10,2)
);

CREATE TABLE Orders (
    order_id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT,
    FOREIGN KEY (reservation_id) REFERENCES Reservations(reservation_id)
);

CREATE TABLE OrderItems (
    order_item_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT,
    menu_item_id INT,
    quantity INT
);

-- dishes
INSERT INTO MenuItems (name, description, price) VALUES
('Pelēkie zirņi ar speķi', 'Traditional Latvian grey peas with bacon and onions', 8.50),
('Sklandrausis', 'Sweet rye pastry filled with carrot and potato', 4.50),
('Aukstā zupa', 'Cold beet soup with kefir, eggs, and vegetables', 6.00),
('Karbonāde', 'Breaded pork schnitzel served with potatoes', 11.50),
('Rupjmaizes kārtojums', 'Layered rye bread dessert with whipped cream and berries', 5.50),
('Piragi', 'Small baked buns filled with bacon and onions', 7.00),
('Jāņu siers', 'Traditional Latvian caraway cheese', 6.50),
('Zivju zupa', 'Latvian-style fish soup with vegetables', 7.50);