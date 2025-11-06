<?php
/**
 * Elementary My Course Page
 * 
 * This file handles the elementary my course page for Grades 1-3 students
 * with Moodle navigation bar integration and enhanced course data.
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir.'/adminlib.php');
require_once(__DIR__ . '/lib.php');
require_login();

global $USER, $PAGE, $OUTPUT, $DB;

// Set page context
$PAGE->set_context(context_system::instance());
$PAGE->set_url('/theme/remui_kids/elementary_my_course.php');
$PAGE->set_title('My Courses - Elementary Dashboard');
$PAGE->set_heading('My Amazing Courses');
$PAGE->set_pagelayout('mydashboard');

// Check if user is elementary student (Grades 1-3) - simplified check
try {
    $user_cohorts = $DB->get_records_sql(
        "SELECT c.id, c.name, c.idnumber 
         FROM {cohort} c
         JOIN {cohort_members} cm ON c.id = cm.cohortid
         WHERE cm.userid = ? AND (c.idnumber LIKE ? OR c.idnumber LIKE ? OR c.idnumber LIKE ? OR c.idnumber LIKE ?)",
        [$USER->id, 'grade1%', 'grade2%', 'grade3%', 'elementary%']
    );
} catch (Exception $e) {
    // If cohort check fails, just set empty array and continue
    $user_cohorts = [];
}

// For now, allow all logged-in users to access this page
// You can uncomment the redirect below if you want to restrict access
/*
if (empty($user_cohorts)) {
    // Redirect to regular dashboard if not elementary student
    redirect(new moodle_url('/my/'));
}
*/

// Get user's courses with error handling
try {
    $courses = enrol_get_users_courses($USER->id, true, ['id', 'fullname', 'shortname', 'summary', 'startdate', 'enddate', 'category']);
} catch (Exception $e) {
    // If course retrieval fails, set empty array
    $courses = [];
}

$course_data = [];

foreach ($courses as $course) {
    try {
        $coursecontext = context_course::instance($course->id);
        
        // Get category name first
        $category = $DB->get_record('course_categories', ['id' => $course->category]);
        $categoryname = $category ? $category->name : 'General';
        
        // Get course image - Compatible with all Moodle versions
        $courseimage = '';
        $fs = get_file_storage();
        
        try {
            // Method 1: Get course overview files (standard location for course images)
            $files = $fs->get_area_files($coursecontext->id, 'course', 'overviewfiles', 0, 'timemodified DESC', false);
            
            if (!empty($files)) {
                foreach ($files as $file) {
                    // Skip directories
                    if ($file->is_directory()) {
                        continue;
                    }
                    
                    // Check if it's an image file
                    $mimetype = $file->get_mimetype();
                    if (strpos($mimetype, 'image/') === 0) {
                        $courseimage = moodle_url::make_pluginfile_url(
                            $file->get_contextid(),
                            $file->get_component(),
                            $file->get_filearea(),
                            null,
                            $file->get_filepath(),
                            $file->get_filename()
                        )->out();
                        
                        error_log("Course {$course->id} ({$course->fullname}) - Image found: {$courseimage}");
                        break; // Use first image found
                    }
                }
            }
            
            // Method 2: Try course summary files if no overview image
            if (empty($courseimage)) {
                $summaryfiles = $fs->get_area_files($coursecontext->id, 'course', 'summary', 0, 'timemodified DESC', false);
                
                foreach ($summaryfiles as $file) {
                    if ($file->is_directory()) {
                        continue;
                    }
                    
                    $mimetype = $file->get_mimetype();
                    if (strpos($mimetype, 'image/') === 0) {
                        $courseimage = moodle_url::make_pluginfile_url(
                            $file->get_contextid(),
                            $file->get_component(),
                            $file->get_filearea(),
                            $file->get_itemid(),
                            $file->get_filepath(),
                            $file->get_filename()
                        )->out();
                        
                        error_log("Course {$course->id} ({$course->fullname}) - Image from summary: {$courseimage}");
                        break;
                    }
                }
            }
            
            // Method 3: Check course->overviewfiles property (some Moodle versions)
            if (empty($courseimage) && isset($course->overviewfiles) && !empty($course->overviewfiles)) {
                error_log("Course {$course->id} - Trying overviewfiles property");
                $courseimage = reset($course->overviewfiles);
            }
            
            // Final check
            if (empty($courseimage)) {
                error_log("Course {$course->id} ({$course->fullname}) - NO IMAGE FOUND - Will show placeholder");
            }
            
        } catch (Exception $e) {
            error_log("Course {$course->id} - Image fetch error: " . $e->getMessage());
            $courseimage = ''; // Ensure it's empty on error
        }
    } catch (Exception $e) {
        // If course processing fails, skip this course
        continue;
    }
    
    // Determine grade level from category or course name
    $grade_level = 'Grade 1';
    if (stripos($categoryname, 'grade 2') !== false || stripos($course->fullname, 'grade 2') !== false) {
        $grade_level = 'Grade 2';
    } elseif (stripos($categoryname, 'grade 3') !== false || stripos($course->fullname, 'grade 3') !== false) {
        $grade_level = 'Grade 3';
    }
    
    // Calculate course progress
    try {
        $progress = \core_completion\progress::get_course_progress_percentage($course, $USER->id);
        $progress_percentage = round($progress);
    } catch (Exception $e) {
        $progress_percentage = 0;
    }
    
    // Get course sections and activities (for both cards and tree view)
    $lessons = [];
    $total_sections = 0;
    $completed_sections = 0;
    $total_activities = 0;
    $completed_activities = 0;
    
    try {
        require_once($CFG->dirroot . '/lib/completionlib.php');
        $completion = new completion_info($course);
        $modinfo = get_fast_modinfo($course);
        $sections = $modinfo->get_section_info_all();
        
        $lessonnumber = 1;
        foreach ($sections as $sectionnum => $section) {
            if ($sectionnum == 0) continue; // Skip section 0
            
            $sectionname = $section->name ?: "Lesson " . $lessonnumber;
            $sectionactivities = [];
            $activitycount = 0;
            $section_completed_count = 0;
            
            // Get activities in this section
            if (!empty($section->sequence)) {
                $sequencemodids = explode(',', $section->sequence);
                foreach ($sequencemodids as $modid) {
                    $cm = $modinfo->get_cm($modid);
                    if ($cm->uservisible) {
                        $completiondata = $completion->get_data($cm, false, $USER->id);
                        $iscompleted = $completiondata->completionstate == COMPLETION_COMPLETE;
                        
                        if ($iscompleted) {
                            $section_completed_count++;
                            $completed_activities++;
                        }
                        $activitycount++;
                        $total_activities++;
                        
                        // Get estimated time for activity
                        $estimatedtime = theme_remui_kids_get_activity_estimated_time($cm->modname);
                        
                        $sectionactivities[] = [
                            'activity_number' => $activitycount,
                            'id' => $cm->id,
                            'name' => $cm->name,
                            'type' => $cm->modname,
                            'duration' => $estimatedtime,
                            'points' => 100,
                            'icon' => theme_remui_kids_get_activity_icon($cm->modname),
                            'url' => $cm->url ? $cm->url->out() : '',
                            'completed' => $iscompleted
                        ];
                    }
                }
            }
            
            if ($activitycount > 0) {
                $sectionprogress = round(($section_completed_count / $activitycount) * 100);
                $total_sections++;
                
                if ($section_completed_count == $activitycount) {
                    $completed_sections++;
                }
                
                $lessons[] = [
                    'id' => $sectionnum,
                    'name' => $sectionname,
                    'activity_count' => $activitycount,
                    'progress_percentage' => $sectionprogress,
                    'has_activities' => !empty($sectionactivities),
                    'activities' => $sectionactivities,
                    'url' => (new moodle_url('/course/view.php', ['id' => $course->id, 'section' => $sectionnum]))->out()
                ];
            }
            
            $lessonnumber++;
        }
    } catch (Exception $e) {
        $lessons = [];
    }
    
    // Determine course status
    $completed = $progress_percentage >= 100;
    $in_progress = $progress_percentage > 0 && $progress_percentage < 100;
    $not_started = $progress_percentage == 0;
    
    // Debug: Log final course image value before adding to array
    error_log("ADDING TO ARRAY - Course {$course->id} ({$course->fullname}) - Image: " . ($courseimage ?: 'EMPTY/NULL'));
    
    $course_data[] = [
        'id' => $course->id,
        'fullname' => $course->fullname,
        'shortname' => $course->shortname,
        'summary' => $course->summary,
        'courseimage' => $courseimage,
        'categoryname' => $categoryname,
        'grade_level' => $grade_level,
        'progress_percentage' => $progress_percentage,
        'completed_sections' => $completed_sections,
        'total_sections' => $total_sections,
        'completed_activities' => $completed_activities,
        'total_activities' => $total_activities,
        'completed' => $completed,
        'in_progress' => $in_progress,
        'not_started' => $not_started,
        'courseurl' => new moodle_url('/course/view.php', ['id' => $course->id]),
        // Tree view data
        'has_lessons' => !empty($lessons),
        'lessons' => $lessons
    ];
}

// Calculate overall statistics
$total_courses = count($course_data);
$completed_courses = count(array_filter($course_data, function($course) { return $course['completed']; }));
$in_progress_courses = count(array_filter($course_data, function($course) { return $course['in_progress']; }));
$overall_progress = $total_courses > 0 ? round(array_sum(array_column($course_data, 'progress_percentage')) / $total_courses) : 0;

// Debug: Log all courses and their images
error_log("====== TEMPLATE CONTEXT DEBUG ======");
error_log("Total courses: " . $total_courses);
foreach ($course_data as $idx => $cdata) {
    error_log("Course #{$idx}: {$cdata['fullname']} - Image: " . ($cdata['courseimage'] ?: 'NO IMAGE'));
}
error_log("====================================");

// Prepare template context
$templatecontext = [
    'custom_elementary_courses' => true,
    'student_name' => $USER->firstname ?: $USER->username,
    'total_courses' => $total_courses,
    'completed_courses' => $completed_courses,
    'in_progress_courses' => $in_progress_courses,
    'overall_progress' => $overall_progress,
    'has_courses' => !empty($course_data),
    'courses' => $course_data,
    'show_view_all_button' => $total_courses > 6,
    
    // Page identification flags for sidebar
    'is_lessons_page' => false,
    'is_mycourses_page' => true,
    'is_activities_page' => false,
    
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
echo $OUTPUT->render_from_template('theme_remui_kids/elementary_my_course_clean', $templatecontext);
echo $OUTPUT->footer();
