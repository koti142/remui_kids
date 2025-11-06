<?php
/**
 * Test Teacher Query - Simple test to check teacher data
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

echo "<h1>Teacher Query Test</h1>";
echo "<p><strong>Company:</strong> " . htmlspecialchars($company_info->name) . " (ID: " . $company_info->id . ")</p>";

// Test 1: All users in company_users
echo "<h2>1. All Users in Company Users Table</h2>";
$all_company_users = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, u.email, cu.managertype, cu.educator, u.deleted, u.suspended
     FROM {user} u
     JOIN {company_users} cu ON u.id = cu.userid
     WHERE cu.companyid = ? AND u.deleted = 0",
    [$company_info->id]
);

echo "<p>Found " . count($all_company_users) . " users in company_users table:</p>";
echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Manager Type</th><th>Educator</th><th>Suspended</th></tr>";
foreach ($all_company_users as $user) {
    echo "<tr>";
    echo "<td>" . $user->id . "</td>";
    echo "<td>" . htmlspecialchars($user->username) . "</td>";
    echo "<td>" . htmlspecialchars($user->firstname . ' ' . $user->lastname) . "</td>";
    echo "<td>" . htmlspecialchars($user->email) . "</td>";
    echo "<td>" . $user->managertype . "</td>";
    echo "<td>" . $user->educator . "</td>";
    echo "<td>" . ($user->suspended ? 'Yes' : 'No') . "</td>";
    echo "</tr>";
}
echo "</table>";

// Test 2: All role assignments for company users
echo "<h2>2. Role Assignments for Company Users</h2>";
$role_assignments = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, r.shortname as role_shortname, ra.roleid, ra.contextid
     FROM {user} u
     JOIN {company_users} cu ON u.id = cu.userid
     JOIN {role_assignments} ra ON u.id = ra.userid
     JOIN {role} r ON r.id = ra.roleid
     WHERE cu.companyid = ? AND u.deleted = 0",
    [$company_info->id]
);

echo "<p>Found " . count($role_assignments) . " role assignments:</p>";
echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>User ID</th><th>Username</th><th>Name</th><th>Role</th><th>Role ID</th><th>Context ID</th></tr>";
foreach ($role_assignments as $assignment) {
    echo "<tr>";
    echo "<td>" . $assignment->id . "</td>";
    echo "<td>" . htmlspecialchars($assignment->username) . "</td>";
    echo "<td>" . htmlspecialchars($assignment->firstname . ' ' . $assignment->lastname) . "</td>";
    echo "<td>" . htmlspecialchars($assignment->role_shortname) . "</td>";
    echo "<td>" . $assignment->roleid . "</td>";
    echo "<td>" . $assignment->contextid . "</td>";
    echo "</tr>";
}
echo "</table>";

// Test 3: Teacher roles in system
echo "<h2>3. Available Teacher Roles</h2>";
$teacher_roles = ['teacher', 'editingteacher', 'coursecreator'];
$role_ids = [];

foreach ($teacher_roles as $role_shortname) {
    $role = $DB->get_record('role', ['shortname' => $role_shortname]);
    if ($role) {
        $role_ids[] = $role->id;
        echo "<p><strong>" . htmlspecialchars($role_shortname) . ":</strong> ID " . $role->id . "</p>";
    } else {
        echo "<p><strong>" . htmlspecialchars($role_shortname) . ":</strong> NOT FOUND</p>";
    }
}

// Test 4: Teacher management query
echo "<h2>4. Teacher Management Query Results</h2>";
if (!empty($role_ids)) {
    $role_ids_str = implode(',', $role_ids);
    
    $teachers = $DB->get_records_sql(
        "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
                u.phone1, u.city, u.country, u.suspended, u.lastaccess, u.timecreated,
                GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles
         FROM {user} u
         INNER JOIN {company_users} cu ON u.id = cu.userid
         INNER JOIN {role_assignments} ra ON u.id = ra.userid
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ? 
         AND ra.roleid IN ($role_ids_str) 
         AND u.deleted = 0
         AND cu.managertype = 0
         GROUP BY u.id, u.username, u.firstname, u.lastname, u.email, u.phone1, u.city, u.country, u.suspended, u.lastaccess, u.timecreated
         ORDER BY u.firstname, u.lastname",
        [$company_info->id]
    );
    
    echo "<p>Found " . count($teachers) . " teachers using the teacher management query:</p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th><th>Suspended</th></tr>";
    foreach ($teachers as $teacher) {
        echo "<tr>";
        echo "<td>" . $teacher->id . "</td>";
        echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->roles) . "</td>";
        echo "<td>" . ($teacher->suspended ? 'Yes' : 'No') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No teacher roles found in the system.</p>";
}

// Test 5: Check if there are users with educator=1 but no teacher roles
echo "<h2>5. Users with educator=1 but no teacher roles</h2>";
$educator_users = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, u.email, cu.educator
     FROM {user} u
     JOIN {company_users} cu ON u.id = cu.userid
     WHERE cu.companyid = ? AND cu.educator = 1 AND u.deleted = 0",
    [$company_info->id]
);

echo "<p>Found " . count($educator_users) . " users with educator=1:</p>";
echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Educator</th></tr>";
foreach ($educator_users as $user) {
    echo "<tr>";
    echo "<td>" . $user->id . "</td>";
    echo "<td>" . htmlspecialchars($user->username) . "</td>";
    echo "<td>" . htmlspecialchars($user->firstname . ' ' . $user->lastname) . "</td>";
    echo "<td>" . htmlspecialchars($user->email) . "</td>";
    echo "<td>" . $user->educator . "</td>";
    echo "</tr>";
}
echo "</table>";

echo "<h2>Summary</h2>";
echo "<p>This test shows the current state of teacher data. If you recently added a teacher but it's not showing up:</p>";
echo "<ul>";
echo "<li>Check if the user appears in section 1 (company_users table)</li>";
echo "<li>Check if the user has role assignments in section 2</li>";
echo "<li>Check if the user appears in section 4 (teacher management query)</li>";
echo "<li>If the user has educator=1 but no teacher roles, that's the problem</li>";
echo "</ul>";

echo "<p><a href='teacher_management.php'>← Back to Teacher Management</a></p>";
?>


