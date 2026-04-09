<?php
// Prevent direct access
if (!defined('ACCESS_GRANTED')) {
    header("Location: ../dashboard.php");
    exit();
}

// Distributor Dashboard Logic
$user_id = $_SESSION['user_id'];

// Current view
$view = isset($_GET['view']) ? $_GET['view'] : 'orders';

// Handle stock request
if (isset($_POST['request_stock'])) {
    $item_type = $_POST['item_type'];
    $quantity = $_POST['quantity'];
    
    $stmt = $pdo->prepare("INSERT INTO stock_requests (distributor_id, item_type, requested_quantity, status) VALUES (?, ?, ?, 'pending')");
    $stmt->execute([$user_id, $item_type, $quantity]);
    $success_msg = "Stock request sent to Sector Manager for approval!";
}

// Handle order fulfillment and payment
if (isset($_POST['fulfill_order'])) {
    $request_id = $_POST['request_id'];
    $quantity_offered = $_POST['quantity_offered'];
    $amount_to_pay = $_POST['amount_to_pay'];
    $item_type = $_POST['item_type'];

    // Double check stock before fulfilling
    $stmt = $pdo->prepare("SELECT available_quantity FROM stocks WHERE distributor_id = ? AND item_type = ?");
    $stmt->execute([$user_id, $item_type]);
    $current_stock = $stmt->fetchColumn();

    if ($current_stock < $quantity_offered) {
        $error_msg = "Error: Insufficient stock to fulfill this order!";
    } else {
        // Update the request with offered quantity and amount
        $stmt = $pdo->prepare("UPDATE requests SET quantity_offered = ?, amount_paid = ?, payment_status = 'paid', status = 'distributed', distributor_id = ? WHERE id = ?");
        if ($stmt->execute([$quantity_offered, $amount_to_pay, $user_id, $request_id])) {
            // Deduct from stock
            $stmt = $pdo->prepare("UPDATE stocks SET available_quantity = available_quantity - ? WHERE distributor_id = ? AND item_type = ?");
            $stmt->execute([$quantity_offered, $user_id, $item_type]);
            $success_msg = "Order fulfilled and payment processed successfully!";
            $last_fulfilled_id = $request_id; // Capture ID for printing
        }
    }
}

// Handle order rejection
if (isset($_POST['reject_order'])) {
    $request_id = $_POST['request_id'];
    $rejection_reason = $_POST['rejection_reason'] ?? 'Insufficient stock';
    
    // Get farmer ID and order details for notification
    $stmt = $pdo->prepare("SELECT r.user_id, r.quantity, r.item_type, u.name as farmer_name FROM requests r JOIN users u ON r.user_id = u.id WHERE r.id = ?");
    $stmt->execute([$request_id]);
    $order_info = $stmt->fetch();
    
    // Update the request status to rejected
    $stmt = $pdo->prepare("UPDATE requests SET status = 'rejected', distributor_id = ? WHERE id = ?");
    if ($stmt->execute([$user_id, $request_id])) {
        // Create notification for the farmer
        if ($order_info) {
            try {
                $notification_title = "Order Rejected";
                $notification_message = sprintf(
                    "Your request for %s kg of %s has been rejected. Reason: %s",
                    number_format($order_info['quantity'], 2),
                    ucfirst($order_info['item_type']),
                    $rejection_reason
                );
                
                $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, related_id) VALUES (?, ?, ?, 'order_rejected', ?)");
                $stmt->execute([$order_info['user_id'], $notification_title, $notification_message, $request_id]);
            } catch (Exception $e) {
                // If notifications table doesn't exist, continue without notification
                // You can log the error if needed: error_log($e->getMessage());
            }
        }
        
        $success_msg = "Order rejected successfully! Farmer has been notified.";
    } else {
        $error_msg = "Error: Unable to reject the order. Please try again.";
    }
}

// Get current stocks
$stmt = $pdo->prepare("SELECT * FROM stocks WHERE distributor_id = ?");
$stmt->execute([$user_id]);
$stocks_raw = $stmt->fetchAll();
$current_stocks = ['seeds' => 0, 'fertilizer' => 0];
foreach($stocks_raw as $s) $current_stocks[$s['item_type']] = $s['available_quantity'];

// Get pricing settings
$stmt = $pdo->prepare("SELECT * FROM settings");
$stmt->execute();
$prices_raw = $stmt->fetchAll();
$prices = [];
foreach($prices_raw as $p) $prices[$p['item_type']] = $p['price_per_kg'];

// Get all pending orders from farmers (Flow: Farmer -> Distributor)
$stmt = $pdo->prepare("SELECT r.*, u.name as farmer_name, l.upi, l.district, l.sector FROM requests r JOIN users u ON r.user_id = u.id JOIN lands l ON r.land_id = l.id WHERE r.status = 'pending' ORDER BY r.created_at ASC");
$stmt->execute();
$pending_orders = $stmt->fetchAll();

// Get fulfillment history
$stmt = $pdo->prepare("SELECT r.*, u.name as farmer_name, l.upi, l.district, l.sector FROM requests r JOIN users u ON r.user_id = u.id JOIN lands l ON r.land_id = l.id WHERE r.status = 'distributed' AND r.distributor_id = ? ORDER BY r.created_at DESC");
$stmt->execute([$user_id]);
$history = $stmt->fetchAll();

// Get stock requests status
$stmt = $pdo->prepare("SELECT * FROM stock_requests WHERE distributor_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$user_id]);
$stock_requests = $stmt->fetchAll();
?>

<div class="flex flex-col lg:flex-row gap-8 -mt-6">
    <!-- Sidebar -->
    <aside class="w-full lg:w-72 shrink-0">
        <div class="bg-white rounded-3xl shadow-xl border border-gray-100 overflow-hidden sticky top-24">
            <div class="p-6 bg-blue-700 text-white">
                <h3 class="font-bold text-lg">Distributor Menu</h3>
                <p class="text-blue-100 text-xs opacity-80">Manage your operations</p>
            </div>
            <nav class="p-4 space-y-2">
                <a href="?view=orders" class="flex items-center gap-3 px-4 py-3 rounded-2xl transition-all <?= $view === 'orders' ? 'bg-blue-50 text-blue-700 font-bold shadow-sm' : 'text-gray-500 hover:bg-gray-50' ?>">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                    </svg>
                    Farmer Orders
                    <?php if(count($pending_orders) > 0): ?>
                        <span class="ml-auto bg-blue-600 text-white text-[10px] px-2 py-0.5 rounded-full"><?= count($pending_orders) ?></span>
                    <?php endif; ?>
                </a>
                <a href="?view=stock" class="flex items-center gap-3 px-4 py-3 rounded-2xl transition-all <?= $view === 'stock' ? 'bg-blue-50 text-blue-700 font-bold shadow-sm' : 'text-gray-500 hover:bg-gray-50' ?>">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                    </svg>
                    Manage Stock
                </a>
                <a href="?view=history" class="flex items-center gap-3 px-4 py-3 rounded-2xl transition-all <?= $view === 'history' ? 'bg-blue-50 text-blue-700 font-bold shadow-sm' : 'text-gray-500 hover:bg-gray-50' ?>">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                    </svg>
                    Distribution History
                </a>
            </nav>
        </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 space-y-8">
        <!-- Success Message -->
        <?php if (isset($success_msg)): ?>
            <div class="bg-green-100 border-l-4 border-green-500 p-6 rounded-2xl shadow-xl flex items-center justify-between gap-6 animate-in slide-in-from-top-4 duration-500">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 bg-green-500 text-white rounded-full flex items-center justify-center shadow-lg">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-green-800 font-black text-lg">Success!</p>
                        <p class="text-green-600 font-bold text-sm"><?= $success_msg ?></p>
                    </div>
                </div>
                <?php if (isset($last_fulfilled_id)): ?>
                    <a href="print_receipt.php?id=<?= $last_fulfilled_id ?>" target="_blank" class="bg-blue-700 hover:bg-blue-800 text-white px-8 py-4 rounded-2xl font-black shadow-xl shadow-blue-100 transition-all active:scale-95 flex items-center gap-3 uppercase text-xs tracking-widest whitespace-nowrap">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                        </svg>
                        Print Receipt
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Error Message -->
        <?php if (isset($error_msg)): ?>
            <div class="bg-red-100 border-l-4 border-red-500 p-4 rounded shadow-sm flex items-center gap-3">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
                <p class="text-red-700 font-medium"><?= $error_msg ?></p>
            </div>
        <?php endif; ?>

        <?php if ($view === 'orders'): ?>
            <!-- Farmer Orders View -->
            <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
                <div class="flex justify-between items-center mb-8">
                    <h2 class="text-3xl font-bold text-gray-800">Farmer Orders Queue</h2>
                    <span class="px-4 py-1.5 bg-blue-100 text-blue-700 rounded-full text-xs font-bold uppercase tracking-widest"><?= count($pending_orders) ?> Orders Pending</span>
                </div>
                <div class="overflow-x-auto rounded-2xl border border-gray-100">
                    <table class="w-full text-left">
                        <thead class="bg-gray-50 border-b border-gray-100">
                            <tr>
                                <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs">Season / Farmer / UPI</th>
                                <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs">Requested Qty</th>
                                <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs">System Estimate</th>
                                <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs">Amount to Pay</th>
                                <th class="px-6 py-4 font-bold text-gray-600 uppercase text-xs text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            <?php foreach ($pending_orders as $order): 
                                $requested = $order['quantity'];
                                $available = $current_stocks[$order['item_type']];
                                // We now use the full requested amount for calculation, but block if stock is low
                                $total_price = $requested * $prices[$order['item_type']];
                                $has_enough = $available >= $requested;
                            ?>
                                <tr class="hover:bg-gray-50/50 transition-colors">
                                    <td class="px-6 py-4">
                                        <span class="text-[10px] font-bold text-blue-600 uppercase tracking-widest mb-1 block"><?= htmlspecialchars($order['season']) ?></span>
                                        <span class="font-bold text-gray-800 block"><?= htmlspecialchars($order['farmer_name']) ?></span>
                                        <span class="text-[10px] text-gray-400 font-medium">UPI: <?= htmlspecialchars($order['upi']) ?></span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="px-3 py-1 bg-gray-100 text-gray-700 rounded-full text-xs font-bold">
                                            <?= number_format($requested, 2) ?> Kg <?= ucfirst($order['item_type']) ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex flex-col">
                                            <span class="font-bold <?= !$has_enough ? 'text-red-600' : 'text-green-700' ?>">
                                                <?= number_format($requested, 2) ?> Kg
                                            </span>
                                            <?php if(!$has_enough): ?>
                                                <span class="text-[10px] text-red-500 italic font-bold">Insufficient Stock (Available: <?= number_format($available, 2) ?> Kg)</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="text-xl font-black text-blue-900"><?= number_format($total_price, 0) ?></span>
                                        <span class="text-[10px] font-bold text-gray-400 uppercase">RWF</span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <?php if ($has_enough): ?>
                                            <button onclick='showReceipt(<?= json_encode([
                                                "id" => $order["id"],
                                                "farmer" => $order["farmer_name"],
                                                "upi" => $order["upi"],
                                                "item" => ucfirst($order["item_type"]),
                                                "item_type" => $order["item_type"],
                                                "qty" => number_format($requested, 2),
                                                "price" => number_format($total_price, 0),
                                    "raw_qty" => $requested,
                                    "raw_price" => $total_price,
                                    "available" => $available,
                                    "season" => $order["season"]
                                ]) ?>)' class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-xl font-bold shadow-lg shadow-blue-100 transition-all active:scale-95">
                                    Generate Receipt
                                </button>
                                        <?php else: ?>
                                            <div class="flex gap-2 justify-center">
                                                <button onclick='showRejectModal(<?= json_encode([
                                                    "id" => $order["id"],
                                                    "farmer" => $order["farmer_name"],
                                                    "upi" => $order["upi"],
                                                    "item" => ucfirst($order["item_type"]),
                                                    "requested_qty" => number_format($requested, 2),
                                                    "available_qty" => number_format($available, 2)
                                                ]) ?>)' class="bg-red-600 hover:bg-red-700 text-white px-4 py-2.5 rounded-xl font-bold shadow-lg shadow-red-100 transition-all active:scale-95 text-sm">
                                                    Reject
                                                </button>
                                                <button disabled class="bg-gray-400 cursor-not-allowed text-gray-200 px-4 py-2.5 rounded-xl font-bold text-sm">
                                                    Insufficient Stock
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($pending_orders)): ?>
                                <tr><td colspan="5" class="px-6 py-12 text-center text-gray-400 italic font-medium">No pending orders in the queue.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($view === 'stock'): ?>
            <!-- Stock Management View -->
            <div class="space-y-8">
                <div class="flex justify-between items-center">
                    <h2 class="text-3xl font-bold text-gray-800">Inventory Management</h2>
                    <span class="px-4 py-1.5 bg-blue-100 text-blue-700 rounded-full text-xs font-bold uppercase tracking-widest">Update your stock levels</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                    <div class="bg-gradient-to-br from-blue-700 to-blue-900 p-8 rounded-3xl shadow-xl text-white flex flex-col justify-between transform transition-transform hover:scale-[1.02]">
                        <div class="flex justify-between items-start">
                            <div>
                                <h3 class="text-lg font-semibold opacity-80 mb-2 text-blue-100">Available Seeds</h3>
                                <p class="text-5xl font-black"><?= number_format($current_stocks['seeds'], 2) ?> <span class="text-xl font-normal opacity-60 text-blue-200">Kg</span></p>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-2xl flex items-center justify-center backdrop-blur-md">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                                </svg>
                            </div>
                        </div>
                        <div class="mt-8 pt-4 border-t border-white/10 flex justify-between items-center">
                            <p class="text-xs font-bold uppercase tracking-widest opacity-60 text-blue-100">Market Price</p>
                            <p class="font-bold text-blue-100"><?= number_format($prices['seeds'], 0) ?> RWF/Kg</p>
                        </div>
                    </div>

                    <div class="bg-gradient-to-br from-orange-600 to-orange-800 p-8 rounded-3xl shadow-xl text-white flex flex-col justify-between transform transition-transform hover:scale-[1.02]">
                        <div class="flex justify-between items-start">
                            <div>
                                <h3 class="text-lg font-semibold opacity-80 mb-2 text-orange-100">Available Fertilizer</h3>
                                <p class="text-5xl font-black"><?= number_format($current_stocks['fertilizer'], 2) ?> <span class="text-xl font-normal opacity-60 text-orange-200">Kg</span></p>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-2xl flex items-center justify-center backdrop-blur-md">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                                </svg>
                            </div>
                        </div>
                        <div class="mt-8 pt-4 border-t border-white/10 flex justify-between items-center">
                            <p class="text-xs font-bold uppercase tracking-widest opacity-60 text-orange-100">Market Price</p>
                            <p class="font-bold text-orange-100"><?= number_format($prices['fertilizer'], 0) ?> RWF/Kg</p>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Request Stock Form -->
                    <div class="lg:col-span-1 bg-white p-8 rounded-3xl shadow-xl border border-gray-100 h-fit">
                        <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                            </svg>
                            Request New Stock
                        </h3>
                        <p class="text-xs text-gray-500 mb-6">Your request will be sent to the Sector Land Manager for approval.</p>
                        <form method="POST" class="space-y-6">
                            <input type="hidden" name="request_stock" value="1">
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-2">Item Category</label>
                                <select name="item_type" class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-2xl outline-none focus:ring-2 focus:ring-blue-500 focus:bg-white transition-all appearance-none cursor-pointer">
                                    <option value="seeds">🌱 Seeds</option>
                                    <option value="fertilizer">🧪 Fertilizer</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-2">Quantity to Request (Kg)</label>
                                <input type="number" step="0.01" name="quantity" required class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-2xl outline-none focus:ring-2 focus:ring-blue-500 focus:bg-white transition-all" placeholder="e.g. 500.00">
                            </div>
                            <button type="submit" class="w-full bg-blue-700 text-white py-4 rounded-2xl font-bold text-lg hover:bg-blue-800 transition-all active:scale-95 shadow-xl shadow-blue-100 flex items-center justify-center gap-2">
                                Send Request
                            </button>
                        </form>
                    </div>

                    <!-- Stock Status & Requests Table -->
                    <div class="lg:col-span-2 space-y-8">
                        <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
                            <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                Current Inventory Status
                            </h3>
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-gray-50 border-b border-gray-100">
                                        <tr>
                                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Resource</th>
                                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Available Qty</th>
                                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50">
                                        <?php foreach(['seeds', 'fertilizer'] as $type): 
                                            $qty = $current_stocks[$type];
                                            $status = $qty > 100 ? 'In Stock' : ($qty > 0 ? 'Low Stock' : 'Out of Stock');
                                            $statusColor = $qty > 100 ? 'bg-green-100 text-green-700' : ($qty > 0 ? 'bg-orange-100 text-orange-700' : 'bg-red-100 text-red-700');
                                        ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="flex items-center gap-3">
                                                        <div class="w-8 h-8 rounded-full <?= $type === 'seeds' ? 'bg-blue-100 text-blue-600' : 'bg-orange-100 text-orange-600' ?> flex items-center justify-center font-bold">
                                                            <?= strtoupper(substr($type, 0, 1)) ?>
                                                        </div>
                                                        <span class="font-bold text-gray-700"><?= ucfirst($type) ?></span>
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="font-black text-gray-900"><?= number_format($qty, 2) ?></span>
                                                    <span class="text-[10px] font-bold text-gray-400 uppercase">Kg</span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-widest <?= $statusColor ?>">
                                                        <?= $status ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Recent Stock Requests -->
                        <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
                            <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-orange-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                Recent Stock Requests
                            </h3>
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-gray-50 border-b border-gray-100">
                                        <tr>
                                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Date</th>
                                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Item</th>
                                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Qty</th>
                                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50">
                                        <?php foreach($stock_requests as $req): 
                                            $statusColor = $req['status'] === 'approved' ? 'bg-green-100 text-green-700' : ($req['status'] === 'pending' ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700');
                                        ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-xs text-gray-500">
                                                    <?= date('M d, H:i', strtotime($req['created_at'])) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="font-bold text-gray-700"><?= ucfirst($req['item_type']) ?></span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="font-bold text-gray-900"><?= number_format($req['requested_quantity'], 2) ?> Kg</span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="px-2 py-1 rounded-full text-[10px] font-bold uppercase tracking-widest <?= $statusColor ?>">
                                                        <?= $req['status'] ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if(empty($stock_requests)): ?>
                                            <tr><td colspan="4" class="px-6 py-8 text-center text-gray-400 italic">No recent requests.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        <?php elseif ($view === 'history'): ?>
            <!-- Fulfillment History View -->
            <div class="bg-white p-8 rounded-3xl shadow-lg border border-gray-100">
                <h2 class="text-2xl font-bold text-gray-800 mb-8 flex items-center gap-3">
                    <span class="w-10 h-10 bg-green-100 text-green-700 rounded-xl flex items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </span>
                    Complete Fulfillment History
                </h2>
                <div class="space-y-4">
                    <?php foreach ($history as $h): ?>
                        <div class="flex items-center gap-6 p-6 hover:bg-gray-50 rounded-2xl transition-all border border-gray-50 hover:border-gray-200">
                            <div class="w-14 h-14 bg-green-50 rounded-2xl flex items-center justify-center shrink-0 shadow-sm">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                </svg>
                            </div>
                            <div class="flex-1 min-w-0">
                                <span class="text-[10px] font-bold text-blue-600 uppercase tracking-widest block mb-1"><?= htmlspecialchars($h['season']) ?></span>
                                <p class="font-bold text-xl text-gray-800 truncate mb-1"><?= htmlspecialchars($h['farmer_name']) ?></p>
                                <div class="flex flex-wrap gap-x-4 gap-y-1">
                                    <span class="text-sm text-gray-500 font-medium">UPI: <?= htmlspecialchars($h['upi']) ?></span>
                                    <span class="text-sm text-blue-600 font-bold"><?= $h['quantity_offered'] ?>Kg <?= ucfirst($h['item_type']) ?></span>
                                    <span class="text-sm text-green-600 font-bold">Paid: <?= number_format($h['amount_paid'], 0) ?> RWF</span>
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <p class="text-xs font-bold text-gray-400 uppercase tracking-tighter mb-1"><?= date('M d, Y', strtotime($h['created_at'])) ?></p>
                                <p class="text-[10px] text-gray-400 font-medium uppercase tracking-widest mb-3"><?= date('H:i', strtotime($h['created_at'])) ?></p>
                                <a href="print_receipt.php?id=<?= $h['id'] ?>" target="_blank" class="inline-flex items-center gap-2 text-xs font-black text-blue-700 hover:text-blue-900 transition-colors uppercase tracking-widest bg-blue-50 px-3 py-1.5 rounded-lg border border-blue-100">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                    </svg>
                                    Print
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (empty($history)): ?>
                        <div class="text-center py-20 text-gray-400 italic">No distribution history found.</div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Receipt Modal -->
<div id="receiptModal" class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl w-full max-w-md shadow-2xl overflow-hidden">
        <div class="p-8 border-b-2 border-dashed border-gray-100">
            <div class="flex justify-between items-start mb-6">
                <div>
                    <h2 class="text-2xl font-black text-gray-900 uppercase tracking-tighter">Official Receipt</h2>
                    <p class="text-xs text-gray-400 font-bold uppercase tracking-widest mt-1">AgriDist Platform</p>
                </div>
                <div class="w-12 h-12 bg-blue-700 text-white rounded-xl flex items-center justify-center shadow-lg">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </div>
            
            <div class="space-y-6">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">Farmer</p>
                        <p id="receiptFarmer" class="font-bold text-gray-800"></p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">UPI</p>
                        <p id="receiptUPI" class="font-bold text-gray-800"></p>
                    </div>
                </div>
                <div>
                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">Season</p>
                    <p id="receiptSeason" class="font-bold text-blue-700"></p>
                </div>
                <div class="p-4 bg-gray-50 rounded-2xl border border-gray-100">
                    <div class="flex justify-between items-center mb-2">
                        <span id="receiptItem" class="font-bold text-gray-600"></span>
                        <span id="receiptQty" class="font-black text-gray-900"></span>
                    </div>
                    <div class="flex justify-between items-center pt-2 border-t border-gray-200">
                        <span class="text-xs font-bold text-gray-400 uppercase">Total Amount</span>
                        <span class="text-2xl font-black text-blue-700"><span id="receiptPrice"></span> <span class="text-xs font-bold uppercase">RWF</span></span>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="p-8 bg-gray-50 flex gap-4">
            <button onclick="document.getElementById('receiptModal').classList.add('hidden')" class="flex-1 px-6 py-4 border-2 border-gray-200 rounded-2xl font-bold text-gray-500 hover:bg-gray-100 transition-all">Cancel</button>
            <form method="POST" class="flex-1">
                <input type="hidden" name="fulfill_order" value="1">
                <input type="hidden" id="formRequestId" name="request_id">
                <input type="hidden" id="formQty" name="quantity_offered">
                <input type="hidden" id="formPrice" name="amount_to_pay">
                <input type="hidden" id="formItemType" name="item_type">
                <button type="submit" class="w-full bg-blue-700 text-white px-6 py-4 rounded-2xl font-bold shadow-xl shadow-blue-100 hover:bg-blue-800 transition-all active:scale-95">Approve & Pay</button>
            </form>
        </div>
    </div>
</div>

<!-- Rejection Modal -->
<div id="rejectModal" class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl w-full max-w-md shadow-2xl overflow-hidden">
        <div class="p-8 border-b-2 border-dashed border-gray-100">
            <div class="flex justify-between items-start mb-6">
                <div>
                    <h2 class="text-2xl font-black text-red-900 uppercase tracking-tighter">Reject Order</h2>
                    <p class="text-xs text-gray-400 font-bold uppercase tracking-widest mt-1">Confirm Rejection</p>
                </div>
                <div class="w-12 h-12 bg-red-600 text-white rounded-xl flex items-center justify-center shadow-lg">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </div>
            </div>
            
            <div class="space-y-6">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">Farmer</p>
                        <p id="rejectFarmer" class="font-bold text-gray-800"></p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">UPI</p>
                        <p id="rejectUPI" class="font-bold text-gray-800"></p>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">Requested</p>
                        <p id="rejectRequested" class="font-bold text-red-600"></p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">Available</p>
                        <p id="rejectAvailable" class="font-bold text-green-600"></p>
                    </div>
                </div>
                <div>
                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">Item</p>
                    <p id="rejectItem" class="font-bold text-gray-800"></p>
                </div>
                <div class="p-4 bg-red-50 rounded-2xl border border-red-100">
                    <p class="text-sm font-bold text-red-800 mb-3">Rejection Reason</p>
                    <form method="POST" class="space-y-4">
                        <input type="hidden" name="reject_order" value="1">
                        <input type="hidden" id="rejectRequestId" name="request_id">
                        <select name="rejection_reason" required class="w-full px-4 py-3 bg-white border border-red-200 rounded-2xl outline-none focus:ring-2 focus:ring-red-500">
                            <option value="">Select a reason...</option>
                            <option value="Insufficient stock">Insufficient stock available</option>
                            <option value="Season ended">Planting season has ended</option>
                            <option value="Quality issues">Quality issues with current stock</option>
                            <option value="Farmer not eligible">Farmer not eligible for this item</option>
                            <option value="Technical issues">Technical or system issues</option>
                            <option value="Other">Other reasons</option>
                        </select>
                        <div>
                            <textarea name="rejection_reason" rows="2" class="w-full px-4 py-3 bg-white border border-red-200 rounded-2xl outline-none focus:ring-2 focus:ring-red-500" placeholder="Additional comments (optional)..."></textarea>
                        </div>
                        <div class="flex gap-3">
                            <button type="button" onclick="document.getElementById('rejectModal').classList.add('hidden')" class="flex-1 px-6 py-3 border-2 border-gray-200 rounded-2xl font-bold text-gray-500 hover:bg-gray-100 transition-all">Cancel</button>
                            <button type="submit" class="flex-1 bg-red-600 text-white px-6 py-3 rounded-2xl font-bold shadow-xl shadow-red-100 hover:bg-red-700 transition-all active:scale-95">Reject Order</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function showReceipt(data) {
    // Check if available stock is enough for the requested quantity
    if (parseFloat(data.available) < parseFloat(data.raw_qty)) {
        alert("Error: There is no enough quantity in stock to fulfill this order. Current available: " + data.available + " Kg.");
        return;
    }

    document.getElementById('receiptFarmer').innerText = data.farmer;
    document.getElementById('receiptUPI').innerText = data.upi;
    document.getElementById('receiptSeason').innerText = data.season;
    document.getElementById('receiptItem').innerText = data.item;
    document.getElementById('receiptQty').innerText = data.qty + ' Kg';
    document.getElementById('receiptPrice').innerText = data.price;
    
    document.getElementById('formRequestId').value = data.id;
    document.getElementById('formQty').value = data.raw_qty;
    document.getElementById('formPrice').value = data.raw_price;
    document.getElementById('formItemType').value = data.item_type;
    
    document.getElementById('receiptModal').classList.remove('hidden');
}

function showRejectModal(data) {
    // Populate the rejection modal with order details
    document.getElementById('rejectFarmer').innerText = data.farmer;
    document.getElementById('rejectUPI').innerText = data.upi;
    document.getElementById('rejectRequested').innerText = data.requested_qty + ' Kg';
    document.getElementById('rejectAvailable').innerText = data.available_qty + ' Kg';
    document.getElementById('rejectItem').innerText = data.item;
    
    // Set the request ID for the form
    document.getElementById('rejectRequestId').value = data.id;
    
    // Show the rejection modal
    document.getElementById('rejectModal').classList.remove('hidden');
}
</script>

