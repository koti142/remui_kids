<?php
/**
 * Debug Students - Check if students are being created and found properly
 */

require_once(__DIR__ . '/../../../config.php');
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

// Get company information
$company_info = $DB->get_record_sql(
    "SELECT c.* 
     FROM {company} c 
     JOIN {company_users} cu ON c.id = cu.companyid 
     WHERE cu.userid = ? AND cu.managertype = 1",
    [$USER->id]
);

echo "<h1>Student Debug Information</h1>";
echo "<p><strong>Company ID:</strong> " . ($company_info ? $company_info->id : 'Not found') . "</p>";
echo "<p><strong>Company Name:</strong> " . ($company_info ? $company_info->name : 'Not found') . "</p>";

// Check if company_users table exists
$table_exists = $DB->get_manager()->table_exists('company_users');
echo "<p><strong>company_users table exists:</strong> " . ($table_exists ? 'Yes' : 'No') . "</p>";

if ($table_exists) {
    // Get all users in company_users table
    $company_users = $DB->get_records_sql(
        "SELECT cu.*, u.username, u.firstname, u.lastname, u.email
         FROM {company_users} cu
         JOIN {user} u ON cu.userid = u.id
         WHERE cu.companyid = ?",
        [$company_info->id]
    );
    
    echo "<h2>All Users in Company</h2>";
    echo "<p>Found " . count($company_users) . " users in company</p>";
    
    if (!empty($company_users)) {
        echo "<table border='1' style='border-collapse: collapse;'>";
        echo "<tr><th>User ID</th><th>Username</th><th>Name</th><th>Email</th><th>Manager Type</th><th>Educator</th></tr>";
        foreach ($company_users as $cu) {
            echo "<tr>";
            echo "<td>" . $cu->userid . "</td>";
            echo "<td>" . $cu->username . "</td>";
            echo "<td>" . $cu->firstname . " " . $cu->lastname . "</td>";
            echo "<td>" . $cu->email . "</td>";
            echo "<td>" . $cu->managertype . "</td>";
            echo "<td>" . $cu->educator . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
    // Get users with student role
    $students_in_company = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, u.email, cu.educator, cu.managertype
         FROM {user} u
         JOIN {company_users} cu ON cu.userid = u.id AND cu.companyid = ?
         JOIN {role_assignments} ra ON ra.userid = u.id
         JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'student'
         WHERE u.deleted = 0",
        [$company_info->id]
    );
    
    echo "<h2>Students in Company (with student role)</h2>";
    echo "<p>Found " . count($students_in_company) . " students with student role in company</p>";
    
    if (!empty($students_in_company)) {
        echo "<table border='1' style='border-collapse: collapse;'>";
        echo "<tr><th>User ID</th><th>Username</th><th>Name</th><th>Email</th><th>Educator</th></tr>";
        foreach ($students_in_company as $student) {
            echo "<tr>";
            echo "<td>" . $student->id . "</td>";
            echo "<td>" . $student->username . "</td>";
            echo "<td>" . $student->firstname . " " . $student->lastname . "</td>";
            echo "<td>" . $student->email . "</td>";
            echo "<td>" . $student->educator . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
} else {
    echo "<p><strong>Note:</strong> company_users table does not exist. This suggests IOMAD is not properly installed.</p>";
    
    // Show all users with student role
    $all_students = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, u.email
         FROM {user} u
         JOIN {role_assignments} ra ON ra.userid = u.id
         JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'student'
         WHERE u.deleted = 0
         ORDER BY u.timecreated DESC
         LIMIT 10",
        []
    );
    
    echo "<h2>Recent Students (Last 10)</h2>";
    echo "<p>Found " . count($all_students) . " students total</p>";
    
    if (!empty($all_students)) {
        echo "<table border='1' style='border-collapse: collapse;'>";
        echo "<tr><th>User ID</th><th>Username</th><th>Name</th><th>Email</th><th>Created</th></tr>";
        foreach ($all_students as $student) {
            echo "<tr>";
            echo "<td>" . $student->id . "</td>";
            echo "<td>" . $student->username . "</td>";
            echo "<td>" . $student->firstname . " " . $student->lastname . "</td>";
            echo "<td>" . $student->email . "</td>";
            echo "<td>" . date('Y-m-d H:i:s', $student->timecreated ?? 0) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
}

echo "<hr>";
echo "<p><a href='add_student.php'>Add New Student</a> | <a href='../student_management.php'>Back to Student Management</a></p>";
?>





