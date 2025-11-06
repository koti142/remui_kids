<?php
require_once('../../config.php');
require_once($CFG->libdir . '/adminlib.php');

// Ensure user is logged in
require_login();

// Simple test to verify settings page is accessible
echo $OUTPUT->header();
echo "<h1>Settings Page Test</h1>";
echo "<p>If you can see this page, the settings page should be working.</p>";
echo "<p><a href='{$CFG->wwwroot}/theme/remui_kids/school_manager_settings.php'>Go to Settings Page</a></p>";
echo $OUTPUT->footer();
?>

