<?php
/**
 * Diagnose Teacher Issue - Comprehensive analysis of teacher data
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

echo "<h1>Diagnose Teacher Issue</h1>";
echo "<p><strong>Company:</strong> " . htmlspecialchars($company_info->name) . " (ID: " . $company_info->id . ")</p>";
echo "<p><strong>Current User:</strong> " . fullname($USER) . " (ID: " . $USER->id . ")</p>";

// STEP 1: Check ALL users in your company
echo "<h2>Step 1: All Users in Your Company</h2>";

$all_company_users = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, u.email, u.suspended, u.deleted,
            cu.managertype, cu.educator, cu.timecreated as company_joined
     FROM {user} u
     INNER JOIN {company_users} cu ON u.id = cu.userid
     WHERE cu.companyid = ? 
     AND u.deleted = 0
     ORDER BY cu.managertype DESC, u.firstname, u.lastname",
    [$company_info->id]
);

echo "<p><strong>Total users in your company:</strong> " . count($all_company_users) . "</p>";

echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Manager</th><th>Educator</th><th>Joined</th><th>Status</th></tr>";

foreach ($all_company_users as $user) {
    $status = $user->suspended ? 'Suspended' : 'Active';
    $manager = $user->managertype ? 'Yes' : 'No';
    $educator = $user->educator ? 'Yes' : 'No';
    $joined = date('Y-m-d H:i:s', $user->company_joined);
    
    $row_color = $user->managertype ? 'background-color: #ffe6e6;' : 'background-color: #e6ffe6;';
    
    echo "<tr style='$row_color'>";
    echo "<td>" . $user->id . "</td>";
    echo "<td>" . htmlspecialchars($user->username) . "</td>";
    echo "<td>" . htmlspecialchars($user->firstname . ' ' . $user->lastname) . "</td>";
    echo "<td>" . htmlspecialchars($user->email) . "</td>";
    echo "<td>" . $manager . "</td>";
    echo "<td>" . $educator . "</td>";
    echo "<td>" . $joined . "</td>";
    echo "<td>" . $status . "</td>";
    echo "</tr>";
}
echo "</table>";

// STEP 2: Check role assignments for company users
echo "<h2>Step 2: Role Assignments for Company Users</h2>";

$role_assignments = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, cu.managertype, cu.educator,
            GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ', ') AS roles
     FROM {user} u
     INNER JOIN {company_users} cu ON u.id = cu.userid
     LEFT JOIN {role_assignments} ra ON u.id = ra.userid
     LEFT JOIN {role} r ON r.id = ra.roleid
     WHERE cu.companyid = ? 
     AND u.deleted = 0
     GROUP BY u.id, u.username, u.firstname, u.lastname, cu.managertype, cu.educator
     ORDER BY cu.managertype DESC, u.firstname, u.lastname",
    [$company_info->id]
);

echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Manager</th><th>Educator</th><th>Roles</th></tr>";

foreach ($role_assignments as $user) {
    $manager = $user->managertype ? 'Yes' : 'No';
    $educator = $user->educator ? 'Yes' : 'No';
    $roles = $user->roles ?: 'No roles';
    
    $row_color = $user->managertype ? 'background-color: #ffe6e6;' : 'background-color: #e6ffe6;';
    
    echo "<tr style='$row_color'>";
    echo "<td>" . $user->id . "</td>";
    echo "<td>" . htmlspecialchars($user->username) . "</td>";
    echo "<td>" . htmlspecialchars($user->firstname . ' ' . $user->lastname) . "</td>";
    echo "<td>" . $manager . "</td>";
    echo "<td>" . $educator . "</td>";
    echo "<td>" . htmlspecialchars($roles) . "</td>";
    echo "</tr>";
}
echo "</table>";

// STEP 3: Test the ULTRA-STRICT query
echo "<h2>Step 3: ULTRA-STRICT Teacher Query Results</h2>";

$ultra_strict_teachers = $DB->get_records_sql(
    "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
            u.phone1, u.city, u.country, u.suspended, u.lastaccess, u.timecreated,
            GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles,
            cu.managertype, cu.educator
     FROM {user} u
     INNER JOIN {company_users} cu ON u.id = cu.userid AND cu.companyid = ? AND cu.managertype = 0
     INNER JOIN {role_assignments} ra ON u.id = ra.userid
     INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname IN ('teacher', 'editingteacher', 'coursecreator')
     WHERE u.deleted = 0
     GROUP BY u.id, u.username, u.firstname, u.lastname, u.email, u.phone1, u.city, u.country, u.suspended, u.lastaccess, u.timecreated, cu.managertype, cu.educator
     ORDER BY u.firstname, u.lastname",
    [$company_info->id]
);

echo "<p><strong>ULTRA-STRICT query results:</strong> " . count($ultra_strict_teachers) . " teachers</p>";

if (!empty($ultra_strict_teachers)) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th><th>Manager</th><th>Educator</th><th>Status</th></tr>";
    
    foreach ($ultra_strict_teachers as $teacher) {
        $status = $teacher->suspended ? 'Suspended' : 'Active';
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
        echo "<td>" . $status . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'><strong>❌ NO TEACHERS FOUND with ULTRA-STRICT query!</strong></p>";
}

// STEP 4: Check for users with teacher roles but wrong company association
echo "<h2>Step 4: Users with Teacher Roles but Wrong Company Association</h2>";

$wrong_company_teachers = $DB->get_records_sql(
    "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
            GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles,
            cu.companyid, c.name as company_name
     FROM {user} u
     INNER JOIN {role_assignments} ra ON u.id = ra.userid
     INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname IN ('teacher', 'editingteacher', 'coursecreator')
     LEFT JOIN {company_users} cu ON u.id = cu.userid
     LEFT JOIN {company} c ON cu.companyid = c.id
     WHERE u.deleted = 0
     AND (cu.companyid IS NULL OR cu.companyid != ?)
     GROUP BY u.id, u.username, u.firstname, u.lastname, u.email, cu.companyid, c.name
     ORDER BY u.firstname, u.lastname
     LIMIT 20",
    [$company_info->id]
);

echo "<p><strong>Users with teacher roles but wrong/no company association:</strong> " . count($wrong_company_teachers) . "</p>";

if (!empty($wrong_company_teachers)) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th><th>Company</th></tr>";
    
    foreach ($wrong_company_teachers as $teacher) {
        $company_name = $teacher->company_name ?: 'No company';
        
        echo "<tr>";
        echo "<td>" . $teacher->id . "</td>";
        echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->roles) . "</td>";
        echo "<td>" . htmlspecialchars($company_name) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// STEP 5: Summary and recommendations
echo "<h2>Step 5: Summary and Recommendations</h2>";

$total_company_users = count($all_company_users);
$managers = count(array_filter($all_company_users, function($u) { return $u->managertype == 1; }));
$non_managers = $total_company_users - $managers;
$ultra_strict_count = count($ultra_strict_teachers);

echo "<div style='background: #f8f9fa; padding: 20px; border: 1px solid #dee2e6; border-radius: 5px;'>";
echo "<h3>Current Situation:</h3>";
echo "<ul>";
echo "<li><strong>Total users in your company:</strong> $total_company_users</li>";
echo "<li><strong>Managers in your company:</strong> $managers</li>";
echo "<li><strong>Non-managers in your company:</strong> $non_managers</li>";
echo "<li><strong>Teachers with proper roles in your company:</strong> $ultra_strict_count</li>";
echo "</ul>";

echo "<h3>Issues Found:</h3>";
if ($ultra_strict_count == 0) {
    echo "<p style='color: red;'><strong>❌ CRITICAL:</strong> No teachers found with proper roles in your company!</p>";
    echo "<p>This means either:</p>";
    echo "<ul>";
    echo "<li>No users in your company have teacher roles assigned</li>";
    echo "<li>Users have teacher roles but are not properly associated with your company</li>";
    echo "<li>Users are associated with your company but don't have teacher roles</li>";
    echo "</ul>";
} elseif ($ultra_strict_count < $non_managers) {
    echo "<p style='color: orange;'><strong>⚠️ WARNING:</strong> Some users in your company don't have teacher roles!</p>";
    echo "<p>You have $non_managers non-managers but only $ultra_strict_count with teacher roles.</p>";
} else {
    echo "<p style='color: green;'><strong>✅ GOOD:</strong> All non-managers in your company have teacher roles!</p>";
}

echo "<h3>Recommendations:</h3>";
echo "<ol>";
echo "<li>Check if users need teacher roles assigned</li>";
echo "<li>Verify company associations are correct</li>";
echo "<li>Use the targeted fix script to correct any issues</li>";
echo "</ol>";
echo "</div>";

echo "<h2>Quick Actions</h2>";
echo "<p><a href='targeted_fix.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px;'>🔧 Run Targeted Fix</a></p>";
echo "<p><a href='teacher_management.php' style='background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px;'>📋 View Teacher Management</a></p>";
echo "<p><a href='verify_teachers.php' style='background: #17a2b8; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px;'>🔍 Verify Teachers</a></p>";
?>





