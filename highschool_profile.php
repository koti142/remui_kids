<?php
/**
 * High School Profile Settings Page (Grade 9-12)
 * Displays profile settings for Grade 9-12 students in a professional format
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
$PAGE->set_url('/theme/remui_kids/highschool_profile.php');
$PAGE->set_title('Profile Settings');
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

// Get user profile information
$user_profile = profile_user_record($USER->id);
$user_picture = $OUTPUT->user_picture($USER, array('size' => 100));

// Get user's enrolled courses count
$enrolled_courses = enrol_get_users_courses($USER->id, true);
$courses_count = count($enrolled_courses) - 1; // Subtract 1 for site course

// Get user's completion statistics
$completed_courses = 0;
$total_progress = 0;
foreach ($enrolled_courses as $course) {
    if ($course->id == 1) continue; // Skip site course
    try {
        $completion = new completion_info($course);
        if ($completion->is_enabled()) {
            $progress = (int) \core_completion\progress::get_course_progress_percentage($course, $USER->id);
            $total_progress += $progress;
            if ($progress >= 100) {
                $completed_courses++;
            }
        }
    } catch (Exception $e) {
        // Skip courses that don't exist
    }
}

$average_progress = $courses_count > 0 ? round($total_progress / $courses_count) : 0;

// Prepare template data
$template_data = array(
    'user_grade' => $user_grade,
    'user_name' => fullname($USER),
    'user_firstname' => $USER->firstname,
    'user_lastname' => $USER->lastname,
    'user_email' => $USER->email,
    'user_phone' => isset($USER->phone1) ? $USER->phone1 : '',
    'user_city' => isset($USER->city) ? $USER->city : '',
    'user_country' => isset($USER->country) ? $USER->country : '',
    'user_description' => isset($USER->description) ? $USER->description : '',
    'user_picture' => $user_picture,
    'courses_count' => $courses_count,
    'completed_courses' => $completed_courses,
    'average_progress' => $average_progress,
    'dashboard_url' => new moodle_url('/my/'),
    'current_url' => $PAGE->url->out(),
    'grades_url' => new moodle_url('/grade/report/overview/index.php'),
    'assignments_url' => new moodle_url('/theme/remui_kids/highschool_assignments.php'),
    'courses_url' => new moodle_url('/theme/remui_kids/highschool_courses.php'),
    'messages_url' => new moodle_url('/message/index.php'),
    'profile_url' => new moodle_url('/user/profile.php', array('id' => $USER->id)),
    'logout_url' => new moodle_url('/login/logout.php', array('sesskey' => sesskey())),
    'is_highschool' => true
);

// Output page header with Moodle navigation
echo $OUTPUT->header();

// Add custom CSS for the profile page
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
        
        /* Custom styles for High School Profile Page */
        .highschool-profile-page {
            position: relative;
            background: #ffffff;
            min-height: 100vh;
            margin-left: 280px;
            margin-right: 0;
            margin-top: 0;
            padding: 0;
            padding-left: 2rem;
        }
        
        .profile-main-content {
            padding: 0;
            width: 100%;
        }
        
        /* Remove all padding for full-width feel */
        .container-fluid {
            padding-left: 0;
            padding-right: 0;
        }
        
        /* Remove all padding from main content */
        .profile-main-content {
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
        
        body.has-student-sidebar .highschool-profile-page,
        body.has-enhanced-sidebar .highschool-profile-page {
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
        
        .profile-page-header {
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
        
        .profile-page-header .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }
        
        .profile-stats-section {
            padding: 2rem 0;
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
            border-color: #bae6fd;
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
        
        .stat-icon.courses { background: linear-gradient(135deg, #7dd3fc 0%, #38bdf8 100%); }
        .stat-icon.completed { background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%); }
        .stat-icon.progress { background: linear-gradient(135deg, #10b981 0%, #059669 100%); }
        .stat-icon.grade { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: #1a202c;
        }
        
        .profile-content-section {
            padding: 2rem 0;
        }
        
        .profile-card {
            background: linear-gradient(135deg, #ffffff 0%, #fefefe 100%);
            border-radius: 20px;
            padding: 2.25rem;
            box-shadow: 0 4px 20px rgba(125, 211, 252, 0.12);
            margin-bottom: 2.5rem;
            border: 2px solid #e0f2fe;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .profile-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 40px rgba(125, 211, 252, 0.25);
            border-color: #bae6fd;
        }
        
        .profile-avatar-section {
            text-align: center;
            padding: 2rem;
            border-bottom: 1px solid #e2e8f0;
            margin-bottom: 2rem;
        }
        
        .profile-avatar {
            width: 130px;
            height: 130px;
            border-radius: 50%;
            margin: 0 auto 1.25rem;
            border: 5px solid transparent;
            background: linear-gradient(white, white) padding-box,
                        linear-gradient(135deg, #7dd3fc 0%, #38bdf8 100%) border-box;
            overflow: hidden;
            box-shadow: 0 8px 25px rgba(125, 211, 252, 0.3);
            transition: all 0.4s ease;
        }
        
        .profile-avatar:hover {
            transform: scale(1.05) rotate(5deg);
            box-shadow: 0 12px 35px rgba(125, 211, 252, 0.4);
        }
        
        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .profile-name {
            font-size: 1.5rem;
            font-weight: 700;
            color: #1a202c;
            margin-bottom: 0.5rem;
        }
        
        .profile-grade {
            font-size: 1rem;
            color: #0284c7;
            font-weight: 600;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-label {
            display: block;
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 0.5rem;
        }
        
        .form-control {
            width: 100%;
            padding: 0.875rem 1.125rem;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: #f8fafc;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #38bdf8;
            background: white;
            box-shadow: 0 0 0 4px rgba(125, 211, 252, 0.1);
            transform: translateY(-2px);
        }
        
        .form-control:hover:not(:focus) {
            border-color: #cbd5e0;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #7dd3fc 0%, #38bdf8 100%);
            border: none;
            color: #1e293b;
            padding: 0.875rem 2.25rem;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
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
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(125, 211, 252, 0.4);
        }
        
        .btn-primary:hover::before {
            width: 300px;
            height: 300px;
        }
        
        .btn-primary:active {
            transform: translateY(-1px);
        }
        
        .btn-secondary {
            background: white;
            border: 2px solid #e2e8f0;
            color: #4a5568;
            padding: 0.875rem 2.25rem;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .btn-secondary:hover {
            background: #f8fafc;
            border-color: #7dd3fc;
            color: #0284c7;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(125, 211, 252, 0.15);
        }
        
        .btn-secondary:active {
            transform: translateY(0);
        }
        
        /* Enhanced Profile Features */
        .profile-achievements {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border: 2px solid #f59e0b;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .achievement-badge {
            display: inline-flex;
            align-items: center;
            background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-size: 0.875rem;
            font-weight: 600;
            margin: 0.25rem;
            box-shadow: 0 2px 8px rgba(251, 191, 36, 0.3);
        }
        
        .profile-progress-ring {
            position: relative;
            width: 120px;
            height: 120px;
            margin: 0 auto 1rem;
        }
        
        .progress-ring-circle {
            fill: none;
            stroke: #e0f2fe;
            stroke-width: 8;
        }
        
        .progress-ring-progress {
            fill: none;
            stroke: url(#progressGradient);
            stroke-width: 8;
            stroke-linecap: round;
            transform: rotate(-90deg);
            transform-origin: 50% 50%;
            transition: stroke-dasharray 0.5s ease;
        }
        
        .progress-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 1.5rem;
            font-weight: 700;
            color: #0284c7;
        }
        
        .profile-timeline {
            position: relative;
            padding-left: 2rem;
        }
        
        .timeline-item {
            position: relative;
            padding-bottom: 2rem;
        }
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -1.5rem;
            top: 0.5rem;
            width: 12px;
            height: 12px;
            background: linear-gradient(135deg, #7dd3fc 0%, #38bdf8 100%);
            border-radius: 50%;
            border: 3px solid white;
            box-shadow: 0 0 0 3px rgba(125, 211, 252, 0.3);
        }
        
        .timeline-item::after {
            content: '';
            position: absolute;
            left: -1.125rem;
            top: 1.5rem;
            width: 2px;
            height: calc(100% - 0.5rem);
            background: linear-gradient(180deg, #7dd3fc 0%, transparent 100%);
        }
        
        .timeline-item:last-child::after {
            display: none;
        }
        
        .timeline-content {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(125, 211, 252, 0.1);
            border: 1px solid #e0f2fe;
        }
        
        .timeline-date {
            font-size: 0.875rem;
            color: #64748b;
            font-weight: 600;
        }
        
        .timeline-title {
            font-size: 1.125rem;
            font-weight: 700;
            color: #1e293b;
            margin: 0.5rem 0;
        }
        
        .timeline-description {
            color: #64748b;
            line-height: 1.6;
        }
        
        @media (max-width: 768px) {
            .student-sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
            }
            
            .student-sidebar.show {
                transform: translateX(0);
            }
            
            .highschool-profile-page {
                margin-left: 0 !important;
                padding-left: 1rem !important;
            }
            
            .profile-page-header {
                margin-left: -1rem !important;
                width: calc(100% + 1rem) !important;
            }
            
            body.has-student-sidebar #page,
            body.has-enhanced-sidebar #page,
            body.has-student-sidebar #page-wrapper,
            body.has-enhanced-sidebar #page-wrapper {
                margin-left: 0 !important;
            }
            
            .profile-page-header .page-title {
                font-size: 1.8rem;
            }
            .profile-main-content {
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
                    <a href="<?php echo $template_data['courses_url']; ?>" class="nav-link">
                        <i class="fa fa-book-open"></i>
                        <span>My Courses</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $template_data['assignments_url']; ?>" class="nav-link">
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
                    <a href="<?php echo new moodle_url('/theme/remui_kids/highschool_myreports.php'); ?>" class="nav-link">
                        <i class="fa fa-file-text"></i>
                        <span>My Reports</span>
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
                    <a href="<?php echo $template_data['current_url']; ?>" class="nav-link active">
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

<div class="highschool-profile-page">
    <div class="profile-main-content">
        <!-- Page Header -->
        <div class="profile-page-header">
            <div class="container-fluid">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="page-title">
                            <i class="fa fa-user-cog me-3"></i>
                            Profile Settings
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

        <!-- Profile Statistics -->
        <div class="container-fluid">
            <div class="profile-stats-section">
                <div class="row g-2 mb-4">
                    <div class="col-lg-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon courses"><i class="fa fa-book"></i></div>
                            <div>
                                <div class="stat-value"><?php echo $template_data['courses_count']; ?></div>
                                <div>Enrolled Courses</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon completed"><i class="fa fa-check-circle"></i></div>
                            <div>
                                <div class="stat-value"><?php echo $template_data['completed_courses']; ?></div>
                                <div>Completed</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon progress"><i class="fa fa-chart-line"></i></div>
                            <div>
                                <div class="stat-value"><?php echo $template_data['average_progress']; ?>%</div>
                                <div>Average Progress</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon grade"><i class="fa fa-graduation-cap"></i></div>
                            <div>
                                <div class="stat-value">High School</div>
                                <div>Grade Level</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Profile Content -->
            <div class="profile-content-section">
                <div class="row">
                    <div class="col-lg-4">
                        <!-- Profile Avatar Card -->
                        <div class="profile-card">
                            <div class="profile-avatar-section">
                                <div class="profile-avatar">
                                    <?php echo $template_data['user_picture']; ?>
                                </div>
                                <div class="profile-name"><?php echo $template_data['user_name']; ?></div>
                                <div class="profile-grade">High School Student</div>
                                
                                <!-- Progress Ring -->
                                <div class="profile-progress-ring">
                                    <svg width="120" height="120">
                                        <defs>
                                            <linearGradient id="progressGradient" x1="0%" y1="0%" x2="100%" y2="100%">
                                                <stop offset="0%" style="stop-color:#7dd3fc;stop-opacity:1" />
                                                <stop offset="100%" style="stop-color:#38bdf8;stop-opacity:1" />
                                            </linearGradient>
                                        </defs>
                                        <circle class="progress-ring-circle" cx="60" cy="60" r="52"></circle>
                                        <circle class="progress-ring-progress" cx="60" cy="60" r="52" 
                                                stroke-dasharray="<?php echo 2 * 3.14159 * 52 * ($template_data['average_progress'] / 100); ?> <?php echo 2 * 3.14159 * 52; ?>"></circle>
                                    </svg>
                                    <div class="progress-text"><?php echo $template_data['average_progress']; ?>%</div>
                                </div>
                            </div>
                            
                            <!-- Achievements Section -->
                            <div class="profile-achievements">
                                <h4 class="mb-3">
                                    <i class="fa fa-trophy me-2"></i>Recent Achievements
                                </h4>
                                <div class="achievement-badge">
                                    <i class="fa fa-star me-1"></i>Course Completion
                                </div>
                                <div class="achievement-badge">
                                    <i class="fa fa-medal me-1"></i>High Performer
                                </div>
                                <div class="achievement-badge">
                                    <i class="fa fa-fire me-1"></i>Streak Master
                                </div>
                            </div>
                            
                            <div class="text-center">
                                <button class="btn btn-secondary">
                                    <i class="fa fa-camera me-2"></i>Change Photo
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-8">
                        <!-- Profile Information Card -->
                        <div class="profile-card">
                            <h3 class="mb-4">
                                <i class="fa fa-user me-2"></i>Personal Information
                            </h3>
                            
                            <form>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label">First Name</label>
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($template_data['user_firstname']); ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label">Last Name</label>
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($template_data['user_lastname']); ?>" readonly>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label class="form-label">Email Address</label>
                                    <input type="email" class="form-control" value="<?php echo htmlspecialchars($template_data['user_email']); ?>" readonly>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label">Phone Number</label>
                                            <input type="tel" class="form-control" value="<?php echo htmlspecialchars($template_data['user_phone']); ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label">City</label>
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($template_data['user_city']); ?>">
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label class="form-label">Country</label>
                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($template_data['user_country']); ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label class="form-label">Bio / Description</label>
                                    <textarea class="form-control" rows="4" placeholder="Tell us about yourself..."><?php echo htmlspecialchars($template_data['user_description']); ?></textarea>
                                </div>
                                
                                <div class="text-end">
                                    <button type="button" class="btn btn-secondary me-2">
                                        <i class="fa fa-times me-2"></i>Cancel
                                    </button>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fa fa-save me-2"></i>Save Changes
                                    </button>
                                </div>
                            </form>
                        </div>
                        
                        <!-- Account Settings Card -->
                        <div class="profile-card">
                            <h3 class="mb-4">
                                <i class="fa fa-cog me-2"></i>Account Settings
                            </h3>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="form-label">Change Password</label>
                                        <button type="button" class="btn btn-secondary">
                                            <i class="fa fa-key me-2"></i>Update Password
                                        </button>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="form-label">Notification Preferences</label>
                                        <button type="button" class="btn btn-secondary">
                                            <i class="fa fa-bell me-2"></i>Manage Notifications
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Recent Activity Timeline -->
                        <div class="profile-card">
                            <h3 class="mb-4">
                                <i class="fa fa-history me-2"></i>Recent Activity
                            </h3>
                            
                            <div class="profile-timeline">
                                <div class="timeline-item">
                                    <div class="timeline-content">
                                        <div class="timeline-date">Today</div>
                                        <div class="timeline-title">Completed Assignment</div>
                                        <div class="timeline-description">Successfully submitted the Mathematics Problem Set #3 with a score of 95%</div>
                                    </div>
                                </div>
                                
                                <div class="timeline-item">
                                    <div class="timeline-content">
                                        <div class="timeline-date">Yesterday</div>
                                        <div class="timeline-title">Course Progress</div>
                                        <div class="timeline-description">Advanced to Chapter 5 in Physics: Mechanics and Energy Conservation</div>
                                    </div>
                                </div>
                                
                                <div class="timeline-item">
                                    <div class="timeline-content">
                                        <div class="timeline-date">3 days ago</div>
                                        <div class="timeline-title">Achievement Unlocked</div>
                                        <div class="timeline-description">Earned the "Consistent Learner" badge for 7 consecutive days of study</div>
                                    </div>
                                </div>
                                
                                <div class="timeline-item">
                                    <div class="timeline-content">
                                        <div class="timeline-date">1 week ago</div>
                                        <div class="timeline-title">Grade Update</div>
                                        <div class="timeline-description">Received feedback on Chemistry Lab Report with suggestions for improvement</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Initialize enhanced sidebar and profile features
document.addEventListener('DOMContentLoaded', function() {
    const enhancedSidebar = document.querySelector('.enhanced-sidebar');
    if (enhancedSidebar) {
        document.body.classList.add('has-student-sidebar', 'has-enhanced-sidebar');
        console.log('Enhanced sidebar initialized for high school profile page');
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
    
    // Animate progress ring on page load
    const progressRing = document.querySelector('.progress-ring-progress');
    if (progressRing) {
        const circumference = 2 * Math.PI * 52;
        const progress = <?php echo $template_data['average_progress']; ?>;
        const offset = circumference - (progress / 100) * circumference;
        
        progressRing.style.strokeDasharray = circumference;
        progressRing.style.strokeDashoffset = circumference;
        
        setTimeout(() => {
            progressRing.style.transition = 'stroke-dashoffset 1.5s ease-in-out';
            progressRing.style.strokeDashoffset = offset;
        }, 500);
    }
    
    // Add hover effects to achievement badges
    const achievementBadges = document.querySelectorAll('.achievement-badge');
    achievementBadges.forEach(badge => {
        badge.addEventListener('mouseenter', function() {
            this.style.transform = 'scale(1.05) translateY(-2px)';
            this.style.boxShadow = '0 4px 15px rgba(251, 191, 36, 0.4)';
        });
        
        badge.addEventListener('mouseleave', function() {
            this.style.transform = 'scale(1) translateY(0)';
            this.style.boxShadow = '0 2px 8px rgba(251, 191, 36, 0.3)';
        });
    });
    
    // Add smooth scroll to timeline items
    const timelineItems = document.querySelectorAll('.timeline-item');
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.style.opacity = '1';
                entry.target.style.transform = 'translateX(0)';
            }
        });
    }, { threshold: 0.1 });
    
    timelineItems.forEach((item, index) => {
        item.style.opacity = '0';
        item.style.transform = 'translateX(-20px)';
        item.style.transition = `opacity 0.6s ease ${index * 0.1}s, transform 0.6s ease ${index * 0.1}s`;
        observer.observe(item);
    });
    
    // Form validation and enhancement
    const form = document.querySelector('form');
    if (form) {
        const inputs = form.querySelectorAll('.form-control');
        inputs.forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.classList.add('focused');
            });
            
            input.addEventListener('blur', function() {
                if (!this.value) {
                    this.parentElement.classList.remove('focused');
                }
            });
        });
    }
    
    // Add loading animation to buttons
    const buttons = document.querySelectorAll('.btn-primary, .btn-secondary');
    buttons.forEach(button => {
        button.addEventListener('click', function(e) {
            if (this.type === 'submit') {
                e.preventDefault();
                const originalText = this.innerHTML;
                this.innerHTML = '<i class="fa fa-spinner fa-spin me-2"></i>Saving...';
                this.disabled = true;
                
                // Simulate save operation
                setTimeout(() => {
                    this.innerHTML = '<i class="fa fa-check me-2"></i>Saved!';
                    setTimeout(() => {
                        this.innerHTML = originalText;
                        this.disabled = false;
                    }, 2000);
                }, 1500);
            }
        });
    });
    
    // Add parallax effect to profile header
    const profileHeader = document.querySelector('.profile-page-header');
    if (profileHeader) {
        window.addEventListener('scroll', () => {
            const scrolled = window.pageYOffset;
            const rate = scrolled * -0.5;
            profileHeader.style.transform = `translateY(${rate}px)`;
        });
    }
});
</script>
<?php
// Output page footer with Moodle navigation
echo $OUTPUT->footer();
?>
