<?php
// Comprehensive diagnostic tool for notification system
session_start();
require_once 'config.php';

echo "<h1>Notification System Diagnostic Tool</h1>";
echo "<style>body{font-family:Arial,sans-serif;padding:20px;} .status{padding:10px;margin:10px;border-radius:5px;} .success{background:#d4edda;border:1px solid #c3e6cb;color:#155724;} .error{background:#f8d7da;border:1px solid #f5c6cb;color:#721c24;} .info{background:#d1ecf1;border:1px solid #bee5eb;color:#0c5460;} pre{background:#f8f9fa;padding:10px;border-radius:5px;}</style>";

// Step 1: Check session
echo "<h2>Step 1: Session Check</h2>";
if (isset($_SESSION['user_id'])) {
    echo "<div class='status success'>User logged in: ID=" . $_SESSION['user_id'] . ", Name=" . ($_SESSION['name'] ?? 'N/A') . ", Role=" . ($_SESSION['role'] ?? 'N/A') . "</div>";
} else {
    echo "<div class='status error'>No user logged in! Please log in first.</div>";
    exit();
}

// Step 2: Check notifications table
echo "<h2>Step 2: Database Table Check</h2>";
try {
    $stmt = $pdo->query("SHOW TABLES LIKE 'notifications'");
    if ($stmt->rowCount() > 0) {
        echo "<div class='status success'>Notifications table exists</div>";
        
        // Check table structure
        $stmt = $pdo->query("DESCRIBE notifications");
        echo "<h3>Table Structure:</h3>";
        echo "<table border='1'><tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th></tr>";
        while ($row = $stmt->fetch()) {
            echo "<tr><td>{$row['Field']}</td><td>{$row['Type']}</td><td>{$row['Null']}</td><td>{$row['Key']}</td></tr>";
        }
        echo "</table>";
    } else {
        echo "<div class='status error'>Notifications table does NOT exist!</div>";
        echo "<p><a href='setup_notifications.php'>Click here to create the table</a></p>";
    }
} catch (Exception $e) {
    echo "<div class='status error'>Database error: " . $e->getMessage() . "</div>";
}

// Step 3: Check existing notifications
echo "<h2>Step 3: Existing Notifications</h2>";
try {
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM notifications");
    $total = $stmt->fetch()['total'];
    echo "<div class='status info'>Total notifications in database: $total</div>";
    
    $stmt = $pdo->prepare("SELECT * FROM notifications ORDER BY created_at DESC LIMIT 5");
    $stmt->execute();
    $notifications = $stmt->fetchAll();
    
    if (!empty($notifications)) {
        echo "<h3>Recent Notifications:</h3>";
        foreach ($notifications as $notif) {
            $is_for_current_user = $notif['user_id'] == $_SESSION['user_id'];
            $status_class = $is_for_current_user ? 'success' : 'info';
            echo "<div class='status $status_class'>";
            echo "<strong>ID:</strong> {$notif['id']} | ";
            echo "<strong>User ID:</strong> {$notif['user_id']} " . ($is_for_current_user ? "(YOU)" : "(Other user)") . " | ";
            echo "<strong>Title:</strong> " . htmlspecialchars($notif['title']) . " | ";
            echo "<strong>Status:</strong> {$notif['status']} | ";
            echo "<strong>Created:</strong> {$notif['created_at']}";
            echo "</div>";
        }
    } else {
        echo "<div class='status info'>No notifications found in database</div>";
    }
} catch (Exception $e) {
    echo "<div class='status error'>Error checking notifications: " . $e->getMessage() . "</div>";
}

// Step 4: Test creating notification
echo "<h2>Step 4: Test Notification Creation</h2>";
if (isset($_POST['create_test'])) {
    try {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, 'test')");
        $result = $stmt->execute([$_SESSION['user_id'], 'Test Notification', 'This is a test notification created at ' . date('Y-m-d H:i:s')]);
        
        if ($result) {
            echo "<div class='status success'>Test notification created successfully!</div>";
            echo "<p><a href=''>Refresh to see it</a></p>";
        } else {
            echo "<div class='status error'>Failed to create test notification</div>";
        }
    } catch (Exception $e) {
        echo "<div class='status error'>Error creating test notification: " . $e->getMessage() . "</div>";
    }
} else {
    echo "<form method='post'>";
    echo "<button type='submit' name='create_test' style='padding:10px 20px;background:#007bff;color:white;border:none;border-radius:5px;cursor:pointer;'>Create Test Notification</button>";
    echo "</form>";
}

// Step 5: Check recent orders
echo "<h2>Step 5: Recent Orders for Current User</h2>";
try {
    $stmt = $pdo->prepare("SELECT r.*, l.upi FROM requests r LEFT JOIN lands l ON r.land_id = l.id WHERE r.user_id = ? ORDER BY r.created_at DESC LIMIT 5");
    $stmt->execute([$_SESSION['user_id']]);
    $orders = $stmt->fetchAll();
    
    if (!empty($orders)) {
        echo "<table border='1'><tr><th>ID</th><th>UPI</th><th>Item</th><th>Quantity</th><th>Status</th><th>Created</th></tr>";
        foreach ($orders as $order) {
            $status_color = $order['status'] == 'rejected' ? 'red' : ($order['status'] == 'distributed' ? 'green' : 'orange');
            echo "<tr>";
            echo "<td>{$order['id']}</td>";
            echo "<td>" . htmlspecialchars($order['upi'] ?? 'N/A') . "</td>";
            echo "<td>" . ucfirst($order['item_type']) . "</td>";
            echo "<td>{$order['quantity']} kg</td>";
            echo "<td style='color:$status_color;font-weight:bold'>{$order['status']}</td>";
            echo "<td>{$order['created_at']}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<div class='status info'>No orders found for current user</div>";
    }
} catch (Exception $e) {
    echo "<div class='status error'>Error checking orders: " . $e->getMessage() . "</div>";
}

// Step 6: Quick links
echo "<h2>Step 6: Quick Actions</h2>";
echo "<div class='status info'>";
echo "<p><a href='setup_notifications.php'>Create Notifications Table</a></p>";
echo "<p><a href='dashboards/farmer.php?debug=1'>Farmer Dashboard (Debug Mode)</a></p>";
echo "<p><a href='dashboards/distributor.php'>Distributor Dashboard</a></p>";
echo "<p><a href='test_notifications.php'>Test Notifications</a></p>";
echo "</div>";

echo "<hr>";
echo "<p><small>This diagnostic tool helps identify why notifications are not appearing. Run through all steps to find the issue.</small></p>";
?>
