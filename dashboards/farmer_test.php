<?php
// Simple test version of farmer dashboard to isolate issues
session_start();
require_once '../config.php';

// Prevent direct access
if (!defined('ACCESS_GRANTED')) {
    header("Location: ../dashboard.php");
    exit();
}

// Basic session check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'farmer') {
    echo "Please login as farmer first.";
    exit();
}

$user_id = $_SESSION['user_id'];
$farmer_name = $_SESSION['name'] ?? 'Farmer';

echo "<h1>Simple Farmer Dashboard Test</h1>";
echo "<style>body{font-family:Arial,sans-serif;padding:20px;} .test{background:#f0f0f0;padding:10px;margin:10px;border-radius:5px;} .success{background:#d4edda;color:#155724;} .error{background:#f8d7da;color:#721c24;}</style>";

// Test 1: Database Connection
echo "<div class='test'>";
echo "<h3>Test 1: Database Connection</h3>";
try {
    $stmt = $pdo->query("SELECT 1");
    echo "<p class='success'>Database connection: OK</p>";
} catch (Exception $e) {
    echo "<p class='error'>Database connection failed: " . $e->getMessage() . "</p>";
}
echo "</div>";

// Test 2: Lands Query
echo "<div class='test'>";
echo "<h3>Test 2: Lands Query</h3>";
try {
    $stmt = $pdo->prepare("SELECT * FROM lands WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $lands = $stmt->fetchAll();
    echo "<p class='success'>Lands query: OK - Found " . count($lands) . " lands</p>";
    
    // Test the problematic calculation
    $total_area = 0;
    if (isset($lands) && is_array($lands)) {
        foreach($lands as $l) {
            if($l['status'] == 'approved') {
                $total_area += $l['area'];
            }
        }
    }
    echo "<p>Total approved area: " . number_format($total_area, 1) . " Ha</p>";
    
} catch (Exception $e) {
    echo "<p class='error'>Lands query failed: " . $e->getMessage() . "</p>";
    $lands = [];
}
echo "</div>";

// Test 3: Settings Query
echo "<div class='test'>";
echo "<h3>Test 3: Settings Query</h3>";
try {
    $stmt = $pdo->prepare("SELECT * FROM settings");
    $stmt->execute();
    $settings_raw = $stmt->fetchAll();
    $allocations = [];
    foreach($settings_raw as $s) {
        if (isset($s['item_type']) && isset($s['quantity_per_hectare'])) {
            $allocations[$s['item_type']] = $s['quantity_per_hectare'];
        }
    }
    if (!isset($allocations['seeds'])) $allocations['seeds'] = 50;
    if (!isset($allocations['fertilizer'])) $allocations['fertilizer'] = 100;
    
    echo "<p class='success'>Settings query: OK</p>";
    echo "<p>Seeds: " . $allocations['seeds'] . " kg/Ha</p>";
    echo "<p>Fertilizer: " . $allocations['fertilizer'] . " kg/Ha</p>";
    
} catch (Exception $e) {
    echo "<p class='error'>Settings query failed: " . $e->getMessage() . "</p>";
    $allocations = ['seeds' => 50, 'fertilizer' => 100];
}
echo "</div>";

// Test 4: Requests Query
echo "<div class='test'>";
echo "<h3>Test 4: Requests Query</h3>";
try {
    $stmt = $pdo->prepare("SELECT r.*, l.upi, l.district, l.sector FROM requests r LEFT JOIN lands l ON r.land_id = l.id WHERE r.user_id = ?");
    $stmt->execute([$user_id]);
    $requests = $stmt->fetchAll();
    
    $pending = 0;
    if (isset($requests) && is_array($requests)) {
        foreach($requests as $r) {
            if($r['status'] == 'pending') {
                $pending++;
            }
        }
    }
    
    echo "<p class='success'>Requests query: OK - Found " . count($requests) . " requests</p>";
    echo "<p>Pending orders: " . $pending . "</p>";
    
} catch (Exception $e) {
    echo "<p class='error'>Requests query failed: " . $e->getMessage() . "</p>";
    $requests = [];
}
echo "</div>";

// Test 5: Simple HTML Output
echo "<div class='test'>";
echo "<h3>Test 5: Simple HTML Output</h3>";
echo "<p>Welcome: " . htmlspecialchars($farmer_name) . "</p>";
echo "<p>User ID: " . $user_id . "</p>";
echo "<p>Lands count: " . (isset($lands) ? count($lands) : 0) . "</p>";
echo "<p>Requests count: " . (isset($requests) ? count($requests) : 0) . "</p>";
echo "</div>";

echo "<hr>";
echo "<p><a href='farmer.php'>Try Original Farmer Dashboard</a></p>";
echo "<p><a href='../dashboard.php'>Back to Main Dashboard</a></p>";
?>
