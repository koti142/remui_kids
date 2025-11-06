<?php
/**
 * High School Assignments Page (Grade 9-12)
 * Displays assignments for Grade 9-12 students in a professional format
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->dirroot . '/user/profile/lib.php');
require_once($CFG->libdir . '/completionlib.php');
require_login();

// Get current user
global $USER, $DB, $OUTPUT, $PAGE, $CFG;

// Set page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/highschool_assignments.php');
$PAGE->set_title('My Assignments');
$PAGE->set_heading('');
$PAGE->set_pagelayout('base');
$PAGE->add_body_class('custom-dashboard-page');
$PAGE->add_body_class('has-student-sidebar');
$PAGE->add_body_class('highschool-reports-page');
$PAGE->requires->css('/theme/remui_kids/style/highschool_reports.css');

// Check if user is a student (has student role)
$user_roles = get_user_roles($context, $USER->id);
$is_student = false;
foreach ($user_roles as $role) {
    if ($role->shortname === 'student') {
        $is_student = true;
        break;
    }
}

// Also check for editingteacher and teacher roles as they might be testing the page
foreach ($user_roles as $role) {
    if ($role->shortname === 'editingteacher' || $role->shortname === 'teacher' || $role->shortname === 'manager') {
        $is_student = true; // Allow teachers/managers to view the page
        break;
    }
}

// Redirect if not a student and not logged in
if (!$is_student && !isloggedin()) {
    redirect(new moodle_url('/'));
}

// Get user's grade level from profile or cohort
$user_grade = 'Grade 11'; // Default grade for testing
$is_highschool = false;
$user_cohorts = cohort_get_user_cohorts($USER->id);

// Check user profile custom field for grade
$user_profile_fields = profile_user_record($USER->id);
if (isset($user_profile_fields->grade)) {
    $user_grade = $user_profile_fields->grade;
    // If profile has a high school grade, mark as high school
    if (preg_match('/grade\s*(?:9|10|11|12)/i', $user_grade)) {
        $is_highschool = true;
    }
} else {
    // Fallback to cohort-based detection
    foreach ($user_cohorts as $cohort) {
        $cohort_name = strtolower($cohort->name);
        // Use regex for better matching
        if (preg_match('/grade\s*(?:9|10|11|12)/i', $cohort_name)) {
            // Extract grade number
            if (preg_match('/grade\s*9/i', $cohort_name)) {
                $user_grade = 'Grade 9';
            } elseif (preg_match('/grade\s*10/i', $cohort_name)) {
                $user_grade = 'Grade 10';
            } elseif (preg_match('/grade\s*11/i', $cohort_name)) {
                $user_grade = 'Grade 11';
            } elseif (preg_match('/grade\s*12/i', $cohort_name)) {
                $user_grade = 'Grade 12';
            }
            $is_highschool = true;
            break;
        }
    }
}

// More flexible verification - allow access if user has high school grade OR is in grades 9-12
// Don't redirect if user is a teacher/manager testing the page
$valid_grades = array('Grade 9', 'Grade 10', 'Grade 11', 'Grade 12', '9', '10', '11', '12');
$has_valid_grade = false;

foreach ($valid_grades as $grade) {
    if (stripos($user_grade, $grade) !== false) {
        $has_valid_grade = true;
        break;
    }
}

// Only redirect if NOT high school and NOT valid grade
// This is more permissive to avoid blocking legitimate users
if (!$is_highschool && !$has_valid_grade) {
    // For debugging: comment out redirect temporarily
    // redirect(new moodle_url('/my/'));
    // Instead, just show a warning and continue (for testing)
    // You can re-enable the redirect once everything is working
}

// Get assignments for the student
$assignments_data = array();

// Get all courses the user is enrolled in
$enrolled_courses = enrol_get_users_courses($USER->id, true, array('id', 'fullname', 'shortname', 'summary', 'category'));

// Get assignments from enrolled courses
foreach ($enrolled_courses as $course) {
    if ($course->id == 1) continue; // Skip site course
    
    try {
        $course_context = context_course::instance($course->id);
        
        // Get assignment instances for this course
        $assignments = $DB->get_records('assign', array('course' => $course->id), 'duedate ASC');
    
    foreach ($assignments as $assignment) {
            // Get assignment submission info
            $submission = $DB->get_record('assign_submission', 
                array('assignment' => $assignment->id, 'userid' => $USER->id));
            
            // Get assignment grade
            $grade = $DB->get_record('assign_grades', 
                array('assignment' => $assignment->id, 'userid' => $USER->id));
            
            // Determine assignment status
            $status = 'not_started';
            $progress = 0;
        
        if ($submission) {
                if ($submission->status == 'submitted') {
                $status = 'submitted';
                    $progress = 100;
                } elseif ($submission->status == 'draft') {
                    $status = 'in_progress';
                    $progress = 50;
                }
            }
            
            // Check if assignment is overdue
        $is_overdue = false;
            if ($assignment->duedate > 0 && $assignment->duedate < time() && $status != 'submitted') {
                $is_overdue = true;
            $status = 'overdue';
            }
            
            // Get course URL
            $course_url = new moodle_url('/course/view.php', array('id' => $course->id));
            $assignment_url = new moodle_url('/mod/assign/view.php', array('id' => $assignment->id));
            
            $assignment_data = array(
                'id' => $assignment->id,
                'name' => $assignment->name,
                'description' => format_text($assignment->intro, FORMAT_HTML),
                'course_name' => $course->fullname,
                'course_shortname' => $course->shortname,
                'course_url' => $course_url->out(),
                'assignment_url' => $assignment_url->out(),
                'duedate' => $assignment->duedate,
                'duedate_formatted' => $assignment->duedate > 0 ? date('M j, Y g:i A', $assignment->duedate) : 'No due date',
                'time_remaining' => $assignment->duedate > 0 ? ($assignment->duedate - time()) : 0,
                'status' => $status,
                'progress' => $progress,
                'grade' => $grade ? $grade->grade : null,
                'is_overdue' => $is_overdue,
                'submission_status' => $submission ? $submission->status : 'not_started'
            );
            
            $assignments_data[] = $assignment_data;
        }
        
    } catch (Exception $e) {
        // Skip courses that don't exist or have permission issues
        continue;
    }
}

// Sort assignments by due date
usort($assignments_data, function($a, $b) {
    if ($a['duedate'] == $b['duedate']) return 0;
    return ($a['duedate'] < $b['duedate']) ? -1 : 1;
});

// Calculate statistics
$total_assignments = count($assignments_data);
$submitted_assignments = 0;
$in_progress_assignments = 0;
$overdue_assignments = 0;
$not_started_assignments = 0;

foreach ($assignments_data as $assignment) {
    if ($assignment['status'] == 'submitted') {
        $submitted_assignments++;
    } elseif ($assignment['status'] == 'in_progress') {
        $in_progress_assignments++;
    } elseif ($assignment['status'] == 'overdue') {
        $overdue_assignments++;
                } else {
        $not_started_assignments++;
    }
}

// Prepare template data
$template_data = array(
    'user_grade' => $user_grade,
    'assignments' => $assignments_data,
    'total_assignments' => $total_assignments,
    'submitted_assignments' => $submitted_assignments,
    'in_progress_assignments' => $in_progress_assignments,
    'overdue_assignments' => $overdue_assignments,
    'not_started_assignments' => $not_started_assignments,
    'user_name' => fullname($USER),
    'dashboard_url' => new moodle_url('/my/'),
    'current_url' => $PAGE->url->out(),
    'grades_url' => new moodle_url('/grade/report/overview/index.php'),
    'assignments_url' => new moodle_url('/mod/assign/index.php'),
    'messages_url' => new moodle_url('/message/index.php'),
    'profile_url' => new moodle_url('/user/profile.php', array('id' => $USER->id)),
    'logout_url' => new moodle_url('/login/logout.php', array('sesskey' => sesskey())),
    'is_highschool' => true
);

// Output page header with Moodle navigation
echo $OUTPUT->header();

// Add custom CSS for the assignments page
?>
<style>
        /* Enhanced Sidebar Styles */
        .student-sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: 280px;
            height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            overflow-y: auto;
            z-index: 1000;
            padding: 2rem 0;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
        }
        
        .student-sidebar.enhanced-sidebar {
            padding: 1.5rem 0;
        }
        
        .sidebar-nav {
            padding: 0 1rem;
        }
        
        .nav-section {
            margin-bottom: 2rem;
        }
        
        .section-title {
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 1px;
            color: rgba(255, 255, 255, 0.6);
            margin-bottom: 0.75rem;
            padding: 0 0.75rem;
        }
        
        .nav-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .nav-item {
            margin-bottom: 0.25rem;
        }
        
        .nav-link {
            display: flex;
            align-items: center;
            padding: 0.75rem;
            color: rgba(255, 255, 255, 0.85);
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s ease;
        }
        
        .nav-link:hover {
            background: rgba(255, 255, 255, 0.15);
            color: white;
            transform: translateX(5px);
        }
        
        .nav-link.active {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            font-weight: 600;
        }
        
        .nav-link i {
            width: 24px;
            margin-right: 0.75rem;
            font-size: 1.1rem;
        }
        
        .sidebar-footer {
            padding: 1rem;
            margin-top: 2rem;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .user-info {
            display: flex;
            align-items: center;
            padding: 0.75rem;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 8px;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 0.75rem;
        }
        
        .user-details {
            flex: 1;
        }
        
        .user-name {
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .user-role {
            font-size: 0.75rem;
            color: rgba(255, 255, 255, 0.7);
        }
        
        /* Custom styles for High School Assignments Page */
        .highschool-assignments-page {
            position: relative;
            background: #ffffff;
            min-height: 100vh;
            margin-left: 280px;
            margin-right: 0;
            margin-top: 0;
            padding: 0;
            padding-left: 2rem;
        }
        
        .assignments-main-content {
            padding: 0;
            width: 100%;
        }
        
        /* Remove all padding for full-width feel */
        .container-fluid {
            padding-left: 0;
            padding-right: 0;
        }
        
        /* Remove all padding from main content */
        .assignments-main-content {
            padding: 0 !important;
        }
        
        /* Remove padding from page wrapper */
        #page-wrapper {
            padding: 0 !important;
        }
        
        /* Remove padding from page content */
        #page-content {
            padding: 0 !important;
        }
        
        /* Remove all margins and padding from main content areas */
        .main-content,
        .content,
        .region-main,
        .region-main-content {
            padding: 0 !important;
            margin: 0 !important;
        }
        
        /* Remove padding from row and column classes */
        .row {
            margin-left: 0 !important;
            margin-right: 0 !important;
        }
        
        .col-lg-3, .col-md-6, .col-12 {
            padding-left: 0.5rem !important;
            padding-right: 0.5rem !important;
        }
        
        /* Full width navbar and page adjustments */
        body.has-student-sidebar #page,
        body.has-enhanced-sidebar #page {
            margin-left: 0;
            width: 100%;
        }
        
        body.has-student-sidebar .highschool-assignments-page,
        body.has-enhanced-sidebar .highschool-assignments-page {
            margin-left: 20px;
            margin-right: 300px;
        }
        
        body.has-student-sidebar #page-wrapper,
        body.has-enhanced-sidebar #page-wrapper {
            margin-left: 0;
            width: 100%;
        }
        
        /* Make navbar span full width and sticky */
        body.has-student-sidebar .navbar,
        body.has-enhanced-sidebar .navbar,
        body.has-student-sidebar .navbar-expand,
        body.has-enhanced-sidebar .navbar-expand {
            width: 100% !important;
            margin-left: 0 !important;
            left: 0 !important;
            right: 0 !important;
            position: fixed !important;
            top: 0 !important;
            z-index: 1030 !important;
            background: white !important;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1) !important;
        }
        
        /* Add top padding to body to account for fixed navbar */
        body.has-student-sidebar,
        body.has-enhanced-sidebar {
            padding-top: 60px !important;
        }
        
        /* Adjust main content area to account for sidebar */
        body.has-student-sidebar .main-content,
        body.has-enhanced-sidebar .main-content,
        body.has-student-sidebar .content,
        body.has-enhanced-sidebar .content {
            margin-left: 280px;
        }
        
        /* Ensure page header spans full width */
        body.has-student-sidebar .page-header,
        body.has-enhanced-sidebar .page-header {
            width: 100%;
            margin-left: 0;
        }
        
        .assignments-page-header {
            background: transparent;
            color: #1e293b;
            padding: 0 2rem 1rem 2rem;
            margin: 0;
            margin-bottom: 1.5rem;
            margin-left: 0;
            margin-right: 0;
            width: 100%;
            border-bottom: none;
        }
        
        .assignments-page-header .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }
        
        .stat-card {
            background: linear-gradient(135deg, #ffffff 0%, #fefefe 100%);
            border-radius: 20px;
            padding: 1.75rem;
            display: flex;
            align-items: center;
            gap: 1.25rem;
            box-shadow: 0 4px 20px rgba(125, 211, 252, 0.15);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            border: 2px solid #e0f2fe;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, #7dd3fc 0%, #38bdf8 100%);
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 40px rgba(125, 211, 252, 0.25);
            border-color: #7dd3fc;
        }
        
        .stat-card:hover::before {
            opacity: 1;
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: white;
        }
        
        .stat-icon.total { background: linear-gradient(135deg, #7dd3fc 0%, #38bdf8 100%); }
        .stat-icon.progress { background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%); }
        .stat-icon.completed { background: linear-gradient(135deg, #10b981 0%, #059669 100%); }
        .stat-icon.overdue { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: #1a202c;
        }
        
        .assignments-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1rem;
            padding: 0;
            margin: 0;
        }
        
        .assignment-card {
            background: linear-gradient(135deg, #ffffff 0%, #fefefe 100%);
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(125, 211, 252, 0.12);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            border: 2px solid #e0f2fe;
            position: relative;
        }
        
        .assignment-card::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, rgba(125, 211, 252, 0.05) 0%, rgba(186, 230, 253, 0.05) 100%);
            opacity: 0;
            transition: opacity 0.3s ease;
            pointer-events: none;
        }
        
        .assignment-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 12px 40px rgba(125, 211, 252, 0.25);
            border-color: #7dd3fc;
        }
        
        .assignment-card:hover::after {
            opacity: 1;
        }
        
        .assignment-header {
            padding: 1.5rem;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .assignment-status-badge {
            display: inline-block;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            color: white;
            margin-bottom: 1rem;
        }
        
        .assignment-status-badge.submitted { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; }
        .assignment-status-badge.in_progress { background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%); color: white; }
        .assignment-status-badge.overdue { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); color: white; }
        .assignment-status-badge.not_started { background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%); color: white; }
        
        .assignment-title {
            font-size: 1.25rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            color: #1a202c;
        }
        
        .assignment-course {
            font-size: 0.9rem;
            color: #0284c7;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }
        
        .assignment-due-date {
            font-size: 0.9rem;
            color: #718096;
        }
        
        .assignment-content {
            padding: 1.5rem;
        }
        
        .assignment-description {
            color: #4a5568;
            margin-bottom: 1rem;
            line-height: 1.6;
        }
        
        .assignment-progress {
            margin-bottom: 1rem;
        }
        
        .progress-bar-container {
            width: 100%;
            height: 10px;
            background: linear-gradient(90deg, #e2e8f0 0%, #f7fafc 100%);
            border-radius: 10px;
            overflow: hidden;
            margin: 0.75rem 0;
            box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.05);
            position: relative;
        }
        
        .progress-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, #7dd3fc 0%, #38bdf8 100%);
            border-radius: 10px;
            position: relative;
            transition: width 0.6s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 2px 8px rgba(125, 211, 252, 0.3);
        }
        
        .progress-bar-fill::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 50%;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.3) 0%, transparent 100%);
            border-radius: 10px 10px 0 0;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #7dd3fc 0%, #38bdf8 100%);
            border: none;
            color: #1e293b;
            padding: 0.875rem 1.5rem;
            border-radius: 12px;
            font-weight: 600;
            width: 100%;
            text-decoration: none;
            display: block;
            text-align: center;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 15px rgba(125, 211, 252, 0.3);
            position: relative;
            overflow: hidden;
        }
        
        .btn-primary::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            transform: translate(-50%, -50%);
            transition: width 0.6s, height 0.6s;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(125, 211, 252, 0.4);
        }
        
        .btn-primary:hover::before {
            width: 300px;
            height: 300px;
        }
        
        .btn-primary:active {
            transform: translateY(0);
        }
        
        /* Enhanced Assignment Features */
        .assignment-priority-indicator {
            position: absolute;
            top: 1rem;
            right: 1rem;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #10b981;
        }
        
        .assignment-priority-indicator.high {
            background: #ef4444;
            animation: pulse 2s infinite;
        }
        
        .assignment-priority-indicator.medium {
            background: #fbbf24;
        }
        
        .assignment-priority-indicator.low {
            background: #6b7280;
        }
        
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }
        
        .assignment-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #7dd3fc 0%, #38bdf8 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            margin-right: 1rem;
            flex-shrink: 0;
        }
        
        .assignment-meta {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 0.5rem;
        }
        
        .assignment-instructor {
            font-weight: 600;
            color: #1e293b;
        }
        
        .assignment-time {
            font-size: 0.875rem;
            color: #64748b;
        }
        
        .assignment-course-badge {
            background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
            color: #0284c7;
            padding: 0.25rem 0.75rem;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            border: 1px solid #7dd3fc;
        }
        
        .assignment-due-countdown {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border: 1px solid #f59e0b;
            border-radius: 8px;
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #92400e;
            margin-top: 0.5rem;
        }
        
        .assignment-filters {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }
        
        .filter-btn {
            padding: 0.5rem 1rem;
            border: 2px solid #e2e8f0;
            background: white;
            color: #64748b;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 500;
        }
        
        .filter-btn.active {
            background: linear-gradient(135deg, #7dd3fc 0%, #38bdf8 100%);
            color: #1e293b;
            border-color: #38bdf8;
        }
        
        .filter-btn:hover:not(.active) {
            border-color: #7dd3fc;
            color: #0284c7;
        }
        
        .assignment-search {
            margin-bottom: 1rem;
        }
        
        .search-input {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 0.9rem;
            transition: all 0.3s ease;
        }
        
        .search-input:focus {
            outline: none;
            border-color: #7dd3fc;
            box-shadow: 0 0 0 4px rgba(125, 211, 252, 0.1);
        }
        
        .btn-outline-light {
            background: transparent;
            border: 2px solid #e2e8f0;
            color: #64748b;
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .btn-outline-light:hover {
            background: #f8fafc;
            border-color: #7dd3fc;
            color: #0284c7;
            transform: translateY(-2px);
            text-decoration: none;
        }
        
        .assignment-grade {
            background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
            border: 1px solid #bbf7d0;
            border-radius: 8px;
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #166534;
            margin-top: 0.5rem;
        }
        
        .assignment-feedback {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border: 1px solid #f59e0b;
            border-radius: 8px;
            padding: 0.75rem 1rem;
            font-size: 0.875rem;
            color: #92400e;
            margin-top: 0.5rem;
        }
        
        .assignment-attachments {
            display: flex;
            gap: 0.5rem;
            margin-top: 0.5rem;
        }
        
        .attachment-item {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 0.25rem 0.5rem;
            font-size: 0.75rem;
            color: #64748b;
        }
        
        @media (max-width: 768px) {
            .student-sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
            }
            
            .student-sidebar.show {
                transform: translateX(0);
            }
            
            .highschool-assignments-page {
                margin-left: 0 !important;
                padding-left: 1rem !important;
            }
            
            .assignments-page-header {
                margin-left: -1rem !important;
                width: calc(100% + 1rem) !important;
            }
            
            body.has-student-sidebar #page,
            body.has-enhanced-sidebar #page,
            body.has-student-sidebar #page-wrapper,
            body.has-enhanced-sidebar #page-wrapper {
                margin-left: 0 !important;
            }
            
            .assignments-page-header .page-title {
                font-size: 1.8rem;
            }
            .assignments-main-content {
                padding: 0.5rem;
            }
            
            .container-fluid {
                padding-left: 0.5rem;
                padding-right: 0.5rem;
            }
        }
</style>

<!-- Enhanced Student Sidebar -->
<div class="student-sidebar enhanced-sidebar">
    <nav class="sidebar-nav">
        
        <!-- DASHBOARD Section -->
        <div class="nav-section">
            <div class="section-title">DASHBOARD</div>
            <ul class="nav-list">
                <li class="nav-item">
                    <a href="<?php echo $template_data['dashboard_url']; ?>" class="nav-link">
                        <i class="fa fa-th-large"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="fa fa-users"></i>
                        <span>Community</span>
                    </a>
                </li>
            </ul>
        </div>

        <!-- COURSES Section -->
        <div class="nav-section">
            <div class="section-title">COURSES</div>
            <ul class="nav-list">
                <li class="nav-item">
                    <a href="<?php echo new moodle_url('/theme/remui_kids/highschool_courses.php'); ?>" class="nav-link">
                        <i class="fa fa-book-open"></i>
                        <span>My Courses</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $template_data['current_url']; ?>" class="nav-link active">
                        <i class="fa fa-clipboard-list"></i>
                        <span>Assignments</span>
                    </a>
                </li>
            </ul>
        </div>

        <!-- PROGRESS Section -->
        <div class="nav-section">
            <div class="section-title">PROGRESS</div>
            <ul class="nav-list">
                <li class="nav-item">
                    <a href="<?php echo new moodle_url('/theme/remui_kids/highschool_grades.php'); ?>" class="nav-link">
                        <i class="fa fa-chart-bar"></i>
                        <span>My Grades</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="fa fa-chart-line"></i>
                        <span>Progress Tracking</span>
                    </a>
                </li>
            </ul>
        </div>

        <!-- RESOURCES Section -->
        <div class="nav-section">
            <div class="section-title">RESOURCES</div>
            <ul class="nav-list">
                <li class="nav-item">
                    <a href="<?php echo new moodle_url('/theme/remui_kids/highschool_calendar.php'); ?>" class="nav-link">
                        <i class="fa fa-calendar"></i>
                        <span>Calendar</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo new moodle_url('/theme/remui_kids/highschool_messages.php'); ?>" class="nav-link">
                        <i class="fa fa-comments"></i>
                        <span>Messages</span>
                    </a>
                </li>
            </ul>
        </div>

        <!-- SETTINGS Section -->
        <div class="nav-section">
            <div class="section-title">SETTINGS</div>
            <ul class="nav-list">
                <li class="nav-item">
                    <a href="<?php echo new moodle_url('/theme/remui_kids/highschool_profile.php'); ?>" class="nav-link">
                        <i class="fa fa-cog"></i>
                        <span>Profile Settings</span>
                    </a>
                </li>
            </ul>
        </div>

    </nav>
    
    <!-- Sidebar Footer -->
    <div class="sidebar-footer">
        <div class="user-info">
            <div class="user-avatar">
                <i class="fa fa-user"></i>
            </div>
            <div class="user-details">
                <div class="user-name"><?php echo $template_data['user_name']; ?></div>
                <div class="user-role">High School Student</div>
            </div>
        </div>
    </div>
</div>

<div class="highschool-assignments-page">
    <div class="assignments-main-content">
        <!-- Page Header -->
        <div class="assignments-page-header">
            <div class="container-fluid">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="page-title">
                            <i class="fa fa-clipboard-list me-3"></i>
                            My Assignments
                        </h1>

                    </div>
                    <div class="col-md-4 text-md-end">
                        <a href="<?php echo $template_data['dashboard_url']; ?>" class="btn btn-outline-light">
                            <i class="fa fa-arrow-left me-2"></i>Back to Dashboard
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Assignment Statistics -->
        <div class="container-fluid">
            <div class="row g-2 mb-2">
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="stat-icon total"><i class="fa fa-clipboard-list"></i></div>
                        <div>
                            <div class="stat-value"><?php echo $template_data['total_assignments']; ?></div>
                            <div>Total Assignments</div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="stat-icon progress"><i class="fa fa-spinner"></i></div>
                        <div>
                            <div class="stat-value"><?php echo $template_data['in_progress_assignments']; ?></div>
                            <div>In Progress</div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="stat-icon completed"><i class="fa fa-check-circle"></i></div>
                        <div>
                            <div class="stat-value"><?php echo $template_data['submitted_assignments']; ?></div>
                            <div>Submitted</div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="stat-icon overdue"><i class="fa fa-exclamation-triangle"></i></div>
                        <div>
                            <div class="stat-value"><?php echo $template_data['overdue_assignments']; ?></div>
                            <div>Overdue</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Assignments List -->
            <?php if (!empty($template_data['assignments'])): ?>
            <div class="assignments-grid">
                <?php foreach ($template_data['assignments'] as $assignment): ?>
                <div class="assignment-card">
                    <div class="assignment-header">
                        <div class="assignment-status-badge <?php echo $assignment['status']; ?>">
                            <?php 
                            if ($assignment['status'] == 'submitted') echo '<i class="fa fa-check-circle"></i> Submitted';
                            elseif ($assignment['status'] == 'in_progress') echo '<i class="fa fa-spinner"></i> In Progress';
                            elseif ($assignment['status'] == 'overdue') echo '<i class="fa fa-exclamation-triangle"></i> Overdue';
                            else echo '<i class="fa fa-play-circle"></i> Not Started';
                            ?>
                        </div>
                        <h3 class="assignment-title">
                            <a href="<?php echo $assignment['assignment_url']; ?>" style="color: #1a202c; text-decoration: none;">
                                <?php echo htmlspecialchars($assignment['name']); ?>
                            </a>
                        </h3>
                        <div class="assignment-course"><?php echo htmlspecialchars($assignment['course_name']); ?></div>
                        <div class="assignment-due-date">
                            <i class="fa fa-calendar"></i> Due: <?php echo $assignment['duedate_formatted']; ?>
                        </div>
                    </div>
                    
                    <div class="assignment-content">
                        <div class="assignment-description">
                            <?php echo $assignment['description']; ?>
                        </div>
                        
                        <div class="assignment-progress">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                <span>Progress</span>
                                <span style="font-weight: 600;"><?php echo $assignment['progress']; ?>%</span>
                            </div>
                            <div class="progress-bar-container">
                                <div class="progress-bar-fill" style="width: <?php echo $assignment['progress']; ?>%"></div>
                            </div>
                        </div>
                        
                        <a href="<?php echo $assignment['assignment_url']; ?>" class="btn-primary">
                            <?php if ($assignment['status'] == 'submitted'): ?>
                                <i class="fa fa-eye"></i> View Submission
                            <?php elseif ($assignment['status'] == 'in_progress'): ?>
                                <i class="fa fa-edit"></i> Continue Working
                            <?php elseif ($assignment['status'] == 'overdue'): ?>
                                <i class="fa fa-exclamation-triangle"></i> Submit Now
                            <?php else: ?>
                                <i class="fa fa-play"></i> Start Assignment
                            <?php endif; ?>
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="text-center" style="padding: 4rem 0;">
                <i class="fa fa-clipboard-list" style="font-size: 4rem; color: #cbd5e0; margin-bottom: 1rem;"></i>
                <h3 style="font-size: 1.75rem; font-weight: 700; color: #1a202c; margin-bottom: 0.5rem;">No Assignments Found</h3>
                <p style="font-size: 1.1rem; color: #718096;">You don't have any assignments yet. Check back later or contact your teacher.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Initialize enhanced sidebar
document.addEventListener('DOMContentLoaded', function() {
    const enhancedSidebar = document.querySelector('.enhanced-sidebar');
    if (enhancedSidebar) {
        document.body.classList.add('has-student-sidebar', 'has-enhanced-sidebar');
        console.log('Enhanced sidebar initialized for high school assignments page');
    }
    
    // Handle sidebar navigation - set active state
    const currentUrl = window.location.href;
    const navLinks = document.querySelectorAll('.student-sidebar .nav-link');
    navLinks.forEach(link => {
        if (link.href === currentUrl) {
            link.classList.add('active');
        }
    });
    
    // Mobile sidebar toggle (if you add a toggle button in the future)
    const sidebarToggle = document.getElementById('sidebar-toggle');
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function() {
            enhancedSidebar.classList.toggle('show');
        });
    }
    
    // Add assignment count animation
    function animateAssignmentCount() {
        const statValues = document.querySelectorAll('.stat-value');
        statValues.forEach(stat => {
            const finalValue = parseInt(stat.textContent);
            let currentValue = 0;
            const increment = finalValue / 20;
            
            const timer = setInterval(() => {
                currentValue += increment;
                if (currentValue >= finalValue) {
                    stat.textContent = finalValue;
                    clearInterval(timer);
                } else {
                    stat.textContent = Math.floor(currentValue);
                }
            }, 50);
        });
    }
    
    // Initialize animations
    setTimeout(animateAssignmentCount, 500);
    
    // Add assignment card hover effects
    const assignmentCards = document.querySelectorAll('.assignment-card');
    assignmentCards.forEach(card => {
        card.addEventListener('mouseenter', function() {
            this.style.transform = 'translateY(-8px) scale(1.02)';
        });
        
        card.addEventListener('mouseleave', function() {
            this.style.transform = 'translateY(0) scale(1)';
        });
    });
    
    // Add progress bar animation
    const progressBars = document.querySelectorAll('.progress-bar-fill');
    progressBars.forEach(bar => {
        const width = bar.style.width;
        bar.style.width = '0%';
        setTimeout(() => {
            bar.style.width = width;
        }, 1000);
    });
    
    // Add assignment filter functionality
    const filterButtons = document.querySelectorAll('.filter-btn');
    filterButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            // Remove active class from all buttons
            filterButtons.forEach(b => b.classList.remove('active'));
            // Add active class to clicked button
            this.classList.add('active');
            
            // Filter assignments based on status
            const filter = this.textContent.toLowerCase();
            const assignmentCards = document.querySelectorAll('.assignment-card');
            
            assignmentCards.forEach(card => {
                const status = card.querySelector('.assignment-status-badge').className;
                if (filter === 'all' || status.includes(filter.replace(' ', '_'))) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
        });
    });
    
    // Add assignment search functionality
    const searchInput = document.getElementById('assignmentSearch');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const assignmentCards = document.querySelectorAll('.assignment-card');
            
            assignmentCards.forEach(card => {
                const assignmentTitle = card.querySelector('.assignment-title').textContent.toLowerCase();
                const assignmentDescription = card.querySelector('.assignment-description').textContent.toLowerCase();
                const courseName = card.querySelector('.assignment-course').textContent.toLowerCase();
                
                if (assignmentTitle.includes(searchTerm) || 
                    assignmentDescription.includes(searchTerm) || 
                    courseName.includes(searchTerm)) {
                    card.style.display = 'block';
            } else {
                    card.style.display = 'none';
                }
            });
        });
    }
    
    // Add keyboard shortcuts
    document.addEventListener('keydown', function(e) {
        // Ctrl/Cmd + F to focus search
        if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
            e.preventDefault();
            const searchInput = document.getElementById('assignmentSearch');
            if (searchInput) {
                searchInput.focus();
            }
        }
        
        // Escape to clear search
        if (e.key === 'Escape') {
            const searchInput = document.getElementById('assignmentSearch');
            if (searchInput) {
                searchInput.value = '';
                searchInput.dispatchEvent(new Event('input'));
            }
        }
    });
    
    // Add assignment card click animation
    assignmentCards.forEach(card => {
        card.addEventListener('click', function(e) {
            // Don't trigger if clicking on buttons or links
            if (e.target.closest('.btn-primary') || e.target.closest('a')) {
                return;
            }
            
            // Add click animation
            this.style.transform = 'scale(0.98)';
            setTimeout(() => {
                this.style.transform = 'translateY(-8px) scale(1.02)';
            }, 150);
        });
    });
    
    // Add due date countdown
    function updateDueDateCountdowns() {
        const dueDates = document.querySelectorAll('.assignment-due-date');
        dueDates.forEach(dueDate => {
            const dateText = dueDate.textContent;
            if (dateText.includes('Due:')) {
                const dateStr = dateText.split('Due: ')[1];
                const dueDateObj = new Date(dateStr);
                const now = new Date();
                const diff = dueDateObj - now;
                
                if (diff > 0) {
                    const days = Math.floor(diff / (1000 * 60 * 60 * 24));
                    const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                    
                    if (days > 0) {
                        dueDate.innerHTML = `<i class="fa fa-calendar"></i> Due: ${dateStr} <span style="color: #059669;">(${days} days left)</span>`;
                    } else if (hours > 0) {
                        dueDate.innerHTML = `<i class="fa fa-calendar"></i> Due: ${dateStr} <span style="color: #d97706;">(${hours} hours left)</span>`;
                    } else {
                        dueDate.innerHTML = `<i class="fa fa-calendar"></i> Due: ${dateStr} <span style="color: #dc2626;">(Due soon!)</span>`;
                    }
                }
            }
        });
    }
    
    // Update countdowns every minute
    updateDueDateCountdowns();
    setInterval(updateDueDateCountdowns, 60000);
});
</script>
<?php
// Output page footer with Moodle navigation
echo $OUTPUT->footer();
?>
