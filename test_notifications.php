<?php
// Test script to check notification system
session_start();
require_once 'config.php';

try {
    // Check if notifications table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'notifications'");
    $table_exists = $stmt->rowCount() > 0;
    
    echo "<h2>Notification System Debug</h2>";
    
    if ($table_exists) {
        echo "<p style='color: green;'>NOTIFICATIONS TABLE EXISTS</p>";
        
        // Check if there are any notifications
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM notifications");
        $count = $stmt->fetch()['count'];
        echo "<p>Total notifications in database: " . $count . "</p>";
        
        // Show recent notifications
        $stmt = $pdo->query("SELECT * FROM notifications ORDER BY created_at DESC LIMIT 5");
        $notifications = $stmt->fetchAll();
        
        if (!empty($notifications)) {
            echo "<h3>Recent Notifications:</h3>";
            foreach ($notifications as $notif) {
                echo "<div style='border: 1px solid #ccc; padding: 10px; margin: 5px;'>";
                echo "<strong>User ID:</strong> " . $notif['user_id'] . "<br>";
                echo "<strong>Title:</strong> " . htmlspecialchars($notif['title']) . "<br>";
                echo "<strong>Message:</strong> " . htmlspecialchars($notif['message']) . "<br>";
                echo "<strong>Type:</strong> " . $notif['type'] . "<br>";
                echo "<strong>Status:</strong> " . $notif['status'] . "<br>";
                echo "<strong>Created:</strong> " . $notif['created_at'] . "<br>";
                echo "</div>";
            }
        } else {
            echo "<p style='color: orange;'>No notifications found in database</p>";
        }
        
        // Test creating a notification
        if (isset($_SESSION['user_id'])) {
            echo "<h3>Test Creating Notification</h3>";
            $test_title = "Test Notification";
            $test_message = "This is a test notification to verify the system works.";
            
            $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, 'general')");
            if ($stmt->execute([$_SESSION['user_id'], $test_title, $test_message])) {
                echo "<p style='color: green;'>Test notification created successfully!</p>";
                echo "<p><a href='dashboards/farmer.php'>Check Farmer Dashboard</a> to see if it appears.</p>";
            } else {
                echo "<p style='color: red;'>Failed to create test notification</p>";
            }
        }
        
    } else {
        echo "<p style='color: red;'>NOTIFICATIONS TABLE DOES NOT EXIST</p>";
        echo "<p>You need to create the notifications table first.</p>";
        echo "<h3>SQL to create table:</h3>";
        echo "<pre>";
        echo "CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('order_rejected', 'order_approved', 'stock_update', 'announcement', 'general') DEFAULT 'general',
    related_id INT NULL,
    status ENUM('unread', 'read') DEFAULT 'unread',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);";
        echo "</pre>";
    }
    
    // Check current user
    if (isset($_SESSION['user_id'])) {
        echo "<h3>Current Session Info:</h3>";
        echo "<p>User ID: " . $_SESSION['user_id'] . "</p>";
        echo "<p>User Name: " . ($_SESSION['name'] ?? 'Not set') . "</p>";
        echo "<p>User Role: " . ($_SESSION['role'] ?? 'Not set') . "</p>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>

<p><a href="dashboards/officer.php">Back to Officer Dashboard</a></p>
