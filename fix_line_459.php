<?php
// Read the file
$lines = file('dashboards/farmer.php');

// Fix line 459 (index 458 since array is 0-based)
if (isset($lines[458])) {
    $lines[458] = "                        <p class=\"text-xl font-bold text-gray-900\"><?= number_format(\$upi_search_result['area'], 2) ?> Ha</p>\n";
}

// Write back to file
file_put_contents('dashboards/farmer.php', implode('', $lines));

echo "Line 459 syntax error fixed!";
?>
