<?php
/**
 * Lesson Modules Page for Elementary Students
 * Shows modules within a specific lesson
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/completionlib.php');

// Require login
require_login();

// Get parameters
$courseid = required_param('courseid', PARAM_INT);
$lessonid = required_param('lessonid', PARAM_INT);

// Get course and lesson details
$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
$lesson = $DB->get_record('course_sections', ['id' => $lessonid], '*', MUST_EXIST);

// For elementary students, allow viewing modules without strict enrollment checks
// This allows students to view lesson modules even if not enrolled in the specific course
$context = context_course::instance($course->id);

// Check if user is logged in (basic check)
if (!isloggedin()) {
    echo "<h1>Access Denied</h1>";
    echo "<p>You must be logged in to view this content.</p>";
    echo "<p><a href='" . $CFG->wwwroot . "/login/'>Login</a></p>";
    exit;
}

// Set up page
$PAGE->set_url('/theme/remui_kids/lesson_modules.php', ['courseid' => $courseid, 'lessonid' => $lessonid]);
$PAGE->set_title($lesson->name . ' - Modules');
$PAGE->set_heading($lesson->name . ' - Modules');
$PAGE->set_pagelayout('base');

// Get user cohort for dashboard type
$usercohorts = $DB->get_records_sql(
    "SELECT c.* FROM {cohort} c 
     JOIN {cohort_members} cm ON c.id = cm.cohortid 
     WHERE cm.userid = ?", 
    [$USER->id]
);

$dashboardtype = 'elementary';
$usercohortname = '';
$usercohortid = 0;

if (!empty($usercohorts)) {
    $cohort = reset($usercohorts);
    $usercohortname = $cohort->name;
    $usercohortid = $cohort->id;
    
    if (stripos($usercohortname, 'elementary') !== false || 
        stripos($usercohortname, 'grade 1') !== false || 
        stripos($usercohortname, 'grade 2') !== false || 
        stripos($usercohortname, 'grade 3') !== false) {
        $dashboardtype = 'elementary';
    }
}

// Get course category for grade level
$category = $DB->get_record('course_categories', ['id' => $course->category]);
$categoryname = $category ? $category->name : '';

$grade_level = 'Grade 1';
if (stripos($categoryname, 'grade 2') !== false || stripos($course->fullname, 'grade 2') !== false) {
    $grade_level = 'Grade 2';
} elseif (stripos($categoryname, 'grade 3') !== false || stripos($course->fullname, 'grade 3') !== false) {
    $grade_level = 'Grade 3';
}

// Get course image
$courseimage = '';
$fs = get_file_storage();
$coursecontext = context_course::instance($course->id);

// Method 1: Try course overview files
$files = $fs->get_area_files($coursecontext->id, 'course', 'overviewfiles', 0, 'filename', false);
if ($files) {
    $file = reset($files);
    $courseimage = moodle_url::make_pluginfile_url($file->get_contextid(), $file->get_component(), $file->get_filearea(), $file->get_itemid(), $file->get_filepath(), $file->get_filename())->out();
}

// Method 2: Try course summary files if overview files not found
if (empty($courseimage)) {
    $files = $fs->get_area_files($coursecontext->id, 'course', 'summary', 0, 'filename', false);
    if ($files) {
        $file = reset($files);
        $courseimage = moodle_url::make_pluginfile_url($file->get_contextid(), $file->get_component(), $file->get_filearea(), $file->get_itemid(), $file->get_filepath(), $file->get_filename())->out();
    }
}

// Method 3: Try course image field
if (empty($courseimage) && !empty($course->courseimage)) {
    $courseimage = $course->courseimage;
}

// Method 4: Use default images based on course name/category
if (empty($courseimage)) {
    $course_name_lower = strtolower($course->fullname);
    $category_lower = strtolower($categoryname);
    
    if (strpos($course_name_lower, 'math') !== false || strpos($category_lower, 'math') !== false) {
        $courseimage = 'https://images.unsplash.com/photo-1635070041078-e363dbe005cb?w=400&h=300&fit=crop';
    } elseif (strpos($course_name_lower, 'science') !== false || strpos($category_lower, 'science') !== false) {
        $courseimage = 'https://images.unsplash.com/photo-1532094349884-543bc11b234d?w=400&h=300&fit=crop';
    } elseif (strpos($course_name_lower, 'english') !== false || strpos($category_lower, 'english') !== false) {
        $courseimage = 'https://images.unsplash.com/photo-1481627834876-b7833e8f5570?w=400&h=300&fit=crop';
    } elseif (strpos($course_name_lower, 'art') !== false || strpos($category_lower, 'art') !== false) {
        $courseimage = 'https://images.unsplash.com/photo-1541961017774-22349e4a1262?w=400&h=300&fit=crop';
    } elseif (strpos($course_name_lower, 'music') !== false || strpos($category_lower, 'music') !== false) {
        $courseimage = 'https://images.unsplash.com/photo-1493225457124-a3eb161ffa5f?w=400&h=300&fit=crop';
    } else {
        $courseimage = 'https://images.unsplash.com/photo-1503676260728-1c00da094a0b?w=400&h=300&fit=crop';
    }
}

// Get only modules from the specific lesson that was clicked
$modules = [];
$total_modules = 0;
$completed_modules = 0;

try {
    // Use Moodle's standard method to get course modules info
    $modinfo = get_fast_modinfo($course);
    
    // Get completion info for progress tracking
    $completion = new completion_info($course);
    
    // Get all course modules/activities
    $all_activities = $modinfo->get_cms();
    
    // Filter activities that belong ONLY to the specific lesson/section that was clicked
    foreach ($all_activities as $cm) {
        // Skip if activity is not visible to user
        if (!$cm->uservisible) {
            continue;
        }
        
        // Skip if activity is in section 0 (general section)
        if ($cm->sectionnum == 0) {
            continue;
        }
        
        // ONLY show activities from the specific lesson/section that was clicked
        if ($cm->sectionnum != $lesson->section) {
            continue; // Skip activities from other lessons/sections
        }
        
        // Get activity completion status
        $is_completed = false;
        if ($completion->is_enabled($cm)) {
            $completiondata = $completion->get_data($cm, false, $USER->id);
            if ($completiondata->completionstate == COMPLETION_COMPLETE || 
                $completiondata->completionstate == COMPLETION_COMPLETE_PASS) {
                $is_completed = true;
            }
        }
        
        // Create module name from activity name
        $module_name = $cm->name;
        if (empty($module_name)) {
            $module_name = ucfirst($cm->modname) . " Activity";
        }
        
        // Get activity description/summary
        $module_summary = '';
        if (!empty($cm->content)) {
            $module_summary = strip_tags($cm->content);
        } else {
            $module_summary = "Complete this {$cm->modname} activity to continue your learning journey!";
        }
        
        // Create module data
        $modules[] = [
            'id' => $cm->id,
            'name' => $module_name,
            'summary' => $module_summary,
            'section' => $cm->sectionnum,
            'total_activities' => 1, // Each module represents one activity
            'completed_activities' => $is_completed ? 1 : 0,
            'progress_percentage' => $is_completed ? 100 : 0,
            'activity_type' => $cm->modname,
            'url' => $cm->url
        ];
        
        $total_modules++;
        if ($is_completed) {
            $completed_modules++;
        }
    }
} catch (Exception $e) {
    // Log error and continue with empty modules
    error_log("Error fetching lesson-specific modules only: " . $e->getMessage());
}

// Calculate overall progress
$overall_progress = $total_modules > 0 ? round(($completed_modules / $total_modules) * 100) : 0;

// Prepare template context
$templatecontext = [
    'custom_lesson_modules' => true,
    'dashboard_type' => $dashboardtype,
    'user_cohort_name' => $usercohortname,
    'user_cohort_id' => $usercohortid,
    'student_name' => $USER->firstname,
    'student_fullname' => fullname($USER),
    
    // Lesson data
    'lesson_id' => $lesson->id,
    'lesson_name' => $lesson->name ?: "Lesson {$lesson->section}",
    'lesson_summary' => $lesson->summary ? strip_tags($lesson->summary) : 'Explore this lesson to learn new concepts.',
    'lesson_section' => $lesson->section,
    'overall_progress' => $overall_progress,
    'total_modules' => $total_modules,
    'completed_modules' => $completed_modules,
    'has_modules' => !empty($modules),
    'modules' => $modules,
    
    // Course data
    'course_id' => $course->id,
    'course_name' => $course->fullname,
    'course_shortname' => $course->shortname,
    'course_image' => $courseimage,
    'category_name' => $categoryname,
    'grade_level' => $grade_level,
    
    // URLs for navigation
    'dashboardurl' => (new moodle_url('/my/'))->out(),
    'elementary_mycoursesurl' => (new moodle_url('/theme/remui_kids/elementary_my_course.php'))->out(),
    'mycoursesurl' => (new moodle_url('/theme/remui_kids/elementary_my_course.php'))->out(),
    'lessonsurl' => (new moodle_url('/theme/remui_kids/elementary_lessons.php'))->out(),
    'activitiesurl' => (new moodle_url('/theme/remui_kids/elementary_activities.php'))->out(),
    'achievementsurl' => (new moodle_url('/badges/mybadges.php'))->out(),
    'competenciesurl' => (new moodle_url('/theme/remui_kids/elementary_competencies.php'))->out(),
    'scheduleurl' => (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out(),
    'treeviewurl' => (new moodle_url('/theme/remui_kids/elementary_treeview.php'))->out(),
    'allcoursesurl' => (new moodle_url('/course/index.php'))->out(),
    'profileurl' => (new moodle_url('/user/profile.php', ['id' => $USER->id]))->out(),
    'settingsurl' => (new moodle_url('/user/preferences.php'))->out(),
    'scratcheditorurl' => (new moodle_url('/theme/remui_kids/scratch_simple.php'))->out(),
    'codeeditorurl' => (new moodle_url('/theme/remui_kids/code_editor.php'))->out(),
    'logouturl' => (new moodle_url('/login/logout.php', ['sesskey' => sesskey()]))->out(),
    
    // Page identification
    'is_lessons_page' => true,
    'is_mycourses_page' => false,
    'is_activities_page' => false,
    'is_treeview_active' => false,
    
    // Cache busting
    'cache_bust' => time() . '-specific-lesson-modules-only'
];

// Render the template
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('theme_remui_kids/lesson_modules_page', $templatecontext);
echo $OUTPUT->footer();
