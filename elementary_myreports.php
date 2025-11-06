<?php
// Use core_completion\progress for progress calculation
use core_completion\progress;

require_once('../../config.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/grade/grade_item.php');
require_once($CFG->libdir . '/grade/grade_grade.php');
require_once($CFG->dirroot . '/lib/completionlib.php');
require_once($CFG->libdir . '/modinfolib.php');
require_once(__DIR__ . '/mock_competency_data.php');
require_login();

global $USER, $DB, $OUTPUT, $PAGE, $CFG;

$PAGE->set_url('/theme/remui_kids/elementary_myreports.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('base');
$PAGE->set_title('My Reports - Elementary');
$PAGE->add_body_class('custom-dashboard-page has-student-sidebar elementary-reports-page');
$PAGE->requires->css('/theme/remui_kids/style/elementary_reports.css');

// Initialize grade report objects
require_once($CFG->dirroot . '/grade/report/lib.php');
require_once($CFG->dirroot . '/grade/lib.php');
require_once($CFG->dirroot . '/grade/report/user/lib.php');

// Initialize all data arrays to prevent undefined variable errors
$dashboard_stats = [];
$grade_analytics = [];
$course_performance = [];
$grade_reports = [];
$reports = [];
$totalassignments = 0;
$completedassignments = 0;
$totalquizzes = 0;
$completedquizzes = 0;
$has_real_data = false;

// Debug: Log that the script is starting
error_log("Elementary MyReports: Script started for user " . $USER->id . " (" . fullname($USER) . ")");

// Check if IOMAD is installed
$iomad_installed = false;
try {
    $iomad_tables = ['iomad_courses', 'iomad_company', 'iomad_company_users'];
    $iomad_installed = true;
    foreach ($iomad_tables as $table) {
        if (!$DB->get_manager()->table_exists($table)) {
            $iomad_installed = false;
            break;
        }
    }
    error_log("Elementary MyReports: IOMAD " . ($iomad_installed ? 'DETECTED' : 'NOT FOUND'));
} catch (Exception $e) {
    error_log("Elementary MyReports: IOMAD check failed - " . $e->getMessage());
}

try {
    // Get user's enrolled courses with comprehensive data
    $courses = enrol_get_users_courses($USER->id, true, 'id, fullname, shortname, enablecompletion, category, startdate, enddate, summary, timecreated, timemodified');
    
    error_log("Elementary MyReports: Found " . count($courses) . " courses for user " . $USER->id);
    
    // Initialize comprehensive dashboard statistics
    $dashboard_stats = [
        'total_courses' => count($courses),
        'completed_courses' => 0,
        'total_assignments' => 0,
        'completed_assignments' => 0,
        'total_quizzes' => 0,
        'completed_quizzes' => 0,
        'average_grade' => 0,
        'total_time_spent' => 0,
        'completion_rate' => 0,
        'assignment_completion_rate' => 0,
        'quiz_completion_rate' => 0,
        'grade_trend' => 'stable',
        'performance_rating' => 'Great',
        'total_activities' => 0,
        'completed_activities' => 0
    ];
    
    // Initialize grade analytics
    $grade_analytics = [
        'overall_average' => 0,
        'grade_distribution' => [
            'A' => 0,
            'B' => 0,
            'C' => 0,
            'D' => 0,
            'F' => 0
        ],
        'highest_grade' => 0,
        'lowest_grade' => 100,
        'recent_grades' => []
    ];
    
    // Initialize course performance array
    $course_performance = [];
    
    $total_grades = 0;
    $grade_count = 0;
    
    // Initialize activity type tracking
    $activity_types = [
        'assign' => ['count' => 0, 'completed' => 0, 'name' => 'Assignments'],
        'quiz' => ['count' => 0, 'completed' => 0, 'name' => 'Quizzes'],
        'forum' => ['count' => 0, 'completed' => 0, 'name' => 'Forums'],
        'lesson' => ['count' => 0, 'completed' => 0, 'name' => 'Lessons'],
        'resource' => ['count' => 0, 'completed' => 0, 'name' => 'Resources'],
        'page' => ['count' => 0, 'completed' => 0, 'name' => 'Pages'],
        'url' => ['count' => 0, 'completed' => 0, 'name' => 'URLs'],
        'book' => ['count' => 0, 'completed' => 0, 'name' => 'Books'],
        'scorm' => ['count' => 0, 'completed' => 0, 'name' => 'SCORM'],
        'workshop' => ['count' => 0, 'completed' => 0, 'name' => 'Workshops'],
        'wiki' => ['count' => 0, 'completed' => 0, 'name' => 'Wikis'],
        'glossary' => ['count' => 0, 'completed' => 0, 'name' => 'Glossaries'],
        'chat' => ['count' => 0, 'completed' => 0, 'name' => 'Chats'],
        'choice' => ['count' => 0, 'completed' => 0, 'name' => 'Choices'],
        'feedback' => ['count' => 0, 'completed' => 0, 'name' => 'Feedbacks'],
        'label' => ['count' => 0, 'completed' => 0, 'name' => 'Labels'],
        'folder' => ['count' => 0, 'completed' => 0, 'name' => 'Folders'],
        'imscp' => ['count' => 0, 'completed' => 0, 'name' => 'IMS Packages'],
        'survey' => ['count' => 0, 'completed' => 0, 'name' => 'Surveys'],
        'data' => ['count' => 0, 'completed' => 0, 'name' => 'Databases'],
        'lti' => ['count' => 0, 'completed' => 0, 'name' => 'External Tools']
    ];
    
    // Collect data from each course
    foreach ($courses as $course) {
        if ($course->id == SITEID) {
            continue;
        }
        
        error_log("Elementary MyReports: Processing course " . $course->id . " - " . $course->fullname);
        
        try {
            $coursecontext = context_course::instance($course->id);
            
            // Get course completion
            $completion = new completion_info($course);
            $course_complete = false;
            
            if ($completion->is_enabled()) {
                $course_complete = $completion->is_course_complete($USER->id);
                if ($course_complete) {
                    $dashboard_stats['completed_courses']++;
                }
            }
            
            // Get course progress percentage
            $progress_percentage = 0;
            try {
                if (class_exists('core_completion\progress')) {
                    $progress_percentage = \core_completion\progress::get_course_progress_percentage($course, $USER->id);
                }
            } catch (Exception $e) {
                error_log("Elementary MyReports: Error getting progress for course {$course->id}: " . $e->getMessage());
            }
            
            // Get course grade
            $course_grade = 0;
            $course_grade_percentage = 0;
            $course_grade_letter = '';
            
            try {
                $sql = "SELECT * FROM {grade_items} WHERE courseid = ? AND itemtype = 'course'";
                $course_grade_item = $DB->get_record_sql($sql, [(int)$course->id]);
                
                if ($course_grade_item) {
                    $sql = "SELECT * FROM {grade_grades} WHERE itemid = ? AND userid = ?";
                    $grade_record = $DB->get_record_sql($sql, [(int)$course_grade_item->id, (int)$USER->id]);
                    
                    if ($grade_record && $grade_record->finalgrade !== null) {
                        $course_grade = (float)$grade_record->finalgrade;
                        if ($course_grade_item->grademax > 0) {
                            $course_grade_percentage = round(($course_grade / $course_grade_item->grademax) * 100, 1);
                            $total_grades += $course_grade_percentage;
                            $grade_count++;
                            
                            // Update highest/lowest grades
                            if ($course_grade_percentage > $grade_analytics['highest_grade']) {
                                $grade_analytics['highest_grade'] = $course_grade_percentage;
                            }
                            if ($course_grade_percentage < $grade_analytics['lowest_grade']) {
                                $grade_analytics['lowest_grade'] = $course_grade_percentage;
                            }
                            
                            // Calculate grade distribution
                            if ($course_grade_percentage >= 90) {
                                $grade_analytics['grade_distribution']['A']++;
                            } elseif ($course_grade_percentage >= 80) {
                                $grade_analytics['grade_distribution']['B']++;
                            } elseif ($course_grade_percentage >= 70) {
                                $grade_analytics['grade_distribution']['C']++;
                            } elseif ($course_grade_percentage >= 60) {
                                $grade_analytics['grade_distribution']['D']++;
                            } else {
                                $grade_analytics['grade_distribution']['F']++;
                            }
                        }
                    }
                }
            } catch (Exception $e) {
                error_log("Elementary MyReports: Error fetching course grade for {$course->id}: " . $e->getMessage());
            }
            
            // Get course activities
            $modinfo = get_fast_modinfo($course);
            $total_activities = 0;
            $completed_activities = 0;
            $assignments_count = 0;
            $completed_assignments_count = 0;
            $quizzes_count = 0;
            $completed_quizzes_count = 0;
            
            foreach ($modinfo->get_cms() as $cm) {
                if (!$cm->uservisible) {
                    continue;
                }
                
                $total_activities++;
                
                // Check completion
                $completion_data = $completion->get_data($cm, false, $USER->id);
                $is_completed = ($completion_data->completionstate == COMPLETION_COMPLETE || 
                                 $completion_data->completionstate == COMPLETION_COMPLETE_PASS);
                
                if ($is_completed) {
                    $completed_activities++;
                }
                
                // Track by activity type
                $modname = $cm->modname;
                if (isset($activity_types[$modname])) {
                    $activity_types[$modname]['count']++;
                    if ($is_completed) {
                        $activity_types[$modname]['completed']++;
                    }
                } else {
                    // Track unknown types
                    if (!isset($activity_types['other'])) {
                        $activity_types['other'] = ['count' => 0, 'completed' => 0, 'name' => 'Other'];
                    }
                    $activity_types['other']['count']++;
                    if ($is_completed) {
                        $activity_types['other']['completed']++;
                    }
                }
                
                // Count assignments
                if ($cm->modname == 'assign') {
                    $assignments_count++;
                    if ($is_completed) {
                        $completed_assignments_count++;
                    }
                }
                
                // Count quizzes
                if ($cm->modname == 'quiz') {
                    $quizzes_count++;
                    if ($is_completed) {
                        $completed_quizzes_count++;
                    }
                }
            }
            
            // Add to dashboard stats
            $dashboard_stats['total_activities'] += $total_activities;
            $dashboard_stats['completed_activities'] += $completed_activities;
            $dashboard_stats['total_assignments'] += $assignments_count;
            $dashboard_stats['completed_assignments'] += $completed_assignments_count;
            $dashboard_stats['total_quizzes'] += $quizzes_count;
            $dashboard_stats['completed_quizzes'] += $completed_quizzes_count;
            
            // Get course teachers
            $teachers = [];
            try {
                $enrolled_users = get_enrolled_users($coursecontext, 'moodle/course:update');
                foreach ($enrolled_users as $teacher) {
                    $teachers[] = fullname($teacher);
                }
            } catch (Exception $e) {
                error_log("Elementary MyReports: Error fetching teachers for course {$course->id}: " . $e->getMessage());
            }
            
            // Get last access time
            $last_access = '';
            try {
                $sql = "SELECT timeaccess FROM {user_lastaccess} WHERE userid = ? AND courseid = ?";
                $last_access_record = $DB->get_record_sql($sql, [(int)$USER->id, (int)$course->id]);
                if ($last_access_record) {
                    $last_access = userdate($last_access_record->timeaccess, '%d %B %Y');
                }
            } catch (Exception $e) {
                error_log("Elementary MyReports: Error fetching last access for course {$course->id}: " . $e->getMessage());
            }
            
            // Count SCORM activities
            $scorm_count = 0;
            $completed_scorm_count = 0;
            try {
                $scorm_count = $DB->count_records('scorm', ['course' => $course->id]);
                
                $sql = "SELECT COUNT(DISTINCT s.id) as completed
                        FROM {scorm} s
                        JOIN {scorm_scoes_track} sst ON sst.scormid = s.id
                        WHERE s.course = ? AND sst.userid = ? 
                        AND sst.element = 'cmi.core.lesson_status'
                        AND sst.value IN ('completed', 'passed')";
                $completed_scorm = $DB->get_record_sql($sql, [(int)$course->id, (int)$USER->id]);
                $completed_scorm_count = $completed_scorm ? $completed_scorm->completed : 0;
            } catch (Exception $e) {
                error_log("Elementary MyReports: Error fetching SCORM data for course {$course->id}: " . $e->getMessage());
            }
            
            // Count forum posts
            $forum_posts = 0;
            try {
                $sql = "SELECT COUNT(*) as posts
                        FROM {forum_posts} fp
                        JOIN {forum_discussions} fd ON fd.id = fp.discussion
                        JOIN {forum} f ON f.id = fd.forum
                        WHERE f.course = ? AND fp.userid = ?";
                $forum_data = $DB->get_record_sql($sql, [(int)$course->id, (int)$USER->id]);
                $forum_posts = $forum_data ? $forum_data->posts : 0;
            } catch (Exception $e) {
                error_log("Elementary MyReports: Error fetching forum posts for course {$course->id}: " . $e->getMessage());
            }
            
            // Calculate completion percentage
            $completion_percentage = $total_activities > 0 ? round(($completed_activities / $total_activities) * 100, 1) : 0;
            
            $has_real_data = true;
            
            // Add course performance data with all real data
            $course_performance[] = [
                'course_id' => (int)$course->id,
                'course_name' => (string)$course->fullname,
                'course_shortname' => (string)$course->shortname,
                'progress_percentage' => $progress_percentage !== null ? round($progress_percentage, 1) : 0,
                'grade_percentage' => $course_grade_percentage,
                'total_activities' => $total_activities,
                'completed_activities' => $completed_activities,
                'assignments' => $assignments_count,
                'completed_assignments' => $completed_assignments_count,
                'quizzes' => $quizzes_count,
                'completed_quizzes' => $completed_quizzes_count,
                'scorm_activities' => $scorm_count,
                'completed_scorm' => $completed_scorm_count,
                'forum_posts' => $forum_posts,
                'is_complete' => $course_complete,
                'teachers' => implode(', ', $teachers),
                'last_access' => $last_access,
                'start_date' => $course->startdate > 0 ? userdate($course->startdate, '%d %B %Y') : 'Not set',
                'completion_percentage' => $completion_percentage,
                'course_url' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out()
            ];
            
            // Add to aggregated stats
            $totalassignments += $assignments_count;
            $completedassignments += $completed_assignments_count;
            $totalquizzes += $quizzes_count;
            $completedquizzes += $completed_quizzes_count;
            
        } catch (Exception $e) {
            error_log("Elementary MyReports: Error processing course {$course->id}: " . $e->getMessage());
            continue;
        }
    }
    
    // Calculate averages
    if ($grade_count > 0) {
        $dashboard_stats['average_grade'] = round($total_grades / $grade_count, 1);
        $grade_analytics['overall_average'] = round($total_grades / $grade_count, 1);
    }
    
    if ($dashboard_stats['total_activities'] > 0) {
        $dashboard_stats['completion_rate'] = round(($dashboard_stats['completed_activities'] / $dashboard_stats['total_activities']) * 100, 1);
    }
    
    if ($dashboard_stats['total_assignments'] > 0) {
        $dashboard_stats['assignment_completion_rate'] = round(($dashboard_stats['completed_assignments'] / $dashboard_stats['total_assignments']) * 100, 1);
    }
    
    if ($dashboard_stats['total_quizzes'] > 0) {
        $dashboard_stats['quiz_completion_rate'] = round(($dashboard_stats['completed_quizzes'] / $dashboard_stats['total_quizzes']) * 100, 1);
    }
    
    // Add SCORM and forum data to dashboard stats
    $dashboard_stats['total_scorm'] = array_sum(array_column($course_performance, 'scorm_activities'));
    $dashboard_stats['completed_scorm'] = array_sum(array_column($course_performance, 'completed_scorm'));
    $dashboard_stats['total_forum_posts'] = array_sum(array_column($course_performance, 'forum_posts'));
    
    // Calculate SCORM completion rate
    if ($dashboard_stats['total_scorm'] > 0) {
        $dashboard_stats['scorm_completion_rate'] = round(($dashboard_stats['completed_scorm'] / $dashboard_stats['total_scorm']) * 100, 1);
    } else {
        $dashboard_stats['scorm_completion_rate'] = 0;
    }
    
    // Determine performance rating (kid-friendly for elementary)
    if ($dashboard_stats['average_grade'] >= 90) {
        $dashboard_stats['performance_rating'] = 'Amazing!';
    } elseif ($dashboard_stats['average_grade'] >= 80) {
        $dashboard_stats['performance_rating'] = 'Great Job!';
    } elseif ($dashboard_stats['average_grade'] >= 70) {
        $dashboard_stats['performance_rating'] = 'Good Work!';
    } else {
        $dashboard_stats['performance_rating'] = 'Keep Trying!';
    }
    
    error_log("Elementary MyReports: ========== COMPREHENSIVE DATA SUMMARY ==========");
    error_log("Elementary MyReports: Total Courses: " . $dashboard_stats['total_courses']);
    error_log("Elementary MyReports: Average Grade: " . $dashboard_stats['average_grade'] . "%");
    error_log("Elementary MyReports: Assignments: " . $dashboard_stats['completed_assignments'] . "/" . $dashboard_stats['total_assignments']);
    error_log("Elementary MyReports: Quizzes: " . $dashboard_stats['completed_quizzes'] . "/" . $dashboard_stats['total_quizzes']);
    error_log("Elementary MyReports: SCORM: " . $dashboard_stats['completed_scorm'] . "/" . $dashboard_stats['total_scorm']);
    error_log("Elementary MyReports: Forum Posts: " . $dashboard_stats['total_forum_posts']);
    error_log("Elementary MyReports: Activities: " . $dashboard_stats['completed_activities'] . "/" . $dashboard_stats['total_activities']);
    error_log("Elementary MyReports: Has Real Data: " . ($has_real_data ? 'YES' : 'NO'));
    error_log("Elementary MyReports: IOMAD Installed: " . ($iomad_installed ? 'YES' : 'NO'));
    error_log("Elementary MyReports: ================================================");
    
    // Remove activity types with zero count
    $activity_types = array_filter($activity_types, function($type) {
        return $type['count'] > 0;
    });
    
    // Calculate percentages for each activity type
    foreach ($activity_types as $key => $type) {
        $activity_types[$key]['percentage'] = $type['count'] > 0 ? 
            round(($type['completed'] / $type['count']) * 100, 1) : 0;
    }
    
    error_log("Elementary MyReports: Activity Types Breakdown:");
    foreach ($activity_types as $key => $type) {
        error_log("Elementary MyReports: - {$type['name']}: {$type['completed']}/{$type['count']} ({$type['percentage']}%)");
    }
    
} catch (Exception $e) {
    error_log("Elementary MyReports: Error in main data collection: " . $e->getMessage());
    $activity_types = [];
}

// Fetch additional grade reports data with enhanced details
$grade_reports = [
    'assignments' => [],
    'quizzes' => [],
    'activities' => [],
    'all_grades' => [],
    'statistics' => []
];

try {
    error_log("Elementary MyReports: Starting comprehensive grade reports collection");
    
    // Get all user's courses for grade reports
    $user_courses = enrol_get_users_courses($USER->id, true, 'id, fullname, shortname');
    
    foreach ($user_courses as $course) {
        if ($course->id == SITEID) continue;
        
        try {
            $coursecontext = context_course::instance($course->id);
            
            // Get grade items for this course
            $sql = "SELECT * FROM {grade_items} WHERE courseid = ? AND itemtype = 'mod' ORDER BY timemodified DESC";
            $grade_items_records = $DB->get_records_sql($sql, [(int)$course->id]);
            
            if ($grade_items_records) {
                foreach ($grade_items_records as $grade_item) {
                    try {
                        // Get the grade for this item
                        $sql = "SELECT * FROM {grade_grades} WHERE itemid = ? AND userid = ?";
                        $grade_records = $DB->get_records_sql($sql, [(int)$grade_item->id, (int)$USER->id]);
                        
                        if ($grade_records) {
                            $grade = reset($grade_records);
                            
                            if ($grade && $grade->finalgrade !== null) {
                                // Get additional quiz/assignment details
                                $attempts = 0;
                                $time_taken = 0;
                                $status = 'completed';
                                
                                // For quizzes, get attempt info
                                if ($grade_item->itemmodule == 'quiz') {
                                    try {
                                        $sql = "SELECT COUNT(*) as attempts, SUM(timefinish - timestart) as totaltime
                                                FROM {quiz_attempts}
                                                WHERE quiz = ? AND userid = ? AND state = 'finished'";
                                        $quiz_data = $DB->get_record_sql($sql, [(int)$grade_item->iteminstance, (int)$USER->id]);
                                        if ($quiz_data) {
                                            $attempts = (int)$quiz_data->attempts;
                                            $time_taken = (int)$quiz_data->totaltime;
                                        }
                                    } catch (Exception $e) {
                                        error_log("Elementary MyReports: Error getting quiz attempts: " . $e->getMessage());
                                    }
                                }
                                
                                // For assignments, get submission info
                                if ($grade_item->itemmodule == 'assign') {
                                    try {
                                        $sql = "SELECT COUNT(*) as attempts, status
                                                FROM {assign_submission}
                                                WHERE assignment = ? AND userid = ?
                                                GROUP BY status";
                                        $assign_data = $DB->get_record_sql($sql, [(int)$grade_item->iteminstance, (int)$USER->id]);
                                        if ($assign_data) {
                                            $attempts = (int)$assign_data->attempts;
                                            $status = $assign_data->status;
                                        }
                                    } catch (Exception $e) {
                                        error_log("Elementary MyReports: Error getting assignment submissions: " . $e->getMessage());
                                    }
                                }
                                
                                $percentage = round(($grade->finalgrade / $grade_item->grademax) * 100, 1);
                                
                                $item_data = [
                                    'id' => (int)$grade_item->id,
                                    'itemname' => (string)$grade_item->itemname,
                                    'itemtype' => (string)$grade_item->itemtype,
                                    'itemmodule' => (string)$grade_item->itemmodule,
                                    'course_id' => (int)$course->id,
                                    'course_name' => (string)$course->fullname,
                                    'grademax' => (float)$grade_item->grademax,
                                    'grademin' => (float)$grade_item->grademin,
                                    'finalgrade' => (float)$grade->finalgrade,
                                    'percentage' => $percentage,
                                    'feedback' => (string)$grade->feedback,
                                    'timemodified' => (int)$grade->timemodified,
                                    'date' => userdate($grade->timemodified, '%d %B %Y'),
                                    'attempts' => $attempts,
                                    'time_taken' => $time_taken,
                                    'time_taken_formatted' => $time_taken > 0 ? gmdate("H:i:s", $time_taken) : 'N/A',
                                    'grade_letter' => $percentage >= 90 ? 'A' : ($percentage >= 80 ? 'B' : ($percentage >= 70 ? 'C' : ($percentage >= 60 ? 'D' : 'F'))),
                                    'status' => $status
                                ];
                                
                                // Categorize by module type
                                if ($grade_item->itemmodule == 'assign') {
                                    $grade_reports['assignments'][] = $item_data;
                                } elseif ($grade_item->itemmodule == 'quiz') {
                                    $grade_reports['quizzes'][] = $item_data;
                                } else {
                                    $grade_reports['activities'][] = $item_data;
                                }
                                
                                $grade_reports['all_grades'][] = $item_data;
                            }
                        }
                    } catch (Exception $e) {
                        error_log("Elementary MyReports: Error fetching grade for item {$grade_item->id}: " . $e->getMessage());
                        continue;
                    }
                }
            }
        } catch (Exception $e) {
            error_log("Elementary MyReports: Error processing course {$course->id}: " . $e->getMessage());
            continue;
        }
    }
    
    // Calculate grade statistics
    if (!empty($grade_reports['all_grades'])) {
        $all_percentages = array_column($grade_reports['all_grades'], 'percentage');
        $grade_reports['statistics'] = [
            'total_grades' => count($all_percentages),
            'average' => round(array_sum($all_percentages) / count($all_percentages), 1),
            'highest' => max($all_percentages),
            'lowest' => min($all_percentages),
            'total_assignments' => isset($grade_reports['assignments']) ? count($grade_reports['assignments']) : 0,
            'total_quizzes' => isset($grade_reports['quizzes']) ? count($grade_reports['quizzes']) : 0,
            'total_activities' => isset($grade_reports['activities']) ? count($grade_reports['activities']) : 0
        ];
    }
    
    error_log("Elementary MyReports: Grade reports collected - " . 
              (isset($grade_reports['all_grades']) ? count($grade_reports['all_grades']) : 0) . " total grades");
    
} catch (Exception $e) {
    error_log("Elementary MyReports: Error fetching grade reports: " . $e->getMessage());
}

// ==================== COMPREHENSIVE MOODLE DATA COLLECTION ====================

// 1. ATTENDANCE DATA
$attendance_data = [];
$total_attendance_sessions = 0;
$attended_sessions = 0;
$attendance_percentage = 0;

try {
    error_log("Elementary MyReports: Fetching attendance data...");
    
    // Check if attendance module exists
    if ($DB->get_manager()->table_exists('attendance')) {
        foreach ($courses as $course) {
            if ($course->id == SITEID) continue;
            
            // Get attendance instances
            $attendances = $DB->get_records('attendance', ['course' => $course->id]);
            
            foreach ($attendances as $attendance) {
                // Get sessions
                $sessions = $DB->get_records('attendance_sessions', ['attendanceid' => $attendance->id]);
                $total_attendance_sessions += count($sessions);
                
                // Get user's attendance logs
                foreach ($sessions as $session) {
                    $log = $DB->get_record_sql(
                        "SELECT al.*, ast.acronym, ast.description 
                         FROM {attendance_log} al
                         JOIN {attendance_statuses} ast ON al.statusid = ast.id
                         WHERE al.sessionid = ? AND al.studentid = ?",
                        [$session->id, $USER->id]
                    );
                    
                    if ($log) {
                        $attendance_data[] = [
                            'course' => $course->fullname,
                            'date' => userdate($session->sessdate, '%d %B %Y'),
                            'status' => $log->acronym,
                            'description' => $log->description,
                            'remarks' => $log->remarks ?: 'None'
                        ];
                        
                        // Count as attended if Present
                        if (strtolower($log->acronym) == 'p' || strtolower($log->description) == 'present') {
                            $attended_sessions++;
                        }
                    }
                }
            }
        }
        
        if ($total_attendance_sessions > 0) {
            $attendance_percentage = round(($attended_sessions / $total_attendance_sessions) * 100, 1);
        }
    }
    
    error_log("Elementary MyReports: Attendance - {$attended_sessions}/{$total_attendance_sessions} sessions ({$attendance_percentage}%)");
    
} catch (Exception $e) {
    error_log("Elementary MyReports: Attendance error - " . $e->getMessage());
}

// 2. TIME SPENT / HOURS IN COURSES
$time_spent_data = [];
$total_hours_spent = 0;
$total_activities_accessed = 0;
$most_active_course = '';
$most_active_hours = 0;

try {
    error_log("Elementary MyReports: Calculating time spent...");
    
    foreach ($courses as $course) {
        if ($course->id == SITEID) continue;
        
        // Get user's log entries for time calculation
        $logs = $DB->get_records_sql(
            "SELECT COUNT(*) as actions, MIN(timecreated) as first_access, MAX(timecreated) as last_access
             FROM {logstore_standard_log}
             WHERE userid = ? AND courseid = ?",
            [$USER->id, $course->id]
        );
        
        if ($logs) {
            $log = reset($logs);
            $actions = (int)$log->actions;
            
            // Estimate hours: Each action ≈ 5 minutes average
            $estimated_hours = round(($actions * 5) / 60, 1);
            $total_hours_spent += $estimated_hours;
            $total_activities_accessed += $actions;
            
            if ($estimated_hours > $most_active_hours) {
                $most_active_hours = $estimated_hours;
                $most_active_course = $course->fullname;
            }
            
            $time_spent_data[] = [
                'course' => $course->fullname,
                'hours' => $estimated_hours,
                'actions' => $actions,
                'first_access' => $log->first_access > 0 ? userdate($log->first_access, '%d %b %Y') : 'N/A',
                'last_access' => $log->last_access > 0 ? userdate($log->last_access, '%d %b %Y') : 'N/A'
            ];
        }
    }
    
    error_log("Elementary MyReports: Total time spent - {$total_hours_spent} hours across {$total_activities_accessed} actions");
    
} catch (Exception $e) {
    error_log("Elementary MyReports: Time tracking error - " . $e->getMessage());
}

// 3. BADGES EARNED
$badges_data = [];
$total_badges = 0;

try {
    error_log("Elementary MyReports: Fetching badges...");
    
    $sql = "SELECT b.id, b.name, b.description, b.timecreated, bi.dateissued, bi.uniquehash
            FROM {badge} b
            JOIN {badge_issued} bi ON b.id = bi.badgeid
            WHERE bi.userid = ?
            ORDER BY bi.dateissued DESC";
    
    $badges = $DB->get_records_sql($sql, [$USER->id]);
    
    foreach ($badges as $badge) {
        $badges_data[] = [
            'name' => $badge->name,
            'description' => strip_tags($badge->description),
            'issued_date' => userdate($badge->dateissued, '%d %B %Y'),
            'badge_id' => $badge->id
        ];
        $total_badges++;
    }
    
    error_log("Elementary MyReports: Badges earned - {$total_badges}");
    
} catch (Exception $e) {
    error_log("Elementary MyReports: Badges error - " . $e->getMessage());
}

// 4. OUTLINE REPORT - Activity Completion per Course
$outline_report = [];
try {
    error_log("Elementary MyReports: Fetching activity outline...");
    
    foreach ($courses as $course) {
        if ($course->id == SITEID) continue;
        
        $modinfo = get_fast_modinfo($course);
        $completion = new completion_info($course);
        
        foreach ($modinfo->get_cms() as $cm) {
            if (!$cm->uservisible || !$cm->has_view()) {
                continue;
            }
            
            // Get completion data
            $completion_data = $completion->get_data($cm, false, $USER->id);
            
            // Get last access
            $last_access = 'Never';
            try {
                $sql = "SELECT MAX(timecreated) as lastaccess
                        FROM {logstore_standard_log}
                        WHERE userid = ? AND contextlevel = 70 AND contextinstanceid = ?";
                $access_data = $DB->get_record_sql($sql, [$USER->id, $cm->id]);
                if ($access_data && $access_data->lastaccess) {
                    $last_access = userdate($access_data->lastaccess, '%d %b %Y %H:%M');
                }
            } catch (Exception $e) {
                // Ignore
            }
            
            $outline_report[] = [
                'course' => $course->fullname,
                'activity' => $cm->name,
                'type' => $cm->modname,
                'completion_status' => $completion_data->completionstate,
                'is_complete' => ($completion_data->completionstate == COMPLETION_COMPLETE || 
                                 $completion_data->completionstate == COMPLETION_COMPLETE_PASS),
                'last_access' => $last_access
            ];
        }
    }
    
    error_log("Elementary MyReports: Outline report - " . count($outline_report) . " activities tracked");
    
} catch (Exception $e) {
    error_log("Elementary MyReports: Outline report error - " . $e->getMessage());
}

// 5. CERTIFICATES EARNED
$certificates_data = [];
$total_certificates = 0;

try {
    error_log("Elementary MyReports: Fetching certificates...");
    
    if ($DB->get_manager()->table_exists('iomadcertificate_issues')) {
        $sql = "SELECT ci.id, ci.code, ci.timecreated, c.name as cert_name, co.fullname as course_name
                FROM {iomadcertificate_issues} ci
                JOIN {iomadcertificate} c ON ci.certificateid = c.id
                JOIN {course} co ON c.course = co.id
                WHERE ci.userid = ?
                ORDER BY ci.timecreated DESC";
        
        $certificates = $DB->get_records_sql($sql, [$USER->id]);
        
        foreach ($certificates as $cert) {
            $certificates_data[] = [
                'name' => $cert->cert_name,
                'course' => $cert->course_name,
                'code' => $cert->code,
                'issued_date' => userdate($cert->timecreated, '%d %B %Y')
            ];
            $total_certificates++;
        }
    }
    
    error_log("Elementary MyReports: Certificates earned - {$total_certificates}");
    
} catch (Exception $e) {
    error_log("Elementary MyReports: Certificates error - " . $e->getMessage());
}

// 8. LEARNING STREAK
$learning_streak = 0;
$current_streak = 0;
$last_access_date = null;

try {
    error_log("Elementary MyReports: Calculating learning streak...");
    
    $sql = "SELECT DISTINCT DATE(FROM_UNIXTIME(timecreated)) as access_date
            FROM {logstore_standard_log}
            WHERE userid = ?
            ORDER BY access_date DESC
            LIMIT 90";
    
    $access_dates = $DB->get_records_sql($sql, [$USER->id]);
    
    if ($access_dates) {
        $dates_array = array_values($access_dates);
        $current_streak = 1;
        
        for ($i = 0; $i < count($dates_array) - 1; $i++) {
            $current_date = strtotime($dates_array[$i]->access_date);
            $next_date = strtotime($dates_array[$i + 1]->access_date);
            
            $diff = ($current_date - $next_date) / (60 * 60 * 24);
            
            if ($diff == 1) {
                $current_streak++;
            } else {
                break;
            }
        }
        
        $learning_streak = $current_streak;
        $last_access_date = reset($dates_array)->access_date;
    }
    
    error_log("Elementary MyReports: Learning streak - {$learning_streak} days");
    
} catch (Exception $e) {
    error_log("Elementary MyReports: Streak calculation error - " . $e->getMessage());
}

// 9. FORUM PARTICIPATION
$forum_stats = [
    'total_posts' => 0,
    'total_discussions' => 0,
    'total_replies' => 0,
    'most_active_forum' => ''
];

try {
    error_log("Elementary MyReports: Analyzing forum participation...");
    
    // Get all forum posts
    $sql = "SELECT COUNT(DISTINCT fp.id) as total_posts,
                   COUNT(DISTINCT fd.id) as discussions,
                   COUNT(CASE WHEN fp.parent > 0 THEN 1 END) as replies
            FROM {forum_posts} fp
            LEFT JOIN {forum_discussions} fd ON fp.discussion = fd.id AND fp.userid = fd.userid
            WHERE fp.userid = ?";
    
    $forum_data = $DB->get_record_sql($sql, [$USER->id]);
    
    if ($forum_data) {
        $forum_stats['total_posts'] = (int)$forum_data->total_posts;
        $forum_stats['total_discussions'] = (int)$forum_data->discussions;
        $forum_stats['total_replies'] = (int)$forum_data->replies;
    }
    
    error_log("Elementary MyReports: Forum participation - {$forum_stats['total_posts']} posts, {$forum_stats['total_discussions']} discussions");
    
} catch (Exception $e) {
    error_log("Elementary MyReports: Forum stats error - " . $e->getMessage());
}

// 10. COMPETENCIES - Enhanced Student Learning Outcomes (Real Moodle Data)
$competencies_data = [];
$competency_stats = ['total' => 0, 'proficient' => 0, 'in_progress' => 0, 'not_rated' => 0];

try {
    error_log("Elementary MyReports: Fetching REAL student competencies from Moodle...");
    
    // Check if competency tables exist
    $has_competency_tables = $DB->get_manager()->table_exists('competency') &&
                            $DB->get_manager()->table_exists('competency_usercomp') &&
                            $DB->get_manager()->table_exists('competency_coursecomp');
    
    if ($has_competency_tables) {
        error_log("Elementary MyReports: Competency tables found - fetching data");
        
        // Method 1: Get direct user competencies
        $sql = "SELECT c.id, c.shortname, c.description, c.idnumber,
                       uc.proficiency, uc.grade, uc.timemodified,
                       s.name as scale_name, s.scale as scale_items,
                       cf.shortname as framework_name
                FROM {competency} c
                JOIN {competency_usercomp} uc ON c.id = uc.competencyid
                LEFT JOIN {scale} s ON c.scaleid = s.id
                LEFT JOIN {competency_framework} cf ON c.competencyframeworkid = cf.id
                WHERE uc.userid = ?
                ORDER BY uc.timemodified DESC";
        
        $user_competencies = $DB->get_records_sql($sql, [$USER->id]);
        
        error_log("Elementary MyReports: Found " . count($user_competencies) . " user competencies");
        
        foreach ($user_competencies as $comp) {
            // Find which course this competency belongs to
            $course_comp = $DB->get_record_sql(
                "SELECT cc.courseid, co.fullname
                 FROM {competency_coursecomp} cc
                 JOIN {course} co ON cc.courseid = co.id
                 WHERE cc.competencyid = ?
                 LIMIT 1",
                [$comp->id]
            );
            
            $course_name = $course_comp ? $course_comp->fullname : 'Site-wide Competency';
            
            // Determine proficiency status
            $proficiency_text = 'Not Rated';
            $proficiency_class = 'not-rated';
            $numeric_grade = 0;
            
            if ($comp->proficiency == 1) {
                $proficiency_text = 'Proficient ✓';
                $proficiency_class = 'proficient';
                $competency_stats['proficient']++;
                $numeric_grade = 4;
            } elseif ($comp->grade !== null && $comp->grade > 0) {
                $proficiency_text = 'In Progress';
                $proficiency_class = 'in-progress';
                $competency_stats['in_progress']++;
                $numeric_grade = (int)$comp->grade;
            } else {
                $proficiency_text = 'Not Rated';
                $proficiency_class = 'not-rated';
                $competency_stats['not_rated']++;
                $numeric_grade = 0;
            }
            
            // Parse scale items if available
            $scale_display = 'Standard';
            if ($comp->scale_name) {
                $scale_display = $comp->scale_name;
            }
            
            $competencies_data[] = [
                'name' => $comp->shortname,
                'description' => strip_tags(substr($comp->description ?: '', 0, 150)),
                'course' => $course_name,
                'framework' => $comp->framework_name ?: 'Default Framework',
                'proficiency' => $proficiency_text,
                'proficiency_class' => $proficiency_class,
                'grade' => $numeric_grade > 0 ? $numeric_grade : 'Not Rated',
                'scale' => $scale_display,
                'date' => userdate($comp->timemodified, '%d %B %Y')
            ];
            $competency_stats['total']++;
            
            error_log("Elementary MyReports: Competency '{$comp->shortname}' - Grade: {$numeric_grade}, Proficient: " . ($comp->proficiency == 1 ? 'Yes' : 'No'));
        }
        
        // Method 2: Also check course competencies for enrolled courses
        if (empty($competencies_data)) {
            error_log("Elementary MyReports: No direct user competencies - checking course competencies");
            
            foreach ($courses as $course) {
                if ($course->id == SITEID) continue;
                
                // Get competencies linked to this course
                $sql = "SELECT c.id, c.shortname, c.description,
                               cf.shortname as framework_name
                        FROM {competency} c
                        JOIN {competency_coursecomp} cc ON c.id = cc.competencyid
                        LEFT JOIN {competency_framework} cf ON c.competencyframeworkid = cf.id
                        WHERE cc.courseid = ?";
                
                $course_competencies = $DB->get_records_sql($sql, [$course->id]);
                
                foreach ($course_competencies as $comp) {
                    // Check if user has been rated on this competency
                    $user_comp = $DB->get_record('competency_usercomp', 
                        ['userid' => $USER->id, 'competencyid' => $comp->id]
                    );
                    
                    $proficiency_text = 'Not Yet Assessed';
                    $proficiency_class = 'not-rated';
                    $numeric_grade = 0;
                    $date_assessed = 'Pending';
                    
                    if ($user_comp) {
                        if ($user_comp->proficiency == 1) {
                            $proficiency_text = 'Proficient ✓';
                            $proficiency_class = 'proficient';
                            $competency_stats['proficient']++;
                            $numeric_grade = 4;
                        } elseif ($user_comp->grade !== null) {
                            $proficiency_text = 'In Progress';
                            $proficiency_class = 'in-progress';
                            $competency_stats['in_progress']++;
                            $numeric_grade = (int)$user_comp->grade;
                        } else {
                            $competency_stats['not_rated']++;
                        }
                        $date_assessed = userdate($user_comp->timemodified, '%d %B %Y');
                    } else {
                        $competency_stats['not_rated']++;
                    }
                    
                    $competencies_data[] = [
                        'name' => $comp->shortname,
                        'description' => strip_tags(substr($comp->description ?: '', 0, 150)),
                        'course' => $course->fullname,
                        'framework' => $comp->framework_name ?: 'Course Framework',
                        'proficiency' => $proficiency_text,
                        'proficiency_class' => $proficiency_class,
                        'grade' => $numeric_grade > 0 ? $numeric_grade : 'Not Rated',
                        'scale' => 'Proficiency Scale (1-4)',
                        'date' => $date_assessed
                    ];
                    $competency_stats['total']++;
                }
            }
        }
    } else {
        error_log("Elementary MyReports: Competency tables do not exist in database");
    }
    
    $competency_stats['percentage'] = $competency_stats['total'] > 0 ? 
        round(($competency_stats['proficient'] / $competency_stats['total']) * 100, 1) : 0;
    
    error_log("Elementary MyReports: REAL Competencies fetched - {$competency_stats['proficient']}/{$competency_stats['total']} proficient");
    error_log("Elementary MyReports: Competency breakdown - Proficient: {$competency_stats['proficient']}, In Progress: {$competency_stats['in_progress']}, Not Rated: {$competency_stats['not_rated']}");
    
} catch (Exception $e) {
    error_log("Elementary MyReports: Competencies error - " . $e->getMessage());
    error_log("Elementary MyReports: Error trace - " . $e->getTraceAsString());
}

// 11. RUBRIC ASSESSMENTS - Detailed Evaluation Criteria
$rubric_assessments = [];
$rubric_stats = ['total' => 0, 'average_score' => 0, 'criteria_count' => 0];

try {
    error_log("Elementary MyReports: Fetching rubric assessments...");
    
    if ($DB->get_manager()->table_exists('grading_definitions')) {
        foreach ($courses as $course) {
            if ($course->id == SITEID) continue;
            
            // Get rubric-graded items
            $sql = "SELECT gi.id, gi.itemname, gi.itemmodule, gi.iteminstance,
                           gd.id as definition_id, gd.method, gd.name as rubric_name,
                           gg.finalgrade, gg.rawgrade, gi.grademax
                    FROM {grade_items} gi
                    JOIN {grading_areas} ga ON ga.contextid = (
                        SELECT ctx.id FROM {context} ctx 
                        WHERE ctx.contextlevel = 70 AND ctx.instanceid = gi.iteminstance
                    )
                    JOIN {grading_definitions} gd ON gd.areaid = ga.id
                    JOIN {grade_grades} gg ON gg.itemid = gi.id
                    WHERE gi.courseid = ? AND gg.userid = ? AND gd.method = 'rubric'
                    ORDER BY gg.timemodified DESC";
            
            $rubrics = $DB->get_records_sql($sql, [$course->id, $USER->id]);
            
            foreach ($rubrics as $rubric) {
                // Get rubric criteria and levels
                $sql = "SELECT rc.id, rc.description as criterion,
                               rl.id as level_id, rl.definition, rl.score,
                               grf.remark, grf.criterionid
                        FROM {gradingform_rubric_criteria} rc
                        LEFT JOIN {gradingform_rubric_levels} rl ON rl.criterionid = rc.id
                        LEFT JOIN {gradingform_rubric_fillings} grf ON grf.criterionid = rc.id
                        WHERE rc.definitionid = ?
                        ORDER BY rc.sortorder, rl.score DESC";
                
                $criteria = $DB->get_records_sql($sql, [$rubric->definition_id]);
                
                $criteria_count = 0;
                $criteria_details = [];
                
                foreach ($criteria as $criterion) {
                    if (!isset($criteria_details[$criterion->criterion])) {
                        $criteria_details[$criterion->criterion] = [
                            'criterion' => strip_tags($criterion->criterion),
                            'score' => $criterion->score ?: 'N/A',
                            'remark' => $criterion->remark ?: ''
                        ];
                        $criteria_count++;
                    }
                }
                
                $percentage = $rubric->grademax > 0 ? round(($rubric->finalgrade / $rubric->grademax) * 100, 1) : 0;
                
                $rubric_assessments[] = [
                    'item_name' => $rubric->itemname,
                    'course' => $course->fullname,
                    'rubric_name' => $rubric->rubric_name ?: 'Rubric Assessment',
                    'score' => round($rubric->finalgrade, 1),
                    'max_score' => $rubric->grademax,
                    'percentage' => $percentage,
                    'criteria' => array_values($criteria_details),
                    'criteria_count' => $criteria_count
                ];
                
                $rubric_stats['total']++;
                $rubric_stats['average_score'] += $percentage;
                $rubric_stats['criteria_count'] += $criteria_count;
            }
        }
        
        if ($rubric_stats['total'] > 0) {
            $rubric_stats['average_score'] = round($rubric_stats['average_score'] / $rubric_stats['total'], 1);
        }
    }
    
    error_log("Elementary MyReports: Rubric assessments - {$rubric_stats['total']} rubrics with {$rubric_stats['criteria_count']} criteria");
    
} catch (Exception $e) {
    error_log("Elementary MyReports: Rubric assessment error - " . $e->getMessage());
}

// ==================== END COMPREHENSIVE DATA COLLECTION ====================

// 11. DETAILED ATTENDANCE RECORDS
$detailed_attendance = [];
try {
    if ($DB->get_manager()->table_exists('attendance')) {
        foreach ($courses as $course) {
            if ($course->id == SITEID) continue;
            
            $attendances = $DB->get_records('attendance', ['course' => $course->id]);
            foreach ($attendances as $attendance) {
                $sessions = $DB->get_records_sql(
                    "SELECT ats.*, al.statusid, ast.acronym, ast.description
                     FROM {attendance_sessions} ats
                     LEFT JOIN {attendance_log} al ON ats.id = al.sessionid AND al.studentid = ?
                     LEFT JOIN {attendance_statuses} ast ON al.statusid = ast.id
                     WHERE ats.attendanceid = ?
                     ORDER BY ats.sessdate DESC
                     LIMIT 30",
                    [$USER->id, $attendance->id]
                );
                
                foreach ($sessions as $session) {
                    $status_class = 'unmarked';
                    $status_text = 'Not Marked';
                    
                    if ($session->acronym) {
                        $acronym = strtolower($session->acronym);
                        if ($acronym == 'p') {
                            $status_class = 'present';
                            $status_text = 'Present';
                        } elseif ($acronym == 'a') {
                            $status_class = 'absent';
                            $status_text = 'Absent';
                        } elseif ($acronym == 'l') {
                            $status_class = 'late';
                            $status_text = 'Late';
                        } elseif ($acronym == 'e') {
                            $status_class = 'excused';
                            $status_text = 'Excused';
                        }
                    }
                    
                    $detailed_attendance[] = [
                        'course' => $course->fullname,
                        'date' => userdate($session->sessdate, '%d %B %Y'),
                        'time' => userdate($session->sessdate, '%H:%M'),
                        'duration' => $session->duration ? round($session->duration / 60) . ' min' : 'N/A',
                        'status' => $status_text,
                        'status_class' => $status_class,
                        'description' => $session->description ?: 'Regular session'
                    ];
                }
            }
        }
    }
} catch (Exception $e) {
    error_log("Elementary MyReports: Detailed attendance error - " . $e->getMessage());
}

// 12. PROGRESS SUMMARY - Overall academic progress
$progress_summary = [
    'overall_completion' => 0,
    'activities_completed' => $dashboard_stats['completed_activities'],
    'activities_total' => $dashboard_stats['total_activities'],
    'courses_completed' => $dashboard_stats['completed_courses'],
    'courses_total' => $dashboard_stats['total_courses'],
    'average_grade' => $dashboard_stats['average_grade'],
    'performance_level' => $dashboard_stats['performance_rating']
];

if ($dashboard_stats['total_activities'] > 0) {
    $progress_summary['overall_completion'] = round(
        ($dashboard_stats['completed_activities'] / $dashboard_stats['total_activities']) * 100, 1
    );
}

// 13. COURSE CATEGORIES BREAKDOWN
$category_breakdown = [];
try {
    foreach ($courses as $course) {
        if ($course->id == SITEID) continue;
        
        $category = $DB->get_record('course_categories', ['id' => $course->category]);
        $cat_name = $category ? $category->name : 'Uncategorized';
        
        if (!isset($category_breakdown[$cat_name])) {
            $category_breakdown[$cat_name] = [
                'name' => $cat_name,
                'count' => 0,
                'completed' => 0
            ];
        }
        
        $category_breakdown[$cat_name]['count']++;
        
        $completion = new completion_info($course);
        if ($completion->is_enabled() && $completion->is_course_complete($USER->id)) {
            $category_breakdown[$cat_name]['completed']++;
        }
    }
    
    $category_breakdown = array_values($category_breakdown);
} catch (Exception $e) {
    error_log("Elementary MyReports: Category breakdown error - " . $e->getMessage());
}

// 14. WEEKLY ACTIVITY HEATMAP DATA
$weekly_activity = [];
try {
    for ($i = 6; $i >= 0; $i--) {
        $date = strtotime("-$i days");
        $date_str = date('Y-m-d', $date);
        $day_name = date('D', $date);
        
        $sql = "SELECT COUNT(*) as actions
                FROM {logstore_standard_log}
                WHERE userid = ? 
                AND DATE(FROM_UNIXTIME(timecreated)) = ?";
        
        $result = $DB->get_record_sql($sql, [$USER->id, $date_str]);
        
        $weekly_activity[] = [
            'day' => $day_name,
            'date' => date('M d', $date),
            'actions' => $result ? (int)$result->actions : 0,
            'active' => $result && $result->actions > 0
        ];
    }
} catch (Exception $e) {
    error_log("Elementary MyReports: Weekly activity error - " . $e->getMessage());
}

// 15. TOP PERFORMING SUBJECTS
$top_subjects = [];
try {
    foreach ($course_performance as $course_perf) {
        if ($course_perf['grade_percentage'] > 0) {
            $top_subjects[] = [
                'name' => $course_perf['course_name'],
                'grade' => $course_perf['grade_percentage'],
                'completion' => $course_perf['progress_percentage']
            ];
        }
    }
    
    // Sort by grade
    usort($top_subjects, function($a, $b) {
        return $b['grade'] - $a['grade'];
    });
    
    $top_subjects = array_slice($top_subjects, 0, 5);
} catch (Exception $e) {
    error_log("Elementary MyReports: Top subjects error - " . $e->getMessage());
}

// Prepare sidebar data for elementary
$sidebar_context = [
    'student_name' => fullname($USER),
    'dashboardurl' => new moodle_url('/my/'),
    'elementary_mycoursesurl' => new moodle_url('/theme/remui_kids/elementary_my_course.php'),
    'lessonsurl' => new moodle_url('/theme/remui_kids/elementary_lessons.php'),
    'activitiesurl' => new moodle_url('/theme/remui_kids/elementary_activities.php'),
    'achievementsurl' => new moodle_url('/theme/remui_kids/elementary_achievements.php'),
    'competenciesurl' => new moodle_url('/theme/remui_kids/elementary_competencies.php'),
    'scheduleurl' => new moodle_url('/theme/remui_kids/elementary_calendar.php'),
    'treeviewurl' => new moodle_url('/theme/remui_kids/elementary_treeview.php'),
    'myreportsurl' => new moodle_url('/theme/remui_kids/elementary_myreports.php'),
    'profileurl' => new moodle_url('/theme/remui_kids/elementary_profile.php'),
    'settingsurl' => new moodle_url('/user/preferences.php'),
    'logouturl' => new moodle_url('/login/logout.php', ['sesskey' => sesskey()]),
    'is_myreports_page' => true,
    'config' => ['wwwroot' => $CFG->wwwroot]
];

// Prepare template context with comprehensive data
$templatecontext = [
    'student_name' => fullname($USER),
    'wwwroot' => $CFG->wwwroot,
    'has_reports' => !empty($course_performance),
    'has_real_data' => $has_real_data,
    'iomad_installed' => $iomad_installed,
    'has_dashboard_stats' => !empty($dashboard_stats),
    'has_grade_analytics' => !empty($grade_analytics),
    'has_course_performance' => !empty($course_performance),
    'has_grade_reports' => !empty($grade_reports),
    'has_assignment_grades' => isset($grade_reports['assignments']) && !empty($grade_reports['assignments']),
    'has_quiz_grades' => isset($grade_reports['quizzes']) && !empty($grade_reports['quizzes']),
    'has_grade_statistics' => isset($grade_reports['statistics']),
    'course_performance' => $course_performance,
    'dashboard_stats' => $dashboard_stats,
    'grade_analytics' => $grade_analytics,
    'grade_reports' => $grade_reports,
    'data_source' => $has_real_data ? ($iomad_installed ? 'Real IOMAD Data' : 'Real Moodle Data') : 'No Data',
    'activity_types' => array_values($activity_types),
    'has_activity_types' => !empty($activity_types),
    
    // Comprehensive Moodle Data
    'attendance_data' => $attendance_data,
    'has_attendance' => !empty($attendance_data),
    'attendance_stats' => [
        'total_sessions' => $total_attendance_sessions,
        'attended' => $attended_sessions,
        'percentage' => $attendance_percentage
    ],
    'time_spent_data' => $time_spent_data,
    'has_time_spent' => !empty($time_spent_data),
    'time_stats' => [
        'total_hours' => $total_hours_spent,
        'total_actions' => $total_activities_accessed,
        'most_active_course' => $most_active_course,
        'most_active_hours' => $most_active_hours
    ],
    'badges_data' => $badges_data,
    'has_badges' => !empty($badges_data),
    'total_badges' => $total_badges,
    'learning_streak' => $learning_streak,
    'last_access_date' => $last_access_date,
    'forum_stats' => $forum_stats,
    'has_forum_activity' => $forum_stats['total_posts'] > 0,
    'detailed_attendance' => $detailed_attendance,
    'has_detailed_attendance' => !empty($detailed_attendance),
    'weekly_activity' => $weekly_activity,
    'has_weekly_activity' => !empty($weekly_activity),
    'top_subjects' => $top_subjects,
    'has_top_subjects' => !empty($top_subjects),
    'category_breakdown' => $category_breakdown,
    'has_category_breakdown' => !empty($category_breakdown),
    'outline_report' => $outline_report,
    'has_outline_report' => !empty($outline_report),
    'progress_summary' => $progress_summary,
    'competencies_data' => $competencies_data,
    'has_competencies' => !empty($competencies_data),
    'competency_stats' => $competency_stats,
    'rubric_assessments' => $rubric_assessments,
    'has_rubric_assessments' => !empty($rubric_assessments),
    'rubric_stats' => $rubric_stats
];

// Merge sidebar context
$templatecontext = array_merge($templatecontext, $sidebar_context);

// Apply mock data if needed (for testing when competencies/rubrics not enabled)
// Set to true to enable mock data, or it will auto-enable if debug mode is on
// Mock data will only apply if NO real data was found
$use_mock_data = true; // Change to false to disable mock data entirely
if ($use_mock_data) {
    $templatecontext = apply_mock_data_if_needed($templatecontext, $use_mock_data);
}

// Render the template
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('theme_remui_kids/elementary_myreports_page', $templatecontext);
echo $OUTPUT->footer();
