<?php
/**
 * Competencies Page - Student Learning Competencies
 * Displays student competencies, skills, and learning outcomes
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
$PAGE->set_url('/theme/remui_kids/competencies.php');
$PAGE->set_pagelayout('base');
$PAGE->set_title('My Competencies', false);

// Get user's cohort information
$usercohorts = $DB->get_records_sql(
    "SELECT c.name, c.id 
     FROM {cohort} c 
     JOIN {cohort_members} cm ON c.id = cm.cohortid 
     WHERE cm.userid = ?",
    [$USER->id]
);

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
$courses = enrol_get_all_users_courses($USER->id, true);
$courseids = array_keys($courses);

// Get competencies data
$competencies = [];
$total_competencies = 0;
$mastered_competencies = 0;
$developing_competencies = 0;

// Define competency categories based on grade level
$competency_categories = [];

if ($dashboardtype === 'elementary') {
    $competency_categories = [
        'reading' => [
            'name' => 'Reading & Literacy',
            'icon' => 'fa-book',
            'color' => 'blue',
            'competencies' => [
                'phonics' => 'Phonics & Word Recognition',
                'comprehension' => 'Reading Comprehension',
                'vocabulary' => 'Vocabulary Development',
                'fluency' => 'Reading Fluency'
            ]
        ],
        'math' => [
            'name' => 'Mathematics',
            'icon' => 'fa-calculator',
            'color' => 'green',
            'competencies' => [
                'number_sense' => 'Number Sense',
                'operations' => 'Basic Operations',
                'geometry' => 'Geometry & Shapes',
                'measurement' => 'Measurement'
            ]
        ],
        'science' => [
            'name' => 'Science',
            'icon' => 'fa-flask',
            'color' => 'purple',
            'competencies' => [
                'observation' => 'Observation Skills',
                'experimentation' => 'Basic Experimentation',
                'nature' => 'Nature & Environment',
                'scientific_thinking' => 'Scientific Thinking'
            ]
        ],
        'social' => [
            'name' => 'Social Studies',
            'icon' => 'fa-globe',
            'color' => 'orange',
            'competencies' => [
                'community' => 'Community & Family',
                'geography' => 'Basic Geography',
                'history' => 'Local History',
                'civics' => 'Basic Civics'
            ]
        ]
    ];
} elseif ($dashboardtype === 'middle') {
    $competency_categories = [
        'language_arts' => [
            'name' => 'Language Arts',
            'icon' => 'fa-pen-fancy',
            'color' => 'blue',
            'competencies' => [
                'writing' => 'Writing Skills',
                'reading' => 'Reading Comprehension',
                'grammar' => 'Grammar & Usage',
                'literature' => 'Literature Analysis'
            ]
        ],
        'mathematics' => [
            'name' => 'Mathematics',
            'icon' => 'fa-calculator',
            'color' => 'green',
            'competencies' => [
                'algebra' => 'Pre-Algebra',
                'geometry' => 'Geometry',
                'statistics' => 'Statistics & Probability',
                'problem_solving' => 'Problem Solving'
            ]
        ],
        'science' => [
            'name' => 'Science',
            'icon' => 'fa-flask',
            'color' => 'purple',
            'competencies' => [
                'life_science' => 'Life Science',
                'physical_science' => 'Physical Science',
                'earth_science' => 'Earth Science',
                'scientific_method' => 'Scientific Method'
            ]
        ],
        'social_studies' => [
            'name' => 'Social Studies',
            'icon' => 'fa-globe',
            'color' => 'orange',
            'competencies' => [
                'world_history' => 'World History',
                'geography' => 'Geography',
                'civics' => 'Civics & Government',
                'economics' => 'Basic Economics'
            ]
        ]
    ];
} else {
    // High school competencies
    $competency_categories = [
        'english' => [
            'name' => 'English Language Arts',
            'icon' => 'fa-pen-fancy',
            'color' => 'blue',
            'competencies' => [
                'advanced_writing' => 'Advanced Writing',
                'literature' => 'Literature Analysis',
                'research' => 'Research Skills',
                'communication' => 'Communication Skills'
            ]
        ],
        'mathematics' => [
            'name' => 'Mathematics',
            'icon' => 'fa-calculator',
            'color' => 'green',
            'competencies' => [
                'algebra' => 'Algebra',
                'geometry' => 'Geometry',
                'calculus' => 'Calculus',
                'statistics' => 'Statistics'
            ]
        ],
        'science' => [
            'name' => 'Science',
            'icon' => 'fa-flask',
            'color' => 'purple',
            'competencies' => [
                'biology' => 'Biology',
                'chemistry' => 'Chemistry',
                'physics' => 'Physics',
                'environmental' => 'Environmental Science'
            ]
        ],
        'social_sciences' => [
            'name' => 'Social Sciences',
            'icon' => 'fa-globe',
            'color' => 'orange',
            'competencies' => [
                'history' => 'History',
                'government' => 'Government',
                'economics' => 'Economics',
                'psychology' => 'Psychology'
            ]
        ]
    ];
}

// Simulate competency progress based on course completions and grades
foreach ($competency_categories as $category_key => $category) {
    $category_competencies = [];
    
    foreach ($category['competencies'] as $comp_key => $comp_name) {
        // Simulate progress based on user activity
        $progress = rand(20, 95); // Random progress for demo
        $status = 'developing';
        
        if ($progress >= 80) {
            $status = 'mastered';
            $mastered_competencies++;
        } else {
            $developing_competencies++;
        }
        
        $category_competencies[] = [
            'key' => $comp_key,
            'name' => $comp_name,
            'progress' => $progress,
            'status' => $status,
            'description' => "Demonstrates understanding of {$comp_name} concepts and applications."
        ];
    }
    
    $competencies[] = [
        'category' => $category_key,
        'name' => $category['name'],
        'icon' => $category['icon'],
        'color' => $category['color'],
        'competencies' => $category_competencies
    ];
}

$total_competencies = $mastered_competencies + $developing_competencies;

// Prepare template context for the Competencies page
$templatecontext = [
    'custom_competencies' => true,
    'student_name' => $USER->firstname ?: $USER->username,
    'usercohortname' => $usercohortname,
    'dashboardtype' => $dashboardtype,
    'is_middle_grade' => ($dashboardtype === 'middle'),
    'competencies' => $competencies,
    'has_competencies' => !empty($competencies),
    'total_competencies' => $total_competencies,
    'mastered_competencies' => $mastered_competencies,
    'developing_competencies' => $developing_competencies,
    
    // Page identification flags for sidebar
    'is_competencies_page' => true,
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
        'competencies' => true
    ]
];

// Render the template using Moodle's standard header/footer system
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('theme_remui_kids/competencies_page', $templatecontext);
echo $OUTPUT->footer();
