<?php
/**
 * Test Add Teacher - Verify the add teacher functionality works correctly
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

echo "<h1>Test Add Teacher Functionality</h1>";
echo "<p><strong>Company:</strong> " . htmlspecialchars($company_info->name) . " (ID: " . $company_info->id . ")</p>";

// Check available roles
echo "<h2>Available Teacher Roles</h2>";

$editingteacher_role = $DB->get_record('role', ['shortname' => 'editingteacher']);
$teacher_role = $DB->get_record('role', ['shortname' => 'teacher']);

echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>Role</th><th>ID</th><th>Name</th><th>Shortname</th><th>Description</th></tr>";

if ($editingteacher_role) {
    echo "<tr>";
    echo "<td>✅ Available</td>";
    echo "<td>" . $editingteacher_role->id . "</td>";
    echo "<td>" . htmlspecialchars($editingteacher_role->name) . "</td>";
    echo "<td>" . htmlspecialchars($editingteacher_role->shortname) . "</td>";
    echo "<td>" . htmlspecialchars($editingteacher_role->description) . "</td>";
    echo "</tr>";
} else {
    echo "<tr><td colspan='5'>❌ editingteacher role not found</td></tr>";
}

if ($teacher_role) {
    echo "<tr>";
    echo "<td>✅ Available</td>";
    echo "<td>" . $teacher_role->id . "</td>";
    echo "<td>" . htmlspecialchars($teacher_role->name) . "</td>";
    echo "<td>" . htmlspecialchars($teacher_role->shortname) . "</td>";
    echo "<td>" . htmlspecialchars($teacher_role->description) . "</td>";
    echo "</tr>";
} else {
    echo "<tr><td colspan='5'>❌ teacher role not found</td></tr>";
}

echo "</table>";

// Check company_users table structure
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

// Test form simulation
echo "<h2>Add Teacher Form Test</h2>";

echo "<form method='POST' action='add_teacher.php' style='border: 1px solid #ccc; padding: 20px; margin: 20px 0;'>";
echo "<input type='hidden' name='sesskey' value='" . sesskey() . "'>";
echo "<h3>Test Teacher Information</h3>";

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
echo "<textarea name='notes' rows='3' style='width: 100%; padding: 8px;'>This is a test teacher created to verify the add teacher functionality.</textarea>";
echo "</div>";

echo "<div style='text-align: right;'>";
echo "<button type='button' onclick='window.location.href=\"teacher_management.php\"' style='padding: 10px 20px; margin-right: 10px; background: #6c757d; color: white; border: none; border-radius: 4px;'>Cancel</button>";
echo "<button type='submit' style='padding: 10px 20px; background: #28a745; color: white; border: none; border-radius: 4px;'>Add Test Teacher</button>";
echo "</div>";

echo "</form>";

// Show current teachers in company
echo "<h2>Current Teachers in Your Company</h2>";

$current_teachers = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, u.email, u.suspended,
            cu.managertype, cu.educator, cu.timecreated as company_joined
     FROM {user} u
     INNER JOIN {company_users} cu ON u.id = cu.userid
     WHERE cu.companyid = ? 
     AND u.deleted = 0
     AND cu.managertype = 0
     ORDER BY u.firstname, u.lastname",
    [$company_info->id]
);

echo "<p><strong>Current teacher count:</strong> " . count($current_teachers) . "</p>";

if (!empty($current_teachers)) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Educator</th><th>Joined</th><th>Status</th></tr>";
    
    foreach ($current_teachers as $teacher) {
        $status = $teacher->suspended ? 'Suspended' : 'Active';
        $educator = $teacher->educator ? 'Yes' : 'No';
        $joined = date('Y-m-d H:i:s', $teacher->company_joined);
        
        echo "<tr>";
        echo "<td>" . $teacher->id . "</td>";
        echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
        echo "<td>" . $educator . "</td>";
        echo "<td>" . $joined . "</td>";
        echo "<td>" . $status . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No teachers found in your company.</p>";
}

echo "<h2>Instructions</h2>";
echo "<ol>";
echo "<li>Fill out the test form above with the test data (or modify as needed)</li>";
echo "<li>Click 'Add Test Teacher' to create a new teacher</li>";
echo "<li>Check if the teacher appears in the Teacher Management page</li>";
echo "<li>Verify the teacher count increases by 1</li>";
echo "<li>Check that the teacher has 'editingteacher' role assigned</li>";
echo "</ol>";

echo "<p><a href='teacher_management.php'>← Back to Teacher Management</a></p>";
echo "<p><a href='add_teacher.php'>📝 Go to Add Teacher Page</a></p>";
?>





