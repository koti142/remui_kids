<?php
/**
 * Debug Student Association - Check why students are not appearing in school manager dashboard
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

echo "<h1>Debug Student Association</h1>";
echo "<p><strong>Company:</strong> {$company_info->name} (ID: {$company_info->id})</p>";
echo "<p><strong>Current User:</strong> {$USER->firstname} {$USER->lastname} (ID: {$USER->id})</p>";

// Check recent students
echo "<h2>Recent Students in mdl_user table</h2>";
$recent_students = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, u.email, u.timecreated, u.confirmed, u.suspended, u.deleted
     FROM {user} u 
     WHERE u.timecreated > ? AND u.deleted = 0
     ORDER BY u.timecreated DESC 
     LIMIT 10",
    [time() - (7 * 24 * 60 * 60)] // Last 7 days
);

if ($recent_students) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Created</th><th>Confirmed</th><th>Suspended</th><th>Deleted</th></tr>";
    foreach ($recent_students as $student) {
        echo "<tr>";
        echo "<td>{$student->id}</td>";
        echo "<td>{$student->username}</td>";
        echo "<td>{$student->firstname} {$student->lastname}</td>";
        echo "<td>{$student->email}</td>";
        echo "<td>" . date('Y-m-d H:i:s', $student->timecreated) . "</td>";
        echo "<td>" . ($student->confirmed ? 'Yes' : 'No') . "</td>";
        echo "<td>" . ($student->suspended ? 'Yes' : 'No') . "</td>";
        echo "<td>" . ($student->deleted ? 'Yes' : 'No') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No recent students found.</p>";
}

// Check company_users table
echo "<h2>Students in company_users table for this company</h2>";
$company_students = $DB->get_records_sql(
    "SELECT cu.*, u.username, u.firstname, u.lastname, u.email
     FROM {company_users} cu
     JOIN {user} u ON cu.userid = u.id
     WHERE cu.companyid = ?
     ORDER BY cu.timecreated DESC",
    [$company_info->id]
);

if ($company_students) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>User ID</th><th>Username</th><th>Name</th><th>Email</th><th>Manager Type</th><th>Educator</th><th>Created</th></tr>";
    foreach ($company_students as $student) {
        echo "<tr>";
        echo "<td>{$student->userid}</td>";
        echo "<td>{$student->username}</td>";
        echo "<td>{$student->firstname} {$student->lastname}</td>";
        echo "<td>{$student->email}</td>";
        echo "<td>{$student->managertype}</td>";
        echo "<td>{$student->educator}</td>";
        echo "<td>" . date('Y-m-d H:i:s', $student->timecreated) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No students found in company_users table for this company.</p>";
}

// Check role assignments for recent students
echo "<h2>Role Assignments for Recent Students</h2>";
if ($recent_students) {
    foreach ($recent_students as $student) {
        $roles = $DB->get_records_sql(
            "SELECT r.shortname, r.name, ra.contextid
             FROM {role_assignments} ra
             JOIN {role} r ON ra.roleid = r.id
             WHERE ra.userid = ?",
            [$student->id]
        );
        
        echo "<h3>Student: {$student->username} (ID: {$student->id})</h3>";
        if ($roles) {
            echo "<ul>";
            foreach ($roles as $role) {
                echo "<li>{$role->shortname} - {$role->name} (Context: {$role->contextid})</li>";
            }
            echo "</ul>";
        } else {
            echo "<p>No roles assigned.</p>";
        }
    }
}

// Check what student_management.php would find
echo "<h2>What student_management.php would find</h2>";
try {
    $students = $DB->get_records_sql(
        "SELECT u.id,
                u.firstname,
                u.lastname,
                u.email,
                u.phone1,
                u.username,
                u.suspended,
                u.lastaccess,
                cu.educator,
                GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles,
                uifd.data AS grade_level
           FROM {user} u
           INNER JOIN {company_users} cu ON cu.userid = u.id AND cu.companyid = ?
           INNER JOIN {role_assignments} ra ON ra.userid = u.id
           INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'student'
           LEFT JOIN {user_info_data} uifd ON uifd.userid = u.id
           LEFT JOIN {user_info_field} uiff ON uiff.id = uifd.fieldid AND uiff.shortname = 'gradelevel'
          WHERE u.deleted = 0
        GROUP BY u.id, u.firstname, u.lastname, u.email, u.phone1, u.username, u.suspended, u.lastaccess, cu.educator, uifd.data",
        [$company_info->id]
    );
    
    echo "<p><strong>Students found by student_management.php:</strong> " . count($students) . "</p>";
    
    if ($students) {
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th><th>Educator</th></tr>";
        foreach ($students as $student) {
            echo "<tr>";
            echo "<td>{$student->id}</td>";
            echo "<td>{$student->username}</td>";
            echo "<td>{$student->firstname} {$student->lastname}</td>";
            echo "<td>{$student->email}</td>";
            echo "<td>{$student->roles}</td>";
            echo "<td>{$student->educator}</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}

// Check company_users table structure
echo "<h2>company_users table structure</h2>";
$columns = $DB->get_manager()->get_columns('company_users');
echo "<table border='1' style='border-collapse: collapse;'>";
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

echo "<p><a href='add_student.php'>Back to Add Student</a></p>";
echo "<p><a href='../student_management.php'>Back to Student Management</a></p>";
?>


