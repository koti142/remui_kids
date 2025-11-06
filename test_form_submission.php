<?php
/**
 * Test form submission for Add Student
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG;

echo "<h1>Test Form Submission</h1>";

// Check if form was submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    echo "<h2>Form Submitted Successfully!</h2>";
    echo "<p>POST data received:</p>";
    echo "<pre>" . print_r($_POST, true) . "</pre>";
    
    // Check if submit_student button was clicked
    if (isset($_POST['submit_student'])) {
        echo "<p style='color: green; font-weight: bold;'>✓ submit_student button detected!</p>";
    } else {
        echo "<p style='color: red; font-weight: bold;'>✗ submit_student button NOT detected!</p>";
    }
} else {
    echo "<h2>Test Form</h2>";
    echo "<p>This form will test the submission to the add_student.php page.</p>";
    
    echo "<form method='POST' action='" . $CFG->wwwroot . "/theme/remui_kids/school_manager/add_student.php'>";
    echo "<p>Username: <input type='text' name='username' value='teststudent" . time() . "' required></p>";
    echo "<p>Password: <input type='password' name='password' value='testpass123' required></p>";
    echo "<p>First Name: <input type='text' name='firstname' value='Test' required></p>";
    echo "<p>Last Name: <input type='text' name='lastname' value='Student' required></p>";
    echo "<p>Email: <input type='email' name='email' value='teststudent" . time() . "@example.com' required></p>";
    echo "<p>Grade Level: <select name='grade_level'><option value='Grade 9'>Grade 9</option></select></p>";
    echo "<p><button type='submit' name='submit_student'>Test Add Student</button></p>";
    echo "</form>";
    
    echo "<hr>";
    echo "<h3>Direct Link Test</h3>";
    echo "<p><a href='" . $CFG->wwwroot . "/theme/remui_kids/school_manager/add_student.php' target='_blank'>Open Add Student Page</a></p>";
    
    echo "<h3>Current User Info</h3>";
    echo "<p>User ID: " . $USER->id . "</p>";
    echo "<p>Username: " . $USER->username . "</p>";
    
    // Check company info
    $company_info = $DB->get_record_sql(
        "SELECT c.* 
         FROM {company} c 
         JOIN {company_users} cu ON c.id = cu.companyid 
         WHERE cu.userid = ? AND cu.managertype = 1",
        [$USER->id]
    );
    
    if ($company_info) {
        echo "<p>Company: " . $company_info->name . " (ID: " . $company_info->id . ")</p>";
    } else {
        echo "<p style='color: red;'>No company found for this user</p>";
    }
}
?>






