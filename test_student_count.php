<?php
/**
 * Test script to verify student count logic
 * This script helps verify that the student count logic is working correctly
 */

require_once('../../config.php');
require_login();

// Only allow school managers to access this test script
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

if (!$is_company_manager) {
    die('Access denied. This script is only for school managers.');
}

echo "<h2>Student Count Test</h2>";
echo "<p><strong>Current User:</strong> " . fullname($USER) . " (ID: {$USER->id})</p>";

// Get company information for the current user
$company_info = $DB->get_record_sql(
    "SELECT c.* 
     FROM {company} c 
     JOIN {company_users} cu ON c.id = cu.companyid 
     WHERE cu.userid = ? AND cu.managertype = 1",
    [$USER->id]
);

if ($company_info) {
    echo "<h3>Company Information</h3>";
    echo "<p><strong>Company Name:</strong> {$company_info->name}</p>";
    echo "<p><strong>Company ID:</strong> {$company_info->id}</p>";
    
    $company_id = $company_info->id;
    
    // Test student count using the same logic as dashboard
    $total_students = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         WHERE cu.companyid = ? AND (cu.educator = 0 OR cu.educator IS NULL) AND u.deleted = 0 AND u.suspended = 0",
        [$company_id]
    );
    
    echo "<h3>Student Count Results</h3>";
    echo "<p><strong>Total Students in Company:</strong> {$total_students}</p>";
    
    // Show detailed list of students
    $students = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, u.email, cu.educator, cu.managertype
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         WHERE cu.companyid = ? AND (cu.educator = 0 OR cu.educator IS NULL) AND u.deleted = 0 AND u.suspended = 0
         ORDER BY u.lastname, u.firstname",
        [$company_id]
    );
    
    if ($students) {
        echo "<h4>List of Students in Company:</h4>";
        echo "<table border='1' cellpadding='5' cellspacing='0'>";
        echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Educator</th><th>Manager Type</th></tr>";
        foreach ($students as $student) {
            echo "<tr>";
            echo "<td>{$student->id}</td>";
            echo "<td>{$student->username}</td>";
            echo "<td>{$student->firstname} {$student->lastname}</td>";
            echo "<td>{$student->email}</td>";
            echo "<td>" . ($student->educator ? 'Yes' : 'No') . "</td>";
            echo "<td>{$student->managertype}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p><em>No students found in this company.</em></p>";
    }
    
    // Also show all users in company for comparison
    echo "<h4>All Users in Company (for comparison):</h4>";
    $all_users = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, u.email, cu.educator, cu.managertype
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         WHERE cu.companyid = ? AND u.deleted = 0 AND u.suspended = 0
         ORDER BY u.lastname, u.firstname",
        [$company_id]
    );
    
    if ($all_users) {
        echo "<table border='1' cellpadding='5' cellspacing='0'>";
        echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Educator</th><th>Manager Type</th><th>Type</th></tr>";
        foreach ($all_users as $user) {
            $user_type = 'Unknown';
            if ($user->educator == 1) {
                $user_type = 'Teacher';
            } elseif ($user->educator == 0 || $user->educator === null) {
                $user_type = 'Student';
            }
            if ($user->managertype == 1) {
                $user_type = 'Manager';
            }
            
            echo "<tr>";
            echo "<td>{$user->id}</td>";
            echo "<td>{$user->username}</td>";
            echo "<td>{$user->firstname} {$user->lastname}</td>";
            echo "<td>{$user->email}</td>";
            echo "<td>" . ($user->educator ? 'Yes' : 'No') . "</td>";
            echo "<td>{$user->managertype}</td>";
            echo "<td>{$user_type}</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
} else {
    echo "<h3>Error</h3>";
    echo "<p>No company found for this user. User may not be a company manager.</p>";
}

echo "<hr>";
echo "<p><a href='{$CFG->wwwroot}/my/'>← Back to Dashboard</a></p>";
?>

