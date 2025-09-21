<?php
echo "<h2>Timezone Debug Information</h2>";
echo "PHP Default Timezone: " . date_default_timezone_get() . "<br><br>";

echo "Current PHP Time: " . date('Y-m-d H:i:s') . "<br>";
echo "Current UTC Time: " . gmdate('Y-m-d H:i:s') . "<br><br>";

// Get server time
echo "Server Time (via shell): ";
echo shell_exec('date') . "<br><br>";

// Test with IST
date_default_timezone_set('Asia/Kolkata');
echo "IST Time (Asia/Kolkata): " . date('Y-m-d H:i:s') . "<br>";
?>