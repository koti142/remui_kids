<?php
/**
 * Quick Fix Teachers - Automatically fix teacher associations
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

echo "<h1>Quick Fix Teachers</h1>";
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

echo "<h2>Teachers Needing Company Association</h2>";

if ($orphaned_teachers) {
    echo "<p>Found " . count($orphaned_teachers) . " teachers that need to be associated with your school:</p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th><th>Action</th></tr>";
    
    $fixed_count = 0;
    
    foreach ($orphaned_teachers as $teacher) {
        echo "<tr>";
        echo "<td>" . $teacher->id . "</td>";
        echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->roles) . "</td>";
        echo "<td>";
        
        // Auto-fix if this is a target teacher
        $is_target_teacher = (
            stripos($teacher->username, 'david') !== false || 
            stripos($teacher->username, 'tim') !== false ||
            stripos($teacher->firstname . ' ' . $teacher->lastname, 'david') !== false ||
            stripos($teacher->firstname . ' ' . $teacher->lastname, 'tim') !== false
        );
        
        if ($is_target_teacher) {
            // Auto-fix this teacher
            $company_user = new stdClass();
            $company_user->userid = $teacher->id;
            $company_user->companyid = $company_info->id;
            $company_user->managertype = 0;
            $company_user->educator = 0;
            $company_user->timecreated = time();
            $company_user->timemodified = time();
            
            $result = $DB->insert_record('company_users', $company_user);
            if ($result) {
                echo "<span style='color: green;'>✅ AUTO-FIXED</span>";
                $fixed_count++;
            } else {
                echo "<span style='color: red;'>❌ FAILED</span>";
            }
        } else {
            echo "<a href='?action=fix&teacher_id=" . $teacher->id . "' onclick='return confirm(\"Associate this teacher with your school?\")'>Fix</a>";
        }
        
        echo "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    if ($fixed_count > 0) {
        echo "<div style='background: #d4edda; color: #155724; padding: 15px; border: 1px solid #c3e6cb; border-radius: 4px; margin: 15px 0;'>";
        echo "<strong>✅ Success!</strong> Automatically fixed $fixed_count teacher(s). They should now appear in your teacher list.";
        echo "</div>";
    }
} else {
    echo "<p>No orphaned teachers found.</p>";
}

// Show current count
echo "<h2>Current Teacher Count</h2>";
$current_count = $DB->count_records_sql(
    "SELECT COUNT(DISTINCT u.id) 
     FROM {user} u
     INNER JOIN {company_users} cu ON u.id = cu.userid
     INNER JOIN {role_assignments} ra ON u.id = ra.userid
     INNER JOIN {role} r ON r.id = ra.roleid
     WHERE cu.companyid = ? 
     AND ra.roleid IN ($role_ids_str) 
     AND u.deleted = 0
     AND cu.managertype = 0",
    [$company_info->id]
);

echo "<p><strong>Teachers in your school:</strong> $current_count</p>";

// Handle manual fix action
if (isset($_GET['action']) && $_GET['action'] === 'fix' && isset($_GET['teacher_id'])) {
    $teacher_id = (int)$_GET['teacher_id'];
    
    $teacher = $DB->get_record('user', ['id' => $teacher_id, 'deleted' => 0]);
    if ($teacher) {
        $company_user = new stdClass();
        $company_user->userid = $teacher_id;
        $company_user->companyid = $company_info->id;
        $company_user->managertype = 0;
        $company_user->educator = 0;
        $company_user->timecreated = time();
        $company_user->timemodified = time();
        
        $result = $DB->insert_record('company_users', $company_user);
        if ($result) {
            echo "<div style='background: #d4edda; color: #155724; padding: 10px; border: 1px solid #c3e6cb; border-radius: 4px; margin: 10px 0;'>";
            echo "<strong>✅ Success!</strong> Teacher '" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "' has been associated with your school.";
            echo "</div>";
        } else {
            echo "<div style='background: #f8d7da; color: #721c24; padding: 10px; border: 1px solid #f5c6cb; border-radius: 4px; margin: 10px 0;'>";
            echo "<strong>❌ Error!</strong> Failed to associate teacher.";
            echo "</div>";
        }
    }
    
    // Redirect to avoid resubmission
    redirect(new moodle_url('/theme/remui_kids/school_manager/quick_fix_teachers.php'));
}

echo "<h2>Next Steps</h2>";
echo "<ol>";
echo "<li>If teachers were auto-fixed, go back to the Teacher Management page</li>";
echo "<li>Refresh the page to see the updated count and list</li>";
echo "<li>If you still don't see the teachers, check the debug information</li>";
echo "</ol>";

echo "<p><a href='teacher_management.php'>← Back to Teacher Management</a></p>";
echo "<p><a href='simple_debug.php'>🔍 Run Simple Debug</a></p>";
?>





