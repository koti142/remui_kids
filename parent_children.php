<?php
/**
 * Parent Dashboard - My Children Page
 * COMPREHENSIVE VIEW with ALL real data parents need
 * 
 * Features:
 * - Detailed child information
 * - Real-time statistics
 * - Course progress
 * - Recent activities
 * - Upcoming assignments
 * - Teacher information
 * - Attendance records
 * - Grade details
 * - Professional design
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/lib/completionlib.php');
require_once($CFG->dirroot . '/lib/gradelib.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

// ========================================
// PARENT ACCESS CONTROL - CRITICAL!
// Only users with parent role can access this page
// ========================================
$parent_role = $DB->get_record('role', ['shortname' => 'parent']);
$system_context = context_system::instance();

$is_parent = false;
if ($parent_role) {
    $is_parent = user_has_role_assignment($USER->id, $parent_role->id, $system_context->id);
    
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
}

if (!$is_parent) {
    redirect(
        new moodle_url('/my/'),
        'You do not have permission to access the parent dashboard.',
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

// Set up page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/parent_children.php');
$PAGE->set_title('My Children - Parent Dashboard');
$PAGE->set_heading('My Children');
$PAGE->set_pagelayout('standard');

$userid = $USER->id;

// Include helper functions
require_once('lib/get_parent_children.php');

// Get children with basic info
$children_basic = get_parent_children($userid);

$children = [];

// Enhance each child's data with comprehensive information
foreach ($children_basic as $child_basic) {
    $child_id = $child_basic['id'];
    
    // Get full user record
    $child_user = $DB->get_record('user', ['id' => $child_id]);
    
    // ==========================================
    // 1. ENROLLED COURSES WITH DETAILED INFO
    // ==========================================
    $courses = [];
    $enrolled_courses = enrol_get_users_courses($child_id, true);
    
    foreach ($enrolled_courses as $course) {
        // Get course progress
        $completion = new completion_info($course);
        $progress_percentage = 0;
        
        if ($completion->is_enabled()) {
            $percentage = \core_completion\progress::get_course_progress_percentage($course, $child_id);
            $progress_percentage = ($percentage !== null && $percentage !== false) ? round((float)$percentage) : 0;
        }
        
        // Get course grade
        $course_grade = 'N/A';
        $course_grade_percentage = 0;
        try {
            $grade_item = grade_item::fetch(['courseid' => $course->id, 'itemtype' => 'course']);
            if ($grade_item) {
                $grade = new grade_grade(['itemid' => $grade_item->id, 'userid' => $child_id]);
                if ($grade && $grade->finalgrade !== null) {
                    $course_grade_percentage = grade_format_gradevalue($grade->finalgrade, $grade_item, true, GRADE_DISPLAY_TYPE_PERCENTAGE, 1);
                    $course_grade_percentage = str_replace('%', '', $course_grade_percentage);
                    $course_grade = grade_format_gradevalue($grade->finalgrade, $grade_item, true, GRADE_DISPLAY_TYPE_LETTER);
                }
            }
        } catch (Exception $e) {
            // Ignore grade errors
        }
        
        // Get teacher names
        $teachers = [];
        $context_course = context_course::instance($course->id);
        $teacher_roles = $DB->get_records_sql(
            "SELECT DISTINCT u.id, u.firstname, u.lastname
                FROM {user} u
             JOIN {role_assignments} ra ON ra.userid = u.id
                    JOIN {role} r ON r.id = ra.roleid
             WHERE ra.contextid = ?
             AND r.shortname IN ('editingteacher', 'teacher')
             LIMIT 3",
            [$context_course->id]
        );
        
        foreach ($teacher_roles as $teacher) {
            $teachers[] = fullname($teacher);
        }
        
        $courses[] = [
            'id' => $course->id,
            'name' => $course->fullname,
            'shortname' => $course->shortname,
            'progress' => $progress_percentage,
            'grade' => $course_grade,
            'grade_percentage' => $course_grade_percentage,
            'teachers' => $teachers,
            'url' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out()
        ];
    }
    
    // ==========================================
    // 2. RECENT GRADES (Last 10)
    // ==========================================
    $recent_grades = [];
    try {
        $sql = "SELECT gg.id, gg.finalgrade, gg.timemodified,
                       gi.itemname, gi.grademax, gi.itemtype, gi.itemmodule,
                       c.fullname as coursename, c.id as courseid
                FROM {grade_grades} gg
                JOIN {grade_items} gi ON gi.id = gg.itemid
                JOIN {course} c ON c.id = gi.courseid
                WHERE gg.userid = ?
                AND gg.finalgrade IS NOT NULL
                AND gi.itemtype != 'course'
                ORDER BY gg.timemodified DESC
                LIMIT 10";
        
        $grades = $DB->get_records_sql($sql, [$child_id]);
        
        foreach ($grades as $grade) {
            $finalgrade = $grade->finalgrade !== null ? (float)$grade->finalgrade : 0;
            $maxgrade = $grade->grademax !== null ? (float)$grade->grademax : 0;
            $percentage = $maxgrade > 0 ? round(($finalgrade / $maxgrade) * 100, 1) : 0;
            
            $recent_grades[] = [
                'name' => $grade->itemname,
                'course' => $grade->coursename,
                'grade' => round($finalgrade, 1),
                'max' => round($maxgrade, 1),
                'percentage' => $percentage,
                'date' => userdate($grade->timemodified, '%d %b, %Y'),
                'status' => $percentage >= 70 ? 'good' : ($percentage >= 50 ? 'average' : 'needs-attention')
            ];
        }
    } catch (Exception $e) {
        // Ignore errors
    }
    
    // ==========================================
    // 3. UPCOMING ASSIGNMENTS & DEADLINES
    // ==========================================
    $upcoming_assignments = [];
    try {
        $sql = "SELECT a.id, a.name, a.duedate, c.fullname as coursename, c.id as courseid,
                       asub.id as submission_id, asub.status as submission_status
                FROM {assign} a
                JOIN {course} c ON c.id = a.course
                JOIN {enrol} e ON e.courseid = c.id
                JOIN {user_enrolments} ue ON ue.enrolid = e.id
                LEFT JOIN {assign_submission} asub ON asub.assignment = a.id AND asub.userid = ?
                WHERE ue.userid = ?
                AND a.duedate > ?
                AND a.duedate < ?
                AND (asub.status IS NULL OR asub.status != 'submitted')
                ORDER BY a.duedate ASC
                LIMIT 10";
        
        $now = time();
        $in_30_days = $now + (30 * 24 * 60 * 60);
        
        $assignments = $DB->get_records_sql($sql, [$child_id, $child_id, $now, $in_30_days]);
        
        foreach ($assignments as $assignment) {
            $days_until = ceil(($assignment->duedate - $now) / (24 * 60 * 60));
            
            $upcoming_assignments[] = [
                'name' => $assignment->name,
                'course' => $assignment->coursename,
                'due_date' => userdate($assignment->duedate, '%d %b, %Y'),
                'days_until' => $days_until,
                'urgency' => $days_until <= 3 ? 'urgent' : ($days_until <= 7 ? 'soon' : 'normal'),
                'url' => (new moodle_url('/mod/assign/view.php', ['id' => $assignment->id]))->out()
            ];
                }
            } catch (Exception $e) {
        // Ignore errors
    }
    
    // ==========================================
    // 4. RECENT ACTIVITY LOG
    // ==========================================
    $recent_activities = [];
    try {
        $sql = "SELECT l.id, l.timecreated, l.action, l.target, l.objecttable, l.objectid,
                       c.fullname as coursename, l.contextinstanceid
                FROM {logstore_standard_log} l
                LEFT JOIN {course} c ON c.id = l.courseid
                WHERE l.userid = ?
                AND l.timecreated > ?
                AND l.action IN ('viewed', 'submitted', 'updated', 'created')
                ORDER BY l.timecreated DESC
                LIMIT 15";
        
        $last_week = time() - (7 * 24 * 60 * 60);
        $logs = $DB->get_records_sql($sql, [$child_id, $last_week]);
        
        foreach ($logs as $log) {
            $activity_icon = 'fa-circle';
            $activity_type = ucfirst($log->action);
            
            if ($log->target == 'course') {
                $activity_icon = 'fa-book';
                $activity_type = 'Viewed Course';
            } elseif ($log->target == 'course_module') {
                $activity_icon = 'fa-file';
                $activity_type = 'Accessed Activity';
            } elseif ($log->action == 'submitted') {
                $activity_icon = 'fa-check-circle';
                $activity_type = 'Submitted Assignment';
            }
            
            $recent_activities[] = [
                'icon' => $activity_icon,
                'type' => $activity_type,
                'course' => $log->coursename ?: 'System',
                'time' => userdate($log->timecreated, '%d %b, %I:%M %p'),
                'time_ago' => format_time(time() - $log->timecreated)
            ];
        }
    } catch (Exception $e) {
        // Ignore errors
    }
    
    // ==========================================
    // 5. ATTENDANCE DETAILS
    // ==========================================
    $attendance_data = [];
    $attendance_summary = [
        'percentage' => 0,
        'present' => 0,
        'absent' => 0,
        'late' => 0,
        'excused' => 0,
        'total' => 0
    ];
    
    try {
        if ($DB->get_manager()->table_exists('attendance_log')) {
            $sql = "SELECT al.id, al.sessdate, al.description,
                           atts.acronym, atts.description as status_desc,
                           c.fullname as coursename
                    FROM {attendance_log} al
                    JOIN {attendance_statuses} atts ON atts.id = al.statusid
                    JOIN {attendance_sessions} asess ON asess.id = al.sessionid
                    JOIN {attendance} att ON att.id = asess.attendanceid
                    JOIN {course} c ON c.id = att.course
                    WHERE al.studentid = ?
                    ORDER BY al.sessdate DESC
                    LIMIT 20";
            
            $attendance_records = $DB->get_records_sql($sql, [$child_id]);
            
            foreach ($attendance_records as $record) {
                $status_class = 'present';
                if ($record->acronym == 'A') {
                    $status_class = 'absent';
                    $attendance_summary['absent']++;
                } elseif ($record->acronym == 'P') {
                    $status_class = 'present';
                    $attendance_summary['present']++;
                } elseif ($record->acronym == 'L') {
                    $status_class = 'late';
                    $attendance_summary['late']++;
                } elseif ($record->acronym == 'E') {
                    $status_class = 'excused';
                    $attendance_summary['excused']++;
                }
                
                $attendance_summary['total']++;
                
                $attendance_data[] = [
                    'date' => userdate($record->sessdate, '%d %b, %Y'),
                    'course' => $record->coursename,
                    'status' => $record->status_desc,
                    'status_class' => $status_class,
                    'description' => $record->description
                ];
            }
            
            if ($attendance_summary['total'] > 0) {
                $present = (int)$attendance_summary['present'];
                $total = (int)$attendance_summary['total'];
                $attendance_summary['percentage'] = round(($present / $total) * 100, 1);
            }
            }
        } catch (Exception $e) {
        // Ignore errors
    }
    
    // ==========================================
    // 6. TEACHERS LIST
    // ==========================================
    $child_teachers = [];
    try {
        $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.email, u.phone1,
                       GROUP_CONCAT(DISTINCT c.fullname SEPARATOR '|||') as courses
                FROM {user} u
                JOIN {role_assignments} ra ON ra.userid = u.id
                JOIN {context} ctx ON ctx.id = ra.contextid
                JOIN {role} r ON r.id = ra.roleid
                JOIN {course} c ON c.id = ctx.instanceid
                JOIN {enrol} e ON e.courseid = c.id
                JOIN {user_enrolments} ue ON ue.enrolid = e.id
                WHERE ue.userid = ?
                AND ctx.contextlevel = 50
                AND r.shortname IN ('editingteacher', 'teacher')
                AND u.deleted = 0
                GROUP BY u.id, u.firstname, u.lastname, u.email, u.phone1
                ORDER BY u.firstname, u.lastname";
        
        $teachers = $DB->get_records_sql($sql, [$child_id]);
        
        foreach ($teachers as $teacher) {
            $courses_array = explode('|||', $teacher->courses);
            $courses_display = implode(', ', array_slice($courses_array, 0, 2));
            if (count($courses_array) > 2) {
                $courses_display .= ' +' . (count($courses_array) - 2);
            }
            
            $child_teachers[] = [
                'id' => $teacher->id,
                'name' => fullname($teacher),
                'email' => $teacher->email,
                'phone' => $teacher->phone1 ?: 'N/A',
                'courses' => $courses_display,
                'message_url' => (new moodle_url('/message/index.php', ['id' => $teacher->id]))->out()
        ];
    }
} catch (Exception $e) {
        // Ignore errors
    }
    
    // ==========================================
    // 7. STATISTICS SUMMARY
    // ==========================================
    
    // Calculate completed and pending assignments from data
    $completed_assignments_count = 0;
    $pending_assignments_count = 0;
    
    try {
        $sql_completed = "SELECT COUNT(*) as total
                         FROM {assign_submission} asub
                         JOIN {assign} a ON a.id = asub.assignment
                         JOIN {course} c ON c.id = a.course
                         JOIN {enrol} e ON e.courseid = c.id
                         JOIN {user_enrolments} ue ON ue.enrolid = e.id
                         WHERE ue.userid = :userid
                         AND asub.userid = :userid2
                         AND asub.status = 'submitted'";
        
        $completed_result = $DB->get_record_sql($sql_completed, [
            'userid' => $child_id,
            'userid2' => $child_id
        ]);
        $completed_assignments_count = $completed_result ? (int)$completed_result->total : 0;
        
        $sql_pending = "SELECT COUNT(*) as total
                       FROM {assign} a
                       JOIN {course} c ON c.id = a.course
                       JOIN {enrol} e ON e.courseid = c.id
                       JOIN {user_enrolments} ue ON ue.enrolid = e.id
                       LEFT JOIN {assign_submission} asub ON asub.assignment = a.id AND asub.userid = :userid
                       WHERE ue.userid = :userid2
                       AND (asub.id IS NULL OR asub.status != 'submitted')
                       AND a.duedate > :now";
        
        $pending_result = $DB->get_record_sql($sql_pending, [
            'userid' => $child_id,
            'userid2' => $child_id,
            'now' => time()
        ]);
        $pending_assignments_count = $pending_result ? (int)$pending_result->total : 0;
    } catch (Exception $e) {
        error_log("Error calculating assignments: " . $e->getMessage());
    }
    
    $statistics = [
        'total_courses' => count($courses),
        'average_progress' => count($courses) > 0 ? round(array_sum(array_column($courses, 'progress')) / count($courses), 1) : 0,
        'attendance_percentage' => $attendance_summary['percentage'] ?? 0,
        'completed_assignments' => $completed_assignments_count,
        'pending_assignments' => $pending_assignments_count,
        'total_teachers' => count($child_teachers),
        'recent_activities_count' => count($recent_activities),
        'upcoming_deadlines' => count($upcoming_assignments)
    ];
    
    // Build comprehensive child data array
    $children[] = [
        // Basic Info
        'id' => $child_id,
        'name' => $child_basic['name'],
        'email' => $child_user->email,
        'phone' => $child_user->phone1 ?: $child_user->phone2 ?: 'Not provided',
        'address' => $child_user->address ?: 'Not provided',
        'city' => $child_user->city ?: '',
        'country' => $child_user->country ?: '',
        'class' => $child_basic['class'],
        'section' => 'A', // From cohort if available
        'roll' => str_pad($child_id, 3, '0', STR_PAD_LEFT),
        'admission_date' => date('d M, Y', $child_user->timecreated),
        'cohort' => $child_basic['cohortname'] ?: 'N/A',
        
        // Statistics
        'statistics' => $statistics,
        
        // Detailed Data
        'courses' => $courses,
        'recent_grades' => $recent_grades,
        'upcoming_assignments' => $upcoming_assignments,
        'recent_activities' => $recent_activities,
        'attendance_data' => $attendance_data,
        'attendance_summary' => $attendance_summary,
        'teachers' => $child_teachers,
        
        // Avatar
        'avatar_initial' => strtoupper(substr($child_basic['name'], 0, 1)),
        'avatar_color' => ['#60a5fa', '#3b82f6', '#10b981', '#f59e0b', '#8b5cf6', '#ec4899'][array_rand(['#60a5fa', '#3b82f6', '#10b981', '#f59e0b', '#8b5cf6', '#ec4899'])]
    ];
}

echo $OUTPUT->header();
include_once('components/parent_sidebar.php');
?>

<link rel="stylesheet" href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/style/parent_dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
/* Compact Simple Design */
.parent-main-content {
    margin-left: 280px;
    min-height: 100vh;
    background: #f8fafc;
    padding: 20px 25px;
}

.page-header-comprehensive {
    background: linear-gradient(135deg, #3b82f6, #2563eb);
    color: white;
    padding: 20px 25px;
    border-radius: 12px;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(59, 130, 246, 0.2);
}

.page-title-comprehensive {
    font-size: 24px;
    font-weight: 700;
    margin: 0 0 4px 0;
}

.page-subtitle {
    font-size: 13px;
    opacity: 0.9;
    margin: 0;
}

/* Compact Child Card */
.child-master-card {
    background: white;
    border-radius: 12px;
    padding: 0;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    overflow: hidden;
}

/* Compact Child Header */
.child-header-section {
    background: #f8fafc;
    padding: 18px 20px;
    border-bottom: 1px solid #e5e7eb;
    display: flex;
    align-items: center;
    gap: 15px;
}

.child-avatar-large {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 24px;
    font-weight: 700;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
    flex-shrink: 0;
}

.child-header-info {
    flex: 1;
}

.child-name-large {
    font-size: 20px;
    font-weight: 700;
    color: #4b5563;
    margin: 0 0 8px 0;
}

.child-meta-info {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.child-meta-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    background: white;
    border-radius: 8px;
    font-size: 11px;
    color: #6b7280;
    border: 1px solid #e5e7eb;
}

.child-meta-badge i {
    color: #3b82f6;
    font-size: 10px;
}

/* Compact Statistics */
.statistics-dashboard {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 12px;
    padding: 15px 20px;
    background: #fafbfc;
}

.stat-card {
    background: white;
    padding: 12px;
    border-radius: 10px;
    text-align: center;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.06);
    border-left: 3px solid;
}

.stat-card.blue { border-left-color: #3b82f6; }
.stat-card.green { border-left-color: #10b981; }
.stat-card.orange { border-left-color: #f59e0b; }
.stat-card.purple { border-left-color: #8b5cf6; }
.stat-card.red { border-left-color: #ef4444; }

.stat-icon {
    font-size: 20px;
    margin-bottom: 6px;
}

.stat-card.blue .stat-icon { color: #3b82f6; }
.stat-card.green .stat-icon { color: #10b981; }
.stat-card.orange .stat-icon { color: #f59e0b; }
.stat-card.purple .stat-icon { color: #8b5cf6; }
.stat-card.red .stat-icon { color: #ef4444; }

.stat-value {
    font-size: 22px;
    font-weight: 700;
    color: #4b5563;
    margin: 0 0 4px 0;
}

.stat-label {
    font-size: 10px;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    margin: 0;
}

/* Compact Tabs */
.child-tabs {
    display: flex;
    gap: 0;
    background: #f9fafb;
    padding: 0;
    border-bottom: 1px solid #e5e7eb;
    overflow-x: auto;
}

.child-tab {
    padding: 10px 18px;
    border: none;
    background: transparent;
    color: #6b7280;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    white-space: nowrap;
    border-bottom: 2px solid transparent;
}

.child-tab:hover {
    background: #f3f4f6;
    color: #4b5563;
}

.child-tab.active {
    background: white;
    color: #3b82f6;
    border-bottom-color: #3b82f6;
}

.child-tab i {
    font-size: 11px;
    margin-right: 4px;
}

.tab-content-area {
    display: none;
    padding: 20px;
}

.tab-content-area.active {
    display: block;
}

/* Compact Courses */
.courses-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 12px;
}

.course-card {
    background: white;
    padding: 15px;
    border-radius: 10px;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.08);
    border-left: 3px solid #3b82f6;
}

.course-name {
    font-size: 15px;
    font-weight: 700;
    color: #4b5563;
    margin: 0 0 8px 0;
}

.course-teachers {
    font-size: 11px;
    color: #6b7280;
    margin: 0 0 10px 0;
}

.course-teachers i {
    color: #60a5fa;
}

.course-stats {
    display: flex;
    justify-content: space-between;
    margin-bottom: 15px;
}

.course-stat-item {
    text-align: center;
}

.course-stat-value {
    font-size: 20px;
    font-weight: 700;
    color: #4b5563;
}

.course-stat-label {
    font-size: 11px;
    color: #9ca3af;
    text-transform: uppercase;
}

.progress-bar-container {
    height: 8px;
    background: #e5e7eb;
    border-radius: 10px;
    overflow: hidden;
    margin-top: 10px;
}

.progress-bar {
    height: 100%;
    background: linear-gradient(90deg, #10b981, #059669);
    border-radius: 10px;
    transition: width 0.5s ease;
}

/* Compact Grades */
.grades-list {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 10px;
}

.grade-item {
    background: white;
    padding: 12px 15px;
    border-radius: 8px;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.06);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.grade-info {
    flex: 1;
}

.grade-name {
    font-size: 13px;
    font-weight: 600;
    color: #4b5563;
    margin: 0 0 3px 0;
}

.grade-course {
    font-size: 11px;
    color: #6b7280;
}

.grade-score {
    text-align: right;
}

.grade-percentage {
    font-size: 20px;
    font-weight: 700;
    margin: 0;
}

.grade-percentage.good { color: #10b981; }
.grade-percentage.average { color: #f59e0b; }
.grade-percentage.needs-attention { color: #ef4444; }

.grade-date {
    font-size: 12px;
    color: #9ca3af;
    margin: 5px 0 0 0;
}

/* Compact Assignments */
.assignments-list {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 10px;
}

.assignment-item {
    background: white;
    padding: 12px 15px;
    border-radius: 8px;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.06);
    border-left: 3px solid;
}

.assignment-item.urgent { border-left-color: #ef4444; }
.assignment-item.soon { border-left-color: #f59e0b; }
.assignment-item.normal { border-left-color: #10b981; }

.assignment-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 6px;
}

.assignment-name {
    font-size: 13px;
    font-weight: 600;
    color: #4b5563;
    margin: 0;
}

.assignment-urgency {
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
}

.assignment-urgency.urgent {
    background: #fee2e2;
    color: #991b1b;
}

.assignment-urgency.soon {
    background: #fef3c7;
    color: #92400e;
}

.assignment-urgency.normal {
    background: #d1fae5;
    color: #065f46;
}

.assignment-course {
    font-size: 13px;
    color: #6b7280;
    margin: 5px 0;
}

.assignment-due {
    font-size: 14px;
    color: #4b5563;
    margin: 0;
}

/* Activities Timeline */
.activities-timeline {
    position: relative;
    padding-left: 40px;
}

.activities-timeline::before {
    content: '';
    position: absolute;
    left: 15px;
    top: 0;
    bottom: 0;
    width: 2px;
    background: #e5e7eb;
}

.activity-item {
    position: relative;
    padding: 15px 20px;
    margin-bottom: 15px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
}

.activity-item::before {
    content: '';
    position: absolute;
    left: -30px;
    top: 20px;
    width: 12px;
    height: 12px;
    background: #60a5fa;
    border-radius: 50%;
    border: 3px solid white;
    box-shadow: 0 0 0 2px #e5e7eb;
}

.activity-type {
    font-size: 14px;
    font-weight: 600;
    color: #4b5563;
    margin: 0 0 5px 0;
}

.activity-details {
    font-size: 13px;
    color: #6b7280;
    margin: 0;
}

.activity-time {
    font-size: 12px;
    color: #9ca3af;
    margin: 5px 0 0 0;
}

/* Teachers Grid */
.teachers-mini-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 20px;
}

.teacher-mini-card {
    background: white;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
    transition: all 0.3s ease;
}

.teacher-mini-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
}

.teacher-mini-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 15px;
}

.teacher-mini-avatar {
    width: 50px;
    height: 50px;
    background: linear-gradient(135deg, #60a5fa, #3b82f6);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 20px;
    font-weight: 700;
}

.teacher-mini-name {
    font-size: 16px;
    font-weight: 600;
    color: #4b5563;
    margin: 0 0 5px 0;
}

.teacher-mini-courses {
    font-size: 12px;
    color: #6b7280;
}

.teacher-contact {
    font-size: 13px;
    color: #4b5563;
    margin: 5px 0;
}

.teacher-contact i {
    color: #60a5fa;
    width: 16px;
}

.teacher-message-btn {
    width: 100%;
    padding: 10px;
    background: linear-gradient(135deg, #60a5fa, #3b82f6);
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-block;
    text-align: center;
}

.teacher-message-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(96, 165, 250, 0.3);
    text-decoration: none;
    color: white;
}

/* Attendance Table */
.attendance-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0 10px;
}

.attendance-table th {
    background: #f9fafb;
    padding: 15px;
    text-align: left;
    font-size: 13px;
    font-weight: 700;
    color: #374151;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.attendance-table td {
    background: white;
    padding: 15px;
    font-size: 14px;
    color: #4b5563;
}

.attendance-table tr {
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.04);
}

.attendance-status {
    display: inline-block;
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.attendance-status.present {
    background: #d1fae5;
    color: #065f46;
}

.attendance-status.absent {
    background: #fee2e2;
    color: #991b1b;
}

.attendance-status.late {
    background: #fef3c7;
    color: #92400e;
}

.attendance-status.excused {
    background: #dbeafe;
    color: #1e40af;
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #9ca3af;
}

.empty-icon {
    font-size: 64px;
    color: #d1d5db;
    margin-bottom: 20px;
}

.empty-title {
    font-size: 24px;
    font-weight: 700;
    color: #4b5563;
    margin: 0 0 10px 0;
}

.empty-text {
    font-size: 16px;
    color: #6b7280;
}

/* Responsive */
@media (max-width: 1024px) {
    .statistics-dashboard {
        grid-template-columns: repeat(3, 1fr);
    }
}

@media (max-width: 768px) {
    .parent-main-content {
        margin-left: 0;
        padding: 15px;
    }
    
    .statistics-dashboard {
        grid-template-columns: repeat(2, 1fr);
        padding: 12px;
    }
    
    .child-header-section {
        padding: 12px 15px;
    }
    
    .courses-grid,
    .grades-list,
    .assignments-list {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="parent-main-content">
        <!-- Page Header -->
    <div class="page-header-comprehensive">
        <h1 class="page-title-comprehensive">
            <i class="fas fa-users"></i> My Children
            </h1>
        <p class="page-subtitle">Comprehensive view of all information about your children</p>
        </div>

        <?php if (empty($children)): ?>
    <!-- No Children State -->
    <div class="empty-state">
        <div class="empty-icon"><i class="fas fa-users"></i></div>
        <h2 class="empty-title">No Children Found</h2>
        <p class="empty-text">You don't have any children linked to your parent account yet.</p>
        <div style="margin-top: 30px;">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/quick_setup_parent.php" class="teacher-message-btn" style="display: inline-block; width: auto; padding: 12px 30px;">
                <i class="fas fa-plus"></i> Link Children
            </a>
        </div>
    </div>
    <?php else: ?>
    
    <?php foreach ($children as $child): ?>
    <!-- Child Master Card -->
    <div class="child-master-card">
        <!-- Header Section -->
        <div class="child-header-section">
            <div class="child-avatar-large" style="background: <?php echo $child['avatar_color']; ?>;">
                <?php echo $child['avatar_initial']; ?>
            </div>
            <div class="child-header-info">
                <h2 class="child-name-large"><?php echo htmlspecialchars($child['name']); ?></h2>
                <div class="child-meta-info">
                    <div class="child-meta-badge">
                        <i class="fas fa-graduation-cap"></i>
                        <span>Class <?php echo htmlspecialchars($child['class']); ?></span>
                    </div>
                    <div class="child-meta-badge">
                        <i class="fas fa-id-card"></i>
                        <span>Roll: <?php echo htmlspecialchars($child['roll']); ?></span>
                    </div>
                    <div class="child-meta-badge">
                <i class="fas fa-users"></i>
                        <span><?php echo htmlspecialchars($child['cohort']); ?></span>
            </div>
                    <div class="child-meta-badge">
                        <i class="fas fa-calendar"></i>
                        <span>Enrolled: <?php echo htmlspecialchars($child['admission_date']); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Statistics Dashboard -->
        <div class="statistics-dashboard">
            <div class="stat-card blue">
                <div class="stat-icon"><i class="fas fa-book"></i></div>
                <p class="stat-value"><?php echo $child['statistics']['total_courses']; ?></p>
                <p class="stat-label">Total Courses</p>
            </div>
            <div class="stat-card green">
                <div class="stat-icon"><i class="fas fa-chart-line"></i></div>
                <p class="stat-value"><?php echo $child['statistics']['average_progress']; ?>%</p>
                <p class="stat-label">Avg Progress</p>
            </div>
            <div class="stat-card orange">
                <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
                <p class="stat-value"><?php echo $child['statistics']['attendance_percentage']; ?>%</p>
                <p class="stat-label">Attendance</p>
            </div>
            <div class="stat-card purple">
                <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                <p class="stat-value"><?php echo $child['statistics']['completed_assignments']; ?></p>
                <p class="stat-label">Completed</p>
            </div>
            <div class="stat-card red">
                <div class="stat-icon"><i class="fas fa-clock"></i></div>
                <p class="stat-value"><?php echo $child['statistics']['pending_assignments']; ?></p>
                <p class="stat-label">Pending</p>
            </div>
            <div class="stat-card blue">
                <div class="stat-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                <p class="stat-value"><?php echo $child['statistics']['total_teachers']; ?></p>
                <p class="stat-label">Teachers</p>
            </div>
            </div>
            
        <!-- Tabs Navigation -->
        <div class="child-tabs">
            <button class="child-tab active" onclick="switchChildTab(event, 'courses-<?php echo $child['id']; ?>')">
                <i class="fas fa-book"></i> Courses
            </button>
            <button class="child-tab" onclick="switchChildTab(event, 'grades-<?php echo $child['id']; ?>')">
                <i class="fas fa-chart-bar"></i> Recent Grades
            </button>
            <button class="child-tab" onclick="switchChildTab(event, 'assignments-<?php echo $child['id']; ?>')">
                <i class="fas fa-tasks"></i> Upcoming Assignments
            </button>
            <button class="child-tab" onclick="switchChildTab(event, 'activity-<?php echo $child['id']; ?>')">
                <i class="fas fa-history"></i> Recent Activity
            </button>
            <button class="child-tab" onclick="switchChildTab(event, 'attendance-<?php echo $child['id']; ?>')">
                <i class="fas fa-calendar-check"></i> Attendance
            </button>
            <button class="child-tab" onclick="switchChildTab(event, 'teachers-<?php echo $child['id']; ?>')">
                <i class="fas fa-chalkboard-teacher"></i> Teachers
            </button>
            </div>
            
        <!-- Tab: Courses -->
        <div id="courses-<?php echo $child['id']; ?>" class="tab-content-area active">
            <?php if (!empty($child['courses'])): ?>
            <div class="courses-grid">
                <?php foreach ($child['courses'] as $course): ?>
                <div class="course-card">
                    <h3 class="course-name"><?php echo htmlspecialchars($course['name']); ?></h3>
                    <p class="course-teachers">
                        <i class="fas fa-user-tie"></i>
                        <?php echo !empty($course['teachers']) ? implode(', ', $course['teachers']) : 'No teacher assigned'; ?>
                    </p>
                    <div class="course-stats">
                        <div class="course-stat-item">
                            <p class="course-stat-value"><?php echo $course['progress']; ?>%</p>
                            <p class="course-stat-label">Progress</p>
                        </div>
                        <div class="course-stat-item">
                            <p class="course-stat-value" style="color: #f59e0b;"><?php echo $course['grade']; ?></p>
                            <p class="course-stat-label">Grade</p>
                        </div>
                    </div>
                    <div class="progress-bar-container">
                        <div class="progress-bar" style="width: <?php echo $course['progress']; ?>%;"></div>
                    </div>
                    <div style="margin-top: 15px;">
                        <a href="<?php echo $course['url']; ?>" class="teacher-message-btn" style="font-size: 13px; padding: 10px;">
                            <i class="fas fa-external-link-alt"></i> View Course
                </a>
            </div>
                </div>
                <?php endforeach; ?>
        </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="fas fa-book"></i></div>
                <p class="empty-title">No Courses</p>
                <p class="empty-text">This child is not enrolled in any courses yet.</p>
                </div>
            <?php endif; ?>
                        </div>

        <!-- Tab: Recent Grades -->
        <div id="grades-<?php echo $child['id']; ?>" class="tab-content-area">
            <?php if (!empty($child['recent_grades'])): ?>
            <div class="grades-list">
                <?php foreach ($child['recent_grades'] as $grade): ?>
                <div class="grade-item">
                    <div class="grade-info">
                        <h4 class="grade-name"><?php echo htmlspecialchars($grade['name']); ?></h4>
                        <p class="grade-course"><?php echo htmlspecialchars($grade['course']); ?></p>
                        </div>
                    <div class="grade-score">
                        <p class="grade-percentage <?php echo $grade['status']; ?>"><?php echo $grade['percentage']; ?>%</p>
                        <p style="font-size: 13px; color: #6b7280; margin: 5px 0 0 0;">
                            <?php echo $grade['grade']; ?>/<?php echo $grade['max']; ?>
                        </p>
                        <p class="grade-date"><?php echo $grade['date']; ?></p>
                        </div>
                        </div>
                <?php endforeach; ?>
                    </div>
            <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="fas fa-chart-bar"></i></div>
                <p class="empty-title">No Grades Yet</p>
                <p class="empty-text">No grades have been posted for this child.</p>
                </div>
            <?php endif; ?>
            </div>

        <!-- Tab: Upcoming Assignments -->
        <div id="assignments-<?php echo $child['id']; ?>" class="tab-content-area">
            <?php if (!empty($child['upcoming_assignments'])): ?>
            <div class="assignments-list">
                <?php foreach ($child['upcoming_assignments'] as $assignment): ?>
                <div class="assignment-item <?php echo $assignment['urgency']; ?>">
                    <div class="assignment-header">
                        <h4 class="assignment-name"><?php echo htmlspecialchars($assignment['name']); ?></h4>
                        <span class="assignment-urgency <?php echo $assignment['urgency']; ?>">
                            <?php 
                            if ($assignment['urgency'] == 'urgent') echo 'Due Soon!';
                            elseif ($assignment['urgency'] == 'soon') echo 'This Week';
                            else echo 'Upcoming';
                            ?>
                        </span>
                </div>
                    <p class="assignment-course"><?php echo htmlspecialchars($assignment['course']); ?></p>
                    <p class="assignment-due">
                        <i class="fas fa-calendar"></i> Due: <?php echo $assignment['due_date']; ?>
                        (<?php echo $assignment['days_until']; ?> days)
                    </p>
                </div>
                <?php endforeach; ?>
                </div>
            <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="fas fa-tasks"></i></div>
                <p class="empty-title">No Upcoming Assignments</p>
                <p class="empty-text">All caught up! No pending assignments.</p>
                </div>
            <?php endif; ?>
            </div>

        <!-- Tab: Recent Activity -->
        <div id="activity-<?php echo $child['id']; ?>" class="tab-content-area">
            <?php if (!empty($child['recent_activities'])): ?>
            <div class="activities-timeline">
                <?php foreach ($child['recent_activities'] as $activity): ?>
                <div class="activity-item">
                    <p class="activity-type">
                        <i class="fas <?php echo $activity['icon']; ?>"></i>
                        <?php echo htmlspecialchars($activity['type']); ?>
                    </p>
                    <p class="activity-details"><?php echo htmlspecialchars($activity['course']); ?></p>
                    <p class="activity-time"><?php echo $activity['time']; ?> (<?php echo $activity['time_ago']; ?> ago)</p>
                    </div>
                <?php endforeach; ?>
                    </div>
            <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="fas fa-history"></i></div>
                <p class="empty-title">No Recent Activity</p>
                <p class="empty-text">No activity recorded in the last 7 days.</p>
                    </div>
            <?php endif; ?>
                </div>

        <!-- Tab: Attendance -->
        <div id="attendance-<?php echo $child['id']; ?>" class="tab-content-area">
            <?php if (!empty($child['attendance_data'])): ?>
            <div style="background: #f9fafb; padding: 20px; border-radius: 12px; margin-bottom: 25px;">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; text-align: center;">
                    <div>
                        <p style="font-size: 24px; font-weight: 700; color: #10b981; margin: 0;">
                            <?php echo $child['attendance_summary']['present']; ?>
                        </p>
                        <p style="font-size: 12px; color: #6b7280; margin: 5px 0 0 0;">Present</p>
                    </div>
                    <div>
                        <p style="font-size: 24px; font-weight: 700; color: #ef4444; margin: 0;">
                            <?php echo $child['attendance_summary']['absent']; ?>
                        </p>
                        <p style="font-size: 12px; color: #6b7280; margin: 5px 0 0 0;">Absent</p>
                    </div>
                    <div>
                        <p style="font-size: 24px; font-weight: 700; color: #f59e0b; margin: 0;">
                            <?php echo $child['attendance_summary']['late']; ?>
                        </p>
                        <p style="font-size: 12px; color: #6b7280; margin: 5px 0 0 0;">Late</p>
                    </div>
                    <div>
                        <p style="font-size: 24px; font-weight: 700; color: #3b82f6; margin: 0;">
                            <?php echo $child['attendance_summary']['excused']; ?>
                        </p>
                        <p style="font-size: 12px; color: #6b7280; margin: 5px 0 0 0;">Excused</p>
                    </div>
                    </div>
                </div>

            <table class="attendance-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Course</th>
                        <th>Status</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($child['attendance_data'] as $attendance): ?>
                    <tr>
                        <td><?php echo $attendance['date']; ?></td>
                        <td><?php echo htmlspecialchars($attendance['course']); ?></td>
                        <td>
                            <span class="attendance-status <?php echo $attendance['status_class']; ?>">
                                <?php echo htmlspecialchars($attendance['status']); ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars($attendance['description'] ?: '-'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="fas fa-calendar-check"></i></div>
                <p class="empty-title">No Attendance Records</p>
                <p class="empty-text">Attendance tracking is not available or not recorded yet.</p>
                    </div>
            <?php endif; ?>
                    </div>

        <!-- Tab: Teachers -->
        <div id="teachers-<?php echo $child['id']; ?>" class="tab-content-area">
            <?php if (!empty($child['teachers'])): ?>
            <div class="teachers-mini-grid">
                <?php foreach ($child['teachers'] as $teacher): ?>
                <div class="teacher-mini-card">
                    <div class="teacher-mini-header">
                        <div class="teacher-mini-avatar">
                            <?php echo strtoupper(substr($teacher['name'], 0, 1)); ?>
                    </div>
                        <div>
                            <h4 class="teacher-mini-name"><?php echo htmlspecialchars($teacher['name']); ?></h4>
                            <p class="teacher-mini-courses"><?php echo htmlspecialchars($teacher['courses']); ?></p>
                </div>
            </div>
                    <div>
                        <p class="teacher-contact">
                            <i class="fas fa-envelope"></i>
                            <?php echo htmlspecialchars($teacher['email']); ?>
                        </p>
                        <p class="teacher-contact">
                            <i class="fas fa-phone"></i>
                            <?php echo htmlspecialchars($teacher['phone']); ?>
                        </p>
                    </div>
                    <div style="margin-top: 15px;">
                        <a href="<?php echo $teacher['message_url']; ?>" class="teacher-message-btn">
                            <i class="fas fa-comment"></i> Message Teacher
                </a>
            </div>
        </div>
        <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                <p class="empty-title">No Teachers</p>
                <p class="empty-text">No teachers are assigned to this child's courses.</p>
            </div>
        <?php endif; ?>
        </div>

    </div>
    <?php endforeach; ?>
    
    <?php endif; ?>
</div>

<script>
function switchChildTab(event, tabId) {
    // Get parent card
    const card = event.target.closest('.child-master-card');
    
    // Hide all tabs in this card
    const tabs = card.querySelectorAll('.tab-content-area');
    tabs.forEach(tab => tab.classList.remove('active'));
    
    // Remove active from all tab buttons in this card
    const tabButtons = card.querySelectorAll('.child-tab');
    tabButtons.forEach(btn => btn.classList.remove('active'));
    
    // Show selected tab
    document.getElementById(tabId).classList.add('active');
    
    // Add active to clicked button
    event.target.classList.add('active');
}
</script>

<?php echo $OUTPUT->footer(); ?>
