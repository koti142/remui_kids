<?php
/**
 * Test page to verify enrollments page accessibility
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

// Set page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/theme/remui_kids/test_enrollments.php'));
$PAGE->set_title('Test Enrollments Page');
$PAGE->set_heading('Test Enrollments Page');

echo $OUTPUT->header();

echo "<div style='padding: 20px; background: white; margin: 20px; border-radius: 8px;'>";
echo "<h1>Enrollments Page Test</h1>";
echo "<p>This is a test page to verify that the enrollments page is accessible.</p>";
echo "<p><strong>Current User:</strong> " . fullname($USER) . "</p>";
echo "<p><strong>User ID:</strong> " . $USER->id . "</p>";

// Check if user has company manager role
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

echo "<p><strong>Is Company Manager:</strong> " . ($is_company_manager ? 'Yes' : 'No') . "</p>";

if ($is_company_manager) {
    // Get company info
    $company_info = $DB->get_record_sql(
        "SELECT c.* 
         FROM {company} c 
         JOIN {company_users} cu ON c.id = cu.companyid 
         WHERE cu.userid = ? AND cu.managertype = 1",
        [$USER->id]
    );
    
    if ($company_info) {
        echo "<p><strong>Company:</strong> " . $company_info->name . "</p>";
        echo "<p><strong>Company ID:</strong> " . $company_info->id . "</p>";
    } else {
        echo "<p><strong>Company:</strong> Not found</p>";
    }
}

echo "<hr>";
echo "<h2>Navigation Test</h2>";
echo "<p><a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/enrollments.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Go to Enrollments Page</a></p>";
echo "<p><a href='{$CFG->wwwroot}/theme/remui_kids/school_manager_dashboard.php' style='background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Go to Dashboard</a></p>";

echo "</div>";

echo $OUTPUT->footer();
?>

