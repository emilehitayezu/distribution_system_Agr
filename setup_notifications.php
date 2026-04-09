<?php
// Setup script to create notifications table
require_once 'config.php';

echo "<h2>Setting Up Notifications Table</h2>";

try {
    // Create the notifications table
    $sql = "CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        title VARCHAR(255) NOT NULL,
        message TEXT NOT NULL,
        type ENUM('order_rejected', 'order_approved', 'stock_update', 'announcement', 'general') DEFAULT 'general',
        related_id INT NULL,
        status ENUM('unread', 'read') DEFAULT 'unread',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    
    $pdo->exec($sql);
    echo "<p style='color: green;'>Notifications table created successfully!</p>";
    
    // Add indexes
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_notifications_user_status ON notifications(user_id, status)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_notifications_created_at ON notifications(created_at)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_notifications_type ON notifications(type)");
    echo "<p style='color: green;'>Indexes created successfully!</p>";
    
    // Test the table
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM notifications");
    $count = $stmt->fetch()['count'];
    echo "<p>Current notifications in database: " . $count . "</p>";
    
    echo "<h3>Setup Complete!</h3>";
    echo "<p>The notification system is now ready to use.</p>";
    echo "<p><a href='test_notifications.php'>Test the notification system</a></p>";
    echo "<p><a href='dashboards/officer.php'>Go to Officer Dashboard</a></p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error creating table: " . $e->getMessage() . "</p>";
}
?>
