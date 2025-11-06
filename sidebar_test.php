<?php
/**
 * Sidebar Test Page - Debug sidebar visibility issues
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

// Check if user has company manager role
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

if (!$is_company_manager) {
    redirect($CFG->wwwroot . '/my/', 'Access denied. School manager role required.', null, \core\output\notification::NOTIFY_ERROR);
}

// Get company info
$company_info = $DB->get_record_sql(
    "SELECT c.* 
     FROM {company} c 
     JOIN {company_users} cu ON c.id = cu.companyid 
     WHERE cu.userid = ? AND cu.managertype = 1",
    [$USER->id]
);

if (!$company_info) {
    redirect($CFG->wwwroot . '/my/', 'No company found for current user.', null, \core\output\notification::NOTIFY_ERROR);
}

// Prepare sidebar context
$sidebarcontext = [
    'config' => [
        'wwwroot' => $CFG->wwwroot
    ],
    'company_name' => $company_info->name,
    'company_logo_url' => !empty($company_info->logo) ? $company_info->logo : '',
    'has_logo' => !empty($company_info->logo),
    'user_info' => [
        'fullname' => fullname($USER)
    ],
    'dashboard_active' => true,
    'teachers_active' => false,
    'students_active' => false,
    'courses_active' => false,
    'enrollments_active' => false,
    'add_users_active' => false,
    'analytics_active' => false,
    'reports_active' => false,
    'course_reports_active' => false,
    'settings_active' => false,
    'help_active' => false
];

// Set page context
$PAGE->set_context(context_system::instance());
$PAGE->set_url('/theme/remui_kids/sidebar_test.php');
$PAGE->set_title('Sidebar Test - ' . $company_info->name);
$PAGE->set_heading('Sidebar Test');

// Output the header first
echo $OUTPUT->header();

// Render the school manager sidebar
try {
    echo $OUTPUT->render_from_template('theme_remui_kids/school_manager_sidebar', $sidebarcontext);
} catch (Exception $e) {
    echo "<div style='color: red; padding: 20px;'>Error loading sidebar: " . htmlspecialchars($e->getMessage()) . "</div>";
}

// Test content
echo "<div style='margin-left: 300px; padding: 20px;'>";
echo "<h1>Sidebar Test Page</h1>";
echo "<p>This page is used to test if the sidebar is displaying correctly.</p>";
echo "<p>If you can see the sidebar on the left, it's working properly.</p>";
echo "<p>If the sidebar is not visible, check the browser console for error messages.</p>";

echo "<h2>Debug Information</h2>";
echo "<p><strong>User ID:</strong> " . $USER->id . "</p>";
echo "<p><strong>User Name:</strong> " . fullname($USER) . "</p>";
echo "<p><strong>Company ID:</strong> " . $company_info->id . "</p>";
echo "<p><strong>Company Name:</strong> " . $company_info->name . "</p>";
echo "<p><strong>Is Company Manager:</strong> " . ($is_company_manager ? 'Yes' : 'No') . "</p>";

echo "<h2>Template Test</h2>";
echo "<p>Testing if the sidebar template can be rendered...</p>";

// Test template rendering
$test_context = [
    'config' => ['wwwroot' => $CFG->wwwroot],
    'company_name' => 'Test Company',
    'user_info' => ['fullname' => 'Test User'],
    'dashboard_active' => true
];

try {
    $rendered = $OUTPUT->render_from_template('theme_remui_kids/school_manager_sidebar', $test_context);
    echo "<p style='color: green;'>✅ Template rendered successfully!</p>";
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Template rendering failed: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "</div>";

echo $OUTPUT->footer();
?>

