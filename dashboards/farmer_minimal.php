<?php
// Minimal working farmer dashboard
session_start();
require_once '../config.php';

// Prevent direct access
if (!defined('ACCESS_GRANTED')) {
    header("Location: ../dashboard.php");
    exit();
}

// Check if user is logged in as farmer
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'farmer') {
    header("Location: ../dashboard.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$farmer_name = $_SESSION['name'] ?? 'Farmer';
$current_season = "2024 Season A";

// Initialize variables with safe defaults
$lands = [];
$requests = [];
$allocations = ['seeds' => 50, 'fertilizer' => 100];
$notifications = [];
$error_msg = '';
$success_msg = '';

// Try to get data safely
try {
    $stmt = $pdo->prepare("SELECT * FROM lands WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $lands = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Lands error: " . $e->getMessage());
}

try {
    $stmt = $pdo->prepare("SELECT * FROM settings");
    $stmt->execute();
    $settings_raw = $stmt->fetchAll();
    foreach($settings_raw as $s) {
        if (isset($s['item_type']) && isset($s['quantity_per_hectare'])) {
            $allocations[$s['item_type']] = $s['quantity_per_hectare'];
        }
    }
} catch (Exception $e) {
    error_log("Settings error: " . $e->getMessage());
}

try {
    $stmt = $pdo->prepare("SELECT r.*, l.upi FROM requests r LEFT JOIN lands l ON r.land_id = l.id WHERE r.user_id = ?");
    $stmt->execute([$user_id]);
    $requests = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Requests error: " . $e->getMessage());
}

// Calculate stats safely
$total_area = 0;
$pending_orders = 0;

if (is_array($lands)) {
    foreach($lands as $land) {
        if (isset($land['status']) && $land['status'] == 'approved' && isset($land['area'])) {
            $total_area += $land['area'];
        }
    }
}

if (is_array($requests)) {
    foreach($requests as $request) {
        if (isset($request['status']) && $request['status'] == 'pending') {
            $pending_orders++;
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Farmer Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50">
    <div class="min-h-screen p-4">
        <!-- Header -->
        <div class="bg-gradient-to-r from-green-600 to-emerald-700 rounded-3xl shadow-2xl p-8 mb-8 text-white">
            <h1 class="text-4xl font-black mb-2">Farmer Dashboard</h1>
            <p class="text-green-100 text-lg">Welcome, <?= htmlspecialchars($farmer_name) ?></p>
            <div class="bg-white/20 backdrop-blur-sm px-4 py-2 rounded-full inline-block mt-4">
                <span class="text-sm font-semibold"><?= $current_season ?></span>
            </div>
        </div>

        <!-- Messages -->
        <?php if ($error_msg): ?>
            <div class="bg-red-50 border-2 border-red-200 p-4 rounded-2xl mb-6">
                <p class="text-red-700"><?= htmlspecialchars($error_msg) ?></p>
            </div>
        <?php endif; ?>
        <?php if ($success_msg): ?>
            <div class="bg-green-50 border-2 border-green-200 p-4 rounded-2xl mb-6">
                <p class="text-green-700"><?= htmlspecialchars($success_msg) ?></p>
            </div>
        <?php endif; ?>

        <!-- Stats -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
            <div class="bg-gradient-to-br from-green-600 to-emerald-700 p-6 rounded-3xl shadow-2xl text-white">
                <h3 class="text-xl font-bold mb-2">Total Verified Area</h3>
                <p class="text-4xl font-black"><?= number_format($total_area, 1) ?> Ha</p>
            </div>
            <div class="bg-gradient-to-br from-blue-600 to-indigo-700 p-6 rounded-3xl shadow-2xl text-white">
                <h3 class="text-xl font-bold mb-2">Pending Orders</h3>
                <p class="text-4xl font-black"><?= $pending_orders ?></p>
            </div>
        </div>

        <!-- Allocation Info -->
        <div class="bg-gradient-to-r from-blue-50 to-indigo-50 border-2 border-blue-200 p-6 rounded-3xl shadow-xl mb-8">
            <h3 class="text-2xl font-bold text-blue-900 mb-4">Current Distribution Rates</h3>
            <div class="grid grid-cols-2 gap-6">
                <div class="bg-white p-4 rounded-2xl border border-blue-200 shadow-sm">
                    <p class="text-sm text-gray-500 uppercase font-semibold">Seeds</p>
                    <p class="text-2xl font-bold text-green-700"><?= number_format($allocations['seeds']) ?> <span class="text-sm text-gray-600">kg/Ha</span></p>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-blue-200 shadow-sm">
                    <p class="text-sm text-gray-500 uppercase font-semibold">Fertilizer</p>
                    <p class="text-2xl font-bold text-purple-700"><?= number_format($allocations['fertilizer']) ?> <span class="text-sm text-gray-600">kg/Ha</span></p>
                </div>
            </div>
        </div>

        <!-- Lands Table -->
        <div class="bg-white p-6 rounded-3xl shadow-xl border border-gray-100 mb-8">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">Your Verified Plots</h2>
            <?php if (is_array($lands) && !empty($lands)): ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="bg-gray-50 border-b border-gray-100">
                            <tr>
                                <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs">UPI</th>
                                <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs">Area (Ha)</th>
                                <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            <?php foreach ($lands as $land): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4">
                                        <span class="text-gray-800 font-bold"><?= htmlspecialchars($land['upi'] ?? 'N/A') ?></span>
                                        <?php if (isset($land['district']) && isset($land['sector'])): ?>
                                            <br><span class="text-xs text-gray-400"><?= htmlspecialchars($land['district']) ?>, <?= htmlspecialchars($land['sector']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 text-gray-800"><?= number_format($land['area'] ?? 0, 2) ?></td>
                                    <td class="px-6 py-4">
                                        <span class="px-2 py-1 rounded-full text-xs font-bold <?= 
                                            ($land['status'] ?? 'pending') == 'approved' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700' 
                                        ?>">
                                            <?= ucfirst($land['status'] ?? 'pending') ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-gray-400 text-center py-8">No verified lands found. Please verify and register your land plots.</p>
            <?php endif; ?>
        </div>

        <!-- Quick Actions -->
        <div class="bg-white p-6 rounded-3xl shadow-xl border border-gray-100">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">Quick Actions</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <a href="farmer.php" class="bg-green-600 hover:bg-green-700 text-white px-6 py-3 rounded-2xl font-bold text-center transition-all">
                    Back to Full Dashboard
                </a>
                <a href="../dashboard.php" class="bg-gray-600 hover:bg-gray-700 text-white px-6 py-3 rounded-2xl font-bold text-center transition-all">
                    Main Dashboard
                </a>
            </div>
        </div>
    </div>
</body>
</html>
