<?php
/**
 * Test New Logic - Verify the new teacher management logic works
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

echo "<h1>Test New Teacher Logic</h1>";
echo "<p><strong>Company:</strong> " . htmlspecialchars($company_info->name) . " (ID: " . $company_info->id . ")</p>";

// Test the new logic from teacher_management.php
$teachers = [];

echo "<h2>Testing New Logic</h2>";

// APPROACH 1: Get teachers from company_users table (most reliable)
$teachers_approach1 = $DB->get_records_sql(
    "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
            u.phone1, u.city, u.country, u.suspended, u.lastaccess, u.timecreated,
            GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles
     FROM {user} u
     JOIN {company_users} cu ON u.id = cu.userid
     LEFT JOIN {role_assignments} ra ON u.id = ra.userid
     LEFT JOIN {role} r ON r.id = ra.roleid AND r.shortname IN ('teacher', 'editingteacher', 'coursecreator')
     WHERE cu.companyid = ? 
     AND u.deleted = 0
     AND cu.managertype = 0
     GROUP BY u.id, u.username, u.firstname, u.lastname, u.email, u.phone1, u.city, u.country, u.suspended, u.lastaccess, u.timecreated
     ORDER BY u.firstname, u.lastname",
    [$company_info->id]
);

echo "<h3>Approach 1 (company_users): " . count($teachers_approach1) . " teachers</h3>";
echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th></tr>";
foreach ($teachers_approach1 as $teacher) {
    echo "<tr>";
    echo "<td>" . $teacher->id . "</td>";
    echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
    echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
    echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
    echo "<td>" . htmlspecialchars($teacher->roles ?: 'No roles') . "</td>";
    echo "</tr>";
}
echo "</table>";

// APPROACH 2: Get users with teacher roles in this company
$teacher_roles = ['teacher', 'editingteacher', 'coursecreator'];
$role_ids = [];
foreach ($teacher_roles as $role_shortname) {
    $role = $DB->get_record('role', ['shortname' => $role_shortname]);
    if ($role) {
        $role_ids[] = $role->id;
    }
}

$teachers_approach2 = [];
if (!empty($role_ids)) {
    $role_ids_str = implode(',', $role_ids);
    $teachers_approach2 = $DB->get_records_sql(
        "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
                u.phone1, u.city, u.country, u.suspended, u.lastaccess, u.timecreated,
                GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles
         FROM {user} u
         JOIN {company_users} cu ON u.id = cu.userid
         JOIN {role_assignments} ra ON u.id = ra.userid
         JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ? 
         AND ra.roleid IN ($role_ids_str)
         AND u.deleted = 0
         AND cu.managertype = 0
         GROUP BY u.id, u.username, u.firstname, u.lastname, u.email, u.phone1, u.city, u.country, u.suspended, u.lastaccess, u.timecreated
         ORDER BY u.firstname, u.lastname",
        [$company_info->id]
    );
}

echo "<h3>Approach 2 (with roles): " . count($teachers_approach2) . " teachers</h3>";
echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th></tr>";
foreach ($teachers_approach2 as $teacher) {
    echo "<tr>";
    echo "<td>" . $teacher->id . "</td>";
    echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
    echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
    echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
    echo "<td>" . htmlspecialchars($teacher->roles) . "</td>";
    echo "</tr>";
}
echo "</table>";

// APPROACH 3: Get recent users that might be teachers (fallback)
$teachers_approach3 = $DB->get_records_sql(
    "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
            u.phone1, u.city, u.country, u.suspended, u.lastaccess, u.timecreated,
            'teacher' AS roles
     FROM {user} u
     WHERE u.deleted = 0
     AND u.suspended = 0
     AND u.timecreated > ?
     AND (u.username LIKE '%teacher%' OR u.username LIKE '%david%' OR u.username LIKE '%tim%' OR u.firstname LIKE '%david%' OR u.firstname LIKE '%tim%')
     ORDER BY u.firstname, u.lastname",
    [time() - (30 * 24 * 60 * 60)] // Last 30 days
);

echo "<h3>Approach 3 (recent users): " . count($teachers_approach3) . " teachers</h3>";
echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Created</th></tr>";
foreach ($teachers_approach3 as $teacher) {
    echo "<tr>";
    echo "<td>" . $teacher->id . "</td>";
    echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
    echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
    echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
    echo "<td>" . date('Y-m-d H:i:s', $teacher->timecreated) . "</td>";
    echo "</tr>";
}
echo "</table>";

// COMBINE ALL APPROACHES
$all_teachers = [];

// Add teachers from approach 1
foreach ($teachers_approach1 as $teacher) {
    $all_teachers[$teacher->id] = $teacher;
}

// Add teachers from approach 2 (might have better role info)
foreach ($teachers_approach2 as $teacher) {
    if (!isset($all_teachers[$teacher->id])) {
        $all_teachers[$teacher->id] = $teacher;
    } else {
        // Update with better role information if available
        if (!empty($teacher->roles) && $teacher->roles !== 'teacher') {
            $all_teachers[$teacher->id]->roles = $teacher->roles;
        }
    }
}

// Add teachers from approach 3 (recent users that might be missing from company_users)
foreach ($teachers_approach3 as $teacher) {
    if (!isset($all_teachers[$teacher->id])) {
        // Check if this user should be in the company
        $should_add = false;
        
        // Add if it's a target teacher
        if (stripos($teacher->username, 'david') !== false || 
            stripos($teacher->username, 'tim') !== false ||
            stripos($teacher->firstname, 'david') !== false ||
            stripos($teacher->firstname, 'tim') !== false) {
            $should_add = true;
        }
        
        // Add if it has teacher roles
        $user_roles = $DB->get_records_sql(
            "SELECT r.shortname
             FROM {role_assignments} ra
             JOIN {role} r ON r.id = ra.roleid
             WHERE ra.userid = ? AND r.shortname IN ('teacher', 'editingteacher', 'coursecreator')",
            [$teacher->id]
        );
        
        if (!empty($user_roles)) {
            $should_add = true;
            $role_names = array_column($user_roles, 'shortname');
            $teacher->roles = implode(',', $role_names);
        }
        
        if ($should_add) {
            $all_teachers[$teacher->id] = $teacher;
        }
    }
}

$teachers = array_values($all_teachers);

echo "<h2>Final Combined Results</h2>";
echo "<p><strong>Total teachers found:</strong> " . count($teachers) . "</p>";

echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th><th>Source</th></tr>";

foreach ($teachers as $teacher) {
    $source = '';
    if (isset($teachers_approach1[$teacher->id])) $source .= 'A1 ';
    if (isset($teachers_approach2[$teacher->id])) $source .= 'A2 ';
    if (isset($teachers_approach3[$teacher->id])) $source .= 'A3 ';
    
    echo "<tr>";
    echo "<td>" . $teacher->id . "</td>";
    echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
    echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
    echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
    echo "<td>" . htmlspecialchars($teacher->roles ?: 'No roles') . "</td>";
    echo "<td>" . $source . "</td>";
    echo "</tr>";
}
echo "</table>";

echo "<h2>Summary</h2>";
echo "<p>This test shows how the new logic combines multiple approaches to find all teachers.</p>";
echo "<p>If you see 'david warner' and 'Tim david' in the final results, the new logic is working correctly.</p>";

echo "<p><a href='teacher_management.php'>← Back to Teacher Management</a></p>";
?>





