<?php
/**
 * Parent Dashboard - Weekly Timetable with Monthly Calendar
 * Professional schedule with monthly view and day-wise breakdown
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

// ========================================
// PARENT ACCESS CONTROL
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

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/parent_schedule.php');
$PAGE->set_title('Weekly Timetable');
$PAGE->set_pagelayout('standard');

$userid = $USER->id;

// Include child session manager
require_once('lib/child_session.php');
$selected_child = get_selected_child();

require_once('lib/get_parent_children.php');
$children = get_parent_children($userid);

// Get month and year from URL parameters
$month = optional_param('month', date('n'), PARAM_INT);
$year = optional_param('year', date('Y'), PARAM_INT);

// Get selected child info
$selected_child_name = '';
if ($selected_child && $selected_child !== 'all' && $selected_child != 0) {
    foreach ($children as $child) {
        if ($child['id'] == $selected_child) {
            $selected_child_name = $child['name'];
            break;
        }
    }
}

// Get all events and activities for the month
$events_by_date = [];
$total_events = 0;
$assignments_count = 0;
$quizzes_count = 0;
$lessons_count = 0;
$other_count = 0;

if ($selected_child && $selected_child !== 'all' && $selected_child != 0) {
    // Get date range for current month
    $month_start = mktime(0, 0, 0, $month, 1, $year);
    $month_end = mktime(23, 59, 59, $month, date('t', $month_start), $year);
    
    // Get enrolled courses
    $courses = enrol_get_users_courses($selected_child, true);
    
    foreach ($courses as $course) {
        // Get calendar events
        try {
            $sql_events = "SELECT e.*, c.fullname as coursename
                          FROM {event} e
                          LEFT JOIN {course} c ON c.id = e.courseid
                          WHERE e.courseid = :courseid
                          AND e.timestart BETWEEN :start AND :end
                          AND e.visible = 1
                          ORDER BY e.timestart ASC";
            
            $calendar_events = $DB->get_records_sql($sql_events, [
                'courseid' => $course->id,
                'start' => $month_start,
                'end' => $month_end
            ]);
            
            foreach ($calendar_events as $event) {
                $date_key = date('Y-m-d', $event->timestart);
                if (!isset($events_by_date[$date_key])) {
                    $events_by_date[$date_key] = [];
                }
                
                $events_by_date[$date_key][] = [
                    'id' => $event->id,
                    'name' => $event->name,
                    'type' => 'event',
                    'time' => $event->timestart,
                    'duration' => $event->timeduration,
                    'course' => $course->fullname,
                    'description' => $event->description,
                    'icon' => 'calendar-day',
                    'color' => '#14b8a6'
                ];
                $total_events++;
                $other_count++;
            }
        } catch (Exception $e) {}
        
        // Get assignments
        try {
            $sql_assign = "SELECT a.id, a.name, a.duedate, c.fullname as coursename
                          FROM {assign} a
                          JOIN {course} c ON c.id = a.course
                          WHERE a.course = :courseid
                          AND a.duedate BETWEEN :start AND :end
                          AND a.duedate > 0
                          ORDER BY a.duedate ASC";
            
            $assignments = $DB->get_records_sql($sql_assign, [
                'courseid' => $course->id,
                'start' => $month_start,
                'end' => $month_end
            ]);
            
            foreach ($assignments as $assign) {
                $date_key = date('Y-m-d', $assign->duedate);
                if (!isset($events_by_date[$date_key])) {
                    $events_by_date[$date_key] = [];
                }
                
                $events_by_date[$date_key][] = [
                    'id' => $assign->id,
                    'name' => $assign->name,
                    'type' => 'assignment',
                    'time' => $assign->duedate,
                    'course' => $course->fullname,
                    'icon' => 'file-alt',
                    'color' => '#f59e0b'
                ];
                $total_events++;
                $assignments_count++;
            }
        } catch (Exception $e) {}
        
        // Get quizzes
        try {
            $sql_quiz = "SELECT q.id, q.name, q.timeclose, c.fullname as coursename
                        FROM {quiz} q
                        JOIN {course} c ON c.id = q.course
                        WHERE q.course = :courseid
                        AND q.timeclose BETWEEN :start AND :end
                        AND q.timeclose > 0
                        ORDER BY q.timeclose ASC";
            
            $quizzes = $DB->get_records_sql($sql_quiz, [
                'courseid' => $course->id,
                'start' => $month_start,
                'end' => $month_end
            ]);
            
            foreach ($quizzes as $quiz) {
                $date_key = date('Y-m-d', $quiz->timeclose);
                if (!isset($events_by_date[$date_key])) {
                    $events_by_date[$date_key] = [];
                }
                
                $events_by_date[$date_key][] = [
                    'id' => $quiz->id,
                    'name' => $quiz->name,
                    'type' => 'quiz',
                    'time' => $quiz->timeclose,
                    'course' => $course->fullname,
                    'icon' => 'clipboard-check',
                    'color' => '#8b5cf6'
                ];
                $total_events++;
                $quizzes_count++;
            }
        } catch (Exception $e) {}
        
        // Get lessons
        try {
            $sql_lesson = "SELECT l.id, l.name, l.deadline, c.fullname as coursename
                          FROM {lesson} l
                          JOIN {course} c ON c.id = l.course
                          WHERE l.course = :courseid
                          AND l.deadline BETWEEN :start AND :end
                          AND l.deadline > 0
                          ORDER BY l.deadline ASC";
            
            $lessons = $DB->get_records_sql($sql_lesson, [
                'courseid' => $course->id,
                'start' => $month_start,
                'end' => $month_end
            ]);
            
            foreach ($lessons as $lesson) {
                $date_key = date('Y-m-d', $lesson->deadline);
                if (!isset($events_by_date[$date_key])) {
                    $events_by_date[$date_key] = [];
                }
                
                $events_by_date[$date_key][] = [
                    'id' => $lesson->id,
                    'name' => $lesson->name,
                    'type' => 'lesson',
                    'time' => $lesson->deadline,
                    'course' => $course->fullname,
                    'icon' => 'book-reader',
                    'color' => '#10b981'
                ];
                $total_events++;
                $lessons_count++;
            }
        } catch (Exception $e) {}
    }
}

// Sort events by time within each date
foreach ($events_by_date as $date => &$events) {
    usort($events, function($a, $b) {
        return $a['time'] - $b['time'];
    });
}

echo $OUTPUT->header();
include_once('components/parent_sidebar.php');
?>

<link rel="stylesheet" href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/style/parent_dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
/* Modern Timetable Styling */
.parent-main-content {
    margin-left: 280px;
    padding: 30px 40px;
    min-height: 100vh;
    background: linear-gradient(135deg, #f0f9ff 0%, #ffffff 100%);
}

.timetable-header {
    background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
    padding: 40px;
    border-radius: 20px;
    margin-bottom: 30px;
    box-shadow: 0 10px 40px rgba(59, 130, 246, 0.3);
    position: relative;
    overflow: hidden;
}

.timetable-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -10%;
    width: 500px;
    height: 500px;
    background: rgba(255, 255, 255, 0.15);
    border-radius: 50%;
}

.timetable-header h1 {
    color: white;
    font-size: 38px;
    font-weight: 800;
    margin: 0 0 10px 0;
    position: relative;
    z-index: 2;
}

.timetable-header p {
    color: rgba(255, 255, 255, 0.95);
    font-size: 17px;
    margin: 0;
    position: relative;
    z-index: 2;
}

/* Statistics */
.stats-grid-timetable {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 18px;
    margin-bottom: 30px;
}

.stat-card-timetable {
    background: white;
    border-radius: 16px;
    padding: 24px;
    text-align: center;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    transition: all 0.3s ease;
    border-top: 5px solid;
}

.stat-card-timetable:hover {
    transform: translateY(-8px);
    box-shadow: 0 12px 24px rgba(0, 0, 0, 0.15);
}

.stat-icon-timetable {
    font-size: 40px;
    margin-bottom: 12px;
}

.stat-value-timetable {
    font-size: 40px;
    font-weight: 800;
    margin: 8px 0;
    color: #4b5563;
}

.stat-label-timetable {
    font-size: 11px;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: 1px;
    font-weight: 700;
}

/* Month Navigation */
.month-navigation {
    background: white;
    padding: 20px 30px;
    border-radius: 16px;
    margin-bottom: 25px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.month-title {
    font-size: 28px;
    font-weight: 800;
    color: #4b5563;
    margin: 0;
}

.month-nav-buttons {
    display: flex;
    gap: 10px;
}

.month-nav-btn {
    padding: 12px 20px;
    background: white;
    border: 2px solid #e0f2fe;
    color: #3b82f6;
    border-radius: 10px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s;
}

.month-nav-btn:hover {
    background: #eff6ff;
    border-color: #3b82f6;
    transform: translateY(-2px);
}

/* Monthly Calendar */
.calendar-container {
    background: white;
    border-radius: 24px;
    padding: 40px;
    box-shadow: 0 10px 40px rgba(59, 130, 246, 0.15);
    margin-bottom: 35px;
    border: 1px solid #e0f2fe;
    position: relative;
    overflow: hidden;
}

.calendar-container::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -20%;
    width: 600px;
    height: 600px;
    background: radial-gradient(circle, rgba(59, 130, 246, 0.03) 0%, transparent 70%);
    pointer-events: none;
}

.calendar-header {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 12px;
    margin-bottom: 12px;
}

.calendar-day-name {
    text-align: center;
    font-weight: 800;
    font-size: 14px;
    color: white;
    padding: 16px 12px;
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    border-radius: 12px;
    text-transform: uppercase;
    letter-spacing: 1.5px;
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
    position: relative;
    overflow: hidden;
}

.calendar-day-name::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 2px;
    background: rgba(255, 255, 255, 0.4);
}

.calendar-grid {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 10px;
    position: relative;
    z-index: 1;
}

.calendar-day {
    min-height: 110px;
    padding: 16px;
    background: #ffffff;
    border: 2px solid #f0f4f8;
    border-radius: 14px;
    text-align: left;
    cursor: pointer;
    transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
    display: flex;
    flex-direction: column;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
    overflow: hidden;
}

.calendar-day::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, transparent 0%, rgba(59, 130, 246, 0.02) 100%);
    opacity: 0;
    transition: opacity 0.3s ease;
}

.calendar-day:hover::before {
    opacity: 1;
}

.calendar-day:hover {
    background: linear-gradient(135deg, #f0f9ff, #e0f2fe);
    border-color: #60a5fa;
    transform: translateY(-6px) scale(1.02);
    box-shadow: 0 12px 28px rgba(59, 130, 246, 0.2);
    z-index: 10;
}

.calendar-day.today {
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: white;
    border-color: #1d4ed8;
    box-shadow: 0 8px 24px rgba(59, 130, 246, 0.5);
    position: relative;
}

.calendar-day.today::after {
    content: 'TODAY';
    position: absolute;
    top: 8px;
    right: 8px;
    background: rgba(255, 255, 255, 0.25);
    backdrop-filter: blur(10px);
    color: white;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1px;
}

.calendar-day.has-events {
    background: linear-gradient(135deg, #f0f9ff, #e0f2fe);
    border: 2px solid #93c5fd;
    border-left: 6px solid #3b82f6;
    font-weight: 700;
}

.calendar-day.has-events:hover {
    border-left-width: 8px;
}

.calendar-day.other-month {
    opacity: 0.25;
    background: #f8fafc;
    border-color: #f1f5f9;
    pointer-events: none;
}

.day-number {
    font-size: 22px;
    font-weight: 800;
    margin-bottom: 10px;
    line-height: 1;
    position: relative;
    z-index: 1;
}

.day-count {
    font-size: 12px;
    background: linear-gradient(135deg, #3b82f6, #2563eb);
    color: white;
    padding: 5px 12px;
    border-radius: 16px;
    font-weight: 800;
    display: inline-block;
    margin-top: auto;
    box-shadow: 0 3px 10px rgba(59, 130, 246, 0.4);
    position: relative;
    z-index: 1;
    letter-spacing: 0.5px;
}

.calendar-day.today .day-count {
    background: white;
    color: #3b82f6;
    box-shadow: 0 3px 10px rgba(255, 255, 255, 0.5);
}

.calendar-day.has-events .day-number {
    color: #3b82f6;
}

/* Day Details Panel */
.day-details-panel {
    background: linear-gradient(135deg, #ffffff, #f8fafc);
    border-radius: 20px;
    padding: 35px;
    box-shadow: 0 10px 40px rgba(59, 130, 246, 0.15);
    margin-top: 30px;
    display: none;
    border: 2px solid #e0f2fe;
}

.day-details-panel.active {
    display: block;
    animation: slideDown 0.4s cubic-bezier(0.4, 0, 0.2, 1);
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-30px) scale(0.98);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.day-details-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    padding-bottom: 24px;
    border-bottom: 3px solid #e0f2fe;
}

.day-details-title {
    font-size: 28px;
    font-weight: 800;
    color: #4b5563;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 12px;
}

.day-details-title i {
    color: #3b82f6;
}

.close-details-btn {
    background: linear-gradient(135deg, #fee2e2, #fecaca);
    color: #991b1b;
    padding: 12px 24px;
    border: none;
    border-radius: 12px;
    font-weight: 800;
    cursor: pointer;
    transition: all 0.3s;
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.2);
}

.close-details-btn:hover {
    background: linear-gradient(135deg, #fecaca, #fca5a5);
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(239, 68, 68, 0.3);
}

.activity-list {
    display: grid;
    gap: 12px;
}

.activity-item {
    background: white;
    padding: 24px;
    border-radius: 16px;
    border-left: 6px solid;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
    overflow: hidden;
}

.activity-item::before {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 100px;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(0, 0, 0, 0.02));
    pointer-events: none;
}

.activity-item:hover {
    transform: translateX(12px);
    box-shadow: 0 10px 32px rgba(0, 0, 0, 0.15);
}

.activity-header {
    display: flex;
    gap: 16px;
    align-items: start;
}

.activity-icon-badge {
    width: 56px;
    height: 56px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 24px;
    flex-shrink: 0;
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.2);
    position: relative;
}

.activity-icon-badge::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 50%;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 14px 14px 0 0;
}

.activity-info {
    flex: 1;
    min-width: 0;
}

.activity-name {
    font-size: 19px;
    font-weight: 800;
    color: #4b5563;
    margin: 0 0 12px 0;
    line-height: 1.4;
}

.activity-meta {
    display: flex;
    gap: 14px;
    flex-wrap: wrap;
    font-size: 14px;
    color: #6b7280;
    font-weight: 700;
}

.activity-meta span {
    display: flex;
    align-items: center;
    gap: 7px;
    padding: 6px 12px;
    background: #f8fafc;
    border-radius: 8px;
}

/* Week Summary */
.week-summary {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 16px;
    margin-bottom: 35px;
}

.day-summary-card {
    background: white;
    border-radius: 16px;
    padding: 24px 18px;
    min-height: 150px;
    text-align: center;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08);
    transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
    border: 2px solid #f0f4f8;
    border-left: 6px solid;
    cursor: pointer;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    position: relative;
    overflow: hidden;
}

.day-summary-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, transparent 0%, rgba(59, 130, 246, 0.03) 100%);
    opacity: 0;
    transition: opacity 0.3s ease;
}

.day-summary-card:hover::before {
    opacity: 1;
}

.day-summary-card:hover {
    transform: translateY(-10px) scale(1.03);
    box-shadow: 0 16px 36px rgba(59, 130, 246, 0.2);
    border-color: #3b82f6;
    border-left-width: 8px;
}

.day-summary-name {
    font-size: 15px;
    font-weight: 800;
    color: #4b5563;
    margin-bottom: 14px;
    text-transform: uppercase;
    letter-spacing: 1.5px;
    position: relative;
    z-index: 1;
}

.day-summary-date {
    font-size: 18px;
    font-weight: 700;
    color: #6b7280;
    margin-bottom: 10px;
    position: relative;
    z-index: 1;
}

.day-summary-count {
    font-size: 48px;
    font-weight: 800;
    margin: 14px 0;
    line-height: 1;
    position: relative;
    z-index: 1;
}

.day-summary-label {
    font-size: 12px;
    color: #6b7280;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    position: relative;
    z-index: 1;
}

/* Empty State */
.empty-state-timetable {
    text-align: center;
    padding: 80px 40px;
    background: white;
    border-radius: 20px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
}

.empty-icon-timetable {
    font-size: 90px;
    color: #d1d5db;
    margin-bottom: 28px;
    animation: float 3s ease-in-out infinite;
}

@keyframes float {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-12px); }
}

.empty-title-timetable {
    font-size: 30px;
    font-weight: 800;
    color: #4b5563;
    margin: 0 0 14px 0;
}

.empty-text-timetable {
    font-size: 17px;
    color: #6b7280;
    margin: 0;
}

/* Responsive */
@media (max-width: 768px) {
    .parent-main-content {
        margin-left: 0;
        padding: 20px;
    }
    
    .calendar-grid, .calendar-header {
        grid-template-columns: repeat(7, 1fr);
        gap: 4px;
    }
    
    .calendar-day {
        padding: 8px;
        font-size: 12px;
    }
    
    .week-summary {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="parent-main-content">
    <!-- Header -->
    <div class="timetable-header">
        <h1><i class="fas fa-calendar-week"></i> Weekly Timetable</h1>
        <p>Monthly calendar view with day-wise activity breakdown</p>
    </div>

    <?php if ($selected_child && $selected_child !== 'all' && $selected_child != 0): ?>
    <div style="display: inline-flex; align-items: center; gap: 10px; background: linear-gradient(135deg, #dbeafe, #eff6ff); padding: 12px 20px; border-radius: 30px; margin-bottom: 25px; border: 2px solid #3b82f6; box-shadow: 0 4px 12px rgba(59, 130, 246, 0.2);">
        <i class="fas fa-user-check" style="color: #3b82f6; font-size: 18px;"></i>
        <span style="font-size: 15px; font-weight: 700; color: #1e3a8a;">Viewing: <?php echo htmlspecialchars($selected_child_name); ?></span>
        <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" 
           style="color: #3b82f6; text-decoration: none; font-size: 14px; font-weight: 700; margin-left: 5px;"
           title="Change Child">
            <i class="fas fa-sync-alt"></i>
        </a>
    </div>

    <!-- Statistics -->
    <div class="stats-grid-timetable">
        <div class="stat-card-timetable" style="border-top-color: #3b82f6;">
            <div class="stat-icon-timetable" style="color: #3b82f6;"><i class="fas fa-calendar-alt"></i></div>
            <div class="stat-value-timetable"><?php echo $total_events; ?></div>
            <div class="stat-label-timetable">Total Events</div>
        </div>
        <div class="stat-card-timetable" style="border-top-color: #f59e0b;">
            <div class="stat-icon-timetable" style="color: #f59e0b;"><i class="fas fa-file-alt"></i></div>
            <div class="stat-value-timetable"><?php echo $assignments_count; ?></div>
            <div class="stat-label-timetable">Assignments</div>
        </div>
        <div class="stat-card-timetable" style="border-top-color: #8b5cf6;">
            <div class="stat-icon-timetable" style="color: #8b5cf6;"><i class="fas fa-clipboard-check"></i></div>
            <div class="stat-value-timetable"><?php echo $quizzes_count; ?></div>
            <div class="stat-label-timetable">Quizzes</div>
        </div>
        <div class="stat-card-timetable" style="border-top-color: #10b981;">
            <div class="stat-icon-timetable" style="color: #10b981;"><i class="fas fa-book-reader"></i></div>
            <div class="stat-value-timetable"><?php echo $lessons_count; ?></div>
            <div class="stat-label-timetable">Lessons</div>
        </div>
        <div class="stat-card-timetable" style="border-top-color: #14b8a6;">
            <div class="stat-icon-timetable" style="color: #14b8a6;"><i class="fas fa-calendar-day"></i></div>
            <div class="stat-value-timetable"><?php echo $other_count; ?></div>
            <div class="stat-label-timetable">Other</div>
        </div>
    </div>

    <!-- Month Navigation -->
    <div class="month-navigation">
        <h2 class="month-title">
            <i class="fas fa-calendar"></i>
            <?php echo date('F Y', mktime(0, 0, 0, $month, 1, $year)); ?>
        </h2>
        <div class="month-nav-buttons">
            <a href="?month=<?php echo ($month == 1 ? 12 : $month - 1); ?>&year=<?php echo ($month == 1 ? $year - 1 : $year); ?>" 
               class="month-nav-btn">
                <i class="fas fa-chevron-left"></i> Previous
            </a>
            <a href="?month=<?php echo date('n'); ?>&year=<?php echo date('Y'); ?>" 
               class="month-nav-btn" style="background: #eff6ff; border-color: #3b82f6;">
                <i class="fas fa-calendar-day"></i> Today
            </a>
            <a href="?month=<?php echo ($month == 12 ? 1 : $month + 1); ?>&year=<?php echo ($month == 12 ? $year + 1 : $year); ?>" 
               class="month-nav-btn">
                Next <i class="fas fa-chevron-right"></i>
            </a>
        </div>
    </div>

    <!-- Monthly Calendar -->
    <div class="calendar-container">
        <!-- Calendar Legend/Instructions - Enhanced -->
        <div style="background: linear-gradient(135deg, #3b82f6, #2563eb); padding: 24px 30px; border-radius: 16px; margin-bottom: 30px; box-shadow: 0 6px 20px rgba(59, 130, 246, 0.3); position: relative; overflow: hidden;">
            <div style="position: absolute; top: -30%; right: -10%; width: 300px; height: 300px; background: rgba(255, 255, 255, 0.1); border-radius: 50%;"></div>
            
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 20px; flex-wrap: wrap; position: relative; z-index: 1;">
                <div style="flex: 1; min-width: 250px;">
                    <h3 style="margin: 0 0 10px 0; font-size: 18px; font-weight: 800; color: white; display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-hand-pointer"></i> Interactive Calendar
                    </h3>
                    <p style="margin: 0; font-size: 14px; color: rgba(255, 255, 255, 0.95); line-height: 1.7;">
                        <strong>Click any day</strong> to view detailed activities, deadlines, and events for that date
                    </p>
                </div>
                <div style="display: flex; gap: 24px; flex-wrap: wrap; font-size: 13px; font-weight: 700;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 40px; height: 40px; background: white; border-radius: 10px; color: #3b82f6; display: flex; align-items: center; justify-content: center; font-size: 18px; font-weight: 800; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);">
                            15
                        </div>
                        <span style="color: white;">Today</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 40px; height: 40px; background: rgba(255, 255, 255, 0.25); backdrop-filter: blur(10px); border: 2px solid white; border-radius: 10px; display: flex; align-items: center; justify-content: center; color: white; font-weight: 800; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);">
                            3
                        </div>
                        <span style="color: white;">Has Events</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 40px; height: 40px; background: rgba(255, 255, 255, 0.15); backdrop-filter: blur(10px); border: 2px solid rgba(255, 255, 255, 0.3); border-radius: 10px; display: flex; align-items: center; justify-content: center; color: rgba(255, 255, 255, 0.8);">
                            20
                        </div>
                        <span style="color: rgba(255, 255, 255, 0.9);">Empty</span>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="calendar-header">
            <?php 
            $day_names = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
            foreach ($day_names as $day_name): 
            ?>
            <div class="calendar-day-name"><?php echo $day_name; ?></div>
            <?php endforeach; ?>
        </div>
        
        <div class="calendar-grid">
            <?php
            // Get first day of month and number of days
            $first_day = mktime(0, 0, 0, $month, 1, $year);
            $days_in_month = date('t', $first_day);
            $first_day_of_week = date('w', $first_day);
            
            // Previous month padding
            $prev_month_days = date('t', mktime(0, 0, 0, $month - 1, 1, $year));
            for ($i = $first_day_of_week - 1; $i >= 0; $i--) {
                $day_num = $prev_month_days - $i;
                echo '<div class="calendar-day other-month">';
                echo '<div class="day-number">' . $day_num . '</div>';
                echo '</div>';
            }
            
            // Current month days
            for ($day = 1; $day <= $days_in_month; $day++) {
                $date_key = sprintf('%04d-%02d-%02d', $year, $month, $day);
                $timestamp = mktime(0, 0, 0, $month, $day, $year);
                $is_today = (date('Y-m-d') === $date_key);
                $has_events = isset($events_by_date[$date_key]);
                $event_count = $has_events ? count($events_by_date[$date_key]) : 0;
                
                $class = 'calendar-day';
                if ($is_today) $class .= ' today';
                if ($has_events) $class .= ' has-events';
                
                echo '<div class="' . $class . '" onclick="showDayDetails(\'' . $date_key . '\')">';
                echo '<div class="day-number">' . $day . '</div>';
                
                // Show activity type indicators
                if ($has_events && isset($events_by_date[$date_key])) {
                    $types_shown = [];
                    foreach ($events_by_date[$date_key] as $evt) {
                        if (count($types_shown) >= 3) break;
                        if (!in_array($evt['type'], $types_shown)) {
                            $icon_map = [
                                'assignment' => 'file-alt',
                                'quiz' => 'clipboard-check',
                                'lesson' => 'book-reader',
                                'event' => 'calendar-day'
                            ];
                            $icon = $icon_map[$evt['type']] ?? 'circle';
                            echo '<div style="display: inline-block; margin: 2px; opacity: 0.7;">';
                            echo '<i class="fas fa-' . $icon . '" style="font-size: 10px; color: ' . ($is_today ? 'white' : $evt['color']) . ';"></i>';
                            echo '</div>';
                            $types_shown[] = $evt['type'];
                        }
                    }
                }
                
                if ($event_count > 0) {
                    echo '<div class="day-count">' . $event_count . ($event_count == 1 ? '' : '') . '</div>';
                }
                echo '</div>';
            }
            
            // Next month padding
            $remaining_days = 42 - ($first_day_of_week + $days_in_month);
            for ($i = 1; $i <= $remaining_days; $i++) {
                echo '<div class="calendar-day other-month">';
                echo '<div class="day-number">' . $i . '</div>';
                echo '</div>';
            }
            ?>
        </div>
    </div>

    <!-- Day Details Panel (Hidden by default) -->
    <div id="dayDetailsPanel" class="day-details-panel">
        <div class="day-details-header">
            <h3 class="day-details-title" id="dayDetailsTitle">
                <i class="fas fa-calendar-day"></i>
                <span id="selectedDate"></span>
            </h3>
            <button onclick="closeDayDetails()" class="close-details-btn">
                <i class="fas fa-times"></i> Close
            </button>
        </div>
        
        <div id="dayActivitiesList" class="activity-list">
            <!-- Activities will be loaded here dynamically -->
        </div>
    </div>

    <!-- Week Summary (This Week) -->
    <?php
    // Get current week's data
    $today = time();
    $week_start = strtotime('monday this week', $today);
    $week_days = [];
    
    for ($i = 0; $i < 7; $i++) {
        $day_timestamp = strtotime("+$i days", $week_start);
        $date_key = date('Y-m-d', $day_timestamp);
        $day_name = date('D', $day_timestamp);
        $day_count = isset($events_by_date[$date_key]) ? count($events_by_date[$date_key]) : 0;
        
        $week_days[] = [
            'name' => $day_name,
            'date' => date('d', $day_timestamp),
            'count' => $day_count,
            'date_key' => $date_key,
            'is_today' => (date('Y-m-d', $day_timestamp) === date('Y-m-d'))
        ];
    }
    ?>
    
    <div style="margin-top: 30px;">
        <h2 style="font-size: 24px; font-weight: 800; color: #1f2937; margin: 0 0 20px 0;">
            <i class="fas fa-calendar-week"></i> This Week at a Glance
        </h2>
        
        <div class="week-summary">
            <?php foreach ($week_days as $day): 
                $border_color = $day['is_today'] ? '#3b82f6' : ($day['count'] > 0 ? '#60a5fa' : '#e5e7eb');
                $bg_color = $day['is_today'] ? 'linear-gradient(135deg, #eff6ff, #dbeafe)' : 'white';
            ?>
            <div class="day-summary-card" 
                 style="border-left-color: <?php echo $border_color; ?>; background: <?php echo $bg_color; ?>;"
                 onclick="showDayDetails('<?php echo $day['date_key']; ?>')">
                <div class="day-summary-name" style="color: <?php echo $day['is_today'] ? '#1e3a8a' : '#1f2937'; ?>;">
                    <?php echo $day['name']; ?>
                </div>
                <div class="day-summary-date">
                    <?php echo $day['date']; ?>
                </div>
                <div class="day-summary-count" style="color: <?php echo $day['count'] > 0 ? '#3b82f6' : '#d1d5db'; ?>;">
                    <?php echo $day['count']; ?>
                </div>
                <div class="day-summary-label">
                    <?php echo $day['count'] == 1 ? 'Activity' : 'Activities'; ?>
                </div>
                
                <?php if ($day['is_today']): ?>
                <div style="margin-top: 8px; padding: 6px 12px; background: #3b82f6; color: white; border-radius: 20px; font-size: 10px; font-weight: 800; letter-spacing: 0.5px;">
                    TODAY
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php else: ?>
    <div class="empty-state-timetable">
        <div class="empty-icon-timetable"><i class="fas fa-calendar-times"></i></div>
        <h3 class="empty-title-timetable">No Child Selected</h3>
        <p class="empty-text-timetable">Please select a child to view their weekly timetable</p>
        <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" 
           style="display: inline-block; margin-top: 24px; padding: 16px 36px; background: linear-gradient(135deg, #3b82f6, #1d4ed8); color: white; text-decoration: none; border-radius: 14px; font-weight: 800; font-size: 17px; box-shadow: 0 6px 20px rgba(59, 130, 246, 0.3);">
            <i class="fas fa-user-check"></i> Select Child
        </a>
    </div>
    <?php endif; ?>
</div>

<script>
// Store events data for JavaScript access
const eventsData = <?php echo json_encode($events_by_date); ?>;

function showDayDetails(dateKey) {
    const panel = document.getElementById('dayDetailsPanel');
    const dateTitle = document.getElementById('selectedDate');
    const activitiesList = document.getElementById('dayActivitiesList');
    
    // Parse date
    const dateParts = dateKey.split('-');
    const dateObj = new Date(dateParts[0], dateParts[1] - 1, dateParts[2]);
    const dateFormatted = dateObj.toLocaleDateString('en-US', { 
        weekday: 'long', 
        year: 'numeric', 
        month: 'long', 
        day: 'numeric' 
    });
    
    dateTitle.textContent = dateFormatted;
    
    // Load activities
    if (eventsData[dateKey] && eventsData[dateKey].length > 0) {
        activitiesList.innerHTML = '';
        
        eventsData[dateKey].forEach(activity => {
            const time = new Date(activity.time * 1000);
            const timeStr = time.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' });
            
            const activityCard = `
                <div class="activity-item" style="border-left-color: ${activity.color};">
                    <div class="activity-header">
                        <div class="activity-icon-badge" style="background: ${activity.color};">
                            <i class="fas fa-${activity.icon}"></i>
                        </div>
                        <div class="activity-info">
                            <h4 class="activity-name">${escapeHtml(activity.name)}</h4>
                            <div class="activity-meta">
                                <span style="background: ${activity.color}; color: white; padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: 800; text-transform: uppercase;">
                                    ${activity.type}
                                </span>
                                <span><i class="fas fa-clock"></i> ${timeStr}</span>
                                <span><i class="fas fa-book"></i> ${escapeHtml(activity.course)}</span>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            activitiesList.innerHTML += activityCard;
        });
    } else {
        activitiesList.innerHTML = `
            <div style="text-align: center; padding: 60px 20px; color: #9ca3af;">
                <i class="fas fa-calendar-times" style="font-size: 64px; color: #d1d5db; margin-bottom: 20px;"></i>
                <h3 style="color: #6b7280; margin: 0 0 10px 0;">No Activities Scheduled</h3>
                <p style="margin: 0; font-size: 15px;">This day has no scheduled activities or deadlines.</p>
            </div>
        `;
    }
    
    panel.classList.add('active');
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function closeDayDetails() {
    document.getElementById('dayDetailsPanel').classList.remove('active');
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Add print styles
const printStyles = `
    @media print {
        .parent-sidebar, .month-nav-buttons, .close-details-btn, .timetable-header p { 
            display: none !important; 
        }
        .parent-main-content { 
            margin-left: 0 !important; 
        }
        .calendar-day:hover {
            transform: none !important;
        }
    }
`;
const style = document.createElement('style');
style.textContent = printStyles;
document.head.appendChild(style);
</script>

<?php echo $OUTPUT->footer(); ?>
