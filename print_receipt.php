<?php
require_once 'db.php';
session_start();

// Security check: Only distributor can print
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'distributor') {
    die("Unauthorized access.");
}

$request_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$distributor_id = $_SESSION['user_id'];

// Get order details
$stmt = $pdo->prepare("SELECT r.*, u.name as farmer_name, l.upi, l.district, l.sector, l.cell, l.village, d.name as distributor_name 
                      FROM requests r 
                      JOIN users u ON r.user_id = u.id 
                      JOIN lands l ON r.land_id = l.id 
                      JOIN users d ON r.distributor_id = d.id 
                      WHERE r.id = ? AND r.distributor_id = ? AND r.status = 'distributed'");
$stmt->execute([$request_id, $distributor_id]);
$order = $stmt->fetch();

if (!$order) {
    die("Receipt not found or access denied.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Official Receipt - AgriDist #<?= $order['id'] ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: white; padding: 0; }
            .receipt-container { border: none; box-shadow: none; width: 100%; max-width: 100%; margin: 0; padding: 20px; }
        }
        @page { size: auto; margin: 0mm; }
    </style>
</head>
<body class="bg-gray-100 p-8 flex justify-center min-h-screen items-start">

    <div class="bg-white p-12 rounded-3xl shadow-2xl w-full max-w-2xl border-t-8 border-blue-700 receipt-container relative overflow-hidden">
        <!-- Watermark -->
        <div class="absolute inset-0 flex items-center justify-center pointer-events-none opacity-[0.03] rotate-12">
            <h1 class="text-9xl font-black uppercase">AgriDist</h1>
        </div>

        <!-- Receipt Header -->
        <div class="flex justify-between items-start mb-12 relative">
            <div>
                <h1 class="text-4xl font-black text-blue-800 tracking-tighter uppercase mb-1">AgriDist</h1>
                <p class="text-xs font-bold text-gray-400 uppercase tracking-[0.2em]">Official Distribution Receipt</p>
                <div class="mt-4 text-sm text-gray-600 space-y-0.5">
                    <p class="font-bold text-gray-800">Distributor: <?= htmlspecialchars($order['distributor_name']) ?></p>
                    <p><?= htmlspecialchars($order['district']) ?>, <?= htmlspecialchars($order['sector']) ?></p>
                </div>
            </div>
            <div class="text-right">
                <div class="bg-blue-50 px-4 py-2 rounded-2xl inline-block border border-blue-100 mb-2">
                    <p class="text-[10px] font-bold text-blue-600 uppercase tracking-widest">Receipt Number</p>
                    <p class="text-xl font-black text-blue-900">#AD-<?= str_pad($order['id'], 6, '0', STR_PAD_LEFT) ?></p>
                </div>
                <p class="text-xs font-bold text-gray-400 uppercase"><?= date('F d, Y • H:i', strtotime($order['created_at'])) ?></p>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-12 mb-12 relative">
            <!-- Farmer Information -->
            <div class="space-y-4">
                <h3 class="text-[10px] font-black text-gray-400 uppercase tracking-widest border-b border-gray-100 pb-2">Farmer Details</h3>
                <div class="space-y-1">
                    <p class="text-xl font-black text-gray-800"><?= htmlspecialchars($order['farmer_name']) ?></p>
                    <p class="text-sm font-bold text-blue-600">UPI: <?= htmlspecialchars($order['upi']) ?></p>
                    <div class="text-xs text-gray-500 pt-2 space-y-0.5">
                        <p><?= htmlspecialchars($order['district']) ?> District, <?= htmlspecialchars($order['sector']) ?> Sector</p>
                        <p><?= htmlspecialchars($order['cell']) ?> Cell, <?= htmlspecialchars($order['village']) ?> Village</p>
                    </div>
                </div>
            </div>

            <!-- Season & Status -->
            <div class="space-y-4">
                <h3 class="text-[10px] font-black text-gray-400 uppercase tracking-widest border-b border-gray-100 pb-2">Season Information</h3>
                <div class="space-y-2">
                    <p class="text-xl font-black text-gray-800"><?= htmlspecialchars($order['season']) ?></p>
                    <span class="inline-block px-3 py-1 bg-green-100 text-green-700 text-[10px] font-black uppercase rounded-full tracking-widest">Payment Confirmed</span>
                </div>
            </div>
        </div>

        <!-- Item Table -->
        <div class="mb-12 relative">
            <table class="w-full text-left">
                <thead>
                    <tr class="bg-gray-50">
                        <th class="px-6 py-4 text-[10px] font-black text-gray-400 uppercase tracking-widest rounded-l-2xl">Description</th>
                        <th class="px-6 py-4 text-[10px] font-black text-gray-400 uppercase tracking-widest">Quantity</th>
                        <th class="px-6 py-4 text-[10px] font-black text-gray-400 uppercase tracking-widest text-right rounded-r-2xl">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <tr>
                        <td class="px-6 py-8">
                            <p class="font-black text-gray-800 text-lg"><?= ucfirst($order['item_type']) ?></p>
                            <p class="text-xs text-gray-400 font-bold uppercase mt-1">Agricultural Support Program</p>
                        </td>
                        <td class="px-6 py-8">
                            <p class="font-black text-gray-800 text-lg"><?= number_format($order['quantity_offered'], 2) ?> <span class="text-xs font-normal text-gray-400">Kg</span></p>
                        </td>
                        <td class="px-6 py-8 text-right">
                            <p class="font-black text-gray-800 text-lg"><?= number_format($order['amount_paid'], 0) ?> <span class="text-xs font-normal text-gray-400">RWF</span></p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Total Area -->
        <div class="bg-blue-900 rounded-3xl p-10 flex justify-between items-center text-white relative shadow-xl shadow-blue-100">
            <div>
                <p class="text-xs font-bold text-blue-300 uppercase tracking-widest mb-1">Total Paid Amount</p>
                <p class="text-sm font-medium opacity-60 italic">Electronic Payment Verified</p>
            </div>
            <div class="text-right">
                <p class="text-5xl font-black tracking-tighter"><?= number_format($order['amount_paid'], 0) ?> <span class="text-xl font-normal opacity-40">RWF</span></p>
            </div>
        </div>

        <!-- Footer -->
        <div class="mt-12 text-center relative">
            <div class="inline-block px-8 py-3 bg-gray-50 rounded-2xl border border-gray-100">
                <p class="text-[10px] font-black text-gray-400 uppercase tracking-[0.3em]">Thank you for using AgriDist</p>
            </div>
            <p class="mt-8 text-[10px] text-gray-300 font-medium">This is a system-generated digital receipt. No signature is required.</p>
        </div>

        <!-- Print Button Overlay -->
        <div class="fixed bottom-10 right-10 no-print flex gap-4">
            <button onclick="window.history.back()" class="bg-white text-gray-600 px-8 py-4 rounded-2xl font-black shadow-2xl hover:bg-gray-50 transition-all active:scale-95 border-2 border-gray-100 flex items-center gap-3 uppercase text-xs tracking-widest">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Go Back
            </button>
            <button onclick="window.print()" class="bg-blue-700 text-white px-8 py-4 rounded-2xl font-black shadow-2xl hover:bg-blue-800 transition-all active:scale-95 flex items-center gap-3 uppercase text-xs tracking-widest">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                Print Receipt
            </button>
        </div>
    </div>

    <script>
        // Optional: Auto-open print dialog
        // window.onload = () => window.print();
    </script>
</body>
</html>