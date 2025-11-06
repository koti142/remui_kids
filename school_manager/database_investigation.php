<?php
/**
 * Database Investigation - Deep dive into the teacher data issue
 */

require_once('../../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT;

echo "<h1>Database Investigation - Teacher Issue</h1>";

// Get current user info
echo "<p><strong>Current User:</strong> " . htmlspecialchars(fullname($USER)) . " (ID: " . $USER->id . ")</p>";

// Check if user has company manager role
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
    echo "<p><strong>Company Manager Role:</strong> " . ($is_company_manager ? 'YES' : 'NO') . "</p>";
} else {
    echo "<p><strong>Company Manager Role:</strong> NOT FOUND</p>";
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

if ($company_info) {
    echo "<p><strong>Company:</strong> " . htmlspecialchars($company_info->name) . " (ID: " . $company_info->id . ")</p>";
} else {
    echo "<p><strong>Company:</strong> NOT FOUND</p>";
    die('No company found for the current school manager.');
}

echo "<hr>";

// 1. Check if target teachers exist in database at all
echo "<h2>1. Check if Target Teachers Exist in Database</h2>";

$target_searches = [
    'david' => "SELECT u.id, u.username, u.firstname, u.lastname, u.email, u.deleted, u.suspended, u.timecreated FROM {user} u WHERE (u.username LIKE '%david%' OR u.firstname LIKE '%david%' OR u.lastname LIKE '%david%') AND u.deleted = 0",
    'tim' => "SELECT u.id, u.username, u.firstname, u.lastname, u.email, u.deleted, u.suspended, u.timecreated FROM {user} u WHERE (u.username LIKE '%tim%' OR u.firstname LIKE '%tim%' OR u.lastname LIKE '%tim%') AND u.deleted = 0"
];

foreach ($target_searches as $search_term => $query) {
    $users = $DB->get_records_sql($query, []);
    echo "<h3>Search for '$search_term':</h3>";
    
    if ($users) {
        echo "<p>Found " . count($users) . " users:</p>";
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Created</th><th>Deleted</th><th>Suspended</th></tr>";
        
        foreach ($users as $user) {
            echo "<tr>";
            echo "<td>" . $user->id . "</td>";
            echo "<td>" . htmlspecialchars($user->username) . "</td>";
            echo "<td>" . htmlspecialchars($user->firstname . ' ' . $user->lastname) . "</td>";
            echo "<td>" . htmlspecialchars($user->email) . "</td>";
            echo "<td>" . date('Y-m-d H:i:s', $user->timecreated) . "</td>";
            echo "<td>" . ($user->deleted ? 'Yes' : 'No') . "</td>";
            echo "<td>" . ($user->suspended ? 'Yes' : 'No') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>❌ No users found with '$search_term'</p>";
    }
}

echo "<hr>";

// 2. Check all recent users (last 7 days)
echo "<h2>2. Recent Users (Last 7 Days)</h2>";

$recent_users = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, u.email, u.timecreated, u.deleted, u.suspended
     FROM {user} u
     WHERE u.timecreated > ? AND u.deleted = 0
     ORDER BY u.timecreated DESC",
    [time() - (7 * 24 * 60 * 60)]
);

if ($recent_users) {
    echo "<p>Found " . count($recent_users) . " users created in the last 7 days:</p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Created</th><th>Suspended</th></tr>";
    
    foreach ($recent_users as $user) {
        echo "<tr>";
        echo "<td>" . $user->id . "</td>";
        echo "<td>" . htmlspecialchars($user->username) . "</td>";
        echo "<td>" . htmlspecialchars($user->firstname . ' ' . $user->lastname) . "</td>";
        echo "<td>" . htmlspecialchars($user->email) . "</td>";
        echo "<td>" . date('Y-m-d H:i:s', $user->timecreated) . "</td>";
        echo "<td>" . ($user->suspended ? 'Yes' : 'No') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>❌ No users created in the last 7 days</p>";
}

echo "<hr>";

// 3. Check company_users table structure and data
echo "<h2>3. Company Users Table Analysis</h2>";

if ($DB->get_manager()->table_exists('company_users')) {
    echo "<p>✅ company_users table exists</p>";
    
    // Get all users in company_users for this company
    $company_users = $DB->get_records_sql(
        "SELECT cu.*, u.username, u.firstname, u.lastname, u.email
         FROM {company_users} cu
         JOIN {user} u ON cu.userid = u.id
         WHERE cu.companyid = ? AND u.deleted = 0",
        [$company_info->id]
    );
    
    echo "<p>Found " . count($company_users) . " users in company_users for your company:</p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>User ID</th><th>Username</th><th>Name</th><th>Email</th><th>Manager Type</th><th>Educator</th><th>Created</th></tr>";
    
    foreach ($company_users as $cu) {
        echo "<tr>";
        echo "<td>" . $cu->userid . "</td>";
        echo "<td>" . htmlspecialchars($cu->username) . "</td>";
        echo "<td>" . htmlspecialchars($cu->firstname . ' ' . $cu->lastname) . "</td>";
        echo "<td>" . htmlspecialchars($cu->email) . "</td>";
        echo "<td>" . $cu->managertype . "</td>";
        echo "<td>" . $cu->educator . "</td>";
        echo "<td>" . date('Y-m-d H:i:s', $cu->timecreated) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>❌ company_users table does not exist</p>";
}

echo "<hr>";

// 4. Check role assignments
echo "<h2>4. Role Assignments Analysis</h2>";

$teacher_roles = ['teacher', 'editingteacher', 'coursecreator'];
$role_ids = [];
foreach ($teacher_roles as $role_shortname) {
    $role = $DB->get_record('role', ['shortname' => $role_shortname]);
    if ($role) {
        $role_ids[] = $role->id;
        echo "<p><strong>$role_shortname:</strong> ID " . $role->id . "</p>";
    } else {
        echo "<p><strong>$role_shortname:</strong> NOT FOUND</p>";
    }
}

if (!empty($role_ids)) {
    $role_ids_str = implode(',', $role_ids);
    
    // Get all users with teacher roles
    $users_with_teacher_roles = $DB->get_records_sql(
        "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
                GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles
         FROM {user} u
         JOIN {role_assignments} ra ON u.id = ra.userid
         JOIN {role} r ON r.id = ra.roleid
         WHERE ra.roleid IN ($role_ids_str) AND u.deleted = 0
         GROUP BY u.id, u.username, u.firstname, u.lastname, u.email
         ORDER BY u.firstname, u.lastname",
        []
    );
    
    echo "<p>Found " . count($users_with_teacher_roles) . " users with teacher roles:</p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th></tr>";
    
    foreach ($users_with_teacher_roles as $user) {
        echo "<tr>";
        echo "<td>" . $user->id . "</td>";
        echo "<td>" . htmlspecialchars($user->username) . "</td>";
        echo "<td>" . htmlspecialchars($user->firstname . ' ' . $user->lastname) . "</td>";
        echo "<td>" . htmlspecialchars($user->email) . "</td>";
        echo "<td>" . htmlspecialchars($user->roles) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

echo "<hr>";

// 5. Test the exact teacher management query
echo "<h2>5. Test Teacher Management Query</h2>";

if (!empty($role_ids)) {
    $role_ids_str = implode(',', $role_ids);
    
    $teachers_from_query = $DB->get_records_sql(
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
    
    echo "<p>Teacher Management Query Results: " . count($teachers_from_query) . " teachers</p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th><th>Suspended</th></tr>";
    
    foreach ($teachers_from_query as $teacher) {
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
}

echo "<hr>";

// 6. Summary and recommendations
echo "<h2>6. Summary and Recommendations</h2>";

echo "<h3>Possible Issues:</h3>";
echo "<ul>";
echo "<li><strong>Teachers don't exist:</strong> The target teachers might not have been created in the database</li>";
echo "<li><strong>Wrong company:</strong> Teachers might be associated with a different company</li>";
echo "<li><strong>Missing roles:</strong> Teachers might not have teacher role assignments</li>";
echo "<li><strong>Manager flag:</strong> Teachers might be marked as managers (managertype = 1)</li>";
echo "<li><strong>Deleted users:</strong> Teachers might be marked as deleted</li>";
echo "</ul>";

echo "<h3>Next Steps:</h3>";
echo "<ol>";
echo "<li>Check if the target teachers exist in the database (section 1)</li>";
echo "<li>If they exist, check their company association (section 3)</li>";
echo "<li>If they have wrong company, use the fix tools</li>";
echo "<li>If they don't exist, they need to be created properly</li>";
echo "</ol>";

echo "<p><a href='teacher_management.php'>← Back to Teacher Management</a></p>";
echo "<p><a href='quick_fix_teachers.php'>🔧 Quick Fix Teachers</a></p>";
?>





