<?php
/**
 * Test script for Add Student functionality
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG;

echo "<h1>Test Add Student Functionality</h1>";

// Check if user has company manager role
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

echo "<p>User ID: " . $USER->id . "</p>";
echo "<p>Is Company Manager: " . ($is_company_manager ? 'Yes' : 'No') . "</p>";

// Get company information
$company_info = null;
if ($DB->get_manager()->table_exists('company') && $DB->get_manager()->table_exists('company_users')) {
    $company_info = $DB->get_record_sql(
        "SELECT c.* 
         FROM {company} c 
         JOIN {company_users} cu ON c.id = cu.companyid 
         WHERE cu.userid = ? AND cu.managertype = 1",
        [$USER->id]
    );
    
    if ($company_info) {
        echo "<p>Company found: " . $company_info->name . " (ID: " . $company_info->id . ")</p>";
    } else {
        echo "<p>No company found with managertype = 1</p>";
        
        // Try alternative query
        $company_info = $DB->get_record_sql(
            "SELECT c.* 
             FROM {company} c 
             JOIN {company_users} cu ON c.id = cu.companyid 
             WHERE cu.userid = ?",
            [$USER->id]
        );
        
        if ($company_info) {
            echo "<p>Company found with alternative query: " . $company_info->name . " (ID: " . $company_info->id . ")</p>";
        } else {
            echo "<p>No company found at all</p>";
        }
    }
} else {
    echo "<p>Company tables don't exist</p>";
}

// Check if student role exists
$student_role = $DB->get_record('role', ['shortname' => 'student']);
echo "<p>Student role exists: " . ($student_role ? 'Yes (ID: ' . $student_role->id . ')' : 'No') . "</p>";

// Test form URL
echo "<p>Add Student URL: <a href='" . $CFG->wwwroot . "/theme/remui_kids/school_manager/add_student.php'>" . $CFG->wwwroot . "/theme/remui_kids/school_manager/add_student.php</a></p>";

echo "<h2>Test Form Submission</h2>";
echo "<form method='POST' action='" . $CFG->wwwroot . "/theme/remui_kids/school_manager/add_student.php'>";
echo "<p>Username: <input type='text' name='username' value='teststudent" . time() . "' required></p>";
echo "<p>Password: <input type='password' name='password' value='testpass123' required></p>";
echo "<p>First Name: <input type='text' name='firstname' value='Test' required></p>";
echo "<p>Last Name: <input type='text' name='lastname' value='Student' required></p>";
echo "<p>Email: <input type='email' name='email' value='teststudent" . time() . "@example.com' required></p>";
echo "<p>Grade Level: <select name='grade_level'><option value='Grade 9'>Grade 9</option></select></p>";
echo "<p><button type='submit' name='submit_student'>Test Add Student</button></p>";
echo "</form>";
?>






