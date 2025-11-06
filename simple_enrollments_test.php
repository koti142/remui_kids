<?php
/**
 * Simple test to verify enrollments page accessibility
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

// Set page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/theme/remui_kids/simple_enrollments_test.php'));
$PAGE->set_title('Simple Enrollments Test');
$PAGE->set_heading('Simple Enrollments Test');

echo $OUTPUT->header();

echo "<div style='padding: 20px; background: white; margin: 20px; border-radius: 8px;'>";
echo "<h1>Simple Enrollments Test</h1>";

// Check if user has company manager role
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

if ($is_company_manager) {
    echo "<p style='color: green; font-weight: bold;'>✓ User has company manager role</p>";
    
    // Get company info
    $company_info = $DB->get_record_sql(
        "SELECT c.* 
         FROM {company} c 
         JOIN {company_users} cu ON c.id = cu.companyid 
         WHERE cu.userid = ? AND cu.managertype = 1",
        [$USER->id]
    );
    
    if ($company_info) {
        echo "<p style='color: green; font-weight: bold;'>✓ Company found: " . $company_info->name . "</p>";
        
        // Test the enrollments page
        echo "<h2>Test Enrollments Page</h2>";
        echo "<p><a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/enrollments.php' style='background: #007bff; color: white; padding: 15px 30px; text-decoration: none; border-radius: 5px; font-size: 16px; font-weight: bold;'>Click here to go to Enrollments Page</a></p>";
        
        // Test with redirect
        echo "<p><a href='{$CFG->wwwroot}/theme/remui_kids/enrollments_redirect.php' style='background: #28a745; color: white; padding: 15px 30px; text-decoration: none; border-radius: 5px; font-size: 16px; font-weight: bold;'>Click here to test redirect to Enrollments</a></p>";
        
    } else {
        echo "<p style='color: red; font-weight: bold;'>✗ No company found for current user</p>";
    }
} else {
    echo "<p style='color: red; font-weight: bold;'>✗ User does not have company manager role</p>";
}

echo "<h2>Debug Information</h2>";
echo "<p><strong>User ID:</strong> " . $USER->id . "</p>";
echo "<p><strong>Username:</strong> " . $USER->username . "</p>";
echo "<p><strong>Full Name:</strong> " . fullname($USER) . "</p>";
echo "<p><strong>Is Company Manager:</strong> " . ($is_company_manager ? 'Yes' : 'No') . "</p>";

echo "<h2>File Paths</h2>";
echo "<p><strong>Enrollments Page:</strong> " . $CFG->wwwroot . "/theme/remui_kids/school_manager/enrollments.php</p>";
echo "<p><strong>File Exists:</strong> " . (file_exists($CFG->dirroot . "/theme/remui_kids/school_manager/enrollments.php") ? 'Yes' : 'No') . "</p>";

echo "</div>";

echo $OUTPUT->footer();
?>

