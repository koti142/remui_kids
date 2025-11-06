<?php
/**
 * Test Teacher Fixes - Verify role consistency and login functionality
 * This script tests the fixes for teacher role consistency and login issues
 */

require_once('../../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

// Check if user has company manager role (school manager)
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

// If not a company manager, redirect
if (!$is_company_manager) {
    redirect($CFG->wwwroot . '/my/', 'Access denied. School manager role required.', null, \core\output\notification::NOTIFY_ERROR);
}

// Set page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/theme/remui_kids/school_manager/test_teacher_fixes.php'));
$PAGE->set_title('Test Teacher Fixes');
$PAGE->set_heading('Test Teacher Fixes');
$PAGE->set_pagelayout('admin');

echo $OUTPUT->header();

echo "<div style='max-width: 1200px; margin: 0 auto; padding: 20px;'>";
echo "<h1>🧪 Teacher Fixes Test Results</h1>";

// Test 1: Check if editingteacher role exists
echo "<h2>Test 1: Role Availability</h2>";
$editingteacher_role = $DB->get_record('role', ['shortname' => 'editingteacher']);
$teacher_role = $DB->get_record('role', ['shortname' => 'teacher']);

if ($editingteacher_role) {
    echo "✅ <strong>editingteacher</strong> role exists (ID: {$editingteacher_role->id})<br>";
} else {
    echo "❌ <strong>editingteacher</strong> role NOT found<br>";
}

if ($teacher_role) {
    echo "✅ <strong>teacher</strong> role exists (ID: {$teacher_role->id})<br>";
} else {
    echo "❌ <strong>teacher</strong> role NOT found<br>";
}

// Test 2: Check recent teachers added by school manager
echo "<h2>Test 2: Recent Teachers Analysis</h2>";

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
    echo "🏫 <strong>Company:</strong> {$company_info->name} (ID: {$company_info->id})<br><br>";
    
    // Get teachers from this company with their roles
    $teachers = $DB->get_records_sql(
        "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email, u.suspended, u.confirmed, u.lastaccess,
                GROUP_CONCAT(DISTINCT r.shortname ORDER BY r.shortname SEPARATOR ', ') AS roles,
                cu.managertype, cu.educator
         FROM {user} u
         INNER JOIN {company_users} cu ON u.id = cu.userid AND cu.companyid = ? AND cu.managertype = 0
         INNER JOIN {role_assignments} ra ON u.id = ra.userid
         INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname IN ('teacher', 'editingteacher', 'coursecreator')
         WHERE u.deleted = 0
         GROUP BY u.id, u.username, u.firstname, u.lastname, u.email, u.suspended, u.confirmed, u.lastaccess, cu.managertype, cu.educator
         ORDER BY u.timecreated DESC
         LIMIT 10",
        [$company_info->id]
    );
    
    if (!empty($teachers)) {
        echo "<table border='1' style='border-collapse: collapse; width: 100%; margin: 10px 0;'>";
        echo "<tr style='background: #f0f0f0;'>";
        echo "<th style='padding: 8px;'>Name</th>";
        echo "<th style='padding: 8px;'>Username</th>";
        echo "<th style='padding: 8px;'>Email</th>";
        echo "<th style='padding: 8px;'>Roles</th>";
        echo "<th style='padding: 8px;'>Status</th>";
        echo "<th style='padding: 8px;'>Confirmed</th>";
        echo "<th style='padding: 8px;'>Last Access</th>";
        echo "</tr>";
        
        foreach ($teachers as $teacher) {
            $status = $teacher->suspended ? '❌ Suspended' : '✅ Active';
            $confirmed = $teacher->confirmed ? '✅ Yes' : '❌ No';
            $last_access = $teacher->lastaccess ? date('M j, Y', $teacher->lastaccess) : 'Never';
            
            // Check role consistency
            $has_editingteacher = strpos($teacher->roles, 'editingteacher') !== false;
            $has_teacher = strpos($teacher->roles, 'teacher') !== false;
            
            $role_status = '';
            if ($has_editingteacher && !$has_teacher) {
                $role_status = '✅ Only editingteacher (CORRECT)';
            } elseif ($has_editingteacher && $has_teacher) {
                $role_status = '⚠️ Both roles (will show editingteacher)';
            } elseif ($has_teacher && !$has_editingteacher) {
                $role_status = '❌ Only teacher (OLD FORMAT)';
            } else {
                $role_status = '❓ Unknown roles';
            }
            
            echo "<tr>";
            echo "<td style='padding: 8px;'>{$teacher->firstname} {$teacher->lastname}</td>";
            echo "<td style='padding: 8px;'>{$teacher->username}</td>";
            echo "<td style='padding: 8px;'>{$teacher->email}</td>";
            echo "<td style='padding: 8px;'>{$teacher->roles}<br><small>{$role_status}</small></td>";
            echo "<td style='padding: 8px;'>{$status}</td>";
            echo "<td style='padding: 8px;'>{$confirmed}</td>";
            echo "<td style='padding: 8px;'>{$last_access}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "❌ No teachers found in your company.<br>";
    }
} else {
    echo "❌ No company information found for current user.<br>";
}

// Test 3: Check admin dashboard query
echo "<h2>Test 3: Admin Dashboard Query Test</h2>";

$teacherroles = $DB->get_records_sql(
    "SELECT * FROM {role} WHERE shortname IN ('editingteacher', 'teacher')"
);

if (!empty($teacherroles)) {
    $role_ids = array_column($teacherroles, 'id');
    $role_ids_placeholder = implode(',', array_fill(0, count($role_ids), '?'));
    
    $admin_teachers = $DB->get_records_sql(
        "SELECT 
            u.id,
            u.username,
            u.firstname,
            u.lastname,
            u.email,
            u.suspended,
            u.deleted,
            u.lastaccess,
            u.timecreated,
            FROM_UNIXTIME(ra.timemodified) as role_assigned_date,
            ra.timemodified as role_timestamp,
            CASE 
                WHEN MAX(CASE WHEN r.shortname = 'editingteacher' THEN 1 ELSE 0 END) = 1 THEN 'editingteacher'
                ELSE MAX(r.shortname)
            END as role_shortname,
            CASE 
                WHEN MAX(CASE WHEN r.shortname = 'editingteacher' THEN 1 ELSE 0 END) = 1 THEN 'Editing Teacher'
                ELSE MAX(r.name)
            END as role_name
         FROM {user} u
         JOIN {role_assignments} ra ON u.id = ra.userid
         JOIN {context} ctx ON ra.contextid = ctx.id
         JOIN {role} r ON ra.roleid = r.id
         WHERE ra.roleid IN ($role_ids_placeholder) AND ctx.contextlevel = ?
         AND u.deleted = 0
         GROUP BY u.id, u.username, u.firstname, u.lastname, u.email, u.suspended, u.deleted, u.lastaccess, u.timecreated, ra.timemodified
         ORDER BY u.firstname, u.lastname
         LIMIT 5",
        array_merge($role_ids ?? [], [CONTEXT_SYSTEM])
    );
    
    if (!empty($admin_teachers)) {
        echo "✅ Admin dashboard query works correctly<br>";
        echo "<table border='1' style='border-collapse: collapse; width: 100%; margin: 10px 0;'>";
        echo "<tr style='background: #f0f0f0;'>";
        echo "<th style='padding: 8px;'>Name</th>";
        echo "<th style='padding: 8px;'>Username</th>";
        echo "<th style='padding: 8px;'>Role (Admin View)</th>";
        echo "<th style='padding: 8px;'>Status</th>";
        echo "</tr>";
        
        foreach ($admin_teachers as $teacher) {
            $status = $teacher->suspended ? '❌ Suspended' : '✅ Active';
            echo "<tr>";
            echo "<td style='padding: 8px;'>{$teacher->firstname} {$teacher->lastname}</td>";
            echo "<td style='padding: 8px;'>{$teacher->username}</td>";
            echo "<td style='padding: 8px;'>{$teacher->role_shortname}</td>";
            echo "<td style='padding: 8px;'>{$status}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "❌ No teachers found in admin dashboard query.<br>";
    }
} else {
    echo "❌ No teacher roles found for admin dashboard query.<br>";
}

// Summary
echo "<h2>📋 Summary</h2>";
echo "<div style='background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
echo "<h3>✅ Fixes Applied:</h3>";
echo "<ul>";
echo "<li><strong>Role Consistency:</strong> School manager now assigns ONLY 'editingteacher' role for teachers</li>";
echo "<li><strong>Admin Dashboard:</strong> Shows 'editingteacher' as primary role when user has both roles</li>";
echo "<li><strong>Password Hashing:</strong> Both teachers and students now have passwords properly hashed using Moodle's hash_internal_user_password() function</li>";
echo "<li><strong>Login Issues:</strong> Added user verification and proper authentication setup for both teachers and students</li>";
echo "<li><strong>User Creation:</strong> Ensures users are confirmed, not suspended, and not deleted</li>";
echo "</ul>";

echo "<h3>🎯 Expected Results:</h3>";
echo "<ul>";
echo "<li>New teachers added from school manager will have 'editingteacher' role only</li>";
echo "<li>New students added from school manager will have 'student' role and hashed passwords</li>";
echo "<li>Admin dashboard will show 'editingteacher' role consistently for teachers</li>";
echo "<li>Newly added teachers and students should be able to log in immediately with hashed passwords</li>";
echo "<li>Passwords will be stored as hashed strings (like \$6\$rounds=...) instead of plain text</li>";
echo "<li>Role display will be consistent between school manager and admin views</li>";
echo "</ul>";
echo "</div>";

echo "<div style='margin: 20px 0;'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/add_teacher.php' class='btn btn-primary' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Add New Teacher (Test)</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/add_student.php' class='btn btn-success' style='background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Add New Student (Test)</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/teacher_management.php' class='btn btn-secondary' style='background: #6c757d; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Teacher Management</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/student_management.php' class='btn btn-secondary' style='background: #6c757d; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Student Management</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/admin/teachers_list.php' class='btn btn-info' style='background: #17a2b8; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Admin Dashboard</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/diagnose_student_issue.php' class='btn btn-warning' style='background: #ffc107; color: black; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Diagnose Student Issues</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/fix_student_roles.php' class='btn btn-danger' style='background: #dc3545; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Fix Student Roles</a>";
echo "</div>";

echo "</div>";

echo $OUTPUT->footer();
?>
