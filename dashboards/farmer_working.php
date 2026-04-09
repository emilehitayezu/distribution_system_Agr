<?php
session_start();
require_once '../config.php';

// Check if user is logged in as farmer
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'farmer') {
    header("Location: ../dashboard.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$farmer_name = $_SESSION['name'];
$current_season = "2024 Season A";

// Initialize variables
$error_msg = '';
$success_msg = '';
$upi_search_result = null;

// Handle UPI verification
if (isset($_POST['verify_upi'])) {
    $upi = trim($_POST['upi']);
    try {
        $stmt = $pdo->prepare("SELECT * FROM Lands_information WHERE upi = ?");
        $stmt->execute([$upi]);
        $land_info = $stmt->fetch();
        
        if ($land_info) {
            if (strcasecmp($land_info['owner_name'], $farmer_name) === 0) {
                $upi_search_result = $land_info;
            } else {
                $error_msg = "UPI found, but owner name does not match.";
            }
        } else {
            $error_msg = "UPI not found in institutional records.";
        }
    } catch (Exception $e) {
        $error_msg = "Error verifying UPI: " . $e->getMessage();
    }
}

// Handle land registration
if (isset($_POST['register_land'])) {
    try {
        $stmt = $pdo->prepare("INSERT INTO lands (user_id, upi, area, district, sector, cell, village, land_usage, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'approved')");
        $stmt->execute([
            $user_id,
            $_POST['upi'],
            $_POST['area'],
            $_POST['district'],
            $_POST['sector'],
            $_POST['cell'],
            $_POST['village'],
            $_POST['land_usage']
        ]);
        $success_msg = "Land successfully registered!";
    } catch (Exception $e) {
        $error_msg = "Error registering land: " . $e->getMessage();
    }
}

// Handle order request
if (isset($_POST['request_item'])) {
    try {
        $stmt = $pdo->prepare("SELECT quantity_per_hectare FROM settings WHERE item_type = ?");
        $stmt->execute([$_POST['item_type']]);
        $setting = $stmt->fetch();
        
        $stmt = $pdo->prepare("SELECT area FROM lands WHERE id = ? AND user_id = ?");
        $stmt->execute([$_POST['land_id'], $user_id]);
        $land = $stmt->fetch();
        
        if ($setting && $land) {
            $quantity = $land['area'] * $setting['quantity_per_hectare'];
            $stmt = $pdo->prepare("INSERT INTO requests (user_id, land_id, item_type, quantity, season) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$user_id, $_POST['land_id'], $_POST['item_type'], $quantity, $current_season]);
            $success_msg = "Order sent successfully!";
        }
    } catch (Exception $e) {
        $error_msg = "Error creating order: " . $e->getMessage();
    }
}

// Handle re-request
if (isset($_POST['re_request'])) {
    try {
        $stmt = $pdo->prepare("SELECT quantity_per_hectare FROM settings WHERE item_type = ?");
        $stmt->execute([$_POST['item_type']]);
        $setting = $stmt->fetch();
        
        $stmt = $pdo->prepare("SELECT area FROM lands WHERE id = ? AND user_id = ?");
        $stmt->execute([$_POST['land_id'], $user_id]);
        $land = $stmt->fetch();
        
        if ($setting && $land) {
            $quantity = $land['area'] * $setting['quantity_per_hectare'];
            $stmt = $pdo->prepare("INSERT INTO requests (user_id, land_id, item_type, quantity, season) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$user_id, $_POST['land_id'], $_POST['item_type'], $quantity, $current_season]);
            
            $stmt = $pdo->prepare("UPDATE requests SET status = 're_requested' WHERE id = ? AND user_id = ?");
            $stmt->execute([$_POST['old_request_id'], $user_id]);
            
            $success_msg = "Re-request sent successfully!";
        }
    } catch (Exception $e) {
        $error_msg = "Error creating re-request: " . $e->getMessage();
    }
}

// Get user data
try {
    $stmt = $pdo->prepare("SELECT * FROM lands WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $lands = $stmt->fetchAll();
} catch (Exception $e) {
    $lands = [];
}

try {
    $stmt = $pdo->prepare("SELECT * FROM settings");
    $stmt->execute();
    $settings_raw = $stmt->fetchAll();
    $allocations = [];
    foreach($settings_raw as $s) {
        $allocations[$s['item_type']] = $s['quantity_per_hectare'];
    }
    if (!isset($allocations['seeds'])) $allocations['seeds'] = 50;
    if (!isset($allocations['fertilizer'])) $allocations['fertilizer'] = 100;
} catch (Exception $e) {
    $allocations = ['seeds' => 50, 'fertilizer' => 100];
}

try {
    $stmt = $pdo->prepare("SELECT r.*, l.upi, l.district, l.sector FROM requests r LEFT JOIN lands l ON r.land_id = l.id WHERE r.user_id = ?");
    $stmt->execute([$user_id]);
    $requests = $stmt->fetchAll();
} catch (Exception $e) {
    $requests = [];
}

// Calculate stats
$total_area = 0;
$pending_orders = 0;

foreach($lands as $land) {
    if ($land['status'] == 'approved') {
        $total_area += $land['area'];
    }
}

foreach($requests as $request) {
    if ($request['status'] == 'pending') {
        $pending_orders++;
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
            <div class="mt-4">
                <span class="bg-white/20 backdrop-blur-sm px-4 py-2 rounded-full text-sm font-semibold">
                    <?= $current_season ?>
                </span>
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

        <!-- UPI Verification -->
        <div class="bg-white p-8 rounded-3xl shadow-xl mb-8">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">Verify Your Land</h2>
            <form method="POST" class="mb-6">
                <div class="flex gap-4">
                    <input type="text" name="upi" placeholder="Enter UPI" required 
                           class="flex-1 px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-green-500">
                    <button type="submit" name="verify_upi" 
                            class="bg-green-600 hover:bg-green-700 text-white px-6 py-3 rounded-xl font-bold">
                        Verify UPI
                    </button>
                </div>
            </form>

            <?php if ($upi_search_result): ?>
                <div class="bg-green-50 border-2 border-green-300 p-6 rounded-2xl">
                    <h3 class="text-lg font-bold text-green-900 mb-4">Land Information Found</h3>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <p class="text-sm text-gray-600">Owner Name</p>
                            <p class="font-semibold"><?= htmlspecialchars($upi_search_result['owner_name']) ?></p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600">UPI</p>
                            <p class="font-semibold"><?= htmlspecialchars($upi_search_result['upi']) ?></p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600">Area</p>
                            <p class="font-semibold"><?= number_format($upi_search_result['area'], 2) ?> Ha</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600">District</p>
                            <p class="font-semibold"><?= htmlspecialchars($upi_search_result['district']) ?></p>
                        </div>
                    </div>
                    <form method="POST" class="mt-4">
                        <input type="hidden" name="upi" value="<?= htmlspecialchars($upi_search_result['upi']) ?>">
                        <input type="hidden" name="area" value="<?= $upi_search_result['area'] ?>">
                        <input type="hidden" name="district" value="<?= htmlspecialchars($upi_search_result['district']) ?>">
                        <input type="hidden" name="sector" value="<?= htmlspecialchars($upi_search_result['sector']) ?>">
                        <input type="hidden" name="cell" value="<?= htmlspecialchars($upi_search_result['cell']) ?>">
                        <input type="hidden" name="village" value="<?= htmlspecialchars($upi_search_result['village']) ?>">
                        <input type="hidden" name="land_usage" value="<?= htmlspecialchars($upi_search_result['land_usage']) ?>">
                        <button type="submit" name="register_land" 
                                class="w-full bg-green-600 hover:bg-green-700 text-white px-4 py-3 rounded-xl font-bold">
                            Register This Land
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </div>

        <!-- Stats -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
            <div class="bg-gradient-to-br from-green-600 to-emerald-700 p-6 rounded-3xl text-white">
                <h3 class="text-xl font-bold mb-2">Total Verified Area</h3>
                <p class="text-3xl font-black"><?= number_format($total_area, 1) ?> Ha</p>
            </div>
            <div class="bg-gradient-to-br from-blue-600 to-indigo-700 p-6 rounded-3xl text-white">
                <h3 class="text-xl font-bold mb-2">Pending Orders</h3>
                <p class="text-3xl font-black"><?= $pending_orders ?></p>
            </div>
        </div>

        <!-- Lands Table -->
        <div class="bg-white p-8 rounded-3xl shadow-xl mb-8">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">Your Verified Lands</h2>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">UPI</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Area</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Location</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php if (!empty($lands)): ?>
                            <?php foreach ($lands as $land): ?>
                                <tr>
                                    <td class="px-6 py-4"><?= htmlspecialchars($land['upi']) ?></td>
                                    <td class="px-6 py-4"><?= number_format($land['area'], 2) ?> Ha</td>
                                    <td class="px-6 py-4"><?= htmlspecialchars($land['district']) ?>, <?= htmlspecialchars($land['sector']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="3" class="px-6 py-8 text-center text-gray-500">No verified lands found</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Orders Table -->
        <div class="bg-white p-8 rounded-3xl shadow-xl">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">Your Orders</h2>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">UPI</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Quantity</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php if (!empty($requests)): ?>
                            <?php foreach ($requests as $request): ?>
                                <tr>
                                    <td class="px-6 py-4"><?= htmlspecialchars($request['upi'] ?? 'N/A') ?></td>
                                    <td class="px-6 py-4"><?= ucfirst($request['item_type']) ?></td>
                                    <td class="px-6 py-4"><?= number_format($request['quantity'], 2) ?> kg</td>
                                    <td class="px-6 py-4">
                                        <span class="px-2 py-1 text-xs rounded-full font-bold
                                            <?php
                                            if ($request['status'] == 'distributed') echo 'bg-green-100 text-green-700';
                                            elseif ($request['status'] == 'approved') echo 'bg-blue-100 text-blue-700';
                                            elseif ($request['status'] == 'rejected') echo 'bg-red-100 text-red-700';
                                            elseif ($request['status'] == 're_requested') echo 'bg-gray-100 text-gray-700';
                                            else echo 'bg-yellow-100 text-yellow-700';
                                            ?>">
                                            <?= ucfirst(str_replace('_', ' ', $request['status'])) ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <?php if ($request['status'] == 'rejected'): ?>
                                            <button onclick="openReRequestModal(<?= $request['id'] ?>, <?= $request['land_id'] ?>, '<?= $request['item_type'] ?>', '<?= htmlspecialchars($request['upi'] ?? 'N/A') ?>')" 
                                                    class="bg-orange-500 hover:bg-orange-600 text-white px-3 py-1 rounded text-xs font-medium">
                                                Re-request
                                            </button>
                                        <?php else: ?>
                                            <span class="text-gray-400 text-xs">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="px-6 py-8 text-center text-gray-500">No orders found</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Re-request Modal -->
    <div id="reRequestModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-bold text-gray-900">Re-request Order</h3>
                <button onclick="closeReRequestModal()" class="text-gray-400 hover:text-gray-600">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>
            
            <div class="mb-4">
                <div class="bg-orange-50 border border-orange-200 p-3 rounded-lg mb-3">
                    <p class="text-sm text-orange-700">Previous request was rejected. You can submit a new request.</p>
                </div>
                <div class="space-y-2">
                    <p class="text-sm text-gray-600">Land UPI: <span id="reRequestUPI" class="font-semibold"></span></p>
                    <p class="text-sm text-gray-600">Item Type: <span id="reRequestItem" class="font-semibold"></span></p>
                </div>
            </div>
            
            <form method="POST">
                <input type="hidden" id="old_request_id" name="old_request_id">
                <input type="hidden" id="re_request_land_id" name="land_id">
                <input type="hidden" id="re_request_item_type" name="item_type">
                
                <div class="flex gap-3">
                    <button type="button" onclick="closeReRequestModal()" 
                            class="flex-1 bg-gray-200 hover:bg-gray-300 text-gray-800 px-4 py-2 rounded-lg">
                        Cancel
                    </button>
                    <button type="submit" name="re_request" 
                            class="flex-1 bg-orange-500 hover:bg-orange-600 text-white px-4 py-2 rounded-lg">
                        Submit New Request
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function openReRequestModal(requestId, landId, itemType, upi) {
        document.getElementById('reRequestModal').classList.remove('hidden');
        document.getElementById('old_request_id').value = requestId;
        document.getElementById('re_request_land_id').value = landId;
        document.getElementById('re_request_item_type').value = itemType;
        document.getElementById('reRequestUPI').textContent = upi;
        document.getElementById('reRequestItem').textContent = itemType.charAt(0).toUpperCase() + itemType.slice(1);
    }

    function closeReRequestModal() {
        document.getElementById('reRequestModal').classList.add('hidden');
    }
    </script>
</body>
</html>
