<?php
/**
 * Achievements Page - Student Achievements and Progress
 * Displays student achievements, certificates, and learning milestones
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
$PAGE->set_url('/theme/remui_kids/achievements.php');
$PAGE->set_pagelayout('base');
$PAGE->set_title('My Achievements', false);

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
    // If there's an error, set empty array and continue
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
    // If there's an error, set empty array and continue
    $courses = [];
    $courseids = [];
    error_log("Error fetching enrolled courses: " . $e->getMessage());
}

// Get achievements data
$achievements = [];
$total_achievements = 0;
$recent_achievements = [];

// Get course completions
if (!empty($courseids)) {
    try {
        // Get completed courses
        list($courseids_sql, $params) = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $params['userid'] = $USER->id;
        
        $completed_courses = $DB->get_records_sql(
            "SELECT c.id, c.fullname, c.shortname, c.summary, cc.timecompleted
             FROM {course} c
             JOIN {course_completions} cc ON c.id = cc.course
             WHERE c.id $courseids_sql
             AND cc.userid = :userid
             AND cc.timecompleted > 0
             ORDER BY cc.timecompleted DESC",
            $params
        );
    } catch (Exception $e) {
        // If there's an error, set empty array and continue
        $completed_courses = [];
        error_log("Error fetching completed courses: " . $e->getMessage());
    }
    
    foreach ($completed_courses as $course) {
        $achievements[] = [
            'type' => 'course_completion',
            'title' => 'Course Completed: ' . $course->fullname,
            'description' => 'Successfully completed the course',
            'date_earned' => $course->timecompleted,
            'date_formatted' => userdate($course->timecompleted, '%B %d, %Y'),
            'icon' => 'fa-graduation-cap',
            'color' => 'blue',
            'course_name' => $course->fullname,
            'course_summary' => strip_tags($course->summary)
        ];
    }
    
    // Get quiz completions with high scores
    try {
        list($courseids_sql2, $params2) = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $params2['userid'] = $USER->id;
        
        $quiz_achievements = $DB->get_records_sql(
            "SELECT q.id, q.name, q.course, c.fullname as coursename, 
                    qa.sumgrades, qa.grade, qa.timemodified
             FROM {quiz} q
             JOIN {course} c ON q.course = c.id
             JOIN {quiz_attempts} qa ON q.id = qa.quiz
             WHERE q.course $courseids_sql2
             AND qa.userid = :userid
             AND qa.state = 'finished'
             AND qa.grade >= 80
             ORDER BY qa.timemodified DESC",
            $params2
        );
    } catch (Exception $e) {
        // If there's an error, set empty array and continue
        $quiz_achievements = [];
        error_log("Error fetching quiz achievements: " . $e->getMessage());
    }
    
    foreach ($quiz_achievements as $quiz) {
        $achievements[] = [
            'type' => 'quiz_excellence',
            'title' => 'Quiz Excellence: ' . $quiz->name,
            'description' => 'Scored ' . round($quiz->grade, 1) . '% on the quiz',
            'date_earned' => $quiz->timemodified,
            'date_formatted' => userdate($quiz->timemodified, '%B %d, %Y'),
            'icon' => 'fa-trophy',
            'color' => 'gold',
            'course_name' => $quiz->coursename,
            'score' => round($quiz->grade, 1)
        ];
    }
    
    // Get assignment submissions
    try {
        list($courseids_sql3, $params3) = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $params3['userid'] = $USER->id;
        
        $assignment_achievements = $DB->get_records_sql(
            "SELECT a.id, a.name, a.course, c.fullname as coursename,
                    asub.timemodified, asub.grade
             FROM {assign} a
             JOIN {course} c ON a.course = c.id
             JOIN {assign_submission} asub ON a.id = asub.assignment
             WHERE a.course $courseids_sql3
             AND asub.userid = :userid
             AND asub.status = 'submitted'
             AND asub.grade IS NOT NULL
             AND asub.grade >= 80
             ORDER BY asub.timemodified DESC",
            $params3
        );
    } catch (Exception $e) {
        // If there's an error, set empty array and continue
        $assignment_achievements = [];
        error_log("Error fetching assignment achievements: " . $e->getMessage());
    }
    
    foreach ($assignment_achievements as $assignment) {
        $achievements[] = [
            'type' => 'assignment_excellence',
            'title' => 'Assignment Excellence: ' . $assignment->name,
            'description' => 'Scored ' . round($assignment->grade, 1) . '% on the assignment',
            'date_earned' => $assignment->timemodified,
            'date_formatted' => userdate($assignment->timemodified, '%B %d, %Y'),
            'icon' => 'fa-star',
            'color' => 'green',
            'course_name' => $assignment->coursename,
            'score' => round($assignment->grade, 1)
        ];
    }
}

// Sort achievements by date
usort($achievements, function($a, $b) {
    return $b['date_earned'] - $a['date_earned'];
});

$total_achievements = count($achievements);
$recent_achievements = array_slice($achievements, 0, 5);

// Calculate statistics
$course_completions = count(array_filter($achievements, function($a) { return $a['type'] === 'course_completion'; }));
$quiz_excellence = count(array_filter($achievements, function($a) { return $a['type'] === 'quiz_excellence'; }));
$assignment_excellence = count(array_filter($achievements, function($a) { return $a['type'] === 'assignment_excellence'; }));

// Prepare template context for the Achievements page
$templatecontext = [
    'custom_achievements' => true,
    'student_name' => $USER->firstname ?: $USER->username,
    'usercohortname' => $usercohortname,
    'dashboardtype' => $dashboardtype,
    'is_middle_grade' => ($dashboardtype === 'middle'),
    'achievements' => $achievements,
    'recent_achievements' => $recent_achievements,
    'has_achievements' => !empty($achievements),
    'total_achievements' => $total_achievements,
    'course_completions' => $course_completions,
    'quiz_excellence' => $quiz_excellence,
    'assignment_excellence' => $assignment_excellence,
    
    // Page identification flags for sidebar
    'is_achievements_page' => true,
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
        'achievements' => true
    ]
];

// Render the template using Moodle's standard header/footer system
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('theme_remui_kids/achievements_page', $templatecontext);
echo $OUTPUT->footer();
