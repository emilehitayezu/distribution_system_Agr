-- Communication System Schema for Agriculture Management System
-- This file adds the messaging and communication features

USE agriculture_system;

-- Create messages table for farmer-distributor communication
CREATE TABLE IF NOT EXISTS messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    receiver_id INT NOT NULL,
    message TEXT NOT NULL,
    message_type ENUM('inquiry', 'stock_update', 'order_status', 'announcement', 'general') DEFAULT 'general',
    sender_role ENUM('farmer', 'distributor', 'officer') NOT NULL,
    receiver_role ENUM('farmer', 'distributor', 'officer') NOT NULL,
    status ENUM('unread', 'read') DEFAULT 'unread',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Create stock_notifications table for automatic stock alerts
CREATE TABLE IF NOT EXISTS stock_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    distributor_id INT NOT NULL,
    item_type ENUM('seeds', 'fertilizer') NOT NULL,
    notification_type ENUM('low_stock', 'out_of_stock', 'restocked', 'available') NOT NULL,
    message TEXT NOT NULL,
    is_sent BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (distributor_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Create farmer_activity_log table for tracking farmer interactions
CREATE TABLE IF NOT EXISTS farmer_activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    farmer_id INT NOT NULL,
    activity_type ENUM('order_placed', 'order_completed', 'message_sent', 'message_received', 'land_registered') NOT NULL,
    description TEXT NOT NULL,
    related_id INT NULL, -- Can reference order_id, message_id, etc.
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (farmer_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Add indexes for better performance
CREATE INDEX idx_messages_sender_receiver ON messages(sender_id, receiver_id);
CREATE INDEX idx_messages_created_at ON messages(created_at);
CREATE INDEX idx_messages_status ON messages(status);
CREATE INDEX idx_stock_notifications_distributor ON stock_notifications(distributor_id);
CREATE INDEX idx_farmer_activity_farmer_date ON farmer_activity_log(farmer_id, created_at);

-- Insert sample communication data (optional)
-- Sample messages between farmers and distributors
INSERT INTO messages (sender_id, receiver_id, message, message_type, sender_role, receiver_role) VALUES
(1, 2, 'Hello, I would like to inquire about the availability of seeds for the upcoming season.', 'inquiry', 'farmer', 'distributor'),
(2, 1, 'Hello! We currently have a good stock of seeds available. When would you like to place your order?', 'inquiry', 'distributor', 'farmer'),
(3, 2, 'Is the fertilizer stock available? I need about 100kg for my maize plantation.', 'stock_update', 'farmer', 'distributor'),
(2, 3, 'Yes, fertilizer is available. Please place your order through the system and we will process it.', 'stock_update', 'distributor', 'farmer');

-- Sample stock notifications
INSERT INTO stock_notifications (distributor_id, item_type, notification_type, message) VALUES
(2, 'seeds', 'low_stock', 'Seeds stock is running low. Please consider requesting more stock from the sector manager.'),
(2, 'fertilizer', 'available', 'Fertilizer is now available for distribution to farmers.');

-- Sample activity logs
INSERT INTO farmer_activity_log (farmer_id, activity_type, description, related_id) VALUES
(1, 'order_placed', 'Farmer placed an order for 50kg of seeds', 1),
(1, 'message_sent', 'Farmer sent inquiry about seed availability', 1),
(2, 'order_completed', 'Farmer completed order for 75kg of fertilizer', 2),
(3, 'message_received', 'Farmer received response from distributor', 2);
