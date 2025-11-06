<?php
/**
 * Test Teacher Creation - Test the fixed add teacher functionality
 */

require_once('../../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT;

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
    die('No company found for the current school manager.');
}

echo "<h1>Test Teacher Creation</h1>";
echo "<p><strong>Company:</strong> " . htmlspecialchars($company_info->name) . " (ID: " . $company_info->id . ")</p>";

// Test the company_users table structure
echo "<h2>Company Users Table Check</h2>";

if ($DB->get_manager()->table_exists('company_users')) {
    echo "<p>✅ company_users table exists</p>";
    
    // Get table structure
    $table_info = $DB->get_records_sql("DESCRIBE {company_users}", []);
    
    if ($table_info) {
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
        
        foreach ($table_info as $field) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($field->Field) . "</td>";
            echo "<td>" . htmlspecialchars($field->Type) . "</td>";
            echo "<td>" . htmlspecialchars($field->Null) . "</td>";
            echo "<td>" . htmlspecialchars($field->Key) . "</td>";
            echo "<td>" . htmlspecialchars($field->Default) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
} else {
    echo "<p>❌ company_users table does not exist</p>";
}

// Test a simple insert to see what error we get
echo "<h2>Test Database Insert</h2>";

try {
    // Try to insert a test record
    $test_record = new stdClass();
    $test_record->userid = 999999; // Non-existent user ID
    $test_record->companyid = $company_info->id;
    $test_record->managertype = 0;
    $test_record->educator = 1;
    $test_record->timecreated = time();
    $test_record->timemodified = time();
    
    $result = $DB->insert_record('company_users', $test_record);
    echo "<p>✅ Test insert successful (ID: $result)</p>";
    
    // Clean up the test record
    $DB->delete_records('company_users', ['id' => $result]);
    echo "<p>✅ Test record cleaned up</p>";
    
} catch (Exception $e) {
    echo "<p>❌ Test insert failed: " . $e->getMessage() . "</p>";
    
    // Try with minimal fields
    try {
        $test_record_minimal = new stdClass();
        $test_record_minimal->userid = 999998;
        $test_record_minimal->companyid = $company_info->id;
        
        $result = $DB->insert_record('company_users', $test_record_minimal);
        echo "<p>✅ Minimal insert successful (ID: $result)</p>";
        
        // Clean up
        $DB->delete_records('company_users', ['id' => $result]);
        echo "<p>✅ Minimal test record cleaned up</p>";
        
    } catch (Exception $e2) {
        echo "<p>❌ Minimal insert also failed: " . $e2->getMessage() . "</p>";
        
        // Try direct SQL
        try {
            $sql = "INSERT INTO {company_users} (userid, companyid) VALUES (?, ?)";
            $DB->execute($sql, [999997, $company_info->id]);
            echo "<p>✅ Direct SQL insert successful</p>";
            
            // Clean up
            $DB->delete_records('company_users', ['userid' => 999997, 'companyid' => $company_info->id]);
            echo "<p>✅ Direct SQL test record cleaned up</p>";
            
        } catch (Exception $e3) {
            echo "<p>❌ Direct SQL insert failed: " . $e3->getMessage() . "</p>";
        }
    }
}

// Show current teachers
echo "<h2>Current Teachers in Your Company</h2>";

$current_teachers = $DB->get_records_sql(
    "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
            GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles,
            cu.managertype, cu.educator
     FROM {user} u
     INNER JOIN {company_users} cu ON u.id = cu.userid AND cu.companyid = ? AND cu.managertype = 0
     INNER JOIN {role_assignments} ra ON u.id = ra.userid
     INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname IN ('teacher', 'editingteacher', 'coursecreator')
     WHERE u.deleted = 0
     GROUP BY u.id, u.username, u.firstname, u.lastname, u.email, cu.managertype, cu.educator
     ORDER BY u.firstname, u.lastname",
    [$company_info->id]
);

echo "<p><strong>Current teacher count:</strong> " . count($current_teachers) . "</p>";

if (!empty($current_teachers)) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th><th>Manager</th><th>Educator</th></tr>";
    
    foreach ($current_teachers as $teacher) {
        $manager = $teacher->managertype ? 'Yes' : 'No';
        $educator = $teacher->educator ? 'Yes' : 'No';
        
        echo "<tr>";
        echo "<td>" . $teacher->id . "</td>";
        echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->roles) . "</td>";
        echo "<td>" . $manager . "</td>";
        echo "<td>" . $educator . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No teachers found in your company.</p>";
}

echo "<h2>Test Form</h2>";
echo "<p>Use this form to test the fixed add teacher functionality:</p>";

echo "<form method='POST' action='add_teacher.php' style='border: 1px solid #ccc; padding: 20px; margin: 20px 0;'>";
echo "<input type='hidden' name='sesskey' value='" . sesskey() . "'>";

echo "<div style='display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 20px;'>";
echo "<div>";
echo "<label>Username *</label><br>";
echo "<input type='text' name='username' value='test_teacher_" . time() . "' required style='width: 100%; padding: 8px;'>";
echo "</div>";

echo "<div>";
echo "<label>Password *</label><br>";
echo "<input type='password' name='password' value='Test123!' required style='width: 100%; padding: 8px;'>";
echo "</div>";

echo "<div>";
echo "<label>First Name *</label><br>";
echo "<input type='text' name='firstname' value='Test' required style='width: 100%; padding: 8px;'>";
echo "</div>";

echo "<div>";
echo "<label>Last Name *</label><br>";
echo "<input type='text' name='lastname' value='Teacher' required style='width: 100%; padding: 8px;'>";
echo "</div>";

echo "<div>";
echo "<label>Email Address *</label><br>";
echo "<input type='email' name='email' value='test_teacher_" . time() . "@example.com' required style='width: 100%; padding: 8px;'>";
echo "</div>";

echo "<div>";
echo "<label>Phone Number</label><br>";
echo "<input type='text' name='phone' value='+1234567890' style='width: 100%; padding: 8px;'>";
echo "</div>";

echo "<div>";
echo "<label>City</label><br>";
echo "<input type='text' name='city' value='Test City' style='width: 100%; padding: 8px;'>";
echo "</div>";

echo "<div>";
echo "<label>Country</label><br>";
echo "<select name='country' style='width: 100%; padding: 8px;'>";
echo "<option value='US'>United States</option>";
echo "<option value='CA'>Canada</option>";
echo "<option value='GB'>United Kingdom</option>";
echo "</select>";
echo "</div>";
echo "</div>";

echo "<div style='margin-bottom: 20px;'>";
echo "<label>Additional Notes</label><br>";
echo "<textarea name='notes' rows='3' style='width: 100%; padding: 8px;'>This is a test teacher created to verify the fixed add teacher functionality.</textarea>";
echo "</div>";

echo "<div style='text-align: right;'>";
echo "<button type='button' onclick='window.location.href=\"teacher_management.php\"' style='padding: 10px 20px; margin-right: 10px; background: #6c757d; color: white; border: none; border-radius: 4px;'>Cancel</button>";
echo "<button type='submit' style='padding: 10px 20px; background: #28a745; color: white; border: none; border-radius: 4px;'>Add Test Teacher</button>";
echo "</div>";

echo "</form>";

echo "<h2>Instructions</h2>";
echo "<ol>";
echo "<li>Check the database insert test results above</li>";
echo "<li>If tests pass, use the form to add a test teacher</li>";
echo "<li>Check if the teacher appears in Teacher Management page</li>";
echo "<li>Verify the teacher has 'editingteacher' role assigned</li>";
echo "<li>Confirm the teacher is associated with your school</li>";
echo "</ol>";

echo "<p><a href='teacher_management.php'>← Back to Teacher Management</a></p>";
echo "<p><a href='add_teacher.php'>📝 Go to Add Teacher Page</a></p>";
?>





