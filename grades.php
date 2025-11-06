<?php
/**
 * Grades Page - Student Grades and Performance
 * Displays student grades, performance metrics, and academic progress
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
$PAGE->set_url('/theme/remui_kids/grades.php');
$PAGE->set_pagelayout('base');
$PAGE->set_title('My Grades', false);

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

// Get grades data
$grades_data = [];
$total_courses = count($courses);
$completed_courses = 0;
$average_grade = 0;
$grade_sum = 0;
$grade_count = 0;

if (!empty($courseids)) {
    try {
        // Get course grades
        list($courseids_sql, $params) = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $params['userid'] = $USER->id;
        
        $course_grades = $DB->get_records_sql(
            "SELECT c.id, c.fullname, c.shortname, c.summary,
                    cc.timecompleted, cc.grade as course_grade
             FROM {course} c
             LEFT JOIN {course_completions} cc ON c.id = cc.course AND cc.userid = :userid
             WHERE c.id $courseids_sql
             ORDER BY c.fullname ASC",
            $params
        );
    } catch (Exception $e) {
        // If there's an error, set empty array and continue
        $course_grades = [];
        error_log("Error fetching course grades: " . $e->getMessage());
    }
    
    foreach ($course_grades as $course) {
        $course_grade_data = [
            'course_id' => $course->id,
            'course_name' => $course->fullname,
            'course_shortname' => $course->shortname,
            'course_summary' => strip_tags($course->summary),
            'is_completed' => !empty($course->timecompleted),
            'completion_date' => $course->timecompleted,
            'course_grade' => $course->course_grade,
            'assignments' => [],
            'quizzes' => [],
            'overall_grade' => 0
        ];
        
        // Get assignment grades
        try {
            $assignments = $DB->get_records_sql(
                "SELECT a.id, a.name, a.duedate, asub.grade, asub.timemodified,
                        g.finalgrade, g.rawgrade
                 FROM {assign} a
                 JOIN {course_modules} cm ON cm.instance = a.id
                 JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
                 LEFT JOIN {assign_submission} asub ON a.id = asub.assignment AND asub.userid = ?
                 LEFT JOIN {grade_grades} g ON g.itemid = cm.id AND g.userid = ?
                 WHERE a.course = ?
                 AND cm.visible = 1
                 AND cm.deletioninprogress = 0
                 ORDER BY a.duedate ASC",
                [$USER->id, $USER->id, $course->id]
            );
        } catch (Exception $e) {
            // If there's an error, set empty array and continue
            $assignments = [];
            error_log("Error fetching assignment grades for course {$course->id}: " . $e->getMessage());
        }
        
        foreach ($assignments as $assignment) {
            $grade = $assignment->finalgrade ?: $assignment->grade;
            if ($grade !== null) {
                $course_grade_data['assignments'][] = [
                    'id' => $assignment->id,
                    'name' => $assignment->name,
                    'grade' => round($grade, 1),
                    'date' => $assignment->timemodified,
                    'date_formatted' => userdate($assignment->timemodified, '%B %d, %Y'),
                    'type' => 'assignment'
                ];
                $grade_sum += $grade;
                $grade_count++;
            }
        }
        
        // Get quiz grades
        try {
            $quizzes = $DB->get_records_sql(
                "SELECT q.id, q.name, q.timeclose, qa.grade, qa.timemodified,
                        g.finalgrade, g.rawgrade
                 FROM {quiz} q
                 JOIN {course_modules} cm ON cm.instance = q.id
                 JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                 LEFT JOIN {quiz_attempts} qa ON q.id = qa.quiz AND qa.userid = ? AND qa.state = 'finished'
                 LEFT JOIN {grade_grades} g ON g.itemid = cm.id AND g.userid = ?
                 WHERE q.course = ?
                 AND cm.visible = 1
                 AND cm.deletioninprogress = 0
                 ORDER BY q.timeclose ASC",
                [$USER->id, $USER->id, $course->id]
            );
        } catch (Exception $e) {
            // If there's an error, set empty array and continue
            $quizzes = [];
            error_log("Error fetching quiz grades for course {$course->id}: " . $e->getMessage());
        }
        
        foreach ($quizzes as $quiz) {
            $grade = $quiz->finalgrade ?: $quiz->grade;
            if ($grade !== null) {
                $course_grade_data['quizzes'][] = [
                    'id' => $quiz->id,
                    'name' => $quiz->name,
                    'grade' => round($grade, 1),
                    'date' => $quiz->timemodified,
                    'date_formatted' => userdate($quiz->timemodified, '%B %d, %Y'),
                    'type' => 'quiz'
                ];
                $grade_sum += $grade;
                $grade_count++;
            }
        }
        
        // Calculate overall course grade
        $all_grades = array_merge($course_grade_data['assignments'], $course_grade_data['quizzes']);
        if (!empty($all_grades)) {
            $course_grade_data['overall_grade'] = round(array_sum(array_column($all_grades, 'grade')) / count($all_grades), 1);
        }
        
        if ($course_grade_data['is_completed']) {
            $completed_courses++;
        }
        
        $grades_data[] = $course_grade_data;
    }
}

$average_grade = $grade_count > 0 ? round($grade_sum / $grade_count, 1) : 0;

// Calculate grade distribution
$grade_distribution = [
    'A' => 0, // 90-100
    'B' => 0, // 80-89
    'C' => 0, // 70-79
    'D' => 0, // 60-69
    'F' => 0  // 0-59
];

foreach ($grades_data as $course) {
    $all_grades = array_merge($course['assignments'], $course['quizzes']);
    foreach ($all_grades as $grade_item) {
        $grade = $grade_item['grade'];
        if ($grade >= 90) $grade_distribution['A']++;
        elseif ($grade >= 80) $grade_distribution['B']++;
        elseif ($grade >= 70) $grade_distribution['C']++;
        elseif ($grade >= 60) $grade_distribution['D']++;
        else $grade_distribution['F']++;
    }
}

// Prepare template context for the Grades page
$templatecontext = [
    'custom_grades' => true,
    'student_name' => $USER->firstname ?: $USER->username,
    'usercohortname' => $usercohortname,
    'dashboardtype' => $dashboardtype,
    'is_middle_grade' => ($dashboardtype === 'middle'),
    'grades_data' => $grades_data,
    'has_grades' => !empty($grades_data),
    'total_courses' => $total_courses,
    'completed_courses' => $completed_courses,
    'average_grade' => $average_grade,
    'grade_distribution' => $grade_distribution,
    
    // Page identification flags for sidebar
    'is_grades_page' => true,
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
        'grades' => true
    ]
];

// Render the template using Moodle's standard header/footer system
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('theme_remui_kids/grades_page', $templatecontext);
echo $OUTPUT->footer();
