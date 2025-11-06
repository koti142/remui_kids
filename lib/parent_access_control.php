<?php
/**
 * Parent Access Control Helper
 * 
 * Include this file in any parent dashboard page to restrict access
 * to only users with the parent role.
 * 
 * Usage:
 *   require_once('lib/parent_access_control.php');
 * 
 * This will:
 * - Check if user has parent role
 * - Redirect non-parents to appropriate dashboard
 * - Show error message
 * - Prevent students/kids from accessing parent pages
 */

defined('MOODLE_INTERNAL') || die();

// Requires: User must be logged in first
if (!isloggedin() || isguestuser()) {
    require_login();
}

global $USER, $DB;

// Get parent role
$parent_role = $DB->get_record('role', ['shortname' => 'parent']);
if (!$parent_role) {
    // Parent role doesn't exist in the system
    redirect(
        new moodle_url('/'),
        'Parent role is not configured in this system.',
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

$system_context = context_system::instance();
$is_parent = false;

// Check if user has parent role in system context
$is_parent = user_has_role_assignment($USER->id, $parent_role->id, $system_context->id);

// Also check if user has parent role in any user context (assigned to specific children)
if (!$is_parent) {
    $parent_assignments = $DB->get_records_sql(
        "SELECT ra.id 
         FROM {role_assignments} ra
         JOIN {context} ctx ON ctx.id = ra.contextid
         WHERE ra.userid = ?
         AND ra.roleid = ?
         AND ctx.contextlevel = ?",
        [$USER->id, $parent_role->id, CONTEXT_USER]
    );
    $is_parent = !empty($parent_assignments);
}

// Deny access if not a parent
if (!$is_parent) {
    // Determine where to redirect based on user's role
    $redirect_url = new moodle_url('/my/');
    $message = 'You do not have permission to access the parent dashboard.';
    
    // Check if user is a student
    $student_role = $DB->get_record('role', ['shortname' => 'student']);
    if ($student_role && user_has_role_assignment($USER->id, $student_role->id, $system_context->id)) {
        $redirect_url = new moodle_url('/my/');
        $message = 'Students cannot access the parent dashboard. You have been redirected to your student dashboard.';
    }
    
    // Check if user is a teacher
    $teacher_roles = $DB->get_records_sql(
        "SELECT r.* FROM {role} r WHERE r.shortname IN ('teacher', 'editingteacher')"
    );
    foreach ($teacher_roles as $teacher_role) {
        if (user_has_role_assignment($USER->id, $teacher_role->id, $system_context->id)) {
            $redirect_url = new moodle_url('/my/');
            $message = 'Teachers cannot access the parent dashboard. You have been redirected to your teacher dashboard.';
            break;
        }
    }
    
    // Check if user is a school manager
    $manager_role = $DB->get_record('role', ['shortname' => 'companymanager']);
    if ($manager_role && user_has_role_assignment($USER->id, $manager_role->id, $system_context->id)) {
        $redirect_url = new moodle_url('/theme/remui_kids/school_manager_dashboard.php');
        $message = 'School managers cannot access the parent dashboard. You have been redirected to your school manager dashboard.';
    }
    
    // Redirect with error message
    redirect(
        $redirect_url,
        $message,
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

// If we reach here, user is a parent and has access
// Continue with page execution
?>






