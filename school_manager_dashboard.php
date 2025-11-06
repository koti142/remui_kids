<?php
/**
 * School Manager Dashboard
 * Dedicated dashboard for school managers/company managers with sidebar navigation
 */

require_once('../../config.php');
require_login();

// Get current user and check if they are a company manager
global $USER, $DB, $OUTPUT, $CFG;

// Check if user has company manager role
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

// If not a company manager, redirect to appropriate page
if (!$is_company_manager) {
    redirect($CFG->wwwroot . '/my/', 'You do not have permission to access the School Manager Dashboard.', null, \core\output\notification::NOTIFY_ERROR);
}

// Set page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/school_manager_dashboard.php');
$PAGE->set_title('School Manager Dashboard');
$PAGE->set_heading('School Manager Dashboard');

// Get school/company information for the current user
$company_info = null;
if ($is_company_manager) {
    // Check if company tables exist
    if ($DB->get_manager()->table_exists('company') && $DB->get_manager()->table_exists('company_users')) {
        // Get company information for the current user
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
    if ($company_info) {
        // Check if company_logo table exists
        if ($DB->get_manager()->table_exists('company_logo')) {
            $company_logo = $DB->get_record('company_logo', ['companyid' => $company_info->id]);
            if ($company_logo) {
                $company_info->logo_filename = $company_logo->filename;
                $company_info->logo_filepath = $CFG->dataroot . '/company/' . $company_info->id . '/' . $company_logo->filename;
            }
        }
    }
}

// Handle AJAX requests for dashboard stats
if (isset($_GET['action']) && $_GET['action'] === 'get_dashboard_stats') {
    header('Content-Type: application/json');
    
    try {
        $company_id = $company_info ? $company_info->id : null;
        
        // Get statistics for the school/company
        $total_teachers = 0;
        $total_students = 0;
        $total_courses = 0;
        $active_enrollments = 0;
        
        if ($company_id && $DB->get_manager()->table_exists('company_users')) {
            // Count total teachers in this company using the SAME logic as teacher_management.php
            $teacher_roles = ['teacher', 'editingteacher', 'coursecreator'];
            $role_ids = [];
            
            foreach ($teacher_roles as $role_shortname) {
                $role = $DB->get_record('role', ['shortname' => $role_shortname]);
                if ($role) {
                    $role_ids[] = $role->id;
                }
            }
            
            $total_teachers = 0;
            if (!empty($role_ids)) {
                $role_ids_str = implode(',', $role_ids);
                $total_teachers = $DB->count_records_sql(
                    "SELECT COUNT(DISTINCT u.id) 
                     FROM {user} u
                     JOIN {company_users} cu ON u.id = cu.userid
                     JOIN {role_assignments} ra ON u.id = ra.userid
                     JOIN {role} r ON r.id = ra.roleid
                     WHERE cu.companyid = ? AND ra.roleid IN ($role_ids_str) AND u.deleted = 0",
                    [$company_id]
                );
            }
            
            // Debug: Log the AJAX count for verification
            error_log("Dashboard AJAX Teacher Count: " . $total_teachers . " for company_id: " . $company_id);
            
            // Count enrolled/active teachers (educators who are actively enrolled in courses)
            $enrolled_teachers = $DB->count_records_sql(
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
            
            // Count students in this company using the SAME logic as student_management.php (AJAX)
            $ajax_students = [];
            try {
                // First try the IOMAD approach (company_users table exists) - SAME AS STUDENT MANAGEMENT
                if ($DB->get_manager()->table_exists('company_users')) {
                    // Primary query: Students in company_users with student role
                    $ajax_students = $DB->get_records_sql(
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
                    error_log("Dashboard AJAX: Found " . count($ajax_students) . " students using IOMAD approach for company ID: " . $company_id);
                    
                    // If no students found, try alternative approach: Students in company_users (any role)
                    if (empty($ajax_students)) {
                        error_log("Dashboard AJAX: No students found with student role, trying alternative query...");
                        $alternative_ajax_students = $DB->get_records_sql(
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
                        
                        if (!empty($alternative_ajax_students)) {
                            error_log("Dashboard AJAX: Found " . count($alternative_ajax_students) . " students using alternative approach (company_users only)");
                            $ajax_students = $alternative_ajax_students;
                        }
                    }
                } else {
                    // Fallback: Get all users with student role (no company association)
                    $ajax_students = $DB->get_records_sql(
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
                    error_log("Dashboard AJAX: Found " . count($ajax_students) . " students using fallback approach (no company association)");
                }
                
                // Count the students array (same as student_management.php)
                $total_students = count($ajax_students);
                
            } catch (Exception $e) {
                error_log("Dashboard AJAX: Error getting students: " . $e->getMessage());
                $ajax_students = [];
                $total_students = 0;
            }
            
            
            // Count enrolled/active teachers (teachers who are actively enrolled in courses)
            $enrolled_teachers = 0;
            foreach ($teacher_roles as $role_shortname) {
                $count = $DB->count_records_sql(
                    "SELECT COUNT(DISTINCT u.id) 
                     FROM {user} u 
                     JOIN {company_users} cu ON u.id = cu.userid 
                     JOIN {role_assignments} ra ON u.id = ra.userid 
                     JOIN {role} r ON ra.roleid = r.id 
                     JOIN {user_enrolments} ue ON u.id = ue.userid 
                     JOIN {enrol} e ON ue.enrolid = e.id 
                     WHERE cu.companyid = ? AND r.shortname = ? AND u.deleted = 0 
                     AND ue.status = 0 AND e.status = 0",
                    [$company_id, $role_shortname]
                );
                $enrolled_teachers += $count;
            }
            // Count students in this company
            $total_students = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT u.id) 
                 FROM {user} u 
                 JOIN {company_users} cu ON u.id = cu.userid 
                 JOIN {role_assignments} ra ON u.id = ra.userid 
                 JOIN {role} r ON ra.roleid = r.id 
                 WHERE cu.companyid = ? AND r.shortname = 'student' AND u.deleted = 0",
                [$company_id]
            );
            
             // Count ONLY courses explicitly assigned to this company (NOT courses available to all schools)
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
                 error_log("Dashboard AJAX: Found " . $total_courses . " courses explicitly assigned to company ID: " . $company_id);
             } else {
                 // Fallback: count all visible courses if company_course table doesn't exist
                 $total_courses = $DB->count_records_sql(
                     "SELECT COUNT(*) FROM {course} WHERE visible = 1 AND id > 1"
                 );
                 error_log("Dashboard AJAX: Company_course table not found, counting all visible courses: " . $total_courses);
             }
            
            // Count active enrollments (students enrolled in company courses - ONLY explicitly assigned courses)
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
                error_log("Dashboard AJAX: Found " . $active_enrollments . " active enrollments for company ID: " . $company_id);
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
                error_log("Dashboard AJAX: Company_course table not found, counting all active enrollments: " . $active_enrollments);
            }
        }
        
        echo json_encode([
            'status' => 'success',
            'total_teachers' => $total_teachers,
            'enrolled_teachers' => $enrolled_teachers,
            'total_students' => $total_students,
            'total_courses' => $total_courses,
            'active_enrollments' => $active_enrollments,
            'company_name' => $company_info ? $company_info->name : 'Unknown School',
            'timestamp' => date('Y-m-d H:i:s')
        ]);
        
    } catch (Exception $e) {
        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ]);
    }
    exit;
}

// Get initial dashboard statistics
$total_teachers = 0;
$total_students = 0;
$total_courses = 0;
$active_enrollments = 0;

if ($company_info && $DB->get_manager()->table_exists('company_users')) {
    $company_id = $company_info->id;
    
    // ULTRA-STRICT TEACHER COUNT LOGIC - Only count teachers with roles that actually belong to this school
    $total_teachers = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u
         INNER JOIN {company_users} cu ON u.id = cu.userid AND cu.companyid = ? AND cu.managertype = 0
         INNER JOIN {role_assignments} ra ON u.id = ra.userid
         INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname IN ('teacher', 'editingteacher', 'coursecreator')
         WHERE u.deleted = 0",
        [$company_id]
    );
    
    error_log("Dashboard ULTRA-STRICT Teacher Count: " . $total_teachers . " for company_id: " . $company_id);
    
    // Debug: Log the count for verification
    error_log("Dashboard Teacher Count: " . $total_teachers . " for company_id: " . $company_id);
    
    // Count enrolled/active teachers (educators who are actively enrolled in courses)
    $enrolled_teachers = $DB->count_records_sql(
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
            error_log("Dashboard: Found " . count($students) . " students using IOMAD approach for company ID: " . $company_id);
            
            // If no students found, try alternative approach: Students in company_users (any role)
            if (empty($students)) {
                error_log("Dashboard: No students found with student role, trying alternative query...");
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
                    error_log("Dashboard: Found " . count($alternative_students) . " students using alternative approach (company_users only)");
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
            error_log("Dashboard: Found " . count($students) . " students using fallback approach (no company association)");
        }
        
        // Count the students array (same as student_management.php)
        $total_students = count($students);
        
    } catch (Exception $e) {
        error_log("Dashboard: Error getting students: " . $e->getMessage());
        $students = [];
        $total_students = 0;
    }
    
    
    // Count enrolled/active teachers (teachers who are actively enrolled in courses)
    $enrolled_teachers = 0;
    foreach ($teacher_roles as $role_shortname) {
        $count = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT u.id) 
             FROM {user} u 
             JOIN {company_users} cu ON u.id = cu.userid 
             JOIN {role_assignments} ra ON u.id = ra.userid 
             JOIN {role} r ON ra.roleid = r.id 
             JOIN {user_enrolments} ue ON u.id = ue.userid 
             JOIN {enrol} e ON ue.enrolid = e.id 
             WHERE cu.companyid = ? AND r.shortname = ? AND u.deleted = 0 
             AND ue.status = 0 AND e.status = 0",
            [$company_id, $role_shortname]
        );
        $enrolled_teachers += $count;
    }
    $total_students = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         JOIN {role_assignments} ra ON u.id = ra.userid 
         JOIN {role} r ON ra.roleid = r.id 
         WHERE cu.companyid = ? AND r.shortname = 'student' AND u.deleted = 0",
        [$company_id]
    );
    
     // Count ONLY courses explicitly assigned to this company (NOT courses available to all schools)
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
         error_log("Dashboard: Found " . $total_courses . " courses explicitly assigned to company ID: " . $company_id);
     } else {
         // Fallback: count all visible courses if company_course table doesn't exist
         $total_courses = $DB->count_records_sql(
             "SELECT COUNT(*) FROM {course} WHERE visible = 1 AND id > 1"
         );
         error_log("Dashboard: Company_course table not found, counting all visible courses: " . $total_courses);
     }
    
    // Count active enrollments (students enrolled in company courses - ONLY explicitly assigned courses)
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
        error_log("Dashboard: Found " . $active_enrollments . " active enrollments for company ID: " . $company_id);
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
        error_log("Dashboard: Company_course table not found, counting all active enrollments: " . $active_enrollments);
    }
}

// Debug: Log all variables before template context
error_log("Dashboard Variables - total_teachers: " . $total_teachers . ", total_students: " . $total_students . ", total_courses: " . $total_courses . ", active_enrollments: " . $active_enrollments);

// Add debug output to the page to see what's being passed to template
echo "<!-- DEBUG: total_teachers = " . $total_teachers . " -->";
echo "<!-- DEBUG: total_students = " . $total_students . " -->";
echo "<!-- DEBUG: total_courses = " . $total_courses . " -->";
echo "<!-- DEBUG: active_enrollments = " . $active_enrollments . " -->";

// Prepare template data (includes sidebar data)
$templatecontext = [
    'company_name' => $company_info ? $company_info->name : 'School Dashboard',
    'company_info' => $company_info,
    'company_logo_url' => $company_info && isset($company_info->logo_filename) 
        ? $CFG->wwwroot . '/theme/remui_kids/get_company_logo.php?id=' . $company_info->id 
        : null,
    'has_logo' => $company_info && isset($company_info->logo_filename),
    'total_teachers' => $total_teachers,
    'enrolled_teachers' => $enrolled_teachers,
    'total_students' => $total_students,
    'total_courses' => $total_courses,
    'active_enrollments' => $active_enrollments,
    'config' => [
        'wwwroot' => $CFG->wwwroot
    ],
    'user_info' => [
        'fullname' => fullname($USER),
        'email' => $USER->email
    ]
];

echo $OUTPUT->header();

// School Manager Sidebar Navigation
$sidebarcontext = [
    'company_name' => $company_info ? $company_info->name : 'School Dashboard',
    'company_logo_url' => $company_info && isset($company_info->logo_filename) 
        ? $CFG->wwwroot . '/theme/remui_kids/get_company_logo.php?id=' . $company_info->id 
        : null,
    'has_logo' => $company_info && isset($company_info->logo_filename),
    'user_info' => [
        'fullname' => fullname($USER),
        'email' => $USER->email,
        'id' => $USER->id
    ],
    'config' => [
        'wwwroot' => $CFG->wwwroot
    ],
    'dashboard_active' => true,
    'sesskey' => sesskey()
];

echo $OUTPUT->render_from_template('theme_remui_kids/school_manager_sidebar', $sidebarcontext);

// Main content area
echo "<div class='school-manager-main-content'>";

// Dashboard content will be rendered here
echo $OUTPUT->render_from_template('theme_remui_kids/school_manager_dashboard', $templatecontext);

echo "</div>"; // End school-manager-main-content

// Add CSS for school manager main content
echo "<style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
    
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }
    
    body {
        font-family: 'Inter', sans-serif;
        background: #f8f9fa;
        min-height: 100vh;
        overflow-x: hidden;
    }
    
    /* Main content area */
    .school-manager-main-content {
        position: fixed;
        top: 0;
        left: 280px;
        width: calc(100vw - 280px);
        height: 100vh;
        background-color: #f8f9fa;
        overflow-y: auto;
        z-index: 99;
        will-change: transform;
        backface-visibility: hidden;
        padding-top: 80px;
        margin-top: 0;
        padding-left: 0;
        padding-right: 0;
    }
    
    
    /* Mobile responsive */
    @media (max-width: 768px) {
        .school-manager-main-content {
            position: relative;
            left: 0;
            width: 100vw;
            height: auto;
            min-height: 100vh;
            padding-top: 20px;
        }
    }
</style>";

echo $OUTPUT->footer();
?>
