<?php
/**
 * Debug version of enrollments page to identify issues
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

// Set page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/theme/remui_kids/debug_enrollments.php'));
$PAGE->set_title('Debug Enrollments Page');
$PAGE->set_heading('Debug Enrollments Page');

echo $OUTPUT->header();

echo "<div style='padding: 20px; background: white; margin: 20px; border-radius: 8px;'>";
echo "<h1>Debug Enrollments Page</h1>";

// Check if user has company manager role
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

echo "<h2>User Information</h2>";
echo "<p><strong>User ID:</strong> " . $USER->id . "</p>";
echo "<p><strong>Username:</strong> " . $USER->username . "</p>";
echo "<p><strong>Full Name:</strong> " . fullname($USER) . "</p>";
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
        echo "<h2>Company Information</h2>";
        echo "<p><strong>Company ID:</strong> " . $company_info->id . "</p>";
        echo "<p><strong>Company Name:</strong> " . $company_info->name . "</p>";
        echo "<p><strong>Company Short Name:</strong> " . $company_info->shortname . "</p>";
    } else {
        echo "<h2>Company Information</h2>";
        echo "<p><strong>Error:</strong> No company found for current user</p>";
    }
} else {
    echo "<h2>Access Denied</h2>";
    echo "<p>You do not have company manager role. Cannot access enrollments page.</p>";
}

echo "<h2>File Paths</h2>";
echo "<p><strong>Enrollments Page Path:</strong> " . $CFG->wwwroot . "/theme/remui_kids/school_manager/enrollments.php</p>";
echo "<p><strong>File Exists:</strong> " . (file_exists($CFG->dirroot . "/theme/remui_kids/school_manager/enrollments.php") ? 'Yes' : 'No') . "</p>";

echo "<h2>Navigation Links</h2>";
echo "<p><a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/enrollments.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Go to Enrollments Page</a></p>";
echo "<p><a href='{$CFG->wwwroot}/theme/remui_kids/school_manager_dashboard.php' style='background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Go to Dashboard</a></p>";
echo "<p><a href='{$CFG->wwwroot}/theme/remui_kids/test_enrollments.php' style='background: #ffc107; color: black; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Go to Test Page</a></p>";

echo "</div>";

echo $OUTPUT->footer();
?>

