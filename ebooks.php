<?php
/**
 * E-books Page - Digital Learning Materials
 * Displays available e-books and digital learning resources
 * 
 * @package    theme_remui_kids
 * @copyright  2024 WisdmLabs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/lib/completionlib.php');
require_once($CFG->dirroot . '/cohort/lib.php');
require_once(__DIR__ . '/lib.php');

// Require login
require_login();

// Set up the page properly within Moodle
global $USER, $DB, $PAGE, $OUTPUT, $CFG;

// Set page context and properties
$PAGE->set_context(context_system::instance());
$PAGE->set_url('/theme/remui_kids/ebooks.php');

$PAGE->set_title('E-books', false);

// Get user's cohort information
try {
    $usercohorts = $DB->get_records_sql(
        "SELECT c.name, c.id 
         FROM {cohort} c 
         JOIN {cohort_members} cm ON c.id = cm.cohortid 
         WHERE cm.userid = ?",
        [$USER->id]
    );
} catch (Exception $e) {
    $usercohorts = [];
    error_log("Error fetching user cohorts: " . $e->getMessage());
}

$usercohortname = '';
$usercohortid = 0;
$dashboardtype = 'default';

if (!empty($usercohorts)) {
    $cohort = reset($usercohorts);
    $usercohortname = $cohort->name;
    $usercohortid = $cohort->id;
    
    // Determine dashboard type based on cohort
    if (preg_match('/grade\s*(?:1[0-2]|[8-9])/i', $usercohortname)) {
        $dashboardtype = 'highschool';
    } elseif (preg_match('/grade\s*[4-7]/i', $usercohortname)) {
        $dashboardtype = 'middle';
    } elseif (preg_match('/grade\s*[1-3]/i', $usercohortname)) {
        $dashboardtype = 'elementary';
    }
}

// Get enrolled courses
try {
    $courses = enrol_get_all_users_courses($USER->id, true);
    $courseids = array_keys($courses);
} catch (Exception $e) {
    $courses = [];
    $courseids = [];
    error_log("Error fetching enrolled courses: " . $e->getMessage());
}

// Get e-books data
$ebooks_data = [];
$total_ebooks = 0;

if (!empty($courseids)) {
    try {
        // Get book modules from courses
        list($courseids_sql, $params) = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $params['userid'] = $USER->id;
        
        $books = $DB->get_records_sql(
            "SELECT b.id, b.name, b.intro, b.course, c.fullname as coursename,
                    cm.id as cmid, cm.visible, cm.availability
             FROM {book} b
             JOIN {course} c ON b.course = c.id
             JOIN {course_modules} cm ON cm.instance = b.id
             JOIN {modules} m ON m.id = cm.module AND m.name = 'book'
             WHERE b.course $courseids_sql
             AND cm.visible = 1
             AND cm.deletioninprogress = 0
             ORDER BY c.fullname ASC, b.name ASC",
            $params
        );
        
        foreach ($books as $book) {
            $ebooks_data[] = [
                'id' => $book->id,
                'name' => $book->name,
                'description' => strip_tags($book->intro),
                'course_name' => $book->coursename,
                'course_id' => $book->course,
                'url' => (new moodle_url('/mod/book/view.php', ['id' => $book->cmid]))->out(),
                'icon' => 'fa-book',
                'color' => 'blue'
            ];
        }
        
        $total_ebooks = count($ebooks_data);
        
    } catch (Exception $e) {
        error_log("Error fetching e-books: " . $e->getMessage());
    }
}

// If no real e-books found, add some sample data
if (empty($ebooks_data)) {
    $ebooks_data = [
        [
            'id' => 1,
            'name' => 'Mathematics Fundamentals',
            'description' => 'Comprehensive guide to basic mathematical concepts and problem-solving techniques.',
            'course_name' => 'Mathematics',
            'course_id' => 1,
            'url' => '#',
            'icon' => 'fa-book',
            'color' => 'blue'
        ],
        [
            'id' => 2,
            'name' => 'Science Explorer',
            'description' => 'Interactive science textbook covering physics, chemistry, and biology concepts.',
            'course_name' => 'Science',
            'course_id' => 2,
            'url' => '#',
            'icon' => 'fa-book',
            'color' => 'green'
        ],
        [
            'id' => 3,
            'name' => 'English Literature Guide',
            'description' => 'Collection of classic and contemporary literature with analysis and exercises.',
            'course_name' => 'English Language Arts',
            'course_id' => 3,
            'url' => '#',
            'icon' => 'fa-book',
            'color' => 'purple'
        ],
        [
            'id' => 4,
            'name' => 'History Through Time',
            'description' => 'Chronological exploration of world history with interactive timelines and maps.',
            'course_name' => 'Social Studies',
            'course_id' => 4,
            'url' => '#',
            'icon' => 'fa-book',
            'color' => 'orange'
        ]
    ];
    
    $total_ebooks = count($ebooks_data);
}

// Prepare template context for the E-books page
$templatecontext = [
    'custom_ebooks' => true,
    'student_name' => $USER->firstname ?: $USER->username,
    'usercohortname' => $usercohortname,
    'dashboardtype' => $dashboardtype,
    'is_middle_grade' => ($dashboardtype === 'middle'),
    'ebooks_data' => $ebooks_data,
    'has_ebooks' => !empty($ebooks_data),
    'total_ebooks' => $total_ebooks,
    
    // Page identification flags for sidebar
    'is_ebooks_page' => true,
    'is_dashboard_page' => false,
    
    // Navigation URLs
    'wwwroot' => $CFG->wwwroot,
    'mycoursesurl' => new moodle_url('/theme/remui_kids/moodle_mycourses.php'),
    'dashboardurl' => new moodle_url('/my/'),
    'assignmentsurl' => new moodle_url('/mod/assign/index.php'),
    'lessonsurl' => new moodle_url('/theme/remui_kids/lessons.php'),
    'activitiesurl' => new moodle_url('/mod/quiz/index.php'),
    'achievementsurl' => new moodle_url('/theme/remui_kids/achievements.php'),
    'competenciesurl' => new moodle_url('/theme/remui_kids/competencies.php'),
    'gradesurl' => new moodle_url('/theme/remui_kids/grades.php'),
    'badgesurl' => new moodle_url('/theme/remui_kids/badges.php'),
    'scheduleurl' => new moodle_url('/theme/remui_kids/schedule.php'),
    'calendarurl' => new moodle_url('/calendar/view.php'),
    'settingsurl' => new moodle_url('/user/preferences.php'),
    'treeviewurl' => new moodle_url('/theme/remui_kids/treeview.php'),
    'scratchemulatorurl' => (new moodle_url('/theme/remui_kids/scratch_simple.php'))->out(),
    'codeeditorurl' => (new moodle_url('/theme/remui_kids/code_editor_simple.php'))->out(),
    'ebooksurl' => (new moodle_url('/theme/remui_kids/ebooks.php'))->out(),
    'askteacherurl' => (new moodle_url('/theme/remui_kids/ask_teacher.php'))->out(),
    'messagesurl' => new moodle_url('/message/index.php'),
    'profileurl' => new moodle_url('/user/profile.php', ['id' => $USER->id]),
    'logouturl' => new moodle_url('/login/logout.php', ['sesskey' => sesskey()]),
    'currentpage' => [
        'ebooks' => true
    ]
];

// Render the template using Moodle's standard header/footer system
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('theme_remui_kids/ebooks_page', $templatecontext);
echo $OUTPUT->footer();
