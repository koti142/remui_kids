<?php
/**
 * Comprehensive debug script to understand student counting issues
 */

require_once('../../config.php');
require_login();

// Only allow school managers to access this debug script
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

if (!$is_company_manager) {
    die('Access denied. This script is only for school managers.');
}

echo "<h2>Comprehensive Student Count Debug</h2>";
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
    
    // Show ALL users in the company first
    echo "<h3>All Users in Company</h3>";
    $all_company_users = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, u.email, cu.educator, cu.managertype, u.deleted, u.suspended
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         WHERE cu.companyid = ?
         ORDER BY u.lastname, u.firstname",
        [$company_id]
    );
    
    if ($all_company_users) {
        echo "<table border='1' cellpadding='5' cellspacing='0'>";
        echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Educator</th><th>Manager Type</th><th>Deleted</th><th>Suspended</th><th>Type</th></tr>";
        foreach ($all_company_users as $user) {
            $user_type = 'Unknown';
            if ($user->managertype == 1) {
                $user_type = 'Manager';
            } elseif ($user->educator == 1) {
                $user_type = 'Teacher';
            } elseif ($user->educator == 0 || $user->educator === null) {
                $user_type = 'Student';
            }
            
            echo "<tr>";
            echo "<td>{$user->id}</td>";
            echo "<td>{$user->username}</td>";
            echo "<td>{$user->firstname} {$user->lastname}</td>";
            echo "<td>{$user->email}</td>";
            echo "<td>" . ($user->educator ? 'Yes' : 'No') . "</td>";
            echo "<td>{$user->managertype}</td>";
            echo "<td>" . ($user->deleted ? 'Yes' : 'No') . "</td>";
            echo "<td>" . ($user->suspended ? 'Yes' : 'No') . "</td>";
            echo "<td>{$user_type}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p><em>No users found in this company.</em></p>";
    }
    
    // Test different student counting approaches
    echo "<h3>Student Count Tests</h3>";
    
    // Approach 1: IOMAD approach - users who are not educators
    $students_approach1 = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         WHERE cu.companyid = ? AND (cu.educator = 0 OR cu.educator IS NULL) AND u.deleted = 0 AND u.suspended = 0",
        [$company_id]
    );
    echo "<p><strong>Approach 1 (IOMAD - Non-Educators):</strong> {$students_approach1}</p>";
    
    // Approach 2: Users with student role
    $students_approach2 = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         JOIN {role_assignments} ra ON u.id = ra.userid 
         JOIN {role} r ON ra.roleid = r.id 
         WHERE cu.companyid = ? AND r.shortname = 'student' AND u.deleted = 0 AND u.suspended = 0",
        [$company_id]
    );
    echo "<p><strong>Approach 2 (Student Role):</strong> {$students_approach2}</p>";
    
    // Approach 3: All non-manager users
    $students_approach3 = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         WHERE cu.companyid = ? AND (cu.managertype = 0 OR cu.managertype IS NULL) AND u.deleted = 0 AND u.suspended = 0",
        [$company_id]
    );
    echo "<p><strong>Approach 3 (Non-Managers):</strong> {$students_approach3}</p>";
    
    // Approach 4: All users except current user
    $students_approach4 = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         WHERE cu.companyid = ? AND u.id != ? AND u.deleted = 0 AND u.suspended = 0",
        [$company_id, $USER->id]
    );
    echo "<p><strong>Approach 4 (All except current user):</strong> {$students_approach4}</p>";
    
    // Show detailed breakdown
    echo "<h3>Detailed Breakdown</h3>";
    
    // Count by educator status
    $educator_counts = $DB->get_records_sql(
        "SELECT cu.educator, COUNT(*) as count
         FROM {company_users} cu 
         JOIN {user} u ON cu.userid = u.id
         WHERE cu.companyid = ? AND u.deleted = 0 AND u.suspended = 0
         GROUP BY cu.educator",
        [$company_id]
    );
    
    echo "<h4>By Educator Status:</h4>";
    foreach ($educator_counts as $count) {
        $status = $count->educator === null ? 'NULL' : ($count->educator ? 'Yes' : 'No');
        echo "<p>Educator = {$status}: {$count->count} users</p>";
    }
    
    // Count by manager type
    $manager_counts = $DB->get_records_sql(
        "SELECT cu.managertype, COUNT(*) as count
         FROM {company_users} cu 
         JOIN {user} u ON cu.userid = u.id
         WHERE cu.companyid = ? AND u.deleted = 0 AND u.suspended = 0
         GROUP BY cu.managertype",
        [$company_id]
    );
    
    echo "<h4>By Manager Type:</h4>";
    foreach ($manager_counts as $count) {
        $status = $count->managertype === null ? 'NULL' : $count->managertype;
        echo "<p>Manager Type = {$status}: {$count->count} users</p>";
    }
    
    // Show roles for users in company
    echo "<h4>Roles in Company:</h4>";
    $role_counts = $DB->get_records_sql(
        "SELECT r.shortname, COUNT(DISTINCT u.id) as count
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         JOIN {role_assignments} ra ON u.id = ra.userid 
         JOIN {role} r ON ra.roleid = r.id 
         WHERE cu.companyid = ? AND u.deleted = 0 AND u.suspended = 0
         GROUP BY r.shortname
         ORDER BY count DESC",
        [$company_id]
    );
    
    if ($role_counts) {
        echo "<table border='1' cellpadding='5' cellspacing='0'>";
        echo "<tr><th>Role</th><th>Count</th></tr>";
        foreach ($role_counts as $role) {
            echo "<tr><td>{$role->shortname}</td><td>{$role->count}</td></tr>";
        }
        echo "</table>";
    }
    
} else {
    echo "<h3>Error</h3>";
    echo "<p>No company found for this user.</p>";
}

echo "<hr>";
echo "<p><a href='{$CFG->wwwroot}/my/'>← Back to Dashboard</a></p>";
?>






