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

// Handle Land Registration
if (isset($_POST['register_verified_land'])) {
    try {
        $upi = $_POST['upi'];
        $area = $_POST['area'];
        $district = $_POST['district'];
        $sector = $_POST['sector'];
        $cell = $_POST['cell'];
        $village = $_POST['village'];
        $land_usage = $_POST['land_usage'];

        $stmt = $pdo->prepare("SELECT * FROM lands WHERE upi = ?");
        $stmt->execute([$upi]);
        if ($stmt->fetch()) {
            $error_msg = "This land plot is already registered in the system.";
        } else {
            $stmt = $pdo->prepare("INSERT INTO lands (user_id, upi, area, district, sector, cell, village, land_usage, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'approved')");
            $stmt->execute([$user_id, $upi, $area, $district, $sector, $cell, $village, $land_usage]);
            $success_msg = "Land plot successfully registered and approved!";
        }
    } catch (Exception $e) {
        $error_msg = "Error registering land: " . $e->getMessage();
    }
}

// Handle New Order Request
if (isset($_POST['make_request'])) {
    try {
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
            
            $stmt = $pdo->prepare("INSERT INTO requests (user_id, land_id, item_type, quantity, season) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$user_id, $land_id, $item_type, $quantity, $current_season]);
            $success_msg = "Order for $item_type sent to distributor successfully for $current_season!";
        } else {
            $error_msg = "Unable to process order. Please try again.";
        }
    } catch (Exception $e) {
        $error_msg = "Error creating order: " . $e->getMessage();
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
            
            // Mark the old rejected request as processed to avoid confusion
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

// Get user's lands
try {
    $stmt = $pdo->prepare("SELECT * FROM lands WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $lands = $stmt->fetchAll();
} catch (Exception $e) {
    $lands = [];
    error_log("Lands query failed: " . $e->getMessage());
}

// Get settings for display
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
    // Ensure default values if settings are missing
    if (!isset($allocations['seeds'])) $allocations['seeds'] = 50;
    if (!isset($allocations['fertilizer'])) $allocations['fertilizer'] = 100;
} catch (Exception $e) {
    $allocations = ['seeds' => 50, 'fertilizer' => 100]; // Default values
    error_log("Settings query failed: " . $e->getMessage());
}

// Get user's requests
try {
    $stmt = $pdo->prepare("SELECT r.*, l.upi, l.district, l.sector FROM requests r LEFT JOIN lands l ON r.land_id = l.id WHERE r.user_id = ?");
    $stmt->execute([$user_id]);
    $requests = $stmt->fetchAll();
} catch (Exception $e) {
    $requests = [];
    error_log("Requests query failed: " . $e->getMessage());
}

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

<!-- Professional Header -->
<div class="bg-gradient-to-r from-green-600 to-emerald-700 rounded-3xl shadow-2xl p-8 mb-8 text-white">
    <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-6">
        <div>
            <h1 class="text-4xl font-black mb-2 tracking-tight">Farmer Dashboard</h1>
            <p class="text-green-100 text-lg opacity-90">Manage your agricultural resources and requests</p>
            <div class="flex items-center gap-4 mt-4">
                <div class="bg-white/20 backdrop-blur-sm px-4 py-2 rounded-full">
                    <span class="text-sm font-semibold">Welcome, <?= htmlspecialchars($farmer_name) ?></span>
                </div>
                <div class="bg-white/20 backdrop-blur-sm px-4 py-2 rounded-full">
                    <span class="text-sm font-semibold"><?= $current_season ?></span>
                </div>
            </div>
        </div>
        <div class="flex items-center gap-3 bg-white/10 backdrop-blur-sm p-4 rounded-2xl">
            <div class="w-12 h-12 bg-white/20 rounded-xl flex items-center justify-center">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                </svg>
            </div>
            <div>
                <p class="text-sm text-green-100">Total Lands</p>
                <p class="text-2xl font-bold"><?= count($lands) ?></p>
            </div>
        </div>
    </div>
</div>

<!-- Messages -->
<?php if ($error_msg): ?>
    <div class="bg-red-50 border-2 border-red-200 p-6 rounded-2xl shadow-lg flex items-center gap-4 animate-in slide-in-from-top-4 duration-500">
        <div class="w-12 h-12 bg-red-100 text-red-600 rounded-xl flex items-center justify-center flex-shrink-0">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
        </div>
        <div class="flex-1">
            <h3 class="font-bold text-red-800 mb-1">Error</h3>
            <p class="text-red-700"><?= $error_msg ?></p>
        </div>
    </div>
<?php endif; ?>
<?php if ($success_msg): ?>
    <div class="bg-green-50 border-2 border-green-200 p-6 rounded-2xl shadow-lg flex items-center gap-4 animate-in slide-in-from-top-4 duration-500">
        <div class="w-12 h-12 bg-green-100 text-green-600 rounded-xl flex items-center justify-center flex-shrink-0">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
        </div>
        <div class="flex-1">
            <h3 class="font-bold text-green-800 mb-1">Success</h3>
            <p class="text-green-700"><?= $success_msg ?></p>
        </div>
    </div>
<?php endif; ?>

    <!-- Notifications Section -->
    <?php if (!empty($notifications)): ?>
        <div class="bg-gradient-to-r from-amber-50 to-orange-50 border-2 border-amber-200 p-6 rounded-3xl shadow-xl">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 bg-gradient-to-br from-amber-500 to-orange-600 text-white rounded-2xl flex items-center justify-center shadow-lg">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-2xl font-bold text-amber-900">Notifications</h3>
                        <p class="text-amber-700 text-sm">Important updates for your farm</p>
                    </div>
                </div>
                <div class="bg-amber-600 text-white px-4 py-2 rounded-full shadow-lg">
                    <span class="font-bold text-sm"><?= count($notifications) ?> New</span>
                </div>
            </div>
            
            <div class="space-y-4">
                <?php foreach ($notifications as $notification): ?>
                    <div class="bg-white p-5 rounded-2xl border border-amber-100 hover:shadow-lg transition-all duration-300 hover:border-amber-200">
                        <div class="flex items-start gap-4">
                            <div class="w-10 h-10 bg-gradient-to-br <?php echo $notification['type'] === 'order_rejected' ? 'from-red-100 to-red-200 text-red-600' : 'from-blue-100 to-blue-200 text-blue-600'; ?> rounded-xl flex items-center justify-center flex-shrink-0 shadow-sm">
                                <?php if ($notification['type'] === 'order_rejected'): ?>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                <?php else: ?>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                <?php endif; ?>
                            </div>
                            <div class="flex-1">
                                <h4 class="font-bold text-gray-900 text-lg"><?= htmlspecialchars($notification['title']) ?></h4>
                                <p class="text-gray-700 mt-2 leading-relaxed"><?= htmlspecialchars($notification['message']) ?></p>
                                <div class="flex items-center justify-between mt-4">
                                    <span class="text-xs text-gray-500 font-medium"><?= date('F j, Y \a\t g:i A', strtotime($notification['created_at'])) ?></span>
                                    <button onclick="markAsRead(<?= $notification['id'] ?>)" class="bg-amber-100 hover:bg-amber-200 text-amber-700 px-4 py-2 rounded-xl font-semibold text-sm transition-colors duration-200">
                                        Mark as read
                                    </button>
                                </div>
                            </div>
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
    <div class="bg-white p-8 rounded-3xl shadow-2xl border border-gray-100">
        <div class="flex items-start justify-between mb-8">
            <div>
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-12 h-12 bg-gradient-to-br from-green-500 to-emerald-600 text-white rounded-2xl flex items-center justify-center shadow-lg">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-3xl font-black text-gray-900">Verify Your Land</h2>
                        <p class="text-gray-600 font-medium">Land Registration System</p>
                    </div>
                </div>
                <p class="text-gray-600 leading-relaxed max-w-2xl">Enter your Unique Parcel Identifier (UPI) to retrieve and verify your land information from the institutional records. This ensures your land is properly registered in the agricultural system.</p>
            </div>
            <div class="hidden lg:block">
                <div class="bg-gradient-to-br from-green-50 to-emerald-50 p-6 rounded-2xl border border-green-200">
                    <h4 class="font-bold text-green-800 mb-2">Quick Guide</h4>
                    <ul class="text-sm text-green-700 space-y-1">
                        <li>Enter your UPI number</li>
                        <li>Click verify to search</li>
                        <li>Register your land if found</li>
                    </ul>
                </div>
            </div>
        </div>
        
        <form method="POST" class="bg-gradient-to-r from-gray-50 to-gray-100 p-6 rounded-2xl mb-8">
            <div class="flex flex-col md:flex-row gap-4">
                <div class="flex-1 relative">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <input type="text" name="upi" placeholder="Enter UPI (e.g., 4/04/10/05/1234)" required class="w-full pl-12 pr-4 py-4 bg-white border border-gray-300 rounded-2xl focus:ring-2 focus:ring-green-500 focus:border-green-500 outline-none transition-all text-lg font-medium placeholder-gray-400">
                </div>
                <button type="submit" name="verify_upi" class="bg-gradient-to-r from-green-600 to-emerald-600 hover:from-green-700 hover:to-emerald-700 text-white px-8 py-4 rounded-2xl font-bold text-lg transition-all shadow-lg hover:shadow-xl active:scale-95 flex items-center gap-3">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    Verify UPI
                </button>
            </div>
        </form>

        <?php if ($upi_search_result): ?>
            <div class="bg-gradient-to-br from-green-50 to-emerald-50 border-2 border-green-300 p-8 rounded-3xl shadow-xl animate-in fade-in slide-in-from-top-4 duration-500">
                <div class="flex items-center gap-3 mb-6">
                    <div class="w-10 h-10 bg-green-600 text-white rounded-xl flex items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-2xl font-bold text-green-900">Land Information Found</h3>
                        <p class="text-green-700">UPI verified successfully in institutional records</p>
                    </div>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <div class="bg-white p-6 rounded-2xl border border-green-200 shadow-sm">
                        <div class="flex items-center gap-2 mb-3">
                            <div class="w-8 h-8 bg-green-100 text-green-600 rounded-lg flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                            </div>
                            <p class="text-xs font-bold text-green-600 uppercase tracking-wider">Owner Name</p>
                        </div>
                        <p class="text-xl font-bold text-gray-900"><?= htmlspecialchars($upi_search_result['owner_name']) ?></p>
                    </div>
                    
                    <div class="bg-white p-6 rounded-2xl border border-green-200 shadow-sm">
                        <div class="flex items-center gap-2 mb-3">
                            <div class="w-8 h-8 bg-blue-100 text-blue-600 rounded-lg flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                                </svg>
                            </div>
                            <p class="text-xs font-bold text-green-600 uppercase tracking-wider">UPI Number</p>
                        </div>
                        <p class="text-xl font-bold text-gray-900 font-mono"><?= htmlspecialchars($upi_search_result['upi']) ?></p>
                    </div>
                    
                    <div class="bg-white p-6 rounded-2xl border border-green-200 shadow-sm">
                        <div class="flex items-center gap-2 mb-3">
                            <div class="w-8 h-8 bg-purple-100 text-purple-600 rounded-lg flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                                </svg>
                            </div>
                            <p class="text-xs font-bold text-green-600 uppercase tracking-wider">Total Area</p>
                        </div>
                        <p class="text-xl font-bold text-gray-900"><?= number_format($upi_search_result['area'], 2) ?> Ha</p>
                    </div>
                    
                    <div class="bg-white p-6 rounded-2xl border border-green-200 shadow-sm lg:col-span-2">
                        <div class="flex items-center gap-2 mb-3">
                            <div class="w-8 h-8 bg-orange-100 text-orange-600 rounded-lg flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                            </div>
                            <p class="text-xs font-bold text-green-600 uppercase tracking-wider">Location Details</p>
                        </div>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <div>
                                <p class="text-xs text-gray-500 mb-1">District</p>
                                <p class="font-semibold text-gray-900"><?= htmlspecialchars($upi_search_result['district']) ?></p>
                            </div>
                            <div>
                                <p class="text-xs text-gray-500 mb-1">Sector</p>
                                <p class="font-semibold text-gray-900"><?= htmlspecialchars($upi_search_result['sector']) ?></p>
                            </div>
                            <div>
                                <p class="text-xs text-gray-500 mb-1">Cell</p>
                                <p class="font-semibold text-gray-900"><?= htmlspecialchars($upi_search_result['cell']) ?></p>
                            </div>
                            <div>
                                <p class="text-xs text-gray-500 mb-1">Village</p>
                                <p class="font-semibold text-gray-900"><?= htmlspecialchars($upi_search_result['village']) ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white p-6 rounded-2xl border border-green-200 shadow-sm">
                        <div class="flex items-center gap-2 mb-3">
                            <div class="w-8 h-8 bg-teal-100 text-teal-600 rounded-lg flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3" />
                                </svg>
                            </div>
                            <p class="text-xs font-bold text-green-600 uppercase tracking-wider">Land Usage</p>
                        </div>
                        <p class="text-xl font-bold text-gray-900"><?= htmlspecialchars($upi_search_result['land_usage']) ?></p>
                    </div>
                    
                    <div class="flex items-end">
                        <form method="POST" class="w-full">
                            <input type="hidden" name="upi" value="<?= htmlspecialchars($upi_search_result['upi']) ?>">
                            <input type="hidden" name="area" value="<?= $upi_search_result['area'] ?>">
                            <input type="hidden" name="district" value="<?= htmlspecialchars($upi_search_result['district']) ?>">
                            <input type="hidden" name="sector" value="<?= htmlspecialchars($upi_search_result['sector']) ?>">
                            <input type="hidden" name="cell" value="<?= htmlspecialchars($upi_search_result['cell']) ?>">
                            <input type="hidden" name="village" value="<?= htmlspecialchars($upi_search_result['village']) ?>">
                            <input type="hidden" name="land_usage" value="<?= htmlspecialchars($upi_search_result['land_usage']) ?>">
                            <button type="submit" name="register_verified_land" class="w-full bg-gradient-to-r from-green-600 to-emerald-600 hover:from-green-700 hover:to-emerald-700 text-white px-6 py-4 rounded-2xl font-bold transition-all shadow-lg hover:shadow-xl active:scale-95 flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                Register This Land
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Allocation Information Banner -->
    <div class="bg-gradient-to-r from-blue-50 to-indigo-50 border-2 border-blue-200 p-8 rounded-3xl shadow-xl">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-6">
                <div class="w-16 h-16 bg-gradient-to-br from-blue-500 to-indigo-600 text-white rounded-2xl flex items-center justify-center shadow-lg">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-2xl font-bold text-blue-900 mb-2">Current Distribution Rates</h3>
                    <p class="text-blue-700 text-lg font-medium">Standard allocation rates for the <?= $current_season ?></p>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-6">
                <div class="bg-white p-4 rounded-2xl border border-blue-200 shadow-sm">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 bg-green-100 text-green-600 rounded-xl flex items-center justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                            </svg>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500 uppercase tracking-wider font-semibold">Seeds</p>
                            <p class="text-2xl font-bold text-green-700"><?= number_format($allocations['seeds']) ?> <span class="text-sm font-normal text-gray-600">kg/Ha</span></p>
                        </div>
                    </div>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-blue-200 shadow-sm">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 bg-purple-100 text-purple-600 rounded-xl flex items-center justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                            </svg>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500 uppercase tracking-wider font-semibold">Fertilizer</p>
                            <p class="text-2xl font-bold text-purple-700"><?= number_format($allocations['fertilizer']) ?> <span class="text-sm font-normal text-gray-600">kg/Ha</span></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Stats Row -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
        <div class="bg-gradient-to-br from-green-600 to-emerald-700 p-8 rounded-3xl shadow-2xl text-white relative overflow-hidden">
            <div class="absolute top-0 right-0 w-32 h-32 bg-white/10 rounded-full -mr-16 -mt-16"></div>
            <div class="relative z-10">
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-12 h-12 bg-white/20 backdrop-blur-sm rounded-xl flex items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold opacity-90">Total Verified Area</h3>
                        <p class="text-green-100 text-sm opacity-80">Your registered agricultural land</p>
                    </div>
                </div>
                <div class="flex items-baseline gap-2">
                    <span class="text-6xl font-black">
                        <?php
                        $total_area = 0;
                        if (isset($lands) && is_array($lands)) {
                            foreach($lands as $l) if($l['status'] == 'approved') $total_area += $l['area'];
                        }
                        echo number_format($total_area, 1);
                        ?>
                    </span>
                    <span class="text-2xl font-semibold opacity-80">Hectares</span>
                </div>
            </div>
        </div>
        
        <div class="bg-gradient-to-br from-blue-600 to-indigo-700 p-8 rounded-3xl shadow-2xl text-white relative overflow-hidden">
            <div class="absolute top-0 right-0 w-32 h-32 bg-white/10 rounded-full -mr-16 -mt-16"></div>
            <div class="relative z-10">
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-12 h-12 bg-white/20 backdrop-blur-sm rounded-xl flex items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold opacity-90">Pending Orders</h3>
                        <p class="text-blue-100 text-sm opacity-80">Awaiting distributor approval</p>
                    </div>
                </div>
                <div class="flex items-baseline gap-2">
                    <span class="text-6xl font-black">
                        <?php
                        $pending = 0;
                        if (isset($requests) && is_array($requests)) {
                            foreach($requests as $r) if($r['status'] == 'pending') $pending++;
                        }
                        echo $pending;
                        ?>
                    </span>
                    <span class="text-2xl font-semibold opacity-80">Orders</span>
                </div>
            </div>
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
                        <?php if (isset($lands) && is_array($lands) && !empty($lands)): ?>
                            <?php foreach ($lands as $land): ?>
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="px-6 py-4">
                                        <span class="text-gray-800 font-bold block"><?= htmlspecialchars($land['upi']) ?></span>
                                        <span class="text-[10px] text-gray-400"><?= htmlspecialchars($land['district']) ?>, <?= htmlspecialchars($land['sector']) ?></span>
                                    </td>
                                    <td class="px-6 py-4 text-gray-800"><?= number_format($land['area'], 2) ?></td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="text-xs px-2 py-1 bg-blue-100 text-blue-700 rounded-full font-bold">
                                            Seeds: <?= number_format($land['area'] * $allocations['seeds'], 2) ?>kg
                                        </span>
                                        <span class="text-xs px-2 py-1 bg-purple-100 text-purple-700 rounded-full font-bold ml-1">
                                            Fertilizer: <?= number_format($land['area'] * $allocations['fertilizer'], 2) ?>kg
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="3" class="px-6 py-12 text-center text-gray-400 italic">No verified lands found. Please verify and register your land plots.</td></tr>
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
                                        <?= $req['status'] == 'distributed' ? 'bg-blue-100 text-blue-700' : ($req['status'] == 'approved' ? 'bg-green-100 text-green-700' : ($req['status'] == 'rejected' ? 'bg-red-100 text-red-700' : ($req['status'] == 're_requested' ? 'bg-gray-100 text-gray-700' : 'bg-yellow-100 text-yellow-700')) ?>">
                                        <?= ucfirst(str_replace('_', ' ', $req['status'])) ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <?php if ($req['status'] == 'rejected'): ?>
                                        <button onclick="openReRequestModal(<?= $req['id'] ?>, <?= $req['land_id'] ?>, '<?= $req['item_type'] ?>', '<?= htmlspecialchars($req['upi'] ?? 'N/A') ?>')" class="bg-orange-500 hover:bg-orange-600 text-white px-3 py-1 rounded-lg text-xs font-medium transition-all">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 inline mr-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                            </svg>
                                            Re-request
                                        </button>
                                    <?php elseif ($req['status'] == 're_requested'): ?>
                                        <span class="text-xs text-gray-500 italic">Already re-requested</span>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-400">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($requests)): ?>
                            <tr><td colspan="4" class="px-6 py-12 text-center text-gray-400 italic">No orders found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- New Request Modal -->
<div id="requestModal" class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full p-6">
        <div class="flex items-center justify-between mb-6">
            <h2 class="text-3xl font-bold text-gray-800">New Distribution Order</h2>
            <button onclick="document.getElementById('requestModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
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
                <div class="space-y-3">
                    <label class="flex items-center p-3 border-2 border-gray-200 rounded-xl cursor-pointer hover:border-blue-500 peer-checked:border-blue-500 peer-checked:bg-blue-50 transition-all">
                        <input type="radio" name="item_type" value="seeds" required class="mr-3">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 bg-green-100 text-green-600 rounded-lg flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                                </svg>
                            </div>
                            <span class="block font-bold text-gray-700 peer-checked:text-blue-800">Seeds</span>
                        </div>
                    </label>
                    <label class="flex items-center p-3 border-2 border-gray-200 rounded-xl cursor-pointer hover:border-blue-500 peer-checked:border-blue-500 peer-checked:bg-blue-50 transition-all">
                        <input type="radio" name="item_type" value="fertilizer" required class="mr-3">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 bg-orange-100 text-orange-600 rounded-lg flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                                </svg>
                            </div>
                            <span class="block font-bold text-gray-700 peer-checked:text-blue-800">Fertilizer</span>
                        </div>
                    </label>
                </div>
            </div>
            <button type="submit" <?= !$has_approved ? 'disabled' : '' ?> class="w-full bg-blue-700 text-white py-4 rounded-xl font-bold text-lg hover:bg-blue-800 transition-all shadow-lg active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed">Send Order</button>
        </form>
    </div>
</div>

<!-- Re-request Modal -->
<div id="reRequestModal" class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full p-6">
        <div class="flex items-center justify-between mb-6">
            <h3 class="text-2xl font-bold text-gray-900">Re-request Order</h3>
            <button onclick="closeReRequestModal()" class="text-gray-400 hover:text-gray-600">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
        
        <div class="mb-6">
            <div class="bg-orange-50 border-2 border-orange-200 p-4 rounded-2xl mb-4">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-8 h-8 bg-orange-100 text-orange-600 rounded-lg flex items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                    <div>
                        <h4 class="font-bold text-orange-900">Previous Request Rejected</h4>
                        <p class="text-orange-700 text-sm">You can submit a new request for this item</p>
                    </div>
                </div>
            </div>
            
            <div class="space-y-3">
                <div>
                    <p class="text-sm text-gray-600">Land UPI:</p>
                    <p id="reRequestUPI" class="font-semibold text-gray-900"></p>
                </div>
                <div>
                    <p class="text-sm text-gray-600">Item Type:</p>
                    <p id="reRequestItem" class="font-semibold text-gray-900"></p>
                </div>
            </div>
        </div>
        
        <form method="POST" id="reRequestForm">
            <input type="hidden" id="rejected_request_id" name="rejected_request_id">
            <input type="hidden" id="re_request_land_id" name="land_id">
            <input type="hidden" id="re_request_item_type" name="item_type">
            
            <div class="flex gap-3">
                <button type="button" onclick="closeReRequestModal()" class="flex-1 bg-gray-200 hover:bg-gray-300 text-gray-800 px-4 py-3 rounded-2xl font-bold transition-all">
                    Cancel
                </button>
                <button type="submit" name="re_request_item" class="flex-1 bg-orange-500 hover:bg-orange-600 text-white px-4 py-3 rounded-2xl font-bold transition-all">
                    Submit New Request
                </button>
            </div>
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

function openReRequestModal(requestId, landId, itemType, upi) {
    document.getElementById('reRequestModal').classList.remove('hidden');
    document.getElementById('reRequestModal').classList.add('flex');
    document.getElementById('rejected_request_id').value = requestId;
    document.getElementById('re_request_land_id').value = landId;
    document.getElementById('re_request_item_type').value = itemType;
    document.getElementById('reRequestUPI').textContent = upi;
    document.getElementById('reRequestItem').textContent = itemType.charAt(0).toUpperCase() + itemType.slice(1);
}

function closeReRequestModal() {
    document.getElementById('reRequestModal').classList.add('hidden');
    document.getElementById('reRequestModal').classList.remove('flex');
}
</script>
