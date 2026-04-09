<?php
require_once 'db.php';

try {
    // Add columns to requests table if they don't exist
    $pdo->exec("ALTER TABLE requests ADD COLUMN IF NOT EXISTS amount_paid DECIMAL(10, 2) DEFAULT 0.00");
    $pdo->exec("ALTER TABLE requests ADD COLUMN IF NOT EXISTS payment_status ENUM('pending', 'paid') DEFAULT 'pending'");
    $pdo->exec("ALTER TABLE requests ADD COLUMN IF NOT EXISTS quantity_offered DECIMAL(10, 2) DEFAULT 0.00");
    
    echo "Columns added to requests table successfully!";
} catch (Exception $e) {
    echo "Error updating table: " . $e->getMessage();
}
?>