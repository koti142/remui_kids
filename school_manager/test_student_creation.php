<?php
/**
 * Test Student Creation - Simple test to verify student creation works
 */

require_once('../../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

// Check if user has company manager role (school manager)
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

// If not a company manager, redirect
if (!$is_company_manager) {
    redirect($CFG->wwwroot . '/my/', 'Access denied. School manager role required.', null, \core\output\notification::NOTIFY_ERROR);
}

// Set page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/theme/remui_kids/school_manager/test_student_creation.php'));
$PAGE->set_title('Test Student Creation');
$PAGE->set_heading('Test Student Creation');
$PAGE->set_pagelayout('admin');

echo $OUTPUT->header();

echo "<div style='max-width: 1200px; margin: 0 auto; padding: 20px;'>";
echo "<h1>🧪 Test Student Creation</h1>";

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
}

if (!$company_info) {
    echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
    echo "<h3>❌ No Company Found</h3>";
    echo "<p>No company information found for the current school manager.</p>";
    echo "</div>";
    echo "</div>";
    echo $OUTPUT->footer();
    exit;
}

echo "<div style='background: #e6f3ff; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
echo "<h3>🏫 Company Information</h3>";
echo "<p><strong>Company:</strong> {$company_info->name} (ID: {$company_info->id})</p>";
echo "</div>";

// Handle test creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_create'])) {
    echo "<h2>🧪 Testing Student Creation...</h2>";
    
    $test_username = 'test_student_' . time();
    $test_password = 'TestPassword123';
    $test_firstname = 'Test';
    $test_lastname = 'Student';
    $test_email = 'teststudent' . time() . '@example.com';
    
    echo "<p><strong>Creating test student:</strong></p>";
    echo "<ul>";
    echo "<li>Username: $test_username</li>";
    echo "<li>Name: $test_firstname $test_lastname</li>";
    echo "<li>Email: $test_email</li>";
    echo "<li>Company: {$company_info->name}</li>";
    echo "</ul>";
    
    try {
        // Start transaction
        $transaction = $DB->start_delegated_transaction();
        
        // Create user data
        $user_data = new stdClass();
        $user_data->username = $test_username;
        $user_data->password = hash_internal_user_password($test_password);
        $user_data->firstname = $test_firstname;
        $user_data->lastname = $test_lastname;
        $user_data->email = $test_email;
        $user_data->phone1 = '';
        $user_data->city = '';
        $user_data->country = '';
        $user_data->description = '';
        $user_data->auth = 'manual';
        $user_data->confirmed = 1;
        $user_data->mnethostid = $CFG->mnet_localhost_id;
        $user_data->suspended = 0;
        $user_data->deleted = 0;
        
        // Create user
        $user_id = user_create_user($user_data, false, false);
        echo "<p>✅ User created with ID: $user_id</p>";
        
        // Assign student role
        $student_role = $DB->get_record('role', ['shortname' => 'student']);
        if ($student_role) {
            role_assign($student_role->id, $user_id, $context->id);
            echo "<p>✅ Student role assigned</p>";
        } else {
            throw new Exception('Student role not found');
        }
        
        // Add to company
        $company_user = new stdClass();
        $company_user->userid = $user_id;
        $company_user->companyid = $company_info->id;
        $company_user->managertype = 0;
        $company_user->educator = 0;
        $company_user->timecreated = time();
        $company_user->timemodified = time();
        
        $company_user_id = $DB->insert_record('company_users', $company_user);
        echo "<p>✅ Company association created with ID: $company_user_id</p>";
        
        // Verify everything
        $created_user = $DB->get_record('user', ['id' => $user_id]);
        $has_student_role = $DB->record_exists('role_assignments', [
            'userid' => $user_id,
            'roleid' => $student_role->id,
            'contextid' => $context->id
        ]);
        $in_company = $DB->record_exists('company_users', [
            'userid' => $user_id,
            'companyid' => $company_info->id
        ]);
        
        if ($created_user && $has_student_role && $in_company) {
            echo "<p>✅ All verifications passed</p>";
            
            // Commit transaction
            $transaction->allow_commit();
            
            echo "<div style='background: #d4edda; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
            echo "<h3>✅ Test Successful!</h3>";
            echo "<p>Student creation is working correctly. The test student has been created and will appear in your student management list.</p>";
            echo "<p><strong>Test Student Details:</strong></p>";
            echo "<ul>";
            echo "<li>Username: $test_username</li>";
            echo "<li>Password: $test_password</li>";
            echo "<li>Name: $test_firstname $test_lastname</li>";
            echo "<li>Email: $test_email</li>";
            echo "</ul>";
            echo "</div>";
            
            // Clean up after 5 seconds
            echo "<script>setTimeout(function() { window.location.href = '{$CFG->wwwroot}/theme/remui_kids/student_management.php'; }, 5000);</script>";
            echo "<p><em>Redirecting to Student Management in 5 seconds...</em></p>";
            
        } else {
            throw new Exception('Verification failed');
        }
        
    } catch (Exception $e) {
        // Rollback transaction
        if (isset($transaction)) {
            $transaction->rollback($e);
        }
        
        echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
        echo "<h3>❌ Test Failed</h3>";
        echo "<p><strong>Error:</strong> " . $e->getMessage() . "</p>";
        echo "</div>";
    }
} else {
    echo "<h2>📋 Pre-Test Checks</h2>";
    
    // Check student role
    $student_role = $DB->get_record('role', ['shortname' => 'student']);
    if ($student_role) {
        echo "<p>✅ Student role exists (ID: {$student_role->id})</p>";
    } else {
        echo "<p>❌ Student role not found</p>";
    }
    
    // Check company_users table
    if ($DB->get_manager()->table_exists('company_users')) {
        echo "<p>✅ company_users table exists</p>";
    } else {
        echo "<p>❌ company_users table not found</p>";
    }
    
    // Check company info
    if ($company_info) {
        echo "<p>✅ Company info found: {$company_info->name}</p>";
    } else {
        echo "<p>❌ Company info not found</p>";
    }
    
    echo "<div style='background: #fff3cd; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
    echo "<h3>🧪 Ready to Test</h3>";
    echo "<p>Click the button below to create a test student and verify that the student creation process works correctly.</p>";
    echo "<form method='POST' style='margin-top: 15px;'>";
    echo "<button type='submit' name='test_create' style='background: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer;'>🧪 Create Test Student</button>";
    echo "</form>";
    echo "</div>";
}

echo "<div style='margin: 20px 0;'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/add_student.php' class='btn btn-primary' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Add New Student</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/student_management.php' class='btn btn-secondary' style='background: #6c757d; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Student Management</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/check_company_users_table.php' class='btn btn-info' style='background: #17a2b8; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Check Table Structure</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/check_koti_student.php' class='btn btn-warning' style='background: #ffc107; color: black; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Check Koti Student</a>";
echo "</div>";

echo "</div>";

echo $OUTPUT->footer();
?>


