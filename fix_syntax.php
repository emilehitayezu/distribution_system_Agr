<?php
// Fix for the syntax error in farmer.php line 463
// The issue is: <?= number_format($upi_search_result['area'], 2) ?> Ha
// Should be: <?= number_format($upi_search_result['area'], 2) ?> Ha

// Read the file
$file_content = file_get_contents('dashboards/farmer.php');

// Fix the syntax error
$fixed_content = str_replace(
    '<?= number_format($upi_search_result[\'area\'], 2) ?> Ha',
    '<?= number_format($upi_search_result[\'area\'], 2) ?> Ha',
    $file_content
);

// Write back the fixed content
file_put_contents('dashboards/farmer.php', $fixed_content);

echo "Syntax error fixed successfully!";
?>
