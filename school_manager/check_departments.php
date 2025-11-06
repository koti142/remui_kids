<?php
/**
 * Check Departments - Check if company has departments and create default if needed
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

echo "<h1>Department Check for " . htmlspecialchars($company_info->name) . "</h1>";

// Check if department table exists
if (!$DB->get_manager()->table_exists('department')) {
    echo "<p>❌ Department table does not exist</p>";
    die();
}

echo "<p>✅ Department table exists</p>";

// Get existing departments for this company
$departments = $DB->get_records('department', ['company' => $company_info->id]);

echo "<h2>Existing Departments</h2>";
echo "<p>Found " . count($departments) . " departments for your company:</p>";

if (!empty($departments)) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Name</th><th>Short Name</th><th>Parent</th></tr>";
    
    foreach ($departments as $dept) {
        echo "<tr>";
        echo "<td>" . $dept->id . "</td>";
        echo "<td>" . htmlspecialchars($dept->name) . "</td>";
        echo "<td>" . htmlspecialchars($dept->shortname) . "</td>";
        echo "<td>" . ($dept->parent ? $dept->parent : 'None') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No departments found. Creating default department...</p>";
    
    // Create default department
    $default_department = new stdClass();
    $default_department->name = 'General Department';
    $default_department->shortname = 'general';
    $default_department->company = $company_info->id;
    $default_department->parent = 0;
    
    try {
        $department_id = $DB->insert_record('department', $default_department);
        echo "<p>✅ Created default department with ID: " . $department_id . "</p>";
        
        // Store the department ID for use in teacher creation
        $default_department->id = $department_id;
        $departments = [$default_department];
        
    } catch (Exception $e) {
        echo "<p>❌ Failed to create default department: " . $e->getMessage() . "</p>";
    }
}

// Show the department that will be used for teacher creation
if (!empty($departments)) {
    $default_dept = reset($departments); // Get first department
    echo "<h2>Department for Teacher Creation</h2>";
    echo "<p><strong>Using Department:</strong> " . htmlspecialchars($default_dept->name) . " (ID: " . $default_dept->id . ")</p>";
    
    // Test company_users table structure
    echo "<h2>Company Users Table Structure</h2>";
    if ($DB->get_manager()->table_exists('company_users')) {
        $table_info = $DB->get_records_sql("DESCRIBE {company_users}", []);
        
        if ($table_info) {
            echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
            echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
            
            foreach ($table_info as $field) {
                $highlight = ($field->Field === 'departmentid') ? ' style="background-color: yellow;"' : '';
                echo "<tr$highlight>";
                echo "<td>" . htmlspecialchars($field->Field) . "</td>";
                echo "<td>" . htmlspecialchars($field->Type) . "</td>";
                echo "<td>" . htmlspecialchars($field->Null) . "</td>";
                echo "<td>" . htmlspecialchars($field->Key) . "</td>";
                echo "<td>" . htmlspecialchars($field->Default) . "</td>";
                echo "<td>" . htmlspecialchars($field->Extra) . "</td>";
                echo "</tr>";
            }
            echo "</table>";
            
            // Check if departmentid field exists and is NOT NULL
            $departmentid_field = null;
            foreach ($table_info as $field) {
                if ($field->Field === 'departmentid') {
                    $departmentid_field = $field;
                    break;
                }
            }
            
            if ($departmentid_field) {
                if ($departmentid_field->Null === 'NO') {
                    echo "<p style='color: red;'><strong>ISSUE FOUND:</strong> departmentid field is NOT NULL but not being provided in teacher creation!</p>";
                    echo "<p>This is why teacher creation is failing. The add_teacher.php needs to be updated to include departmentid.</p>";
                } else {
                    echo "<p style='color: green;'>✅ departmentid field allows NULL values</p>";
                }
            } else {
                echo "<p style='color: red;'>❌ departmentid field not found in company_users table</p>";
            }
        }
    }
}

echo "<hr>";
echo "<p><a href='add_teacher.php'>← Back to Add Teacher</a></p>";
?>




