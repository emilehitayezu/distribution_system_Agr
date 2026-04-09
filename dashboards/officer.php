<?php
// Prevent direct access
if (!defined('ACCESS_GRANTED')) {
    header("Location: ../dashboard.php");
    exit();
}

// Officer Dashboard Logic
$user_id = $_SESSION['user_id'];

// Current view
$view = isset($_GET['view']) ? $_GET['view'] : 'lands';

// Handle system settings update
if (isset($_POST['update_settings'])) {
    $item_type = $_POST['item_type'];
    $qty_per_ha = $_POST['quantity_per_hectare'];
    $price_per_kg = $_POST['price_per_kg'];
    
    $stmt = $pdo->prepare("UPDATE settings SET quantity_per_hectare = ?, price_per_kg = ? WHERE item_type = ?");
    $stmt->execute([$qty_per_ha, $price_per_kg, $item_type]);
    $success_msg = "System settings for " . ucfirst($item_type) . " updated successfully!";
}

// Handle land registration by officer
if (isset($_POST['register_land'])) {
    $farmer_id = $_POST['farmer_id'];
    $upi = $_POST['upi'];
    $area = $_POST['area'];
    $district = $_POST['district'];
    $sector = $_POST['sector'];
    $cell = $_POST['cell'];
    $village = $_POST['village'];
    $land_usage = $_POST['land_usage'];
    
    // Check if land already exists in the system
    $stmt = $pdo->prepare("SELECT * FROM lands WHERE upi = ?");
    $stmt->execute([$upi]);
    if ($stmt->fetch()) {
        $error = "Land with UPI $upi is already registered in the system!";
    } else {
        $stmt = $pdo->prepare("INSERT INTO lands (user_id, upi, area, district, sector, cell, village, land_usage, status, approved_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'approved', ?)");
        $stmt->execute([$farmer_id, $upi, $area, $district, $sector, $cell, $village, $land_usage, $user_id]);
        $success_msg = "Institutional record registered successfully!";
    }
}

// Handle UPI Search
$search_result = null;
if (isset($_GET['search_upi'])) {
    $upi_query = trim($_GET['search_upi']);
    $stmt = $pdo->prepare("SELECT * FROM Lands_information WHERE upi = ?");
    $stmt->execute([$upi_query]);
    $search_result = $stmt->fetch();
}

// Handle land approval (still kept for any edge cases)
if (isset($_POST['approve_land'])) {
    $land_id = $_POST['land_id'];
    $status = $_POST['status'];
    $stmt = $pdo->prepare("UPDATE lands SET status = ?, approved_by = ? WHERE id = ?");
    $stmt->execute([$status, $user_id, $land_id]);
}

// Handle request approval
if (isset($_POST['approve_request'])) {
    $request_id = $_POST['request_id'];
    $status = $_POST['status'];
    $stmt = $pdo->prepare("UPDATE requests SET status = ? WHERE id = ?");
    $stmt->execute([$status, $request_id]);
}

// Handle stock request approval
if (isset($_POST['approve_stock_request'])) {
    $request_id = $_POST['request_id'];
    $status = $_POST['status'];
    
    if ($status === 'approved') {
        // Get request details
        $stmt = $pdo->prepare("SELECT * FROM stock_requests WHERE id = ?");
        $stmt->execute([$request_id]);
        $req = $stmt->fetch();
        
        if ($req) {
            // Update distributor's stock
            $stmt = $pdo->prepare("SELECT * FROM stocks WHERE distributor_id = ? AND item_type = ?");
            $stmt->execute([$req['distributor_id'], $req['item_type']]);
            $stock = $stmt->fetch();
            
            if ($stock) {
                $stmt = $pdo->prepare("UPDATE stocks SET available_quantity = available_quantity + ? WHERE id = ?");
                $stmt->execute([$req['requested_quantity'], $stock['id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO stocks (distributor_id, item_type, available_quantity) VALUES (?, ?, ?)");
                $stmt->execute([$req['distributor_id'], $req['item_type'], $req['requested_quantity']]);
            }
            
            // Mark request as approved
            $stmt = $pdo->prepare("UPDATE stock_requests SET status = 'approved', officer_id = ? WHERE id = ?");
            $stmt->execute([$user_id, $request_id]);
            $success_msg = "Stock request approved and inventory updated!";
        }
    } else {
        $stmt = $pdo->prepare("UPDATE stock_requests SET status = 'rejected', officer_id = ? WHERE id = ?");
        $stmt->execute([$user_id, $request_id]);
        $success_msg = "Stock request rejected.";
    }
}

// Get all farmers for land registration
$stmt = $pdo->prepare("SELECT id, name FROM users WHERE role = 'farmer' ORDER BY name");
$stmt->execute();
$farmers = $stmt->fetchAll();

// Get all pending lands
$stmt = $pdo->prepare("SELECT l.*, u.name as farmer_name FROM lands l JOIN users u ON l.user_id = u.id WHERE l.status = 'pending'");
$stmt->execute();
$pending_lands = $stmt->fetchAll();

// Get all pending stock requests from distributors
$stmt = $pdo->prepare("SELECT sr.*, u.name as distributor_name FROM stock_requests sr JOIN users u ON sr.distributor_id = u.id WHERE sr.status = 'pending' ORDER BY sr.created_at ASC");
$stmt->execute();
$pending_stock_requests = $stmt->fetchAll();

// Sector Land Manager Features
// Get sector-wise statistics
$sector_stats = [];
$stmt = $pdo->prepare("
    SELECT 
        sector,
        COUNT(*) as total_lands,
        SUM(area) as total_area,
        COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_lands,
        SUM(CASE WHEN status = 'approved' THEN area ELSE 0 END) as approved_area,
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_lands,
        SUM(CASE WHEN status = 'pending' THEN area ELSE 0 END) as pending_area
    FROM lands 
    GROUP BY sector 
    ORDER BY total_area DESC
");
$stmt->execute();
$sector_stats = $stmt->fetchAll();

// Get sector performance metrics
$sector_performance = [];
$stmt = $pdo->prepare("
    SELECT 
        l.sector,
        COUNT(r.id) as total_requests,
        SUM(CASE WHEN r.status = 'approved' THEN 1 ELSE 0 END) as approved_requests,
        SUM(CASE WHEN r.status = 'distributed' THEN 1 ELSE 0 END) as distributed_requests,
        SUM(r.quantity) as total_quantity_requested,
        SUM(CASE WHEN r.status = 'approved' THEN r.quantity ELSE 0 END) as total_quantity_approved
    FROM lands l
    LEFT JOIN requests r ON l.id = r.land_id
    GROUP BY l.sector
    ORDER BY total_requests DESC
");
$stmt->execute();
$sector_performance = $stmt->fetchAll();

// Handle sector-based filtering
$selected_sector = isset($_GET['filter_sector']) ? $_GET['filter_sector'] : '';
$sector_lands = [];
if (!empty($selected_sector)) {
    $stmt = $pdo->prepare("
        SELECT l.*, u.name as farmer_name 
        FROM lands l 
        JOIN users u ON l.user_id = u.id 
        WHERE l.sector = ? 
        ORDER BY l.created_at DESC
    ");
    $stmt->execute([$selected_sector]);
    $sector_lands = $stmt->fetchAll();
}

// Get all unique sectors for filter dropdown
$stmt = $pdo->prepare("SELECT DISTINCT sector FROM lands ORDER BY sector");
$stmt->execute();
$available_sectors = $stmt->fetchAll();

// Handle sector land status updates
if (isset($_POST['update_sector_land_status'])) {
    $land_id = $_POST['land_id'];
    $new_status = $_POST['new_status'];
    $notes = $_POST['notes'] ?? '';
    
    $stmt = $pdo->prepare("UPDATE lands SET status = ? WHERE id = ?");
    $stmt->execute([$new_status, $land_id]);
    
    // Log the status change (you could create a separate table for audit trail)
    $success_msg = "Land status updated to $new_status successfully!";
}

// Handle bulk sector operations
if (isset($_POST['bulk_sector_action'])) {
    $action = $_POST['action'];
    $sector = $_POST['target_sector'];
    
    if ($action === 'approve_all_pending') {
        $stmt = $pdo->prepare("UPDATE lands SET status = 'approved', approved_by = ? WHERE sector = ? AND status = 'pending'");
        $stmt->execute([$user_id, $sector]);
        $success_msg = "All pending lands in $sector have been approved!";
    } elseif ($action === 'export_sector_data') {
        // This would trigger CSV export functionality
        $success_msg = "Sector data export prepared for $sector!";
    }
}

// ADMIN FUNCTIONALITY - User Management
// Handle user creation
if (isset($_POST['create_user'])) {
    $name = $_POST['name'];
    $email = $_POST['email'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $role = $_POST['role'];
    
    $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
    if ($stmt->execute([$name, $email, $password, $role])) {
        $success_msg = "User created successfully!";
    } else {
        $error = "Failed to create user. Email might already exist.";
    }
}

// Handle user update
if (isset($_POST['update_user'])) {
    $user_id = $_POST['user_id'];
    $name = $_POST['name'];
    $email = $_POST['email'];
    $role = $_POST['role'];
    $status = $_POST['status'] ?? 'active';
    
    $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, role = ? WHERE id = ?");
    if ($stmt->execute([$name, $email, $role, $user_id])) {
        $success_msg = "User updated successfully!";
    } else {
        $error = "Failed to update user.";
    }
}

// Handle user deletion
if (isset($_POST['delete_user'])) {
    $user_id = $_POST['user_id'];
    
    // Check if user has associated data
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM lands WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $land_count = $stmt->fetch()['count'];
    
    if ($land_count > 0) {
        $error = "Cannot delete user. User has $land_count associated lands.";
    } else {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role != 'officer'");
        if ($stmt->execute([$user_id])) {
            $success_msg = "User deleted successfully!";
        } else {
            $error = "Failed to delete user or user is an officer.";
        }
    }
}

// Handle distributor stock management
if (isset($_POST['manage_distributor_stock'])) {
    $distributor_id = $_POST['distributor_id'];
    $item_type = $_POST['item_type'];
    $quantity = $_POST['quantity'];
    $action = $_POST['stock_action'];
    
    if ($action === 'add') {
        $stmt = $pdo->prepare("SELECT * FROM stocks WHERE distributor_id = ? AND item_type = ?");
        $stmt->execute([$distributor_id, $item_type]);
        $stock = $stmt->fetch();
        
        if ($stock) {
            $stmt = $pdo->prepare("UPDATE stocks SET available_quantity = available_quantity + ? WHERE id = ?");
            $stmt->execute([$quantity, $stock['id']]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO stocks (distributor_id, item_type, available_quantity) VALUES (?, ?, ?)");
            $stmt->execute([$distributor_id, $item_type, $quantity]);
        }
        $success_msg = "Stock added successfully!";
    } elseif ($action === 'remove') {
        $stmt = $pdo->prepare("SELECT * FROM stocks WHERE distributor_id = ? AND item_type = ?");
        $stmt->execute([$distributor_id, $item_type]);
        $stock = $stmt->fetch();
        
        if ($stock && $stock['available_quantity'] >= $quantity) {
            $stmt = $pdo->prepare("UPDATE stocks SET available_quantity = available_quantity - ? WHERE id = ?");
            $stmt->execute([$quantity, $stock['id']]);
            $success_msg = "Stock removed successfully!";
        } else {
            $error = "Insufficient stock or stock not found.";
        }
    }
}

// Get all users for management
$stmt = $pdo->prepare("SELECT * FROM users ORDER BY role, name");
$stmt->execute();
$all_users = $stmt->fetchAll();

// Get distributor performance data
$distributor_performance = [];
$stmt = $pdo->prepare("
    SELECT 
        u.id,
        u.name,
        u.email,
        COUNT(DISTINCT r.id) as total_requests_handled,
        SUM(CASE WHEN r.status = 'distributed' THEN 1 ELSE 0 END) as distributed_requests,
        SUM(s.available_quantity) as total_stock,
        COUNT(DISTINCT sr.id) as stock_requests_made
    FROM users u
    LEFT JOIN requests r ON u.id = r.distributor_id
    LEFT JOIN stocks s ON u.id = s.distributor_id
    LEFT JOIN stock_requests sr ON u.id = sr.distributor_id
    WHERE u.role = 'distributor'
    GROUP BY u.id, u.name, u.email
    ORDER BY total_requests_handled DESC
");
$stmt->execute();
$distributor_performance = $stmt->fetchAll();

// Get system overview statistics
$system_stats = [];
$stmt = $pdo->prepare("
    SELECT 
        COUNT(DISTINCT u.id) as total_users,
        COUNT(DISTINCT CASE WHEN u.role = 'farmer' THEN u.id END) as total_farmers,
        COUNT(DISTINCT CASE WHEN u.role = 'distributor' THEN u.id END) as total_distributors,
        COUNT(DISTINCT l.id) as total_lands,
        SUM(l.area) as total_land_area,
        COUNT(DISTINCT r.id) as total_requests,
        SUM(CASE WHEN r.status = 'distributed' THEN 1 ELSE 0 END) as distributed_requests
    FROM users u
    LEFT JOIN lands l ON u.id = l.user_id
    LEFT JOIN requests r ON l.id = r.land_id
");
$stmt->execute();
$system_stats = $stmt->fetch();
?>

<div class="flex h-screen bg-gray-100">
    <!-- Sidebar -->
    <div class="w-64 bg-white shadow-lg">
        <div class="p-6">
            <h2 class="text-2xl font-bold text-gray-800 flex items-center gap-3">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                Officer Panel
            </h2>
        </div>
        
        <nav class="mt-6">
            <div class="px-4 space-y-2">
                <button onclick="showSection('dashboard')" id="menu-dashboard" 
                        class="w-full text-left px-4 py-3 rounded-lg flex items-center gap-3 hover:bg-green-50 transition-colors bg-green-100 text-green-700">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                    </svg>
                    Dashboard
                </button>
                
                <button onclick="showSection('land-search')" id="menu-land-search"
                        class="w-full text-left px-4 py-3 rounded-lg flex items-center gap-3 hover:bg-green-50 transition-colors text-gray-700">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                    Land Search
                </button>
                
                <button onclick="showSection('sector-manager')" id="menu-sector-manager"
                        class="w-full text-left px-4 py-3 rounded-lg flex items-center gap-3 hover:bg-green-50 transition-colors text-gray-700">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7" />
                    </svg>
                    Sector Manager
                </button>
                
                <button onclick="showSection('user-management')" id="menu-user-management"
                        class="w-full text-left px-4 py-3 rounded-lg flex items-center gap-3 hover:bg-green-50 transition-colors text-gray-700">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                    User Management
                </button>
                
                <button onclick="showSection('distributor-performance')" id="menu-distributor-performance"
                        class="w-full text-left px-4 py-3 rounded-lg flex items-center gap-3 hover:bg-green-50 transition-colors text-gray-700">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                    Distributor Performance
                </button>
                
                <button onclick="showSection('stock-requests')" id="menu-stock-requests"
                        class="w-full text-left px-4 py-3 rounded-lg flex items-center gap-3 hover:bg-green-50 transition-colors text-gray-700">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                    </svg>
                    Stock Requests
                </button>
                
                <button onclick="showSection('system-settings')" id="menu-system-settings"
                        class="w-full text-left px-4 py-3 rounded-lg flex items-center gap-3 hover:bg-green-50 transition-colors text-gray-700">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    System Settings
                </button>
            </div>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="flex-1 overflow-auto">
        <div class="p-8">
            <!-- Feedback Messages -->
            <?php if (isset($error)): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 px-6 py-4 rounded-xl flex items-center gap-3 mb-6">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                    <?= $error ?>
                </div>
            <?php endif; ?>
            <?php if (isset($success_msg)): ?>
                <div class="bg-green-100 border border-green-400 text-green-700 px-6 py-4 rounded-xl flex items-center gap-3 mb-6">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <?= $success_msg ?>
                </div>
            <?php endif; ?>

            <!-- Dashboard Section -->
            <div id="section-dashboard" class="section-content">
                <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
                    <h1 class="text-3xl font-bold text-gray-900 mb-8">System Overview</h1>
                    
                    <!-- System Statistics Grid -->
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                        <div class="bg-gradient-to-br from-purple-50 to-purple-100 p-6 rounded-2xl border border-purple-200">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-purple-700 font-semibold">Total Users</span>
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-purple-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                                </svg>
                            </div>
                            <div class="text-3xl font-bold text-purple-900"><?= number_format($system_stats['total_users']) ?></div>
                            <div class="text-sm text-purple-700 mt-1">
                                <?= number_format($system_stats['total_farmers']) ?> Farmers, 
                                <?= number_format($system_stats['total_distributors']) ?> Distributors
                            </div>
                        </div>

                        <div class="bg-gradient-to-br from-green-50 to-green-100 p-6 rounded-2xl border border-green-200">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-green-700 font-semibold">Total Lands</span>
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                            </div>
                            <div class="text-3xl font-bold text-green-900"><?= number_format($system_stats['total_lands']) ?></div>
                            <div class="text-sm text-green-700 mt-1"><?= number_format($system_stats['total_land_area'], 2) ?> Hectares</div>
                        </div>

                        <div class="bg-gradient-to-br from-blue-50 to-blue-100 p-6 rounded-2xl border border-blue-200">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-blue-700 font-semibold">Total Requests</span>
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                </svg>
                            </div>
                            <div class="text-3xl font-bold text-blue-900"><?= number_format($system_stats['total_requests']) ?></div>
                            <div class="text-sm text-blue-700 mt-1"><?= number_format($system_stats['distributed_requests']) ?> Distributed</div>
                        </div>

                        <div class="bg-gradient-to-br from-orange-50 to-orange-100 p-6 rounded-2xl border border-orange-200">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-orange-700 font-semibold">Distribution Rate</span>
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-orange-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                                </svg>
                            </div>
                            <?php 
                            $distribution_rate = $system_stats['total_requests'] > 0 ? 
                                ($system_stats['distributed_requests'] / $system_stats['total_requests']) * 100 : 0;
                            ?>
                            <div class="text-3xl font-bold text-orange-900"><?= number_format($distribution_rate, 1) ?>%</div>
                            <div class="text-sm text-orange-700 mt-1">Completion rate</div>
                        </div>
                    </div>
                </div>
            </div>

    <!-- Land Search Section -->
            <div id="section-land-search" class="section-content hidden">
                <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100 flex flex-col md:flex-row justify-between items-center gap-8 mb-8">
                    <div>
                        <h1 class="text-3xl font-bold text-gray-900 mb-2">Institutional Land Management</h1>
                        <p class="text-gray-500">Search institutional records by UPI to assign land to farmers.</p>
                    </div>
                    <form action="" method="GET" class="flex gap-2 w-full md:w-auto">
                        <input type="text" name="search_upi" placeholder="Enter UPI (e.g. 4/04/...)" value="<?= isset($_GET['search_upi']) ? htmlspecialchars($_GET['search_upi']) : '' ?>" class="flex-1 md:w-64 px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-green-500 outline-none transition-all">
                        <button type="submit" class="bg-green-700 hover:bg-green-800 text-white px-6 py-3 rounded-xl font-bold transition-all shadow-lg flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            Search
                        </button>
                    </form>
                </div>

                <?php if ($search_result): ?>
                <div class="bg-green-50 border border-green-200 p-8 rounded-3xl shadow-lg">
                    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-8">
                        <div class="flex-1">
                            <div class="flex items-center gap-3 mb-4">
                                <span class="px-3 py-1 bg-green-200 text-green-800 text-xs font-bold rounded-full uppercase">Record Found</span>
                                <span class="text-gray-400 text-sm">Institutional UPI: <span class="font-bold text-gray-700"><?= htmlspecialchars($search_result['upi']) ?></span></span>
                            </div>
                            <h3 class="text-2xl font-bold text-gray-800 mb-1"><?= htmlspecialchars($search_result['owner_name']) ?></h3>
                            <p class="text-gray-600">
                                <?= htmlspecialchars($search_result['district']) ?>, <?= htmlspecialchars($search_result['sector']) ?>, 
                                <?= htmlspecialchars($search_result['cell']) ?>, <?= htmlspecialchars($search_result['village']) ?> 
                                ? <span class="font-bold"><?= $search_result['area'] ?> Ha</span>
                            </p>
                            <p class="text-sm text-green-700 mt-2 font-semibold italic">Usage: <?= htmlspecialchars($search_result['land_usage']) ?></p>
                        </div>
                        <div class="w-full md:w-96 bg-white p-6 rounded-2xl shadow-sm border border-green-100">
                            <h4 class="text-sm font-bold text-gray-800 mb-4 uppercase tracking-wider">Assign to System Farmer</h4>
                            <form method="POST" class="space-y-4">
                                <input type="hidden" name="register_land" value="1">
                                <input type="hidden" name="upi" value="<?= htmlspecialchars($search_result['upi']) ?>">
                                <input type="hidden" name="area" value="<?= $search_result['area'] ?>">
                                <input type="hidden" name="district" value="<?= htmlspecialchars($search_result['district']) ?>">
                                <input type="hidden" name="sector" value="<?= htmlspecialchars($search_result['sector']) ?>">
                                <input type="hidden" name="cell" value="<?= htmlspecialchars($search_result['cell']) ?>">
                                <input type="hidden" name="village" value="<?= htmlspecialchars($search_result['village']) ?>">
                                <input type="hidden" name="land_usage" value="<?= htmlspecialchars($search_result['land_usage']) ?>">
                                <div>
                                    <select name="farmer_id" required class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-green-500 outline-none transition-all">
                                        <option value="" disabled selected>Select farmer...</option>
                                        <?php foreach ($farmers as $farmer): ?>
                                            <option value="<?= $farmer['id'] ?>"><?= htmlspecialchars($farmer['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button type="submit" class="w-full bg-green-700 hover:bg-green-800 text-white py-3 rounded-xl font-bold transition-all active:scale-95">Complete Assignment</button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php elseif (isset($_GET['search_upi'])): ?>
                <div class="bg-red-50 border border-red-200 p-8 rounded-3xl text-center">
                    <p class="text-red-700 font-bold">No record found for UPI: <?= htmlspecialchars($_GET['search_upi']) ?></p>
                    <p class="text-red-600 text-sm mt-1">Please verify the UPI and try again.</p>
                </div>
                <?php endif; ?>
            </div>

    <!-- Stock Requests Section -->
            <div id="section-stock-requests" class="section-content hidden">
                <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
                    <h2 class="text-2xl font-bold text-gray-800 mb-8 flex items-center gap-3">
                        <span class="w-10 h-10 bg-blue-100 text-blue-700 rounded-xl flex items-center justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                            </svg>
                        </span>
                        Distributor Stock Requests
                    </h2>
                    
                    <div class="space-y-4">
                        <?php foreach ($pending_stock_requests as $req): ?>
                            <div class="p-6 border border-gray-100 rounded-2xl bg-gray-50/50 hover:bg-white hover:shadow-md transition-all">
                                <div class="flex justify-between items-start mb-4">
                                    <div>
                                        <h4 class="font-bold text-lg text-gray-800"><?= htmlspecialchars($req['distributor_name']) ?></h4>
                                        <p class="text-gray-500 text-sm">Requested: <span class="font-bold text-blue-700"><?= number_format($req['requested_quantity'], 2) ?> Kg <?= ucfirst($req['item_type']) ?></span></p>
                                        <p class="text-[10px] text-gray-400 mt-1 uppercase font-bold tracking-widest"><?= date('M d, Y H:i', strtotime($req['created_at'])) ?></p>
                                    </div>
                                    <span class="text-[10px] font-bold bg-blue-100 text-blue-700 px-2 py-1 rounded uppercase tracking-tighter">Pending Stock Request</span>
                                </div>
                                <div class="flex gap-3 mt-6">
                                    <form method="POST" class="flex-1">
                                        <input type="hidden" name="approve_stock_request" value="1">
                                        <input type="hidden" name="request_id" value="<?= $req['id'] ?>">
                                        <input type="hidden" name="status" value="approved">
                                        <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white py-2.5 rounded-xl font-bold text-sm transition-all active:scale-95 shadow-md shadow-blue-100">Approve & Release</button>
                                    </form>
                                    <form method="POST" class="flex-1">
                                        <input type="hidden" name="approve_stock_request" value="1">
                                        <input type="hidden" name="request_id" value="<?= $req['id'] ?>">
                                        <input type="hidden" name="status" value="rejected">
                                        <button type="submit" class="w-full bg-red-50 hover:bg-red-100 text-red-600 py-2.5 rounded-xl font-bold text-sm transition-all active:scale-95">Reject</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($pending_stock_requests)): ?>
                            <div class="text-center py-12 text-gray-400 italic">No pending stock requests.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

    <!-- Sector Manager Section -->
            <div id="section-sector-manager" class="section-content hidden">
                <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
                    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-6 mb-8">
                        <div>
                            <h2 class="text-3xl font-bold text-gray-900 mb-2 flex items-center gap-3">
                                <span class="w-12 h-12 bg-purple-100 text-purple-700 rounded-xl flex items-center justify-center">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7" />
                                    </svg>
                                </span>
                                Sector Land Manager
                            </h2>
                            <p class="text-gray-500">Comprehensive sector-based land management and analytics</p>
                        </div>
                        <div class="flex gap-3">
                            <form method="GET" class="flex gap-2">
                                <select name="filter_sector" onchange="this.form.submit()" class="px-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-purple-500 outline-none">
                                    <option value="">All Sectors</option>
                                    <?php foreach ($available_sectors as $sector): ?>
                                        <option value="<?= htmlspecialchars($sector['sector']) ?>" <?= $selected_sector === $sector['sector'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($sector['sector']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                    </div>

            <!-- Sector Statistics Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <?php 
                $total_lands = array_sum(array_column($sector_stats, 'total_lands'));
                $total_area = array_sum(array_column($sector_stats, 'total_area'));
                $total_approved = array_sum(array_column($sector_stats, 'approved_lands'));
                $total_pending = array_sum(array_column($sector_stats, 'pending_lands'));
                ?>
                <div class="bg-gradient-to-br from-blue-50 to-blue-100 p-6 rounded-2xl border border-blue-200">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-blue-700 font-semibold">Total Lands</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>
                    <div class="text-3xl font-bold text-blue-900"><?= number_format($total_lands) ?></div>
                    <div class="text-sm text-blue-700 mt-1">Across all sectors</div>
                </div>

                <div class="bg-gradient-to-br from-green-50 to-green-100 p-6 rounded-2xl border border-green-200">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-green-700 font-semibold">Total Area</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                        </svg>
                    </div>
                    <div class="text-3xl font-bold text-green-900"><?= number_format($total_area, 2) ?></div>
                    <div class="text-sm text-green-700 mt-1">Hectares</div>
                </div>

                <div class="bg-gradient-to-br from-emerald-50 to-emerald-100 p-6 rounded-2xl border border-emerald-200">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-emerald-700 font-semibold">Approved</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div class="text-3xl font-bold text-emerald-900"><?= number_format($total_approved) ?></div>
                    <div class="text-sm text-emerald-700 mt-1">Lands approved</div>
                </div>

                <div class="bg-gradient-to-br from-yellow-50 to-yellow-100 p-6 rounded-2xl border border-yellow-200">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-yellow-700 font-semibold">Pending</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-yellow-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div class="text-3xl font-bold text-yellow-900"><?= number_format($total_pending) ?></div>
                    <div class="text-sm text-yellow-700 mt-1">Awaiting approval</div>
                </div>
            </div>

            <!-- Sector Details Table -->
            <div class="overflow-x-auto">
                <table class="w-full bg-white rounded-xl overflow-hidden">
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Sector</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Lands</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Area (Ha)</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Approved</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Pending</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($sector_stats as $stat): ?>
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($stat['sector']) ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-gray-900"><?= number_format($stat['total_lands']) ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-semibold text-blue-600"><?= number_format($stat['total_area'], 2) ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm text-green-600"><?= number_format($stat['approved_lands']) ?></span>
                                        <span class="text-xs text-gray-500">(<?= number_format($stat['approved_area'], 2) ?> Ha)</span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm text-yellow-600"><?= number_format($stat['pending_lands']) ?></span>
                                        <span class="text-xs text-gray-500">(<?= number_format($stat['pending_area'], 2) ?> Ha)</span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex gap-2">
                                        <form method="POST" class="inline">
                                            <input type="hidden" name="bulk_sector_action" value="1">
                                            <input type="hidden" name="action" value="approve_all_pending">
                                            <input type="hidden" name="target_sector" value="<?= htmlspecialchars($stat['sector']) ?>">
                                            <button type="submit" class="text-xs bg-green-100 hover:bg-green-200 text-green-700 px-3 py-1 rounded-lg font-medium transition-colors" 
                                                    onclick="return confirm('Approve all pending lands in <?= htmlspecialchars($stat['sector']) ?>?')">
                                                Approve All
                                            </button>
                                        </form>
                                        <a href="?filter_sector=<?= htmlspecialchars($stat['sector']) ?>" class="text-xs bg-blue-100 hover:bg-blue-200 text-blue-700 px-3 py-1 rounded-lg font-medium transition-colors">
                                            View Details
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Sector Performance Analytics -->
        <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
            <h3 class="text-2xl font-bold text-gray-800 mb-6 flex items-center gap-3">
                <span class="w-10 h-10 bg-indigo-100 text-indigo-700 rounded-xl flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                </span>
                Sector Performance Analytics
            </h3>
            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <?php foreach ($sector_performance as $perf): ?>
                    <div class="border border-gray-200 rounded-2xl p-6 hover:shadow-lg transition-shadow">
                        <h4 class="text-lg font-bold text-gray-800 mb-4"><?= htmlspecialchars($perf['sector']) ?></h4>
                        <div class="space-y-3">
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Total Requests</span>
                                <span class="font-semibold text-blue-600"><?= number_format($perf['total_requests']) ?></span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Approved Requests</span>
                                <span class="font-semibold text-green-600"><?= number_format($perf['approved_requests']) ?></span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Distributed Requests</span>
                                <span class="font-semibold text-purple-600"><?= number_format($perf['distributed_requests']) ?></span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Total Quantity (Kg)</span>
                                <span class="font-semibold text-orange-600"><?= number_format($perf['total_quantity_requested'], 2) ?></span>
                            </div>
                            <?php 
                            $approval_rate = $perf['total_requests'] > 0 ? ($perf['approved_requests'] / $perf['total_requests']) * 100 : 0;
                            ?>
                            <div class="pt-3 border-t border-gray-100">
                                <div class="flex justify-between items-center mb-2">
                                    <span class="text-sm text-gray-600">Approval Rate</span>
                                    <span class="font-bold text-indigo-600"><?= number_format($approval_rate, 1) ?>%</span>
                                </div>
                                <div class="w-full bg-gray-200 rounded-full h-2">
                                    <div class="bg-indigo-600 h-2 rounded-full transition-all duration-300" style="width: <?= $approval_rate ?>%"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Filtered Sector Lands (if sector is selected) -->
        <?php if (!empty($selected_sector) && !empty($sector_lands)): ?>
        <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
            <h3 class="text-2xl font-bold text-gray-800 mb-6 flex items-center gap-3">
                <span class="w-10 h-10 bg-orange-100 text-orange-700 rounded-xl flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                    </svg>
                </span>
                Lands in <?= htmlspecialchars($selected_sector) ?> Sector
                <span class="text-sm font-normal text-gray-500">(<?= count($sector_lands) ?> lands)</span>
            </h3>
            
            <div class="space-y-4">
                <?php foreach ($sector_lands as $land): ?>
                    <div class="p-6 border border-gray-100 rounded-2xl bg-gray-50/50 hover:bg-white hover:shadow-md transition-all">
                        <div class="flex justify-between items-start mb-4">
                            <div class="flex-1">
                                <h4 class="font-bold text-lg text-gray-800"><?= htmlspecialchars($land['farmer_name']) ?></h4>
                                <p class="text-gray-500 text-sm">
                                    UPI: <?= htmlspecialchars($land['upi']) ?> 
                                    <?= htmlspecialchars($land['district']) ?>, <?= htmlspecialchars($land['cell']) ?>, <?= htmlspecialchars($land['village']) ?>
                                </p>
                                <p class="text-gray-600 text-sm mt-1">
                                    Area: <span class="font-bold text-blue-600"><?= $land['area'] ?> Hectares</span> 
                                    | Usage: <span class="font-medium"><?= htmlspecialchars($land['land_usage']) ?></span>
                                </p>
                            </div>
                            <span class="text-xs font-bold 
                                <?= $land['status'] === 'approved' ? 'bg-green-100 text-green-700' : 
                                   ($land['status'] === 'pending' ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700') ?> 
                                px-3 py-1 rounded-full uppercase tracking-wider">
                                <?= $land['status'] ?>
                            </span>
                        </div>
                        
                        <?php if ($land['status'] === 'pending'): ?>
                        <div class="flex gap-3 mt-6">
                            <form method="POST" class="flex-1">
                                <input type="hidden" name="update_sector_land_status" value="1">
                                <input type="hidden" name="land_id" value="<?= $land['id'] ?>">
                                <input type="hidden" name="new_status" value="approved">
                                <button type="submit" class="w-full bg-green-600 hover:bg-green-700 text-white py-2.5 rounded-xl font-bold text-sm transition-all active:scale-95 shadow-md shadow-green-100">
                                    Approve Land
                                </button>
                            </form>
                            <form method="POST" class="flex-1">
                                <input type="hidden" name="update_sector_land_status" value="1">
                                <input type="hidden" name="land_id" value="<?= $land['id'] ?>">
                                <input type="hidden" name="new_status" value="rejected">
                                <button type="submit" class="w-full bg-red-50 hover:bg-red-100 text-red-600 py-2.5 rounded-xl font-bold text-sm transition-all active:scale-95">
                                    Reject Land
                                </button>
                            </form>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- System Administration Section -->
    <div class="space-y-12">
        <!-- System Overview Dashboard -->
        <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
            <div class="flex items-center gap-3 mb-8">
                <span class="w-12 h-12 bg-red-100 text-red-700 rounded-xl flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                </span>
                <h2 class="text-3xl font-bold text-gray-900">System Administration</h2>
            </div>

            <!-- System Statistics Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <div class="bg-gradient-to-br from-purple-50 to-purple-100 p-6 rounded-2xl border border-purple-200">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-purple-700 font-semibold">Total Users</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-purple-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                        </svg>
                    </div>
                    <div class="text-3xl font-bold text-purple-900"><?= number_format($system_stats['total_users']) ?></div>
                    <div class="text-sm text-purple-700 mt-1">
                        <?= number_format($system_stats['total_farmers']) ?> Farmers, 
                        <?= number_format($system_stats['total_distributors']) ?> Distributors
                    </div>
                </div>

                <div class="bg-gradient-to-br from-green-50 to-green-100 p-6 rounded-2xl border border-green-200">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-green-700 font-semibold">Total Lands</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>
                    <div class="text-3xl font-bold text-green-900"><?= number_format($system_stats['total_lands']) ?></div>
                    <div class="text-sm text-green-700 mt-1"><?= number_format($system_stats['total_land_area'], 2) ?> Hectares</div>
                </div>

                <div class="bg-gradient-to-br from-blue-50 to-blue-100 p-6 rounded-2xl border border-blue-200">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-blue-700 font-semibold">Total Requests</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                        </svg>
                    </div>
                    <div class="text-3xl font-bold text-blue-900"><?= number_format($system_stats['total_requests']) ?></div>
                    <div class="text-sm text-blue-700 mt-1"><?= number_format($system_stats['distributed_requests']) ?> Distributed</div>
                </div>

                <div class="bg-gradient-to-br from-orange-50 to-orange-100 p-6 rounded-2xl border border-orange-200">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-orange-700 font-semibold">Distribution Rate</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-orange-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                        </svg>
                    </div>
                    <?php 
                    $distribution_rate = $system_stats['total_requests'] > 0 ? 
                        ($system_stats['distributed_requests'] / $system_stats['total_requests']) * 100 : 0;
                    ?>
                    <div class="text-3xl font-bold text-orange-900"><?= number_format($distribution_rate, 1) ?>%</div>
                    <div class="text-sm text-orange-700 mt-1">Completion rate</div>
                </div>
            </div>
        </div>

        <!-- User Management -->
        <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
            <div class="flex justify-between items-center mb-8">
                <h3 class="text-2xl font-bold text-gray-800 flex items-center gap-3">
                    <span class="w-10 h-10 bg-indigo-100 text-indigo-700 rounded-xl flex items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                        </svg>
                    </span>
                    User Management
                </h3>
                <button onclick="document.getElementById('createUserModal').classList.remove('hidden')" 
                        class="bg-indigo-600 hover:bg-indigo-700 text-white px-6 py-3 rounded-xl font-bold transition-all shadow-lg flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                    </svg>
                    Add New User
                </button>
            </div>

            <!-- Users Table -->
            <div class="overflow-x-auto">
                <table class="w-full bg-white rounded-xl overflow-hidden">
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Role</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Joined</th>
                            <th class="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($all_users as $user): ?>
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="flex-shrink-0 h-10 w-10">
                                            <div class="h-10 w-10 rounded-full bg-<?= 
                                                $user['role'] === 'farmer' ? 'green' : 
                                                ($user['role'] === 'distributor' ? 'blue' : 'purple') 
                                            ?>-100 flex items-center justify-center">
                                                <span class="text-<?= 
                                                    $user['role'] === 'farmer' ? 'green' : 
                                                    ($user['role'] === 'distributor' ? 'blue' : 'purple') 
                                                ?>-700 font-bold text-sm">
                                                    <?= strtoupper(substr($user['name'], 0, 2)) ?>
                                                </span>
                                            </div>
                                        </div>
                                        <div class="ml-4">
                                            <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($user['name']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-gray-900"><?= htmlspecialchars($user['email']) ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                        <?= $user['role'] === 'farmer' ? 'bg-green-100 text-green-800' : 
                                           ($user['role'] === 'distributor' ? 'bg-blue-100 text-blue-800' : 'bg-purple-100 text-purple-800') ?>">
                                        <?= ucfirst($user['role']) ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?= date('M d, Y', strtotime($user['created_at'])) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <div class="flex gap-2">
                                        <button onclick="editUser(<?= $user['id'] ?>, '<?= htmlspecialchars($user['name']) ?>', '<?= htmlspecialchars($user['email']) ?>', '<?= $user['role'] ?>')" 
                                                class="text-indigo-600 hover:text-indigo-900 font-medium">Edit</button>
                                        <?php if ($user['role'] !== 'officer'): ?>
                                            <form method="POST" class="inline" onsubmit="return confirm('Are you sure you want to delete this user?')">
                                                <input type="hidden" name="delete_user" value="1">
                                                <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                <button type="submit" class="text-red-600 hover:text-red-900 font-medium">Delete</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Distributor Performance Management -->
        <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
            <h3 class="text-2xl font-bold text-gray-800 mb-8 flex items-center gap-3">
                <span class="w-10 h-10 bg-blue-100 text-blue-700 rounded-xl flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                </span>
                Distributor Performance Management
            </h3>
            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <?php foreach ($distributor_performance as $distributor): ?>
                    <div class="border border-gray-200 rounded-2xl p-6 hover:shadow-lg transition-shadow">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <h4 class="text-lg font-bold text-gray-800"><?= htmlspecialchars($distributor['name']) ?></h4>
                                <p class="text-sm text-gray-600"><?= htmlspecialchars($distributor['email']) ?></p>
                            </div>
                            <button onclick="manageStock(<?= $distributor['id'] ?>, '<?= htmlspecialchars($distributor['name']) ?>')" 
                                    class="text-blue-600 hover:text-blue-800 font-medium text-sm">Manage Stock</button>
                        </div>
                        
                        <div class="space-y-3">
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Requests Handled</span>
                                <span class="font-semibold text-blue-600"><?= number_format($distributor['total_requests_handled']) ?></span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Distributed</span>
                                <span class="font-semibold text-green-600"><?= number_format($distributor['distributed_requests']) ?></span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Total Stock</span>
                                <span class="font-semibold text-purple-600"><?= number_format($distributor['total_stock'], 2) ?> Kg</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Stock Requests</span>
                                <span class="font-semibold text-orange-600"><?= number_format($distributor['stock_requests_made']) ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- System Settings -->
        <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
            <h3 class="text-2xl font-bold text-gray-800 mb-8 flex items-center gap-3">
                <span class="w-10 h-10 bg-yellow-100 text-yellow-700 rounded-xl flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                </span>
                System Settings
            </h3>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <?php 
                $stmt = $pdo->prepare("SELECT * FROM settings ORDER BY item_type");
                $stmt->execute();
                $settings = $stmt->fetchAll();
                ?>
                <?php foreach ($settings as $setting): ?>
                    <div class="border border-gray-200 rounded-2xl p-6">
                        <h4 class="text-lg font-bold text-gray-800 mb-4"><?= ucfirst($setting['item_type']) ?> Settings</h4>
                        <form method="POST" class="space-y-4">
                            <input type="hidden" name="update_settings" value="1">
                            <input type="hidden" name="item_type" value="<?= $setting['item_type'] ?>">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Quantity per Hectare (Kg)</label>
                                <input type="number" name="quantity_per_hectare" value="<?= $setting['quantity_per_hectare'] ?>" 
                                       step="0.01" required class="w-full px-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-yellow-500 outline-none">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Price per Kg (RWF)</label>
                                <input type="number" name="price_per_kg" value="<?= $setting['price_per_kg'] ?>" 
                                       step="0.01" required class="w-full px-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-yellow-500 outline-none">
                            </div>
                            <button type="submit" class="w-full bg-yellow-600 hover:bg-yellow-700 text-white py-2 rounded-xl font-bold transition-all">
                                Update Settings
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Create User Modal -->
    <div id="createUserModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-2xl bg-white">
            <div class="mt-3">
                <h3 class="text-lg font-bold text-gray-900 mb-4">Create New User</h3>
                <form method="POST" class="space-y-4">
                    <input type="hidden" name="create_user" value="1">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Name</label>
                        <input type="text" name="name" required class="w-full px-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Email</label>
                        <input type="email" name="email" required class="w-full px-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Password</label>
                        <input type="password" name="password" required class="w-full px-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Role</label>
                        <select name="role" required class="w-full px-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 outline-none">
                            <option value="farmer">Farmer</option>
                            <option value="distributor">Distributor</option>
                        </select>
                    </div>
                    <div class="flex gap-3">
                        <button type="submit" class="flex-1 bg-indigo-600 hover:bg-indigo-700 text-white py-2 rounded-xl font-bold transition-all">
                            Create User
                        </button>
                        <button type="button" onclick="document.getElementById('createUserModal').classList.add('hidden')" 
                                class="flex-1 bg-gray-200 hover:bg-gray-300 text-gray-800 py-2 rounded-xl font-bold transition-all">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit User Modal (hidden by default, shown via JavaScript) -->
    <div id="editUserModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-2xl bg-white">
            <div class="mt-3">
                <h3 class="text-lg font-bold text-gray-900 mb-4">Edit User</h3>
                <form method="POST" class="space-y-4">
                    <input type="hidden" name="update_user" value="1">
                    <input type="hidden" id="editUserId" name="user_id">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Name</label>
                        <input type="text" id="editUserName" name="name" required class="w-full px-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Email</label>
                        <input type="email" id="editUserEmail" name="email" required class="w-full px-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Role</label>
                        <select id="editUserRole" name="role" required class="w-full px-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 outline-none">
                            <option value="farmer">Farmer</option>
                            <option value="distributor">Distributor</option>
                        </select>
                    </div>
                    <div class="flex gap-3">
                        <button type="submit" class="flex-1 bg-indigo-600 hover:bg-indigo-700 text-white py-2 rounded-xl font-bold transition-all">
                            Update User
                        </button>
                        <button type="button" onclick="document.getElementById('editUserModal').classList.add('hidden')" 
                                class="flex-1 bg-gray-200 hover:bg-gray-300 text-gray-800 py-2 rounded-xl font-bold transition-all">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Manage Stock Modal -->
    <div id="stockModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-2xl bg-white">
            <div class="mt-3">
                <h3 class="text-lg font-bold text-gray-900 mb-4">Manage Stock - <span id="stockDistributorName"></span></h3>
                <form method="POST" class="space-y-4">
                    <input type="hidden" name="manage_distributor_stock" value="1">
                    <input type="hidden" id="stockDistributorId" name="distributor_id">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Item Type</label>
                        <select name="item_type" required class="w-full px-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                            <option value="seeds">Seeds</option>
                            <option value="fertilizer">Fertilizer</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Quantity (Kg)</label>
                        <input type="number" name="quantity" step="0.01" required class="w-full px-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Action</label>
                        <select name="stock_action" required class="w-full px-4 py-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                            <option value="add">Add Stock</option>
                            <option value="remove">Remove Stock</option>
                        </select>
                    </div>
                    <div class="flex gap-3">
                        <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white py-2 rounded-xl font-bold transition-all">
                            Update Stock
                        </button>
                        <button type="button" onclick="document.getElementById('stockModal').classList.add('hidden')" 
                                class="flex-1 bg-gray-200 hover:bg-gray-300 text-gray-800 py-2 rounded-xl font-bold transition-all">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Placeholder sections for remaining menu items -->
            <div id="section-user-management" class="section-content hidden">
                <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
                    <h2 class="text-2xl font-bold text-gray-800 mb-8">User Management</h2>
                    <p class="text-gray-600">User management functionality will be implemented here.</p>
                </div>
            </div>

            <div id="section-distributor-performance" class="section-content hidden">
                <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
                    <h2 class="text-2xl font-bold text-gray-800 mb-8">Distributor Performance</h2>
                    <p class="text-gray-600">Distributor performance analytics will be implemented here.</p>
                </div>
            </div>

            <div id="section-system-settings" class="section-content hidden">
                <div class="bg-white p-8 rounded-3xl shadow-xl border border-gray-100">
                    <h2 class="text-2xl font-bold text-gray-800 mb-8">System Settings</h2>
                    <p class="text-gray-600">System settings configuration will be implemented here.</p>
                </div>
            </div>
        </div>
    </div>

    <script>
        function showSection(sectionId) {
            // Hide all sections
            const sections = document.querySelectorAll('.section-content');
            sections.forEach(section => {
                section.classList.add('hidden');
            });
            
            // Remove active class from all menu items
            const menuItems = document.querySelectorAll('[id^="menu-"]');
            menuItems.forEach(item => {
                item.classList.remove('bg-green-100', 'text-green-700');
                item.classList.add('text-gray-700');
            });
            
            // Show selected section
            const selectedSection = document.getElementById('section-' + sectionId);
            if (selectedSection) {
                selectedSection.classList.remove('hidden');
            }
            
            // Add active class to selected menu item
            const selectedMenuItem = document.getElementById('menu-' + sectionId);
            if (selectedMenuItem) {
                selectedMenuItem.classList.add('bg-green-100', 'text-green-700');
                selectedMenuItem.classList.remove('text-gray-700');
            }
        }

        function editUser(id, name, email, role) {
            document.getElementById('editUserId').value = id;
            document.getElementById('editUserName').value = name;
            document.getElementById('editUserEmail').value = email;
            document.getElementById('editUserRole').value = role;
            document.getElementById('editUserModal').classList.remove('hidden');
        }

        function manageStock(id, name) {
            document.getElementById('stockDistributorId').value = id;
            document.getElementById('stockDistributorName').textContent = name;
            document.getElementById('stockModal').classList.remove('hidden');
        }
    </script>
</div>
