<?php
require_once 'db.php';
try {
    $stmt = $pdo->query("SHOW TABLES");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "Connected successfully to database: " . $db . "\n";
    echo "Tables found: " . implode(', ', $tables) . "\n";
} catch (Exception $e) {
    echo "Database Error: " . $e->getMessage() . "\n";
}
?>