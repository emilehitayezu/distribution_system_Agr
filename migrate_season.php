<?php
require_once 'db.php';

try {
    $pdo->exec("ALTER TABLE requests ADD COLUMN season VARCHAR(50) DEFAULT '2024 Season A'");
    echo "Column 'season' added successfully!";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>