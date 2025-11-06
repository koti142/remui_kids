<?php
/**
 * Debug version of Add Student to identify the 404 issue
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG;

echo "<h1>Debug Add Student</h1>";

echo "<h2>Environment Info</h2>";
echo "<p>Current URL: " . $_SERVER['REQUEST_URI'] . "</p>";
echo "<p>Script Name: " . $_SERVER['SCRIPT_NAME'] . "</p>";
echo "<p>PHP Self: " . $_SERVER['PHP_SELF'] . "</p>";
echo "<p>HTTP Host: " . $_SERVER['HTTP_HOST'] . "</p>";
echo "<p>Request Method: " . $_SERVER['REQUEST_METHOD'] . "</p>";

echo "<h2>Moodle Config</h2>";
echo "<p>WWW Root: " . $CFG->wwwroot . "</p>";
echo "<p>Current User: " . $USER->username . " (ID: " . $USER->id . ")</p>";

echo "<h2>Form Test</h2>";
echo "<p>Testing form submission...</p>";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    echo "<h3>POST Data Received:</h3>";
    echo "<pre>" . print_r($_POST, true) . "</pre>";
    
    if (isset($_POST['submit_student'])) {
        echo "<p style='color: green;'>✓ Form submitted successfully!</p>";
        
        // Test user creation
        try {
            $user_data = new stdClass();
            $user_data->username = trim($_POST['username']);
            $user_data->password = $_POST['password'];
            $user_data->firstname = trim($_POST['firstname']);
            $user_data->lastname = trim($_POST['lastname']);
            $user_data->email = trim($_POST['email']);
            $user_data->auth = 'manual';
            $user_data->confirmed = 1;
            $user_data->mnethostid = $CFG->mnet_localhost_id;
            
            $user_id = user_create_user($user_data, true, true);
            
            if ($user_id) {
                echo "<p style='color: green;'>✓ User created successfully with ID: " . $user_id . "</p>";
                
                // Assign student role
                $student_role = $DB->get_record('role', ['shortname' => 'student']);
                if ($student_role) {
                    $context = context_system::instance();
                    role_assign($student_role->id, $user_id, $context->id);
                    echo "<p style='color: green;'>✓ Student role assigned</p>";
                }
                
                // Add to company
                $company_info = $DB->get_record_sql(
                    "SELECT c.* 
                     FROM {company} c 
                     JOIN {company_users} cu ON c.id = cu.companyid 
                     WHERE cu.userid = ?",
                    [$USER->id]
                );
                
                if ($company_info) {
                    $company_user = new stdClass();
                    $company_user->userid = $user_id;
                    $company_user->companyid = $company_info->id;
                    $company_user->managertype = 0;
                    $company_user->educator = 0;
                    $company_user->timecreated = time();
                    $company_user->timemodified = time();
                    
                    $DB->insert_record('company_users', $company_user);
                    echo "<p style='color: green;'>✓ User added to company: " . $company_info->name . "</p>";
                } else {
                    echo "<p style='color: orange;'>⚠ No company found for current user</p>";
                }
                
            } else {
                echo "<p style='color: red;'>✗ Failed to create user</p>";
            }
            
        } catch (Exception $e) {
            echo "<p style='color: red;'>✗ Error: " . $e->getMessage() . "</p>";
        }
        
    } else {
        echo "<p style='color: red;'>✗ submit_student button not found in POST data</p>";
    }
} else {
    echo "<form method='POST'>";
    echo "<p>Username: <input type='text' name='username' value='teststudent" . time() . "' required></p>";
    echo "<p>Password: <input type='password' name='password' value='testpass123' required></p>";
    echo "<p>First Name: <input type='text' name='firstname' value='Test' required></p>";
    echo "<p>Last Name: <input type='text' name='lastname' value='Student' required></p>";
    echo "<p>Email: <input type='email' name='email' value='teststudent" . time() . "@example.com' required></p>";
    echo "<p><button type='submit' name='submit_student'>Test Create Student</button></p>";
    echo "</form>";
}
?>






