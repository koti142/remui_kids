<?php
/**
 * Quick Database Test - Test company_users insertion directly
 */

require_once('../../../config.php');
require_login();

global $USER, $DB, $CFG;

// Check if user has company manager role
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

if (!$is_company_manager) {
    die('Access denied. School manager role required.');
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
    die('No company found for current user.');
}

echo "<h1>Quick Database Test</h1>";
echo "<p>Company: {$company_info->name} (ID: {$company_info->id})</p>";

// Test 1: Check table structure
echo "<h2>Table Structure</h2>";
$columns = $DB->get_manager()->get_columns('company_users');
echo "<table border='1'>";
echo "<tr><th>Column</th><th>Type</th><th>Null</th><th>Default</th></tr>";
foreach ($columns as $name => $col) {
    echo "<tr>";
    echo "<td>$name</td>";
    echo "<td>{$col->meta_type}</td>";
    echo "<td>" . ($col->not_null ? 'NO' : 'YES') . "</td>";
    echo "<td>" . ($col->default_value ?? 'NULL') . "</td>";
    echo "</tr>";
}
echo "</table>";

// Test 2: Check existing records
echo "<h2>Existing Records</h2>";
$existing = $DB->get_records_sql(
    "SELECT * FROM {company_users} WHERE companyid = ? LIMIT 3",
    [$company_info->id]
);

if ($existing) {
    echo "<table border='1'>";
    echo "<tr>";
    foreach (array_keys((array)$existing[0]) as $field) {
        echo "<th>$field</th>";
    }
    echo "</tr>";
    
    foreach ($existing as $record) {
        echo "<tr>";
        foreach ((array)$record as $value) {
            echo "<td>$value</td>";
        }
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No existing records found.</p>";
}

// Test 3: Try insertion
echo "<h2>Test Insertion</h2>";

// Create a test user first
$test_user_data = new stdClass();
$test_user_data->username = 'test_' . time();
$test_user_data->password = hash_internal_user_password('Test123');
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
    echo "<p>✅ Test user created: ID $test_user_id</p>";
    
    // Try company_users insertion
    $company_user = new stdClass();
    $company_user->userid = $test_user_id;
    $company_user->companyid = $company_info->id;
    $company_user->managertype = 0;
    $company_user->educator = 0;
    $company_user->timecreated = time();
    $company_user->timemodified = time();
    
    echo "<p>Attempting insertion with data:</p>";
    echo "<pre>" . print_r($company_user, true) . "</pre>";
    
    $company_user_id = $DB->insert_record('company_users', $company_user);
    echo "<p>✅ Company user created: ID $company_user_id</p>";
    
    // Clean up
    $DB->delete_records('company_users', ['id' => $company_user_id]);
    $DB->delete_records('user', ['id' => $test_user_id]);
    echo "<p>✅ Test records cleaned up</p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
    
    // Try alternative SQL
    echo "<h3>Testing Alternative SQL</h3>";
    try {
        $sql = "INSERT INTO {company_users} (userid, companyid, managertype, educator, timecreated, timemodified) VALUES (?, ?, ?, ?, ?, ?)";
        $params = [$test_user_id, $company_info->id, 0, 0, time(), time()];
        
        $result = $DB->execute($sql, $params);
        echo "<p>✅ Alternative SQL successful</p>";
        
        // Clean up
        $DB->delete_records('company_users', ['userid' => $test_user_id]);
        $DB->delete_records('user', ['id' => $test_user_id]);
        
    } catch (Exception $e2) {
        echo "<p style='color: red;'>❌ Alternative SQL also failed: " . $e2->getMessage() . "</p>";
    }
}

echo "<p><a href='add_student.php'>Back to Add Student</a></p>";
?>


