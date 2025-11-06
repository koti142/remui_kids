<?php
/**
 * High School Messages Page (Grade 9-12)
 * Displays messages for Grade 9-12 students in a professional format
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
$PAGE->set_url('/theme/remui_kids/highschool_messages.php');
$PAGE->set_title('Messages');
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

// Get messages data - Enhanced to match the image design
$messages_data = array();

// Get recent messages with more details
try {
    // Get individual messages instead of conversations
    $messages = $DB->get_records_sql("
        SELECT m.*, 
               uf.firstname as from_firstname, 
               uf.lastname as from_lastname,
               uf.email as from_email,
               c.fullname as course_name,
               c.shortname as course_shortname
        FROM {messages} m
        LEFT JOIN {user} uf ON m.useridfrom = uf.id
        LEFT JOIN {course} c ON m.courseid = c.id
        WHERE m.useridto = ? AND m.timeuserfromdeleted = 0
        ORDER BY m.timecreated DESC
        LIMIT 50
    ", array($USER->id));
    
    foreach ($messages as $message) {
        $from_user = $DB->get_record('user', array('id' => $message->useridfrom));
        $is_read = $message->timeuserfromdeleted == 0 && $message->timecreated < time() - 3600; // Consider read if older than 1 hour
        
        // Determine message type and priority
        $message_type = 'message';
        $priority = 'medium';
        
        if (strpos(strtolower($message->subject), 'announcement') !== false) {
            $message_type = 'announcement';
        } elseif (strpos(strtolower($message->subject), 'urgent') !== false || strpos(strtolower($message->subject), 'important') !== false) {
            $priority = 'high';
        } elseif (strpos(strtolower($message->subject), 'reminder') !== false) {
            $priority = 'low';
        }
        
        // Get user role
        $user_role = 'Student';
        if ($from_user) {
            $user_roles = get_user_roles(context_system::instance(), $from_user->id);
            foreach ($user_roles as $role) {
                if ($role->shortname === 'editingteacher' || $role->shortname === 'teacher') {
                    $user_role = 'Instructor';
                    break;
                } elseif ($role->shortname === 'manager') {
                    $user_role = 'Administrator';
                    break;
                }
            }
        }
        
        $message_data = array(
            'id' => $message->id,
            'subject' => $message->subject ?: 'No Subject',
            'content' => $message->fullmessage,
            'content_preview' => substr(strip_tags($message->fullmessage), 0, 150) . '...',
            'from_name' => $from_user ? fullname($from_user) : 'Unknown User',
            'from_role' => $user_role,
            'course_name' => $message->course_name ?: 'General',
            'course_shortname' => $message->course_shortname ?: 'GEN',
            'date_created' => $message->timecreated,
            'date_formatted' => date('n/j/Y', $message->timecreated),
            'is_read' => $is_read,
            'message_type' => $message_type,
            'priority' => $priority,
            'conversation_url' => new moodle_url('/message/index.php', array('id' => $message->useridfrom))
        );
        
        $messages_data[] = $message_data;
    }
} catch (Exception $e) {
    // If there's an error, show empty messages
    error_log("Messages fetch error: " . $e->getMessage());
}

// Calculate statistics
$total_messages = count($messages_data);
$unread_messages = 0;
$high_priority = 0;
$today_messages = 0;
$today_start = strtotime('today');

foreach ($messages_data as $message) {
    if (!$message['is_read']) {
        $unread_messages++;
    }
    if ($message['priority'] === 'high') {
        $high_priority++;
    }
    if ($message['date_created'] >= $today_start) {
        $today_messages++;
    }
}

// Prepare template data
$template_data = array(
    'user_grade' => $user_grade,
    'messages' => $messages_data,
    'total_messages' => $total_messages,
    'unread_messages' => $unread_messages,
    'high_priority' => $high_priority,
    'today_messages' => $today_messages,
    'user_name' => fullname($USER),
    'dashboard_url' => new moodle_url('/my/'),
    'current_url' => $PAGE->url->out(),
    'grades_url' => new moodle_url('/grade/report/overview/index.php'),
    'assignments_url' => new moodle_url('/theme/remui_kids/highschool_assignments.php'),
    'courses_url' => new moodle_url('/theme/remui_kids/highschool_courses.php'),
    'profile_url' => new moodle_url('/theme/remui_kids/highschool_profile.php'),
    'messages_url' => new moodle_url('/message/index.php'),
    'logout_url' => new moodle_url('/login/logout.php', array('sesskey' => sesskey())),
    'is_highschool' => true
);

// Output page header with Moodle navigation
echo $OUTPUT->header();

// Add custom CSS for the messages page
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
        
        /* Custom styles for High School Messages Page */
        .highschool-messages-page {
            position: relative;
            background: #ffffff;
            min-height: 100vh;
            margin-left: 280px;
            margin-right: 0;
            margin-top: 0;
            padding: 0;
            width: calc(100% - 280px);
        }
        
        .messages-main-content {
            padding: 0;
            width: 100%;
        }
        
        /* Container fluid padding */
        .container-fluid {
            padding-left: 2rem;
            padding-right: 2rem;
        }
        
        /* Remove all padding from main content */
        .messages-main-content {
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
        
        body.has-student-sidebar .highschool-messages-page,
        body.has-enhanced-sidebar .highschool-messages-page {
            margin-left: 20px;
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
        
        .messages-page-header {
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
        
        .messages-page-header .page-title {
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
        .stat-icon.unread { background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%); }
        .stat-icon.priority { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); }
        .stat-icon.today { background: linear-gradient(135deg, #10b981 0%, #059669 100%); }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: #1a202c;
        }
        
        .search-filters {
            background: linear-gradient(135deg, #ffffff 0%, #fefefe 100%);
            border-radius: 20px;
            padding: 1.75rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 20px rgba(125, 211, 252, 0.12);
            border: 2px solid #e0f2fe;
            transition: all 0.3s ease;
        }
        
        .search-filters:hover {
            box-shadow: 0 8px 30px rgba(125, 211, 252, 0.2);
            border-color: #bae6fd;
        }
        
        .search-filters h3 {
            font-size: 1.1rem;
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 1rem;
        }
        
        .search-bar {
            display: flex;
            gap: 1rem;
            align-items: center;
        }
        
        .search-input {
            flex: 1;
            position: relative;
        }
        
        .search-input input {
            width: 100%;
            padding: 0.875rem 1.25rem 0.875rem 2.75rem;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 0.95rem;
            background: #f8fafc;
            transition: all 0.3s ease;
        }
        
        .search-input input:focus {
            outline: none;
            border-color: #38bdf8;
            background: white;
            box-shadow: 0 0 0 4px rgba(125, 211, 252, 0.1);
        }
        
        .search-input i {
            position: absolute;
            left: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: #718096;
        }
        
        .filter-dropdowns {
            display: flex;
            gap: 0.75rem;
        }
        
        .filter-dropdown {
            padding: 0.75rem 1rem;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: white;
            font-size: 0.9rem;
            color: #4a5568;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .messages-list {
            background: linear-gradient(135deg, #ffffff 0%, #fefefe 100%);
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(125, 211, 252, 0.12);
            overflow: hidden;
            border: 2px solid #e0f2fe;
        }
        
        .message-item {
            padding: 1.75rem;
            border-bottom: 1px solid #e2e8f0;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
            position: relative;
        }
        
        .message-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 4px;
            background: linear-gradient(180deg, #7dd3fc 0%, #38bdf8 100%);
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .message-item:hover {
            background: linear-gradient(90deg, rgba(125, 211, 252, 0.08) 0%, rgba(248, 250, 252, 1) 15%);
            transform: translateX(4px);
        }
        
        .message-item:hover::before {
            opacity: 1;
        }
        
        .message-item:last-child {
            border-bottom: none;
        }
        
        .message-item.unread {
            border-left: 4px solid #e53e3e;
        }
        
        .message-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 0.75rem;
        }
        
        .message-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 0.5rem;
        }
        
        .message-tags {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        
        .message-tag {
            padding: 0.25rem 0.75rem;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .tag-announcement {
            background: #e6f3ff;
            color: #0066cc;
        }
        
        .tag-unread {
            background: #e53e3e;
            color: white;
        }
        
        .tag-read {
            background: #c6f6d5;
            color: #22543d;
        }
        
        .tag-high-priority {
            background: #fed7d7;
            color: #c53030;
        }
        
        .tag-medium-priority {
            background: #fef5e7;
            color: #c05621;
        }
        
        .tag-low-priority {
            background: #e6fffa;
            color: #234e52;
        }
        
        .message-content {
            color: #4a5568;
            font-size: 0.9rem;
            line-height: 1.5;
            margin-bottom: 1rem;
        }
        
        .message-details {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .detail-item {
            display: flex;
            flex-direction: column;
        }
        
        .detail-label {
            font-size: 0.75rem;
            color: #718096;
            margin-bottom: 0.25rem;
        }
        
        .detail-value {
            font-size: 0.9rem;
            font-weight: 600;
            color: #1a202c;
        }
        
        .message-actions {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            position: absolute;
            right: 1.5rem;
            top: 1.5rem;
        }
        
        .action-btn {
            padding: 0.5rem;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            background: white;
            color: #4a5568;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
        }
        
        .action-btn:hover {
            background: #f8fafc;
            border-color: #cbd5e0;
        }
        
        .no-messages {
            text-align: center;
            padding: 4rem 2rem;
            color: #718096;
        }
        
        .no-messages i {
            font-size: 4rem;
            color: #cbd5e0;
            margin-bottom: 1rem;
        }
        
        .no-messages h3 {
            font-size: 1.5rem;
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 0.5rem;
        }
        
        .no-messages p {
            font-size: 1rem;
            color: #718096;
        }
        
        /* Enhanced Message Features */
        .message-priority-indicator {
            position: absolute;
            top: 1rem;
            right: 1rem;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #10b981;
        }
        
        .message-priority-indicator.high {
            background: #ef4444;
            animation: pulse 2s infinite;
        }
        
        .message-priority-indicator.medium {
            background: #fbbf24;
        }
        
        .message-priority-indicator.low {
            background: #6b7280;
        }
        
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }
        
        .message-avatar {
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
        
        .message-meta {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 0.5rem;
        }
        
        .message-sender {
            font-weight: 600;
            color: #1e293b;
        }
        
        .message-time {
            font-size: 0.875rem;
            color: #64748b;
        }
        
        .message-course-badge {
            background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
            color: #0284c7;
            padding: 0.25rem 0.75rem;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            border: 1px solid #7dd3fc;
        }
        
        .message-actions {
            display: flex;
            gap: 0.5rem;
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .message-item:hover .message-actions {
            opacity: 1;
        }
        
        .action-btn {
            padding: 0.5rem;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: white;
            color: #64748b;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
        }
        
        .action-btn:hover {
            background: #f8fafc;
            border-color: #7dd3fc;
            color: #0284c7;
            transform: translateY(-2px);
        }
        
        .message-content-preview {
            color: #64748b;
            font-size: 0.9rem;
            line-height: 1.5;
            margin: 0.75rem 0;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        
        .message-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.25rem 0.75rem;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        
        .status-unread {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
        }
        
        .status-read {
            background: #f0fdf4;
            color: #16a34a;
            border: 1px solid #bbf7d0;
        }
        
        .status-urgent {
            background: #fef3c7;
            color: #d97706;
            border: 1px solid #fed7aa;
            animation: urgentPulse 1.5s infinite;
        }
        
        @keyframes urgentPulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }
        
        .filter-dropdown {
            position: relative;
            cursor: pointer;
        }
        
        .filter-dropdown:hover {
            border-color: #7dd3fc;
            background: rgba(125, 211, 252, 0.05);
        }
        
        .filter-dropdown.active {
            border-color: #38bdf8;
            background: rgba(125, 211, 252, 0.1);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #7dd3fc 0%, #38bdf8 100%);
            border: none;
            color: #1e293b;
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(125, 211, 252, 0.3);
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(125, 211, 252, 0.4);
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
        }
        
        .btn-outline-light:hover {
            background: #f8fafc;
            border-color: #7dd3fc;
            color: #0284c7;
            transform: translateY(-2px);
        }
        
        @media (max-width: 768px) {
            .student-sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
            }
            
            .student-sidebar.show {
                transform: translateX(0);
            }
            
            .highschool-messages-page {
                margin-left: 0 !important;
                padding: 0 !important;
            }
            
            .messages-page-header {
                margin-left: 0 !important;
                width: 100% !important;
            }
            
            body.has-student-sidebar #page,
            body.has-enhanced-sidebar #page,
            body.has-student-sidebar #page-wrapper,
            body.has-enhanced-sidebar #page-wrapper {
                margin-left: 0 !important;
            }
            
            .messages-page-header .page-title {
                font-size: 1.8rem;
            }
            .messages-main-content {
                padding: 0;
            }
            
            .container-fluid {
                padding-left: 1rem;
                padding-right: 1rem;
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
                    <a href="<?php echo $template_data['current_url']; ?>" class="nav-link active">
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
                    <a href="<?php echo $template_data['profile_url']; ?>" class="nav-link">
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

<div class="highschool-messages-page">
    <!-- Page Header -->
    <div class="messages-page-header">
        <div class="container-fluid">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="page-title">Messages</h1>
                    
                </div>
                <div class="col-md-4 text-md-end">
                    <button class="btn btn-outline-light me-2" onclick="refreshMessages()">
                        <i class="fa fa-refresh me-2"></i>Refresh
                    </button>
                    <button class="btn btn-primary">
                        <i class="fa fa-paper-plane me-2"></i>New Message
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Message Statistics -->
    <div class="container-fluid">
            <div class="row g-2 mb-4">
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="stat-icon total"><i class="fa fa-comments"></i></div>
                        <div>
                            <div class="stat-value"><?php echo $template_data['total_messages']; ?></div>
                            <div>Total Messages</div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="stat-icon unread"><i class="fa fa-envelope"></i></div>
                        <div>
                            <div class="stat-value"><?php echo $template_data['unread_messages']; ?></div>
                            <div>Unread</div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="stat-icon priority"><i class="fa fa-exclamation-circle"></i></div>
                        <div>
                            <div class="stat-value"><?php echo $template_data['high_priority']; ?></div>
                            <div>High Priority</div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="stat-icon today"><i class="fa fa-clock"></i></div>
                        <div>
                            <div class="stat-value"><?php echo $template_data['today_messages']; ?></div>
                            <div>Today</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Search & Filters -->
            <div class="search-filters">
                <h3>Search & Filters</h3>
                <div class="search-bar">
                    <div class="search-input">
                        <i class="fa fa-search"></i>
                        <input type="text" placeholder="Search messages by subject, content, or sender..." id="messageSearch">
                    </div>
                    <div class="filter-dropdowns">
                        <div class="filter-dropdown">
                            <i class="fa fa-filter"></i>
                            <span>All Types</span>
                        </div>
                        <div class="filter-dropdown">
                            <i class="fa fa-filter"></i>
                            <span>All Status</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Messages List -->
            <div class="messages-list">
                <?php if (!empty($template_data['messages'])): ?>
                    <?php foreach ($template_data['messages'] as $message): ?>
                    <div class="message-item <?php echo $message['is_read'] ? '' : 'unread'; ?>" onclick="window.location.href='<?php echo $message['conversation_url']; ?>'">
                        <!-- Priority Indicator -->
                        <div class="message-priority-indicator <?php echo $message['priority']; ?>"></div>
                        
                        <div class="message-header">
                            <div class="message-meta">
                                <div class="message-avatar">
                                    <?php echo strtoupper(substr($message['from_name'], 0, 1)); ?>
                                </div>
                                <div>
                                    <div class="message-sender"><?php echo htmlspecialchars($message['from_name']); ?></div>
                                    <div class="message-time"><?php echo $message['date_formatted']; ?></div>
                                </div>
                                <div class="message-course-badge"><?php echo htmlspecialchars($message['course_shortname']); ?></div>
                            </div>
                            
                            <div class="message-actions">
                                <button class="action-btn" title="View" onclick="event.stopPropagation(); viewMessage(<?php echo $message['id']; ?>)">
                                    <i class="fa fa-eye"></i>
                                </button>
                                <button class="action-btn" title="Reply" onclick="event.stopPropagation(); replyToMessage(<?php echo $message['id']; ?>)">
                                    <i class="fa fa-reply"></i>
                                </button>
                                <button class="action-btn" title="Archive" onclick="event.stopPropagation(); archiveMessage(<?php echo $message['id']; ?>)">
                                    <i class="fa fa-archive"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="message-title"><?php echo htmlspecialchars($message['subject']); ?></div>
                        
                        <div class="message-content-preview">
                            <?php echo htmlspecialchars($message['content_preview']); ?>
                        </div>
                        
                        <div class="message-tags">
                            <?php if ($message['message_type'] === 'announcement'): ?>
                            <span class="message-tag tag-announcement">
                                <i class="fa fa-bullhorn me-1"></i>Announcement
                            </span>
                            <?php endif; ?>
                            
                            <span class="message-status-badge <?php echo $message['is_read'] ? 'status-read' : 'status-unread'; ?>">
                                <i class="fa <?php echo $message['is_read'] ? 'fa-check-circle' : 'fa-envelope'; ?>"></i>
                                <?php echo $message['is_read'] ? 'Read' : 'Unread'; ?>
                            </span>
                            
                            <?php if ($message['priority'] === 'high'): ?>
                            <span class="message-status-badge status-urgent">
                                <i class="fa fa-exclamation-triangle"></i>
                                High Priority
                            </span>
                            <?php endif; ?>
                            
                            <span class="message-tag tag-<?php echo $message['priority']; ?>-priority">
                                <i class="fa fa-flag me-1"></i><?php echo ucfirst($message['priority']); ?> Priority
                            </span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                <div class="no-messages">
                    <i class="fa fa-comments"></i>
                    <h3>No Messages Yet</h3>
                    <p>You don't have any messages yet. Start chatting with your teachers and classmates!</p>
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
        console.log('Enhanced sidebar initialized for high school messages page');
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
    
    // Message search functionality
    const searchInput = document.getElementById('messageSearch');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const messageItems = document.querySelectorAll('.message-item');
            
            messageItems.forEach(item => {
                const title = item.querySelector('.message-title').textContent.toLowerCase();
                const content = item.querySelector('.message-content').textContent.toLowerCase();
                const fromName = item.querySelector('.detail-value').textContent.toLowerCase();
                
                if (title.includes(searchTerm) || content.includes(searchTerm) || fromName.includes(searchTerm)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        });
    }
    
    // Enhanced message interactions
    const messageItems = document.querySelectorAll('.message-item');
    messageItems.forEach(item => {
        // Add hover effects
        item.addEventListener('mouseenter', function() {
            this.style.transform = 'translateX(8px)';
        });
        
        item.addEventListener('mouseleave', function() {
            this.style.transform = 'translateX(0)';
        });
        
        // Add click animation
        item.addEventListener('click', function() {
            this.style.transform = 'scale(0.98)';
            setTimeout(() => {
                this.style.transform = 'translateX(8px)';
            }, 150);
        });
    });
    
    // Filter dropdown functionality
    const filterDropdowns = document.querySelectorAll('.filter-dropdown');
    filterDropdowns.forEach(dropdown => {
        dropdown.addEventListener('click', function() {
            this.classList.toggle('active');
            // Add filter logic here
        });
    });
    
    // Add smooth scroll to messages
    const messagesList = document.querySelector('.messages-list');
    if (messagesList) {
        messagesList.style.scrollBehavior = 'smooth';
    }
    
    // Add loading animation to refresh button
    const refreshBtn = document.querySelector('button[onclick="refreshMessages()"]');
    if (refreshBtn) {
        refreshBtn.addEventListener('click', function() {
            const icon = this.querySelector('i');
            icon.classList.add('fa-spin');
            this.disabled = true;
            
            setTimeout(() => {
                icon.classList.remove('fa-spin');
                this.disabled = false;
            }, 1000);
        });
    }
});

// Refresh messages function
function refreshMessages() {
    const refreshBtn = document.querySelector('button[onclick="refreshMessages()"]');
    const icon = refreshBtn.querySelector('i');
    
    // Add spinning animation
    icon.classList.add('fa-spin');
    refreshBtn.disabled = true;
    
    // Simulate refresh (in real implementation, this would reload the page or fetch new data)
    setTimeout(() => {
        icon.classList.remove('fa-spin');
        refreshBtn.disabled = false;
        // Reload the page to get fresh data
        window.location.reload();
    }, 1000);
}

// Enhanced message action functions
function viewMessage(messageId) {
    // Show message in modal or new tab
    console.log('Viewing message:', messageId);
    // In real implementation, this would open a modal or navigate to message detail
    alert('Opening message ' + messageId + ' in new window...');
}

function replyToMessage(messageId) {
    // Open reply dialog
    console.log('Replying to message:', messageId);
    // In real implementation, this would open a reply form
    alert('Opening reply dialog for message ' + messageId + '...');
}

function archiveMessage(messageId) {
    // Archive message with confirmation
    if (confirm('Are you sure you want to archive this message?')) {
        console.log('Archiving message:', messageId);
        // In real implementation, this would make an API call to archive the message
        const messageItem = document.querySelector(`[onclick*="${messageId}"]`);
        if (messageItem) {
            messageItem.style.opacity = '0.5';
            messageItem.style.transform = 'translateX(-100%)';
            setTimeout(() => {
                messageItem.remove();
            }, 300);
        }
    }
}

// Add keyboard shortcuts
document.addEventListener('keydown', function(e) {
    // Ctrl/Cmd + R to refresh messages
    if ((e.ctrlKey || e.metaKey) && e.key === 'r') {
        e.preventDefault();
        refreshMessages();
    }
    
    // Escape to clear search
    if (e.key === 'Escape') {
        const searchInput = document.getElementById('messageSearch');
        if (searchInput) {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input'));
        }
    }
});

// Add message count animation
function animateMessageCount() {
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

// Initialize animations on page load
document.addEventListener('DOMContentLoaded', function() {
    setTimeout(animateMessageCount, 500);
});
</script>
<?php
// Output page footer with Moodle navigation
echo $OUTPUT->footer();
?>
