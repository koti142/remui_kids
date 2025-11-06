<?php
/**
 * Course Reports - School Manager
 * Main course reports menu page
 */

require_once(__DIR__ . '/../../../config.php');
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

// Get company information for the current user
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

// Get all courses for this company with detailed statistics for tabs
$courses_data = [];
if ($company_info) {
    $courses = $DB->get_records_sql(
        "SELECT c.id, c.fullname, c.shortname, c.startdate, c.visible, c.timecreated
         FROM {course} c
         INNER JOIN {company_course} comp_c ON c.id = comp_c.courseid
         WHERE c.visible = 1 
         AND c.id > 1 
         AND comp_c.companyid = ?
         ORDER BY c.fullname ASC",
        [$company_info->id]
    );
    
    foreach ($courses as $course) {
        // Get enrollment statistics
        $total_enrolled = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT u.id) 
             FROM {user} u
             INNER JOIN {user_enrolments} ue ON ue.userid = u.id
             INNER JOIN {enrol} e ON e.id = ue.enrolid
             INNER JOIN {company_users} cu ON cu.userid = u.id
             INNER JOIN {role_assignments} ra ON ra.userid = u.id
             INNER JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = 50 AND ctx.instanceid = e.courseid
             INNER JOIN {role} r ON r.id = ra.roleid
             WHERE e.courseid = ? 
             AND ue.status = 0
             AND cu.companyid = ?
             AND r.shortname = 'student'
             AND u.deleted = 0
             AND u.suspended = 0",
            [$course->id, $company_info->id]
        );
        
        // Get completed count
        $completed = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT u.id)
             FROM {user} u
             INNER JOIN {course_completions} cc ON cc.userid = u.id
             INNER JOIN {company_users} cu ON cu.userid = u.id
             INNER JOIN {role_assignments} ra ON ra.userid = u.id
             INNER JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = 50 AND ctx.instanceid = cc.course
             INNER JOIN {role} r ON r.id = ra.roleid
             WHERE cc.course = ? 
             AND cc.timecompleted IS NOT NULL
             AND cu.companyid = ?
             AND r.shortname = 'student'
             AND u.deleted = 0
             AND u.suspended = 0",
            [$course->id, $company_info->id]
        );
        
        // Get activity count (recent access)
        $active_students = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT u.id)
             FROM {user} u
             INNER JOIN {user_enrolments} ue ON ue.userid = u.id
             INNER JOIN {enrol} e ON e.id = ue.enrolid
             INNER JOIN {company_users} cu ON cu.userid = u.id
             INNER JOIN {role_assignments} ra ON ra.userid = u.id
             INNER JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = 50 AND ctx.instanceid = e.courseid
             INNER JOIN {role} r ON r.id = ra.roleid
             INNER JOIN {user_lastaccess} ula ON ula.userid = u.id AND ula.courseid = e.courseid
             WHERE e.courseid = ? 
             AND ue.status = 0
             AND cu.companyid = ?
             AND r.shortname = 'student'
             AND u.deleted = 0
             AND u.suspended = 0
             AND ula.timeaccess > ?",
            [$course->id, $company_info->id, strtotime('-30 days')]
        );
        
        // Calculate completion rate
        $completion_rate = $total_enrolled > 0 ? round(($completed / $total_enrolled) * 100, 1) : 0;
        
        $courses_data[] = [
            'id' => $course->id,
            'fullname' => $course->fullname,
            'shortname' => $course->shortname,
            'total_enrolled' => $total_enrolled,
            'completed' => $completed,
            'active_students' => $active_students,
            'completion_rate' => $completion_rate,
            'startdate' => $course->startdate
        ];
    }
}

// Get teacher load distribution for this company
$teacher_load_distribution = [
    'no_load' => 0,      // 0 courses
    'low_load' => 0,     // 1-2 courses
    'medium_load' => 0,  // 3-5 courses
    'high_load' => 0     // More than 5 courses
];

if ($company_info) {
    // Get ALL teachers in this company with their course counts (including 0)
    $teachers_courses = $DB->get_records_sql(
        "SELECT u.id, u.firstname, u.lastname,
                COUNT(DISTINCT CASE WHEN c.visible = 1 AND c.id > 1 THEN ctx.instanceid END) as course_count
         FROM {user} u
         INNER JOIN {company_users} cu ON cu.userid = u.id
         INNER JOIN {role_assignments} ra ON ra.userid = u.id
         INNER JOIN {role} r ON r.id = ra.roleid
         INNER JOIN {context} ctx ON ctx.id = ra.contextid
         LEFT JOIN {course} c ON c.id = ctx.instanceid AND ctx.contextlevel = 50
         LEFT JOIN {company_course} cc ON cc.courseid = c.id AND cc.companyid = cu.companyid
         WHERE cu.companyid = ?
         AND r.shortname IN ('teacher', 'editingteacher')
         AND u.deleted = 0
         AND u.suspended = 0
         GROUP BY u.id, u.firstname, u.lastname
         ORDER BY course_count DESC",
        [$company_info->id]
    );
    
    // Categorize teachers by course load (including 0 courses)
    foreach ($teachers_courses as $teacher) {
        if ($teacher->course_count == 0) {
            $teacher_load_distribution['no_load']++;
        } elseif ($teacher->course_count >= 1 && $teacher->course_count <= 2) {
            $teacher_load_distribution['low_load']++;
        } elseif ($teacher->course_count >= 3 && $teacher->course_count <= 5) {
            $teacher_load_distribution['medium_load']++;
        } elseif ($teacher->course_count > 5) {
            $teacher_load_distribution['high_load']++;
        }
    }
    
    $teacher_load_distribution['total'] = count($teachers_courses);
}

// Get teacher performance data for this company
$teacher_performance_data = [];
if ($company_info) {
    // Get ALL teachers from this school (including those without courses)
    $teachers_list = $DB->get_records_sql(
        "SELECT DISTINCT u.id, u.firstname, u.lastname
         FROM {user} u
         INNER JOIN {company_users} cu ON cu.userid = u.id
         INNER JOIN {role_assignments} ra ON ra.userid = u.id
         INNER JOIN {context} ctx ON ctx.id = ra.contextid
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ?
         AND r.shortname IN ('teacher', 'editingteacher')
         AND u.deleted = 0
         AND u.suspended = 0
         ORDER BY u.lastname ASC, u.firstname ASC",
        [$company_info->id]
    );
    
    foreach ($teachers_list as $teacher) {
        // Get courses where this teacher is assigned to THIS SCHOOL ONLY
        $teacher_courses = $DB->get_records_sql(
            "SELECT DISTINCT c.id
             FROM {course} c
             INNER JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = 50
             INNER JOIN {role_assignments} ra ON ra.contextid = ctx.id
             INNER JOIN {role} r ON r.id = ra.roleid
             INNER JOIN {company_course} cc ON cc.courseid = c.id
             WHERE ra.userid = ?
             AND r.shortname IN ('teacher', 'editingteacher')
             AND cc.companyid = ?
             AND c.visible = 1
             AND c.id > 1",
            [$teacher->id, $company_info->id]
        );
        
        // Count courses taught at THIS school
        $courses_taught = count($teacher_courses);
        
        // Get course IDs for IN clause
        $course_ids = array_keys($teacher_courses);
        
        if (!empty($course_ids)) {
            list($insql, $params) = $DB->get_in_or_equal($course_ids, SQL_PARAMS_NAMED);
            $params['companyid'] = $company_info->id;
            
            // Count UNIQUE students across ALL courses taught by this teacher (no duplicates)
            $total_students = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT u.id)
                 FROM {user} u
                 INNER JOIN {company_users} cu ON cu.userid = u.id
                 INNER JOIN {user_enrolments} ue ON ue.userid = u.id
                 INNER JOIN {enrol} e ON e.id = ue.enrolid
                 INNER JOIN {role_assignments} ra ON ra.userid = u.id
                 INNER JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.instanceid = e.courseid
                 INNER JOIN {role} r ON r.id = ra.roleid
                 WHERE e.courseid $insql
                 AND cu.companyid = :companyid
                 AND ue.status = 0
                 AND r.shortname = 'student'
                 AND u.deleted = 0
                 AND u.suspended = 0",
                $params
            );
            
            // Count UNIQUE completed students across ALL courses taught by this teacher
            $completed_students = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT u.id)
                 FROM {user} u
                 INNER JOIN {company_users} cu ON cu.userid = u.id
                 INNER JOIN {course_completions} cc ON cc.userid = u.id
                 INNER JOIN {role_assignments} ra ON ra.userid = u.id
                 INNER JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.instanceid = cc.course
                 INNER JOIN {role} r ON r.id = ra.roleid
                 WHERE cc.course $insql
                 AND cu.companyid = :companyid
                 AND cc.timecompleted IS NOT NULL
                 AND r.shortname = 'student'
                 AND u.deleted = 0
                 AND u.suspended = 0",
                $params
            );
        } else {
            $total_students = 0;
            $completed_students = 0;
        }
        
        // Calculate performance score (0-100)
        // Factors: courses taught (30%), completion rate (40%), student engagement (30%)
        $courses_score = min(($courses_taught / 5) * 30, 30); // Max 30 points for 5+ courses
        $completion_rate = $total_students > 0 ? ($completed_students / $total_students) : 0;
        $completion_score = $completion_rate * 40; // Max 40 points
        $engagement_score = min(($total_students / 20) * 30, 30); // Max 30 points for 20+ students
        
        $performance_score = round($courses_score + $completion_score + $engagement_score, 1);
        
        // Add ALL teachers from this school (including those with 0 courses)
        $teacher_performance_data[] = [
            'id' => $teacher->id,
            'name' => fullname($teacher),
            'courses_taught' => $courses_taught,
            'total_students' => $total_students,
            'completed_students' => $completed_students,
            'completion_rate' => round($completion_rate * 100, 1),
            'performance_score' => $performance_score
        ];
    }
}

// Get login trend data for students and teachers (last 30 days)
$login_trend_data = [
    'student_logins' => [],
    'teacher_logins' => [],
    'dates' => []
];

if ($company_info) {
    // Generate last 30 days dates
    $dates = [];
    for ($i = 29; $i >= 0; $i--) {
        $dates[] = date('Y-m-d', strtotime("-$i days"));
    }
    $login_trend_data['dates'] = $dates;
    
    // Calculate the timestamp for 30 days ago
    $thirty_days_ago = strtotime("-30 days");
    
    // Get all student logins in the last 30 days
    $student_login_records = $DB->get_records_sql(
        "SELECT DISTINCT u.id, u.lastaccess
         FROM {user} u
         INNER JOIN {company_users} cu ON cu.userid = u.id
         INNER JOIN {role_assignments} ra ON ra.userid = u.id
         INNER JOIN {context} ctx ON ctx.id = ra.contextid
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ?
         AND r.shortname = 'student'
         AND u.deleted = 0
         AND u.suspended = 0
         AND u.lastaccess >= ?",
        [$company_info->id, $thirty_days_ago]
    );
    
    // Get all teacher logins in the last 30 days
    $teacher_login_records = $DB->get_records_sql(
        "SELECT DISTINCT u.id, u.lastaccess
         FROM {user} u
         INNER JOIN {company_users} cu ON cu.userid = u.id
         INNER JOIN {role_assignments} ra ON ra.userid = u.id
         INNER JOIN {context} ctx ON ctx.id = ra.contextid
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ?
         AND r.shortname IN ('teacher', 'editingteacher', 'manager')
         AND u.deleted = 0
         AND u.suspended = 0
         AND u.lastaccess >= ?",
        [$company_info->id, $thirty_days_ago]
    );
    
    // Count logins per day for students
    foreach ($dates as $date) {
        $count = 0;
        $date_start = strtotime($date . ' 00:00:00');
        $date_end = strtotime($date . ' 23:59:59');
        
        foreach ($student_login_records as $record) {
            if ($record->lastaccess >= $date_start && $record->lastaccess <= $date_end) {
                $count++;
            }
        }
        $login_trend_data['student_logins'][] = $count;
    }
    
    // Count logins per day for teachers
    foreach ($dates as $date) {
        $count = 0;
        $date_start = strtotime($date . ' 00:00:00');
        $date_end = strtotime($date . ' 23:59:59');
        
        foreach ($teacher_login_records as $record) {
            if ($record->lastaccess >= $date_start && $record->lastaccess <= $date_end) {
                $count++;
            }
        }
        $login_trend_data['teacher_logins'][] = $count;
    }
}

// Get user role distribution for this company
$user_distribution = [];
if ($company_info) {
    // Count students
    $students_count = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id)
         FROM {user} u
         INNER JOIN {company_users} cu ON cu.userid = u.id
         INNER JOIN {role_assignments} ra ON ra.userid = u.id
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ?
         AND r.shortname = 'student'
         AND u.deleted = 0
         AND u.suspended = 0",
        [$company_info->id]
    );
    
    // Count teachers (including editing teachers)
    $teachers_count = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id)
         FROM {user} u
         INNER JOIN {company_users} cu ON cu.userid = u.id
         INNER JOIN {role_assignments} ra ON ra.userid = u.id
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ?
         AND r.shortname IN ('teacher', 'editingteacher')
         AND u.deleted = 0
         AND u.suspended = 0",
        [$company_info->id]
    );
    
    // Count managers
    $managers_count = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id)
         FROM {user} u
         INNER JOIN {company_users} cu ON cu.userid = u.id
         WHERE cu.companyid = ?
         AND cu.managertype = 1
         AND u.deleted = 0
         AND u.suspended = 0",
        [$company_info->id]
    );
    
    $user_distribution = [
        'students' => $students_count,
        'teachers' => $teachers_count,
        'managers' => $managers_count,
        'total' => $students_count + $teachers_count + $managers_count
    ];
}

// Get comprehensive student analytics data
$student_analytics = [
    'total_students' => 0,
    'active_students' => 0,
    'enrolled_students' => 0,
    'completed_courses' => 0,
    'in_progress' => 0,
    'not_started' => 0,
    'average_completion_rate' => 0,
    'students_by_course' => [],
    'performance_distribution' => [
        'excellent' => 0,  // 80-100% completion
        'good' => 0,       // 60-79% completion
        'average' => 0,    // 40-59% completion
        'poor' => 0        // 0-39% completion
    ]
];

if ($company_info) {
    // Total students in school
    $student_analytics['total_students'] = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id)
         FROM {user} u
         INNER JOIN {company_users} cu ON cu.userid = u.id
         INNER JOIN {role_assignments} ra ON ra.userid = u.id
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ?
         AND r.shortname = 'student'
         AND u.deleted = 0
         AND u.suspended = 0",
        [$company_info->id]
    );
    
    // Active students (last 30 days)
    $student_analytics['active_students'] = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id)
         FROM {user} u
         INNER JOIN {company_users} cu ON cu.userid = u.id
         INNER JOIN {role_assignments} ra ON ra.userid = u.id
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ?
         AND r.shortname = 'student'
         AND u.deleted = 0
         AND u.suspended = 0
         AND u.lastaccess >= ?",
        [$company_info->id, strtotime('-30 days')]
    );
    
    // Students with at least one enrollment
    $student_analytics['enrolled_students'] = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id)
         FROM {user} u
         INNER JOIN {company_users} cu ON cu.userid = u.id
         INNER JOIN {user_enrolments} ue ON ue.userid = u.id
         INNER JOIN {enrol} e ON e.id = ue.enrolid
         INNER JOIN {role_assignments} ra ON ra.userid = u.id
         INNER JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.instanceid = e.courseid
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ?
         AND ue.status = 0
         AND r.shortname = 'student'
         AND u.deleted = 0
         AND u.suspended = 0",
        [$company_info->id]
    );
    
    // Get all students with their completion data
    $students_list = $DB->get_records_sql(
        "SELECT DISTINCT u.id, u.firstname, u.lastname
         FROM {user} u
         INNER JOIN {company_users} cu ON cu.userid = u.id
         INNER JOIN {role_assignments} ra ON ra.userid = u.id
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ?
         AND r.shortname = 'student'
         AND u.deleted = 0
         AND u.suspended = 0",
        [$company_info->id]
    );
    
    foreach ($students_list as $student) {
        // Get student's enrolled courses
        $enrolled_courses = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT e.courseid)
             FROM {user_enrolments} ue
             INNER JOIN {enrol} e ON e.id = ue.enrolid
             WHERE ue.userid = ?
             AND ue.status = 0",
            [$student->id]
        );
        
        if ($enrolled_courses == 0) {
            $student_analytics['not_started']++;
            continue;
        }
        
        // Get completed courses
        $completed_courses = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT cc.course)
             FROM {course_completions} cc
             WHERE cc.userid = ?
             AND cc.timecompleted IS NOT NULL",
            [$student->id]
        );
        
        $completion_rate = $enrolled_courses > 0 ? ($completed_courses / $enrolled_courses) * 100 : 0;
        
        if ($completed_courses == $enrolled_courses && $enrolled_courses > 0) {
            $student_analytics['completed_courses']++;
        } elseif ($completed_courses > 0) {
            $student_analytics['in_progress']++;
        } else {
            $student_analytics['in_progress']++;
        }
        
        // Categorize by performance
        if ($completion_rate >= 80) {
            $student_analytics['performance_distribution']['excellent']++;
        } elseif ($completion_rate >= 60) {
            $student_analytics['performance_distribution']['good']++;
        } elseif ($completion_rate >= 40) {
            $student_analytics['performance_distribution']['average']++;
        } else {
            $student_analytics['performance_distribution']['poor']++;
        }
    }
    
    // Calculate average completion rate
    $total_enrolled_count = $DB->count_records_sql(
        "SELECT COUNT(*)
         FROM {user_enrolments} ue
         INNER JOIN {enrol} e ON e.id = ue.enrolid
         INNER JOIN {user} u ON u.id = ue.userid
         INNER JOIN {company_users} cu ON cu.userid = u.id
         INNER JOIN {role_assignments} ra ON ra.userid = u.id
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ?
         AND r.shortname = 'student'
         AND ue.status = 0
         AND u.deleted = 0
         AND u.suspended = 0",
        [$company_info->id]
    );
    
    $total_completed_count = $DB->count_records_sql(
        "SELECT COUNT(*)
         FROM {course_completions} cc
         INNER JOIN {user} u ON u.id = cc.userid
         INNER JOIN {company_users} cu ON cu.userid = u.id
         INNER JOIN {role_assignments} ra ON ra.userid = u.id
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE cu.companyid = ?
         AND r.shortname = 'student'
         AND cc.timecompleted IS NOT NULL
         AND u.deleted = 0
         AND u.suspended = 0",
        [$company_info->id]
    );
    
    $student_analytics['average_completion_rate'] = $total_enrolled_count > 0 ? 
        round(($total_completed_count / $total_enrolled_count) * 100, 1) : 0;
}

// Get all courses for this company with detailed statistics for pie charts
$course_stats = [];
if ($company_info) {
    $courses = $DB->get_records_sql(
        "SELECT c.id, c.fullname, c.shortname 
         FROM {course} c
         INNER JOIN {company_course} comp_c ON c.id = comp_c.courseid
         WHERE c.visible = 1 
         AND c.id > 1 
         AND comp_c.companyid = ?
         ORDER BY c.fullname ASC",
        [$company_info->id]
    );
    
    foreach ($courses as $course) {
        // Get total enrolled students (students only, no teachers/managers)
        $total_enrolled = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT u.id) 
             FROM {user} u
             INNER JOIN {user_enrolments} ue ON ue.userid = u.id
             INNER JOIN {enrol} e ON e.id = ue.enrolid
             INNER JOIN {company_users} cu ON cu.userid = u.id
             INNER JOIN {role_assignments} ra ON ra.userid = u.id
             INNER JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = 50 AND ctx.instanceid = e.courseid
             INNER JOIN {role} r ON r.id = ra.roleid
             WHERE e.courseid = ? 
             AND ue.status = 0
             AND cu.companyid = ?
             AND r.shortname = 'student'
             AND u.deleted = 0
             AND u.suspended = 0",
            [$course->id, $company_info->id]
        );
        
        // Get completed count (students only)
        $completed = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT u.id)
             FROM {user} u
             INNER JOIN {course_completions} cc ON cc.userid = u.id
             INNER JOIN {company_users} cu ON cu.userid = u.id
             INNER JOIN {role_assignments} ra ON ra.userid = u.id
             INNER JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = 50 AND ctx.instanceid = cc.course
             INNER JOIN {role} r ON r.id = ra.roleid
             WHERE cc.course = ? 
             AND cc.timecompleted IS NOT NULL
             AND cu.companyid = ?
             AND r.shortname = 'student'
             AND u.deleted = 0
             AND u.suspended = 0",
            [$course->id, $company_info->id]
        );
        
        // Get users who have accessed the course (in progress - students only)
        $in_progress = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT u.id)
             FROM {user} u
             INNER JOIN {user_enrolments} ue ON ue.userid = u.id
             INNER JOIN {enrol} e ON e.id = ue.enrolid
             INNER JOIN {company_users} cu ON cu.userid = u.id
             INNER JOIN {role_assignments} ra ON ra.userid = u.id
             INNER JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = 50 AND ctx.instanceid = e.courseid
             INNER JOIN {role} r ON r.id = ra.roleid
             INNER JOIN {user_lastaccess} ula ON ula.userid = u.id AND ula.courseid = e.courseid
             WHERE e.courseid = ? 
             AND ue.status = 0
             AND cu.companyid = ?
             AND r.shortname = 'student'
             AND u.deleted = 0
             AND u.suspended = 0
             AND u.id NOT IN (
                 SELECT cc.userid 
                 FROM {course_completions} cc 
                 WHERE cc.course = ? AND cc.timecompleted IS NOT NULL
             )",
            [$course->id, $company_info->id, $course->id]
        );
        
        // Calculate not started
        $not_started = $total_enrolled - ($completed + $in_progress);
        if ($not_started < 0) $not_started = 0;
        
        // Get active students for this course (last 30 days)
        $active_students_count = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT u.id)
             FROM {user} u
             INNER JOIN {user_enrolments} ue ON ue.userid = u.id
             INNER JOIN {enrol} e ON e.id = ue.enrolid
             INNER JOIN {company_users} cu ON cu.userid = u.id
             INNER JOIN {role_assignments} ra ON ra.userid = u.id
             INNER JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = 50 AND ctx.instanceid = e.courseid
             INNER JOIN {role} r ON r.id = ra.roleid
             INNER JOIN {user_lastaccess} ula ON ula.userid = u.id AND ula.courseid = e.courseid
             WHERE e.courseid = ? 
             AND ue.status = 0
             AND cu.companyid = ?
             AND r.shortname = 'student'
             AND u.deleted = 0
             AND u.suspended = 0
             AND ula.timeaccess > ?",
            [$course->id, $company_info->id, strtotime('-30 days')]
        );
        
        // Calculate activity rate
        $activity_rate = $total_enrolled > 0 ? round(($active_students_count / $total_enrolled) * 100, 1) : 0;
        
        $course_stats[] = [
            'id' => $course->id,
            'fullname' => $course->fullname,
            'shortname' => $course->shortname,
            'completed' => $completed,
            'in_progress' => $in_progress,
            'not_started' => $not_started,
            'total_enrolled' => $total_enrolled,
            'active_students' => $active_students_count,
            'activity_rate' => $activity_rate
        ];
    }
}

// Set page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/school_manager/course_reports.php');
$PAGE->set_title('Course Reports');
$PAGE->set_heading('Course Reports');

// Prepare sidebar context
$sidebarcontext = [
    'company_name' => $company_info ? $company_info->name : 'School',
    'user_info' => [
        'fullname' => fullname($USER),
        'firstname' => $USER->firstname,
        'lastname' => $USER->lastname
    ],
    'current_page' => 'course_reports',
    'course_reports_active' => true,
    'config' => [
        'wwwroot' => $CFG->wwwroot
    ]
];

echo $OUTPUT->header();

// Render sidebar
try {
    echo $OUTPUT->render_from_template('theme_remui_kids/school_manager_sidebar', $sidebarcontext);
} catch (Exception $e) {
    echo "<!-- Sidebar error: " . $e->getMessage() . " -->";
}

?>

<style>
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

.school-manager-main-content {
    position: fixed;
    top: 55px;
    left: 280px;
    right: 0;
    bottom: 0;
    overflow-y: auto;
    background: #f8fafc;
    font-family: 'Inter', sans-serif;
    padding: 20px;
    box-sizing: border-box;
}

.main-content {
    max-width: 1400px;
    margin: 0 auto;
}

.page-header {
    background: linear-gradient(135deg, #e0bbe4 0%, #a7dbd8 100%);
    border-radius: 16px;
    padding: 40px;
    margin-bottom: 30px;
    box-shadow: 0 5px 20px rgba(167, 219, 216, 0.3);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 30px;
}

.page-header-text {
    flex: 1;
}

.page-title {
    font-size: 2.5rem;
    font-weight: 700;
    margin: 0 0 10px 0;
    color: #36454f;
}

.page-subtitle {
    font-size: 1.1rem;
    margin: 0;
    color: #696969;
}

.header-download-section {
    display: flex;
    align-items: center;
    gap: 12px;
    background: rgba(255, 255, 255, 0.9);
    padding: 12px 18px;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.header-download-section .download-label {
    font-size: 0.85rem;
    white-space: nowrap;
}

.header-download-section .download-select {
    min-width: 140px;
    font-size: 0.85rem;
    padding: 6px 10px;
}

.header-download-section .download-btn {
    font-size: 0.85rem;
    padding: 6px 14px;
}

.reports-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: 25px;
    margin-bottom: 30px;
}

.report-card {
    background: white;
    border-radius: 16px;
    padding: 30px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
    transition: all 0.3s ease;
    cursor: pointer;
    text-decoration: none;
    display: block;
}

.report-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
}

.report-card-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 15px;
}

.report-icon {
    width: 60px;
    height: 60px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 28px;
}

.report-icon.green {
    background: linear-gradient(135deg, #d1fae5, #a7f3d0);
    color: #059669;
}

.report-icon.orange {
    background: linear-gradient(135deg, #fed7aa, #fdba74);
    color: #ea580c;
}

.report-icon.indigo {
    background: linear-gradient(135deg, #e0e7ff, #c7d2fe);
    color: #4f46e5;
}

.report-title {
    font-size: 1.4rem;
    font-weight: 700;
    color: #1f2937;
    margin: 0;
}

.report-description {
    color: #6b7280;
    font-size: 0.95rem;
    line-height: 1.6;
    margin: 0;
}

.report-arrow {
    margin-left: auto;
    font-size: 24px;
    color: #9ca3af;
    transition: all 0.3s ease;
}

.report-card:hover .report-arrow {
    color: #667eea;
    transform: translateX(5px);
}

/* Tabs Navigation */
.tabs-container {
    margin-bottom: 30px;
}

.tabs-nav {
    display: flex;
    gap: 10px;
    border-bottom: 2px solid #e5e7eb;
    margin-bottom: 25px;
}

.tab-button {
    padding: 12px 24px;
    background: transparent;
    border: none;
    border-bottom: 3px solid transparent;
    color: #6b7280;
    font-weight: 500;
    font-size: 0.95rem;
    cursor: pointer;
    transition: all 0.3s ease;
    position: relative;
    bottom: -2px;
}

.tab-button:hover {
    color: #3b82f6;
    background: #f9fafb;
}

.tab-button.active {
    color: #3b82f6;
    border-bottom-color: #3b82f6;
    font-weight: 600;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

/* Report Tables */
.report-table-container {
    background: white;
    border-radius: 12px;
    padding: 25px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
    border: 1px solid #e5e7eb;
}

.report-table {
    width: 100%;
    border-collapse: collapse;
}

.report-table thead {
    background: #f9fafb;
    border-bottom: 2px solid #e5e7eb;
}

.report-table th {
    padding: 12px 16px;
    text-align: left;
    font-weight: 600;
    font-size: 0.9rem;
    color: #374151;
    white-space: nowrap;
}

.report-table tbody tr {
    border-bottom: 1px solid #f3f4f6;
    transition: background 0.2s ease;
}

.report-table tbody tr:hover {
    background: #f9fafb;
}

.report-table tbody tr:last-child {
    border-bottom: none;
}

.report-table td {
    padding: 14px 16px;
    font-size: 0.9rem;
    color: #4b5563;
}

.course-name-link {
    color: #3b82f6;
    text-decoration: none;
    font-weight: 600;
}

.course-name-link:hover {
    text-decoration: underline;
    color: #2563eb;
}

.progress-bar {
    width: 100%;
    height: 8px;
    background: #e5e7eb;
    border-radius: 4px;
    overflow: hidden;
}

.progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #3b82f6 0%, #60a5fa 100%);
    border-radius: 4px;
    transition: width 0.3s ease;
}

.status-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 0.8rem;
    font-weight: 500;
}

.status-badge.active {
    background: #d1fae5;
    color: #059669;
}

.status-badge.inactive {
    background: #fee2e2;
    color: #dc2626;
}

.no-data-row {
    text-align: center;
    padding: 40px 20px;
    color: #9ca3af;
    font-size: 1rem;
}

/* Download Section Styles */
.download-section {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 15px 20px;
    background: #ffffff;
    border-radius: 8px;
    border: 1px solid #e5e7eb;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.download-controls {
    display: flex;
    align-items: center;
    gap: 12px;
}

.download-label {
    font-weight: 500;
    color: #4b5563;
    font-size: 0.9rem;
    white-space: nowrap;
}

.download-select {
    padding: 8px 12px;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    font-size: 0.9rem;
    background: white;
    cursor: pointer;
    transition: all 0.2s ease;
    font-family: 'Inter', sans-serif;
    font-weight: 400;
    color: #374151;
    min-width: 200px;
}

.download-select:hover {
    border-color: #9ca3af;
}

.download-select:focus {
    outline: none;
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
}

.download-btn {
    padding: 8px 16px;
    background: #3b82f6;
    color: #ffffff;
    border: none;
    border-radius: 6px;
    font-weight: 500;
    font-size: 0.9rem;
    cursor: pointer;
    transition: all 0.2s ease;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.download-btn:hover {
    background: #2563eb;
    box-shadow: 0 2px 6px rgba(59, 130, 246, 0.3);
}

.download-btn:active {
    transform: scale(0.98);
}

/* Course Summary Cards Styles */
.courses-section {
    margin-top: 40px;
}

.section-title {
    font-size: 1.6rem;
    font-weight: 700;
    color: #1f2937;
    margin-bottom: 18px;
}

.course-summary-card {
    background: white;
    border-radius: 12px;
    padding: 20px 25px;
    margin-bottom: 20px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
    display: flex;
    gap: 25px;
    align-items: center;
    min-height: 180px;
}

.course-info {
    flex: 1;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.course-name {
    font-size: 1.3rem;
    font-weight: 700;
    color: #1f2937;
    margin: 0 0 12px 0;
    line-height: 1.3;
}

.course-stats-row {
    display: flex;
    gap: 15px;
    margin-bottom: 15px;
    flex-wrap: wrap;
    align-items: center;
}

.stat-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px;
    background: #059669;
    color: white;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.9rem;
    box-shadow: 0 2px 6px rgba(5, 150, 105, 0.2);
}

.stat-badge.active-badge {
    background: #3b82f6;
    box-shadow: 0 2px 6px rgba(59, 130, 246, 0.2);
}

.stat-badge i {
    font-size: 1rem;
}

.stat-item {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.stat-item-label {
    font-size: 0.75rem;
    color: #6b7280;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.stat-item-value {
    font-size: 1.1rem;
    color: #1f2937;
    font-weight: 700;
}

.stat-item-value .unit {
    font-size: 0.85rem;
    color: #6b7280;
    font-weight: 500;
}

.activity-rate-display {
    display: flex;
    align-items: center;
    gap: 10px;
}

.activity-progress-bar {
    width: 100px;
    height: 8px;
    background: #e5e7eb;
    border-radius: 4px;
    overflow: hidden;
}

.activity-progress-fill {
    height: 100%;
    background: #3b82f6;
    border-radius: 4px;
    transition: width 0.3s ease;
}

.activity-percentage {
    font-size: 0.9rem;
    font-weight: 600;
    color: #374151;
    white-space: nowrap;
}

.course-buttons {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.course-btn {
    padding: 8px 16px;
    border: 2px solid #667eea;
    background: white;
    color: #667eea;
    border-radius: 6px;
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-block;
    white-space: nowrap;
}

.course-btn:hover {
    background: #667eea;
    color: white;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.25);
}

.course-chart-section {
    flex: 0 0 auto;
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 12px 18px;
    background: #f8fafc;
    border-radius: 10px;
    position: relative;
}

.chart-display-wrapper {
    display: flex;
    flex-direction: row;
    align-items: center;
    gap: 20px;
}

.chart-legend {
    display: flex;
    flex-direction: column;
    gap: 6px;
    text-align: left;
    flex-shrink: 0;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.85rem;
    color: #4b5563;
    white-space: nowrap;
}

.legend-color {
    width: 14px;
    height: 14px;
    border-radius: 3px;
    flex-shrink: 0;
}

.legend-color.completed {
    background: #10b981;
}

.legend-color.in-progress {
    background: #3b82f6;
}

.legend-color.not-started {
    background: #ef4444;
}

.chart-container {
    position: relative;
    width: 130px;
    height: 130px;
    flex-shrink: 0;
}

.chart-data-table {
    background: white;
    border-radius: 6px;
    padding: 10px 12px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
    min-width: 180px;
    flex-shrink: 0;
}

.show-data-link {
    color: #667eea;
    font-size: 0.8rem;
    cursor: pointer;
    text-decoration: none;
    font-weight: 500;
    margin-top: 10px;
    display: block;
    text-align: center;
}

.show-data-link:hover {
    text-decoration: underline;
}

.no-courses-message {
    text-align: center;
    padding: 40px 20px;
    color: #9ca3af;
    font-size: 1rem;
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
}

@media (max-width: 968px) {
    .course-summary-card {
        flex-direction: column;
        min-height: auto;
        padding: 18px 20px;
    }
    
    .course-chart-section {
        width: 100%;
    }
    
    .chart-display-wrapper {
        flex-direction: column;
    }
}

@media (max-width: 768px) {
    .school-manager-main-content {
        left: 0;
        width: 100%;
    }
    
    .page-header {
        padding: 30px 20px;
        flex-direction: column;
        align-items: flex-start;
        gap: 20px;
    }
    
    .page-title {
        font-size: 2rem;
    }
    
    .header-download-section {
        width: 100%;
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
    }
    
    .header-download-section .download-select,
    .header-download-section .download-btn {
        width: 100%;
    }
    
    .reports-grid {
        grid-template-columns: 1fr;
    }
    
    .tabs-nav {
        flex-direction: column;
        gap: 5px;
        border-bottom: none;
    }
    
    .tab-button {
        width: 100%;
        text-align: left;
        border-bottom: 1px solid #e5e7eb;
        border-radius: 6px;
        bottom: 0;
    }
    
    .tab-button.active {
        background: #eff6ff;
        border-color: #3b82f6;
    }
    
    .report-table-container {
        padding: 15px;
    }
    
    .report-table {
        font-size: 0.85rem;
    }
    
    .report-table th,
    .report-table td {
        padding: 10px 8px;
    }
    
    .download-section {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
    }
    
    .download-controls {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
    }
    
    .download-select,
    .download-btn {
        width: 100%;
        min-width: auto;
    }
    
    .course-summary-card {
        flex-direction: column;
        min-height: auto;
        padding: 18px 20px;
    }
    
    .course-name {
        font-size: 1.2rem;
        margin-bottom: 10px;
    }
    
    .course-buttons {
        flex-direction: column;
        width: 100%;
    }
    
    .course-btn {
        width: 100%;
        text-align: center;
    }
    
    .course-chart-section {
        width: 100%;
        padding: 15px;
    }
    
    .chart-display-wrapper {
        flex-direction: column;
    }
    
    .chart-legend {
        margin-bottom: 15px;
    }
    
    .chart-container {
        width: 120px;
        height: 120px;
    }
    
    .chart-data-table {
        width: 100%;
        min-width: auto;
    }
}
</style>

<div class="school-manager-main-content">
    <div class="main-content">
        
        <!-- Page Header -->
        <div class="page-header">
            <div class="page-header-text">
            <h1 class="page-title">Course Reports</h1>
            <p class="page-subtitle">Access comprehensive course reports and analytics for <?php echo htmlspecialchars($company_info ? $company_info->name : 'your school'); ?></p>
        </div>
        
            <!-- Universal Download Section -->
            <div class="header-download-section">
                <span class="download-label">Download as</span>
                <select class="download-select" id="universalDownloadFormat">
                    <option value="csv">CSV</option>
                    <option value="excel">Excel</option>
                </select>
                <button class="download-btn" onclick="downloadCurrentTab()">
                    <i class="fa fa-download"></i> Download
                </button>
            </div>
        </div>
        
        <!-- Tabbed Reports -->
        <div class="tabs-container">
            <div class="tabs-nav">
                <button class="tab-button active" onclick="switchTab('courses')">
                    <i class="fa fa-book"></i> Courses Report
                </button>
                <button class="tab-button" onclick="switchTab('activity')">
                    <i class="fa fa-chart-line"></i> Course Activity Report
                </button>
                <button class="tab-button" onclick="switchTab('completion')">
                    <i class="fa fa-check-circle"></i> Course Completion
                </button>
                <button class="tab-button" onclick="switchTab('distribution')">
                    <i class="fa fa-chart-pie"></i> User Distribution
                </button>
                <button class="tab-button" onclick="switchTab('schooloverview')">
                    <i class="fa fa-school"></i> School Overview
                </button>
                <button class="tab-button" onclick="switchTab('teacherload')">
                    <i class="fa fa-chalkboard-teacher"></i> Teacher Load Report
                </button>
                <button class="tab-button" onclick="switchTab('loginreports')">
                    <i class="fa fa-sign-in-alt"></i> Login Reports
                </button>
                    </div>
            
            <!-- Tab Content: Courses Report (Default - Shows Pie Charts) -->
            <div id="tab-courses" class="tab-content active">
                <div class="courses-section" style="margin-top: 0;">
                    <h2 class="section-title">Course Summary Reports</h2>
                    
                    <?php if (empty($course_stats)): ?>
                        <div class="no-courses-message">
                            <i class="fa fa-book" style="font-size: 3rem; margin-bottom: 15px; color: #d1d5db;"></i>
                            <p>No courses assigned to this school yet.</p>
                    </div>
                    <?php else: ?>
                        <?php foreach ($course_stats as $course): ?>
                            <div class="course-summary-card">
                                <!-- Left side: Course Info -->
                                <div class="course-info">
                                    <h3 class="course-name" style="margin-bottom: 10px;"><?php echo htmlspecialchars($course['fullname']); ?></h3>
                                    
                                    <!-- Activity Rate Progress Bar (Below Course Name) -->
                                    <div class="activity-rate-display" style="margin-bottom: 15px;">
                                        <div class="activity-progress-bar">
                                            <div class="activity-progress-fill" style="width: <?php echo $course['activity_rate']; ?>%;"></div>
                </div>
                                        <span class="activity-percentage"><?php echo $course['activity_rate']; ?>%</span>
                                    </div>
                                    
                                    <div class="course-buttons">
                                        <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/school_manager/course_summary_detail.php?courseid=<?php echo $course['id']; ?>" 
                                           class="course-btn">
                                            Course summary
                                        </a>
                                        <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/school_manager/course_completion_monthly.php?courseid=<?php echo $course['id']; ?>" 
                                           class="course-btn">
                                            Completion report by month
                                        </a>
                                    </div>
                                </div>
                                
                                <!-- Right side: Chart -->
                                <div class="course-chart-section">
                                    <div class="chart-display-wrapper">
                                        <div class="chart-legend">
                                            <div class="legend-item">
                                                <div class="legend-color completed"></div>
                                                <span>Completed (<?php echo $course['completed']; ?>)</span>
                    </div>
                                            <div class="legend-item">
                                                <div class="legend-color in-progress"></div>
                                                <span>Still in progress (<?php echo $course['in_progress']; ?>)</span>
                    </div>
                                            <div class="legend-item">
                                                <div class="legend-color not-started"></div>
                                                <span>Not started (<?php echo $course['not_started']; ?>)</span>
                </div>
                                        </div>
                                        
                                        <div class="chart-container">
                                            <canvas id="chart-<?php echo $course['id']; ?>"></canvas>
                                        </div>
                                        
                                        <div id="chart-data-<?php echo $course['id']; ?>" class="chart-data-table" style="display: none;">
                                            <?php
                                            $total = $course['total_enrolled'];
                                            $completed_pct = $total > 0 ? round(($course['completed'] / $total) * 100, 1) : 0;
                                            $progress_pct = $total > 0 ? round(($course['in_progress'] / $total) * 100, 1) : 0;
                                            $notstarted_pct = $total > 0 ? round(($course['not_started'] / $total) * 100, 1) : 0;
                                            ?>
                                            <table style="width: 100%; font-size: 0.85rem;">
                                                <tr>
                                                    <td style="padding: 4px 6px;"><strong>Total Enrolled:</strong></td>
                                                    <td style="padding: 4px 6px; text-align: right;"><?php echo $course['total_enrolled']; ?></td>
                                                </tr>
                                                <tr>
                                                    <td style="padding: 4px 6px;"><strong>Completed:</strong></td>
                                                    <td style="padding: 4px 6px; text-align: right;"><?php echo $course['completed']; ?> (<?php echo $completed_pct; ?>%)</td>
                                                </tr>
                                                <tr>
                                                    <td style="padding: 4px 6px;"><strong>In Progress:</strong></td>
                                                    <td style="padding: 4px 6px; text-align: right;"><?php echo $course['in_progress']; ?> (<?php echo $progress_pct; ?>%)</td>
                                                </tr>
                                                <tr>
                                                    <td style="padding: 4px 6px;"><strong>Not Started:</strong></td>
                                                    <td style="padding: 4px 6px; text-align: right;"><?php echo $course['not_started']; ?> (<?php echo $notstarted_pct; ?>%)</td>
                                                </tr>
                                            </table>
                                        </div>
                                    </div>
                                    
                                    <a href="#" class="show-data-link" onclick="toggleChartData(<?php echo $course['id']; ?>); return false;">
                                        Show chart data
                                    </a>
                    </div>
                    </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Tab Content: Course Activity Report -->
            <div id="tab-activity" class="tab-content">
                <div class="report-table-container">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                        <div>
                            <h3 style="font-size: 1.3rem; font-weight: 600; color: #1f2937; margin: 0;">
                                <i class="fa fa-chart-line" style="color: #3b82f6;"></i> Course Activity Report
                            </h3>
                    </div>
                        <button id="activityDetailBtn" onclick="toggleActivityDetails()" 
                                style="padding: 10px 20px; background: #3b82f6; color: white; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: 0.9rem; transition: all 0.3s ease;"
                                onmouseover="this.style.background='#2563eb'; this.style.transform='translateY(-2px)'; this.style.boxShadow='0 4px 12px rgba(59, 130, 246, 0.4)';" 
                                onmouseout="this.style.background='#3b82f6'; this.style.transform='translateY(0)'; this.style.boxShadow='none';">
                            <i class="fa fa-list"></i> View Detail
                        </button>
                    </div>
                    <p style="color: #6b7280; margin-bottom: 30px; font-size: 0.9rem;">Analyze course activity and engagement. View access patterns and active students.</p>
                    
                    <?php if (empty($courses_data)): ?>
                        <div class="no-data-row">No courses available.</div>
                    <?php else: ?>
                        <!-- Course Distribution Pie Chart -->
                        <div id="activityChartView" style="background: white; border-radius: 12px; padding: 40px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1); margin-bottom: 40px;">
                            <h4 style="font-size: 1.2rem; font-weight: 600; color: #1f2937; margin-bottom: 25px; text-align: center;">
                                <i class="fa fa-chart-pie" style="color: #3b82f6;"></i> Course Distribution Overview
                            </h4>
                            
                            <div style="display: grid; grid-template-columns: 1fr 1.2fr; gap: 40px; align-items: center;">
                                <!-- Left: Pie Chart -->
                                <div style="display: flex; justify-content: center; align-items: center;">
                                    <div style="position: relative; width: 100%; max-width: 450px; height: 450px; filter: drop-shadow(0 10px 25px rgba(0, 0, 0, 0.15));">
                                        <canvas id="courseDistributionChart"></canvas>
                </div>
                    </div>
                                
                                <!-- Right: Course Statistics -->
                                <div>
                                    <div style="display: flex; flex-direction: column; gap: 15px; max-height: 450px; overflow-y: auto;">
                                        <?php 
                                        // Use same vibrant colors as the pie chart
                                        $vibrant_colors = [
                                            '#10b981', '#06b6d4', '#f97316', '#1d4ed8', '#fbbf24', '#ef4444',
                                            '#8b5cf6', '#ec4899', '#14b8a6', '#84cc16', '#3b82f6', '#f59e0b',
                                            '#6366f1', '#d946ef', '#06d6a0', '#ff6f61', '#ffbe0b', '#fb5607',
                                            '#8338ec', '#3a86ff'
                                        ];
                                        $color_index = 0;
                                        // Show ALL courses assigned to the school
                                        foreach ($courses_data as $course): 
                                            // Get teacher count for this course
                                            $teacher_count = $DB->count_records_sql(
                                                "SELECT COUNT(DISTINCT u.id)
                                                 FROM {user} u
                                                 INNER JOIN {company_users} cu ON cu.userid = u.id
                                                 INNER JOIN {role_assignments} ra ON ra.userid = u.id
                                                 INNER JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = 50
                                                 INNER JOIN {role} r ON r.id = ra.roleid
                                                 WHERE ctx.instanceid = ?
                                                 AND cu.companyid = ?
                                                 AND r.shortname IN ('teacher', 'editingteacher')
                                                 AND u.deleted = 0
                                                 AND u.suspended = 0",
                                                [$course['id'], $company_info->id]
                                            );
                                            
                                            $activity_rate = $course['total_enrolled'] > 0 ? round(($course['active_students'] / $course['total_enrolled']) * 100, 1) : 0;
                                            $color = $vibrant_colors[$color_index % count($vibrant_colors)];
                                            $color_index++;
                                        ?>
                                        <div style="padding: 15px; background: #f9fafb; border-radius: 10px; border-left: 4px solid <?php echo $color; ?>;">
                                            <div style="font-weight: 600; color: #1f2937; margin-bottom: 8px; font-size: 0.95rem;">
                                                <?php echo htmlspecialchars($course['fullname']); ?>
                </div>
                                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; font-size: 0.85rem;">
                                                <div>
                                                    <div style="color: #6b7280;"><i class="fa fa-users" style="margin-right: 5px;"></i> Students:</div>
                                                    <div style="font-weight: 600; color: #3b82f6; font-size: 1.1rem; text-align: center; margin-top: 5px;"><?php echo $course['total_enrolled']; ?></div>
                                                </div>
                                                <div>
                                                    <div style="color: #6b7280;"><i class="fa fa-chalkboard-teacher" style="margin-right: 5px;"></i> Teachers:</div>
                                                    <div style="font-weight: 600; color: #10b981; font-size: 1.1rem; text-align: center; margin-top: 5px;"><?php echo $teacher_count; ?></div>
                                                </div>
                                                <div>
                                                    <div style="color: #6b7280;"><i class="fa fa-chart-bar" style="margin-right: 5px;"></i> Active:</div>
                                                    <div style="font-weight: 600; color: #f59e0b; text-align: center; margin-top: 5px;"><?php echo $course['active_students']; ?> students</div>
                                                </div>
                                                <div>
                                                    <div style="color: #6b7280;"><i class="fa fa-bolt" style="margin-right: 5px;"></i> Activity:</div>
                                                    <div style="font-weight: 600; color: <?php echo $activity_rate >= 70 ? '#10b981' : ($activity_rate >= 40 ? '#f59e0b' : '#ef4444'); ?>; text-align: center; margin-top: 5px;">
                                                        <?php echo $activity_rate; ?>%
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Summary Statistics -->
                            <div style="margin-top: 30px; padding-top: 25px; border-top: 2px solid #e5e7eb;">
                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
                                    <div style="text-align: center; padding: 15px; background: #f0f9ff; border-radius: 10px;">
                                        <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">Total Courses</div>
                                        <div style="font-size: 2rem; font-weight: 700; color: #3b82f6;">
                                            <?php echo count($courses_data); ?>
                                        </div>
                                        <div style="font-size: 0.75rem; color: #9ca3af; margin-top: 3px;">
                                            <?php 
                                            $courses_with_students_count = count(array_filter($courses_data, function($c) { return $c['total_enrolled'] > 0; }));
                                            echo $courses_with_students_count . ' with students'; 
                                            ?>
                                        </div>
                                    </div>
                                    <div style="text-align: center; padding: 15px; background: #f0fdf4; border-radius: 10px;">
                                        <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">Total Students</div>
                                        <div style="font-size: 2rem; font-weight: 700; color: #10b981;"><?php echo array_sum(array_column($courses_data, 'total_enrolled')); ?></div>
                                    </div>
                                    <div style="text-align: center; padding: 15px; background: #fefce8; border-radius: 10px;">
                                        <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">Active Students</div>
                                        <div style="font-size: 2rem; font-weight: 700; color: #f59e0b;"><?php echo array_sum(array_column($courses_data, 'active_students')); ?></div>
                                    </div>
                                    <div style="text-align: center; padding: 15px; background: #fef2f2; border-radius: 10px;">
                                        <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">Avg. Activity Rate</div>
                                        <div style="font-size: 2rem; font-weight: 700; color: #ef4444;">
                                            <?php 
                                            $total_enrolled = array_sum(array_column($courses_data, 'total_enrolled'));
                                            $total_active = array_sum(array_column($courses_data, 'active_students'));
                                            echo $total_enrolled > 0 ? round(($total_active / $total_enrolled) * 100, 1) : 0;
                                            ?>%
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Course Popularity Bar Chart -->
                        <div id="coursePopularitySection" style="background: white; border-radius: 12px; padding: 40px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1); margin-bottom: 40px;">
                            <h4 style="font-size: 1.2rem; font-weight: 600; color: #1f2937; margin-bottom: 10px;">
                                <i class="fa fa-chart-bar" style="color: #3b82f6;"></i> Course Popularity
                            </h4>
                            <p style="color: #6b7280; margin-bottom: 25px; font-size: 0.9rem;">Enrollment distribution across all courses in your school</p>
                            
                            <div style="background: #f9fafb; padding: 25px; border-radius: 10px;">
                                <div style="position: relative; height: <?php echo max(400, count(array_filter($courses_data, function($c) { return $c['total_enrolled'] > 0; })) * 60); ?>px;">
                                    <canvas id="coursePopularityChart"></canvas>
                                </div>
                            </div>
                            
                            <!-- Top 5 Most Popular Courses -->
                            <div style="margin-top: 30px; padding-top: 25px; border-top: 2px solid #e5e7eb;">
                                <h5 style="font-size: 1rem; font-weight: 600; color: #1f2937; margin-bottom: 20px;">
                                    <i class="fa fa-trophy" style="color: #f59e0b;"></i> Top 5 Most Popular Courses
                                </h5>
                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                                    <?php 
                                    // Sort courses by enrollment and get top 5
                                    $sorted_courses = $courses_data;
                                    usort($sorted_courses, function($a, $b) {
                                        return $b['total_enrolled'] - $a['total_enrolled'];
                                    });
                                    $top_courses = array_slice($sorted_courses, 0, 5);
                                    $medal_colors = ['#fbbf24', '#d1d5db', '#cd7f32', '#3b82f6', '#8b5cf6'];
                                    $medal_icons = ['trophy', 'medal', 'medal', 'star', 'star'];
                                    
                                    foreach ($top_courses as $index => $course): 
                                        if ($course['total_enrolled'] == 0) continue;
                                    ?>
                                        <div style="padding: 15px; background: linear-gradient(135deg, <?php echo $medal_colors[$index]; ?>15 0%, <?php echo $medal_colors[$index]; ?>05 100%); border-radius: 10px; border-left: 4px solid <?php echo $medal_colors[$index]; ?>;">
                                            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 8px;">
                                                <i class="fa fa-<?php echo $medal_icons[$index]; ?>" style="color: <?php echo $medal_colors[$index]; ?>; font-size: 1.2rem;"></i>
                                                <span style="font-weight: 700; color: <?php echo $medal_colors[$index]; ?>; font-size: 1.1rem;">#<?php echo $index + 1; ?></span>
                                            </div>
                                            <div style="font-weight: 600; color: #1f2937; margin-bottom: 8px; font-size: 0.9rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?php echo htmlspecialchars($course['fullname']); ?>">
                                                <?php echo htmlspecialchars($course['fullname']); ?>
                                            </div>
                                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                                <span style="font-size: 0.85rem; color: #6b7280;">Students:</span>
                                                <span style="font-weight: 700; color: #3b82f6; font-size: 1.3rem;"><?php echo $course['total_enrolled']; ?></span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Course Activity Table -->
                        <div id="activityTableView" style="display: none;">
                        <table class="report-table">
                            <thead>
                                <tr>
                                    <th>Course Name</th>
                                    <th>Total Students</th>
                                    <th>Active Students (30 days)</th>
                                    <th>Activity Rate</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                // Show ALL courses assigned to the school
                                foreach ($courses_data as $course): ?>
                                    <?php
                                    $activity_rate = $course['total_enrolled'] > 0 ? round(($course['active_students'] / $course['total_enrolled']) * 100, 1) : 0;
                                    ?>
                                    <tr>
                                        <td>
                                            <a href="<?php echo $CFG->wwwroot; ?>/course/view.php?id=<?php echo $course['id']; ?>" 
                                               class="course-name-link" target="_blank">
                                                <?php echo htmlspecialchars($course['fullname']); ?>
                                            </a>
                                        </td>
                                        <td><?php echo $course['total_enrolled']; ?></td>
                                        <td><?php echo $course['active_students']; ?></td>
                                        <td>
                                            <div style="display: flex; align-items: center; gap: 10px;">
                                                <div class="progress-bar" style="flex: 1; max-width: 120px;">
                                                    <div class="progress-fill" style="width: <?php echo $activity_rate; ?>%;"></div>
                    </div>
                                                <span style="font-weight: 600; color: #374151;"><?php echo $activity_rate; ?>%</span>
                    </div>
                                        </td>
                                        <td>
                                            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/school_manager/course_summary_detail.php?courseid=<?php echo $course['id']; ?>" 
                                               style="color: #3b82f6; text-decoration: none; font-weight: 500;">
                                                View Details →
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div><!-- Close activityTableView -->
                    <?php endif; ?>
                </div>
            </div>
            
            
            <!-- Tab Content: Course Completion -->
            <div id="tab-completion" class="tab-content">
                <div class="report-table-container">
                    <h3 style="font-size: 1.3rem; font-weight: 600; color: #1f2937; margin-bottom: 10px;">
                        <i class="fa fa-check-circle" style="color: #10b981;"></i> Course Completion Rate
                    </h3>
                    <p style="color: #6b7280; margin-bottom: 20px; font-size: 0.9rem;">View completion rate for all courses. Track student completion progress across your school.</p>
        
                    <?php if (empty($courses_data)): ?>
                        <div class="no-data-row">No courses available.</div>
                    <?php else: ?>
                        <!-- Detail in List Button -->
                        <div style="margin-bottom: 20px;">
                            <button onclick="toggleCompletionDetails()" id="detailListBtn" 
                                    onmouseover="this.style.background='#2563eb'" 
                                    onmouseout="this.style.background='#3b82f6'"
                                    style="padding: 10px 20px; background: #3b82f6; color: white; border: none; border-radius: 8px; font-weight: 500; font-size: 0.9rem; cursor: pointer; transition: all 0.2s ease; box-shadow: 0 2px 6px rgba(59, 130, 246, 0.3);">
                                <i class="fa fa-list"></i> Detail in list
                            </button>
        </div>
        
                        <!-- Completion Rate Chart -->
                        <div id="completionRateChartContainer" style="background: #f9fafb; padding: 30px; border-radius: 12px;">
                            <div style="position: relative; height: <?php echo max(400, count($courses_data) * 50); ?>px;">
                                <canvas id="completionRateChart"></canvas>
    </div>
</div>
                        
                        <!-- Course Details Table (Hidden by Default) -->
                        <div id="completionDetailsTable" style="display: none;">
                            <h4 style="font-size: 1.1rem; font-weight: 600; color: #1f2937; margin-bottom: 15px;">Course Details</h4>
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th>Course Name</th>
                                        <th>Total Students</th>
                                        <th>Completed</th>
                                        <th>Completion Rate</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($courses_data as $course): ?>
                                        <tr>
                                            <td>
                                                <a href="<?php echo $CFG->wwwroot; ?>/course/view.php?id=<?php echo $course['id']; ?>" 
                                                   class="course-name-link" target="_blank">
                                                    <?php echo htmlspecialchars($course['fullname']); ?>
                                                </a>
                                            </td>
                                            <td><?php echo $course['total_enrolled']; ?></td>
                                            <td><strong style="color: #10b981;"><?php echo $course['completed']; ?></strong></td>
                                            <td><strong style="color: #374151;"><?php echo $course['completion_rate']; ?>%</strong></td>
                                            <td>
                                                <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/school_manager/course_completion_monthly.php?courseid=<?php echo $course['id']; ?>" 
                                                   style="color: #3b82f6; text-decoration: none; font-weight: 500;">
                                                    View Report →
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Tab Content: User Distribution -->
            <div id="tab-distribution" class="tab-content">
                <div class="report-table-container">
                    <h3 style="font-size: 1.3rem; font-weight: 600; color: #1f2937; margin-bottom: 10px;">
                        <i class="fa fa-chart-pie" style="color: #8b5cf6;"></i> User Role Distribution
                    </h3>
                    <p style="color: #6b7280; margin-bottom: 30px; font-size: 0.9rem;">View the distribution of users by role in <?php echo htmlspecialchars($company_info->name); ?>.</p>
                    
                    <?php if ($user_distribution['total'] > 0): ?>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 40px; align-items: center;">
                            <!-- Left: Pie Chart -->
                            <div style="display: flex; justify-content: center;">
                                <div style="position: relative; width: 300px; height: 300px;">
                                    <canvas id="userDistributionChart"></canvas>
                                </div>
        </div>
        
                            <!-- Right: Statistics -->
                            <div>
                                <div style="display: flex; flex-direction: column; gap: 20px;">
                                    <div style="padding: 20px; background: #eff6ff; border-radius: 12px; border-left: 4px solid #3b82f6;">
                                        <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">Students</div>
                                        <div style="font-size: 2rem; font-weight: 700; color: #3b82f6;"><?php echo $user_distribution['students']; ?></div>
                                        <div style="font-size: 0.8rem; color: #9ca3af; margin-top: 3px;">
                                            <?php echo $user_distribution['total'] > 0 ? round(($user_distribution['students'] / $user_distribution['total']) * 100, 1) : 0; ?>% of total users
    </div>
</div>
                                    
                                    <div style="padding: 20px; background: #fef3f2; border-radius: 12px; border-left: 4px solid #ef4444;">
                                        <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">Teachers</div>
                                        <div style="font-size: 2rem; font-weight: 700; color: #ef4444;"><?php echo $user_distribution['teachers']; ?></div>
                                        <div style="font-size: 0.8rem; color: #9ca3af; margin-top: 3px;">
                                            <?php echo $user_distribution['total'] > 0 ? round(($user_distribution['teachers'] / $user_distribution['total']) * 100, 1) : 0; ?>% of total users
                                        </div>
                                    </div>
                                    
                                    <div style="padding: 20px; background: #fefce8; border-radius: 12px; border-left: 4px solid #eab308;">
                                        <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">Managers</div>
                                        <div style="font-size: 2rem; font-weight: 700; color: #eab308;"><?php echo $user_distribution['managers']; ?></div>
                                        <div style="font-size: 0.8rem; color: #9ca3af; margin-top: 3px;">
                                            <?php echo $user_distribution['total'] > 0 ? round(($user_distribution['managers'] / $user_distribution['total']) * 100, 1) : 0; ?>% of total users
                                        </div>
                                    </div>
                                    
                                    <div style="padding: 20px; background: #f3f4f6; border-radius: 12px;">
                                        <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">Total Users</div>
                                        <div style="font-size: 2rem; font-weight: 700; color: #1f2937;"><?php echo $user_distribution['total']; ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="no-data-row">
                            <i class="fa fa-users" style="font-size: 3rem; margin-bottom: 15px; color: #d1d5db;"></i>
                            <p>No users found in your school.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Tab Content: School Overview -->
            <div id="tab-schooloverview" class="tab-content">
                <div class="report-table-container">
                    <h3 style="font-size: 1.3rem; font-weight: 600; color: #1f2937; margin-bottom: 10px;">
                        <i class="fa fa-school" style="color: #8b5cf6;"></i> School Performance Overview
                    </h3>
                    <p style="color: #6b7280; margin-bottom: 30px; font-size: 0.9rem;">Comprehensive overview of school-wide performance metrics, course effectiveness, and overall academic health for <?php echo htmlspecialchars($company_info->name); ?>.</p>
                    
                    <?php if ($company_info): ?>
                        <!-- Charts Section -->
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 30px; margin-bottom: 40px;">
                            <!-- Course Status Pie Chart -->
                            <div style="background: white; border-radius: 12px; padding: 30px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);">
                                <h4 style="font-size: 1.1rem; font-weight: 600; color: #1f2937; margin-bottom: 20px; text-align: center;">
                                    <i class="fa fa-chart-pie" style="color: #3b82f6;"></i> Course Enrollment Status
                                </h4>
                                <div style="position: relative; height: 300px;">
                                    <canvas id="schoolCourseStatusChart"></canvas>
                                </div>
                            </div>
                            
                            <!-- Overall Engagement Pie Chart -->
                            <div style="background: white; border-radius: 12px; padding: 30px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);">
                                <h4 style="font-size: 1.1rem; font-weight: 600; color: #1f2937; margin-bottom: 20px; text-align: center;">
                                    <i class="fa fa-running" style="color: #10b981;"></i> Student Engagement Levels
                                </h4>
                                <div style="position: relative; height: 300px;">
                                    <canvas id="schoolEngagementChart"></canvas>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="no-data-row">
                            <i class="fa fa-school" style="font-size: 3rem; margin-bottom: 15px; color: #d1d5db;"></i>
                            <p>No school data available.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Tab Content: Teacher Load Report -->
            <div id="tab-teacherload" class="tab-content">
                <div class="report-table-container">
                    <h3 style="font-size: 1.3rem; font-weight: 600; color: #1f2937; margin-bottom: 10px;">
                        <i class="fa fa-chalkboard-teacher" style="color: #8b5cf6;"></i> Teacher Load Summary
                    </h3>
                    <p style="color: #6b7280; margin-bottom: 30px; font-size: 0.9rem;">View the distribution of teachers by course load in <?php echo htmlspecialchars($company_info->name); ?>.</p>
                    
                    <?php if ($teacher_load_distribution['total'] > 0): ?>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 40px; align-items: center;">
                            <!-- Left: Donut Chart -->
                            <div style="display: flex; justify-content: center;">
                                <div style="position: relative; width: 300px; height: 300px;">
                                    <canvas id="teacherLoadChart"></canvas>
                                </div>
                            </div>
                            
                            <!-- Right: Statistics -->
                            <div>
                                <div style="display: flex; flex-direction: column; gap: 20px;">
                                    <div style="padding: 20px; background: #f3f4f6; border-radius: 12px; border-left: 4px solid #9ca3af;">
                                        <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">0 Courses (Not Assigned)</div>
                                        <div style="font-size: 2rem; font-weight: 700; color: #9ca3af;"><?php echo $teacher_load_distribution['no_load']; ?></div>
                                        <div style="font-size: 0.8rem; color: #9ca3af; margin-top: 3px;">
                                            <?php echo $teacher_load_distribution['total'] > 0 ? round(($teacher_load_distribution['no_load'] / $teacher_load_distribution['total']) * 100, 1) : 0; ?>% of teachers
                                        </div>
                                    </div>
                                    
                                    <div style="padding: 20px; background: #f0fdf4; border-radius: 12px; border-left: 4px solid #10b981;">
                                        <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">1-2 Courses</div>
                                        <div style="font-size: 2rem; font-weight: 700; color: #10b981;"><?php echo $teacher_load_distribution['low_load']; ?></div>
                                        <div style="font-size: 0.8rem; color: #9ca3af; margin-top: 3px;">
                                            <?php echo $teacher_load_distribution['total'] > 0 ? round(($teacher_load_distribution['low_load'] / $teacher_load_distribution['total']) * 100, 1) : 0; ?>% of teachers
                                        </div>
                                    </div>
                                    
                                    <div style="padding: 20px; background: #fefce8; border-radius: 12px; border-left: 4px solid #eab308;">
                                        <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">3-5 Courses</div>
                                        <div style="font-size: 2rem; font-weight: 700; color: #eab308;"><?php echo $teacher_load_distribution['medium_load']; ?></div>
                                        <div style="font-size: 0.8rem; color: #9ca3af; margin-top: 3px;">
                                            <?php echo $teacher_load_distribution['total'] > 0 ? round(($teacher_load_distribution['medium_load'] / $teacher_load_distribution['total']) * 100, 1) : 0; ?>% of teachers
                                        </div>
                                    </div>
                                    
                                    <div style="padding: 20px; background: #fef3f2; border-radius: 12px; border-left: 4px solid #ef4444;">
                                        <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">More than 5 Courses</div>
                                        <div style="font-size: 2rem; font-weight: 700; color: #ef4444;"><?php echo $teacher_load_distribution['high_load']; ?></div>
                                        <div style="font-size: 0.8rem; color: #9ca3af; margin-top: 3px;">
                                            <?php echo $teacher_load_distribution['total'] > 0 ? round(($teacher_load_distribution['high_load'] / $teacher_load_distribution['total']) * 100, 1) : 0; ?>% of teachers
                                        </div>
                                    </div>
                                    
                                    <div style="padding: 20px; background: #f3f4f6; border-radius: 12px;">
                                        <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">Total Teachers</div>
                                        <div style="font-size: 2rem; font-weight: 700; color: #1f2937;"><?php echo $teacher_load_distribution['total']; ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="no-data-row">
                            <i class="fa fa-chalkboard-teacher" style="font-size: 3rem; margin-bottom: 15px; color: #d1d5db;"></i>
                            <p>No teachers found in your school.</p>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Teacher Performance Section -->
                    <div style="margin-top: 50px;">
                        <h3 style="font-size: 1.3rem; font-weight: 600; color: #1f2937; margin-bottom: 10px;">
                            <i class="fa fa-star" style="color: #f59e0b;"></i> Teacher Performance
                        </h3>
                        <p style="color: #6b7280; margin-bottom: 30px; font-size: 0.9rem;">View teacher performance metrics based on courses taught, completion rates, and student engagement in <?php echo htmlspecialchars($company_info->name); ?>.</p>
                        
                        <?php if (!empty($teacher_performance_data)): ?>
                            <div style="background: white; border-radius: 12px; padding: 30px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);">
                                <div style="position: relative; height: 400px;">
                                    <canvas id="teacherPerformanceChart"></canvas>
                                </div>
                            </div>
                            
                            <!-- Performance Metrics Table -->
                            <div style="margin-top: 30px; background: white; border-radius: 12px; padding: 25px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);">
                                <h4 style="font-size: 1.1rem; font-weight: 600; color: #1f2937; margin-bottom: 20px;">
                                    <i class="fa fa-table" style="color: #6b7280;"></i> Performance Breakdown
                                </h4>
                                <table class="report-table">
                                    <thead>
                                        <tr>
                                            <th>Teacher Name</th>
                                            <th>Courses Taught</th>
                                            <th>Total Students</th>
                                            <th>Completed</th>
                                            <th>Completion Rate</th>
                                            <th>Performance Score</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($teacher_performance_data as $teacher): ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($teacher['name']); ?></strong></td>
                                                <td><?php echo $teacher['courses_taught']; ?></td>
                                                <td><?php echo $teacher['total_students']; ?></td>
                                                <td><?php echo $teacher['completed_students']; ?></td>
                                                <td>
                                                    <span style="color: <?php echo $teacher['completion_rate'] >= 70 ? '#10b981' : ($teacher['completion_rate'] >= 50 ? '#f59e0b' : '#ef4444'); ?>; font-weight: 600;">
                                                        <?php echo $teacher['completion_rate']; ?>%
                                                    </span>
                                                </td>
                                                <td>
                                                    <span style="color: <?php echo $teacher['performance_score'] >= 70 ? '#10b981' : ($teacher['performance_score'] >= 50 ? '#f59e0b' : '#ef4444'); ?>; font-weight: 700; font-size: 1.1rem;">
                                                        <?php echo $teacher['performance_score']; ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                                
                                <div style="margin-top: 20px; padding: 15px; background: #f9fafb; border-radius: 8px; border-left: 4px solid #3b82f6;">
                                    <p style="font-size: 0.85rem; color: #6b7280; margin: 0;">
                                        <strong>Performance Score Calculation:</strong> Based on courses taught (30%), student completion rate (40%), and student engagement (30%). Maximum score: 100 points.
                                    </p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="no-data-row">
                                <i class="fa fa-star" style="font-size: 3rem; margin-bottom: 15px; color: #d1d5db;"></i>
                                <p>No teacher performance data available.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Tab Content: Login Reports -->
            <div id="tab-loginreports" class="tab-content">
                <div class="report-table-container">
                    <h3 style="font-size: 1.3rem; font-weight: 600; color: #1f2937; margin-bottom: 10px;">
                        <i class="fa fa-sign-in-alt" style="color: #3b82f6;"></i> Login Trend Analysis
                    </h3>
                    <p style="color: #6b7280; margin-bottom: 30px; font-size: 0.9rem;">Track login activity trends for students and teachers over the last 30 days in <?php echo htmlspecialchars($company_info->name); ?>.</p>
                    
                    <?php if (!empty($login_trend_data['dates'])): ?>
                        <div style="background: white; border-radius: 12px; padding: 30px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);">
                            <div style="position: relative; height: 400px;">
                                <canvas id="loginTrendChart"></canvas>
                            </div>
                        </div>
                        
                        <!-- Statistics Cards -->
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-top: 30px;">
                            <div style="padding: 20px; background: #f0f9ff; border-radius: 12px; border-left: 4px solid #3b82f6;">
                                <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">Total Student Logins</div>
                                <div style="font-size: 2rem; font-weight: 700; color: #3b82f6;"><?php echo array_sum($login_trend_data['student_logins']); ?></div>
                                <div style="font-size: 0.8rem; color: #9ca3af; margin-top: 3px;">Last 30 days</div>
                            </div>
                            
                            <div style="padding: 20px; background: #f0fdf4; border-radius: 12px; border-left: 4px solid #10b981;">
                                <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">Total Teacher Logins</div>
                                <div style="font-size: 2rem; font-weight: 700; color: #10b981;"><?php echo array_sum($login_trend_data['teacher_logins']); ?></div>
                                <div style="font-size: 0.8rem; color: #9ca3af; margin-top: 3px;">Last 30 days</div>
                            </div>
                            
                            <div style="padding: 20px; background: #fefce8; border-radius: 12px; border-left: 4px solid #eab308;">
                                <div style="font-size: 0.85rem; color: #6b7280; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;">Average Daily Logins</div>
                                <div style="font-size: 2rem; font-weight: 700; color: #eab308;"><?php echo round((array_sum($login_trend_data['student_logins']) + array_sum($login_trend_data['teacher_logins'])) / 30, 1); ?></div>
                                <div style="font-size: 0.8rem; color: #9ca3af; margin-top: 3px;">Students + Teachers</div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="no-data-row">
                            <i class="fa fa-sign-in-alt" style="font-size: 3rem; margin-bottom: 15px; color: #d1d5db;"></i>
                            <p>No login data available for your school.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
    </div>
</div>

<!-- Include Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.js"></script>

<script>
// Initialize charts for all courses
<?php if (!empty($course_stats)): ?>
    <?php foreach ($course_stats as $course): ?>
    (function() {
        const ctx = document.getElementById('chart-<?php echo $course['id']; ?>');
        const completed = <?php echo $course['completed']; ?>;
        const inProgress = <?php echo $course['in_progress']; ?>;
        const notStarted = <?php echo $course['not_started']; ?>;
        const total = completed + inProgress + notStarted;
        
        // Only create chart if there's data
        if (total > 0) {
            new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: ['Completed', 'Still in progress', 'Not started'],
                    datasets: [{
                        data: [completed, inProgress, notStarted],
                        backgroundColor: ['#10b981', '#3b82f6', '#ef4444'],
                        borderWidth: 0,
                        cutout: '70%'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const label = context.label || '';
                                    const value = context.parsed;
                                    const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                                    return label + ': ' + value + ' (' + percentage + '%)';
                                }
                            }
                        }
                    }
                }
            });
        } else {
            // Display "No Data" message in canvas
            const canvas = ctx;
            const context = canvas.getContext('2d');
            context.font = '14px Inter';
            context.fillStyle = '#9ca3af';
            context.textAlign = 'center';
            context.fillText('No enrollment data', canvas.width / 2, canvas.height / 2);
        }
    })();
    <?php endforeach; ?>
<?php endif; ?>

// Initialize Course Completion Rate Chart (Horizontal Bar Chart)
<?php if (!empty($courses_data)): ?>
    const completionRateCtx = document.getElementById('completionRateChart');
    const completionCourseNames = <?php echo json_encode(array_map(function($c) { return $c['fullname']; }, $courses_data)); ?>;
    const completionRates = <?php echo json_encode(array_map(function($c) { return $c['completion_rate']; }, $courses_data)); ?>;
    
    new Chart(completionRateCtx, {
        type: 'bar',
        data: {
            labels: completionCourseNames,
            datasets: [{
                label: 'Completion Rate (%)',
                data: completionRates,
                backgroundColor: '#14b8a6',
                borderColor: '#0d9488',
                borderWidth: 1,
                borderRadius: 4
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return 'Completion Rate: ' + context.parsed.x + '%';
                        }
                    }
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    max: 100,
                    ticks: {
                        callback: function(value) {
                            return value + '%';
                        },
                        stepSize: 10,
                        font: {
                            family: 'Inter'
                        }
                    },
                    grid: {
                        color: '#e5e7eb'
                    }
                },
                y: {
                    ticks: {
                        font: {
                            family: 'Inter',
                            size: 12
                        }
                    },
                    grid: {
                        display: false
                    }
                }
            }
        }
    });
<?php endif; ?>

// Initialize Teacher Load Chart (Donut Chart)
<?php if ($teacher_load_distribution['total'] > 0): ?>
    const teacherLoadCtx = document.getElementById('teacherLoadChart');
    new Chart(teacherLoadCtx, {
        type: 'doughnut',
        data: {
            labels: ['0 Courses', '1-2 Courses', '3-5 Courses', 'More than 5 Courses'],
            datasets: [{
                data: [
                    <?php echo $teacher_load_distribution['no_load']; ?>,
                    <?php echo $teacher_load_distribution['low_load']; ?>,
                    <?php echo $teacher_load_distribution['medium_load']; ?>,
                    <?php echo $teacher_load_distribution['high_load']; ?>
                ],
                backgroundColor: ['#9ca3af', '#10b981', '#eab308', '#ef4444'],
                borderWidth: 3,
                borderColor: '#ffffff',
                cutout: '65%'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    display: true,
                    position: 'bottom',
                    labels: {
                        usePointStyle: true,
                        padding: 20,
                        font: {
                            size: 13,
                            family: 'Inter'
                        }
                    }
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            const label = context.label || '';
                            const value = context.parsed;
                            const total = <?php echo $teacher_load_distribution['total']; ?>;
                            const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                            return label + ': ' + value + ' teachers (' + percentage + '%)';
                        }
                    }
                }
            }
        }
    });
<?php endif; ?>

// Initialize Teacher Performance Chart (Vertical Bar Chart)
<?php if (!empty($teacher_performance_data)): ?>
    const teacherPerformanceCtx = document.getElementById('teacherPerformanceChart');
    const teacherNames = <?php echo json_encode(array_column($teacher_performance_data, 'name')); ?>;
    const performanceScores = <?php echo json_encode(array_column($teacher_performance_data, 'performance_score')); ?>;
    
    // Generate colors based on performance score
    const barColors = performanceScores.map(score => {
        if (score >= 70) return '#3b82f6'; // Blue for high performance
        if (score >= 50) return '#10b981'; // Green for medium performance
        return '#10b981'; // Default green
    });
    
    new Chart(teacherPerformanceCtx, {
        type: 'bar',
        data: {
            labels: teacherNames,
            datasets: [{
                label: 'Performance Score',
                data: performanceScores,
                backgroundColor: barColors,
                borderColor: barColors.map(color => color),
                borderWidth: 1,
                barThickness: 50,
                maxBarThickness: 60
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                title: {
                    display: true,
                    text: 'Teacher Performance',
                    font: {
                        size: 18,
                        weight: 'bold'
                    },
                    color: '#1f2937',
                    padding: {
                        top: 10,
                        bottom: 20
                    }
                },
                legend: {
                    display: false
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    titleColor: '#ffffff',
                    bodyColor: '#ffffff',
                    borderColor: '#e5e7eb',
                    borderWidth: 1,
                    cornerRadius: 8,
                    padding: 12,
                    callbacks: {
                        label: function(context) {
                            const teacherIndex = context.dataIndex;
                            const teacherData = <?php echo json_encode($teacher_performance_data); ?>;
                            const teacher = teacherData[teacherIndex];
                            
                            return [
                                'Performance Score: ' + context.parsed.y,
                                'Courses Taught: ' + teacher.courses_taught,
                                'Total Students: ' + teacher.total_students,
                                'Completion Rate: ' + teacher.completion_rate + '%'
                            ];
                        }
                    }
                }
            },
            scales: {
                x: {
                    display: true,
                    title: {
                        display: false
                    },
                    grid: {
                        display: false
                    },
                    ticks: {
                        color: '#1f2937',
                        font: {
                            size: 12,
                            weight: '500'
                        }
                    }
                },
                y: {
                    display: true,
                    title: {
                        display: true,
                        text: 'Performance Score (0-100)',
                        font: {
                            size: 12,
                            weight: 'bold'
                        },
                        color: '#6b7280'
                    },
                    grid: {
                        color: '#f3f4f6',
                        drawBorder: false
                    },
                    ticks: {
                        color: '#6b7280',
                        font: {
                            size: 11
                        },
                        beginAtZero: true,
                        max: 100,
                        stepSize: 20
                    }
                }
            }
        }
    });
<?php endif; ?>

// Initialize Login Trend Chart (Line Chart)
<?php if (!empty($login_trend_data['dates'])): ?>
    const loginTrendCtx = document.getElementById('loginTrendChart');
    const dates = <?php echo json_encode($login_trend_data['dates']); ?>;
    const studentLogins = <?php echo json_encode($login_trend_data['student_logins']); ?>;
    const teacherLogins = <?php echo json_encode($login_trend_data['teacher_logins']); ?>;
    
    // Format dates for display (show only every 5th date to avoid crowding)
    const formattedDates = dates.map((date, index) => {
        if (index % 5 === 0) {
            return new Date(date).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
        }
        return '';
    });
    
    new Chart(loginTrendCtx, {
        type: 'line',
        data: {
            labels: formattedDates,
            datasets: [{
                label: 'Student Logins',
                data: studentLogins,
                borderColor: '#3b82f6',
                backgroundColor: 'rgba(59, 130, 246, 0.1)',
                borderWidth: 3,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#3b82f6',
                pointBorderColor: '#ffffff',
                pointBorderWidth: 2,
                pointRadius: 5,
                pointHoverRadius: 7
            }, {
                label: 'Teacher Logins',
                data: teacherLogins,
                borderColor: '#10b981',
                backgroundColor: 'rgba(16, 185, 129, 0.1)',
                borderWidth: 3,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#10b981',
                pointBorderColor: '#ffffff',
                pointBorderWidth: 2,
                pointRadius: 5,
                pointHoverRadius: 7
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                title: {
                    display: true,
                    text: 'Login Trend (30 Days)',
                    font: {
                        size: 16,
                        weight: 'bold'
                    },
                    color: '#1f2937'
                },
                legend: {
                    display: true,
                    position: 'top',
                    labels: {
                        usePointStyle: true,
                        padding: 20,
                        font: {
                            size: 12,
                            weight: '500'
                        }
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    titleColor: '#ffffff',
                    bodyColor: '#ffffff',
                    borderColor: '#e5e7eb',
                    borderWidth: 1,
                    cornerRadius: 8,
                    displayColors: true,
                    callbacks: {
                        title: function(context) {
                            const dataIndex = context[0].dataIndex;
                            return new Date(dates[dataIndex]).toLocaleDateString('en-US', { 
                                weekday: 'long', 
                                year: 'numeric', 
                                month: 'long', 
                                day: 'numeric' 
                            });
                        },
                        label: function(context) {
                            const label = context.dataset.label || '';
                            const value = context.parsed.y;
                            return label + ': ' + value + ' logins';
                        }
                    }
                }
            },
            scales: {
                x: {
                    display: true,
                    title: {
                        display: true,
                        text: 'Date',
                        font: {
                            size: 12,
                            weight: 'bold'
                        },
                        color: '#6b7280'
                    },
                    grid: {
                        display: false
                    },
                    ticks: {
                        color: '#6b7280',
                        font: {
                            size: 11
                        }
                    }
                },
                y: {
                    display: true,
                    title: {
                        display: true,
                        text: 'Number of Logins',
                        font: {
                            size: 12,
                            weight: 'bold'
                        },
                        color: '#6b7280'
                    },
                    grid: {
                        color: '#f3f4f6',
                        drawBorder: false
                    },
                    ticks: {
                        color: '#6b7280',
                        font: {
                            size: 11
                        },
                        beginAtZero: true,
                        stepSize: 1
                    }
                }
            },
            interaction: {
                intersect: false,
                mode: 'index'
            },
            elements: {
                point: {
                    hoverBackgroundColor: '#ffffff'
                }
            }
        }
    });
<?php endif; ?>

// Initialize Course Distribution Pie Chart (Activity Report)
<?php if (!empty($courses_data)): ?>
    const courseDistributionCtx = document.getElementById('courseDistributionChart');
    
    // Prepare data for pie chart - ALL courses assigned to school
    const courseDistributionData = <?php 
        $chart_data = [];
        foreach ($courses_data as $course) {
            $teacher_count = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT u.id)
                 FROM {user} u
                 INNER JOIN {company_users} cu ON cu.userid = u.id
                 INNER JOIN {role_assignments} ra ON ra.userid = u.id
                 INNER JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = 50
                 INNER JOIN {role} r ON r.id = ra.roleid
                 WHERE ctx.instanceid = ?
                 AND cu.companyid = ?
                 AND r.shortname IN ('teacher', 'editingteacher')
                 AND u.deleted = 0
                 AND u.suspended = 0",
                [$course['id'], $company_info->id]
            );
            
            $chart_data[] = [
                'name' => $course['fullname'],
                'students' => $course['total_enrolled'],
                'teachers' => $teacher_count,
                'active_students' => $course['active_students']
            ];
        }
        echo json_encode($chart_data);
    ?>;
    
    const courseLabels = courseDistributionData.map(c => c.name);
    const studentCounts = courseDistributionData.map(c => c.students);
    
    // Vibrant color palette for all courses - similar to colorful 3D pie chart
    const vibrantColors = [
        '#10b981', // Bright Green
        '#06b6d4', // Vibrant Cyan
        '#f97316', // Bright Orange
        '#1d4ed8', // Deep Royal Blue
        '#fbbf24', // Bright Yellow
        '#ef4444', // Vivid Red
        '#8b5cf6', // Purple
        '#ec4899', // Pink
        '#14b8a6', // Teal
        '#84cc16', // Lime
        '#3b82f6', // Blue
        '#f59e0b', // Amber
        '#6366f1', // Indigo
        '#d946ef', // Fuchsia
        '#06d6a0', // Emerald
        '#ff6f61', // Coral
        '#ffbe0b', // Golden Yellow
        '#fb5607', // Orange Red
        '#8338ec', // Electric Purple
        '#3a86ff'  // Sky Blue
    ];
    
    // Generate colors for all courses
    const chartColors = courseLabels.map((label, index) => vibrantColors[index % vibrantColors.length]);
    
    // Calculate which segment to "explode" (highlight the largest)
    const maxValue = Math.max(...studentCounts);
    const explodeOffset = studentCounts.map(val => val === maxValue && val > 0 ? 15 : 0);
    
    new Chart(courseDistributionCtx, {
        type: 'pie',
        data: {
            labels: courseLabels,
            datasets: [{
                label: 'Students per Course',
                data: studentCounts,
                backgroundColor: chartColors,
                borderColor: '#ffffff',
                borderWidth: 4,
                hoverBorderWidth: 6,
                hoverBorderColor: '#ffffff',
                offset: explodeOffset
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            animation: {
                animateRotate: true,
                animateScale: true,
                duration: 1500,
                easing: 'easeInOutQuart'
            },
            plugins: {
                legend: {
                    display: true,
                    position: 'bottom',
                    labels: {
                        usePointStyle: true,
                        pointStyle: 'circle',
                        padding: 12,
                        font: {
                            size: 11,
                            weight: '600',
                            family: "'Inter', 'Segoe UI', sans-serif"
                        },
                        color: '#1f2937',
                        boxWidth: 12,
                        boxHeight: 12,
                        generateLabels: function(chart) {
                            const data = chart.data;
                            if (data.labels.length && data.datasets.length) {
                                return data.labels.map((label, i) => {
                                    const value = data.datasets[0].data[i];
                                    const total = data.datasets[0].data.reduce((a, b) => a + b, 0);
                                    const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                                    
                                    return {
                                        text: label + ': ' + value + ' (' + percentage + '%)',
                                        fillStyle: data.datasets[0].backgroundColor[i],
                                        hidden: false,
                                        index: i,
                                        pointStyle: 'circle'
                                    };
                                });
                            }
                            return [];
                        }
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.9)',
                    titleColor: '#ffffff',
                    bodyColor: '#ffffff',
                    borderColor: 'rgba(255, 255, 255, 0.3)',
                    borderWidth: 2,
                    cornerRadius: 10,
                    padding: 18,
                    displayColors: true,
                    boxWidth: 15,
                    boxHeight: 15,
                    bodyFont: {
                        size: 13,
                        weight: '500'
                    },
                    titleFont: {
                        size: 14,
                        weight: 'bold'
                    },
                    callbacks: {
                        title: function(context) {
                            return context[0].label;
                        },
                        label: function(context) {
                            const courseIndex = context.dataIndex;
                            const courseData = courseDistributionData[courseIndex];
                            const value = context.parsed;
                            const total = context.dataset.data.reduce((a, b) => a + b, 0);
                            const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                            
                            return [
                                'Students: ' + courseData.students,
                                'Teachers: ' + courseData.teachers,
                                'Active: ' + courseData.active_students,
                                'Share: ' + percentage + '%'
                            ];
                        }
                    }
                },
                title: {
                    display: false
                }
            },
            interaction: {
                mode: 'point',
                intersect: true
            },
            hover: {
                mode: 'nearest',
                intersect: true
            },
            elements: {
                arc: {
                    borderWidth: 4,
                    hoverBorderWidth: 6
                }
            }
        }
    });
<?php endif; ?>

// Initialize Course Popularity Bar Chart
<?php if (!empty($courses_data)): ?>
    const coursePopularityCtx = document.getElementById('coursePopularityChart');
    
    // Prepare data for bar chart - filter courses with students and sort by enrollment
    const popularityData = <?php 
        $popularity_data = [];
        foreach ($courses_data as $course) {
            if ($course['total_enrolled'] > 0) {
                $popularity_data[] = [
                    'name' => $course['fullname'],
                    'students' => $course['total_enrolled']
                ];
            }
        }
        // Sort by student count descending
        usort($popularity_data, function($a, $b) {
            return $b['students'] - $a['students'];
        });
        echo json_encode($popularity_data);
    ?>;
    
    const popularityCourseLabels = popularityData.map(c => {
        // Truncate long course names for better display
        const name = c.name;
        return name.length > 40 ? name.substring(0, 37) + '...' : name;
    });
    const popularityStudentCounts = popularityData.map(c => c.students);
    
    // Create gradient colors based on enrollment numbers
    const maxEnrollment = Math.max(...popularityStudentCounts);
    const popularityBarColors = popularityStudentCounts.map(count => {
        const intensity = count / maxEnrollment;
        if (intensity > 0.7) return '#3b82f6'; // High enrollment - Blue
        if (intensity > 0.4) return '#10b981'; // Medium enrollment - Green
        return '#f59e0b'; // Lower enrollment - Amber
    });
    
    new Chart(coursePopularityCtx, {
        type: 'bar',
        data: {
            labels: popularityCourseLabels,
            datasets: [{
                label: 'Number of Students',
                data: popularityStudentCounts,
                backgroundColor: popularityBarColors,
                borderColor: popularityBarColors.map(color => color),
                borderWidth: 2,
                borderRadius: 8,
                borderSkipped: false,
            }]
        },
        options: {
            indexAxis: 'y', // This makes it horizontal
            responsive: true,
            maintainAspectRatio: false,
            animation: {
                duration: 1500,
                easing: 'easeInOutQuart'
            },
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    padding: 12,
                    titleFont: {
                        size: 14,
                        weight: 'bold'
                    },
                    bodyFont: {
                        size: 13
                    },
                    callbacks: {
                        title: function(context) {
                            // Show full course name in tooltip
                            return popularityData[context[0].dataIndex].name;
                        },
                        label: function(context) {
                            return 'Students Enrolled: ' + context.parsed.x;
                        }
                    }
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    grid: {
                        color: '#e5e7eb',
                        drawBorder: false
                    },
                    ticks: {
                        font: {
                            size: 12,
                            weight: '500'
                        },
                        color: '#6b7280',
                        stepSize: 1,
                        precision: 0
                    },
                    title: {
                        display: true,
                        text: 'Number of Students',
                        font: {
                            size: 13,
                            weight: '600'
                        },
                        color: '#374151'
                    }
                },
                y: {
                    grid: {
                        display: false,
                        drawBorder: false
                    },
                    ticks: {
                        font: {
                            size: 12,
                            weight: '500'
                        },
                        color: '#1f2937',
                        padding: 10
                    }
                }
            },
            layout: {
                padding: {
                    top: 10,
                    bottom: 10,
                    left: 10,
                    right: 20
                }
            }
        }
    });
<?php endif; ?>

// Initialize User Distribution Chart
<?php if ($user_distribution['total'] > 0): ?>
    const userDistCtx = document.getElementById('userDistributionChart');
    new Chart(userDistCtx, {
        type: 'pie',
        data: {
            labels: ['Students', 'Teachers', 'Managers'],
            datasets: [{
                data: [
                    <?php echo $user_distribution['students']; ?>,
                    <?php echo $user_distribution['teachers']; ?>,
                    <?php echo $user_distribution['managers']; ?>
                ],
                backgroundColor: ['#3b82f6', '#ef4444', '#eab308'],
                borderWidth: 2,
                borderColor: '#ffffff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    display: true,
                    position: 'bottom',
                    labels: {
                        usePointStyle: true,
                        padding: 20,
                        font: {
                            size: 13,
                            family: 'Inter'
                        }
                    }
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            const label = context.label || '';
                            const value = context.parsed;
                            const total = <?php echo $user_distribution['total']; ?>;
                            const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                            return label + ': ' + value + ' (' + percentage + '%)';
                        }
                    }
                }
            }
        }
    });
<?php endif; ?>

// Initialize School Course Status Chart (School Overview)
<?php if (!empty($courses_data)): ?>
    const schoolCourseStatusCtx = document.getElementById('schoolCourseStatusChart');
    const coursesWithStudents = <?php echo count(array_filter($courses_data, function($c) { return $c['total_enrolled'] > 0; })); ?>;
    const coursesWithoutStudents = <?php echo count(array_filter($courses_data, function($c) { return $c['total_enrolled'] == 0; })); ?>;
    
    new Chart(schoolCourseStatusCtx, {
        type: 'pie',
        data: {
            labels: ['Courses with Students', 'Empty Courses'],
            datasets: [{
                data: [coursesWithStudents, coursesWithoutStudents],
                backgroundColor: ['#10b981', '#ef4444'],
                borderColor: '#ffffff',
                borderWidth: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    display: true,
                    position: 'bottom',
                    labels: {
                        usePointStyle: true,
                        padding: 15,
                        font: {
                            size: 12,
                            weight: '600'
                        }
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    padding: 12,
                    callbacks: {
                        label: function(context) {
                            const label = context.label || '';
                            const value = context.parsed;
                            const total = coursesWithStudents + coursesWithoutStudents;
                            const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                            return label + ': ' + value + ' courses (' + percentage + '%)';
                        }
                    }
                }
            }
        }
    });
<?php endif; ?>

// Initialize School Engagement Chart (School Overview)
<?php if ($student_analytics['total_students'] > 0): ?>
    const schoolEngagementCtx = document.getElementById('schoolEngagementChart');
    
    new Chart(schoolEngagementCtx, {
        type: 'pie',
        data: {
            labels: ['Highly Engaged (Active)', 'Low Engagement (Inactive)'],
            datasets: [{
                data: [
                    <?php echo $student_analytics['active_students']; ?>,
                    <?php echo $student_analytics['total_students'] - $student_analytics['active_students']; ?>
                ],
                backgroundColor: ['#10b981', '#f59e0b'],
                borderColor: '#ffffff',
                borderWidth: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    display: true,
                    position: 'bottom',
                    labels: {
                        usePointStyle: true,
                        padding: 15,
                        font: {
                            size: 12,
                            weight: '600'
                        }
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    padding: 12,
                    callbacks: {
                        label: function(context) {
                            const label = context.label || '';
                            const value = context.parsed;
                            const total = <?php echo $student_analytics['total_students']; ?>;
                            const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                            return label + ': ' + value + ' students (' + percentage + '%)';
                        }
                    }
                }
            }
        }
    });
<?php endif; ?>

// Toggle chart data visibility
function toggleChartData(courseId) {
    const dataDiv = document.getElementById('chart-data-' + courseId);
    const link = event.target;
    
    if (dataDiv.style.display === 'none') {
        dataDiv.style.display = 'block';
        link.textContent = 'Hide chart data';
    } else {
        dataDiv.style.display = 'none';
        link.textContent = 'Show chart data';
    }
}

// Track current active tab
let currentActiveTab = 'courses';

// Switch between tabs
function switchTab(tabName) {
    // Hide all tab contents
    const tabContents = document.querySelectorAll('.tab-content');
    tabContents.forEach(content => {
        content.classList.remove('active');
    });
    
    // Remove active class from all tab buttons
    const tabButtons = document.querySelectorAll('.tab-button');
    tabButtons.forEach(button => {
        button.classList.remove('active');
    });
    
    // Show selected tab content
    const selectedTab = document.getElementById('tab-' + tabName);
    if (selectedTab) {
        selectedTab.classList.add('active');
    }
    
    // Add active class to clicked button
    event.target.classList.add('active');
    
    // Update current active tab
    currentActiveTab = tabName;
}

// Universal download function - downloads based on active tab
function downloadCurrentTab() {
    const format = document.getElementById('universalDownloadFormat').value;
    let url = '<?php echo $CFG->wwwroot; ?>/theme/remui_kids/school_manager/';
    
    // Determine which download handler to use based on active tab
    switch(currentActiveTab) {
        case 'courses':
            url += 'download_courses_report.php?format=' + format;
            break;
        case 'activity':
            url += 'download_activity_report.php?format=' + format;
            break;
        case 'completion':
            url += 'download_completion_report.php?format=' + format;
            break;
        case 'distribution':
            url += 'download_user_distribution.php?format=' + format;
            break;
        case 'schooloverview':
            url += 'download_school_overview.php?format=' + format;
            break;
        case 'teacherload':
            url += 'download_teacher_load.php?format=' + format;
            break;
        case 'loginreports':
            url += 'download_login_reports.php?format=' + format;
            break;
        default:
            url += 'download_courses_report.php?format=' + format;
    }
    
    window.location.href = url;
}

// Toggle Course Completion Details Table
function toggleCompletionDetails() {
    const table = document.getElementById('completionDetailsTable');
    const chart = document.getElementById('completionRateChartContainer');
    const btn = document.getElementById('detailListBtn');
    
    if (table.style.display === 'none') {
        // Show table, hide chart
        table.style.display = 'block';
        chart.style.display = 'none';
        btn.innerHTML = '<i class="fa fa-chart-bar"></i> Show graph';
    } else {
        // Show chart, hide table
        table.style.display = 'none';
        chart.style.display = 'block';
        btn.innerHTML = '<i class="fa fa-list"></i> Detail in list';
    }
}

// Toggle Course Activity Details (Pie Chart vs Table)
function toggleActivityDetails() {
    const chartView = document.getElementById('activityChartView');
    const tableView = document.getElementById('activityTableView');
    const btn = document.getElementById('activityDetailBtn');
    
    if (tableView.style.display === 'none') {
        // Show table, hide pie chart
        tableView.style.display = 'block';
        chartView.style.display = 'none';
        btn.innerHTML = '<i class="fa fa-chart-pie"></i> Show Overview';
    } else {
        // Show pie chart, hide table
        tableView.style.display = 'none';
        chartView.style.display = 'block';
        btn.innerHTML = '<i class="fa fa-list"></i> View Detail';
    }
}
</script>

<?php
echo $OUTPUT->footer();
?>