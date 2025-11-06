<?php
/**
 * Elementary Lessons Page
 * 
 * This file handles the elementary lessons page for Grades 1-3 students
 * with Moodle navigation bar integration and enhanced lesson data.
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir.'/adminlib.php');
require_login();

global $USER, $PAGE, $OUTPUT, $DB;

// Set page context
$PAGE->set_context(context_system::instance());
$PAGE->set_url('/theme/remui_kids/elementary_lessons.php');
$PAGE->set_title('My Lessons - Elementary Dashboard');
$PAGE->set_heading('My Amazing Lessons');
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

// Get user's course sections (lessons) with error handling
$lessons_data = [];

try {
    $courses = enrol_get_users_courses($USER->id, true, ['id', 'fullname', 'shortname', 'summary', 'startdate', 'enddate', 'category']);
} catch (Exception $e) {
    $courses = [];
}

foreach ($courses as $course) {
    try {
        $coursecontext = context_course::instance($course->id);
        
        // PERFORMANCE: Get course-level data ONCE per course (not per section)
        // Get category name
        $category = $DB->get_record('course_categories', ['id' => $course->category]);
        $categoryname = $category ? $category->name : 'General';
        
        // Get course image - try multiple methods
        $courseimage = '';
        $fs = get_file_storage();
        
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
            
            // Default images based on subject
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
                // Default education image
                $courseimage = 'https://images.unsplash.com/photo-1503676260728-1c00da094a0b?w=400&h=300&fit=crop';
            }
        }
        
        // Direct DB query for sections ONLY - NO module fetching at all
        $sections = $DB->get_records('course_sections', 
            ['course' => $course->id, 'visible' => 1], 
            'section ASC'
        );
        
        foreach ($sections as $section) {
            // Skip general section (section 0)
            if ($section->section == 0) continue;
            
            // Skip subsections/modules - only show main lessons
            $section_name = strtolower($section->name ?? '');
            
            // Skip modules and other non-lesson items
            if (strpos($section_name, 'module') !== false || 
                strpos($section_name, 'wrap-up') !== false ||
                strpos($section_name, 'wrap up') !== false ||
                strpos($section_name, 'summary') !== false ||
                strpos($section_name, 'conclusion') !== false) {
                continue; // This is a module or non-lesson item, skip it
            }
            
            // Only show items that contain "lesson" or are numbered lessons
            if (strpos($section_name, 'lesson') === false && 
                !preg_match('/^lesson\s*\d+/', $section_name)) {
                // If it doesn't contain "lesson" and doesn't match "Lesson X" pattern, skip it
                continue;
            }
            
            // Also skip if it's a subsection by checking parent field (if it exists)
            if (isset($section->parent) && $section->parent > 0) {
                continue; // This is a subsection/module, skip it
            }
            
            // Determine grade level from category or course name
            $grade_level = 'Grade 1';
            if (stripos($categoryname, 'grade 2') !== false || stripos($course->fullname, 'grade 2') !== false) {
                $grade_level = 'Grade 2';
            } elseif (stripos($categoryname, 'grade 3') !== false || stripos($course->fullname, 'grade 3') !== false) {
                $grade_level = 'Grade 3';
            }
            
            // Get activities in this section for progress calculation
            $section_activities = [];
            $total_activities = 0;
            $completed_activities = 0;
            
            try {
                $activities = $DB->get_records_sql(
                    "SELECT cm.id, cm.completionstate, m.name as modulename
                     FROM {course_modules} cm
                     JOIN {modules} m ON cm.module = m.id
                     WHERE cm.course = ? AND cm.section = ? AND m.name IN ('assign', 'quiz', 'lesson', 'forum', 'resource')",
                    [$course->id, $section->id]
                );
                
                foreach ($activities as $activity) {
                    $total_activities++;
                    if ($activity->completionstate == 1) {
                        $completed_activities++;
                    }
                }
            } catch (Exception $e) {
                // Continue with default values if activity check fails
            }
            
            // Calculate section progress
            $progress_percentage = $total_activities > 0 ? round(($completed_activities / $total_activities) * 100) : 0;
            
            // Get section-specific image (lesson image)
            $sectionimage = '';
            try {
                // Try to get section/lesson image from course section files
                $sectionfiles = $fs->get_area_files($coursecontext->id, 'course', 'section', $section->id, 'timemodified DESC', false);
                
                if (!empty($sectionfiles)) {
                    foreach ($sectionfiles as $file) {
                        // Skip directories
                        if ($file->is_directory()) {
                            continue;
                        }
                        
                        // Check if it's an image file
                        $mimetype = $file->get_mimetype();
                        if (strpos($mimetype, 'image/') === 0) {
                            $sectionimage = moodle_url::make_pluginfile_url(
                                $file->get_contextid(),
                                $file->get_component(),
                                $file->get_filearea(),
                                $file->get_itemid(),
                                $file->get_filepath(),
                                $file->get_filename()
                            )->out();
                            
                            error_log("Section {$section->id} ({$section->name}) - Image found: {$sectionimage}");
                            break; // Use first image found
                        }
                    }
                }
                
                // Fallback to course image if no section image
                if (empty($sectionimage)) {
                    $sectionimage = $courseimage;
                    error_log("Section {$section->id} ({$section->name}) - Using course image as fallback");
                }
                
            } catch (Exception $e) {
                error_log("Section {$section->id} - Image fetch error: " . $e->getMessage());
                $sectionimage = $courseimage; // Fallback to course image
            }
            
            // Generate URL for lesson modules page
            $courseurl_obj = new moodle_url('/theme/remui_kids/lesson_modules.php', [
                'courseid' => $course->id, 
                'lessonid' => $section->id
            ]);
            $courseurl = $courseurl_obj->out(false);
            
            // Add section as lesson with progress data
            $lessons_data[] = [
                'id' => $section->id,
                'name' => !empty($section->name) ? $section->name : "Lesson {$section->section}",
                'summary' => $section->summary ? strip_tags($section->summary) : 'Explore this lesson to learn new concepts.',
                'courseid' => $course->id,
                'coursename' => $course->fullname,
                'courseshortname' => $course->shortname,
                'courseimage' => $sectionimage,  // Use section image instead of course image
                'categoryname' => $categoryname,
                'grade_level' => $grade_level,
                'total_activities' => $total_activities,
                'completed_activities' => $completed_activities,
                'progress_percentage' => $progress_percentage,
                'courseurl' => $courseurl
            ];
        }
    } catch (Exception $e) {
        // If course processing fails, skip this course
        continue;
    }
}

// Calculate statistics (direct DB sections only - NO modules)
$total_lessons = count($lessons_data);

// Extract unique courses for the filter dropdown
$unique_courses = [];
$seen_courses = [];
foreach ($lessons_data as $lesson) {
    if (!in_array($lesson['courseid'], $seen_courses)) {
        $unique_courses[] = [
            'courseid' => $lesson['courseid'],
            'coursename' => $lesson['coursename']
        ];
        $seen_courses[] = $lesson['courseid'];
    }
}

// Sort courses alphabetically by name
usort($unique_courses, function($a, $b) {
    return strcmp($a['coursename'], $b['coursename']);
});

// Prepare template context (pure sections from DB - NO module data)
$templatecontext = [
    'custom_elementary_lessons' => true,
    'student_name' => $USER->firstname ?: $USER->username,
    'total_lessons' => $total_lessons,
    'has_lessons' => !empty($lessons_data),
    'lessons' => $lessons_data,
    'courses' => $unique_courses,
    'has_courses' => !empty($unique_courses),
    
    // Page identification flags for sidebar
    'is_lessons_page' => true,
    'is_mycourses_page' => false,
    'is_activities_page' => false,
    
    // Navigation URLs
    'dashboardurl' => (new moodle_url('/my/'))->out(),
    'elementary_mycoursesurl' => (new moodle_url('/theme/remui_kids/elementary_my_course.php'))->out(),
    'mycoursesurl' => (new moodle_url('/theme/remui_kids/elementary_my_course.php'))->out(),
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
echo $OUTPUT->render_from_template('theme_remui_kids/elementary_lessons_page_clean', $templatecontext);
echo $OUTPUT->footer();
