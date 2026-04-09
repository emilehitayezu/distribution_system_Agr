<?php
require_once 'header.php';
?>

<div class="text-center py-20">
    <div class="inline-block bg-green-100 text-green-800 px-4 py-1.5 rounded-full text-sm font-bold tracking-wide uppercase mb-6 shadow-sm">
        Empowering Farmers Worldwide
    </div>
    <h1 class="text-6xl font-extrabold text-gray-900 mb-8 leading-tight">
        Modern <span class="text-green-700">Seeds & Fertilizer</span><br>Distribution Platform
    </h1>
    <p class="text-xl text-gray-600 mb-12 max-w-2xl mx-auto leading-relaxed">
        Streamlining agricultural resource management for farmers, distributors, and sector officers through transparent and efficient data-driven distribution.
    </p>
    
    <div class="grid grid-cols-1 md:grid-cols-3 gap-8 max-w-5xl mx-auto mb-16">
        <div class="bg-white p-8 rounded-2xl shadow-lg border border-gray-100 transform transition-all hover:-translate-y-2">
            <div class="w-14 h-14 bg-green-100 text-green-700 rounded-xl flex items-center justify-center mb-6 mx-auto">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
            </div>
            <h3 class="text-xl font-bold text-gray-800 mb-3">Land Registration</h3>
            <p class="text-gray-500">Farmers can register their land plots with precise measurements for accurate resource allocation.</p>
        </div>
        <div class="bg-white p-8 rounded-2xl shadow-lg border border-gray-100 transform transition-all hover:-translate-y-2">
            <div class="w-14 h-14 bg-blue-100 text-blue-700 rounded-xl flex items-center justify-center mb-6 mx-auto">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                </svg>
            </div>
            <h3 class="text-xl font-bold text-gray-800 mb-3">Smart Requests</h3>
            <p class="text-gray-500">Resource quantities are automatically calculated based on land size to prevent waste and ensure fairness.</p>
        </div>
        <div class="bg-white p-8 rounded-2xl shadow-lg border border-gray-100 transform transition-all hover:-translate-y-2">
            <div class="w-14 h-14 bg-orange-100 text-orange-700 rounded-xl flex items-center justify-center mb-6 mx-auto">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                </svg>
            </div>
            <h3 class="text-xl font-bold text-gray-800 mb-3">Easy Distribution</h3>
            <p class="text-gray-500">Distributors can easily manage and fulfill approved requests with a streamlined digital interface.</p>
        </div>
    </div>

    <div class="flex gap-4 justify-center">
        <?php if (!isset($_SESSION['user_id'])): ?>
            <a href="register.php" class="bg-green-700 text-white px-8 py-4 rounded-xl font-bold text-lg hover:bg-green-800 transition-all shadow-xl hover:shadow-2xl active:scale-95">Get Started Today</a>
            <a href="login.php" class="bg-white text-green-800 px-8 py-4 rounded-xl font-bold text-lg hover:bg-gray-50 transition-all border-2 border-green-700 shadow-md">Sign In</a>
        <?php else: ?>
            <a href="dashboard.php" class="bg-green-700 text-white px-8 py-4 rounded-xl font-bold text-lg hover:bg-green-800 transition-all shadow-xl hover:shadow-2xl active:scale-95">Go to Dashboard</a>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'footer.php'; ?>
