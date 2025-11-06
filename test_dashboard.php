<?php
/**
 * Test Dashboard Page - Debug the dashboard issue
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/theme/remui_kids/lib.php');

// Require login
require_login();

// Set up the page
global $USER, $DB, $PAGE, $OUTPUT, $CFG;

$PAGE->set_context(context_system::instance());
$PAGE->set_url('/theme/remui_kids/test_dashboard.php');
$PAGE->set_pagelayout('base');
$PAGE->set_title('Test Dashboard');
$PAGE->set_heading('Test Dashboard');

echo $OUTPUT->header();

echo "<h1>Dashboard Debug Information</h1>";

// Check user info
echo "<h2>User Information</h2>";
echo "<p><strong>User ID:</strong> " . $USER->id . "</p>";
echo "<p><strong>Username:</strong> " . $USER->username . "</p>";
echo "<p><strong>First Name:</strong> " . $USER->firstname . "</p>";
echo "<p><strong>Last Name:</strong> " . $USER->lastname . "</p>";

// Check cohorts
echo "<h2>Cohort Information</h2>";
$usercohorts = $DB->get_records_sql(
    "SELECT c.name, c.id 
     FROM {cohort} c 
     JOIN {cohort_members} cm ON c.id = cm.cohortid 
     WHERE cm.userid = ?",
    [$USER->id]
);

if (!empty($usercohorts)) {
    foreach ($usercohorts as $cohort) {
        echo "<p><strong>Cohort:</strong> " . htmlspecialchars($cohort->name) . " (ID: " . $cohort->id . ")</p>";
    }
} else {
    echo "<p><strong>No cohorts found for this user.</strong></p>";
}

// Check dashboard type
$dashboardtype = 'default';
if (!empty($usercohorts)) {
    $cohort = reset($usercohorts);
    $usercohortname = $cohort->name;
    
    if (preg_match('/grade\s*(?:1[0-2]|[8-9])/i', $usercohortname)) {
        $dashboardtype = 'highschool';
    } elseif (preg_match('/grade\s*[4-7]/i', $usercohortname)) {
        $dashboardtype = 'middle';
    } elseif (preg_match('/grade\s*[1-3]/i', $usercohortname)) {
        $dashboardtype = 'elementary';
    }
}

echo "<p><strong>Dashboard Type:</strong> " . $dashboardtype . "</p>";

// Check if functions exist
echo "<h2>Function Tests</h2>";
echo "<p><strong>theme_remui_kids_get_elementary_dashboard_stats:</strong> " . (function_exists('theme_remui_kids_get_elementary_dashboard_stats') ? 'EXISTS' : 'NOT FOUND') . "</p>";
echo "<p><strong>theme_remui_kids_get_elementary_courses:</strong> " . (function_exists('theme_remui_kids_get_elementary_courses') ? 'EXISTS' : 'NOT FOUND') . "</p>";
echo "<p><strong>theme_remui_kids_get_elementary_active_sections:</strong> " . (function_exists('theme_remui_kids_get_elementary_active_sections') ? 'EXISTS' : 'NOT FOUND') . "</p>";
echo "<p><strong>theme_remui_kids_get_elementary_active_lessons:</strong> " . (function_exists('theme_remui_kids_get_elementary_active_lessons') ? 'EXISTS' : 'NOT FOUND') . "</p>";

// Test function calls
if ($dashboardtype === 'elementary') {
    echo "<h2>Elementary Dashboard Data</h2>";
    
    try {
        $stats = theme_remui_kids_get_elementary_dashboard_stats($USER->id);
        echo "<p><strong>Stats:</strong> " . print_r($stats, true) . "</p>";
    } catch (Exception $e) {
        echo "<p><strong>Stats Error:</strong> " . $e->getMessage() . "</p>";
    }
    
    try {
        $courses = theme_remui_kids_get_elementary_courses($USER->id);
        echo "<p><strong>Courses Count:</strong> " . count($courses) . "</p>";
        if (!empty($courses)) {
            echo "<p><strong>First Course:</strong> " . print_r($courses[0], true) . "</p>";
        }
    } catch (Exception $e) {
        echo "<p><strong>Courses Error:</strong> " . $e->getMessage() . "</p>";
    }
}

// Check page layout and type
echo "<h2>Page Information</h2>";
echo "<p><strong>Page Layout:</strong> " . $PAGE->pagelayout . "</p>";
echo "<p><strong>Page Type:</strong> " . $PAGE->pagetype . "</p>";
echo "<p><strong>Page URL:</strong> " . $PAGE->url->out() . "</p>";

// Check if custom dashboard should show
$should_show_custom = ($PAGE->pagelayout == 'mydashboard' && $PAGE->pagetype == 'my-index');
echo "<p><strong>Should Show Custom Dashboard:</strong> " . ($should_show_custom ? 'YES' : 'NO') . "</p>";

echo "<h2>Links</h2>";
echo "<p><a href='/my/'>Go to /my/ page</a></p>";
echo "<p><a href='/theme/remui_kids/moodle_mycourses_g1.php'>Go to Grade 1 My Courses</a></p>";

echo $OUTPUT->footer();
?>