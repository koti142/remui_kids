<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * A drawer based layout for the remui theme.
 *
 * @package   theme_remui
 * @copyright (c) 2023 WisdmLabs (https://wisdmlabs.com/) <support@wisdmlabs.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG, $PAGE, $COURSE, $USER, $DB, $OUTPUT;

require_once($CFG->dirroot . '/theme/remui_kids/layout/common.php');

// Debug: Log that drawers.php is being called
error_log("DRAWERS DEBUG: drawers.php called. URL = " . $PAGE->url->get_path());
error_log("DRAWERS DEBUG: pagelayout = " . $PAGE->pagelayout);
error_log("DRAWERS DEBUG: pagetype = " . $PAGE->pagetype);
error_log("DRAWERS DEBUG: User ID = " . $USER->id);

// Check if this is a dashboard page, mycourses page, or our custom pages
$is_custom_mycourses = (strpos($PAGE->url->get_path(), '/theme/remui_kids/mycourses.php') !== false);
$is_custom_lessons = (strpos($PAGE->url->get_path(), '/theme/remui_kids/lessons.php') !== false);
$is_elementary_lessons = (strpos($PAGE->url->get_path(), '/theme/remui_kids/elementary_lessons.php') !== false);
$is_elementary_activities = (strpos($PAGE->url->get_path(), '/theme/remui_kids/elementary_activities.php') !== false);
$is_treeview = (strpos($PAGE->url->get_path(), '/theme/remui_kids/treeview.php') !== false);
$is_lesson_modules = (strpos($PAGE->url->get_path(), '/theme/remui_kids/lesson_modules.php') !== false);
$is_lesson_view = (strpos($PAGE->url->get_path(), '/theme/remui_kids/lesson_view.php') !== false);

// Check if this is a school manager specific page (exclude from dashboard logic)
$is_school_manager_page = (strpos($PAGE->url->get_path(), '/theme/remui_kids/school_manager/') !== false);

error_log("DRAWERS DEBUG: Checking dashboard conditions...");
error_log("DRAWERS DEBUG: mydashboard check = " . (($PAGE->pagelayout == 'mydashboard' && $PAGE->pagetype == 'my-index') ? 'TRUE' : 'FALSE'));

if ((($PAGE->pagelayout == 'mydashboard' && $PAGE->pagetype == 'my-index') || 
    ($PAGE->pagelayout == 'mycourses' && $PAGE->pagetype == 'my-index') ||
    $is_custom_mycourses || $is_custom_lessons || $is_elementary_lessons || $is_elementary_activities) && !$is_school_manager_page) {
    
    error_log("DRAWERS DEBUG: Inside dashboard conditions block - will check for custom dashboards");
// If this is treeview, lesson_modules, or lesson_view page, skip dashboard logic but allow normal layout
if ($is_treeview || $is_lesson_modules || $is_lesson_view) {
    error_log("DRAWERS DEBUG: Treeview/custom page detected. Skipping dashboard logic but allowing normal layout rendering.");
    error_log("DRAWERS DEBUG: URL path = " . $PAGE->url->get_path());
    
    // Skip to normal layout rendering at the end
    // Don't return early - let it fall through to the normal layout code
    $skip_dashboard_logic = true;
} else {
    $skip_dashboard_logic = false;
}

if (!$skip_dashboard_logic && (($PAGE->pagelayout == 'mydashboard' && $PAGE->pagetype == 'my-index') || 
    ($PAGE->pagelayout == 'mycourses' && $PAGE->pagetype == 'my-index') ||
    $is_custom_mycourses || $is_custom_lessons || $is_elementary_lessons || $is_elementary_activities)) {
    // Check if user is admin first
    $isadmin = is_siteadmin($USER) || has_capability('moodle/site:config', context_system::instance(), $USER);
    
    if ($isadmin) {
        // Show admin dashboard
        $templatecontext['custom_dashboard'] = true;
        $templatecontext['dashboard_type'] = 'admin';
        $templatecontext['admin_dashboard'] = true;
        $templatecontext['admin_stats'] = theme_remui_kids_get_admin_dashboard_stats();
        $templatecontext['admin_user_stats'] = theme_remui_kids_get_admin_user_stats();
        $templatecontext['admin_course_stats'] = theme_remui_kids_get_admin_course_stats();
        $templatecontext['admin_course_categories'] = theme_remui_kids_get_admin_course_categories();
        $templatecontext['student_enrollments'] = theme_remui_kids_get_recent_student_enrollments();
        $templatecontext['admin_student_activity_stats'] = theme_remui_kids_get_admin_student_activity_stats();
        $templatecontext['admin_recent_activity'] = theme_remui_kids_get_admin_recent_activity();
        
        // Must be called before rendering the template.
        require_once($CFG->dirroot . '/theme/remui/layout/common_end.php');
        
        // Render our custom admin dashboard template
        echo $OUTPUT->render_from_template('theme_remui_kids/admin_dashboard', $templatecontext);
        return; // Exit early to prevent normal rendering
    }
    
    // Check if user is a school manager/company manager first
    $companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
    $is_school_manager = false;
    
    if ($companymanagerrole) {
        $context = context_system::instance();
        $is_school_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
    }
    
    if ($is_school_manager) {
        // Show school manager dashboard with sidebar
        $templatecontext['custom_dashboard'] = true;
        $templatecontext['dashboard_type'] = 'school_manager';
        $templatecontext['school_manager_dashboard'] = true;
        
        // Get school/company information for the current user
        $company_info = null;
        if ($DB->get_manager()->table_exists('company') && $DB->get_manager()->table_exists('company_users')) {
            $company_info = $DB->get_record_sql(
                "SELECT c.*, u.firstname, u.lastname, u.email 
                 FROM {company} c 
                 JOIN {company_users} cu ON c.id = cu.companyid 
                 JOIN {user} u ON cu.userid = u.id 
                 WHERE cu.userid = ? AND cu.managertype = 1",
                [$USER->id]
            );
        }
        
        // Get company logo if exists
        if ($company_info && $DB->get_manager()->table_exists('company_logo')) {
            $company_logo = $DB->get_record('company_logo', ['companyid' => $company_info->id]);
            if ($company_logo) {
                $company_info->logo_filename = $company_logo->filename;
                $company_info->logo_filepath = $CFG->dataroot . '/company/' . $company_info->id . '/' . $company_logo->filename;
            }
        }
        
        // Get dashboard statistics for the specific school/company
        $total_teachers = 0;
        $editing_teachers = 0;
        $enrolled_teachers = 0;
        $total_students = 0;
        $total_courses = 0;
        $active_enrollments = 0;
        
        if ($company_info && $DB->get_manager()->table_exists('company_users')) {
            $company_id = $company_info->id;
            error_log("Found company: {$company_info->name} (ID: {$company_id})");
        } else {
            error_log("No company found for user {$USER->id} or company_users table doesn't exist");
            // Fallback: try to get basic counts without company filtering
            if ($DB->get_manager()->table_exists('company_users')) {
                // Use educator field if company_users table exists
                $total_teachers = $DB->count_records_sql(
                    "SELECT COUNT(DISTINCT u.id) 
                     FROM {user} u 
                     JOIN {company_users} cu ON u.id = cu.userid 
                     WHERE cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0"
                );
            } else {
                // Fallback to role-based counting if company_users doesn't exist
                $total_teachers = $DB->count_records_sql(
                    "SELECT COUNT(DISTINCT u.id) 
                     FROM {user} u 
                     JOIN {role_assignments} ra ON u.id = ra.userid 
                     JOIN {role} r ON ra.roleid = r.id 
                     WHERE r.shortname IN ('teacher', 'editingteacher', 'coursecreator', 'manager') AND u.deleted = 0"
                );
            }
            
            $total_courses = $DB->count_records('course', ['visible' => 1]);
            
            $active_enrollments = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT ue.id) 
                 FROM {user_enrolments} ue 
                 JOIN {enrol} e ON ue.enrolid = e.id 
                 WHERE ue.status = 0 AND e.status = 0"
            );
        }
        
        if ($company_info && $DB->get_manager()->table_exists('company_users')) {
            $company_id = $company_info->id;
            
            // ULTRA-STRICT teacher count - Only count teachers with roles that actually belong to this school
            $total_teachers = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT u.id) 
                 FROM {user} u
                 INNER JOIN {company_users} cu ON u.id = cu.userid AND cu.companyid = ? AND cu.managertype = 0
                 INNER JOIN {role_assignments} ra ON u.id = ra.userid
                 INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname IN ('teacher', 'editingteacher', 'coursecreator')
                 WHERE u.deleted = 0",
                [$company_id]
            );
            
            error_log("Dashboard (drawers.php) ULTRA-STRICT: Found " . $total_teachers . " teachers for company ID: " . $company_id);
            
            // Count editing teachers specifically in this company
            $editing_teachers = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT u.id) 
                 FROM {user} u 
                 JOIN {company_users} cu ON u.id = cu.userid 
                 JOIN {role_assignments} ra ON u.id = ra.userid 
                 JOIN {role} r ON ra.roleid = r.id 
                 WHERE cu.companyid = ? AND cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0 
                 AND r.shortname = 'editingteacher'",
                [$company_id]
            );
            
            // Count regular teachers (non-editing teachers) in this company
            $regular_teachers = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT u.id) 
                 FROM {user} u 
                 JOIN {company_users} cu ON u.id = cu.userid 
                 JOIN {role_assignments} ra ON u.id = ra.userid 
                 JOIN {role} r ON ra.roleid = r.id 
                 WHERE cu.companyid = ? AND cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0 
                 AND r.shortname = 'teacher'",
                [$company_id]
            );
            
            // Count enrolled/active teachers - try multiple approaches
            $enrolled_teachers = 0;
            
            // Approach 1: Educators who have teaching roles in company courses
            $teachers_with_roles = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT u.id) 
                 FROM {user} u 
                 JOIN {company_users} cu ON u.id = cu.userid 
                 JOIN {role_assignments} ra ON u.id = ra.userid 
                 JOIN {role} r ON ra.roleid = r.id 
                 JOIN {context} ctx ON ra.contextid = ctx.id 
                 JOIN {course} c ON ctx.instanceid = c.id
                 WHERE cu.companyid = ? AND cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0 
                 AND ctx.contextlevel = ? AND c.visible = 1
                 AND r.shortname IN ('teacher', 'editingteacher', 'coursecreator')",
                [$company_id, CONTEXT_COURSE]
            );
            
            // Approach 2: Educators enrolled as students in company courses
            $teachers_enrolled_as_students = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT u.id) 
                 FROM {user} u 
                 JOIN {company_users} cu ON u.id = cu.userid 
                 JOIN {user_enrolments} ue ON u.id = ue.userid 
                 JOIN {enrol} e ON ue.enrolid = e.id 
                 JOIN {course} c ON e.courseid = c.id
                 WHERE cu.companyid = ? AND cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0 
                 AND ue.status = 0 AND e.status = 0 AND c.visible = 1",
                [$company_id]
            );
            
            // Approach 3: Educators in company courses (if company_course table exists)
            $teachers_in_company_courses = 0;
            if ($DB->get_manager()->table_exists('company_course')) {
                $teachers_in_company_courses = $DB->count_records_sql(
                    "SELECT COUNT(DISTINCT u.id) 
                     FROM {user} u 
                     JOIN {company_users} cu ON u.id = cu.userid 
                     JOIN {user_enrolments} ue ON u.id = ue.userid 
                     JOIN {enrol} e ON ue.enrolid = e.id 
                     JOIN {course} c ON e.courseid = c.id
                     JOIN {company_course} cc ON c.id = cc.courseid
                     WHERE cu.companyid = ? AND cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0 
                     AND ue.status = 0 AND e.status = 0 AND c.visible = 1 AND cc.companyid = ?",
                    [$company_id, $company_id]
                );
            }
            
            // Use the highest count from all approaches
            $enrolled_teachers = max($teachers_with_roles, $teachers_enrolled_as_students, $teachers_in_company_courses);
            
            // Count students in this company using the SAME logic as student_management.php
            $students = [];
            try {
                // First try the IOMAD approach (company_users table exists) - SAME AS STUDENT MANAGEMENT
                if ($DB->get_manager()->table_exists('company_users')) {
                    // Primary query: Students in company_users with student role
                    $students = $DB->get_records_sql(
                        "SELECT u.id,
                                u.firstname,
                                u.lastname,
                                u.email,
                                u.phone1,
                                u.username,
                                u.suspended,
                                u.lastaccess,
                                cu.educator,
                                GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles,
                                uifd.data AS grade_level
                           FROM {user} u
                           INNER JOIN {company_users} cu ON cu.userid = u.id AND cu.companyid = ?
                           INNER JOIN {role_assignments} ra ON ra.userid = u.id
                           INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'student'
                           LEFT JOIN {user_info_data} uifd ON uifd.userid = u.id
                           LEFT JOIN {user_info_field} uiff ON uiff.id = uifd.fieldid AND uiff.shortname = 'gradelevel'
                          WHERE u.deleted = 0
                        GROUP BY u.id, u.firstname, u.lastname, u.email, u.phone1, u.username, u.suspended, u.lastaccess, cu.educator, uifd.data",
                        [$company_id]
                    );
                    error_log("Dashboard (drawers.php): Found " . count($students) . " students using IOMAD approach for company ID: " . $company_id);
                    
                    // If no students found, try alternative approach: Students in company_users (any role)
                    if (empty($students)) {
                        error_log("Dashboard (drawers.php): No students found with student role, trying alternative query...");
                        $alternative_students = $DB->get_records_sql(
                            "SELECT u.id,
                                    u.firstname,
                                    u.lastname,
                                    u.email,
                                    u.phone1,
                                    u.username,
                                    u.suspended,
                                    u.lastaccess,
                                    cu.educator,
                                    'student' as roles,
                                    uifd.data AS grade_level
                               FROM {user} u
                               INNER JOIN {company_users} cu ON cu.userid = u.id AND cu.companyid = ?
                               LEFT JOIN {user_info_data} uifd ON uifd.userid = u.id
                               LEFT JOIN {user_info_field} uiff ON uiff.id = uifd.fieldid AND uiff.shortname = 'gradelevel'
                              WHERE u.deleted = 0 AND cu.educator = 0
                            GROUP BY u.id, u.firstname, u.lastname, u.email, u.phone1, u.username, u.suspended, u.lastaccess, cu.educator, uifd.data",
                            [$company_id]
                        );
                        
                        if (!empty($alternative_students)) {
                            error_log("Dashboard (drawers.php): Found " . count($alternative_students) . " students using alternative approach (company_users only)");
                            $students = $alternative_students;
                        }
                    }
                } else {
                    // Fallback: Get all users with student role (no company association)
                    $students = $DB->get_records_sql(
                        "SELECT u.id,
                                u.firstname,
                                u.lastname,
                                u.email,
                                u.phone1,
                                u.username,
                                u.suspended,
                                u.lastaccess,
                                '0' as educator,
                                GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles,
                                uifd.data AS grade_level
                           FROM {user} u
                           INNER JOIN {role_assignments} ra ON ra.userid = u.id
                           INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'student'
                           LEFT JOIN {user_info_data} uifd ON uifd.userid = u.id
                           LEFT JOIN {user_info_field} uiff ON uiff.id = uifd.fieldid AND uiff.shortname = 'gradelevel'
                          WHERE u.deleted = 0
                        GROUP BY u.id, u.firstname, u.lastname, u.email, u.phone1, u.username, u.suspended, u.lastaccess, uifd.data",
                        []
                    );
                    error_log("Dashboard (drawers.php): Found " . count($students) . " students using fallback approach (no company association)");
                }
                
                // Count the students array (same as student_management.php)
                $total_students = count($students);
                
            } catch (Exception $e) {
                error_log("Dashboard (drawers.php): Error getting students: " . $e->getMessage());
                $students = [];
                $total_students = 0;
            }
            
            // Count ONLY courses explicitly assigned to this company (NOT courses available to all schools)
            $total_courses = 0;
            
            if ($DB->get_manager()->table_exists('company_course')) {
                $total_courses = $DB->count_records_sql(
                    "SELECT COUNT(DISTINCT c.id) 
                     FROM {course} c
                     INNER JOIN {company_course} comp_c ON c.id = comp_c.courseid
                     WHERE c.visible = 1 
                     AND c.id > 1 
                     AND comp_c.companyid = ?",
                    [$company_id]
                );
                error_log("Dashboard (drawers.php): Found " . $total_courses . " courses explicitly assigned to company ID: " . $company_id);
            } else {
                // Fallback: count all visible courses if company_course table doesn't exist
                $total_courses = $DB->count_records_sql(
                    "SELECT COUNT(*) FROM {course} WHERE visible = 1 AND id > 1"
                );
                error_log("Dashboard (drawers.php): Company_course table not found, counting all visible courses: " . $total_courses);
            }
            
            // Count active enrollments (students enrolled in company courses - ONLY explicitly assigned courses)
            $active_enrollments = 0;
            
            if ($DB->get_manager()->table_exists('company_course')) {
                $active_enrollments = $DB->count_records_sql(
                    "SELECT COUNT(DISTINCT ue.id) 
                     FROM {user_enrolments} ue 
                     JOIN {enrol} e ON ue.enrolid = e.id 
                     JOIN {course} c ON e.courseid = c.id 
                     INNER JOIN {company_course} cc ON c.id = cc.courseid 
                     JOIN {user} u ON ue.userid = u.id
                     JOIN {company_users} cu ON u.id = cu.userid
                     WHERE cc.companyid = ? AND cu.companyid = ? AND ue.status = 0 AND e.status = 0 AND u.deleted = 0",
                    [$company_id, $company_id]
                );
                error_log("Dashboard (drawers.php): Found " . $active_enrollments . " active enrollments for company ID: " . $company_id);
            } else {
                // Fallback: count all active enrollments if company_course table doesn't exist
                $active_enrollments = $DB->count_records_sql(
                    "SELECT COUNT(DISTINCT ue.id) 
                     FROM {user_enrolments} ue 
                     JOIN {enrol} e ON ue.enrolid = e.id 
                     JOIN {course} c ON e.courseid = c.id 
                     WHERE ue.status = 0 AND e.status = 0 AND c.visible = 1",
                    []
                );
                error_log("Dashboard (drawers.php): Company_course table not found, counting all active enrollments: " . $active_enrollments);
            }
        }
        
        // Log the statistics for debugging
        error_log("School Manager Dashboard Stats for User {$USER->id}:");
        error_log("- Company: " . ($company_info ? $company_info->name : 'No company found'));
        error_log("- Company ID: " . ($company_info ? $company_info->id : 'N/A'));
        error_log("- Total Teachers (Final Count): {$total_teachers}");
        if (isset($total_teachers_alternative)) {
            error_log("- Alternative Teacher Count: {$total_teachers_alternative}");
        }
        error_log("- Editing Teachers: {$editing_teachers}");
        error_log("- Regular Teachers: {$regular_teachers}");
        error_log("- Enrolled Teachers: {$enrolled_teachers}");
        error_log("- Total Courses: {$total_courses}");
        error_log("- Active Enrollments: {$active_enrollments}");
        
        // Additional debugging: Check if there are any educators in the system
        if ($company_info) {
            $all_educators = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT u.id) 
                 FROM {user} u 
                 JOIN {company_users} cu ON u.id = cu.userid 
                 WHERE cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0"
            );
            error_log("- Total Educators in System: {$all_educators}");
            
            $company_educators = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT u.id) 
                 FROM {user} u 
                 JOIN {company_users} cu ON u.id = cu.userid 
                 WHERE cu.companyid = ? AND cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0",
                [$company_info->id]
            );
            error_log("- Educators in Company {$company_info->id}: {$company_educators}");
            
            // Debug enrolled teachers specifically
            error_log("- Educators with Teaching Roles in Courses: {$teachers_with_roles}");
            error_log("- Educators Enrolled as Students: {$teachers_enrolled_as_students}");
            error_log("- Educators in Company Courses: {$teachers_in_company_courses}");
            
            // Debug students specifically
            error_log("- Total Students Found: {$total_students}");
            
            // Debug course count specifically
            error_log("- Company Assigned Courses: {$company_assigned_courses}");
            error_log("- Courses with Company Users: {$courses_with_company_users}");
            error_log("- All Visible Courses: {$all_visible_courses}");
            error_log("- Final Total Courses: {$total_courses}");
            
            // Debug active enrollments specifically
            error_log("- Enrollments in Company Courses: {$enrollments_in_company_courses}");
            error_log("- Company User Enrollments: {$company_user_enrollments}");
            error_log("- All Active Enrollments: {$all_active_enrollments}");
            error_log("- Final Active Enrollments: {$active_enrollments}");
        }
        
        // Prepare template data for school manager
        $templatecontext['company_name'] = $company_info ? $company_info->name : 'School Dashboard';
        $templatecontext['company_info'] = $company_info;
        $templatecontext['company_logo_url'] = $company_info && isset($company_info->logo_filename) 
            ? $CFG->wwwroot . '/theme/remui_kids/get_company_logo.php?id=' . $company_info->id 
            : null;
        $templatecontext['has_logo'] = $company_info && isset($company_info->logo_filename);
        $templatecontext['total_teachers'] = $total_teachers;
        $templatecontext['editing_teachers'] = $editing_teachers;
        $templatecontext['regular_teachers'] = $regular_teachers;
        $templatecontext['enrolled_teachers'] = $enrolled_teachers;
        $templatecontext['total_students'] = $total_students;
        $templatecontext['total_courses'] = $total_courses;
        $templatecontext['active_enrollments'] = $active_enrollments;
        $templatecontext['user_info'] = [
            'fullname' => fullname($USER),
            'email' => $USER->email,
            'id' => $USER->id
        ];
        $templatecontext['config'] = [
            'wwwroot' => $CFG->wwwroot
        ];
        $templatecontext['timestamp'] = time();
        $templatecontext['dashboard_active'] = true;
        $templatecontext['sesskey'] = sesskey();
        
        // Set the template context for normal rendering
        $PAGE->set_context(context_system::instance());
        $PAGE->set_pagelayout('mydashboard');
        
        // Set a flag to indicate this is a school manager dashboard
        $templatecontext['is_school_manager_dashboard'] = true;
        
        // Must be called before rendering the template.
        require_once($CFG->dirroot . '/theme/remui/layout/common_end.php');
        
        // Render school manager dashboard with sidebar
        echo $OUTPUT->render_from_template('theme_remui_kids/school_manager_dashboard', $templatecontext);
        return; // Exit early to prevent normal rendering
    }
    
    // Check if user is a teacher (editingteacher, teacher, or has teacher capabilities)
    $isteacher = false;
    $context = context_system::instance();
    
    error_log("TEACHER DEBUG: Checking if user {$USER->id} is a teacher...");
    
    // Check for teacher roles in any course context
    $teacherroles = $DB->get_records_sql(
        "SELECT DISTINCT r.shortname 
         FROM {role} r 
         JOIN {role_assignments} ra ON r.id = ra.roleid 
         JOIN {context} ctx ON ra.contextid = ctx.id 
         WHERE ra.userid = ? 
         AND ctx.contextlevel = ? 
         AND r.shortname IN ('editingteacher', 'teacher')",
        [$USER->id, CONTEXT_COURSE]
    );
    
    error_log("TEACHER DEBUG: Found " . count($teacherroles) . " teacher role assignments");
    
    if (!empty($teacherroles)) {
        $isteacher = true;
        error_log("TEACHER DEBUG: User IS a teacher");
    }
    
    // Also check for teacher capabilities in system context
    if (!$isteacher && (has_capability('moodle/course:create', $context, $USER) || 
                       has_capability('moodle/course:manageactivities', $context, $USER))) {
        $isteacher = true;
    }
    
    if ($isteacher) {
        error_log("TEACHER DEBUG: Entering teacher dashboard block...");
        // Show teacher dashboard
        $templatecontext['custom_dashboard'] = true;
        $templatecontext['dashboard_type'] = 'teacher';
        $templatecontext['teacher_dashboard'] = true;
        $templatecontext['teacher_stats'] = theme_remui_kids_get_teacher_dashboard_stats();
        $templatecontext['teacher_courses'] = theme_remui_kids_get_teacher_courses();
        $templatecontext['teacher_students'] = theme_remui_kids_get_teacher_students();
        
        // New Advanced Analytics - Replace Recent Students and Recent Assignments
        $templatecontext['class_performance'] = theme_remui_kids_get_class_performance_overview();
        $templatecontext['student_insights'] = theme_remui_kids_get_student_insights();
        $templatecontext['assignment_analytics'] = theme_remui_kids_get_assignment_analytics();
        
        // Top Courses (real data, with mock fallback for layout preview)
        $templatecontext['top_courses'] = theme_remui_kids_get_top_courses_by_enrollment(5);
        if (empty($templatecontext['top_courses'])) {
            error_log("No top courses found - user may not be a teacher in any courses");
            // No mock data - template will show "No courses available" message
        } else {
            error_log("Loaded " . count($templatecontext['top_courses']) . " top courses with real data");
        }
        
        // Real data sections - Recent Student Activity and Course Overview
        $templatecontext['recent_student_activity'] = theme_remui_kids_get_recent_student_activity();
        if (empty($templatecontext['recent_student_activity'])) {
            error_log("No recent student activity found in the last 7 days");
            // No mock data - template will show "No recent activity" message
        } else {
            error_log("Loaded " . count($templatecontext['recent_student_activity']) . " recent activities");
        }

        // Recent Users (Students) with activity data
        $templatecontext['recent_users'] = theme_remui_kids_get_recent_users(10);
        if (empty($templatecontext['recent_users'])) {
            error_log("No recent users found in the last 7 days");
        } else {
            error_log("Loaded " . count($templatecontext['recent_users']) . " recent users");
        }

        // Student Questions System - Integrated with Moodle messaging and forums
        $integrated_questions = theme_remui_kids_get_student_questions_integrated($USER->id);
        
        if (!empty($integrated_questions)) {
            // Use real data from Moodle messaging and forums
            $templatecontext['student_questions'] = $integrated_questions;
            error_log("Loaded " . count($integrated_questions) . " integrated questions from Moodle systems");
        } else {
            // Fallback to mock data if no real questions found
            $templatecontext['student_questions'] = [
            [
                'id' => 1,
                'title' => 'What wrong in this code',
                'content' => 'I am getting an error when trying to run this JavaScript function. Can someone help me understand what is wrong?',
                'student_name' => 'Zaki',
                'grade' => 'Grade 9',
                'course' => 'Mathematics',
                'date' => '14 Apr 2025',
                'status' => 'MENTOR REPLIED',
                'status_class' => 'mentor-replied',
                'upvotes' => 0,
                'replies' => 1
            ],
            [
                'id' => 2,
                'title' => 'What wrong in this code',
                'content' => 'I have been working on this problem for hours but cannot figure out the solution. Please help!',
                'student_name' => 'Zaki',
                'grade' => 'Grade 10',
                'course' => 'Science',
                'date' => '28 Mar 2025',
                'status' => 'MENTOR REPLIED',
                'status_class' => 'mentor-replied',
                'upvotes' => 0,
                'replies' => 1
            ],
            [
                'id' => 3,
                'title' => 'What wrong in this code',
                'content' => 'This is a follow-up question to my previous post. I still need help with the same issue.',
                'student_name' => 'Zaki',
                'grade' => 'Grade 11',
                'course' => 'English',
                'date' => '28 Mar 2025',
                'status' => 'MENTOR REPLIED',
                'status_class' => 'mentor-replied',
                'upvotes' => 0,
                'replies' => 1
            ],
            [
                'id' => 4,
                'title' => 'Some tests are not getting passed.',
                'content' => 'I have written several test cases but some of them are failing. Can you help me debug this issue?',
                'student_name' => 'Sujith',
                'grade' => 'Grade 12',
                'course' => 'Mathematics',
                'date' => '19 Sep 2024',
                'status' => 'Clarified',
                'status_class' => 'clarified',
                'upvotes' => 1,
                'replies' => 1
            ],
            [
                'id' => 5,
                'title' => 'CheckBox',
                'content' => 'I need help with implementing a checkbox functionality in my web application.',
                'student_name' => 'Daveed',
                'grade' => 'Grade 9',
                'course' => 'Science',
                'date' => '16 Dec 2023',
                'status' => 'MENTOR REPLIED',
                'status_class' => 'mentor-replied',
                'upvotes' => 1,
                'replies' => 3
            ],
            [
                'id' => 6,
                'title' => 'How to solve quadratic equations?',
                'content' => 'I am struggling with the quadratic formula. Can someone explain it step by step?',
                'student_name' => 'Emma Wilson',
                'grade' => 'Grade 10',
                'course' => 'Mathematics',
                'date' => '2 days ago',
                'status' => 'Pending',
                'status_class' => 'pending',
                'upvotes' => 0,
                'replies' => 0
            ],
            [
                'id' => 7,
                'title' => 'Physics lab experiment help',
                'content' => 'I need assistance with the pendulum experiment. The results are not matching the expected values.',
                'student_name' => 'Ryan Chen',
                'grade' => 'Grade 11',
                'course' => 'Science',
                'date' => '1 day ago',
                'status' => 'MENTOR REPLIED',
                'status_class' => 'mentor-replied',
                'upvotes' => 2,
                'replies' => 1
            ],
            [
                'id' => 8,
                'title' => 'Essay writing structure',
                'content' => 'Can someone help me understand the proper structure for a persuasive essay?',
                'student_name' => 'Sophia Martinez',
                'grade' => 'Grade 12',
                'course' => 'English',
                'date' => '3 days ago',
                'status' => 'Clarified',
                'status_class' => 'clarified',
                'upvotes' => 1,
                'replies' => 2
            ]
            ];
        }

        $templatecontext['course_overview'] = theme_remui_kids_get_course_overview();
        if (empty($templatecontext['course_overview'])) {
            error_log("No courses found for overview");
            $templatecontext['course_overview'] = [
                ['id' => 0, 'name' => 'No courses yet', 'shortname' => '-', 'student_count' => 0, 
                 'activity_count' => 0, 'assignment_count' => 0, 'quiz_count' => 0, 'url' => '#']
            ];
        } else {
            error_log("Loaded " . count($templatecontext['course_overview']) . " courses for overview");
        }
        
        // Additional real data for teacher dashboard
        $templatecontext['teaching_progress'] = theme_remui_kids_get_teaching_progress_data();
        if (empty($templatecontext['teaching_progress']) || !isset($templatecontext['teaching_progress']['progress_percentage'])) {
            $templatecontext['teaching_progress'] = [
                'progress_percentage' => 68,
                'progress_label' => '34 of 50 activities completed'
            ];
        }
        $templatecontext['student_feedback'] = theme_remui_kids_get_student_feedback_data();
        $templatecontext['recent_feedback'] = theme_remui_kids_get_recent_feedback_data();
        if (empty($templatecontext['recent_feedback'])) {
            $templatecontext['recent_feedback'] = [
                ['student_name' => 'John Smith', 'date' => '2 days ago', 'grade_percent' => 95, 'item_name' => 'Quiz 1', 'course_name' => 'Mathematics 101'],
                ['student_name' => 'Sarah Johnson', 'date' => '3 days ago', 'grade_percent' => 82, 'item_name' => 'Assignment 1', 'course_name' => 'Science Basics'],
                ['student_name' => 'Mike Davis', 'date' => '5 days ago', 'grade_percent' => 76, 'item_name' => 'Midterm', 'course_name' => 'English Grammar']
            ];
        }

        // Assignments mock fallback
        if (empty($templatecontext['teacher_assignments'])) {
            $templatecontext['teacher_assignments'] = [
                ['id' => 0, 'name' => 'Essay: My Summer', 'course_name' => 'English Grammar', 'course_id' => 0, 'due_date' => 'Nov 20, 2025', 'submission_count' => 12, 'graded_count' => 5, 'status' => 'pending', 'url' => '#'],
                ['id' => 0, 'name' => 'Lab Report #2', 'course_name' => 'Science Basics', 'course_id' => 0, 'due_date' => 'Nov 18, 2025', 'submission_count' => 18, 'graded_count' => 10, 'status' => 'due_soon', 'url' => '#'],
                ['id' => 0, 'name' => 'Unit Test', 'course_name' => 'Mathematics 101', 'course_id' => 0, 'due_date' => 'Nov 10, 2025', 'submission_count' => 22, 'graded_count' => 22, 'status' => 'overdue', 'url' => '#']
            ];
        }

        // Calendar Events (REAL Moodle data ONLY - NO mock fallback)
        $templatecontext['calendar_events'] = theme_remui_kids_get_teacher_calendar();
        
        if (empty($templatecontext['calendar_events'])) {
            error_log("No calendar events found in Moodle database");
        } else {
            error_log("Loaded " . count($templatecontext['calendar_events']) . " real calendar events from Moodle");
        }

        // Grades overview fallback
        if (empty($templatecontext['student_feedback']) || !isset($templatecontext['student_feedback']['average_percent'])) {
            $templatecontext['student_feedback'] = [
                'average_percent' => 84,
                'total_graded' => 120,
                'distribution' => [
                    '80_100' => 50, '60_79' => 40, '40_59' => 18, '20_39' => 8, '0_19' => 4,
                    '80_100_percent' => 42, '60_79_percent' => 33, '40_59_percent' => 15, '20_39_percent' => 7, '0_19_percent' => 3
                ]
            ];
        }
        
        // Must be called before rendering the template.
        require_once($CFG->dirroot . '/theme/remui/layout/common_end.php');
        
        error_log("TEACHER DEBUG: About to render teacher_dashboard.mustache template");
        
        // Render our custom teacher dashboard template
        echo $OUTPUT->render_from_template('theme_remui_kids/teacher_dashboard', $templatecontext);
        
        error_log("TEACHER DEBUG: Teacher dashboard template rendered successfully");
        return; // Exit early to prevent normal rendering
    }
    
    // Get user's cohort information for non-admin users
    $usercohorts = $DB->get_records_sql(
        "SELECT c.name, c.id 
         FROM {cohort} c 
         JOIN {cohort_members} cm ON c.id = cm.cohortid 
         WHERE cm.userid = ?",
        [$USER->id]
    );

    $usercohortname = '';
    $usercohortid = 0;

    if (!empty($usercohorts)) {
        // Get the first cohort (assuming user is in one main cohort)
        $cohort = reset($usercohorts);
        $usercohortname = $cohort->name;
        $usercohortid = $cohort->id;
    }

    // Determine which dashboard layout to show based on cohort
    $dashboardtype = 'default'; // Default dashboard

    if (!empty($usercohortname)) {
        // Check for Grade 8-12 (High School) - Check this first to avoid conflicts
        if (preg_match('/grade\s*(?:1[0-2]|[8-9])/i', $usercohortname)) {
            $dashboardtype = 'highschool';
        }
        // Check for Grade 4-7 (Middle)
        elseif (preg_match('/grade\s*[4-7]/i', $usercohortname)) {
            $dashboardtype = 'middle';
        }
        // Check for Grade 1-3 (Elementary) - Check this last
        elseif (preg_match('/grade\s*[1-3]/i', $usercohortname)) {
            $dashboardtype = 'elementary';
        }
    }

    // Add custom dashboard data to template context
    $templatecontext['custom_dashboard'] = true;
    $templatecontext['dashboard_type'] = $dashboardtype;
    $templatecontext['user_cohort_name'] = $usercohortname;
    $templatecontext['user_cohort_id'] = $usercohortid;
    $templatecontext['student_name'] = $USER->firstname;
    $templatecontext['hello_message'] = "Hello " . $USER->firstname . "!";
    
    // Set My Courses URL based on dashboard type
    if ($dashboardtype === 'highschool') {
        $templatecontext['mycoursesurl'] = (new moodle_url('/theme/remui_kids/highschool_courses.php'))->out();
        $templatecontext['assignmentsurl'] = (new moodle_url('/theme/remui_kids/highschool_assignments.php'))->out();
        $templatecontext['profileurl'] = (new moodle_url('/theme/remui_kids/highschool_profile.php'))->out();
        $templatecontext['messagesurl'] = (new moodle_url('/theme/remui_kids/highschool_messages.php'))->out();
        $templatecontext['gradesurl'] = (new moodle_url('/theme/remui_kids/highschool_grades.php'))->out();
        $templatecontext['calendarurl'] = (new moodle_url('/theme/remui_kids/highschool_calendar.php'))->out();
        error_log("DRAWERS DEBUG: High School - Setting profileurl = " . $templatecontext['profileurl']);
    } else {
        $templatecontext['mycoursesurl'] = (new moodle_url('/theme/remui_kids/moodle_mycourses.php'))->out();
        $templatecontext['assignmentsurl'] = (new moodle_url('/mod/assign/index.php'))->out();
        // Elementary students (Grades 1-3) - Use custom profile page
        // Non-elementary students will be redirected by the page itself
        $templatecontext['profileurl'] = (new moodle_url('/theme/remui_kids/elementary_profile.php'))->out();                // Set lessons URL based on dashboard type
        if ($dashboardtype === 'elementary') {
            $templatecontext['lessonsurl'] = (new moodle_url('/theme/remui_kids/elementary_lessons.php'))->out();
            $templatecontext['activitiesurl'] = (new moodle_url('/theme/remui_kids/elementary_activities.php'))->out();
            $templatecontext['myreportsurl'] = (new moodle_url('/theme/remui_kids/elementary_myreports.php'))->out();
        } else {
            $templatecontext['lessonsurl'] = (new moodle_url('/theme/remui_kids/lessons.php'))->out();
            $templatecontext['activitiesurl'] = (new moodle_url('/mod/quiz/index.php'))->out();
        }
        $templatecontext['messagesurl'] = (new moodle_url('/message/index.php'))->out();
        $templatecontext['gradesurl'] = (new moodle_url('/grade/report/overview/index.php'))->out();
        
        // Add custom URLs for middle school students (Grade 4-7, including Grade 5)
        if ($dashboardtype === 'middle') {
            $templatecontext['achievementsurl'] = (new moodle_url('/theme/remui_kids/achievements.php'))->out();
            $templatecontext['competenciesurl'] = (new moodle_url('/theme/remui_kids/competencies.php'))->out();
            $templatecontext['gradesurl'] = (new moodle_url('/theme/remui_kids/grades.php'))->out();
            $templatecontext['badgesurl'] = (new moodle_url('/theme/remui_kids/badges.php'))->out();
        } else {
            // Elementary students (Grades 1-3) - Use custom achievements page
            // Non-elementary students will be redirected by the page itself
            $templatecontext['achievementsurl'] = (new moodle_url('/theme/remui_kids/elementary_achievements.php'))->out();
            $templatecontext['competenciesurl'] = (new moodle_url('/theme/remui_kids/elementary_competencies.php'))->out();
        }
    }
    
    // Global Scratch Emulator URL for all dashboards
    $templatecontext['scratchemulatorurl'] = (new moodle_url('/theme/remui_kids/scratch_emulator.php'))->out();
    
    // Set treeview URL based on dashboard type (elementary gets dedicated page)
    if ($dashboardtype === 'elementary') {
        $templatecontext['treeviewurl'] = $CFG->wwwroot . '/theme/remui_kids/elementary_treeview.php';
        $templatecontext['scheduleurl'] = (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out();
    } else {
        $templatecontext['treeviewurl'] = $CFG->wwwroot . '/theme/remui_kids/treeview.php';
        $templatecontext['scheduleurl'] = (new moodle_url('/theme/remui_kids/schedule.php'))->out();
    }
    error_log("DRAWERS DEBUG: Setting treeviewurl = " . $templatecontext['treeviewurl']);
    $templatecontext['calendarurl'] = (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out();
    $templatecontext['dashboardurl'] = (new moodle_url('/my/'))->out();
    $templatecontext['communityurl'] = (new moodle_url('/theme/remui_kids/highschool_community.php'))->out();
    $templatecontext['scratchurl'] = (new moodle_url('/mod/lti/view.php', ['id' => 2]))->out(); // Adjust ID as needed
    $templatecontext['logouturl'] = (new moodle_url('/login/logout.php', ['sesskey' => sesskey()]))->out();
    // Only set profileurl here if it hasn't been set yet (for non-highschool students)
    if (!isset($templatecontext['profileurl'])) {
        $templatecontext['profileurl'] = (new moodle_url('/theme/remui_kids/elementary_profile.php'))->out();
        error_log("DRAWERS DEBUG: Setting default profileurl (elementary) = " . $templatecontext['profileurl']);
    } else {
        error_log("DRAWERS DEBUG: Profileurl already set, keeping it as = " . $templatecontext['profileurl']);
    }
    $templatecontext['settingsurl'] = (new moodle_url('/user/preferences.php'))->out();
    $templatecontext['wwwroot'] = $CFG->wwwroot;
    $templatecontext['codeeditorurl'] = (new moodle_url('/theme/remui_kids/code_editor_simple.php'))->out();
    $templatecontext['ebooksurl'] = (new moodle_url('/theme/remui_kids/ebooks.php'))->out();
    $templatecontext['askteacherurl'] = (new moodle_url('/theme/remui_kids/ask_teacher.php'))->out();
    
    // Add custom body class for dashboard styling
    $templatecontext['bodyattributes'] = 'class="custom-dashboard-page has-student-sidebar"';
    
    // Ensure parent theme navigation context is properly set up
    $templatecontext['navlayout'] = \theme_remui\toolbox::get_setting('header-primary-layout-desktop');
    $templatecontext['applylatestuserpref'] = apply_latest_user_pref();
    
    // Set up drawer preferences for parent theme navigation
    user_preference_allow_ajax_update('drawer-open-nav', PARAM_ALPHA);
    user_preference_allow_ajax_update('drawer-open-index', PARAM_BOOL);
    user_preference_allow_ajax_update('drawer-open-block', PARAM_BOOL);
    
    $navdraweropen = (get_user_preferences('drawer-open-nav', true) == true);
    $templatecontext['navdraweropen'] = $navdraweropen;
    
    // Add parent theme navigation context
    $templatecontext['applylatestdrawerjs'] = (get_moodle_release_version_branch() > '402');
    
    // Ensure parent theme navigation JavaScript is loaded
    $PAGE->requires->data_for_js('applylatestuserpref', $templatecontext['applylatestuserpref']);
    
    // Set individual dashboard type flags for Mustache template
    $templatecontext['elementary'] = ($dashboardtype === 'elementary');
    $templatecontext['middle'] = ($dashboardtype === 'middle');
    $templatecontext['highschool'] = ($dashboardtype === 'highschool');
    $templatecontext['default'] = ($dashboardtype === 'default');
    
    // Add Grade 1-3 specific statistics and courses for elementary students
    if ($dashboardtype === 'elementary') {
        $templatecontext['elementary_stats'] = theme_remui_kids_get_elementary_dashboard_stats($USER->id);
        $courses = theme_remui_kids_get_elementary_courses($USER->id);
        $templatecontext['elementary_courses'] = array_slice($courses, 0, 3); // Show only first 3 courses
        $templatecontext['has_elementary_courses'] = !empty($courses);
        $templatecontext['total_courses_count'] = count($courses);
        $templatecontext['show_view_all_button'] = count($courses) > 3;
        
        // Add elementary-specific URLs for sidebar navigation
        $templatecontext['elementary_mycoursesurl'] = (new moodle_url('/theme/remui_kids/elementary_my_course.php'))->out();
        $templatecontext['mycoursesurl'] = (new moodle_url('/theme/remui_kids/elementary_my_course.php'))->out();
        $templatecontext['lessonsurl'] = (new moodle_url('/theme/remui_kids/elementary_lessons.php'))->out();
        $templatecontext['activitiesurl'] = (new moodle_url('/theme/remui_kids/elementary_activities.php'))->out();
        $templatecontext['myreportsurl'] = (new moodle_url('/theme/remui_kids/elementary_myreports.php'))->out();
        $templatecontext['achievementsurl'] = (new moodle_url('/theme/remui_kids/elementary_achievements.php'))->out();
        $templatecontext['competenciesurl'] = (new moodle_url('/theme/remui_kids/elementary_competencies.php'))->out();
        $templatecontext['scheduleurl'] = (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out();
        $templatecontext['calendarurl'] = (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out();
        $templatecontext['treeviewurl'] = $CFG->wwwroot . '/theme/remui_kids/elementary_treeview.php';
        $templatecontext['allcoursesurl'] = (new moodle_url('/course/index.php'))->out();
        // Elementary students (Grades 1-3) - Use custom profile page
    // Non-elementary students will be redirected by the page itself
    $templatecontext['profileurl'] = (new moodle_url('/theme/remui_kids/elementary_profile.php'))->out();
        $templatecontext['settingsurl'] = (new moodle_url('/user/preferences.php'))->out();
        
        // Add active sections data
        $activesections = theme_remui_kids_get_elementary_active_sections($USER->id);
        $templatecontext['elementary_active_sections'] = $activesections;
        $templatecontext['has_elementary_active_sections'] = !empty($activesections);
        
        // Add active lessons data
        $activelessons = theme_remui_kids_get_elementary_active_lessons($USER->id);
        $templatecontext['elementary_active_lessons'] = $activelessons;
        $templatecontext['has_elementary_active_lessons'] = !empty($activelessons);
        
        // Add calendar widget data
        $templatecontext['current_month'] = date('F Y');
        $templatecontext['calendar_days'] = theme_remui_kids_get_calendar_widget_days($USER->id);
        $templatecontext['upcoming_events'] = theme_remui_kids_get_upcoming_events_widget($USER->id);
        $templatecontext['has_upcoming_events'] = !empty($templatecontext['upcoming_events']);
        
    }
    
    // Add Grade 4-7 specific statistics and courses for middle school students
    if ($dashboardtype === 'middle') {
        $templatecontext['middle_stats'] = theme_remui_kids_get_elementary_dashboard_stats($USER->id); // Reuse the same stats function
        $courses = theme_remui_kids_get_elementary_courses($USER->id); // Reuse the same courses function
        $templatecontext['middle_courses'] = array_slice($courses, 0, 3); // Show only first 3 courses
        $templatecontext['has_middle_courses'] = !empty($courses);
        $templatecontext['total_courses_count'] = count($courses);
        $templatecontext['show_view_all_button'] = count($courses) > 3;
        
        // Add course sections data for modal preview
        $coursesectionsdata = [];
        foreach ($courses as $course) {
            $sectionsdata = theme_remui_kids_get_course_sections_for_modal($course['id']);
            $coursesectionsdata[$course['id']] = $sectionsdata;
            // Debug: Log the data for each course
            error_log("Course {$course['id']} ({$course['fullname']}) sections data: " . print_r($sectionsdata, true));
        }
        $templatecontext['middle_courses_sections'] = json_encode($coursesectionsdata);
        // Debug: Log the final JSON data
        error_log("Final courses sections JSON: " . $templatecontext['middle_courses_sections']);
        
        // Add active sections data (limit to 3 for Current Lessons section)
        $activesections = theme_remui_kids_get_elementary_active_sections($USER->id);
        $templatecontext['middle_active_sections'] = array_slice($activesections, 0, 3); // Show only first 3 sections
        $templatecontext['has_middle_active_sections'] = !empty($activesections);
        
        // Add active lessons data (limit to 3 like elementary dashboard)
        $activelessons = theme_remui_kids_get_elementary_active_lessons($USER->id);
        $templatecontext['middle_active_lessons'] = array_slice($activelessons, 0, 3); // Show only first 3 lessons
        $templatecontext['has_middle_active_lessons'] = !empty($activelessons);
        
        // Add calendar and sidebar data
        $templatecontext['calendar_week'] = theme_remui_kids_get_calendar_week_data($USER->id);
        $templatecontext['upcoming_events'] = theme_remui_kids_get_upcoming_events($USER->id);
        $templatecontext['learning_stats'] = theme_remui_kids_get_learning_progress_stats($USER->id);
        $templatecontext['achievements'] = theme_remui_kids_get_achievements_data($USER->id);
        $templatecontext['calendarurl'] = (new moodle_url('/calendar/view.php'))->out();
    }
    // Add Grade 8-12 specific statistics and courses for high school students
    if ($dashboardtype === 'highschool') {
        $templatecontext['highschool_stats'] = theme_remui_kids_get_highschool_dashboard_stats($USER->id);
        $templatecontext['highschool_metrics'] = theme_remui_kids_get_highschool_dashboard_metrics($USER->id);
        $courses = theme_remui_kids_get_highschool_courses($USER->id);
        $templatecontext['highschool_courses'] = array_slice($courses, 0, 3); // Show only first 3 courses
        $templatecontext['has_highschool_courses'] = !empty($courses);
        $templatecontext['total_courses_count'] = count($courses);
        $templatecontext['show_view_all_button'] = count($courses) > 3;
        
        // Add course sections data for modal preview
        $coursesectionsdata = [];
        foreach ($courses as $course) {
            $sectionsdata = theme_remui_kids_get_course_sections_for_modal($course['id']);
            $coursesectionsdata[$course['id']] = $sectionsdata;
            // Debug: Log the data for each course
            error_log("High school course {$course['id']} ({$course['fullname']}) sections data: " . print_r($sectionsdata, true));
        }
        $templatecontext['highschool_courses_sections'] = json_encode($coursesectionsdata);
        // Debug: Log the final JSON data
        error_log("Final high school courses sections JSON: " . $templatecontext['highschool_courses_sections']);
        
        // Add active sections data (limit to 3 for Current Lessons section)
        $activesections = theme_remui_kids_get_highschool_active_sections($USER->id);
        $templatecontext['highschool_active_sections'] = array_slice($activesections, 0, 3);
        $templatecontext['has_highschool_active_sections'] = !empty($activesections);
        
        // Add active lessons data (limit to 3)
        $activelessons = theme_remui_kids_get_highschool_active_lessons($USER->id);
        $templatecontext['highschool_active_lessons'] = array_slice($activelessons, 0, 3);
        $templatecontext['has_highschool_active_lessons'] = !empty($activelessons);
        
        // Add calendar and sidebar data
        $templatecontext['calendar_week'] = theme_remui_kids_get_calendar_week_data($USER->id);
        $templatecontext['upcoming_events'] = theme_remui_kids_get_upcoming_events($USER->id);
        $templatecontext['learning_stats'] = theme_remui_kids_get_learning_progress_stats($USER->id);
        $templatecontext['achievements'] = theme_remui_kids_get_achievements_data($USER->id);
        $templatecontext['calendarurl'] = (new moodle_url('/calendar/view.php'))->out();
    }

    // Add cohort-specific data
    switch ($dashboardtype) {
        case 'elementary':
            $templatecontext['dashboard_title'] = 'Elementary Dashboard (Grades 1-3)';
            $templatecontext['dashboard_color'] = '#FF6B6B'; // Red
            break;
        case 'middle':
            $templatecontext['dashboard_title'] = 'Middle School Dashboard (Grades 4-7)';
            $templatecontext['dashboard_color'] = '#4ECDC4'; // Teal
            break;
        case 'highschool':
            $templatecontext['dashboard_title'] = 'High School Dashboard (Grades 8-12)';
            $templatecontext['dashboard_color'] = '#45B7D1'; // Blue
            break;
        default:
            $templatecontext['dashboard_title'] = 'Default Dashboard';
            $templatecontext['dashboard_color'] = '#95A5A6'; // Gray
            break;
    }

    // Must be called before rendering the template.
    require_once($CFG->dirroot . '/theme/remui/layout/common_end.php');
    
    // Check if this is the mycourses page and user is elementary student
    if (($PAGE->pagelayout == 'mycourses' && $PAGE->pagetype == 'my-index' && $dashboardtype === 'elementary') ||
        ($is_custom_mycourses && $dashboardtype === 'elementary')) {
        // For mycourses page with elementary students, add sidebar data to template context
        $templatecontext['lessonsurl'] = (new moodle_url('/theme/remui_kids/lessons.php'))->out();
        $templatecontext['activitiesurl'] = (new moodle_url('/mod/quiz/index.php'))->out();
        $templatecontext['myreportsurl'] = (new moodle_url('/theme/remui_kids/elementary_myreports.php'))->out();
        $templatecontext['achievementsurl'] = (new moodle_url('/theme/remui_kids/elementary_achievements.php'))->out();
        $templatecontext['competenciesurl'] = (new moodle_url('/theme/remui_kids/elementary_competencies.php'))->out();
        $templatecontext['scheduleurl'] = (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out();
        $templatecontext['calendarurl'] = (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out();
        $templatecontext['scratchemulatorurl'] = (new moodle_url('/theme/remui_kids/scratch_emulator.php'))->out();
        $templatecontext['treeviewurl'] = $CFG->wwwroot . '/theme/remui_kids/elementary_treeview.php';
        $templatecontext['settingsurl'] = (new moodle_url('/user/preferences.php'))->out();
        $templatecontext['show_elementary_sidebar'] = true;
        $templatecontext['hide_default_navbar'] = true; // Hide navbar for custom mycourses page
        
        // Use our custom drawers template with enhanced sidebar
        echo $OUTPUT->render_from_template('theme_remui_kids/drawers', $templatecontext);
        return; // Exit early to prevent normal rendering
    }
    
    // Check if this is the lessons page and user is elementary student
    if ($is_custom_lessons && $dashboardtype === 'elementary') {
        // For lessons page with elementary students, add sidebar data to template context
        $templatecontext['lessonsurl'] = (new moodle_url('/theme/remui_kids/lessons.php'))->out();
        $templatecontext['activitiesurl'] = (new moodle_url('/mod/quiz/index.php'))->out();
        $templatecontext['achievementsurl'] = (new moodle_url('/theme/remui_kids/elementary_achievements.php'))->out();
        $templatecontext['competenciesurl'] = (new moodle_url('/theme/remui_kids/elementary_competencies.php'))->out();
        $templatecontext['scheduleurl'] = (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out();
        $templatecontext['calendarurl'] = (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out();
        $templatecontext['scratchemulatorurl'] = (new moodle_url('/theme/remui_kids/scratch_emulator.php'))->out();
        $templatecontext['treeviewurl'] = $CFG->wwwroot . '/theme/remui_kids/elementary_treeview.php';
        $templatecontext['settingsurl'] = (new moodle_url('/user/preferences.php'))->out();
        $templatecontext['show_elementary_sidebar'] = true;
        $templatecontext['hide_default_navbar'] = true; // Hide navbar for custom lessons page
        
        // Use our custom drawers template with enhanced sidebar
        echo $OUTPUT->render_from_template('theme_remui_kids/drawers', $templatecontext);
        return; // Exit early to prevent normal rendering
    }
    
    // Check if this is the elementary lessons page and user is elementary student
    if ($is_elementary_lessons && $dashboardtype === 'elementary') {
        // For elementary lessons page with elementary students, add sidebar data to template context
        $templatecontext['lessonsurl'] = (new moodle_url('/theme/remui_kids/elementary_lessons.php'))->out();
        $templatecontext['activitiesurl'] = (new moodle_url('/theme/remui_kids/elementary_activities.php'))->out();
        $templatecontext['myreportsurl'] = (new moodle_url('/theme/remui_kids/elementary_myreports.php'))->out();
        $templatecontext['achievementsurl'] = (new moodle_url('/theme/remui_kids/elementary_achievements.php'))->out();
        $templatecontext['competenciesurl'] = (new moodle_url('/theme/remui_kids/elementary_competencies.php'))->out();
        $templatecontext['scheduleurl'] = (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out();
        $templatecontext['calendarurl'] = (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out();
        $templatecontext['scratchemulatorurl'] = (new moodle_url('/theme/remui_kids/scratch_emulator.php'))->out();
        $templatecontext['treeviewurl'] = $CFG->wwwroot . '/theme/remui_kids/elementary_treeview.php';
        $templatecontext['settingsurl'] = (new moodle_url('/user/preferences.php'))->out();
        $templatecontext['show_elementary_sidebar'] = true;
        $templatecontext['hide_default_navbar'] = true; // Hide navbar for elementary lessons page
        
        // Use our custom drawers template with enhanced sidebar
        echo $OUTPUT->render_from_template('theme_remui_kids/drawers', $templatecontext);
        return; // Exit early to prevent normal rendering
    }
    
    // Check if this is the elementary activities page and user is elementary student
    if ($is_elementary_activities && $dashboardtype === 'elementary') {
        // For elementary activities page with elementary students, add sidebar data to template context
        $templatecontext['lessonsurl'] = (new moodle_url('/theme/remui_kids/elementary_lessons.php'))->out();
        $templatecontext['activitiesurl'] = (new moodle_url('/theme/remui_kids/elementary_activities.php'))->out();
        $templatecontext['achievementsurl'] = (new moodle_url('/theme/remui_kids/elementary_achievements.php'))->out();
        $templatecontext['competenciesurl'] = (new moodle_url('/theme/remui_kids/elementary_competencies.php'))->out();
        $templatecontext['scheduleurl'] = (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out();
        $templatecontext['calendarurl'] = (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out();
        $templatecontext['scratchemulatorurl'] = (new moodle_url('/theme/remui_kids/scratch_emulator.php'))->out();
        $templatecontext['treeviewurl'] = $CFG->wwwroot . '/theme/remui_kids/elementary_treeview.php';
        $templatecontext['settingsurl'] = (new moodle_url('/user/preferences.php'))->out();
        $templatecontext['show_elementary_sidebar'] = true;
        $templatecontext['hide_default_navbar'] = true; // Hide navbar for elementary activities page
        
        // Use our custom drawers template with enhanced sidebar
        echo $OUTPUT->render_from_template('theme_remui_kids/drawers', $templatecontext);
        return; // Exit early to prevent normal rendering
    }
    
    // Render our student dashboard template (handles elementary, middle, and high school)
    echo $OUTPUT->render_from_template('theme_remui_kids/dashboard', $templatecontext);
    return; // Exit early to prevent normal rendering
}
}

// For non-dashboard pages, use the original logic (but skip for treeview/custom pages)
if (!isset($skip_dashboard_logic)) {
    $skip_dashboard_logic = false;
}
if (!$skip_dashboard_logic && isset($COURSE->id)) {
    $coursecontext = context_course::instance($COURSE->id);
    if (!is_guest($coursecontext, $USER) &&
        \theme_remui\toolbox::get_setting('enabledashboardcoursestats') &&
        $PAGE->pagelayout == 'mydashboard' && $PAGE->pagetype == 'my-index') {
        $templatecontext['isdashboardstatsshow'] = true;
        $setupstatus = get_config("theme_remui","setupstatus");
        if(get_config("theme_remui","dashboardpersonalizerinfo") == "show" && ( $setupstatus == "final" || $setupstatus == 'finished' )) {
            $templatecontext['showpersonlizerinfo'] = true;
        }
    }
}

// Must be called before rendering the template.
// This will ease us to add body classes directly to the array.
require_once($CFG->dirroot . '/theme/remui/layout/common_end.php');
echo $OUTPUT->render_from_template('theme_remui/drawers', $templatecontext);