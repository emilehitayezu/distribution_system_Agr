<?php
require_once 'db.php';

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS stock_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        distributor_id INT NOT NULL,
        item_type ENUM('seeds', 'fertilizer') NOT NULL,
        requested_quantity DECIMAL(10, 2) NOT NULL,
        status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
        officer_id INT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (distributor_id) REFERENCES users(id),
        FOREIGN KEY (officer_id) REFERENCES users(id)
    )");
    echo "Table stock_requests created successfully!";
} catch (Exception $e) {
    echo "Error creating table: " . $e->getMessage();
}
?>