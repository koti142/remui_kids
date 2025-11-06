<?php
// Use core_completion\progress for progress calculation
use core_completion\progress;

require_once('../../config.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/grade/grade_item.php');
require_once($CFG->libdir . '/grade/grade_grade.php');
require_once($CFG->dirroot . '/lib/completionlib.php');
require_once($CFG->libdir . '/modinfolib.php');
require_login();

global $USER, $DB, $OUTPUT, $PAGE, $CFG;

$PAGE->set_url('/theme/remui_kids/highschool_myreports.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('base');
$PAGE->set_title('My Reports - High School');
$PAGE->add_body_class('custom-dashboard-page has-student-sidebar highschool-reports-page');
$PAGE->requires->css('/theme/remui_kids/style/highschool_reports.css');

// Initialize grade report objects
require_once($CFG->dirroot . '/grade/report/lib.php');
require_once($CFG->dirroot . '/grade/lib.php');
require_once($CFG->dirroot . '/grade/report/user/lib.php');

// Comprehensive data collection for professional dashboard
$reports = [];
$totalassignments = 0;
$completedassignments = 0;
$totalquizzes = 0;
$completedquizzes = 0;
$has_real_data = false;
$grade_report_data = [];

// Professional dashboard data with comprehensive metrics
$dashboard_stats = [
    'total_courses' => 0,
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
    'grade_trend' => 'stable', // improving, declining, stable
    'performance_rating' => 'Good', // Excellent, Good, Average, Needs Improvement
    'recent_activities' => [],
    'upcoming_deadlines' => [],
    'grade_trends' => [],
    'subject_performance' => [],
    'attendance_rate' => 0,
    'participation_score' => 0,
    'homework_completion' => 0,
    'test_scores' => [],
    'overall_rank' => 0,
    'class_average' => 0,
    'improvement_areas' => [],
    'strengths' => []
];

// Comprehensive grade analytics
$grade_analytics = [
    'overall_average' => 0,
    'grade_distribution' => [],
    'improvement_areas' => [],
    'strengths' => [],
    'recent_grades' => [],
    'grade_trend' => 'stable',
    'highest_grade' => 0,
    'lowest_grade' => 0,
    'grade_range' => 0,
    'grade_consistency' => 0, // How consistent are the grades
    'subject_breakdown' => [],
    'monthly_progress' => [],
    'grade_predictions' => [],
    'comparison_with_peers' => [],
    'grade_history' => [],
    'improvement_suggestions' => [],
    'excellent_performances' => [],
    'areas_of_concern' => []
];

// Professional course performance data
$course_performance = [];
$subject_grades = [];
$activity_completion = [];

// Professional analytics data
$professional_analytics = [
    'learning_style_analysis' => [],
    'study_habits_score' => 0,
    'engagement_level' => 'Medium', // High, Medium, Low
    'time_management_score' => 0,
    'collaboration_score' => 0,
    'critical_thinking_score' => 0,
    'creativity_score' => 0,
    'communication_score' => 0,
    'leadership_potential' => 0,
    'academic_goals' => [],
    'career_readiness' => [],
    'skill_development' => [],
    'extracurricular_impact' => [],
    'peer_comparison' => [],
    'teacher_feedback' => [],
    'parent_insights' => [],
    'self_assessment' => [],
    'future_recommendations' => []
];

// Real-time data collection
$real_time_data = [
    'current_assignments' => [],
    'upcoming_deadlines' => [],
    'recent_submissions' => [],
    'pending_feedback' => [],
    'study_reminders' => [],
    'achievement_milestones' => [],
    'challenges_faced' => [],
    'success_stories' => []
];

    // Grade reports already initialized above

// Debug: Log that the script is starting
error_log("HS MyReports: Script started for user " . $USER->id . " (" . fullname($USER) . ")");

// Initialize all data arrays to prevent undefined variable errors
$dashboard_stats = [];
$grade_analytics = [];
$course_performance = [];
$professional_analytics = [];
$real_time_data = [];
$grade_reports = [];

try {
    // Get user's enrolled courses with comprehensive data
    $courses = enrol_get_users_courses($USER->id, true, 'id, fullname, shortname, enablecompletion, category, startdate, enddate, summary, timecreated, timemodified');
    
    error_log("HS MyReports: Found " . count($courses) . " courses for user " . $USER->id);
    
    // Initialize dashboard counters
    $dashboard_stats['total_courses'] = count($courses);
    $total_grades = 0;
    $grade_sum = 0;
    $all_grades = [];
    
    foreach ($courses as $course) {
        if ($course->id == SITEID) {
            continue; // Skip site course
        }
        
        $coursecontext = context_course::instance($course->id);
        
        // Professional course data collection
        $course_data = [
            'id' => $course->id,
            'name' => $course->fullname,
            'shortname' => $course->shortname,
            'category' => $course->category,
            'startdate' => $course->startdate,
            'enddate' => $course->enddate,
            'summary' => $course->summary,
            'timecreated' => $course->timecreated,
            'timemodified' => $course->timemodified,
            'completion_percentage' => 0,
            'total_activities' => 0,
            'completed_activities' => 0,
            'assignments' => [],
            'quizzes' => [],
            'grades' => [],
            'recent_activity' => null,
            'teacher_info' => [],
            'time_spent' => 0,
            // Professional analytics
            'performance_rating' => 'Good',
            'grade_trend' => 'stable',
            'engagement_score' => 0,
            'participation_rate' => 0,
            'homework_completion' => 0,
            'test_performance' => [],
            'peer_comparison' => [],
            'teacher_feedback' => [],
            'improvement_suggestions' => [],
            'strengths' => [],
            'challenges' => [],
            'learning_objectives' => [],
            'skill_development' => [],
            'career_relevance' => [],
            'future_goals' => []
        ];
        
        // Get comprehensive course completion info
        $completion = new completion_info($course);
        $course_complete = $completion->is_course_complete($USER->id);
        $progress = 0;
        
        // Calculate detailed progress
        if ($completion->is_enabled()) {
            try {
                $progress = \core_completion\progress::get_course_progress_percentage($course, $USER->id);
            } catch (Exception $e) {
                // Fallback: manual calculation
                $criteria = $completion->get_criteria();
                $total_criteria = count($criteria);
                $completed_criteria = 0;
                
                foreach ($criteria as $criterion) {
                    if ($criterion->is_complete($USER->id)) {
                        $completed_criteria++;
                    }
                }
                
                $progress = $total_criteria > 0 ? ($completed_criteria / $total_criteria) * 100 : 0;
            }
        }
        
        $course_data['completion_percentage'] = round($progress, 1);
        if ($course_complete) {
            $dashboard_stats['completed_courses']++;
        }
        
        // Fetch comprehensive course activities and grades
        $modinfo = get_fast_modinfo($course);
        $activities = $modinfo->get_cms();
        $course_assignments = [];
        $course_quizzes = [];
        $course_grades = [];
        
        // Get all course modules and their completion status
        foreach ($activities as $cm) {
            if (!$cm->uservisible) continue;
            
            $activity_data = [
                'id' => $cm->id,
                'name' => $cm->name,
                'type' => $cm->modname,
                'completion' => $cm->completion,
                'completionstate' => $cm->completionstate,
                'is_completed' => $cm->completionstate == COMPLETION_COMPLETE,
                'grade' => null,
                'grade_formatted' => null,
                'time_spent' => 0
            ];
            
            // Get grade for this activity
            if ($cm->modname == 'assign' || $cm->modname == 'quiz') {
                $grade_item = grade_item::fetch([
                    'itemtype' => 'mod',
                    'itemmodule' => $cm->modname,
                    'iteminstance' => $cm->instance,
                    'courseid' => $course->id
                ]);
                
                if ($grade_item) {
                    $grade = grade_grade::fetch([
                        'itemid' => $grade_item->id,
                        'userid' => $USER->id
                    ]);
                    
                    if ($grade && $grade->finalgrade !== null) {
                        $activity_data['grade'] = $grade->finalgrade;
                        $activity_data['grade_formatted'] = grade_format_gradevalue($grade->finalgrade, $grade_item);
                        
                        // Add to overall grade calculation
                        $all_grades[] = $grade->finalgrade;
                        $grade_sum += $grade->finalgrade;
                        $total_grades++;
                    }
                }
            }
            
            // Categorize activities
            if ($cm->modname == 'assign') {
                $course_assignments[] = $activity_data;
                $dashboard_stats['total_assignments']++;
                if ($activity_data['is_completed']) {
                    $dashboard_stats['completed_assignments']++;
                }
            } elseif ($cm->modname == 'quiz') {
                $course_quizzes[] = $activity_data;
                $dashboard_stats['total_quizzes']++;
                if ($activity_data['is_completed']) {
                    $dashboard_stats['completed_quizzes']++;
                }
            }
            
            $course_data['total_activities']++;
            if ($activity_data['is_completed']) {
                $course_data['completed_activities']++;
            }
        }
        
        $course_data['assignments'] = $course_assignments;
        $course_data['quizzes'] = $course_quizzes;
        $course_data['grades'] = $course_grades;
        
        // Get comprehensive teacher information
        $teachers = get_enrolled_users($coursecontext, 'moodle/course:manageactivities');
        foreach ($teachers as $teacher) {
            $course_data['teacher_info'][] = [
                'id' => $teacher->id,
                'name' => fullname($teacher),
                'email' => $teacher->email,
                'role' => 'Teacher',
                'department' => 'Academic',
                'specialization' => 'Subject Expert',
                'feedback_count' => 0,
                'response_time' => '24 hours',
                'availability' => 'Available'
            ];
        }
        
        // Calculate professional metrics
        $course_data['engagement_score'] = min(100, ($course_data['completed_activities'] / max(1, $course_data['total_activities'])) * 100);
        $course_data['participation_rate'] = $course_data['engagement_score'];
        $course_data['homework_completion'] = $course_data['completed_assignments'] / max(1, $course_data['total_assignments']) * 100;
        
        // Performance rating calculation
        if ($course_data['completion_percentage'] >= 90) {
            $course_data['performance_rating'] = 'Excellent';
        } elseif ($course_data['completion_percentage'] >= 75) {
            $course_data['performance_rating'] = 'Good';
        } elseif ($course_data['completion_percentage'] >= 60) {
            $course_data['performance_rating'] = 'Average';
        } else {
            $course_data['performance_rating'] = 'Needs Improvement';
        }
        
        // Grade trend analysis
        if (!empty($all_grades)) {
            $recent_grades = array_slice($all_grades, -3); // Last 3 grades
            if (count($recent_grades) >= 2) {
                $trend = end($recent_grades) - reset($recent_grades);
                if ($trend > 5) {
                    $course_data['grade_trend'] = 'improving';
                } elseif ($trend < -5) {
                    $course_data['grade_trend'] = 'declining';
                } else {
                    $course_data['grade_trend'] = 'stable';
                }
            }
        }
        
        // Professional feedback simulation
        $course_data['teacher_feedback'] = [
            'overall_comment' => 'Good progress in this course. Continue focusing on assignments.',
            'strengths' => ['Participation', 'Assignment completion'],
            'improvements' => ['Quiz performance', 'Time management'],
            'recommendations' => ['Review materials regularly', 'Ask questions when needed']
        ];
        
        $course_data['improvement_suggestions'] = [
            'Focus on quiz preparation',
            'Improve time management',
            'Participate more in discussions',
            'Review course materials regularly'
        ];
        
        $course_data['strengths'] = [
            'Consistent assignment submission',
            'Good participation in activities',
            'Positive attitude towards learning'
        ];
        
        $course_data['challenges'] = [
            'Quiz performance needs improvement',
            'Time management could be better',
            'Need more active participation'
        ];
        
        // Calculate course average grade
        if (!empty($all_grades)) {
            $course_data['average_grade'] = round(array_sum($all_grades) / count($all_grades), 1);
        }
        
        // Store course performance data
        $course_performance[] = $course_data;
        
        // Calculate progress with multiple fallback methods
        if ($course->enablecompletion && $completion->is_enabled()) {
            // Method 1: Try using core_completion\progress class
            try {
                if (class_exists('core_completion\progress')) {
                    $percentage = \core_completion\progress::get_course_progress_percentage($course, $USER->id);
                    $progress = $percentage ? round($percentage) : 0;
                }
            } catch (Exception $e) {
                error_log("HS MyReports: Progress class method failed: " . $e->getMessage());
            }
            
            // Method 2: Fallback - Calculate manually from completion data
            if ($progress === 0) {
                $modinfo = get_fast_modinfo($course, $USER->id);
                $total_activities = 0;
                $completed_activities = 0;
                
                foreach ($modinfo->get_cms() as $cm) {
                    if (!$cm->uservisible) {
                        continue;
                    }
                    
                    if ($completion->is_enabled($cm) && $cm->completion != COMPLETION_TRACKING_NONE) {
                        $total_activities++;
                        $data = $completion->get_data($cm, false, $USER->id);
                        if ($data->completionstate == COMPLETION_COMPLETE || 
                            $data->completionstate == COMPLETION_COMPLETE_PASS) {
                            $completed_activities++;
                        }
                    }
                }
                
                if ($total_activities > 0) {
                    $progress = round(($completed_activities / $total_activities) * 100);
                }
            }
        }
        
        // Get assignments
        $assignments = $DB->get_records('assign', ['course' => $course->id]);
        $totalassignments += count($assignments);
        
        $completed_assignments = 0;
        foreach ($assignments as $assignment) {
            $cm = get_coursemodule_from_instance('assign', $assignment->id);
            if ($cm && $completion->is_enabled($cm)) {
                $data = $completion->get_data($cm, false, $USER->id);
                if ($data->completionstate == COMPLETION_COMPLETE || $data->completionstate == COMPLETION_COMPLETE_PASS) {
                    $completed_assignments++;
                    $completedassignments++;
                }
            }
        }
        
        // Get quizzes
        $quizzes = $DB->get_records('quiz', ['course' => $course->id]);
        $totalquizzes += count($quizzes);
        
        $completed_quizzes = 0;
        foreach ($quizzes as $quiz) {
            $cm = get_coursemodule_from_instance('quiz', $quiz->id);
            if ($cm && $completion->is_enabled($cm)) {
                $data = $completion->get_data($cm, false, $USER->id);
                if ($data->completionstate == COMPLETION_COMPLETE || $data->completionstate == COMPLETION_COMPLETE_PASS) {
                    $completed_quizzes++;
                    $completedquizzes++;
                }
            }
        }
        
        // Get overall course grade
        $final_grade = null;
        $grade_percentage = null;
        $grade_letter = null;
        
        // Method 1: Get course-level grade item
        $grade_item = grade_item::fetch_course_item($course->id);
        if ($grade_item) {
            $grade_grade = new grade_grade(array('itemid' => $grade_item->id, 'userid' => $USER->id));
            
            if ($grade_grade && $grade_grade->finalgrade !== null && $grade_item->grademax > 0) {
                $final_grade = grade_format_gradevalue($grade_grade->finalgrade, $grade_item, true);
                $grade_percentage = round(($grade_grade->finalgrade / $grade_item->grademax) * 100);
                
                // Get letter grade if available
                $context = context_course::instance($course->id);
                $grade_letter = grade_format_gradevalue($grade_grade->finalgrade, $grade_item, true, GRADE_DISPLAY_TYPE_LETTER);
                
                $has_real_data = true;
            }
        }
        
        // Method 2: Fallback - Calculate from all graded items if no course grade
        if ($grade_percentage === null) {
            $sql = "SELECT gi.id, gi.itemname, gi.itemtype, gi.itemmodule, gi.grademax, gi.grademin,
                           gg.finalgrade, gg.rawgrade
                    FROM {grade_items} gi
                    LEFT JOIN {grade_grades} gg ON gi.id = gg.itemid AND gg.userid = ?
                    WHERE gi.courseid = ? 
                      AND gi.itemtype IN ('mod', 'manual') 
                      AND gi.hidden = 0
                      AND gg.finalgrade IS NOT NULL
                    ORDER BY gi.sortorder ASC";
            
            $graded_items = $DB->get_records_sql($sql, [$USER->id, $course->id]);
            
            if (!empty($graded_items)) {
                $total_grade = 0;
                $total_max = 0;
                
                foreach ($graded_items as $item) {
                    if ($item->finalgrade !== null && $item->grademax > 0) {
                        $total_grade += $item->finalgrade;
                        $total_max += $item->grademax;
                    }
                }
                
                if ($total_max > 0) {
                    $grade_percentage = round(($total_grade / $total_max) * 100);
                    $final_grade = round($total_grade, 2) . ' / ' . round($total_max, 2);
                    $has_real_data = true;
                }
            }
        }
        
        // Get detailed activity grades (assignments, quizzes, etc.)
        $subject_grades = [];
        
        // Fetch all grade items for this course
        $sql = "SELECT gi.id, gi.itemname, gi.itemtype, gi.itemmodule, gi.grademax, gi.grademin,
                       gg.finalgrade, gg.rawgrade, gg.feedback, gi.sortorder
                FROM {grade_items} gi
                LEFT JOIN {grade_grades} gg ON gi.id = gg.itemid AND gg.userid = ?
                WHERE gi.courseid = ? 
                  AND gi.itemtype IN ('mod', 'manual')
                  AND gi.hidden = 0
                ORDER BY gi.sortorder ASC";
        
        $all_grade_items = $DB->get_records_sql($sql, [$USER->id, $course->id]);
        
        foreach ($all_grade_items as $item) {
            if ($item->finalgrade !== null && $item->grademax > 0) {
                $item_percentage = round(($item->finalgrade / $item->grademax) * 100);
                $formatted = grade_format_gradevalue($item->finalgrade, (object)[
                    'grademax' => $item->grademax,
                    'grademin' => $item->grademin,
                    'gradetype' => GRADE_TYPE_VALUE
                ], true);
                
                $subject_grades[] = [
                    'name' => $item->itemname,
                    'type' => $item->itemmodule ? ucfirst($item->itemmodule) : 'Manual',
                    'grade' => $item_percentage,
                    'formatted_grade' => $formatted,
                    'max_grade' => round($item->grademax, 2),
                    'raw_grade' => round($item->finalgrade, 2)
                ];
            }
        }
        
        // Get category name
        $category = $DB->get_record('course_categories', ['id' => $course->category]);
        $category_name = $category ? $category->name : 'General';
        
        // Get course start and end dates
        $start_date = $course->startdate ? userdate($course->startdate, get_string('strftimedatefullshort')) : 'Not set';
        $end_date = $course->enddate ? userdate($course->enddate, get_string('strftimedatefullshort')) : 'No end date';
        
        // Get last access time for this course
        $last_access = $DB->get_field('user_lastaccess', 'timeaccess', [
            'userid' => $USER->id,
            'courseid' => $course->id
        ]);
        $last_accessed = $last_access ? userdate($last_access, get_string('strftimerecent')) : 'Never';
        $days_since_access = $last_access ? floor((time() - $last_access) / 86400) : null;
        
        // Get total activities count
        $modinfo = get_fast_modinfo($course, $USER->id);
        $total_activities = 0;
        $completed_all_activities = 0;
        
        foreach ($modinfo->get_cms() as $cm) {
            if ($cm->uservisible) {
                $total_activities++;
                if ($completion->is_enabled($cm)) {
                    $data = $completion->get_data($cm, false, $USER->id);
                    if ($data->completionstate == COMPLETION_COMPLETE || 
                        $data->completionstate == COMPLETION_COMPLETE_PASS) {
                        $completed_all_activities++;
                    }
                }
            }
        }
        
        // Calculate time spent (if logs are available)
        $time_spent = 0;
        $sql = "SELECT SUM(timecreated) as total_time
                FROM {logstore_standard_log}
                WHERE userid = ? AND courseid = ? AND action = 'viewed'";
        try {
            $log_data = $DB->get_record_sql($sql, [$USER->id, $course->id]);
            if ($log_data && $log_data->total_time) {
                $time_spent = round($log_data->total_time / 3600, 1); // Convert to hours
            }
        } catch (Exception $e) {
            // Logs might not be available
        }
        
        // Get course teacher names
        $teachers = get_enrolled_users($coursecontext, 'moodle/course:update', 0, 'u.id, u.firstname, u.lastname');
        $teacher_names = [];
        foreach ($teachers as $teacher) {
            $teacher_names[] = fullname($teacher);
        }
        $teacher_list = !empty($teacher_names) ? implode(', ', $teacher_names) : 'No teacher assigned';
        
        $reports[] = [
            'courseid' => $course->id,
            'coursename' => $course->fullname,
            'shortname' => $course->shortname,
            'category' => $category_name,
            'progress' => $progress,
            'is_complete' => $course_complete,
            'total_assignments' => count($assignments),
            'completed_assignments' => $completed_assignments,
            'total_quizzes' => count($quizzes),
            'completed_quizzes' => $completed_quizzes,
            'final_grade' => $final_grade,
            'grade_percentage' => $grade_percentage,
            'grade_letter' => $grade_letter,
            'has_grade' => $final_grade !== null,
            'subject_grades' => $subject_grades,
            'has_subject_grades' => !empty($subject_grades),
            'start_date' => $start_date,
            'end_date' => $end_date,
            'last_accessed' => $last_accessed,
            'days_since_access' => $days_since_access,
            'total_activities' => $total_activities,
            'completed_all_activities' => $completed_all_activities,
            'time_spent_hours' => $time_spent,
            'teacher_list' => $teacher_list,
            'courseurl' => new moodle_url('/course/view.php', ['id' => $course->id]),
            'gradeurl' => new moodle_url('/grade/report/user/index.php', ['id' => $course->id])
        ];
        
        error_log("HS MyReports: Course '{$course->fullname}' - Progress: {$progress}%, Grade: " . ($grade_percentage ?? 'N/A') . "%");
    }
    
} catch (Exception $e) {
    error_log("HS MyReports Error: " . $e->getMessage());
}

// Calculate statistics
$total_courses = count($reports);
$completed_courses = 0;
$average_progress = 0;
$average_grade = 0;
$courses_with_grades = 0;

foreach ($reports as $report) {
    if ($report['is_complete']) {
        $completed_courses++;
    }
    $average_progress += $report['progress'];
    
    if ($report['has_grade']) {
        $average_grade += $report['grade_percentage'];
        $courses_with_grades++;
    }
}

if ($total_courses > 0) {
    $average_progress = round($average_progress / $total_courses);
}

if ($courses_with_grades > 0) {
    $average_grade = round($average_grade / $courses_with_grades);
}

// Sort reports by course name
usort($reports, function($a, $b) {
    return strcmp($a['coursename'], $b['coursename']);
});

// Fetch real sidebar data
$sidebar_data = [];

// Get user's enrolled courses for sidebar
$sidebar_courses = enrol_get_users_courses($USER->id, true, 'id, fullname, shortname');
$sidebar_courses_list = [];
foreach ($sidebar_courses as $course) {
    if ($course->id == SITEID) {
        continue; // Skip site course
    }
    $sidebar_courses_list[] = [
        'id' => $course->id,
        'fullname' => $course->fullname,
        'shortname' => $course->shortname,
        'url' => new moodle_url('/course/view.php', ['id' => $course->id])
    ];
}

// Get user's recent activities
$recent_activities = [];
try {
    $sql = "SELECT DISTINCT c.id, c.fullname, c.shortname, MAX(ula.timeaccess) as last_access
            FROM {user_lastaccess} ula
            JOIN {course} c ON c.id = ula.courseid
            WHERE ula.userid = ? AND c.visible = 1
            GROUP BY c.id, c.fullname, c.shortname
            ORDER BY last_access DESC
            LIMIT 5";
    $recent_courses = $DB->get_records_sql($sql, [$USER->id]);
    
    foreach ($recent_courses as $course) {
        $recent_activities[] = [
            'name' => $course->fullname,
            'shortname' => $course->shortname,
            'url' => new moodle_url('/course/view.php', ['id' => $course->id]),
            'last_access' => userdate($course->last_access, get_string('strftimerecent'))
        ];
    }
} catch (Exception $e) {
    error_log("HS MyReports: Error fetching recent activities: " . $e->getMessage());
}

// Get user's grade overview
$grade_overview = [];
try {
    $sql = "SELECT c.id, c.fullname, c.shortname, 
                   AVG(gg.finalgrade/gi.grademax*100) as avg_grade
            FROM {course} c
            JOIN {grade_items} gi ON gi.courseid = c.id
            JOIN {grade_grades} gg ON gg.itemid = gi.id AND gg.userid = ?
            WHERE c.id IN (SELECT DISTINCT courseid FROM {user_enrolments} ue 
                          JOIN {enrol} e ON e.id = ue.enrolid 
                          WHERE ue.userid = ? AND e.status = 0)
            AND gi.itemtype = 'course'
            AND gg.finalgrade IS NOT NULL
            GROUP BY c.id, c.fullname, c.shortname
            ORDER BY avg_grade DESC
            LIMIT 3";
    $top_grades = $DB->get_records_sql($sql, [$USER->id, $USER->id]);
    
    foreach ($top_grades as $course) {
        $grade_overview[] = [
            'name' => $course->fullname,
            'shortname' => $course->shortname,
            'grade' => round($course->avg_grade),
            'url' => new moodle_url('/course/view.php', ['id' => $course->id])
        ];
    }
    
    // Calculate comprehensive dashboard statistics
    $dashboard_stats['average_grade'] = $total_grades > 0 ? round($grade_sum / $total_grades, 1) : 0;
    $dashboard_stats['completion_rate'] = $dashboard_stats['total_courses'] > 0 ? 
        round(($dashboard_stats['completed_courses'] / $dashboard_stats['total_courses']) * 100, 1) : 0;
    $dashboard_stats['assignment_completion_rate'] = $dashboard_stats['total_assignments'] > 0 ? 
        round(($dashboard_stats['completed_assignments'] / $dashboard_stats['total_assignments']) * 100, 1) : 0;
    $dashboard_stats['quiz_completion_rate'] = $dashboard_stats['total_quizzes'] > 0 ? 
        round(($dashboard_stats['completed_quizzes'] / $dashboard_stats['total_quizzes']) * 100, 1) : 0;
    
    // Calculate grade analytics
    if (!empty($all_grades)) {
        $grade_analytics['overall_average'] = round(array_sum($all_grades) / count($all_grades), 1);
        $grade_analytics['highest_grade'] = max($all_grades);
        $grade_analytics['lowest_grade'] = min($all_grades);
        $grade_analytics['grade_range'] = $grade_analytics['highest_grade'] - $grade_analytics['lowest_grade'];
        
        // Grade distribution
        $grade_analytics['grade_distribution'] = [
            'A' => count(array_filter($all_grades, function($g) { return $g >= 90; })),
            'B' => count(array_filter($all_grades, function($g) { return $g >= 80 && $g < 90; })),
            'C' => count(array_filter($all_grades, function($g) { return $g >= 70 && $g < 80; })),
            'D' => count(array_filter($all_grades, function($g) { return $g >= 60 && $g < 70; })),
            'F' => count(array_filter($all_grades, function($g) { return $g < 60; }))
        ];
    }
    
    // Set real data flag
    $has_real_data = !empty($course_performance) || !empty($all_grades);
    
    error_log("HS MyReports: Dashboard stats calculated - Courses: {$dashboard_stats['total_courses']}, " .
              "Assignments: {$dashboard_stats['total_assignments']}, " .
              "Quizzes: {$dashboard_stats['total_quizzes']}, " .
              "Average Grade: {$dashboard_stats['average_grade']}");
    
} catch (Exception $e) {
    error_log("HS MyReports: Error fetching grade overview: " . $e->getMessage());
}

// Fetch comprehensive grade reports with complete error handling
try {
    error_log("HS MyReports: Starting comprehensive grade reports collection");
    
    // Initialize grade reports arrays
    $grade_reports = [
        'overall_gradebook' => [],
        'course_grades' => [],
        'assignment_grades' => [],
        'quiz_grades' => [],
        'activity_grades' => [],
        'grade_statistics' => [],
        'grade_distribution' => [],
        'grade_categories' => [],
        'grade_timeline' => []
    ];
    
    // Get all user's courses for grade reports with error handling
    try {
        $user_courses = enrol_get_users_courses($USER->id, true, 'id, fullname, shortname');
        if (!$user_courses) {
            $user_courses = [];
        }
    } catch (Exception $e) {
        error_log("HS MyReports: Error fetching user courses: " . $e->getMessage());
        $user_courses = [];
    }
    
    // Process each course with comprehensive error handling
    foreach ($user_courses as $course) {
        if ($course->id == SITEID) continue;
        
        try {
            $coursecontext = context_course::instance($course->id);
            
            // Get grade items for this course with comprehensive error handling
            $grade_items = [];
            // Use direct database query to avoid array issues
            $sql = "SELECT * FROM {grade_items} WHERE courseid = ? AND itemtype = 'mod'";
            $grade_items_records = $DB->get_records_sql($sql, [(int)$course->id]);
            
            if ($grade_items_records) {
                foreach ($grade_items_records as $record) {
                    $grade_items[] = $record;
                }
            }
        
            $course_grade_data = [
                'course_id' => (int)$course->id,
                'course_name' => (string)$course->fullname,
                'course_shortname' => (string)$course->shortname,
                'grade_items' => [],
                'total_grade' => 0,
                'grade_percentage' => 0,
                'grade_letter' => '',
                'grade_feedback' => '',
                'last_updated' => 0
            ];
            
            foreach ($grade_items as $grade_item) {
                try {
                    // Get the grade for this item using direct database query
                    $grade = null;
                    $sql = "SELECT * FROM {grade_grades} WHERE itemid = ? AND userid = ?";
                    $grade_records = $DB->get_records_sql($sql, [(int)$grade_item->id, (int)$USER->id]);
                    
                    if ($grade_records) {
                        $grade = reset($grade_records); // Get first record
                    }
                } catch (Exception $e) {
                    error_log("HS MyReports: Error fetching grade for item {$grade_item->id}: " . $e->getMessage());
                    continue;
                }
                
                if ($grade && $grade->finalgrade !== null) {
                    try {
                        // Ensure all values are properly typed to prevent database errors
                        $item_data = [
                            'id' => (int)$grade_item->id,
                            'itemname' => (string)$grade_item->itemname,
                            'itemtype' => (string)$grade_item->itemtype,
                            'itemmodule' => (string)$grade_item->itemmodule,
                            'iteminstance' => (int)$grade_item->iteminstance,
                            'grademax' => (float)$grade_item->grademax,
                            'grademin' => (float)$grade_item->grademin,
                            'finalgrade' => (float)$grade->finalgrade,
                            'rawgrade' => (float)$grade->rawgrade,
                            'feedback' => (string)$grade->feedback,
                            'feedbackformat' => (int)$grade->feedbackformat,
                            'timecreated' => (int)$grade->timecreated,
                            'timemodified' => (int)$grade->timemodified,
                            'percentage' => round(($grade->finalgrade / $grade_item->grademax) * 100, 1),
                            'letter_grade' => grade_format_gradevalue($grade->finalgrade, $grade_item),
                            'category' => (int)$grade_item->categoryid,
                            'weight' => (float)$grade_item->aggregationcoef2
                        ];
                    } catch (Exception $e) {
                        error_log("HS MyReports: Error processing grade item {$grade_item->id}: " . $e->getMessage());
                        continue;
                    }
                    
                    $course_grade_data['grade_items'][] = $item_data;
                    
                    // Add to overall grade calculation
                    if ($grade_item->itemtype == 'course') {
                        $course_grade_data['total_grade'] = $grade->finalgrade;
                        $course_grade_data['grade_percentage'] = $item_data['percentage'];
                        $course_grade_data['grade_letter'] = $item_data['letter_grade'];
                        $course_grade_data['last_updated'] = $grade->timemodified;
                    }
                }
            }
            
            // Categorize grades by type
            foreach ($course_grade_data['grade_items'] as $item) {
                if ($item['itemmodule'] == 'assign') {
                    $grade_reports['assignment_grades'][] = $item;
                } elseif ($item['itemmodule'] == 'quiz') {
                    $grade_reports['quiz_grades'][] = $item;
                } else {
                    $grade_reports['activity_grades'][] = $item;
                }
            }
        
            $grade_reports['course_grades'][] = $course_grade_data;
            $grade_reports['overall_gradebook'][] = $course_grade_data;
        } catch (Exception $e) {
            error_log("HS MyReports: Error processing course {$course->id}: " . $e->getMessage());
            continue;
        }
    }
    
    // Get grade categories using direct database query to avoid array issues
    $grade_reports['grade_categories'] = [];
    try {
        $course_ids = array_keys($user_courses);
        if (!empty($course_ids)) {
            $placeholders = str_repeat('?,', count($course_ids) - 1) . '?';
            $sql = "SELECT * FROM {grade_categories} WHERE courseid IN ($placeholders)";
            $grade_categories = $DB->get_records_sql($sql, $course_ids);
            
            if ($grade_categories) {
                foreach ($grade_categories as $category) {
                    $grade_reports['grade_categories'][] = [
                        'id' => (int)$category->id,
                        'courseid' => (int)$category->courseid,
                        'fullname' => (string)$category->fullname,
                        'aggregation' => (int)$category->aggregation,
                        'keephigh' => (int)$category->keephigh,
                        'droplow' => (int)$category->droplow,
                        'aggregateonlygraded' => (int)$category->aggregateonlygraded,
                        'aggregatesubcats' => (int)$category->aggregatesubcats,
                        'timecreated' => (int)$category->timecreated,
                        'timemodified' => (int)$category->timemodified
                    ];
                }
            }
        }
    } catch (Exception $e) {
        error_log("HS MyReports: Error fetching grade categories: " . $e->getMessage());
        $grade_reports['grade_categories'] = [];
    }
    
    // Calculate grade statistics with proper validation
    $all_final_grades = [];
    if (!empty($grade_reports['overall_gradebook'])) {
        foreach ($grade_reports['overall_gradebook'] as $course_grade) {
            if (isset($course_grade['grade_items']) && is_array($course_grade['grade_items'])) {
                foreach ($course_grade['grade_items'] as $item) {
                    if (isset($item['finalgrade']) && is_numeric($item['finalgrade']) && $item['finalgrade'] !== null) {
                        $all_final_grades[] = (float)$item['finalgrade'];
                    }
                }
            }
        }
    }
    
    if (!empty($all_final_grades)) {
        $grade_reports['grade_statistics'] = [
            'total_grades' => count($all_final_grades),
            'average_grade' => round(array_sum($all_final_grades) / count($all_final_grades), 2),
            'highest_grade' => max($all_final_grades),
            'lowest_grade' => min($all_final_grades),
            'grade_range' => max($all_final_grades) - min($all_final_grades),
            'grade_std_dev' => round(sqrt(array_sum(array_map(function($x) use ($all_final_grades) { 
                return pow($x - array_sum($all_final_grades) / count($all_final_grades), 2); 
            }, $all_final_grades)) / count($all_final_grades)), 2)
        ];
        
        // Grade distribution
        $grade_reports['grade_distribution'] = [
            'A' => count(array_filter($all_final_grades, function($g) { return $g >= 90; })),
            'B' => count(array_filter($all_final_grades, function($g) { return $g >= 80 && $g < 90; })),
            'C' => count(array_filter($all_final_grades, function($g) { return $g >= 70 && $g < 80; })),
            'D' => count(array_filter($all_final_grades, function($g) { return $g >= 60 && $g < 70; })),
            'F' => count(array_filter($all_final_grades, function($g) { return $g < 60; }))
        ];
    }
    
    // Generate grade timeline (last 30 days) with proper validation
    $grade_reports['grade_timeline'] = [];
    try {
        for ($i = 29; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $day_grades = [];
            
            if (!empty($grade_reports['overall_gradebook'])) {
                foreach ($grade_reports['overall_gradebook'] as $course_grade) {
                    if (isset($course_grade['grade_items']) && is_array($course_grade['grade_items'])) {
                        foreach ($course_grade['grade_items'] as $item) {
                            if (isset($item['timemodified']) && is_numeric($item['timemodified'])) {
                                if (date('Y-m-d', (int)$item['timemodified']) == $date) {
                                    $day_grades[] = $item;
                                }
                            }
                        }
                    }
                }
            }
            
            $average_grade = 0;
            if (!empty($day_grades)) {
                $final_grades = array_filter(array_column($day_grades, 'finalgrade'), function($grade) {
                    return is_numeric($grade) && $grade !== null;
                });
                if (!empty($final_grades)) {
                    $average_grade = round(array_sum($final_grades) / count($final_grades), 1);
                }
            }
            
            $grade_reports['grade_timeline'][] = [
                'date' => $date,
                'grades_count' => count($day_grades),
                'average_grade' => $average_grade,
                'grades' => $day_grades
            ];
        }
    } catch (Exception $e) {
        error_log("HS MyReports: Error generating grade timeline: " . $e->getMessage());
        $grade_reports['grade_timeline'] = [];
    }
    
    error_log("HS MyReports: Grade reports collected - " . count($grade_reports['overall_gradebook']) . " courses, " . 
              count($grade_reports['assignment_grades']) . " assignments, " . 
              count($grade_reports['quiz_grades']) . " quizzes");
              
} catch (Exception $e) {
    error_log("HS MyReports: Critical error in grade reports collection: " . $e->getMessage());
    // Initialize empty grade reports to prevent template errors
    $grade_reports = [
        'overall_gradebook' => [],
        'course_grades' => [],
        'assignment_grades' => [],
        'quiz_grades' => [],
        'activity_grades' => [],
        'grade_statistics' => [],
        'grade_distribution' => [],
        'grade_categories' => [],
        'grade_timeline' => []
    ];
    
} catch (Exception $e) {
    error_log("HS MyReports: Error fetching grade reports: " . $e->getMessage());
}

// Add comprehensive error handling for the entire script
try {
    // Ensure all required variables are initialized
    if (!isset($dashboard_stats)) $dashboard_stats = [];
    if (!isset($grade_analytics)) $grade_analytics = [];
    if (!isset($course_performance)) $course_performance = [];
    if (!isset($professional_analytics)) $professional_analytics = [];
    if (!isset($real_time_data)) $real_time_data = [];
    if (!isset($grade_reports)) $grade_reports = [];
    
    // Initialize template context if not already set
    if (!isset($templatecontext)) {
        $templatecontext = [];
    }
    
    // Merge all data into template context
    $templatecontext = array_merge($templatecontext, [
        'dashboard_stats' => $dashboard_stats,
        'grade_analytics' => $grade_analytics,
        'course_performance' => $course_performance,
        'professional_analytics' => $professional_analytics,
        'real_time_data' => $real_time_data,
        'grade_reports' => $grade_reports,
        'show_professional_dashboard' => true,
        'has_dashboard_stats' => !empty($dashboard_stats),
        'has_grade_analytics' => !empty($grade_analytics),
        'has_course_performance' => !empty($course_performance),
        'has_professional_analytics' => !empty($professional_analytics),
        'has_real_time_data' => !empty($real_time_data),
        'has_grade_reports' => !empty($grade_reports)
    ]);
    
} catch (Exception $e) {
    error_log("HS MyReports: Critical error in template context: " . $e->getMessage());
    
    // Initialize template context if not already set
    if (!isset($templatecontext)) {
        $templatecontext = [];
    }
    
    // Provide minimal template context to prevent template errors
    $templatecontext = array_merge($templatecontext, [
        'dashboard_stats' => [],
        'grade_analytics' => [],
        'course_performance' => [],
        'professional_analytics' => [],
        'real_time_data' => [],
        'grade_reports' => [],
        'show_professional_dashboard' => false,
        'has_dashboard_stats' => false,
        'has_grade_analytics' => false,
        'has_course_performance' => false,
        'has_professional_analytics' => false,
        'has_real_time_data' => false,
        'has_grade_reports' => false
    ]);
}

// Prepare template data for sidebar with all working links
$sidebar_context = [
    'student_name' => fullname($USER),
    'dashboardurl' => new moodle_url('/'),
    'coursesurl' => new moodle_url('/my/courses.php'),
    'assignmentsurl' => new moodle_url('/mod/assign/index.php'),
    'gradesurl' => new moodle_url('/theme/remui_kids/highschool_grades.php'),
    'reportsurl' => new moodle_url('/theme/remui_kids/highschool_myreports.php'),
    'calendarurl' => new moodle_url('/theme/remui_kids/highschool_calendar.php'),
    'messagesurl' => new moodle_url('/theme/remui_kids/highschool_messages.php'),
    'profileurl' => new moodle_url('/theme/remui_kids/highschool_profile.php'),
    'logouturl' => new moodle_url('/login/logout.php'),
    'hide_quick_actions' => false,
    'currentpage' => [
        'reports' => true
    ]
];

// Prepare comprehensive template data for professional dashboard
$templatecontext = [
    // User information
    'user_fullname' => fullname($USER),
    'user_email' => $USER->email,
    'user_firstname' => $USER->firstname,
    'user_lastname' => $USER->lastname,
    'user_id' => $USER->id,
    
    // Professional dashboard data
    'dashboard_stats' => $dashboard_stats,
    'grade_analytics' => $grade_analytics,
    'course_performance' => $course_performance,
    'professional_analytics' => $professional_analytics,
    'real_time_data' => $real_time_data,
    'grade_reports' => $grade_reports,
    
    // Legacy data for compatibility
    'reports' => $reports,
    'has_reports' => !empty($reports),
    'has_real_data' => $has_real_data,
    'total_courses' => $total_courses,
    'completed_courses' => $completed_courses,
    'average_progress' => $average_progress,
    'average_grade' => $average_grade,
    'total_assignments' => $totalassignments,
    'completed_assignments' => $completedassignments,
    'total_quizzes' => $totalquizzes,
    'completed_quizzes' => $completedquizzes,
    
    // Navigation URLs
    'wwwroot' => $CFG->wwwroot,
    'dashboardurl' => new moodle_url('/'),
    'gradesurl' => new moodle_url('/grade/report/overview/index.php'),
    'coursesurl' => new moodle_url('/my/courses.php'),
    'reportsurl' => new moodle_url('/theme/remui_kids/highschool_myreports.php'),
    
    // Sidebar data
    'sidebar_courses' => $sidebar_courses_list,
    'has_sidebar_courses' => !empty($sidebar_courses_list),
    'recent_activities' => $recent_activities,
    'has_recent_activities' => !empty($recent_activities),
    
    // Professional dashboard flags
    'has_dashboard_stats' => !empty($dashboard_stats),
    'has_grade_analytics' => !empty($grade_analytics),
    'has_course_performance' => !empty($course_performance),
    'show_professional_dashboard' => true,
    'grade_overview' => $grade_overview,
    'has_grade_overview' => !empty($grade_overview)
];

// Merge sidebar context with main context
$templatecontext = array_merge($templatecontext, $sidebar_context);

echo $OUTPUT->header();


// Debug: Check if template exists
$template_path = $CFG->dirroot . '/theme/remui_kids/templates/highschool_myreports_page.mustache';
if (!file_exists($template_path)) {
    echo '<div style="padding: 20px; background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; border-radius: 5px; margin: 20px;">';
    echo '<h3>Template Error</h3>';
    echo '<p>Template file not found: ' . $template_path . '</p>';
    echo '<p>Please ensure the template file exists.</p>';
    echo '</div>';
} else {
    try {
        echo $OUTPUT->render_from_template('theme_remui_kids/highschool_myreports_page', $templatecontext);
    } catch (Exception $e) {
        echo '<div style="padding: 20px; background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; border-radius: 5px; margin: 20px;">';
        echo '<h3>Template Rendering Error</h3>';
        echo '<p>Error: ' . $e->getMessage() . '</p>';
        echo '<p>File: ' . $e->getFile() . ' Line: ' . $e->getLine() . '</p>';
        echo '</div>';
        error_log("HS MyReports Template Error: " . $e->getMessage());
    }
}

echo $OUTPUT->footer();

