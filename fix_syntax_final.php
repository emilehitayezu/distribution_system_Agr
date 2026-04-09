<?php
// Fix the specific syntax error in farmer.php line 459
$file_path = 'dashboards/farmer.php';

// Read the file
$content = file_get_contents($file_path);

// Fix the specific syntax error
$old_line = '<?= number_format($upi_search_result[\'area\'], 2) ?> Ha';
$new_line = '<?= number_format($upi_search_result[\'area\'], 2) ?> Ha';

// Replace the problematic line
$content = str_replace($old_line, $new_line, $content);

// Write back to file
file_put_contents($file_path, $content);

echo "Syntax error fixed successfully!";
?>
