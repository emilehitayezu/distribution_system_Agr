CREATE DATABASE IF NOT EXISTS agriculture_system;
USE agriculture_system;

DROP TABLE IF EXISTS requests;
DROP TABLE IF EXISTS lands;
DROP TABLE IF EXISTS Lands_information;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS users;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('farmer', 'distributor', 'officer') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS lands (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    upi VARCHAR(50) UNIQUE, -- Unique Parcel Identifier
    area DECIMAL(10, 2) NOT NULL, -- in hectares
    district VARCHAR(100) NOT NULL,
    sector VARCHAR(100) NOT NULL,
    cell VARCHAR(100) NOT NULL,
    village VARCHAR(100) NOT NULL,
    land_usage VARCHAR(255) NOT NULL,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    approved_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (approved_by) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS Lands_information (
    id INT AUTO_INCREMENT PRIMARY KEY,
    upi VARCHAR(50) UNIQUE NOT NULL,
    owner_name VARCHAR(255) NOT NULL,
    area DECIMAL(10, 2) NOT NULL,
    district VARCHAR(100) NOT NULL,
    sector VARCHAR(100) NOT NULL,
    cell VARCHAR(100) NOT NULL,
    village VARCHAR(100) NOT NULL,
    land_usage VARCHAR(255) NOT NULL
);

-- Sample institutional data
-- Note: Replace 'Farmer Name' with names of registered farmers in your system
INSERT INTO Lands_information (upi, owner_name, area, district, sector, cell, village, land_usage) VALUES 
('4/04/10/05/1234', 'MASENGESHO Belyse', 2.50, 'Musanze', 'Musanze', 'Ruhengeri', 'Mburabuturo', 'Maize Production'),
('4/04/10/05/5678', 'Farmer One', 1.20, 'Kigali', 'Nyarugenge', 'Kiyovu', 'Rugenge', 'Vegetable Farming'),
('4/04/10/05/9012', 'Farmer Two', 4.80, 'Huye', 'Ngoma', 'Butare', 'Cyirwa', 'Coffee Plantation');

CREATE TABLE IF NOT EXISTS requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    land_id INT NOT NULL,
    item_type ENUM('seeds', 'fertilizer') NOT NULL,
    quantity DECIMAL(10, 2) NOT NULL,
    season VARCHAR(50) DEFAULT '2024 Season A',
    status ENUM('pending', 'approved', 'distributed', 'rejected') DEFAULT 'pending',
    distributor_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (land_id) REFERENCES lands(id),
    FOREIGN KEY (distributor_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_type ENUM('seeds', 'fertilizer') NOT NULL,
    quantity_per_hectare DECIMAL(10, 2) NOT NULL,
    price_per_kg DECIMAL(10, 2) NOT NULL DEFAULT 500.00 -- Default price
);

-- Default settings
INSERT INTO settings (item_type, quantity_per_hectare, price_per_kg) VALUES ('seeds', 50.00, 1200.00); -- 50kg/Ha, 1200 RWF/kg
INSERT INTO settings (item_type, quantity_per_hectare, price_per_kg) VALUES ('fertilizer', 100.00, 800.00); -- 100kg/Ha, 800 RWF/kg

CREATE TABLE IF NOT EXISTS stocks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    distributor_id INT NOT NULL,
    item_type ENUM('seeds', 'fertilizer') NOT NULL,
    available_quantity DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    FOREIGN KEY (distributor_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS stock_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    distributor_id INT NOT NULL,
    item_type ENUM('seeds', 'fertilizer') NOT NULL,
    requested_quantity DECIMAL(10, 2) NOT NULL,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    officer_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (distributor_id) REFERENCES users(id),
    FOREIGN KEY (officer_id) REFERENCES users(id)
);

-- Update requests table to include payment information
ALTER TABLE requests ADD COLUMN amount_paid DECIMAL(10, 2) DEFAULT 0.00;
ALTER TABLE requests ADD COLUMN payment_status ENUM('pending', 'paid') DEFAULT 'pending';
ALTER TABLE requests ADD COLUMN quantity_offered DECIMAL(10, 2) DEFAULT 0.00;
