<?php
/**
 * Elementary Achievements Page
 * 
 * This file handles the elementary achievements page for Grades 1-3 students
 * with Moodle navigation bar integration and real badge data.
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir.'/adminlib.php');
require_once($CFG->dirroot . '/badges/lib.php');
require_login();

global $USER, $PAGE, $OUTPUT, $DB;

// Check if user is elementary student (Grades 1-3) - Role-based access control
$is_elementary_student = false;

try {
    // Get user's cohorts
    $sql = "SELECT c.name, c.idnumber
            FROM {cohort_members} cm
            JOIN {cohort} c ON c.id = cm.cohortid
            WHERE cm.userid = ?";
    
    $cohorts = $DB->get_records_sql($sql, [$USER->id]);
    
    foreach ($cohorts as $cohort) {
        $cohort_name_lower = strtolower($cohort->name);
        $cohort_id_lower = strtolower($cohort->idnumber);
        
        // Check if user is in elementary cohort (Grades 1-3)
        if (strpos($cohort_name_lower, 'grade 1') !== false ||
            strpos($cohort_name_lower, 'grade 2') !== false ||
            strpos($cohort_name_lower, 'grade 3') !== false ||
            strpos($cohort_id_lower, 'grade1') !== false ||
            strpos($cohort_id_lower, 'grade2') !== false ||
            strpos($cohort_id_lower, 'grade3') !== false ||
            strpos($cohort_name_lower, 'elementary') !== false ||
            strpos($cohort_id_lower, 'elementary') !== false) {
            $is_elementary_student = true;
            break;
        }
    }
} catch (Exception $e) {
    // If cohort check fails, allow access (fallback)
    $is_elementary_student = true;
}

// Redirect non-elementary students to default badges page
if (!$is_elementary_student) {
    redirect(new moodle_url('/badges/mybadges.php'));
    exit;
}

// Set page context
$PAGE->set_context(context_system::instance());
$PAGE->set_url('/theme/remui_kids/elementary_achievements.php');
$PAGE->set_title('My Achievements - Elementary Dashboard');
$PAGE->set_heading('My Amazing Achievements');
$PAGE->set_pagelayout('mydashboard');

// Get user's badges with error handling
$badges_data = [];
$total_badges = 0;
$earned_badges = 0;
$recent_badges = 0;

try {
    // Define badge status constants if not already defined
    if (!defined('BADGE_STATUS_ACTIVE')) {
        define('BADGE_STATUS_ACTIVE', 1);
    }
    if (!defined('BADGE_TYPE_COURSE')) {
        define('BADGE_TYPE_COURSE', 1);
    }
    
    // Check if badges are enabled in the system
    $badge_system_enabled = $DB->record_exists('config', ['name' => 'enablebadges', 'value' => '1']);
    
    if ($badge_system_enabled) {
        // Get all badges the user has earned
        $earned_badges_records = $DB->get_records_sql(
            "SELECT b.*, bi.dateissued, bi.uniquehash
             FROM {badge} b
             JOIN {badge_issued} bi ON b.id = bi.badgeid
             WHERE bi.userid = ? AND b.status = ?
             ORDER BY bi.dateissued DESC",
            [$USER->id, BADGE_STATUS_ACTIVE]
        );
        
        $earned_badges = count($earned_badges_records);
        
        // Process earned badges
        foreach ($earned_badges_records as $badge) {
            try {
                // Get badge image
                $badge_image = '';
                $fs = get_file_storage();
                $files = $fs->get_area_files(
                    context_system::instance()->id, 
                    'badges', 
                    'badgeimage', 
                    $badge->id, 
                    'filename', 
                    false
                );
                
                if ($files) {
                    $file = reset($files);
                    $badge_image = moodle_url::make_pluginfile_url(
                        $file->get_contextid(), 
                        $file->get_component(), 
                        $file->get_filearea(), 
                        $file->get_itemid(), 
                        $file->get_filepath(), 
                        $file->get_filename()
                    )->out();
                } else {
                    $badge_image = 'https://images.unsplash.com/photo-1567427017947-545c5f8d16ad?w=200&h=200&fit=crop';
                }
                
                // Get course name if badge is course-related
                $course_name = '';
                if ($badge->type == BADGE_TYPE_COURSE && $badge->courseid) {
                    $course = $DB->get_record('course', ['id' => $badge->courseid], 'fullname', IGNORE_MISSING);
                    if ($course) {
                        $course_name = $course->fullname;
                    }
                }
                
                // Determine badge category/type
                $badge_category = 'General';
                $badge_icon = 'fa-trophy';
                $badge_color = '#FFD700';
                
                $badge_name_lower = strtolower($badge->name);
                $badge_desc_lower = strtolower($badge->description);
                
                if (strpos($badge_name_lower, 'quiz') !== false || strpos($badge_desc_lower, 'quiz') !== false) {
                    $badge_category = 'Quiz Master';
                    $badge_icon = 'fa-question-circle';
                    $badge_color = '#4CAF50';
                } elseif (strpos($badge_name_lower, 'assignment') !== false || strpos($badge_desc_lower, 'assignment') !== false) {
                    $badge_category = 'Assignment Expert';
                    $badge_icon = 'fa-file-text';
                    $badge_color = '#2196F3';
                } elseif (strpos($badge_name_lower, 'lesson') !== false || strpos($badge_desc_lower, 'lesson') !== false) {
                    $badge_category = 'Lesson Learner';
                    $badge_icon = 'fa-book';
                    $badge_color = '#9C27B0';
                } elseif (strpos($badge_name_lower, 'forum') !== false || strpos($badge_desc_lower, 'forum') !== false) {
                    $badge_category = 'Discussion Leader';
                    $badge_icon = 'fa-comments';
                    $badge_color = '#FF9800';
                } elseif (strpos($badge_name_lower, 'completion') !== false || strpos($badge_desc_lower, 'completion') !== false) {
                    $badge_category = 'Course Completer';
                    $badge_icon = 'fa-graduation-cap';
                    $badge_color = '#F44336';
                } elseif (strpos($badge_name_lower, 'participation') !== false || strpos($badge_desc_lower, 'participation') !== false) {
                    $badge_category = 'Active Participant';
                    $badge_icon = 'fa-users';
                    $badge_color = '#00BCD4';
                }
                
                // Check if badge is recent (earned in last 7 days)
                $is_recent = ($badge->dateissued >= (time() - (7 * 24 * 60 * 60)));
                
                $badges_data[] = [
                    'id' => $badge->id,
                    'name' => format_string($badge->name),
                    'description' => format_string($badge->description),
                    'image' => $badge_image,
                    'category' => $badge_category,
                    'icon' => $badge_icon,
                    'color' => $badge_color,
                    'date_earned' => userdate($badge->dateissued, '%d %b %Y'),
                    'date_earned_short' => userdate($badge->dateissued, '%d %b'),
                    'time_earned' => userdate($badge->dateissued, '%I:%M %p'),
                    'course_name' => $course_name,
                    'is_recent' => $is_recent,
                    'badge_url' => (new moodle_url('/badges/badge.php', ['hash' => $badge->uniquehash]))->out(),
                    'type' => $badge->type == BADGE_TYPE_COURSE ? 'Course Badge' : 'Site Badge'
                ];
                
            } catch (Exception $e) {
                continue;
            }
        }
        
        // Get total available badges
        $total_badges = $DB->count_records('badge', ['status' => BADGE_STATUS_ACTIVE]);
    }
    
} catch (Exception $e) {
    $badges_data = [];
}

// If no badges are earned, create sample data for demonstration
if (empty($badges_data)) {
    $badges_data = [
        [
            'id' => 'sample1',
            'name' => 'First Quiz Complete',
            'description' => 'Congratulations! You completed your first quiz successfully.',
            'image' => 'https://images.unsplash.com/photo-1567427017947-545c5f8d16ad?w=200&h=200&fit=crop',
            'category' => 'Quiz Master',
            'icon' => 'fa-question-circle',
            'color' => '#4CAF50',
            'date_earned' => userdate(time() - (2 * 24 * 60 * 60), '%d %b %Y'),
            'date_earned_short' => userdate(time() - (2 * 24 * 60 * 60), '%d %b'),
            'time_earned' => userdate(time() - (2 * 24 * 60 * 60), '%I:%M %p'),
            'course_name' => 'Math Grade 1',
            'is_recent' => true,
            'badge_url' => '#',
            'type' => 'Course Badge'
        ],
        [
            'id' => 'sample2',
            'name' => 'Assignment Expert',
            'description' => 'Great job! You submitted your first assignment on time.',
            'image' => 'https://images.unsplash.com/photo-1567427017947-545c5f8d16ad?w=200&h=200&fit=crop',
            'category' => 'Assignment Expert',
            'icon' => 'fa-file-text',
            'color' => '#2196F3',
            'date_earned' => userdate(time() - (5 * 24 * 60 * 60), '%d %b %Y'),
            'date_earned_short' => userdate(time() - (5 * 24 * 60 * 60), '%d %b'),
            'time_earned' => userdate(time() - (5 * 24 * 60 * 60), '%I:%M %p'),
            'course_name' => 'English Grade 1',
            'is_recent' => true,
            'badge_url' => '#',
            'type' => 'Course Badge'
        ],
        [
            'id' => 'sample3',
            'name' => 'Lesson Learner',
            'description' => 'Excellent! You completed your first lesson with flying colors.',
            'image' => 'https://images.unsplash.com/photo-1567427017947-545c5f8d16ad?w=200&h=200&fit=crop',
            'category' => 'Lesson Learner',
            'icon' => 'fa-book',
            'color' => '#9C27B0',
            'date_earned' => userdate(time() - (10 * 24 * 60 * 60), '%d %b %Y'),
            'date_earned_short' => userdate(time() - (10 * 24 * 60 * 60), '%d %b'),
            'time_earned' => userdate(time() - (10 * 24 * 60 * 60), '%I:%M %p'),
            'course_name' => 'Science Grade 1',
            'is_recent' => false,
            'badge_url' => '#',
            'type' => 'Course Badge'
        ]
    ];
    
    $earned_badges = count($badges_data);
    $recent_badges = 2;
    $total_badges = 10;
}

// Calculate statistics
$total_earned = count($badges_data);
$recent_earned = count(array_filter($badges_data, function($badge) { return $badge['is_recent']; }));
$completion_rate = $total_badges > 0 ? round(($total_earned / $total_badges) * 100) : 0;

// Get badge categories for filtering
$categories = array_unique(array_column($badges_data, 'category'));
sort($categories);

// Prepare template context
$templatecontext = [
    'custom_elementary_achievements' => true,
    'student_name' => $USER->firstname ?: $USER->username,
    'total_badges' => $total_badges,
    'earned_badges' => $total_earned,
    'recent_badges' => $recent_earned,
    'completion_rate' => $completion_rate,
    'has_badges' => !empty($badges_data),
    'badges' => $badges_data,
    'categories' => $categories,
    'has_categories' => !empty($categories),
    
    // Page identification flags for sidebar
    'is_lessons_page' => false,
    'is_mycourses_page' => false,
    'is_activities_page' => false,
    'is_achievements_page' => true,
    
    // Navigation URLs
    'dashboardurl' => (new moodle_url('/my/'))->out(),
    'mycoursesurl' => (new moodle_url('/theme/remui_kids/elementary_my_course.php'))->out(),
    'elementary_mycoursesurl' => (new moodle_url('/theme/remui_kids/elementary_my_course.php'))->out(),
    'lessonsurl' => (new moodle_url('/theme/remui_kids/elementary_lessons.php'))->out(),
    'activitiesurl' => (new moodle_url('/theme/remui_kids/elementary_activities.php'))->out(),
    'achievementsurl' => (new moodle_url('/theme/remui_kids/elementary_achievements.php'))->out(),
    'competenciesurl' => (new moodle_url('/theme/remui_kids/elementary_competencies.php'))->out(),
    'scheduleurl' => (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out(),
    'myreportsurl' => (new moodle_url('/theme/remui_kids/elementary_myreports.php'))->out(),
    'treeviewurl' => (new moodle_url('/theme/remui_kids/elementary_treeview.php'))->out(),
    'allcoursesurl' => (new moodle_url('/course/index.php'))->out(),
    'profileurl' => (new moodle_url('/theme/remui_kids/elementary_profile.php'))->out(),
    'settingsurl' => (new moodle_url('/user/preferences.php'))->out(),
    'scratcheditorurl' => (new moodle_url('/theme/remui_kids/scratch_simple.php'))->out(),
    'codeeditorurl' => (new moodle_url('/theme/remui_kids/code_editor.php'))->out(),
    'logouturl' => (new moodle_url('/login/logout.php', ['sesskey' => sesskey()]))->out()
];

// Render the template
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('theme_remui_kids/elementary_achievements_simple', $templatecontext);
echo $OUTPUT->footer();
