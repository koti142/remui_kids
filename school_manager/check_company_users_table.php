<?php
/**
 * Check Company Users Table - Diagnose the company_users table structure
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
$PAGE->set_url(new moodle_url('/theme/remui_kids/school_manager/check_company_users_table.php'));
$PAGE->set_title('Check Company Users Table');
$PAGE->set_heading('Check Company Users Table');
$PAGE->set_pagelayout('admin');

echo $OUTPUT->header();

echo "<div style='max-width: 1200px; margin: 0 auto; padding: 20px;'>";
echo "<h1>🔍 Check Company Users Table Structure</h1>";

// Check if company_users table exists
if (!$DB->get_manager()->table_exists('company_users')) {
    echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
    echo "<h3>❌ Table Not Found</h3>";
    echo "<p>The 'company_users' table does not exist. IOMAD may not be properly installed.</p>";
    echo "</div>";
    echo "</div>";
    echo $OUTPUT->footer();
    exit;
}

echo "<div style='background: #d4edda; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
echo "<h3>✅ Table Exists</h3>";
echo "<p>The 'company_users' table exists.</p>";
echo "</div>";

// Get table structure
echo "<h2>📋 Table Structure</h2>";
$table_info = $DB->get_manager()->get_columns('company_users');

if (!empty($table_info)) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%; margin: 10px 0;'>";
    echo "<tr style='background: #f0f0f0;'>";
    echo "<th style='padding: 8px;'>Column Name</th>";
    echo "<th style='padding: 8px;'>Data Type</th>";
    echo "<th style='padding: 8px;'>Null</th>";
    echo "<th style='padding: 8px;'>Key</th>";
    echo "<th style='padding: 8px;'>Default</th>";
    echo "<th style='padding: 8px;'>Extra</th>";
    echo "</tr>";
    
    foreach ($table_info as $column_name => $column_info) {
        $null_allowed = $column_info->not_null ? 'NO' : 'YES';
        $key_type = $column_info->primary_key ? 'PRI' : ($column_info->unique_key ? 'UNI' : ($column_info->multiple_key ? 'MUL' : ''));
        $default_value = $column_info->default_value !== null ? $column_info->default_value : 'NULL';
        
        echo "<tr>";
        echo "<td style='padding: 8px;'><strong>$column_name</strong></td>";
        echo "<td style='padding: 8px;'>{$column_info->meta_type}</td>";
        echo "<td style='padding: 8px;'>$null_allowed</td>";
        echo "<td style='padding: 8px;'>$key_type</td>";
        echo "<td style='padding: 8px;'>$default_value</td>";
        echo "<td style='padding: 8px;'>{$column_info->auto_increment}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
    echo "<h3>❌ Could not get table structure</h3>";
    echo "</div>";
}

// Get company information
$company_info = null;
$company_info = $DB->get_record_sql(
    "SELECT c.* 
     FROM {company} c 
     JOIN {company_users} cu ON c.id = cu.companyid 
     WHERE cu.userid = ? AND cu.managertype = 1",
    [$USER->id]
);

if (!$company_info) {
    $company_info = $DB->get_record_sql(
        "SELECT c.* 
         FROM {company} c 
         JOIN {company_users} cu ON c.id = cu.companyid 
         WHERE cu.userid = ?",
        [$USER->id]
    );
}

if ($company_info) {
    echo "<div style='background: #e6f3ff; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
    echo "<h3>🏫 Company Information</h3>";
    echo "<p><strong>Company:</strong> {$company_info->name} (ID: {$company_info->id})</p>";
    echo "</div>";
    
    // Show existing company users
    echo "<h2>👥 Existing Company Users</h2>";
    $existing_users = $DB->get_records_sql(
        "SELECT cu.*, u.username, u.firstname, u.lastname, u.email
         FROM {company_users} cu
         JOIN {user} u ON cu.userid = u.id
         WHERE cu.companyid = ?
         ORDER BY cu.timecreated DESC
         LIMIT 10",
        [$company_info->id]
    );
    
    if (!empty($existing_users)) {
        echo "<table border='1' style='border-collapse: collapse; width: 100%; margin: 10px 0;'>";
        echo "<tr style='background: #f0f0f0;'>";
        echo "<th style='padding: 8px;'>ID</th>";
        echo "<th style='padding: 8px;'>User ID</th>";
        echo "<th style='padding: 8px;'>Username</th>";
        echo "<th style='padding: 8px;'>Name</th>";
        echo "<th style='padding: 8px;'>Manager</th>";
        echo "<th style='padding: 8px;'>Educator</th>";
        echo "<th style='padding: 8px;'>Created</th>";
        echo "</tr>";
        
        foreach ($existing_users as $user) {
            $manager_type = $user->managertype ? 'Yes' : 'No';
            $educator = $user->educator ? 'Yes' : 'No';
            $created_date = date('Y-m-d H:i:s', $user->timecreated);
            
            echo "<tr>";
            echo "<td style='padding: 8px;'>{$user->id}</td>";
            echo "<td style='padding: 8px;'>{$user->userid}</td>";
            echo "<td style='padding: 8px;'>{$user->username}</td>";
            echo "<td style='padding: 8px;'>{$user->firstname} {$user->lastname}</td>";
            echo "<td style='padding: 8px;'>{$manager_type}</td>";
            echo "<td style='padding: 8px;'>{$educator}</td>";
            echo "<td style='padding: 8px;'>{$created_date}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<div style='color: orange; background: #fff3cd; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
        echo "<h3>⚠️ No Company Users Found</h3>";
        echo "<p>No users are currently associated with your company.</p>";
        echo "</div>";
    }
    
    // Test insertion with a dummy record
    echo "<h2>🧪 Test Insertion</h2>";
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_insert'])) {
        echo "<h3>Testing company_users insertion...</h3>";
        
        // Create a test user first
        $test_user_data = new stdClass();
        $test_user_data->username = 'test_user_' . time();
        $test_user_data->password = hash_internal_user_password('TestPassword123');
        $test_user_data->firstname = 'Test';
        $test_user_data->lastname = 'User';
        $test_user_data->email = 'test' . time() . '@example.com';
        $test_user_data->auth = 'manual';
        $test_user_data->confirmed = 1;
        $test_user_data->mnethostid = $CFG->mnet_localhost_id;
        $test_user_data->suspended = 0;
        $test_user_data->deleted = 0;
        
        try {
            $test_user_id = user_create_user($test_user_data, false, false);
            echo "<p>✅ Test user created with ID: $test_user_id</p>";
            
            // Now try to insert into company_users
            $test_company_user = new stdClass();
            $test_company_user->userid = $test_user_id;
            $test_company_user->companyid = $company_info->id;
            $test_company_user->managertype = 0;
            $test_company_user->educator = 0;
            $test_company_user->timecreated = time();
            $test_company_user->timemodified = time();
            
            $test_company_user_id = $DB->insert_record('company_users', $test_company_user);
            echo "<p>✅ Test company user created with ID: $test_company_user_id</p>";
            
            // Clean up
            $DB->delete_records('company_users', ['id' => $test_company_user_id]);
            $DB->delete_records('user', ['id' => $test_user_id]);
            echo "<p>✅ Test records cleaned up</p>";
            
            echo "<div style='background: #d4edda; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
            echo "<h3>✅ Test Successful</h3>";
            echo "<p>The company_users table insertion works correctly.</p>";
            echo "</div>";
            
        } catch (Exception $e) {
            echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
            echo "<h3>❌ Test Failed</h3>";
            echo "<p><strong>Error:</strong> " . $e->getMessage() . "</p>";
            echo "</div>";
        }
    } else {
        echo "<form method='POST' style='margin: 15px 0;'>";
        echo "<button type='submit' name='test_insert' style='background: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer;'>🧪 Test Company Users Insertion</button>";
        echo "</form>";
    }
} else {
    echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
    echo "<h3>❌ No Company Found</h3>";
    echo "<p>No company information found for the current school manager.</p>";
    echo "</div>";
}

echo "<div style='margin: 20px 0;'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/add_student.php' class='btn btn-primary' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Add New Student</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/student_management.php' class='btn btn-secondary' style='background: #6c757d; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Student Management</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/check_koti_student.php' class='btn btn-info' style='background: #17a2b8; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Check Koti Student</a>";
echo "</div>";

echo "</div>";

echo $OUTPUT->footer();
?>


