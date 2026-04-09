<?php
// Comprehensive debugging script for farmer dashboard
session_start();
require_once 'config.php';

echo "<h1>Farmer Dashboard Debug Tool</h1>";
echo "<style>body{font-family:Arial,sans-serif;padding:20px;} .status{padding:10px;margin:10px;border-radius:5px;} .success{background:#d4edda;border:1px solid #c3e6cb;color:#155724;} .error{background:#f8d7da;border:1px solid #f5c6cb;color:#721c24;} .info{background:#d1ecf1;border:1px solid #bee5eb;color:#0c5460;} .warning{background:#fff3cd;border:1px solid #ffeaa7;color:#856404;} pre{background:#f8f9fa;padding:10px;border-radius:5px;}</style>";

// Step 1: Check session
echo "<h2>Step 1: Session Check</h2>";
if (isset($_SESSION['user_id']) && isset($_SESSION['role']) && $_SESSION['role'] === 'farmer') {
    echo "<div class='status success'>Farmer session active: ID=" . $_SESSION['user_id'] . ", Name=" . ($_SESSION['name'] ?? 'N/A') . "</div>";
} else {
    echo "<div class='status error'>Invalid session! Please login as farmer.</div>";
    echo "<p><a href='login.php'>Login here</a></p>";
    exit();
}

// Step 2: Test database connection
echo "<h2>Step 2: Database Connection</h2>";
try {
    $stmt = $pdo->query("SELECT 1");
    echo "<div class='status success'>Database connection: OK</div>";
} catch (Exception $e) {
    echo "<div class='status error'>Database connection failed: " . $e->getMessage() . "</div>";
    exit();
}

// Step 3: Check lands query
echo "<h2>Step 3: Lands Query Test</h2>";
try {
    $user_id = $_SESSION['user_id'];
    $stmt = $pdo->prepare("SELECT * FROM lands WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $lands = $stmt->fetchAll();
    
    echo "<div class='status info'>Lands query executed successfully</div>";
    echo "<p>Found " . count($lands) . " lands for user ID: " . $user_id . "</p>";
    
    if (!empty($lands)) {
        echo "<h4>Lands Data:</h4>";
        echo "<table border='1'><tr><th>ID</th><th>UPI</th><th>Area</th><th>Status</th></tr>";
        foreach ($lands as $land) {
            echo "<tr><td>{$land['id']}</td><td>" . htmlspecialchars($land['upi']) . "</td><td>{$land['area']}</td><td>{$land['status']}</td></tr>";
        }
        echo "</table>";
    }
    
    // Test the problematic code
    echo "<h4>Testing Statistics Calculation:</h4>";
    $total_area = 0;
    if (isset($lands) && is_array($lands)) {
        foreach($lands as $l) {
            if($l['status'] == 'approved') {
                $total_area += $l['area'];
                echo "<p>Approved land: {$l['upi']} - {$l['area']} Ha</p>";
            }
        }
    }
    echo "<p><strong>Total Approved Area: " . number_format($total_area, 1) . " Ha</strong></p>";
    
} catch (Exception $e) {
    echo "<div class='status error'>Lands query failed: " . $e->getMessage() . "</div>";
}

// Step 4: Check requests query
echo "<h2>Step 4: Requests Query Test</h2>";
try {
    $stmt = $pdo->prepare("SELECT r.*, l.upi, l.district, l.sector FROM requests r JOIN lands l ON r.land_id = l.id WHERE r.user_id = ?");
    $stmt->execute([$user_id]);
    $requests = $stmt->fetchAll();
    
    echo "<div class='status info'>Requests query executed successfully</div>";
    echo "<p>Found " . count($requests) . " requests</p>";
    
    if (!empty($requests)) {
        echo "<h4>Requests Data:</h4>";
        echo "<table border='1'><tr><th>ID</th><th>UPI</th><th>Item</th><th>Quantity</th><th>Status</th></tr>";
        foreach ($requests as $request) {
            echo "<tr><td>{$request['id']}</td><td>" . htmlspecialchars($request['upi']) . "</td><td>{$request['item_type']}</td><td>{$request['quantity']}</td><td>{$request['status']}</td></tr>";
        }
        echo "</table>";
    }
    
    // Test pending orders calculation
    $pending = 0;
    if (isset($requests) && is_array($requests)) {
        foreach($requests as $r) {
            if($r['status'] == 'pending') {
                $pending++;
            }
        }
    }
    echo "<p><strong>Pending Orders: " . $pending . "</strong></p>";
    
} catch (Exception $e) {
    echo "<div class='status error'>Requests query failed: " . $e->getMessage() . "</div>";
}

// Step 5: Check settings
echo "<h2>Step 5: Settings Check</h2>";
try {
    $stmt = $pdo->prepare("SELECT * FROM settings");
    $stmt->execute();
    $settings_raw = $stmt->fetchAll();
    $allocations = [];
    foreach($settings_raw as $s) $allocations[$s['item_type']] = $s['quantity_per_hectare'];
    
    echo "<div class='status success'>Settings loaded successfully</div>";
    echo "<p>Seeds allocation: " . ($allocations['seeds'] ?? 'N/A') . " kg/Ha</p>";
    echo "<p>Fertilizer allocation: " . ($allocations['fertilizer'] ?? 'N/A') . " kg/Ha</p>";
    
} catch (Exception $e) {
    echo "<div class='status error'>Settings query failed: " . $e->getMessage() . "</div>";
}

// Step 6: Test notifications
echo "<h2>Step 6: Notifications Test</h2>";
try {
    $stmt = $pdo->query("SHOW TABLES LIKE 'notifications'");
    if ($stmt->rowCount() > 0) {
        echo "<div class='status success'>Notifications table exists</div>";
        
        $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? AND status = 'unread' ORDER BY created_at DESC LIMIT 5");
        $stmt->execute([$user_id]);
        $notifications = $stmt->fetchAll();
        
        echo "<p>Found " . count($notifications) . " unread notifications</p>";
    } else {
        echo "<div class='status warning'>Notifications table does not exist</div>";
    }
} catch (Exception $e) {
    echo "<div class='status error'>Notifications check failed: " . $e->getMessage() . "</div>";
}

// Step 7: File permissions check
echo "<h2>Step 7: File Permissions</h2>";
$farmer_file = __DIR__ . '/dashboards/farmer.php';
if (file_exists($farmer_file)) {
    echo "<div class='status success'>farmer.php file exists</div>";
    if (is_readable($farmer_file)) {
        echo "<div class='status success'>farmer.php is readable</div>";
    } else {
        echo "<div class='status error'>farmer.php is not readable</div>";
    }
} else {
    echo "<div class='status error'>farmer.php file not found</div>";
}

// Step 8: PHP Error Reporting
echo "<h2>Step 8: PHP Error Reporting</h2>";
echo "<div class='status info'>";
echo "<p>PHP Version: " . PHP_VERSION . "</p>";
echo "<p>Display Errors: " . (ini_get('display_errors') ? 'ON' : 'OFF') . "</p>";
echo "<p>Error Reporting: " . ini_get('error_reporting') . "</p>";
echo "</div>";

echo "<hr>";
echo "<h3>Quick Actions:</h3>";
echo "<p><a href='dashboards/farmer.php'>Test Farmer Dashboard</a></p>";
echo "<p><a href='setup_notifications.php'>Setup Notifications</a></p>";
echo "<p><a href='notification_diagnostic.php'>Run Full Diagnostic</a></p>";

echo "<hr>";
echo "<p><small>If you see any errors above, they need to be fixed before the dashboard will work properly.</small></p>";
?>
