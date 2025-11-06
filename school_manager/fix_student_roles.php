<?php
/**
 * Fix Student Roles - Fix missing student roles and company associations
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
$PAGE->set_url(new moodle_url('/theme/remui_kids/school_manager/fix_student_roles.php'));
$PAGE->set_title('Fix Student Roles');
$PAGE->set_heading('Fix Student Roles');
$PAGE->set_pagelayout('admin');

echo $OUTPUT->header();

echo "<div style='max-width: 1200px; margin: 0 auto; padding: 20px;'>";
echo "<h1>🔧 Fix Student Roles & Associations</h1>";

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
    echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
    echo "<h3>❌ No Company Found</h3>";
    echo "<p>No company information found for the current school manager.</p>";
    echo "</div>";
    echo "</div>";
    echo $OUTPUT->footer();
    exit;
}

echo "<div style='background: #e6f3ff; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
echo "<h3>🏫 Company Information</h3>";
echo "<p><strong>Company:</strong> {$company_info->name} (ID: {$company_info->id})</p>";
echo "</div>";

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fix_students'])) {
    echo "<h2>🔧 Fixing Student Issues...</h2>";
    
    $student_role = $DB->get_record('role', ['shortname' => 'student']);
    if (!$student_role) {
        echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
        echo "<h3>❌ Student Role Not Found</h3>";
        echo "<p>The 'student' role does not exist in the system. Please create it first.</p>";
        echo "</div>";
    } else {
        $fixed_count = 0;
        $errors = [];
        
        // Get all users in the company who should be students (not managers, not educators)
        $company_users = $DB->get_records_sql(
            "SELECT u.id, u.username, u.firstname, u.lastname, u.email, cu.managertype, cu.educator
             FROM {user} u
             INNER JOIN {company_users} cu ON u.id = cu.userid
             WHERE cu.companyid = ? AND u.deleted = 0 AND cu.managertype = 0 AND cu.educator = 0
             ORDER BY u.firstname, u.lastname",
            [$company_info->id]
        );
        
        echo "<p><strong>Found " . count($company_users) . " users in your company who should be students.</strong></p>";
        
        foreach ($company_users as $user) {
            $user_fixed = false;
            
            // Check if user has student role
            $has_student_role = $DB->record_exists('role_assignments', [
                'userid' => $user->id,
                'roleid' => $student_role->id,
                'contextid' => $context->id
            ]);
            
            if (!$has_student_role) {
                try {
                    role_assign($student_role->id, $user->id, $context->id);
                    echo "<p>✅ <strong>Fixed:</strong> Assigned student role to {$user->firstname} {$user->lastname} ({$user->username})</p>";
                    $user_fixed = true;
                } catch (Exception $e) {
                    $errors[] = "Failed to assign student role to {$user->firstname} {$user->lastname}: " . $e->getMessage();
                }
            } else {
                echo "<p>ℹ️ <strong>Already OK:</strong> {$user->firstname} {$user->lastname} ({$user->username}) already has student role</p>";
            }
            
            if ($user_fixed) {
                $fixed_count++;
            }
        }
        
        // Also check for users with student role who aren't in the company
        $orphaned_students = $DB->get_records_sql(
            "SELECT u.id, u.username, u.firstname, u.lastname, u.email
             FROM {user} u
             INNER JOIN {role_assignments} ra ON u.id = ra.userid
             INNER JOIN {role} r ON ra.roleid = r.id
             WHERE r.shortname = 'student' AND ra.contextid = ? AND u.deleted = 0
             AND u.id NOT IN (
                 SELECT cu.userid FROM {company_users} cu WHERE cu.companyid = ?
             )
             ORDER BY u.firstname, u.lastname",
            [$context->id, $company_info->id]
        );
        
        if (!empty($orphaned_students)) {
            echo "<h3>⚠️ Orphaned Students Found</h3>";
            echo "<p>These users have the 'student' role but are not associated with your company:</p>";
            echo "<ul>";
            foreach ($orphaned_students as $student) {
                echo "<li>{$student->firstname} {$student->lastname} ({$student->username}) - {$student->email}</li>";
            }
            echo "</ul>";
            echo "<p><em>Note: These students won't appear in your student management list until they're associated with your company.</em></p>";
        }
        
        // Summary
        echo "<div style='background: #d4edda; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
        echo "<h3>✅ Fix Complete</h3>";
        echo "<p><strong>Fixed:</strong> $fixed_count users</p>";
        if (!empty($errors)) {
            echo "<p><strong>Errors:</strong></p>";
            echo "<ul>";
            foreach ($errors as $error) {
                echo "<li style='color: red;'>$error</li>";
            }
            echo "</ul>";
        }
        echo "</div>";
    }
} else {
    // Show current status
    echo "<h2>📊 Current Status</h2>";
    
    // Count users in company who should be students
    $company_students = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, u.email, cu.managertype, cu.educator
         FROM {user} u
         INNER JOIN {company_users} cu ON u.id = cu.userid
         WHERE cu.companyid = ? AND u.deleted = 0 AND cu.managertype = 0 AND cu.educator = 0
         ORDER BY u.firstname, u.lastname",
        [$company_info->id]
    );
    
    $student_role = $DB->get_record('role', ['shortname' => 'student']);
    $missing_roles = 0;
    
    if ($student_role) {
        foreach ($company_students as $user) {
            $has_student_role = $DB->record_exists('role_assignments', [
                'userid' => $user->id,
                'roleid' => $student_role->id,
                'contextid' => $context->id
            ]);
            
            if (!$has_student_role) {
                $missing_roles++;
            }
        }
    }
    
    echo "<div style='background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
    echo "<h3>Current Statistics:</h3>";
    echo "<ul>";
    echo "<li><strong>Users in your company (should be students):</strong> " . count($company_students) . "</li>";
    echo "<li><strong>Missing student roles:</strong> $missing_roles</li>";
    echo "</ul>";
    echo "</div>";
    
    if ($missing_roles > 0) {
        echo "<div style='background: #fff3cd; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
        echo "<h3>⚠️ Issues Found</h3>";
        echo "<p>$missing_roles users in your company are missing the 'student' role. This is why they don't appear in the student management list.</p>";
        echo "<form method='POST' style='margin-top: 15px;'>";
        echo "<button type='submit' name='fix_students' style='background: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer;'>🔧 Fix Student Roles</button>";
        echo "</form>";
        echo "</div>";
    } else {
        echo "<div style='background: #d4edda; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
        echo "<h3>✅ All Good!</h3>";
        echo "<p>All users in your company have the proper 'student' role assigned.</p>";
        echo "</div>";
    }
}

echo "<div style='margin: 20px 0;'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/student_management.php' class='btn btn-primary' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>View Student Management</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/add_student.php' class='btn btn-success' style='background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Add New Student</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/diagnose_student_issue.php' class='btn btn-info' style='background: #17a2b8; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Diagnose Issues</a>";
echo "</div>";

echo "</div>";

echo $OUTPUT->footer();
?>


