<?php
/**
 * Debug Teachers - Check teacher creation and listing
 * This script helps debug why teachers aren't showing up in the teacher management page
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
    die("Access denied. School manager role required.");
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

echo $OUTPUT->header();
echo "<h1>Teacher Debug Information</h1>";

if (!$company_info) {
    echo "<p style='color: red;'>No company information found for user ID: " . $USER->id . "</p>";
    echo $OUTPUT->footer();
    exit;
}

echo "<h2>Company Information</h2>";
echo "<p><strong>Company ID:</strong> " . $company_info->id . "</p>";
echo "<p><strong>Company Name:</strong> " . $company_info->name . "</p>";

echo "<h2>All Users in Company</h2>";
$all_company_users = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, u.email, cu.managertype, cu.educator, cu.timecreated
     FROM {user} u
     JOIN {company_users} cu ON u.id = cu.userid
     WHERE cu.companyid = ? AND u.deleted = 0
     ORDER BY cu.timecreated DESC",
    [$company_info->id]
);

echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Manager Type</th><th>Educator</th><th>Created</th></tr>";

foreach ($all_company_users as $user) {
    echo "<tr>";
    echo "<td>" . $user->id . "</td>";
    echo "<td>" . $user->username . "</td>";
    echo "<td>" . $user->firstname . " " . $user->lastname . "</td>";
    echo "<td>" . $user->email . "</td>";
    echo "<td>" . $user->managertype . "</td>";
    echo "<td>" . $user->educator . "</td>";
    echo "<td>" . date('Y-m-d H:i:s', $user->timecreated) . "</td>";
    echo "</tr>";
}
echo "</table>";

echo "<h2>Role Assignments for Company Users</h2>";
$role_assignments = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, r.shortname as role, r.name as role_name, ra.timemodified
     FROM {user} u
     JOIN {company_users} cu ON u.id = cu.userid
     JOIN {role_assignments} ra ON u.id = ra.userid
     JOIN {role} r ON r.id = ra.roleid
     WHERE cu.companyid = ? AND u.deleted = 0
     ORDER BY ra.timemodified DESC",
    [$company_info->id]
);

echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Role</th><th>Role Name</th><th>Assigned</th></tr>";

foreach ($role_assignments as $assignment) {
    echo "<tr>";
    echo "<td>" . $assignment->id . "</td>";
    echo "<td>" . $assignment->username . "</td>";
    echo "<td>" . $assignment->firstname . " " . $assignment->lastname . "</td>";
    echo "<td>" . $assignment->role . "</td>";
    echo "<td>" . $assignment->role_name . "</td>";
    echo "<td>" . date('Y-m-d H:i:s', $assignment->timemodified) . "</td>";
    echo "</tr>";
}
echo "</table>";

echo "<h2>Teacher Management Query Results</h2>";
$teacher_roles = ['teacher', 'editingteacher', 'coursecreator'];
$role_ids = [];

foreach ($teacher_roles as $role_shortname) {
    $role = $DB->get_record('role', ['shortname' => $role_shortname]);
    if ($role) {
        $role_ids[] = $role->id;
    }
}

if (!empty($role_ids)) {
    $role_ids_str = implode(',', $role_ids);
    
    $teachers = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, u.email,
                u.phone1, u.city, u.country, u.suspended, u.lastaccess, u.timecreated,
                GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles
         FROM {user} u
         JOIN {company_users} cu ON u.id = cu.userid
         JOIN {role_assignments} ra ON u.id = ra.userid
         JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ? AND ra.roleid IN ($role_ids_str) AND u.deleted = 0
         GROUP BY u.id, u.username, u.firstname, u.lastname, u.email, u.phone1, u.city, u.country, u.suspended, u.lastaccess, u.timecreated
         ORDER BY u.firstname, u.lastname",
        [$company_info->id]
    );
    
    echo "<p><strong>Found " . count($teachers) . " teachers using the teacher management query.</strong></p>";
    
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th><th>Status</th><th>Created</th></tr>";
    
    foreach ($teachers as $teacher) {
        $status = $teacher->suspended ? 'Suspended' : 'Active';
        echo "<tr>";
        echo "<td>" . $teacher->id . "</td>";
        echo "<td>" . $teacher->username . "</td>";
        echo "<td>" . $teacher->firstname . " " . $teacher->lastname . "</td>";
        echo "<td>" . $teacher->email . "</td>";
        echo "<td>" . $teacher->roles . "</td>";
        echo "<td>" . $status . "</td>";
        echo "<td>" . date('Y-m-d H:i:s', $teacher->timecreated) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'>No teacher roles found in database!</p>";
}

echo "<h2>Available Roles</h2>";
$all_roles = $DB->get_records('role', [], 'shortname ASC');
echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Short Name</th><th>Name</th></tr>";
foreach ($all_roles as $role) {
    echo "<tr>";
    echo "<td>" . $role->id . "</td>";
    echo "<td>" . $role->shortname . "</td>";
    echo "<td>" . $role->name . "</td>";
    echo "</tr>";
}
echo "</table>";

echo $OUTPUT->footer();
?>
