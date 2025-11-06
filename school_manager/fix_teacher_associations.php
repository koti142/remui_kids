<?php
/**
 * Fix Teacher Associations - Fix teachers that are not properly associated with their school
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

echo "<h1>Fix Teacher Associations</h1>";
echo "<p><strong>Company:</strong> " . htmlspecialchars($company_info->name) . " (ID: " . $company_info->id . ")</p>";

// Find teachers with teacher roles but no company association
$teacher_roles = ['teacher', 'editingteacher', 'coursecreator'];
$role_ids = [];
foreach ($teacher_roles as $role_shortname) {
    $role = $DB->get_record('role', ['shortname' => $role_shortname]);
    if ($role) {
        $role_ids[] = $role->id;
    }
}

if (empty($role_ids)) {
    die('No teacher roles found in the system.');
}

$role_ids_str = implode(',', $role_ids);

// Find users with teacher roles but no company association
$orphaned_teachers = $DB->get_records_sql(
    "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
            GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles
     FROM {user} u
     JOIN {role_assignments} ra ON u.id = ra.userid
     JOIN {role} r ON r.id = ra.roleid
     LEFT JOIN {company_users} cu ON u.id = cu.userid
     WHERE ra.roleid IN ($role_ids_str) 
     AND u.deleted = 0
     AND cu.userid IS NULL
     GROUP BY u.id, u.username, u.firstname, u.lastname, u.email
     ORDER BY u.firstname, u.lastname",
    []
);

echo "<h2>Teachers with Teacher Roles but No Company Association</h2>";

if ($orphaned_teachers) {
    echo "<p>Found " . count($orphaned_teachers) . " teachers that need company association:</p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th><th>Action</th></tr>";
    
    foreach ($orphaned_teachers as $teacher) {
        echo "<tr>";
        echo "<td>" . $teacher->id . "</td>";
        echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->roles) . "</td>";
        echo "<td>";
        echo "<a href='?action=fix&teacher_id=" . $teacher->id . "' onclick='return confirm(\"Are you sure you want to associate this teacher with your school?\")'>Fix Association</a>";
        echo "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No orphaned teachers found.</p>";
}

// Handle fix action
if (isset($_GET['action']) && $_GET['action'] === 'fix' && isset($_GET['teacher_id'])) {
    $teacher_id = (int)$_GET['teacher_id'];
    
    // Verify the teacher exists and has teacher roles
    $teacher = $DB->get_record_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, u.email
         FROM {user} u
         JOIN {role_assignments} ra ON u.id = ra.userid
         WHERE u.id = ? AND ra.roleid IN ($role_ids_str) AND u.deleted = 0",
        [$teacher_id]
    );
    
    if ($teacher) {
        // Check if already associated with a company
        $existing_association = $DB->get_record('company_users', ['userid' => $teacher_id]);
        
        if (!$existing_association) {
            // Create company association
            $company_user = new stdClass();
            $company_user->userid = $teacher_id;
            $company_user->companyid = $company_info->id;
            $company_user->managertype = 0; // Regular user, not manager
            $company_user->educator = 0; // Not using educator flag
            $company_user->timecreated = time();
            $company_user->timemodified = time();
            
            $company_user_id = $DB->insert_record('company_users', $company_user);
            
            if ($company_user_id) {
                echo "<div style='background: #d4edda; color: #155724; padding: 10px; border: 1px solid #c3e6cb; border-radius: 4px; margin: 10px 0;'>";
                echo "<strong>Success!</strong> Teacher '" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "' has been associated with your school.";
                echo "</div>";
            } else {
                echo "<div style='background: #f8d7da; color: #721c24; padding: 10px; border: 1px solid #f5c6cb; border-radius: 4px; margin: 10px 0;'>";
                echo "<strong>Error!</strong> Failed to associate teacher with your school.";
                echo "</div>";
            }
        } else {
            echo "<div style='background: #fff3cd; color: #856404; padding: 10px; border: 1px solid #ffeaa7; border-radius: 4px; margin: 10px 0;'>";
            echo "<strong>Warning!</strong> Teacher '" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "' is already associated with another company (ID: " . $existing_association->companyid . ").";
            echo "</div>";
        }
    } else {
        echo "<div style='background: #f8d7da; color: #721c24; padding: 10px; border: 1px solid #f5c6cb; border-radius: 4px; margin: 10px 0;'>";
        echo "<strong>Error!</strong> Teacher not found or doesn't have teacher roles.";
        echo "</div>";
    }
    
    // Redirect to avoid resubmission
    redirect(new moodle_url('/theme/remui_kids/school_manager/fix_teacher_associations.php'));
}

// Show current teachers in this company
echo "<h2>Current Teachers in Your School</h2>";
$current_teachers = $DB->get_records_sql(
    "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
            GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles
     FROM {user} u
     INNER JOIN {company_users} cu ON u.id = cu.userid
     INNER JOIN {role_assignments} ra ON u.id = ra.userid
     INNER JOIN {role} r ON r.id = ra.roleid
     WHERE cu.companyid = ? 
     AND ra.roleid IN ($role_ids_str) 
     AND u.deleted = 0
     AND cu.managertype = 0
     GROUP BY u.id, u.username, u.firstname, u.lastname, u.email
     ORDER BY u.firstname, u.lastname",
    [$company_info->id]
);

if ($current_teachers) {
    echo "<p>Found " . count($current_teachers) . " teachers currently associated with your school:</p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th></tr>";
    
    foreach ($current_teachers as $teacher) {
        echo "<tr>";
        echo "<td>" . $teacher->id . "</td>";
        echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->roles) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No teachers currently associated with your school.</p>";
}

echo "<h2>Instructions</h2>";
echo "<p>This tool helps fix teachers that have teacher roles but are not properly associated with your school.</p>";
echo "<p>If you see teachers in the first table that should belong to your school, click 'Fix Association' to associate them with your school.</p>";
echo "<p><strong>Note:</strong> Only associate teachers that actually belong to your school. This action cannot be undone.</p>";

echo "<p><a href='teacher_management.php'>← Back to Teacher Management</a></p>";
?>





