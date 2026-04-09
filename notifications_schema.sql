-- Notifications Schema for Agriculture Management System
-- This file adds the notifications table for farmer-distributor communication

USE agriculture_system;

-- Create notifications table
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('order_rejected', 'order_approved', 'stock_update', 'announcement', 'general') DEFAULT 'general',
    related_id INT NULL, -- Can reference order_id, request_id, etc.
    status ENUM('unread', 'read') DEFAULT 'unread',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Add indexes for better performance
CREATE INDEX idx_notifications_user_status ON notifications(user_id, status);
CREATE INDEX idx_notifications_created_at ON notifications(created_at);
CREATE INDEX idx_notifications_type ON notifications(type);

-- Sample notification data (optional)
-- INSERT INTO notifications (user_id, title, message, type, related_id) VALUES
-- (1, 'Order Rejected', 'Your request for 50kg seeds has been rejected due to insufficient stock.', 'order_rejected', 1),
-- (2, 'Order Approved', 'Your request for 75kg fertilizer has been approved!', 'order_approved', 2);
