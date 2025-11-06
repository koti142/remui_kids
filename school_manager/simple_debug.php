<?php
/**
 * Simple Debug - Quick check for teacher association issues
 */

require_once('../../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT;

echo "<h1>Simple Teacher Debug</h1>";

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

// Search for the specific teachers mentioned
echo "<h2>Search for Target Teachers</h2>";

$target_names = ['david warner', 'Tim david', 'davidwarner', 'tim.david'];
$found_teachers = [];

foreach ($target_names as $name) {
    $users = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, u.email, u.deleted, u.suspended
         FROM {user} u
         WHERE (u.username LIKE ? OR CONCAT(u.firstname, ' ', u.lastname) LIKE ?) AND u.deleted = 0",
        ['%' . $name . '%', '%' . $name . '%']
    );
    
    if ($users) {
        foreach ($users as $user) {
            $found_teachers[$user->id] = $user;
        }
    }
}

if ($found_teachers) {
    echo "<p>Found " . count($found_teachers) . " target teachers:</p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Company</th><th>Roles</th></tr>";
    
    foreach ($found_teachers as $teacher) {
        echo "<tr>";
        echo "<td>" . $teacher->id . "</td>";
        echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
        
        // Check company association
        $company_user = $DB->get_record('company_users', ['userid' => $teacher->id]);
        if ($company_user) {
            $company = $DB->get_record('company', ['id' => $company_user->companyid]);
            echo "<td>" . ($company ? htmlspecialchars($company->name) : 'Unknown') . " (ID: " . $company_user->companyid . ")</td>";
        } else {
            echo "<td>❌ NO COMPANY</td>";
        }
        
        // Check roles
        $roles = $DB->get_records_sql(
            "SELECT r.shortname
             FROM {role_assignments} ra
             JOIN {role} r ON r.id = ra.roleid
             WHERE ra.userid = ?",
            [$teacher->id]
        );
        $role_names = array_column($roles, 'shortname');
        echo "<td>" . implode(', ', $role_names) . "</td>";
        
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>❌ No target teachers found in database.</p>";
}

// Check current teachers in this company
echo "<h2>Current Teachers in Your Company</h2>";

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
    
    echo "<p>Found " . count($current_teachers) . " teachers in your company:</p>";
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
    echo "<p>❌ No teacher roles found in system.</p>";
}

// Quick fix option
if ($found_teachers) {
    echo "<h2>Quick Fix</h2>";
    echo "<p>If the target teachers should belong to your school, click the links below to associate them:</p>";
    
    foreach ($found_teachers as $teacher) {
        $company_user = $DB->get_record('company_users', ['userid' => $teacher->id]);
        if (!$company_user) {
            echo "<p><a href='?action=fix&teacher_id=" . $teacher->id . "' onclick='return confirm(\"Associate " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . " with your school?\")'>Fix: " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</a></p>";
        }
    }
}

// Handle fix action
if (isset($_GET['action']) && $_GET['action'] === 'fix' && isset($_GET['teacher_id'])) {
    $teacher_id = (int)$_GET['teacher_id'];
    
    $teacher = $DB->get_record('user', ['id' => $teacher_id, 'deleted' => 0]);
    if ($teacher) {
        // Check if already associated
        $existing = $DB->get_record('company_users', ['userid' => $teacher_id]);
        if (!$existing) {
            // Create association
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
        } else {
            echo "<div style='background: #fff3cd; color: #856404; padding: 10px; border: 1px solid #ffeaa7; border-radius: 4px; margin: 10px 0;'>";
            echo "<strong>⚠️ Warning!</strong> Teacher is already associated with another company.";
            echo "</div>";
        }
    }
    
    // Redirect to avoid resubmission
    redirect(new moodle_url('/theme/remui_kids/school_manager/simple_debug.php'));
}

echo "<p><a href='teacher_management.php'>← Back to Teacher Management</a></p>";
?>





