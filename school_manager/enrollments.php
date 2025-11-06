<?php
/**
 * Enrollments Management Page - Manage and view all course enrollments
 */

require_once('../../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

// Check if user has company manager role
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

if (!$is_company_manager) {
    redirect($CFG->wwwroot . '/my/', 'Access denied. School manager role required.', null, \core\output\notification::NOTIFY_ERROR);
}

// Get company info
$company_info = $DB->get_record_sql(
    "SELECT c.* 
     FROM {company} c 
     JOIN {company_users} cu ON c.id = cu.companyid 
     WHERE cu.userid = ? AND cu.managertype = 1",
    [$USER->id]
);

if (!$company_info) {
    redirect($CFG->wwwroot . '/my/', 'No company found for current user.', null, \core\output\notification::NOTIFY_ERROR);
}

// Handle AJAX un-enroll request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'unenroll_user') {
    $enrollment_id = (int)$_POST['enrollment_id'];
    $user_id = (int)$_POST['user_id'];
    $course_id = (int)$_POST['course_id'];
    
    try {
        // Verify the enrollment belongs to the company
        $enrollment_check = $DB->get_record_sql(
            "SELECT ue.id, ue.userid, ue.enrolid
             FROM {user_enrolments} ue
             JOIN {enrol} e ON ue.enrolid = e.id
             JOIN {course} c ON e.courseid = c.id
             JOIN {company_course} cc ON c.id = cc.courseid
             JOIN {company_users} cu ON ue.userid = cu.userid
             WHERE ue.id = ? AND cc.companyid = ? AND cu.companyid = ?",
            [$enrollment_id, $company_info->id, $company_info->id]
        );
        
        if (!$enrollment_check) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Enrollment not found or access denied.']);
            exit;
        }
        
        // Get the enrollment instance
        $enrollment_instance = $DB->get_record('enrol', ['id' => $enrollment_check->enrolid]);
        
        if (!$enrollment_instance) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Enrollment instance not found.']);
            exit;
        }
        
        // Use Moodle's proper unenrollment method
        $enrol_plugin = enrol_get_plugin($enrollment_instance->enrol);
        if ($enrol_plugin) {
            // Unenroll the user using the plugin's method
            $enrol_plugin->unenrol_user($enrollment_instance, $user_id);
        } else {
            // Fallback: manual removal if plugin method fails
            $DB->delete_records('user_enrolments', ['id' => $enrollment_id]);
            
            // Remove role assignments in course context
            $course_context = context_course::instance($course_id);
            $DB->delete_records('role_assignments', [
                'userid' => $user_id,
                'contextid' => $course_context->id
            ]);
        }
        
        // Additional cleanup to ensure complete removal
        $course_context = context_course::instance($course_id);
        
        // Remove any remaining role assignments in course context
        $DB->delete_records('role_assignments', [
            'userid' => $user_id,
            'contextid' => $course_context->id
        ]);
        
        // Remove from course groups if any
        $DB->delete_records('groups_members', [
            'userid' => $user_id,
            'component' => 'enrol_manual',
            'itemid' => $enrollment_instance->id
        ]);
        
        // Clear any cached course access
        if (function_exists('purge_all_caches')) {
            purge_all_caches();
        }
        
        // Log the unenrollment
        error_log("User {$user_id} un-enrolled from course {$course_id} by company manager {$USER->id}");
        
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'User successfully un-enrolled.']);
        exit;
        
    } catch (Exception $e) {
        error_log("Un-enroll error: " . $e->getMessage());
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Failed to un-enroll user: ' . $e->getMessage()]);
        exit;
    }
}

// Set page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/theme/remui_kids/school_manager/enrollments.php'));
$PAGE->set_title('Enrollments Management - ' . $company_info->name);
$PAGE->set_heading('Enrollments Management');

// Get enrollment statistics with improved queries and error handling
$current_month = date('Y-m-01');

// Debug: Log company info
error_log("Enrollments Debug - Company ID: " . $company_info->id . ", Company Name: " . $company_info->name);

// Total enrollments - ONLY count enrollments of users from the same company
try {
    $total_enrollments = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT ue.id) 
         FROM {user_enrolments} ue
         JOIN {enrol} e ON ue.enrolid = e.id
         JOIN {course} c ON e.courseid = c.id
         JOIN {company_course} cc ON c.id = cc.courseid
         JOIN {company_users} cu ON ue.userid = cu.userid
         WHERE cc.companyid = ? 
           AND cu.companyid = ? 
           AND e.status = 0 
           AND c.visible = 1",
        [$company_info->id, $company_info->id]
    );
    error_log("Total enrollments found: " . $total_enrollments);
} catch (Exception $e) {
    error_log("Error getting total enrollments: " . $e->getMessage());
    $total_enrollments = 0;
}

// Active enrollments - ONLY count users from the same company
try {
    $active_enrollments = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT ue.id) 
         FROM {user_enrolments} ue
         JOIN {enrol} e ON ue.enrolid = e.id
         JOIN {course} c ON e.courseid = c.id
         JOIN {company_course} cc ON c.id = cc.courseid
         JOIN {company_users} cu ON ue.userid = cu.userid
         WHERE cc.companyid = ? 
           AND cu.companyid = ? 
           AND ue.status = 0 
           AND e.status = 0 
           AND c.visible = 1",
        [$company_info->id, $company_info->id]
    );
    error_log("Active enrollments found: " . $active_enrollments);
} catch (Exception $e) {
    error_log("Error getting active enrollments: " . $e->getMessage());
    $active_enrollments = 0;
}

// Suspended enrollments - ONLY count users from the same company
try {
    $suspended_enrollments = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT ue.id) 
         FROM {user_enrolments} ue
         JOIN {enrol} e ON ue.enrolid = e.id
         JOIN {course} c ON e.courseid = c.id
         JOIN {company_course} cc ON c.id = cc.courseid
         JOIN {company_users} cu ON ue.userid = cu.userid
         WHERE cc.companyid = ? 
           AND cu.companyid = ? 
           AND ue.status = 1 
           AND e.status = 0 
           AND c.visible = 1",
        [$company_info->id, $company_info->id]
    );
    error_log("Suspended enrollments found: " . $suspended_enrollments);
} catch (Exception $e) {
    error_log("Error getting suspended enrollments: " . $e->getMessage());
    $suspended_enrollments = 0;
}

// Available courses - Improved query
try {
    $available_courses = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT c.id) 
         FROM {course} c
         JOIN {company_course} cc ON c.id = cc.courseid
         WHERE cc.companyid = ? AND c.visible = 1 AND c.id > 1",
        [$company_info->id]
    );
    error_log("Available courses found: " . $available_courses);
} catch (Exception $e) {
    error_log("Error getting available courses: " . $e->getMessage());
    $available_courses = 0;
}

// Additional statistics for better insights - ONLY count users from the same company
try {
    // Get total unique students enrolled
    $total_students = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT ue.userid) 
         FROM {user_enrolments} ue
         JOIN {enrol} e ON ue.enrolid = e.id
         JOIN {course} c ON e.courseid = c.id
         JOIN {company_course} cc ON c.id = cc.courseid
         JOIN {company_users} cu ON ue.userid = cu.userid
         WHERE cc.companyid = ? 
           AND cu.companyid = ? 
           AND e.status = 0 
           AND c.visible = 1",
        [$company_info->id, $company_info->id]
    );
    error_log("Total unique students: " . $total_students);
} catch (Exception $e) {
    error_log("Error getting total students: " . $e->getMessage());
    $total_students = 0;
}

// Get enrollments this month - ONLY count users from the same company
try {
    $monthly_enrollments = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT ue.id) 
         FROM {user_enrolments} ue
         JOIN {enrol} e ON ue.enrolid = e.id
         JOIN {course} c ON e.courseid = c.id
         JOIN {company_course} cc ON c.id = cc.courseid
         JOIN {company_users} cu ON ue.userid = cu.userid
         WHERE cc.companyid = ? 
           AND cu.companyid = ? 
           AND ue.timecreated >= ? 
           AND e.status = 0 
           AND c.visible = 1",
        [$company_info->id, $company_info->id, strtotime($current_month)]
    );
    error_log("Monthly enrollments: " . $monthly_enrollments);
} catch (Exception $e) {
    error_log("Error getting monthly enrollments: " . $e->getMessage());
    $monthly_enrollments = 0;
}

// Get recent enrollments with improved query - ONLY users from the same company
try {
    $recent_enrollments = $DB->get_records_sql(
        "SELECT ue.id, ue.timecreated, ue.status, ue.enrolid,
                u.id as userid, u.firstname, u.lastname, u.email,
                c.id as courseid, c.fullname as coursename,
                e.enrol as enrollment_method,
                r.shortname as role_shortname,
                r.name as role_name
         FROM {user_enrolments} ue
         JOIN {enrol} e ON ue.enrolid = e.id
         JOIN {course} c ON e.courseid = c.id
         JOIN {user} u ON ue.userid = u.id
         JOIN {company_course} cc ON c.id = cc.courseid
         JOIN {company_users} cu ON u.id = cu.userid
         LEFT JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = 50
         LEFT JOIN {role_assignments} ra ON u.id = ra.userid AND ra.contextid = ctx.id
         LEFT JOIN {role} r ON ra.roleid = r.id
         WHERE cc.companyid = ? 
           AND cu.companyid = ? 
           AND e.status = 0 
           AND c.visible = 1 
           AND u.deleted = 0
         ORDER BY ue.timecreated DESC
         LIMIT 20",
        [$company_info->id, $company_info->id]
    );
    error_log("Recent enrollments found: " . count($recent_enrollments));
} catch (Exception $e) {
    error_log("Error getting recent enrollments: " . $e->getMessage());
    $recent_enrollments = [];
}

// Get available courses for filter with improved query
try {
    $available_courses_list = $DB->get_records_sql(
        "SELECT DISTINCT c.id, c.fullname
         FROM {course} c
         JOIN {company_course} cc ON c.id = cc.courseid
         WHERE cc.companyid = ? AND c.visible = 1 AND c.id > 1
         ORDER BY c.fullname",
        [$company_info->id]
    );
    error_log("Available courses for filter: " . count($available_courses_list));
} catch (Exception $e) {
    error_log("Error getting available courses list: " . $e->getMessage());
    $available_courses_list = [];
}

// Handle search and filtering
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$course_filter = isset($_GET['course']) ? (int)$_GET['course'] : 0;
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$role_filter = isset($_GET['role']) ? $_GET['role'] : 'all';

// Handle pagination
$per_page = 20; // Items per page
$current_page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($current_page - 1) * $per_page;

// Debug: Log filter parameters
error_log("=== FILTER DEBUG ===");
error_log("Search Query: " . $search_query);
error_log("Course Filter: " . $course_filter);
error_log("Status Filter: " . $status_filter);
error_log("Role Filter: " . $role_filter);

$filtered_enrollments = [];
$filter_info = []; // For displaying active filters
$total_count = 0; // Total count for pagination

if (!empty($search_query) || $course_filter > 0 || $status_filter !== 'all' || $role_filter !== 'all') {
    $where_conditions = ["cc.companyid = ?", "cu.companyid = ?", "e.status = 0", "c.visible = 1", "u.deleted = 0"];
    $params = [$company_info->id, $company_info->id];
    
    if (!empty($search_query)) {
        $where_conditions[] = "(u.firstname LIKE ? OR u.lastname LIKE ? OR u.email LIKE ?)";
        $search_param = "%{$search_query}%";
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
        $filter_info[] = "Search: '" . htmlspecialchars($search_query) . "'";
    }
    
    if ($course_filter > 0) {
        $where_conditions[] = "c.id = ?";
        $params[] = $course_filter;
        // Get course name for display
        $selected_course = $DB->get_record('course', ['id' => $course_filter], 'fullname');
        if ($selected_course) {
            $filter_info[] = "Course: '" . htmlspecialchars($selected_course->fullname) . "'";
        }
    }
    
    if ($status_filter !== 'all') {
        $status_value = ($status_filter === 'active') ? 0 : 1;
        $where_conditions[] = "ue.status = ?";
        $params[] = $status_value;
        $filter_info[] = "Status: " . ucfirst($status_filter);
    }
    
    if ($role_filter !== 'all') {
        // Get role IDs for the specific roles (course context)
        $role_conditions = [];
        switch ($role_filter) {
            case 'schooladmin':
                $schooladmin_role = $DB->get_record('role', ['shortname' => 'companymanager']);
                if ($schooladmin_role) {
                    $role_conditions[] = "r.id = ?";
                    $params[] = $schooladmin_role->id;
                }
                $companycoursenoneditor_role = $DB->get_record('role', ['shortname' => 'companycoursenoneditor']);
                if ($companycoursenoneditor_role) {
                    $role_conditions[] = "r.id = ?";
                    $params[] = $companycoursenoneditor_role->id;
                }
                break;
            case 'teacher':
                $teacher_role = $DB->get_record('role', ['shortname' => 'editingteacher']);
                if ($teacher_role) {
                    $role_conditions[] = "r.id = ?";
                    $params[] = $teacher_role->id;
                }
                break;
            case 'student':
                $student_role = $DB->get_record('role', ['shortname' => 'student']);
                if ($student_role) {
                    $role_conditions[] = "r.id = ?";
                    $params[] = $student_role->id;
                }
                break;
        }
        
        if (!empty($role_conditions)) {
            $where_conditions[] = "(" . implode(' OR ', $role_conditions) . ")";
            $filter_info[] = "Role: " . ucfirst(str_replace(['schooladmin'], ['School Admin'], $role_filter));
        }
    }
    
    // First get total count for pagination
    $count_sql = "SELECT COUNT(DISTINCT ue.id)
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON ue.enrolid = e.id
                  JOIN {course} c ON e.courseid = c.id
                  JOIN {user} u ON ue.userid = u.id
                  JOIN {company_course} cc ON c.id = cc.courseid
                  JOIN {company_users} cu ON u.id = cu.userid
                  LEFT JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = 50
                  LEFT JOIN {role_assignments} ra ON u.id = ra.userid AND ra.contextid = ctx.id
                  LEFT JOIN {role} r ON ra.roleid = r.id
                  WHERE " . implode(' AND ', $where_conditions);
    
    try {
        $total_count = $DB->count_records_sql($count_sql, $params);
        error_log("Total filtered enrollments count: " . $total_count);
    } catch (Exception $e) {
        error_log("Error getting total count: " . $e->getMessage());
        $total_count = 0;
    }
    
    // Build the SQL query with course context role information
    $sql = "SELECT ue.id, ue.timecreated, ue.status, ue.enrolid,
                    u.id as userid, u.firstname, u.lastname, u.email,
                    c.id as courseid, c.fullname as coursename,
                    e.enrol as enrollment_method,
                    r.shortname as role_shortname,
                    r.name as role_name
             FROM {user_enrolments} ue
             JOIN {enrol} e ON ue.enrolid = e.id
             JOIN {course} c ON e.courseid = c.id
             JOIN {user} u ON ue.userid = u.id
             JOIN {company_course} cc ON c.id = cc.courseid
             JOIN {company_users} cu ON u.id = cu.userid
             LEFT JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = 50
             LEFT JOIN {role_assignments} ra ON u.id = ra.userid AND ra.contextid = ctx.id
             LEFT JOIN {role} r ON ra.roleid = r.id
             WHERE " . implode(' AND ', $where_conditions) . "
             ORDER BY c.id DESC
             LIMIT {$per_page} OFFSET {$offset}";
    
    error_log("SQL Query: " . $sql);
    error_log("Params: " . json_encode($params));
    
    try {
        $filtered_enrollments = $DB->get_records_sql($sql, $params);
        error_log("Filtered enrollments found: " . count($filtered_enrollments));
    } catch (Exception $e) {
        error_log("Error getting filtered enrollments: " . $e->getMessage());
        $filtered_enrollments = [];
    }
} else {
    // No filters applied, get all enrollments with pagination
    $where_conditions = ["cc.companyid = ?", "cu.companyid = ?", "e.status = 0", "c.visible = 1", "u.deleted = 0"];
    $params = [$company_info->id, $company_info->id];
    
    // Get total count for all enrollments
    try {
        $total_count = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT ue.id) 
             FROM {user_enrolments} ue
             JOIN {enrol} e ON ue.enrolid = e.id
             JOIN {course} c ON e.courseid = c.id
             JOIN {user} u ON ue.userid = u.id
             JOIN {company_course} cc ON c.id = cc.courseid
             JOIN {company_users} cu ON u.id = cu.userid
             WHERE " . implode(' AND ', $where_conditions),
            $params
        );
        error_log("Total enrollments count (no filters): " . $total_count);
    } catch (Exception $e) {
        error_log("Error getting total enrollments count: " . $e->getMessage());
        $total_count = 0;
    }
    
    // Get paginated enrollments
    try {
        $sql = "SELECT ue.id, ue.timecreated, ue.status, ue.enrolid,
                        u.id as userid, u.firstname, u.lastname, u.email,
                        c.id as courseid, c.fullname as coursename,
                        e.enrol as enrollment_method,
                        r.shortname as role_shortname,
                        r.name as role_name
                 FROM {user_enrolments} ue
                 JOIN {enrol} e ON ue.enrolid = e.id
                 JOIN {course} c ON e.courseid = c.id
                 JOIN {user} u ON ue.userid = u.id
                 JOIN {company_course} cc ON c.id = cc.courseid
                 JOIN {company_users} cu ON u.id = cu.userid
                 LEFT JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = 50
                 LEFT JOIN {role_assignments} ra ON u.id = ra.userid AND ra.contextid = ctx.id
                 LEFT JOIN {role} r ON ra.roleid = r.id
                 WHERE " . implode(' AND ', $where_conditions) . "
                 ORDER BY c.id DESC
                 LIMIT {$per_page} OFFSET {$offset}";
        
        $filtered_enrollments = $DB->get_records_sql($sql, $params);
        error_log("Enrollments found (no filters): " . count($filtered_enrollments));
    } catch (Exception $e) {
        error_log("Error getting enrollments (no filters): " . $e->getMessage());
        $filtered_enrollments = [];
    }
}

// Calculate pagination info
$total_pages = ceil($total_count / $per_page);
$start_item = $offset + 1;
$end_item = min($offset + $per_page, $total_count);

// Prepare sidebar context
$sidebarcontext = [
    'config' => [
        'wwwroot' => $CFG->wwwroot
    ],
    'company_name' => $company_info->name,
    'company_logo_url' => !empty($company_info->logo) ? $company_info->logo : '',
    'has_logo' => !empty($company_info->logo),
    'user_info' => [
        'fullname' => fullname($USER)
    ],
    'enrollments_active' => true, // This page is for enrollments
    'dashboard_active' => false,
    'teachers_active' => false,
    'students_active' => false,
    'courses_active' => false,
    'add_users_active' => false,
    'analytics_active' => false,
    'reports_active' => false,
    'course_reports_active' => false,
    'settings_active' => false,
    'help_active' => false
];

// Debug: Log page access
error_log("Enrollments page accessed by user: " . $USER->id . " (" . fullname($USER) . ")");

// Output the header first
echo $OUTPUT->header();

// Render the school manager sidebar
try {
    echo $OUTPUT->render_from_template('theme_remui_kids/school_manager_sidebar', $sidebarcontext);
} catch (Exception $e) {
    // Fallback: show error message and basic sidebar
    echo "<div style='color: red; padding: 20px;'>Error loading sidebar: " . htmlspecialchars($e->getMessage()) . "</div>";
}

// Custom CSS for the enrollments management layout
echo "<style>";
echo "
/* Import Google Fonts - Must be at the top */
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

/* Reset and base styles */
body {
    margin: 0;
    padding: 0;
    font-family: 'Inter', 'Segoe UI', 'Roboto', sans-serif;
    background-color: #f8f9fa;
    overflow-x: hidden;
}

/* School Manager Main Content Area with Sidebar */
.school-manager-main-content {
    position: fixed;
    top: 55px;
    left: 280px;
    width: calc(100vw - 280px);
    height: calc(100vh - 55px);
    background: linear-gradient(135deg, #f8f9ff 0%, #ffffff 100%);
    overflow-y: auto;
    z-index: 99;
    will-change: transform;
    backface-visibility: hidden;
}

/* Main content positioning to work with the new sidebar template */
.main-content {
    padding: 20px 20px 20px 20px;
    padding-top: 35px;
    min-height: 100vh;
    background: transparent;
}

/* Page Header */
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 30px;
    margin-top: 25px;
    padding: 0 40px;
}

.page-title-section {
    flex: 1;
}

.page-title {
    font-size: 2.5rem;
    font-weight: 700;
    color: #1e40af;
    margin: 0 0 8px 0;
    line-height: 1.2;
}

.page-subtitle {
    font-size: 1.125rem;
    color: #3b82f6;
    margin: 0;
    font-weight: 400;
}

.enroll-student-btn {
    background: linear-gradient(135deg, #3b82f6, #2563eb);
    color: white;
    padding: 12px 24px;
    border: none;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 600;
    font-size: 1rem;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
}

.enroll-student-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(59, 130, 246, 0.4);
    text-color: white;
    text-decoration: none;
}

/* Stats Cards */
.stats-section {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2.5rem;
    padding: 0 40px;
}

.stat-card {
    background: white;
    border-radius: 12px;
    padding: 2rem;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    border: 1px solid #e5e7eb;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    gap: 1.5rem;
}

.stat-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 24px rgba(0, 0, 0, 0.15);
}

.stat-icon {
    width: 60px;
    height: 60px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.stat-icon.blue {
    background: linear-gradient(135deg, #3b82f6, #2563eb);
}

.stat-icon.green {
    background: linear-gradient(135deg, #10b981, #059669);
}

.stat-icon.purple {
    background: linear-gradient(135deg, #8b5cf6, #7c3aed);
}

.stat-icon.orange {
    background: linear-gradient(135deg, #f59e0b, #d97706);
}

.stat-icon i {
    font-size: 24px;
    color: white;
}

.stat-content {
    flex: 1;
}

.stat-number {
    font-size: 2.5rem;
    font-weight: 800;
    color: #1f2937;
    margin-bottom: 0.25rem;
    line-height: 1;
}

.stat-label {
    font-size: 0.875rem;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    font-weight: 600;
}

/* Filter Section */
.filter-section {
    background: white;
    border-radius: 12px;
    padding: 2rem;
    margin: 0 40px 2rem 40px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    border: 1px solid #e5e7eb;
}

.filter-title {
    font-size: 1.5rem;
    font-weight: 600;
    color: #1f2937;
    margin-bottom: 1.5rem;
}

.filter-form {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr 1fr auto;
    gap: 1rem;
    align-items: end;
}

.filter-group {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.filter-label {
    font-size: 0.875rem;
    font-weight: 600;
    color: #374151;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

.filter-input, .filter-select {
    padding: 12px 16px;
    border: 2px solid #e5e7eb;
    border-radius: 8px;
    font-size: 1rem;
    transition: all 0.2s ease;
    background: white;
}

.filter-input:focus, .filter-select:focus {
    outline: none;
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
}

.filter-input::placeholder {
    color: #9ca3af;
}

.apply-filters-btn {
    background: linear-gradient(135deg, #3b82f6, #2563eb);
    color: white;
    padding: 12px 24px;
    border: none;
    border-radius: 8px;
    font-weight: 600;
    font-size: 1rem;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 8px;
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
}

.apply-filters-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(59, 130, 246, 0.4);
}

/* Enrollments Table Section */
.enrollments-section {
    background: white;
    border-radius: 12px;
    padding: 2rem;
    margin: 0 40px 2rem 40px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    border: 1px solid #e5e7eb;
}

.enrollments-title {
    font-size: 1.5rem;
    font-weight: 600;
    color: #1f2937;
    margin-bottom: 1.5rem;
}

.enrollments-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 1rem;
}

.enrollments-table th {
    background: #f8fafc;
    padding: 1rem;
    text-align: left;
    font-weight: 600;
    color: #374151;
    font-size: 0.875rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    border-bottom: 2px solid #e5e7eb;
}

.enrollments-table td {
    padding: 1rem;
    border-bottom: 1px solid #f3f4f6;
    vertical-align: middle;
}

.enrollments-table tbody tr:hover {
    background: #f8fafc;
}

.student-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.student-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #3b82f6, #2563eb);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 600;
    font-size: 0.875rem;
}

.student-details {
    display: flex;
    flex-direction: column;
}

.student-name {
    font-weight: 600;
    color: #1f2937;
    font-size: 0.875rem;
}

.course-name {
    font-weight: 500;
    color: #374151;
    font-size: 0.875rem;
}

.enrollment-method {
    background: #e0f2fe;
    color: #0369a1;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

.role-badge {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    display: inline-block;
}

.role-schooladmin {
    background: #fef3c7;
    color: #92400e;
}

.role-teacher {
    background: #dbeafe;
    color: #1e40af;
}

.role-student {
    background: #dcfce7;
    color: #166534;
}

.role-schooladmin:hover {
    color: #ffffff;
}

.role-teacher:hover {
    color: #ffffff;
}

.role-student:hover {
    color: #ffffff;
}

.role-other {
    background: #f3f4f6;
    color: #374151;
}

.status-badge {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

.status-active {
    background: #dcfce7;
    color: #166534;
}

.status-suspended {
    background: #fef3c7;
    color: #92400e;
}

.enrolled-date {
    color: #6b7280;
    font-size: 0.875rem;
}

.actions-btn {
    background: none;
    border: none;
    color: #6b7280;
    cursor: pointer;
    padding: 8px;
    border-radius: 6px;
    transition: all 0.2s ease;
}

.actions-btn:hover {
    background: #f3f4f6;
    color: #374151;
}

/* Actions Dropdown */
.actions-dropdown {
    position: relative;
    display: inline-block;
}

.actions-menu {
    position: absolute;
    top: 100%;
    right: 0;
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    z-index: 1000;
    min-width: 150px;
    overflow: hidden;
}

.action-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 12px 16px;
    color: #374151;
    text-decoration: none;
    font-size: 0.875rem;
    font-weight: 500;
    transition: all 0.2s ease;
    border-bottom: 1px solid #f3f4f6;
}

.action-item:last-child {
    border-bottom: none;
}

.action-item:hover {
    background: #f8fafc;
    color: #1f2937;
    text-decoration: none;
}

.unenroll-action:hover {
    background: #fef2f2;
    color: #dc2626;
}

.unenroll-action i {
    color: #dc2626;
}

/* Responsive Design */
@media (max-width: 1024px) {
    .filter-form {
        grid-template-columns: 1fr;
        gap: 1rem;
    }
    
    .stats-section {
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    }
}

@media (max-width: 768px) {
    .school-manager-main-content {
        left: 0;
        width: 100vw;
    }
    
    .page-header {
        padding: 0 20px;
        flex-direction: column;
        gap: 1rem;
        align-items: stretch;
    }
    
    .stats-section {
        padding: 0 20px;
    }
    
    .filter-section, .enrollments-section {
        margin: 0 20px 2rem 20px;
    }
    
    .enrollments-table {
        font-size: 0.875rem;
    }
    
    .enrollments-table th,
    .enrollments-table td {
        padding: 0.75rem 0.5rem;
    }
}

/* Loading Animation */
@keyframes pulse {
    0%, 100% {
        opacity: 1;
    }
    50% {
        opacity: 0.5;
    }
}

.loading {
    animation: pulse 2s infinite;
}
";

echo "</style>";

// Debug: Add console log for page loading
echo "<script>console.log('Enrollments page loaded successfully');</script>";

// JavaScript for actions dropdown and un-enroll functionality
echo "<script>";
echo "
function toggleActionsDropdown(enrollmentId) {
    // Close all other dropdowns
    document.querySelectorAll('.actions-menu').forEach(menu => {
        if (menu.id !== 'actions-' + enrollmentId) {
            menu.style.display = 'none';
        }
    });
    
    // Toggle current dropdown
    const menu = document.getElementById('actions-' + enrollmentId);
    menu.style.display = menu.style.display === 'none' ? 'block' : 'none';
}

function unEnrollUser(enrollmentId, userId, courseId, userName) {
    if (confirm('Are you sure you want to un-enroll ' + userName + ' from this course?')) {
        // Create form data for AJAX request
        const formData = new FormData();
        formData.append('action', 'unenroll_user');
        formData.append('enrollment_id', enrollmentId);
        formData.append('user_id', userId);
        formData.append('course_id', courseId);
        
        // Show loading state
        const menu = document.getElementById('actions-' + enrollmentId);
        menu.innerHTML = '<div style=\"padding: 12px 16px; color: #6b7280; font-size: 0.875rem;\">Un-enrolling...</div>';
        
        // Make AJAX request
        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Show success message and reload page
                alert('User successfully un-enrolled from the course.');
                window.location.reload();
            } else {
                // Show error message
                alert('Error: ' + (data.message || 'Failed to un-enroll user.'));
                // Restore menu
                menu.innerHTML = '<a href=\"#\" onclick=\"unEnrollUser(' + enrollmentId + ', ' + userId + ', ' + courseId + ', \\\"' + userName + '\\\")\" class=\"action-item unenroll-action\"><i class=\"fa fa-user-times\"></i> Un-Enroll</a>';
            }
        })
        .catch(error => {
            console.error('Un-enroll error:', error);
            alert('Error: Failed to un-enroll user.');
            // Restore menu
            menu.innerHTML = '<a href=\"#\" onclick=\"unEnrollUser(' + enrollmentId + ', ' + userId + ', ' + courseId + ', \\\"' + userName + '\\\")\" class=\"action-item unenroll-action\"><i class=\"fa fa-user-times\"></i> Un-Enroll</a>';
        });
    }
}

// Close dropdowns when clicking outside
document.addEventListener('click', function(e) {
    if (!e.target.closest('.actions-dropdown')) {
        document.querySelectorAll('.actions-menu').forEach(menu => {
            menu.style.display = 'none';
        });
    }
});
";
echo "</script>";

// Main content area
echo "<div class='school-manager-main-content'>";
echo "<div class='main-content'>";

// Page Header
echo "<div class='page-header'>";
echo "<div class='page-title-section'>";
echo "<h1 class='page-title'>Enrollments Management</h1>";
echo "<p class='page-subtitle'>Manage and view all course enrollments in your system</p>";
echo "</div>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/enroll.php' class='enroll-student-btn'>";
echo "<i class='fa fa-plus'></i> Enroll Users";
echo "</a>";
echo "</div>";

// Debug information (remove this in production)
if (isset($_GET['debug']) && $_GET['debug'] == '1') {
    echo "<div style='background: #f0f0f0; padding: 20px; margin: 20px; border-radius: 8px;'>";
    echo "<h3>Debug Information</h3>";
    echo "<p><strong>Company ID:</strong> " . $company_info->id . "</p>";
    echo "<p><strong>Company Name:</strong> " . $company_info->name . "</p>";
    echo "<p><strong>Total Enrollments:</strong> " . $total_enrollments . "</p>";
    echo "<p><strong>Active Enrollments:</strong> " . $active_enrollments . "</p>";
    echo "<p><strong>Suspended Enrollments:</strong> " . $suspended_enrollments . "</p>";
    echo "<p><strong>Available Courses:</strong> " . $available_courses . "</p>";
    echo "<p><strong>Total Students:</strong> " . $total_students . "</p>";
    echo "<p><strong>Monthly Enrollments:</strong> " . $monthly_enrollments . "</p>";
    echo "<p><strong>Recent Enrollments Count:</strong> " . count($recent_enrollments) . "</p>";
    echo "<p><strong>Available Courses List Count:</strong> " . count($available_courses_list) . "</p>";
    echo "</div>";
}

// Stats Section
echo "<div class='stats-section'>";
echo "<div class='stat-card'>";
echo "<div class='stat-icon blue'>";
echo "<i class='fa fa-users'></i>";
echo "</div>";
echo "<div class='stat-content'>";
echo "<div class='stat-number'>{$total_enrollments}</div>";
echo "<div class='stat-label'>Total Enrollments</div>";
echo "</div>";
echo "</div>";

echo "<div class='stat-card'>";
echo "<div class='stat-icon green'>";
echo "<i class='fa fa-check-circle'></i>";
echo "</div>";
echo "<div class='stat-content'>";
echo "<div class='stat-number'>{$active_enrollments}</div>";
echo "<div class='stat-label'>Active Enrollments</div>";
echo "</div>";
echo "</div>";

echo "<div class='stat-card'>";
echo "<div class='stat-icon purple'>";
echo "<i class='fa fa-pause-circle'></i>";
echo "</div>";
echo "<div class='stat-content'>";
echo "<div class='stat-number'>{$suspended_enrollments}</div>";
echo "<div class='stat-label'>Suspended Enrollments</div>";
echo "</div>";
echo "</div>";

echo "<div class='stat-card'>";
echo "<div class='stat-icon orange'>";
echo "<i class='fa fa-book'></i>";
echo "</div>";
echo "<div class='stat-content'>";
echo "<div class='stat-number'>{$available_courses}</div>";
echo "<div class='stat-label'>Available Courses</div>";
echo "</div>";
echo "</div>";
echo "</div>";

// Filter Section
echo "<div class='filter-section'>";
echo "<h2 class='filter-title'>Filter Enrollments</h2>";
echo "<form method='GET' class='filter-form'>";
echo "<input type='hidden' name='page' value='1'>";
echo "<div class='filter-group'>";
echo "<label class='filter-label'>Search Student</label>";
echo "<input type='text' name='search' class='filter-input' placeholder='Search by name or email...' value='" . htmlspecialchars($search_query) . "'>";
echo "</div>";
echo "<div class='filter-group'>";
echo "<label class='filter-label'>Course</label>";
echo "<select name='course' class='filter-select'>";
echo "<option value='0'>All Courses</option>";
foreach ($available_courses_list as $course) {
    $selected = ($course_filter == $course->id) ? ' selected' : '';
    echo "<option value='{$course->id}'$selected>" . htmlspecialchars($course->fullname) . "</option>";
}
echo "</select>";
echo "</div>";
echo "<div class='filter-group'>";
echo "<label class='filter-label'>Status</label>";
echo "<select name='status' class='filter-select'>";
echo "<option value='all'" . ($status_filter === 'all' ? ' selected' : '') . ">All Status</option>";
echo "<option value='active'" . ($status_filter === 'active' ? ' selected' : '') . ">Active</option>";
echo "<option value='suspended'" . ($status_filter === 'suspended' ? ' selected' : '') . ">Suspended</option>";
echo "</select>";
echo "</div>";
echo "<div class='filter-group'>";
echo "<label class='filter-label'>Role</label>";
echo "<select name='role' class='filter-select'>";
echo "<option value='all'" . ($role_filter === 'all' ? ' selected' : '') . ">All Roles</option>";
echo "<option value='schooladmin'" . ($role_filter === 'schooladmin' ? ' selected' : '') . ">School Admin</option>";
echo "<option value='teacher'" . ($role_filter === 'teacher' ? ' selected' : '') . ">Teacher</option>";
echo "<option value='student'" . ($role_filter === 'student' ? ' selected' : '') . ">Student</option>";
echo "</select>";
echo "</div>";
echo "<button type='submit' class='apply-filters-btn'>";
echo "<i class='fa fa-search'></i> Apply Filters";
echo "</button>";
echo "</form>";
echo "</div>";

// Recent Enrollments Section
echo "<div class='enrollments-section'>";
echo "<div style='display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;'>";
echo "<h2 class='enrollments-title' style='margin-bottom: 0;'>Recent Enrollments</h2>";

// Show active filters
if (!empty($filter_info)) {
    echo "<div style='display: flex; gap: 8px; align-items: center;'>";
    echo "<span style='color: #6b7280; font-size: 0.875rem; font-weight: 600;'>Active Filters:</span>";
    foreach ($filter_info as $info) {
        echo "<span style='background: #3b82f6; color: white; padding: 6px 12px; border-radius: 20px; font-size: 0.75rem; font-weight: 600;'>{$info}</span>";
    }
    echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/enrollments.php' style='color: #ef4444; font-size: 0.875rem; font-weight: 600; text-decoration: none; margin-left: 8px;'>Clear Filters</a>";
    echo "</div>";
}

echo "</div>";

// Show results count with pagination info
echo "<div style='background: #f0f9ff; border-left: 4px solid #3b82f6; padding: 12px 16px; margin-bottom: 1rem; border-radius: 4px;'>";
echo "<p style='margin: 0; color: #1e40af; font-weight: 600;'>";
if ($total_count > 0) {
    echo "Showing {$start_item}-{$end_item} of {$total_count} enrollment" . ($total_count != 1 ? 's' : '');
    if (!empty($filter_info)) {
        echo " (filtered)";
    }
    if ($total_pages > 1) {
        echo " - Page {$current_page} of {$total_pages}";
    }
} else {
    echo "No enrollments found";
}
echo "</p>";
echo "</div>";

if (!empty($filtered_enrollments)) {
    echo "<table class='enrollments-table'>";
    echo "<thead>";
    echo "<tr>";
    echo "<th>Student</th>";
    echo "<th>Course</th>";
    echo "<th>Role</th>";
    echo "<th>Status</th>";
    echo "<th>Enrolled Date</th>";
    echo "<th>Actions</th>";
    echo "</tr>";
    echo "</thead>";
    echo "<tbody>";
    
    foreach ($filtered_enrollments as $enrollment) {
        $student_initials = strtoupper(substr($enrollment->firstname, 0, 1) . substr($enrollment->lastname, 0, 1));
        $status_class = $enrollment->status == 0 ? 'status-active' : 'status-suspended';
        $status_text = $enrollment->status == 0 ? 'Active' : 'Suspended';
        $enrolled_date = date('M j Y g:i A', $enrollment->timecreated);
        
        // Determine role display
        $role_display = 'Unknown';
        $role_class = 'enrollment-method'; // Default styling
        
        if (!empty($enrollment->role_shortname)) {
            switch ($enrollment->role_shortname) {
                case 'companymanager':
                case 'companycoursenoneditor':
                    $role_display = 'School Admin';
                    $role_class = 'role-badge role-schooladmin';
                    break;
                case 'editingteacher':
                    $role_display = 'Teacher';
                    $role_class = 'role-badge role-teacher';
                    break;
                case 'student':
                    $role_display = 'Student';
                    $role_class = 'role-badge role-student';
                    break;
                default:
                    $role_display = ucfirst($enrollment->role_shortname);
                    $role_class = 'role-badge role-other';
            }
        }
        
        echo "<tr>";
        echo "<td>";
        echo "<div class='student-info'>";
        echo "<div class='student-avatar'>{$student_initials}</div>";
        echo "<div class='student-details'>";
        echo "<div class='student-name'>" . htmlspecialchars($enrollment->firstname . ' ' . $enrollment->lastname) . "</div>";
        echo "</div>";
        echo "</div>";
        echo "</td>";
        echo "<td>";
        echo "<div class='course-name'>" . htmlspecialchars($enrollment->coursename) . "</div>";
        echo "</td>";
        echo "<td>";
        echo "<span class='{$role_class}'>{$role_display}</span>";
        echo "</td>";
        echo "<td>";
        echo "<span class='status-badge {$status_class}'>{$status_text}</span>";
        echo "</td>";
        echo "<td>";
        echo "<span class='enrolled-date'>{$enrolled_date}</span>";
        echo "</td>";
        echo "<td>";
        echo "<div class='actions-dropdown'>";
        echo "<button class='actions-btn' onclick='toggleActionsDropdown({$enrollment->id})' title='More actions'>";
        echo "<i class='fa fa-ellipsis-v'></i>";
        echo "</button>";
        echo "<div class='actions-menu' id='actions-{$enrollment->id}' style='display: none;'>";
        echo "<a href='#' onclick='unEnrollUser({$enrollment->id}, {$enrollment->userid}, {$enrollment->courseid}, \"{$enrollment->firstname} {$enrollment->lastname}\")' class='action-item unenroll-action'>";
        echo "<i class='fa fa-user-times'></i> Un-Enroll";
        echo "</a>";
        echo "</div>";
        echo "</div>";
        echo "</td>";
        echo "</tr>";
    }
    
    echo "</tbody>";
    echo "</table>";
} else {
    echo "<div style='text-align: center; padding: 3rem; color: #6b7280;'>";
    echo "<i class='fa fa-inbox' style='font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;'></i>";
    echo "<p style='font-size: 1.125rem; margin: 0;'>No enrollments found</p>";
    echo "<p style='margin: 0.5rem 0 0 0;'>Try adjusting your search criteria or add new enrollments.</p>";
    echo "</div>";
}

// Add pagination controls if there are multiple pages
if ($total_pages > 1) {
    echo "<div style='display: flex; justify-content: center; align-items: center; margin-top: 2rem; gap: 8px;'>";
    
    // Previous button
    if ($current_page > 1) {
        $prev_page = $current_page - 1;
        $prev_url = $CFG->wwwroot . "/theme/remui_kids/school_manager/enrollments.php?" . http_build_query(array_merge($_GET, ['page' => $prev_page]));
        echo "<a href='{$prev_url}' style='background: #f3f4f6; color: #374151; padding: 8px 12px; border-radius: 6px; text-decoration: none; font-weight: 600; display: flex; align-items: center; gap: 4px;'>";
        echo "<i class='fa fa-chevron-left'></i> Previous";
        echo "</a>";
    } else {
        echo "<span style='background: #f3f4f6; color: #9ca3af; padding: 8px 12px; border-radius: 6px; font-weight: 600; display: flex; align-items: center; gap: 4px;'>";
        echo "<i class='fa fa-chevron-left'></i> Previous";
        echo "</span>";
    }
    
    // Page numbers
    $start_page = max(1, $current_page - 2);
    $end_page = min($total_pages, $current_page + 2);
    
    if ($start_page > 1) {
        $first_url = $CFG->wwwroot . "/theme/remui_kids/school_manager/enrollments.php?" . http_build_query(array_merge($_GET, ['page' => 1]));
        echo "<a href='{$first_url}' style='background: #f3f4f6; color: #374151; padding: 8px 12px; border-radius: 6px; text-decoration: none; font-weight: 600;'>1</a>";
        if ($start_page > 2) {
            echo "<span style='color: #6b7280; padding: 8px 4px;'>...</span>";
        }
    }
    
    for ($i = $start_page; $i <= $end_page; $i++) {
        if ($i == $current_page) {
            echo "<span style='background: #3b82f6; color: white; padding: 8px 12px; border-radius: 6px; font-weight: 600;'>{$i}</span>";
        } else {
            $page_url = $CFG->wwwroot . "/theme/remui_kids/school_manager/enrollments.php?" . http_build_query(array_merge($_GET, ['page' => $i]));
            echo "<a href='{$page_url}' style='background: #f3f4f6; color: #374151; padding: 8px 12px; border-radius: 6px; text-decoration: none; font-weight: 600;'>{$i}</a>";
        }
    }
    
    if ($end_page < $total_pages) {
        if ($end_page < $total_pages - 1) {
            echo "<span style='color: #6b7280; padding: 8px 4px;'>...</span>";
        }
        $last_url = $CFG->wwwroot . "/theme/remui_kids/school_manager/enrollments.php?" . http_build_query(array_merge($_GET, ['page' => $total_pages]));
        echo "<a href='{$last_url}' style='background: #f3f4f6; color: #374151; padding: 8px 12px; border-radius: 6px; text-decoration: none; font-weight: 600;'>{$total_pages}</a>";
    }
    
    // Next button
    if ($current_page < $total_pages) {
        $next_page = $current_page + 1;
        $next_url = $CFG->wwwroot . "/theme/remui_kids/school_manager/enrollments.php?" . http_build_query(array_merge($_GET, ['page' => $next_page]));
        echo "<a href='{$next_url}' style='background: #f3f4f6; color: #374151; padding: 8px 12px; border-radius: 6px; text-decoration: none; font-weight: 600; display: flex; align-items: center; gap: 4px;'>";
        echo "Next <i class='fa fa-chevron-right'></i>";
        echo "</a>";
    } else {
        echo "<span style='background: #f3f4f6; color: #9ca3af; padding: 8px 12px; border-radius: 6px; font-weight: 600; display: flex; align-items: center; gap: 4px;'>";
        echo "Next <i class='fa fa-chevron-right'></i>";
        echo "</span>";
    }
    
    echo "</div>";
}

echo "</div>"; // End enrollments-section

echo "</div>"; // End main-content
echo "</div>"; // End school-manager-main-content

echo $OUTPUT->footer();
?>

