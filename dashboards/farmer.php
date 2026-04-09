<?php
// Prevent direct access
if (!defined('ACCESS_GRANTED')) {
    header("Location: ../dashboard.php");
    exit();
}

// Farmer Dashboard Logic
$user_id = $_SESSION['user_id'];
$farmer_name = $_SESSION['name'];
$current_season = "2024 Season A"; // Define current season

// Handle UPI Search and Verification
$upi_search_result = null;
$error_msg = null;
$success_msg = null;

if (isset($_POST['verify_upi'])) {
    $upi = trim($_POST['upi']);
    $stmt = $pdo->prepare("SELECT * FROM Lands_information WHERE upi = ?");
    $stmt->execute([$upi]);
    $land_info = $stmt->fetch();

    if ($land_info) {
        // Check if name matches (case insensitive check for better UX)
        if (strcasecmp($land_info['owner_name'], $farmer_name) === 0) {
            $upi_search_result = $land_info;
        } else {
            $error_msg = "UPI found, but the registered owner name (" . $land_info['owner_name'] . ") does not match your name (" . $farmer_name . ").";
        }
    } else {
        $error_msg = "UPI not found in institutional records.";
    }
}

// Handle marking notifications as read
if (isset($_POST['mark_read'])) {
    $notification_id = $_POST['mark_read'];
    try {
        $stmt = $pdo->prepare("UPDATE notifications SET status = 'read' WHERE id = ? AND user_id = ?");
        $stmt->execute([$notification_id, $user_id]);
    } catch (Exception $e) {
        // If notifications table doesn't exist, continue without error
        // You can log the error if needed: error_log($e->getMessage());
    }
    
    // Redirect to refresh the page
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// Handle test notification creation
if (isset($_POST['create_test_notification'])) {
    $test_title = $_POST['test_title'];
    $test_message = $_POST['test_message'];
    
    try {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, 'order_rejected')");
        $stmt->execute([$user_id, $test_title, $test_message]);
        $success_msg = "Test notification created successfully!";
    } catch (Exception $e) {
        $error_msg = "Failed to create test notification: " . $e->getMessage();
    }
}

// Handle Land Registration (Linking verified UPI to farmer)
if (isset($_POST['register_verified_land'])) {
    $upi = $_POST['upi'];
    $area = $_POST['area'];
    $district = $_POST['district'];
    $sector = $_POST['sector'];
    $cell = $_POST['cell'];
    $village = $_POST['village'];
    $land_usage = $_POST['land_usage'];

    // Check if already registered
    $stmt = $pdo->prepare("SELECT * FROM lands WHERE upi = ?");
    $stmt->execute([$upi]);
    if ($stmt->fetch()) {
        $error_msg = "This land plot is already registered in the system.";
    } else {
        $stmt = $pdo->prepare("INSERT INTO lands (user_id, upi, area, district, sector, cell, village, land_usage, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'approved')");
        if ($stmt->execute([$user_id, $upi, $area, $district, $sector, $cell, $village, $land_usage])) {
            $success_msg = "Land plot verified and registered successfully!";
        } else {
            $error_msg = "Failed to register land plot.";
        }
    }
}

// Handle Re-request for Rejected Orders
if (isset($_POST['re_request_item'])) {
    try {
        $rejected_request_id = $_POST['rejected_request_id'];
        $land_id = $_POST['land_id'];
        $item_type = $_POST['item_type'];
        
        // Get quantity per hectare from settings
        $stmt = $pdo->prepare("SELECT quantity_per_hectare FROM settings WHERE item_type = ?");
        $stmt->execute([$item_type]);
        $setting = $stmt->fetch();
        
        // Get land area
        $stmt = $pdo->prepare("SELECT area FROM lands WHERE id = ? AND user_id = ?");
        $stmt->execute([$land_id, $user_id]);
        $land = $stmt->fetch();
        
        if ($setting && $land) {
            $quantity = $land['area'] * $setting['quantity_per_hectare'];
            
            // Insert new request
            $stmt = $pdo->prepare("INSERT INTO requests (user_id, land_id, item_type, quantity, season) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$user_id, $land_id, $item_type, $quantity, $current_season]);
            
            // Mark the old rejected request as re_requested
            $stmt = $pdo->prepare("UPDATE requests SET status = 're_requested' WHERE id = ? AND user_id = ?");
            $stmt->execute([$rejected_request_id, $user_id]);
            
            $success_msg = "New request for $item_type sent to distributor successfully for $current_season!";
        } else {
            $error_msg = "Unable to process re-request. Please try again.";
        }
    } catch (Exception $e) {
        $error_msg = "Error creating re-request: " . $e->getMessage();
    }
}

// Handle request
if (isset($_POST['make_request'])) {
    $land_id = $_POST['land_id'];
    $item_type = $_POST['item_type'];
    
    // Check if a request for this UPI and item type already exists in the current season
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM requests r JOIN lands l ON r.land_id = l.id WHERE r.land_id = ? AND r.item_type = ? AND r.season = ?");
    $stmt->execute([$land_id, $item_type, $current_season]);
    $existing_request_count = $stmt->fetchColumn();

    if ($existing_request_count > 0) {
        $error_msg = "You have already sent a request for $item_type for this land plot in $current_season. Each UPI can only have 1 Seed and 1 Fertilizer request per season.";
    } else {
        // Get land area
        $stmt = $pdo->prepare("SELECT area FROM lands WHERE id = ? AND user_id = ? AND status = 'approved'");
        $stmt->execute([$land_id, $user_id]);
        $land = $stmt->fetch();
        
        if ($land) {
            // Get quantity per hectare from settings
            $stmt = $pdo->prepare("SELECT quantity_per_hectare FROM settings WHERE item_type = ?");
            $stmt->execute([$item_type]);
            $setting = $stmt->fetch();
            
            $quantity = $land['area'] * $setting['quantity_per_hectare'];
            
            $stmt = $pdo->prepare("INSERT INTO requests (user_id, land_id, item_type, quantity, season) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$user_id, $land_id, $item_type, $quantity, $current_season]);
            $success_msg = "Order for $item_type sent to distributor successfully for $current_season!";
        }
    }
}

// Get user's lands
$stmt = $pdo->prepare("SELECT * FROM lands WHERE user_id = ?");
$stmt->execute([$user_id]);
$lands = $stmt->fetchAll();

// Get settings for display
$stmt = $pdo->prepare("SELECT * FROM settings");
$stmt->execute();
$settings_raw = $stmt->fetchAll();
$allocations = [];
foreach($settings_raw as $s) $allocations[$s['item_type']] = $s['quantity_per_hectare'];

// Get user's requests
$stmt = $pdo->prepare("SELECT r.*, l.upi, l.district, l.sector FROM requests r JOIN lands l ON r.land_id = l.id WHERE r.user_id = ?");
$stmt->execute([$user_id]);
$requests = $stmt->fetchAll();

// Get user's notifications
try {
    $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? AND status = 'unread' ORDER BY created_at DESC LIMIT 5");
    $stmt->execute([$user_id]);
    $notifications = $stmt->fetchAll();
    
    // Debug: Add debug info (remove this in production)
    if (isset($_GET['debug'])) {
        echo "<div style='background: #f0f0f0; padding: 10px; margin: 10px; border: 1px solid #ccc;'>";
        echo "<h4>Debug Info:</h4>";
        echo "<p>User ID: " . $user_id . "</p>";
        echo "<p>Notifications found: " . count($notifications) . "</p>";
        echo "<p>SQL executed: SELECT * FROM notifications WHERE user_id = ? AND status = 'unread'</p>";
        if (!empty($notifications)) {
            echo "<p>First notification: " . htmlspecialchars($notifications[0]['title']) . "</p>";
        }
        echo "</div>";
    }
} catch (Exception $e) {
    // If notifications table doesn't exist, set empty array
    $notifications = [];
    
    // Debug: Show error if debug mode is on
    if (isset($_GET['debug'])) {
        echo "<div style='background: #ffe0e0; padding: 10px; margin: 10px; border: 1px solid #ff0000;'>";
        echo "<h4>Database Error:</h4>";
        echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
        echo "<p>The notifications table may not exist. Run setup_notifications.php</p>";
        echo "</div>";
    }
}

// Mark notifications as read (optional - uncomment if you want to mark them as read when displayed)
// if (!empty($notifications)) {
//     $stmt = $pdo->prepare("UPDATE notifications SET status = 'read' WHERE user_id = ? AND status = 'unread'");
//     $stmt->execute([$user_id]);
// }
?>

<div class="space-y-12">
    <!-- Messages -->
    <?php if ($error_msg): ?>
        <div class="bg-red-100 border-l-4 border-red-500 p-4 rounded shadow-sm flex items-center gap-3">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <p class="text-red-700 font-medium"><?= $error_msg ?></p>
        </div>
    <?php endif; ?>
    <?php if ($success_msg): ?>
        <div class="bg-green-100 border-l-4 border-green-500 p-4 rounded shadow-sm flex items-center gap-3">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-green-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
            </svg>
            <p class="text-green-700 font-medium"><?= $success_msg ?></p>
        </div>
    <?php endif; ?>

    <!-- Notifications Section -->
    <?php if (!empty($notifications)): ?>
        <div class="bg-yellow-50 border-2 border-yellow-200 p-6 rounded-3xl">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-yellow-600 text-white rounded-xl flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-yellow-800">Notifications</h3>
                <span class="bg-yellow-600 text-white text-xs px-2 py-1 rounded-full"><?= count($notifications) ?> New</span>
            </div>
            
            <div class="space-y-3">
                <?php foreach ($notifications as $notification): ?>
                    <div class="bg-white p-4 rounded-2xl border border-yellow-100 hover:shadow-md transition-all">
                        <div class="flex items-start gap-3">
                            <div class="w-8 h-8 bg-red-100 text-red-600 rounded-lg flex items-center justify-center flex-shrink-0">
                                <?php if ($notification['type'] === 'order_rejected'): ?>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                <?php else: ?>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                <?php endif; ?>
                            </div>
                            <div class="flex-1">
                                <h4 class="font-bold text-gray-800"><?= htmlspecialchars($notification['title']) ?></h4>
                                <p class="text-gray-600 text-sm mt-1"><?= htmlspecialchars($notification['message']) ?></p>
                                <p class="text-xs text-gray-400 mt-2"><?= date('M d, Y H:i', strtotime($notification['created_at'])) ?></p>
                            </div>
                            <button onclick="markAsRead(<?= $notification['id'] ?>)" class="text-yellow-600 hover:text-yellow-800 text-sm font-medium">
                                Mark as read
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Test Notification Section (Debug Only) -->
    <?php if (isset($_GET['debug'])): ?>
        <div class="bg-blue-50 border-2 border-blue-200 p-6 rounded-3xl">
            <h3 class="text-xl font-bold text-blue-800 mb-4">Test Notification System</h3>
            <form method="POST" class="space-y-4">
                <input type="hidden" name="create_test_notification" value="1">
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Test Title</label>
                    <input type="text" name="test_title" value="Test Rejection Message" required class="w-full px-4 py-3 bg-white border border-gray-200 rounded-2xl">
                </div>
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Test Message</label>
                    <textarea name="test_message" rows="3" required class="w-full px-4 py-3 bg-white border border-gray-200 rounded-2xl">This is a test rejection message to verify the notification system is working properly.</textarea>
                </div>
                <button type="submit" class="bg-blue-600 text-white px-6 py-3 rounded-2xl font-bold hover:bg-blue-700 transition-all">Create Test Notification</button>
            </form>
        </div>
    <?php endif; ?>

    <!-- UPI Verification Section -->
    <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
        <h2 class="text-3xl font-bold text-gray-800 mb-6">Verify Your Land</h2>
        <p class="text-gray-500 mb-8">Enter your Unique Parcel Identifier (UPI) to retrieve and verify your land information from the institutional records.</p>
        
        <form method="POST" class="flex flex-col md:flex-row gap-4 mb-8">
            <input type="text" name="upi" placeholder="Example: 4/04/10/05/1234" required class="flex-1 px-6 py-4 border border-gray-300 rounded-2xl focus:ring-2 focus:ring-green-500 outline-none transition-all">
            <button type="submit" name="verify_upi" class="bg-green-700 hover:bg-green-800 text-white px-10 py-4 rounded-2xl font-bold text-lg transition-all shadow-lg active:scale-95">Verify UPI</button>
        </form>

        <?php if ($upi_search_result): ?>
            <div class="bg-green-50 border-2 border-green-200 p-8 rounded-3xl animate-in fade-in slide-in-from-top-4 duration-500">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                    <div>
                        <p class="text-xs font-bold text-green-600 uppercase tracking-widest mb-1">Owner Name</p>
                        <p class="text-xl font-bold text-gray-800"><?= htmlspecialchars($upi_search_result['owner_name']) ?></p>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-green-600 uppercase tracking-widest mb-1">UPI Number</p>
                        <p class="text-xl font-bold text-gray-800"><?= htmlspecialchars($upi_search_result['upi']) ?></p>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-green-600 uppercase tracking-widest mb-1">Total Area</p>
                        <p class="text-xl font-bold text-gray-800"><?= $upi_search_result['area'] ?> Hectares</p>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-green-600 uppercase tracking-widest mb-1">Location Details</p>
                        <p class="text-gray-800 font-medium">
                            District: <?= htmlspecialchars($upi_search_result['district']) ?><br>
                            Sector: <?= htmlspecialchars($upi_search_result['sector']) ?><br>
                            Cell: <?= htmlspecialchars($upi_search_result['cell']) ?><br>
                            Village: <?= htmlspecialchars($upi_search_result['village']) ?>
                        </p>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-green-600 uppercase tracking-widest mb-1">Land Usage</p>
                        <p class="text-xl font-bold text-gray-800"><?= htmlspecialchars($upi_search_result['land_usage']) ?></p>
                    </div>
                    <div class="flex items-end">
                        <form method="POST">
                            <input type="hidden" name="upi" value="<?= htmlspecialchars($upi_search_result['upi']) ?>">
                            <input type="hidden" name="area" value="<?= $upi_search_result['area'] ?>">
                            <input type="hidden" name="district" value="<?= htmlspecialchars($upi_search_result['district']) ?>">
                            <input type="hidden" name="sector" value="<?= htmlspecialchars($upi_search_result['sector']) ?>">
                            <input type="hidden" name="cell" value="<?= htmlspecialchars($upi_search_result['cell']) ?>">
                            <input type="hidden" name="village" value="<?= htmlspecialchars($upi_search_result['village']) ?>">
                            <input type="hidden" name="land_usage" value="<?= htmlspecialchars($upi_search_result['land_usage']) ?>">
                            <button type="submit" name="register_verified_land" class="bg-green-700 hover:bg-green-800 text-white px-8 py-3 rounded-xl font-bold transition-all shadow-md active:scale-95">Register This Land</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Allocation Information Banner -->
    <div class="bg-blue-50 border-l-4 border-blue-500 p-6 rounded-r-2xl shadow-sm">
        <div class="flex items-center gap-4">
            <div class="p-3 bg-blue-100 text-blue-700 rounded-xl">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <div>
                <h3 class="font-bold text-blue-900">Current Distribution Rates</h3>
                <p class="text-blue-700 text-sm">
                    Seeds: <span class="font-bold"><?= $allocations['seeds'] ?>kg</span>/Ha • 
                    Fertilizer: <span class="font-bold"><?= $allocations['fertilizer'] ?>kg</span>/Ha
                </p>
            </div>
        </div>
    </div>

    <!-- Stats Row -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
        <div class="bg-gradient-to-br from-green-600 to-green-800 p-8 rounded-2xl shadow-xl text-white">
            <h3 class="text-lg font-semibold opacity-80 mb-2">Total Verified Area</h3>
            <p class="text-5xl font-bold">
                <?php
                $total_area = 0;
                foreach($lands as $l) if($l['status'] == 'approved') $total_area += $l['area'];
                echo number_format($total_area, 2);
                ?> 
                <span class="text-xl font-normal opacity-80">Hectares</span>
            </p>
        </div>
        <div class="bg-gradient-to-br from-blue-600 to-blue-800 p-8 rounded-2xl shadow-xl text-white">
            <h3 class="text-lg font-semibold opacity-80 mb-2">Pending Orders</h3>
            <p class="text-5xl font-bold">
                <?php
                $pending = 0;
                foreach($requests as $r) if($r['status'] == 'pending') $pending++;
                echo $pending;
                ?>
            </p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-12">
        <!-- Land Information (Read Only) -->
        <div class="bg-white p-8 rounded-2xl shadow-lg border border-gray-100">
            <div class="flex justify-between items-center mb-8">
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">Your Verified Plots</h2>
                    <p class="text-xs text-gray-400 mt-1">Institutional records linked to your account</p>
                </div>
            </div>
            
            <div class="overflow-x-auto rounded-xl border border-gray-100">
                <table class="w-full text-left">
                    <thead class="bg-gray-50 border-b border-gray-100">
                        <tr>
                            <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs">UPI / Location</th>
                            <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs">Area (Ha)</th>
                            <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs text-center">Entitlement</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php foreach ($lands as $land): ?>
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="px-6 py-4">
                                    <span class="text-gray-800 font-bold block"><?= htmlspecialchars($land['upi']) ?></span>
                                    <span class="text-[10px] text-gray-400"><?= htmlspecialchars($land['district']) ?>, <?= htmlspecialchars($land['sector']) ?></span>
                                </td>
                                <td class="px-6 py-4 text-gray-800"><?= $land['area'] ?></td>
                                <td class="px-6 py-4 text-center">
                                    <div class="flex flex-col text-[10px] gap-1">
                                        <span class="bg-green-100 text-green-700 px-2 py-0.5 rounded-full font-bold">Seeds: <?= $land['area'] * $allocations['seeds'] ?>kg</span>
                                        <span class="bg-orange-100 text-orange-700 px-2 py-0.5 rounded-full font-bold">Fert: <?= $land['area'] * $allocations['fertilizer'] ?>kg</span>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($lands)): ?>
                            <tr><td colspan="3" class="px-6 py-12 text-center text-gray-400 italic">No verified land plots found. Please use the UPI verification tool above.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Orders Management -->
        <div class="bg-white p-8 rounded-2xl shadow-lg border border-gray-100">
            <div class="flex justify-between items-center mb-8">
                <h2 class="text-2xl font-bold text-gray-800">Orders to Distributor</h2>
                <button onclick="document.getElementById('requestModal').classList.remove('hidden')" class="bg-blue-700 hover:bg-blue-800 text-white px-5 py-2.5 rounded-xl font-bold transition-all shadow-md active:scale-95 flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                        <path d="M11 3a1 1 0 10-2 0v1a1 1 0 102 0V3zM5.884 6.607a1 1 0 01-.226 1.396l-1 1.25a1 1 0 11-1.562-1.25l1-1.25a1 1 0 011.388-.226zM14.242 6.607a1 1 0 011.388.226l1 1.25a1 1 0 11-1.562 1.25l-1-1.25a1 1 0 01.226-1.396zM3.7 18a1 1 0 01-1-1v-6a1 1 0 011-1h16.6a1 1 0 011 1v6a1 1 0 01-1 1H3.7zM10 11a1 1 0 011 1v3a1 1 0 11-2 0v-3a1 1 0 011-1z" />
                    </svg>
                    New Order
                </button>
            </div>
            
            <div class="overflow-x-auto rounded-xl border border-gray-100">
                <table class="w-full text-left">
                    <thead class="bg-gray-50 border-b border-gray-100">
                        <tr>
                            <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs">Season / Item / UPI</th>
                            <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs">Qty (Kg)</th>
                            <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs text-center">Status</th>
                            <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php foreach ($requests as $req): ?>
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-2 h-2 rounded-full <?= $req['item_type'] == 'seeds' ? 'bg-green-500' : 'bg-orange-500' ?>"></div>
                                        <span class="font-medium text-gray-800"><?= htmlspecialchars($req['season']) ?> - <?= ucfirst($req['item_type']) ?></span>
                                    </div>
                                    <span class="text-[10px] text-gray-400 block mt-1"><?= htmlspecialchars($req['upi']) ?> (<?= htmlspecialchars($req['sector']) ?>)</span>
                                </td>
                                <td class="px-6 py-4 font-semibold text-gray-700"><?= $req['quantity'] ?></td>
                                <td class="px-6 py-4 text-center">
                                    <span class="px-3 py-1 rounded-full text-xs font-bold 
                                        <?= $req['status'] == 'distributed' ? 'bg-blue-100 text-blue-700' : ($req['status'] == 'approved' ? 'bg-green-100 text-green-700' : ($req['status'] == 'rejected' ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-700')) ?>">
                                        <?= ucfirst($req['status']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($requests)): ?>
                            <tr><td colspan="3" class="px-6 py-12 text-center text-gray-400 italic">No orders found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- New Request Modal -->
<div id="requestModal" class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl w-full max-w-md p-10 shadow-2xl relative">
        <button onclick="document.getElementById('requestModal').classList.add('hidden')" class="absolute top-6 right-6 text-gray-400 hover:text-gray-600 transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
        <h2 class="text-3xl font-bold text-gray-800 mb-8">New Distribution Order</h2>
        <form method="POST" class="space-y-6">
            <input type="hidden" name="make_request" value="1">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2">Select Verified Land Plot</label>
                <select name="land_id" required class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none transition-all">
                    <?php 
                    $has_approved = false;
                    foreach ($lands as $land): 
                        if($land['status'] == 'approved'): 
                            $has_approved = true;
                    ?>
                        <option value="<?= $land['id'] ?>"><?= htmlspecialchars($land['upi']) ?> (<?= $land['area'] ?> Ha)</option>
                    <?php 
                        endif;
                    endforeach; 
                    if(!$has_approved):
                    ?>
                        <option disabled>No verified land plots found</option>
                    <?php endif; ?>
                </select>
                <?php if(!$has_approved): ?>
                    <p class="mt-2 text-xs text-red-500 italic">Please verify your land by UPI first.</p>
                <?php endif; ?>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2">Resource Type</label>
                <div class="grid grid-cols-2 gap-4">
                    <label class="cursor-pointer">
                        <input type="radio" name="item_type" value="seeds" checked class="hidden peer">
                        <div class="p-4 border-2 border-gray-100 rounded-xl text-center peer-checked:border-green-600 peer-checked:bg-green-50 transition-all">
                            <span class="block font-bold text-gray-700 peer-checked:text-green-800">Seeds</span>
                        </div>
                    </label>
                    <label class="cursor-pointer">
                        <input type="radio" name="item_type" value="fertilizer" class="hidden peer">
                        <div class="p-4 border-2 border-gray-100 rounded-xl text-center peer-checked:border-orange-600 peer-checked:bg-orange-50 transition-all">
                            <span class="block font-bold text-gray-700 peer-checked:text-orange-800">Fertilizer</span>
                        </div>
                    </label>
                </div>
            </div>
            <button type="submit" <?= !$has_approved ? 'disabled' : '' ?> class="w-full bg-blue-700 text-white py-4 rounded-xl font-bold text-lg hover:bg-blue-800 transition-all shadow-lg active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed">Send Order</button>
        </form>
    </div>
</div>

<script>
function markAsRead(notificationId) {
    // Create a simple form to mark notification as read
    const form = document.createElement('form');
    form.method = 'POST';
    form.style.display = 'none';
    
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'mark_read';
    input.value = notificationId;
    
    form.appendChild(input);
    document.body.appendChild(form);
    form.submit();
}
</script>
