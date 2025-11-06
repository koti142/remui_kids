<?php
/**
 * Parent Dashboard - Main Page
 * Complete parent dashboard with navigation, sidebar, and all features
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE, $SESSION;

// ========================================
// PARENT ACCESS CONTROL - CRITICAL!
// Only users with parent role can access this dashboard
// ========================================
$parent_role = $DB->get_record('role', ['shortname' => 'parent']);
$system_context = context_system::instance();

$is_parent = false;
if ($parent_role) {
    // Check if user has parent role in system context
    $is_parent = user_has_role_assignment($USER->id, $parent_role->id, $system_context->id);
    
    // Also check if user has parent role in any user context (assigned to specific children)
    if (!$is_parent) {
        $parent_assignments = $DB->get_records_sql(
            "SELECT ra.id 
             FROM {role_assignments} ra
             JOIN {context} ctx ON ctx.id = ra.contextid
             WHERE ra.userid = ?
             AND ra.roleid = ?
             AND ctx.contextlevel = ?",
            [$USER->id, $parent_role->id, CONTEXT_USER]
        );
        $is_parent = !empty($parent_assignments);
    }
}

// Deny access if not a parent
if (!$is_parent) {
    $redirect_url = new moodle_url('/');
    
    // If user is a student, redirect to student dashboard
    $student_role = $DB->get_record('role', ['shortname' => 'student']);
    if ($student_role && user_has_role_assignment($USER->id, $student_role->id, $system_context->id)) {
        $redirect_url = new moodle_url('/my/');
    }
    
    // Show error message and redirect
    redirect(
        $redirect_url,
        get_string('nopermissions', 'error', 'Access parent dashboard'),
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

// Include child session manager
require_once('lib/child_session.php');

// Debug mode - set to true to see debugging information
$debug_mode = optional_param('debug', 0, PARAM_INT);

// Get/Set selected child (persists across pages)
$selected_child_id = get_selected_child();

// Debug: Show what's selected
if ($debug_mode) {
    echo "<div style='background: #fef3c7; border: 2px solid #f59e0b; padding: 15px; margin: 20px; border-radius: 8px;'>";
    echo "<h3 style='margin: 0 0 10px 0; color: #92400e;'>DEBUG: Child Selection</h3>";
    echo "<p><strong>Selected Child ID:</strong> " . var_export($selected_child_id, true) . " (Type: " . gettype($selected_child_id) . ")</p>";
    echo "<p><strong>URL Parameter:</strong> " . var_export(optional_param('child', null, PARAM_RAW), true) . "</p>";
    echo "<p><strong>Session Value:</strong> " . var_export($SESSION->parent_selected_child ?? 'NOT SET', true) . "</p>";
    echo "<p><strong>Is Specific Child Selected?</strong> " . (($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0) ? 'YES' : 'NO') . "</p>";
    if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0) {
        $sel_child = null;
        foreach ($children_records as $ch) {
            if ($ch->id == $selected_child_id) {
                $sel_child = $ch;
                break;
            }
        }
        if ($sel_child) {
            echo "<p><strong>Selected Child Name:</strong> " . fullname($sel_child) . "</p>";
            echo "<p><strong>Selected Child Courses:</strong> " . count(enrol_get_users_courses($sel_child->id, true)) . "</p>";
        } else {
            echo "<p style='color: #dc2626;'><strong>ERROR:</strong> Selected child ID not found in children records!</p>";
        }
    }
    echo "</div>";
}

// Set up page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/parent_dashboard.php');
$PAGE->set_title('Parent Dashboard');
$PAGE->set_heading('Parent Dashboard');
$PAGE->set_pagelayout('standard');

// Get user information
$userid = $USER->id;

// ========================================
// FETCH REAL MOODLE DATA
// ========================================

// Get children linked to this parent
$children = [];

// Try multiple methods to find children
$children_records = [];

try {
    // Method 1: IOMAD company_users approach (if table exists)
    if ($DB->get_manager()->table_exists('company_users')) {
        // Get parent's company
        $parent_company = $DB->get_record('company_users', ['userid' => $userid]);
        
        if ($parent_company) {
            // Get all students in same company with parent role assignment
            $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.email, u.timecreated,
                           u.phone1, u.phone2, u.address, u.city, u.country,
                           c.id as cohortid, c.name as cohortname,
                           cu.companyid
                    FROM {user} u
                    INNER JOIN {company_users} cu ON cu.userid = u.id
                    LEFT JOIN {cohort_members} cm ON cm.userid = u.id
                    LEFT JOIN {cohort} c ON c.id = cm.cohortid
                    WHERE cu.companyid = :companyid
                    AND u.id IN (
                        SELECT ctx.instanceid 
                        FROM {role_assignments} ra
                        JOIN {context} ctx ON ctx.id = ra.contextid
                        JOIN {role} r ON r.id = ra.roleid
                        WHERE ra.userid = :parentid
                        AND ctx.contextlevel = :ctxlevel
                        AND r.shortname = 'parent'
                    )
                    AND u.deleted = 0
                    ORDER BY u.firstname, u.lastname";
            
            $children_records = $DB->get_records_sql($sql, [
                'companyid' => $parent_company->companyid,
                'parentid' => $userid,
                'ctxlevel' => CONTEXT_USER
            ]);
        }
    }
    
    // Method 2: Standard Moodle role assignment (if Method 1 found nothing)
    if (empty($children_records)) {
        $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.email, u.timecreated,
                       u.phone1, u.phone2, u.address, u.city, u.country,
                       c.id as cohortid, c.name as cohortname
                FROM {user} u
                LEFT JOIN {cohort_members} cm ON cm.userid = u.id
                LEFT JOIN {cohort} c ON c.id = cm.cohortid
                WHERE u.id IN (
                    SELECT ctx.instanceid 
                    FROM {role_assignments} ra
                    JOIN {context} ctx ON ctx.id = ra.contextid
                    JOIN {role} r ON r.id = ra.roleid
                    WHERE ra.userid = :parentid
                    AND ctx.contextlevel = :ctxlevel
                    AND r.shortname = 'parent'
                )
                AND u.deleted = 0
                ORDER BY u.firstname, u.lastname";
        
        $children_records = $DB->get_records_sql($sql, [
            'parentid' => $userid,
            'ctxlevel' => CONTEXT_USER
        ]);
    }
    
    // If no children found via role assignments, try to get mentees
    if (empty($children_records)) {
        // Get mentees (children) for this parent user
        $sql_mentee = "SELECT u.* 
                       FROM {user} u
                       WHERE u.id IN (
                           SELECT userid FROM {role_assignments} 
                           WHERE contextid IN (
                               SELECT id FROM {context} 
                               WHERE contextlevel = " . CONTEXT_USER . "
                               AND instanceid = :userid
                           )
                       )";
        $children_records = $DB->get_records_sql($sql_mentee, ['userid' => $userid]);
    }
    
    // Professional light blue color palette
    $avatar_colors = ['#60a5fa', '#3b82f6', '#2563eb', '#1d4ed8', '#93c5fd', '#7dd3fc'];
    $color_index = 0;
    
    foreach ($children_records as $child) {
        // Extract grade/class from cohort name if available
        $class = 'N/A';
        $section = 'A';
        if (!empty($child->cohortname)) {
            if (preg_match('/grade[\s]*(\d+)/i', $child->cohortname, $matches)) {
                $class = $matches[1];
            }
            if (preg_match('/section[\s]*([A-Z])/i', $child->cohortname, $matches)) {
                $section = $matches[1];
            }
        }
        
        $children[] = [
            'id' => $child->id,  // ⚠️ CRITICAL: Must have ID for selection!
            'name' => fullname($child),
            'gender' => 'N/A',
            'class' => $class,
            'roll' => str_pad($child->id, 3, '0', STR_PAD_LEFT),
            'section' => $section,
            'admission_id' => 'STU-' . $child->id,
            'admission_date' => date('d M, Y', $child->timecreated),
            'avatar_color' => $avatar_colors[$color_index++ % count($avatar_colors)],
            'course_count' => count(enrol_get_users_courses($child->id, true))
        ];
    }
} catch (Exception $e) {
    // If query fails, set empty array
    debugging('Error fetching children: ' . $e->getMessage());
    if ($debug_mode) {
        echo "<div style='background: #fee2e2; border: 2px solid #ef4444; padding: 20px; margin: 20px; border-radius: 8px;'>";
        echo "<h3 style='color: #991b1b;'>Debug Error:</h3>";
        echo "<p>" . $e->getMessage() . "</p>";
        echo "</div>";
    }
}

// Debug output
if ($debug_mode) {
    echo "<div style='background: #f0f9ff; border: 2px solid #60a5fa; padding: 20px; margin: 20px; border-radius: 8px; position: relative; z-index: 9999;'>";
    echo "<h2 style='color: #1e40af;'>🔍 Debug Information</h2>";
    echo "<p><strong>Parent User ID:</strong> " . $userid . "</p>";
    echo "<p><strong>Parent Name:</strong> " . fullname($USER) . "</p>";
    echo "<p><strong>Parent Email:</strong> " . $USER->email . "</p>";
    
    // Check if Iomad
    $has_company = $DB->get_manager()->table_exists('company_users');
    echo "<p><strong>Iomad Detected:</strong> " . ($has_company ? "YES" : "NO") . "</p>";
    
    if ($has_company) {
        $parent_company = $DB->get_record('company_users', ['userid' => $userid]);
        echo "<p><strong>Parent in Company:</strong> " . ($parent_company ? "YES (ID: " . $parent_company->companyid . ")" : "NO") . "</p>";
    }
    
    echo "<p><strong>Children Found:</strong> " . count($children_records) . "</p>";
    
    if (!empty($children_records)) {
        echo "<table style='width: 100%; border-collapse: collapse; margin: 10px 0;'>";
        echo "<tr style='background: #f3f4f6;'><th style='padding: 10px; border: 1px solid #ddd;'>ID</th><th style='padding: 10px; border: 1px solid #ddd;'>Name</th><th style='padding: 10px; border: 1px solid #ddd;'>Email</th></tr>";
        foreach ($children_records as $c) {
            echo "<tr><td style='padding: 10px; border: 1px solid #ddd;'>" . $c->id . "</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'>" . fullname($c) . "</td>";
            echo "<td style='padding: 10px; border: 1px solid #ddd;'>" . $c->email . "</td></tr>";
        }
        echo "</table>";
    }
    
    echo "<p style='margin-top: 20px;'><a href='debug_parent_children.php' style='background: #60a5fa; color: white; padding: 10px 20px; text-decoration: none; border-radius: 6px; display: inline-block;'>Run Full Diagnostic Tool →</a></p>";
    echo "</div>";
}

// Calculate academic statistics based on selected child
$total_results = 0;
$total_courses = 0;
$total_activities = 0;

// Filter children based on selection for statistics
$stats_children = [];
if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0) {
    // Get stats for selected child only
    if (isset($children_records[$selected_child_id])) {
        $stats_children[$selected_child_id] = $children_records[$selected_child_id];
    }
} else {
    // Get stats for all children
    $stats_children = $children_records;
}

// Get comprehensive activity data for selected children
$all_activity_data = [];
$recent_submissions = [];
$graded_items = [];
$lesson_attempts = [];
$forum_posts = [];

if (!empty($stats_children)) {
    $child_user_ids = array_keys($stats_children);
    list($insql_all, $params_all) = $DB->get_in_or_equal($child_user_ids, SQL_PARAMS_NAMED);
    
    // Get ALL course modules for these children's courses
    foreach ($stats_children as $child) {
        $child_courses = enrol_get_users_courses($child->id, true);
        foreach ($child_courses as $course) {
            // Get all activities/modules in this course
            try {
                $sql_all_modules = "SELECT cm.id, cm.course, cm.instance, m.name as modname,
                                          cm.added, cm.completion, cm.visible
                                   FROM {course_modules} cm
                                   JOIN {modules} m ON m.id = cm.module
                                   WHERE cm.course = :courseid
                                   AND cm.deletioninprogress = 0
                                   ORDER BY cm.added DESC";
                $modules = $DB->get_records_sql($sql_all_modules, ['courseid' => $course->id]);
                
                foreach ($modules as $mod) {
                    // Get module-specific details
                    $module_detail = null;
                    try {
                        if ($mod->modname == 'assign') {
                            $module_detail = $DB->get_record('assign', ['id' => $mod->instance]);
                        } elseif ($mod->modname == 'quiz') {
                            $module_detail = $DB->get_record('quiz', ['id' => $mod->instance]);
                        } elseif ($mod->modname == 'lesson') {
                            $module_detail = $DB->get_record('lesson', ['id' => $mod->instance]);
                        } elseif ($mod->modname == 'forum') {
                            $module_detail = $DB->get_record('forum', ['id' => $mod->instance]);
                        } elseif ($mod->modname == 'resource') {
                            $module_detail = $DB->get_record('resource', ['id' => $mod->instance]);
                        } elseif ($mod->modname == 'page') {
                            $module_detail = $DB->get_record('page', ['id' => $mod->instance]);
                        } elseif ($mod->modname == 'book') {
                            $module_detail = $DB->get_record('book', ['id' => $mod->instance]);
                        }
                    } catch (Exception $e) {}
                    
                    if ($module_detail) {
                        $all_activity_data[] = [
                            'child_id' => $child->id,
                            'child_name' => fullname($child),
                            'course_id' => $course->id,
                            'course_name' => $course->fullname,
                            'module_id' => $mod->id,
                            'module_type' => $mod->modname,
                            'module_name' => $module_detail->name ?? 'Unknown',
                            'added_date' => $mod->added,
                            'visible' => $mod->visible,
                            'completion_enabled' => $mod->completion
                        ];
                    }
                }
            } catch (Exception $e) {}
        }
    }
    
    // Get recent assignment submissions
    try {
        $sql_submissions = "SELECT asub.id, asub.userid, asub.timecreated, asub.timemodified, asub.status,
                                   a.name as assignname, c.fullname as coursename,
                                   u.firstname, u.lastname, asub.grade
                            FROM {assign_submission} asub
                            JOIN {assign} a ON a.id = asub.assignment
                            JOIN {course} c ON c.id = a.course
                            JOIN {user} u ON u.id = asub.userid
                            WHERE asub.userid $insql_all
                            AND asub.status = 'submitted'
                            ORDER BY asub.timemodified DESC
                            LIMIT 20";
        $recent_submissions = $DB->get_records_sql($sql_submissions, $params_all);
    } catch (Exception $e) {}
    
    // Get graded items
    try {
        $sql_grades = "SELECT gg.id, gg.userid, gg.finalgrade, gg.timemodified,
                             gi.itemname, gi.itemtype, gi.itemmodule, gi.grademax,
                             c.fullname as coursename, u.firstname, u.lastname
                      FROM {grade_grades} gg
                      JOIN {grade_items} gi ON gi.id = gg.itemid
                      JOIN {course} c ON c.id = gi.courseid
                      JOIN {user} u ON u.id = gg.userid
                      WHERE gg.userid $insql_all
                      AND gg.finalgrade IS NOT NULL
                      ORDER BY gg.timemodified DESC
                      LIMIT 20";
        $graded_items = $DB->get_records_sql($sql_grades, $params_all);
    } catch (Exception $e) {}
    
    // Get lesson attempts
    try {
        $sql_lessons = "SELECT la.id, la.userid, la.lessonid, la.timeseen, la.grade,
                              l.name as lessonname, c.fullname as coursename,
                              u.firstname, u.lastname
                       FROM {lesson_attempts} la
                       JOIN {lesson} l ON l.id = la.lessonid
                       JOIN {course} c ON c.id = l.course
                       JOIN {user} u ON u.id = la.userid
                       WHERE la.userid $insql_all
                       ORDER BY la.timeseen DESC
                       LIMIT 20";
        $lesson_attempts = $DB->get_records_sql($sql_lessons, $params_all);
    } catch (Exception $e) {}
    
    // Get forum posts
    try {
        $sql_forum = "SELECT fp.id, fp.userid, fp.created, fp.modified, fp.subject, fp.message,
                            fd.name as discussionname, f.name as forumname, c.fullname as coursename,
                            u.firstname, u.lastname
                     FROM {forum_posts} fp
                     JOIN {forum_discussions} fd ON fd.id = fp.discussion
                     JOIN {forum} f ON f.id = fd.forum
                     JOIN {course} c ON c.id = f.course
                     JOIN {user} u ON u.id = fp.userid
                     WHERE fp.userid $insql_all
                     ORDER BY fp.created DESC
                     LIMIT 20";
        $forum_posts = $DB->get_records_sql($sql_forum, $params_all);
    } catch (Exception $e) {}
}

// Debug: Show filtering
if ($debug_mode) {
    echo "<div style='background: #dbeafe; border: 2px solid #3b82f6; padding: 15px; margin: 20px; border-radius: 8px;'>";
    echo "<h3 style='margin: 0 0 10px 0; color: #3b82f6;'>DEBUG: Data Filtering</h3>";
    echo "<p><strong>Total Children Records:</strong> " . count($children_records) . "</p>";
    echo "<p><strong>Children Record IDs:</strong> " . implode(', ', array_keys($children_records)) . "</p>";
    echo "<p><strong>Filtered Stats Children:</strong> " . count($stats_children) . "</p>";
    echo "<p><strong>Filtered IDs:</strong> " . implode(', ', array_keys($stats_children)) . "</p>";
    echo "<hr style='margin: 10px 0;'>";
    echo "<p><strong>Total Quiz Attempts:</strong> " . $total_results . "</p>";
    echo "<p><strong>Total Enrolled Courses:</strong> " . $total_courses . "</p>";
    echo "<p><strong>Upcoming Activities Count:</strong> " . $total_activities . "</p>";
    echo "<p><strong>Average Attendance:</strong> " . number_format($avg_attendance, 1) . "%</p>";
    echo "<hr style='margin: 10px 0;'>";
    echo "<p><strong>ALL Activity Data:</strong> " . count($all_activity_data) . " items</p>";
    echo "<p><strong>Recent Submissions:</strong> " . count($recent_submissions) . " items</p>";
    echo "<p><strong>Graded Items:</strong> " . count($graded_items) . " items</p>";
    echo "<p><strong>Lesson Attempts:</strong> " . count($lesson_attempts) . " items</p>";
    echo "<p><strong>Forum Posts:</strong> " . count($forum_posts) . " items</p>";
    echo "</div>";
}

// Get quiz attempts and course data for selected children
if (!empty($stats_children)) {
    $child_user_ids = array_keys($stats_children);
    list($insql, $params) = $DB->get_in_or_equal($child_user_ids, SQL_PARAMS_NAMED);
    
    // Get total quiz attempts (exam results)
    $total_results = $DB->count_records_select('quiz_attempts', "userid $insql AND state = 'finished'", $params);
    
    // Count total enrolled courses for selected children
    foreach ($stats_children as $child) {
        $courses = enrol_get_users_courses($child->id, true);
        $total_courses += count($courses);
    }
    
    // Count upcoming assignments for these children
    list($insql_act, $params_act) = $DB->get_in_or_equal($child_user_ids, SQL_PARAMS_NAMED);
    $params_act['now'] = time();
    
    $sql_activities = "SELECT COUNT(DISTINCT a.id) as total
                      FROM {assign} a
                      JOIN {course} c ON c.id = a.course
                      JOIN {user_enrolments} ue ON ue.userid $insql_act
                      JOIN {enrol} e ON e.id = ue.enrolid AND e.courseid = c.id
                      WHERE a.duedate > :now";
    
    $activity_count = $DB->get_record_sql($sql_activities, $params_act);
    $total_activities = $activity_count ? $activity_count->total : 0;
}

// Calculate average attendance percentage for selected children
$avg_attendance = 0;
if (!empty($stats_children)) {
    $child_user_ids = array_keys($stats_children);
    
    // Try to get real attendance data
    if ($DB->get_manager()->table_exists('attendance_log')) {
        list($insql_att, $params_att) = $DB->get_in_or_equal($child_user_ids, SQL_PARAMS_NAMED);
        
        $sql_attendance = "SELECT 
                          COUNT(CASE WHEN atts.acronym = 'P' THEN 1 END) as present_count,
                          COUNT(*) as total_count
                          FROM {attendance_log} al
                          JOIN {attendance_statuses} atts ON atts.id = al.statusid
                          WHERE al.studentid $insql_att";
        
        try {
            $att_stats = $DB->get_record_sql($sql_attendance, $params_att);
            if ($att_stats && $att_stats->total_count > 0) {
                $avg_attendance = ($att_stats->present_count / $att_stats->total_count) * 100;
            }
        } catch (Exception $e) {
            // Fallback: Calculate from course access logs
            list($insql_logs, $params_logs) = $DB->get_in_or_equal($child_user_ids, SQL_PARAMS_NAMED);
            $params_logs['lastmonth'] = time() - (30 * 24 * 60 * 60);
            
            $sql_logs = "SELECT COUNT(DISTINCT DATE(FROM_UNIXTIME(timecreated)), userid) as access_days
                        FROM {logstore_standard_log}
                        WHERE userid $insql_logs
                        AND action = 'viewed'
                        AND target = 'course'
                        AND timecreated > :lastmonth";
            
            try {
                $log_stats = $DB->get_record_sql($sql_logs, $params_logs);
                // Estimate: access_days / 30 days * 100
                $avg_attendance = $log_stats && $log_stats->access_days > 0 ? ($log_stats->access_days / 30) * 100 : 0;
            } catch (Exception $e) {
                $avg_attendance = 0;
            }
        }
    }
    
    // Ensure reasonable range
    if ($avg_attendance > 100) $avg_attendance = 100;
    if ($avg_attendance == 0 && !empty($stats_children)) {
        $avg_attendance = 0; // Show 0 if no attendance data
    }
}

// Get notifications count (from messages or announcements)
$total_notifications = 0;
try {
    // Count unread messages for parent
    $total_notifications = $DB->count_records('messages', [
        'useridto' => $userid,
        'timeread' => 0
    ]);
    
    // Add forum posts in announcement forums
    $sql_announcements = "SELECT COUNT(DISTINCT fp.id)
                         FROM {forum_posts} fp
                         JOIN {forum_discussions} fd ON fd.id = fp.discussion
                         JOIN {forum} f ON f.id = fd.forum
                         WHERE f.type = 'news'
                         AND fp.created > :lastweek";
    $announcements = $DB->count_records_sql($sql_announcements, [
        'lastweek' => time() - (7 * 24 * 60 * 60)
    ]);
    $total_notifications += $announcements;
} catch (Exception $e) {
    $total_notifications = 0;
}

// Get real notifications from Moodle
$notifications = [];
// Professional light blue notification colors
$notification_colors = ['#60a5fa', '#3b82f6', '#2563eb', '#1d4ed8', '#93c5fd'];

try {
    // Get recent messages
    $sql_messages = "SELECT m.*, u.firstname, u.lastname
                    FROM {messages} m
                    JOIN {user} u ON u.id = m.useridfrom
                    WHERE m.useridto = :userid
                    ORDER BY m.timecreated DESC
                    LIMIT 10";
    
    $messages = $DB->get_records_sql($sql_messages, ['userid' => $userid]);
    
    $color_idx = 0;
    foreach ($messages as $msg) {
        $time_ago = '';
        $diff = time() - $msg->timecreated;
        if ($diff < 3600) {
            $time_ago = floor($diff / 60) . ' min ago';
        } else if ($diff < 86400) {
            $time_ago = floor($diff / 3600) . ' hours ago';
        } else {
            $time_ago = floor($diff / 86400) . ' days ago';
        }
        
        $notifications[] = [
            'date' => date('d F, Y', $msg->timecreated),
            'date_color' => $notification_colors[$color_idx++ % count($notification_colors)],
            'message' => substr(strip_tags($msg->fullmessage), 0, 100) . '...',
            'sender' => fullname($msg),
            'time' => $time_ago
        ];
    }
    
    // Get recent forum announcements if no messages
    if (empty($notifications)) {
        $sql_forums = "SELECT fp.id, fp.subject, fp.message, fp.created, u.firstname, u.lastname
                      FROM {forum_posts} fp
                      JOIN {forum_discussions} fd ON fd.id = fp.discussion
                      JOIN {forum} f ON f.id = fd.forum
                      JOIN {user} u ON u.id = fp.userid
                      WHERE f.type = 'news'
                      ORDER BY fp.created DESC
                      LIMIT 5";
        
        $forum_posts = $DB->get_records_sql($sql_forums);
        
        foreach ($forum_posts as $post) {
            $time_ago = '';
            $diff = time() - $post->created;
            if ($diff < 3600) {
                $time_ago = floor($diff / 60) . ' min ago';
            } else if ($diff < 86400) {
                $time_ago = floor($diff / 3600) . ' hours ago';
            } else {
                $time_ago = floor($diff / 86400) . ' days ago';
            }
            
            $notifications[] = [
                'date' => date('d F, Y', $post->created),
                'date_color' => $notification_colors[$color_idx++ % count($notification_colors)],
                'message' => substr(strip_tags($post->message), 0, 100) . '...',
                'sender' => fullname($post),
                'time' => $time_ago
            ];
        }
    }
} catch (Exception $e) {
    debugging('Error fetching notifications: ' . $e->getMessage());
}

// If still no notifications, add a welcome message
if (empty($notifications)) {
    $notifications[] = [
        'date' => date('d F, Y'),
        'date_color' => '#60a5fa',
        'message' => 'Welcome to the Parent Dashboard! You will see notifications here.',
        'sender' => 'System',
        'time' => 'just now'
    ];
}

// No expense data needed - focusing on academics only

echo $OUTPUT->header();

// Include Parent Sidebar Component
include_once('components/parent_sidebar.php');
?>

<!-- Include Parent Dashboard CSS -->
<link rel="stylesheet" href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/style/parent_dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<!-- Override Moodle Default Margins -->
<style>
/* Force full width and remove all margins */
#page,
#page-wrapper,
#region-main,
#region-main-box,
.main-inner,
[role="main"] {
    max-width: 100% !important;
    margin: 0 !important;
    padding: 0 !important;
}

/* Remove Bootstrap container margins */
.container,
.container-fluid {
    margin-left: 0 !important;
    margin-right: 0 !important;
    padding-left: 0 !important;
    padding-right: 0 !important;
    max-width: 100% !important;
    width: 100% !important;
}

/* Ensure parent content is full width */
.parent-main-content {
    width: calc(100% - 280px) !important;
    max-width: 100% !important;
}

.parent-content-wrapper {
    width: 100% !important;
    max-width: 100% !important;
}
</style>

<!-- Main Content Area -->
<div class="parent-main-content">
    <div class="parent-content-wrapper">
        
        <!-- Breadcrumb Navigation -->
        <nav class="parent-breadcrumb">
            <a href="<?php echo $CFG->wwwroot; ?>/my/" class="breadcrumb-link">Home</a>
            <i class="fas fa-chevron-right breadcrumb-separator"></i>
            <span class="breadcrumb-current">Parents</span>
        </nav>

        <!-- Select Your Child - Circle Cards -->
        <?php if (!empty($children)): ?>
        <div class="parent-section" style="margin-bottom: 30px;">
            <h2 class="section-title" style="margin-bottom: 20px;">
                <i class="fas fa-users"></i>
                Select Your Child
            </h2>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 25px;">
                <?php foreach ($children as $child): 
                    $is_selected = ($selected_child_id == $child['id']);
                ?>
                <div onclick="selectChild(<?php echo intval($child['id']); ?>)" 
                     data-child-id="<?php echo intval($child['id']); ?>"
                     style="cursor: pointer; background: white; border-radius: 12px; padding: 25px; text-align: center; transition: all 0.3s; border: 2px solid <?php echo $is_selected ? '#3b82f6' : '#e5e7eb'; ?>; box-shadow: <?php echo $is_selected ? '0 4px 12px rgba(59,130,246,0.2)' : '0 2px 4px rgba(0,0,0,0.05)'; ?>; position: relative;"
                     onmouseover="if(!this.classList.contains('selected')) this.style.transform='translateY(-3px)'; this.style.boxShadow='0 6px 16px rgba(0,0,0,0.1)';"
                     onmouseout="if(!this.classList.contains('selected')) this.style.transform='translateY(0)'; this.style.boxShadow='<?php echo $is_selected ? '0 4px 12px rgba(59,130,246,0.2)' : '0 2px 4px rgba(0,0,0,0.05)'; ?>';"
                     class="<?php echo $is_selected ? 'selected' : ''; ?> child-card">
                    
                    <?php if ($is_selected): ?>
                    <div style="position: absolute; top: 10px; right: 10px; background: #3b82f6; color: white; padding: 4px 10px; border-radius: 8px; font-size: 11px; font-weight: 600;">
                        <i class="fas fa-check"></i> ACTIVE
                    </div>
                    <?php endif; ?>
                    
                    <!-- Circle Avatar -->
                    <div style="width: 100px; height: 100px; background: <?php echo $child['avatar_color']; ?>; border-radius: 50%; margin: 0 auto 15px; display: flex; align-items: center; justify-content: center; font-size: 42px; font-weight: 700; color: white; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <?php echo strtoupper(substr($child['name'], 0, 1)); ?>
                    </div>
                    
                    <!-- Child Name -->
                    <h3 style="margin: 0 0 8px 0; font-size: 18px; font-weight: 700; color: #4b5563;">
                        <?php echo htmlspecialchars($child['name']); ?>
                    </h3>
                    
                    <!-- Class Info -->
                    <p style="margin: 0 0 12px 0; font-size: 13px; color: #6b7280;">
                        Class <?php echo htmlspecialchars($child['class']); ?> - <?php echo htmlspecialchars($child['section']); ?>
                    </p>
                    
                    <!-- Course Count Badge -->
                    <div style="background: #dbeafe; color: #1e40af; padding: 8px 16px; border-radius: 8px; font-size: 12px; font-weight: 600; display: inline-block; margin-bottom: 15px;">
                        <i class="fas fa-book"></i> <?php echo $child['course_count']; ?> Courses
                    </div>
                    
                    <!-- View Profile Button -->
                    <div style="margin-top: 15px;">
                        <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_profile.php?child=<?php echo intval($child['id']); ?>" 
                           onclick="event.stopPropagation();"
                           style="display: block; background: #3b82f6; color: white; padding: 10px 16px; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 600; transition: all 0.2s;"
                           onmouseover="this.style.background='#2563eb';"
                           onmouseout="this.style.background='#3b82f6';">
                            <i class="fas fa-user-circle"></i> View Profile
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <?php 
            // Show current selection status
            if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0):
                $selected_child_name = '';
                foreach ($children as $child) {
                    if ($child['id'] == $selected_child_id) {
                        $selected_child_name = $child['name'];
                        break;
                    }
                }
            ?>
            <div style="margin-top: 25px; padding: 18px 24px; background: #dbeafe; border-radius: 12px; border-left: 4px solid #3b82f6;">
                <div style="display: flex; align-items: center; gap: 15px;">
                    <div style="width: 48px; height: 48px; background: #3b82f6; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 20px;">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div style="flex: 1;">
                        <div style="font-size: 13px; color: #1e40af; margin-bottom: 2px;">Currently Viewing</div>
                        <div style="font-size: 20px; font-weight: 700; color: #3b82f6;"><?php echo htmlspecialchars($selected_child_name); ?></div>
                        <div style="font-size: 12px; color: #1e40af; margin-top: 2px;">All dashboard and pages show this child's data only</div>
                    </div>
                    <button onclick="clearSelection()" style="background: white; border: 2px solid #3b82f6; color: #3b82f6; padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: 13px; transition: all 0.2s;"
                            onmouseover="this.style.background='#3b82f6'; this.style.color='white';"
                            onmouseout="this.style.background='white'; this.style.color='#3b82f6';">
                        <i class="fas fa-times"></i> View All
                    </button>
                </div>
            </div>
            <?php else: ?>
            <div style="margin-top: 25px; padding: 18px 24px; background: #dbeafe; border-radius: 12px; border-left: 4px solid #60a5fa;">
                <div style="display: flex; align-items: center; gap: 15px;">
                    <div style="width: 48px; height: 48px; background: #60a5fa; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 20px;">
                        <i class="fas fa-hand-pointer"></i>
                    </div>
                    <div>
                        <div style="font-size: 13px; color: #1e40af; margin-bottom: 2px;">No Child Selected</div>
                        <div style="font-size: 20px; font-weight: 700; color: #3b82f6;">Select a Child Above</div>
                        <div style="font-size: 12px; color: #1e40af; margin-top: 2px;">Click on a child card to view their data</div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Academic Progress Section -->
        <?php 
        // Debug: Show what's happening
        if ($debug_mode) {
            echo "<div style='background: #ec4899; color: white; padding: 15px; border-radius: 8px; margin: 20px 0;'>";
            echo "<h3 style='margin: 0 0 10px 0;'>🔍 DEBUG: Section Visibility Check</h3>";
            echo "<p><strong>selected_child_id:</strong> " . var_export($selected_child_id, true) . " (type: " . gettype($selected_child_id) . ")</p>";
            echo "<p><strong>Is NOT 'all'?</strong> " . ($selected_child_id !== 'all' ? 'YES' : 'NO') . "</p>";
            echo "<p><strong>Is NOT 0?</strong> " . ($selected_child_id != 0 ? 'YES' : 'NO') . "</p>";
            echo "<p><strong>Is truthy?</strong> " . ($selected_child_id ? 'YES' : 'NO') . "</p>";
            echo "<p><strong>SHOULD SHOW SECTIONS?</strong> " . (($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0) ? '✅ YES' : '❌ NO') . "</p>";
            echo "<p><strong>Stats Children Count:</strong> " . count($stats_children) . "</p>";
            echo "<p><strong>Total Results:</strong> {$total_results}</p>";
            echo "<p><strong>Total Courses:</strong> {$total_courses}</p>";
            echo "</div>";
        }
        
        if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0): ?>
        <div class="parent-section academic-progress-section">
            <h2 class="section-title" style="display: flex; align-items: center; gap: 12px; font-size: 22px; font-weight: 800; color: #4b5563; margin-bottom: 24px;">
                <i class="fas fa-chart-line" style="color: #3b82f6;"></i>
                Academic Progress
            </h2>
            
            <!-- Enhanced Progress Cards -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 18px; margin-bottom: 25px;">
                <div style="background: #dbeafe; border: 2px solid #93c5fd; color: #3b82f6; padding: 26px 22px; border-radius: 16px; box-shadow: 0 4px 12px rgba(59,130,246,0.15); position: relative; overflow: hidden; transition: all 0.3s ease;">
                    <div style="position: absolute; top: -20px; right: -20px; width: 80px; height: 80px; background: rgba(255, 255, 255, 0.15); border-radius: 50%;"></div>
                    <div style="position: relative; z-index: 1;">
                        <div style="font-size: 42px; font-weight: 800; margin-bottom: 8px; color: #3b82f6; line-height: 1;">
                            <?php echo $total_results; ?>
                        </div>
                        <div style="font-size: 13px; color: #1e40af; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">
                            <i class="fas fa-clipboard-check" style="margin-right: 6px;"></i>Completed Assessments
                        </div>
                    </div>
                </div>
                
                <div style="background: #dbeafe; border: 2px solid #93c5fd; color: #3b82f6; padding: 26px 22px; border-radius: 16px; box-shadow: 0 4px 12px rgba(59,130,246,0.15); position: relative; overflow: hidden; transition: all 0.3s ease;">
                    <div style="position: absolute; top: -20px; right: -20px; width: 80px; height: 80px; background: rgba(255, 255, 255, 0.15); border-radius: 50%;"></div>
                    <div style="position: relative; z-index: 1;">
                        <div style="font-size: 42px; font-weight: 800; margin-bottom: 8px; color: #3b82f6; line-height: 1;">
                            <?php echo $total_courses; ?>
                        </div>
                        <div style="font-size: 13px; color: #1e40af; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">
                            <i class="fas fa-book-open" style="margin-right: 6px;"></i>Active Courses
                        </div>
                    </div>
                </div>
                
                <div style="background: #dbeafe; border: 2px solid #93c5fd; color: #3b82f6; padding: 26px 22px; border-radius: 16px; box-shadow: 0 4px 12px rgba(59,130,246,0.15); position: relative; overflow: hidden; transition: all 0.3s ease;">
                    <div style="position: absolute; top: -20px; right: -20px; width: 80px; height: 80px; background: rgba(255, 255, 255, 0.15); border-radius: 50%;"></div>
                    <div style="position: relative; z-index: 1;">
                        <div style="font-size: 42px; font-weight: 800; margin-bottom: 8px; color: #3b82f6; line-height: 1;">
                            <?php echo $total_activities; ?>
                        </div>
                        <div style="font-size: 13px; color: #1e40af; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">
                            <i class="fas fa-tasks" style="margin-right: 6px;"></i>Upcoming Activities
                        </div>
                    </div>
                </div>
                
                <div style="background: #dbeafe; border: 2px solid #93c5fd; color: #3b82f6; padding: 26px 22px; border-radius: 16px; box-shadow: 0 4px 12px rgba(59,130,246,0.15); position: relative; overflow: hidden; transition: all 0.3s ease;">
                    <div style="position: absolute; top: -20px; right: -20px; width: 80px; height: 80px; background: rgba(255, 255, 255, 0.15); border-radius: 50%;"></div>
                    <div style="position: relative; z-index: 1;">
                        <div style="font-size: 42px; font-weight: 800; margin-bottom: 8px; color: #3b82f6; line-height: 1;">
                            <?php echo number_format($avg_attendance, 1); ?>%
                        </div>
                        <div style="font-size: 13px; color: #1e40af; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">
                            <i class="fas fa-user-check" style="margin-right: 6px;"></i>Avg Attendance
                        </div>
                    </div>
                </div>
            </div>
            
            <style>
            .academic-progress-section > div > div:hover {
                transform: translateY(-6px);
                box-shadow: 0 8px 24px rgba(59,130,246,0.25) !important;
            }
            </style>
        </div>
        <?php else: ?>
        <!-- Empty State - Select a Child -->
        <div class="parent-section" style="text-align: center; padding: 80px 40px; background: #f0f9ff; border-radius: 12px; border: 2px dashed #bfdbfe;">
            <div style="width: 120px; height: 120px; background: #dbeafe; border-radius: 50%; margin: 0 auto 30px; display: flex; align-items: center; justify-content: center;">
                <i class="fas fa-hand-pointer" style="font-size: 48px; color: #3b82f6;"></i>
            </div>
            <h2 style="margin: 0 0 15px 0; font-size: 28px; font-weight: 700; color: #4b5563;">
                Select a Child to View Data
            </h2>
            <p style="margin: 0 0 30px 0; font-size: 16px; color: #6b7280; max-width: 500px; margin-left: auto; margin-right: auto; line-height: 1.6;">
                Click on one of the child cards above to view their academic progress, courses, assignments, and all learning activities.
            </p>
            <div style="display: inline-block; padding: 15px 30px; background: white; border-radius: 8px; border: 1px solid #93c5fd;">
                <i class="fas fa-arrow-up" style="color: #3b82f6; font-size: 20px;"></i>
                <span style="margin-left: 10px; color: #3b82f6; font-weight: 600;">Click a child card above</span>
            </div>
        </div>
        <?php endif; ?>

        <!-- Upcoming Lessons & Activities Section -->
        <?php if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0): ?>
        <div class="parent-section upcoming-lessons-section">
            <h2 class="section-title" style="display: flex; align-items: center; gap: 12px; font-size: 22px; font-weight: 800; color: #4b5563; margin-bottom: 24px;">
                <i class="fas fa-book-reader" style="color: #3b82f6;"></i>
                Upcoming Lessons & Activities
            </h2>
            
            <div class="lessons-list">
                <?php
                // Get upcoming lessons/activities for selected children
                $upcoming_activities = [];
                if (!empty($stats_children)) {
                    $child_user_ids = array_keys($stats_children);
                    list($insql_up, $params_up) = $DB->get_in_or_equal($child_user_ids, SQL_PARAMS_NAMED);
                    $params_up['now'] = time();
                    
                    // Get upcoming assignments, quizzes, and lessons
                    $all_activities = [];
                    
                    // 1. Get Assignments
                    $sql_assignments = "SELECT a.id, a.name, a.duedate as timedue, c.fullname as coursename,
                                               u.firstname, u.lastname, 'assignment' as type
                                        FROM {assign} a
                                        JOIN {course} c ON c.id = a.course
                                        JOIN {user_enrolments} ue ON ue.userid $insql_up
                                        JOIN {enrol} e ON e.id = ue.enrolid AND e.courseid = c.id
                                        JOIN {user} u ON u.id = ue.userid
                                        WHERE a.duedate > :now1
                                        AND a.duedate > 0";
                    
                    try {
                        $assignments = $DB->get_records_sql($sql_assignments, array_merge($params_up, ['now1' => time()]));
                        foreach ($assignments as $item) {
                            $all_activities[] = $item;
                        }
                    } catch (Exception $e) {}
                    
                    // 2. Get Quiz attempts due dates
                    $sql_quizzes = "SELECT q.id, q.name, q.timeclose as timedue, c.fullname as coursename,
                                           u.firstname, u.lastname, 'quiz' as type
                                    FROM {quiz} q
                                    JOIN {course} c ON c.id = q.course
                                    JOIN {user_enrolments} ue ON ue.userid $insql_up
                                    JOIN {enrol} e ON e.id = ue.enrolid AND e.courseid = c.id
                                    JOIN {user} u ON u.id = ue.userid
                                    WHERE q.timeclose > :now2
                                    AND q.timeclose > 0";
                    
                    try {
                        $quizzes = $DB->get_records_sql($sql_quizzes, array_merge($params_up, ['now2' => time()]));
                        foreach ($quizzes as $item) {
                            $all_activities[] = $item;
                        }
                    } catch (Exception $e) {}
                    
                    // 3. Get Lessons
                    $sql_lessons = "SELECT l.id, l.name, l.deadline as timedue, c.fullname as coursename,
                                           u.firstname, u.lastname, 'lesson' as type
                                    FROM {lesson} l
                                    JOIN {course} c ON c.id = l.course
                                    JOIN {user_enrolments} ue ON ue.userid $insql_up
                                    JOIN {enrol} e ON e.id = ue.enrolid AND e.courseid = c.id
                                    JOIN {user} u ON u.id = ue.userid
                                    WHERE l.deadline > :now3
                                    AND l.deadline > 0";
                    
                    try {
                        $lessons = $DB->get_records_sql($sql_lessons, array_merge($params_up, ['now3' => time()]));
                        foreach ($lessons as $item) {
                            $all_activities[] = $item;
                        }
                    } catch (Exception $e) {}
                    
                    // Sort by due date
                    usort($all_activities, function($a, $b) {
                        return $a->timedue - $b->timedue;
                    });
                    
                    // Limit to 10
                    $upcoming_activities = array_slice($all_activities, 0, 10);
                }
                
                // Debug info for activities
                if ($debug_mode && !empty($stats_children)) {
                    echo "<div style='background: #fef3c7; border: 2px solid #f59e0b; padding: 10px; margin: 10px 0; border-radius: 6px;'>";
                    echo "<strong>DEBUG Activities:</strong> ";
                    echo "Assignments: " . count($assignments ?? []) . ", ";
                    echo "Quizzes: " . count($quizzes ?? []) . ", ";
                    echo "Lessons: " . count($lessons ?? []) . ", ";
                    echo "Total: " . count($upcoming_activities);
                    echo "</div>";
                }
                
                if (!empty($upcoming_activities)):
                    foreach ($upcoming_activities as $activity):
                        $days_until = floor(($activity->timedue - time()) / 86400);
                        $urgency_color = $days_until <= 2 ? '#dc2626' : ($days_until <= 7 ? '#d97706' : '#3b82f6');
                ?>
                <div class="activity-item" style="display: flex; align-items: center; gap: 18px; padding: 18px 20px; background: #f0f9ff; border: 2px solid #bfdbfe; border-radius: 12px; margin-bottom: 14px; border-left: 5px solid <?php echo $urgency_color; ?>; box-shadow: 0 3px 10px rgba(59,130,246,0.12); transition: all 0.3s ease;">
                    <div style="width: 58px; height: 58px; background: #dbeafe; border-radius: 12px; display: flex; align-items: center; justify-content: center; color: #1e40af; font-size: 24px; flex-shrink: 0; box-shadow: 0 2px 8px rgba(59,130,246,0.2);">
                        <i class="fas fa-<?php 
                            echo $activity->type == 'assignment' ? 'file-alt' : 
                                ($activity->type == 'quiz' ? 'clipboard-check' : 'book-reader'); 
                        ?>"></i>
                    </div>
                    <div style="flex: 1; min-width: 0;">
                        <h4 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 700; color: #4b5563; line-height: 1.4;">
                            <?php echo htmlspecialchars($activity->name); ?>
                            <span style="background: #dbeafe; color: #1e40af; padding: 4px 10px; border-radius: 6px; font-size: 11px; text-transform: capitalize; margin-left: 8px; font-weight: 800; border: 1px solid #93c5fd;">
                                <?php echo htmlspecialchars($activity->type); ?>
                            </span>
                        </h4>
                        <p style="margin: 0; font-size: 13px; color: #6b7280; font-weight: 600;">
                            <i class="fas fa-book" style="color: #3b82f6; margin-right: 4px;"></i><?php echo htmlspecialchars($activity->coursename); ?> • 
                            <i class="fas fa-user" style="color: #3b82f6; margin: 0 4px 0 8px;"></i><?php echo fullname($activity); ?>
                        </p>
                    </div>
                    <div style="text-align: right; flex-shrink: 0;">
                        <div style="font-size: 18px; font-weight: 800; color: <?php echo $urgency_color; ?>; margin-bottom: 4px;">
                            <?php echo $days_until; ?> days
                        </div>
                        <div style="font-size: 12px; color: #6b7280; font-weight: 600;">
                            <i class="fas fa-calendar-day" style="margin-right: 4px;"></i><?php echo date('M d, Y', $activity->timedue); ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; else: ?>
                <div style="text-align: center; padding: 30px; color: #6b7280;">
                    <i class="fas fa-check-circle" style="font-size: 48px; color: #d1d5db; margin-bottom: 10px;"></i>
                    <p>No upcoming activities at the moment</p>
                </div>
                <?php endif; ?>
            </div>
            
            <style>
            .upcoming-lessons-section .activity-item:hover {
                transform: translateX(6px);
                box-shadow: 0 6px 20px rgba(59,130,246,0.2) !important;
                border-left-width: 7px !important;
            }
            </style>
        </div>
        <?php endif; ?>
        
        <!-- Enrolled Courses Section -->
        <?php if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0 && !empty($children_records)): ?>
        <div class="parent-section enrolled-courses-section" style="margin-bottom: 30px;">
            <h2 class="section-title" style="display: flex; align-items: center; flex-wrap: wrap; gap: 12px; font-size: 22px; font-weight: 800; color: #4b5563; margin-bottom: 24px;">
                <i class="fas fa-book" style="color: #3b82f6;"></i>
                Enrolled Courses
                <?php if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0): ?>
                <span style="background: #3b82f6; color: white; padding: 8px 18px; border-radius: 10px; font-size: 12px; font-weight: 800; box-shadow: 0 2px 8px rgba(59,130,246,0.3);">
                    <i class="fas fa-filter"></i> Filtered by Selected Child
                </span>
                <?php endif; ?>
            </h2>
            
            <?php if ($debug_mode): ?>
            <div style="background: #dbeafe; padding: 15px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #3b82f6;">
                <strong>DEBUG: Course Filtering</strong><br>
                Selected Child ID: <?php echo var_export($selected_child_id, true); ?><br>
                Is Filtering: <?php echo ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0) ? 'YES - ONLY SELECTED CHILD' : 'NO - ALL CHILDREN'; ?>
            </div>
            <?php endif; ?>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 22px;">
                <?php
                // Get courses based on selected child
                $all_courses = [];
                $target_child_records = [];
                
                // Filter children records based on selection
                $is_filtering = ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0);
                
                if ($debug_mode) {
                    echo "<div style='background: #8b5cf6; color: white; padding: 12px; border-radius: 6px; margin-bottom: 15px;'>";
                    echo "<strong>🔍 DETAILED COMPARISON:</strong><br>";
                    echo "selected_child_id = " . var_export($selected_child_id, true) . " (type: " . gettype($selected_child_id) . ")<br>";
                    echo "Is filtering? " . ($is_filtering ? 'YES' : 'NO') . "<br>";
                    echo "Available children IDs: " . implode(', ', array_map(function($c) { return $c->id; }, $children_records)) . "<br>";
                    echo "</div>";
                }
                
                if ($is_filtering) {
                    // Show only selected child's courses
                    foreach ($children_records as $child) {
                        if ($debug_mode) {
                            echo "<div style='background: #fef3c7; padding: 6px; border-radius: 4px; margin-bottom: 5px; font-size: 11px;'>";
                            echo "Comparing: child->id ({$child->id}) == selected_child_id ({$selected_child_id}) ? " . ($child->id == $selected_child_id ? 'MATCH ✓' : 'no match');
                            echo "</div>";
                        }
                        
                        if ($child->id == $selected_child_id) {
                            $target_child_records[] = $child;
                            if ($debug_mode) {
                                echo "<div style='background: #10b981; color: white; padding: 10px; border-radius: 6px; margin-bottom: 15px;'>";
                                echo "<strong>✓ FILTERING ENABLED:</strong> Showing courses for " . fullname($child) . " (ID: {$child->id})";
                                echo "</div>";
                            }
                            break;
                        }
                    }
                    
                    if (empty($target_child_records) && $debug_mode) {
                        echo "<div style='background: #ef4444; color: white; padding: 10px; border-radius: 6px; margin-bottom: 15px;'>";
                        echo "<strong>⚠ ERROR:</strong> Selected child ID '{$selected_child_id}' not found in children_records!";
                        echo "</div>";
                    }
                } else {
                    // Show all children's courses
                    $target_child_records = $children_records;
                    if ($debug_mode) {
                        echo "<div style='background: #f59e0b; color: white; padding: 10px; border-radius: 6px; margin-bottom: 15px;'>";
                        echo "<strong>ℹ NO FILTER:</strong> Showing courses for ALL " . count($children_records) . " children";
                        echo "</div>";
                    }
                }
                
                foreach ($target_child_records as $child) {
                    $child_name = fullname($child);
                    $courses = enrol_get_users_courses($child->id, true);
                    
                    if ($debug_mode) {
                        echo "<div style='background: #fef3c7; padding: 8px; border-radius: 4px; margin-bottom: 10px; font-size: 12px;'>";
                        echo "Child: {$child_name} (ID: {$child->id}) has " . count($courses) . " courses";
                        echo "</div>";
                    }
                    
                    foreach ($courses as $course) {
                        // Get course completion
                        $completion = new completion_info($course);
                        $is_complete = false;
                        if ($completion->is_enabled()) {
                            $is_complete = $completion->is_course_complete($child->id);
                        }
                        
                        // Get course progress percentage
                        $progress = 0;
                        try {
                            $sql_progress = "SELECT COUNT(CASE WHEN cmc.completionstate > 0 THEN 1 END) * 100.0 / COUNT(*) as percentage
                                            FROM {course_modules} cm
                                            LEFT JOIN {course_modules_completion} cmc ON cmc.coursemoduleid = cm.id AND cmc.userid = :userid
                                            WHERE cm.course = :courseid
                                            AND cm.completion > 0
                                            AND cm.deletioninprogress = 0";
                            $prog_data = $DB->get_record_sql($sql_progress, ['userid' => $child->id, 'courseid' => $course->id]);
                            $progress = ($prog_data && $prog_data->percentage !== null) ? round((float)$prog_data->percentage) : 0;
                        } catch (Exception $e) {
                            $progress = 0;
                        }
                        
                        // Get activity counts for this course
                        $activity_counts = [];
                        try {
                            $sql_activities = "SELECT m.name as modname, COUNT(*) as count
                                             FROM {course_modules} cm
                                             JOIN {modules} m ON m.id = cm.module
                                             WHERE cm.course = :courseid
                                             AND cm.deletioninprogress = 0
                                             GROUP BY m.name";
                            $activities = $DB->get_records_sql($sql_activities, ['courseid' => $course->id]);
                            foreach ($activities as $act) {
                                $activity_counts[$act->modname] = $act->count;
                            }
                        } catch (Exception $e) {
                            $activity_counts = [];
                        }
                        
                        $all_courses[] = [
                            'id' => $course->id,
                            'name' => $course->fullname,
                            'shortname' => $course->shortname,
                            'student' => $child_name,
                            'student_id' => $child->id,
                            'progress' => $progress,
                            'is_complete' => $is_complete,
                            'activities' => $activity_counts
                        ];
                    }
                }
                
                // Debug: Show course count
                if ($debug_mode) {
                    echo "<div style='background: #3b82f6; color: white; padding: 12px; border-radius: 6px; margin-bottom: 15px; font-weight: bold;'>";
                    echo "📊 TOTAL COURSES TO DISPLAY: " . count($all_courses);
                    echo "</div>";
                }
                
                // Show message if no courses
                if (empty($all_courses)) {
                    echo "<div style='grid-column: 1/-1; text-align: center; padding: 60px 20px; background: #f9fafb; border-radius: 12px;'>";
                    echo "<i class='fas fa-book' style='font-size: 64px; color: #d1d5db; margin-bottom: 20px;'></i>";
                    echo "<h3 style='color: #6b7280; margin: 0 0 10px 0;'>No Courses Found</h3>";
                    if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0) {
                        echo "<p style='color: #9ca3af; margin: 0;'>The selected child is not enrolled in any courses yet.</p>";
                    } else {
                        echo "<p style='color: #9ca3af; margin: 0;'>No children are enrolled in any courses yet.</p>";
                    }
                    echo "</div>";
                }
                
                // Display course cards
                foreach ($all_courses as $course):
                    $progress_color = $course['progress'] >= 75 ? '#3b82f6' : ($course['progress'] >= 50 ? '#60a5fa' : '#93c5fd');
                ?>
                <div class="course-card" style="background: white; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 12px rgba(59,130,246,0.12); border: 2px solid #bfdbfe; transition: all 0.3s ease;">
                    <div style="background: #3b82f6; padding: 24px; color: white; position: relative; overflow: hidden;">
                        <div style="position: absolute; top: -30px; right: -30px; width: 100px; height: 100px; background: rgba(255, 255, 255, 0.1); border-radius: 50%;"></div>
                        <h3 style="margin: 0 0 10px 0; font-size: 18px; font-weight: 700; position: relative; z-index: 1; line-height: 1.4;">
                            <?php echo htmlspecialchars($course['name']); ?>
                        </h3>
                        <p style="margin: 0; font-size: 13px; opacity: 0.95; position: relative; z-index: 1; font-weight: 600;">
                            <i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($course['student']); ?>
                        </p>
                    </div>
                    <div style="padding: 22px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; padding: 10px; background: #f8fafc; border-radius: 8px;">
                            <span style="font-size: 12px; color: #6b7280; font-weight: 700;">Course Code:</span>
                            <span style="font-size: 13px; font-weight: 700; color: #4b5563;"><?php echo htmlspecialchars($course['shortname']); ?></span>
                        </div>
                        
                        <!-- Course Activities Summary -->
                        <?php if (!empty($course['activities'])): ?>
                        <div style="margin-bottom: 14px; padding: 12px; background: #f0f9ff; border-radius: 10px; border: 2px solid #e0f2fe;">
                            <div style="font-size: 11px; color: #1e40af; margin-bottom: 8px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px;">
                                <i class="fas fa-layer-group"></i> Course Content:
                            </div>
                            <div style="display: flex; flex-wrap: wrap; gap: 7px;">
                                <?php foreach ($course['activities'] as $modname => $count): ?>
                                <span style="font-size: 11px; background: white; padding: 5px 10px; border-radius: 6px; color: #1e40af; border: 1px solid #93c5fd; font-weight: 700; box-shadow: 0 1px 3px rgba(59,130,246,0.1);">
                                    <i class="fas fa-<?php 
                                        echo $modname == 'assign' ? 'file-alt' : 
                                            ($modname == 'quiz' ? 'clipboard-check' : 
                                            ($modname == 'lesson' ? 'book-reader' : 
                                            ($modname == 'forum' ? 'comments' : 
                                            ($modname == 'resource' ? 'file' : 'puzzle-piece')))); 
                                    ?>"></i>
                                    <?php echo $count; ?> <?php echo ucfirst($modname == 'assign' ? 'Assignment' : ($modname == 'quiz' ? 'Quiz' : ucfirst($modname))); ?><?php echo $count > 1 ? 's' : ''; ?>
                                </span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <div style="margin-bottom: 10px;">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                <span style="font-size: 12px; color: #6b7280; font-weight: 700;">Progress</span>
                                <span style="font-size: 16px; font-weight: 800; color: <?php echo $progress_color; ?>;">
                                    <?php echo $course['progress']; ?>%
                                </span>
                            </div>
                            <div style="background: #f3f4f6; border-radius: 12px; height: 10px; overflow: hidden; box-shadow: inset 0 2px 4px rgba(0,0,0,0.06);">
                                <div style="background: <?php echo $progress_color; ?>; height: 100%; width: <?php echo $course['progress']; ?>%; transition: width 0.3s ease; box-shadow: 0 0 8px rgba(59,130,246,0.4);"></div>
                            </div>
                        </div>
                        
                        <?php if ($course['is_complete']): ?>
                        <div style="background: #dbeafe; color: #1e40af; padding: 10px; border-radius: 10px; text-align: center; font-size: 13px; font-weight: 800; margin-top: 14px; border: 2px solid #93c5fd; box-shadow: 0 2px 6px rgba(59,130,246,0.15);">
                            <i class="fas fa-check-circle"></i> Completed
                        </div>
                        <?php else: ?>
                        <div style="background: #dbeafe; color: #1e40af; padding: 10px; border-radius: 10px; text-align: center; font-size: 13px; font-weight: 800; margin-top: 14px; border: 2px solid #93c5fd; box-shadow: 0 2px 6px rgba(59,130,246,0.15);">
                            <i class="fas fa-spinner fa-spin"></i> In Progress
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <style>
            .enrolled-courses-section .course-card:hover {
                transform: translateY(-6px);
                box-shadow: 0 8px 24px rgba(59,130,246,0.2) !important;
                border-color: #3b82f6 !important;
            }
            </style>
        </div>
        <?php endif; ?>

        <!-- Notifications Section -->
        <?php if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0): ?>
        <div class="parent-section notifications-section">
            <h2 class="section-title" style="display: flex; align-items: center; gap: 12px; font-size: 22px; font-weight: 800; color: #4b5563; margin-bottom: 24px;">
                <i class="fas fa-bell" style="color: #3b82f6;"></i>
                Notifications
            </h2>
            
            <div class="notifications-list">
                <?php foreach ($notifications as $notification): ?>
                <div class="notification-item">
                    <div class="notification-date" style="background: <?php echo $notification['date_color']; ?>;">
                        <?php echo htmlspecialchars($notification['date']); ?>
                    </div>
                    <p class="notification-message">
                        <?php echo htmlspecialchars($notification['message']); ?>
                    </p>
                    <div class="notification-meta">
                        <span class="notification-sender"><?php echo htmlspecialchars($notification['sender']); ?></span>
                        <span class="notification-time"><?php echo htmlspecialchars($notification['time']); ?></span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Recent Submissions Section -->
        <?php if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0 && !empty($recent_submissions)): ?>
        <div class="parent-section" style="margin-top: 30px;">
            <h2 class="section-title">
                <i class="fas fa-file-upload"></i>
                Recent Submissions (Last 20)
            </h2>
            
            <div style="display: grid; gap: 15px;">
                <?php foreach ($recent_submissions as $submission): ?>
                <div style="background: #f0f9ff; padding: 20px; border-radius: 12px; border-left: 4px solid #3b82f6; border: 1px solid #bfdbfe; box-shadow: 0 2px 4px rgba(59,130,246,0.1);">
                    <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 10px;">
                        <div style="flex: 1;">
                            <h4 style="margin: 0 0 5px 0; font-size: 16px; font-weight: 600; color: #3b82f6;">
                                <i class="fas fa-file-alt" style="color: #3b82f6;"></i>
                                <?php echo htmlspecialchars($submission->assignname); ?>
                            </h4>
                            <p style="margin: 0; font-size: 13px; color: #6b7280;">
                                <?php echo htmlspecialchars($submission->coursename); ?>
                            </p>
                        </div>
                        <div style="text-align: right;">
                            <span style="background: #dbeafe; color: #1e40af; padding: 4px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; border: 1px solid #93c5fd;">
                                <?php echo ucfirst($submission->status); ?>
                            </span>
                        </div>
                    </div>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 10px; padding-top: 10px; border-top: 1px solid #e5e7eb;">
                        <span style="font-size: 13px; color: #6b7280;">
                            <i class="fas fa-user"></i> <?php echo fullname($submission); ?>
                        </span>
                        <span style="font-size: 13px; color: #6b7280;">
                            <i class="fas fa-clock"></i> <?php echo userdate($submission->timemodified, '%d %b %Y, %H:%M'); ?>
                        </span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Recent Grades Section -->
        <?php if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0 && !empty($graded_items)): ?>
        <div class="parent-section recent-grades-section" style="margin-top: 30px;">
            <h2 class="section-title" style="display: flex; align-items: center; gap: 12px; font-size: 22px; font-weight: 800; color: #4b5563; margin-bottom: 24px;">
                <i class="fas fa-star" style="color: #3b82f6;"></i>
                Recent Grades 
                <span style="background: #dbeafe; color: #1e40af; padding: 6px 14px; border-radius: 10px; font-size: 12px; font-weight: 800; border: 2px solid #93c5fd;">
                    Last 20
                </span>
            </h2>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 18px;">
                <?php foreach ($graded_items as $grade): 
                    $percentage = $grade->grademax > 0 ? ($grade->finalgrade / $grade->grademax) * 100 : 0;
                    $grade_color = $percentage >= 75 ? '#3b82f6' : ($percentage >= 50 ? '#60a5fa' : '#93c5fd');
                ?>
                <div style="background: white; padding: 24px; border-radius: 16px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); border: 2px solid #f0f4f8; transition: all 0.3s ease;">
                    <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 12px;">
                        <h4 style="margin: 0; font-size: 16px; font-weight: 700; color: #4b5563; line-height: 1.4; flex: 1;">
                            <?php echo htmlspecialchars($grade->itemname ?? $grade->itemmodule); ?>
                        </h4>
                        <div style="background: <?php echo $grade_color; ?>; color: white; padding: 6px 12px; border-radius: 8px; font-size: 14px; font-weight: 800; margin-left: 12px; box-shadow: 0 2px 6px rgba(59,130,246,0.3);">
                            <?php echo round($percentage); ?>%
                        </div>
                    </div>
                    <p style="margin: 0 0 16px 0; font-size: 13px; color: #6b7280; font-weight: 600;">
                        <i class="fas fa-book" style="color: #3b82f6; margin-right: 6px;"></i><?php echo htmlspecialchars($grade->coursename); ?>
                    </p>
                    <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 10px;">
                        <span style="font-size: 32px; font-weight: 800; color: <?php echo $grade_color; ?>;">
                            <?php echo number_format($grade->finalgrade, 1); ?>
                        </span>
                        <span style="font-size: 16px; color: #6b7280; font-weight: 700;">
                            / <?php echo number_format($grade->grademax, 1); ?>
                        </span>
                    </div>
                    <div style="background: #f3f4f6; border-radius: 12px; height: 10px; overflow: hidden; margin-bottom: 12px; box-shadow: inset 0 2px 4px rgba(0,0,0,0.06);">
                        <div style="background: <?php echo $grade_color; ?>; height: 100%; width: <?php echo $percentage; ?>%; transition: width 0.3s ease; box-shadow: 0 0 8px rgba(59,130,246,0.4);"></div>
                    </div>
                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 12px; color: #6b7280; padding-top: 12px; border-top: 2px solid #f0f4f8;">
                        <span style="font-weight: 700;">
                            <i class="fas fa-user-circle" style="color: #3b82f6; margin-right: 4px;"></i><?php echo htmlspecialchars(fullname($grade)); ?>
                        </span>
                        <span style="background: #f0f9ff; color: #1e40af; padding: 4px 10px; border-radius: 6px; font-weight: 800; border: 1px solid #bfdbfe;">
                            <?php echo $percentage >= 75 ? 'Excellent' : ($percentage >= 50 ? 'Good' : 'Needs Work'); ?>
                        </span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <style>
            .recent-grades-section > div > div:hover {
                transform: translateY(-6px);
                box-shadow: 0 8px 24px rgba(59,130,246,0.2) !important;
                border-color: #3b82f6 !important;
            }
            </style>
        </div>
        <?php endif; ?>
        
        <!-- Lesson Activity Section -->
        <?php if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0 && !empty($lesson_attempts)): ?>
        <div class="parent-section" style="margin-top: 30px;">
            <h2 class="section-title">
                <i class="fas fa-book-reader"></i>
                Recent Lesson Activity (Last 20)
            </h2>
            
            <div style="display: grid; gap: 12px;">
                <?php foreach ($lesson_attempts as $attempt): ?>
                <div style="background: #f0f9ff; padding: 18px; border-radius: 8px; border-left: 4px solid #3b82f6; border: 1px solid #bfdbfe; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 1px 3px rgba(59,130,246,0.1);">
                    <div style="flex: 1;">
                        <h4 style="margin: 0 0 5px 0; font-size: 15px; font-weight: 600; color: #3b82f6;">
                            <i class="fas fa-book" style="color: #3b82f6;"></i>
                            <?php echo htmlspecialchars($attempt->lessonname); ?>
                        </h4>
                        <p style="margin: 0; font-size: 13px; color: #6b7280;">
                            <?php echo htmlspecialchars($attempt->coursename); ?> • <?php echo fullname($attempt); ?>
                        </p>
                    </div>
                    <div style="text-align: right;">
                        <?php if ($attempt->grade !== null): ?>
                        <div style="font-size: 18px; font-weight: 700; color: #3b82f6; margin-bottom: 3px;">
                            <?php echo number_format($attempt->grade, 1); ?>%
                        </div>
                        <?php endif; ?>
                        <div style="font-size: 11px; color: #6b7280;">
                            <?php echo userdate($attempt->timeseen, '%d %b, %H:%M'); ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Forum Activity Section -->
        <?php if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0 && !empty($forum_posts)): ?>
        <div class="parent-section" style="margin-top: 30px;">
            <h2 class="section-title">
                <i class="fas fa-comments"></i>
                Recent Forum Posts (Last 20)
            </h2>
            
            <div style="display: grid; gap: 15px;">
                <?php foreach ($forum_posts as $post): ?>
                <div style="background: #f0f9ff; padding: 20px; border-radius: 12px; border-left: 4px solid #3b82f6; border: 1px solid #bfdbfe; box-shadow: 0 2px 4px rgba(59,130,246,0.1);">
                    <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 12px;">
                        <div style="flex: 1;">
                            <h4 style="margin: 0 0 5px 0; font-size: 15px; font-weight: 600; color: #3b82f6;">
                                <i class="fas fa-comment" style="color: #3b82f6;"></i>
                                <?php echo htmlspecialchars($post->subject ?: 'Re: ' . $post->discussionname); ?>
                            </h4>
                            <p style="margin: 0; font-size: 12px; color: #6b7280;">
                                Forum: <?php echo htmlspecialchars($post->forumname); ?> • <?php echo htmlspecialchars($post->coursename); ?>
                            </p>
                        </div>
                        <span style="font-size: 11px; color: #6b7280; white-space: nowrap; margin-left: 10px;">
                            <?php echo userdate($post->created, '%d %b %Y'); ?>
                        </span>
                    </div>
                    <div style="background: #f9fafb; padding: 12px; border-radius: 8px; font-size: 13px; color: #374151; line-height: 1.6;">
                        <?php echo substr(strip_tags($post->message), 0, 200) . (strlen($post->message) > 200 ? '...' : ''); ?>
                    </div>
                    <div style="margin-top: 10px; font-size: 12px; color: #6b7280;">
                        <i class="fas fa-user"></i> <?php echo fullname($post); ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- All Course Activities Section - Enhanced -->
        <?php if ($selected_child_id && $selected_child_id !== 'all' && $selected_child_id != 0 && !empty($all_activity_data)): ?>
        <div class="parent-section" style="margin-top: 30px;">
            <!-- Section Header with Badge -->
            <div style="background: linear-gradient(135deg, #f0f9ff, #dbeafe); padding: 20px 28px; border-radius: 16px; margin-bottom: 24px; border-left: 6px solid #3b82f6; box-shadow: 0 4px 12px rgba(59, 130, 246, 0.15);">
                <h2 style="font-size: 24px; font-weight: 800; color: #3b82f6; margin: 0 0 10px 0; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <i class="fas fa-th-list" style="color: #3b82f6;"></i>
                    All Course Activities & Content
                    <span style="background: white; color: #3b82f6; padding: 6px 16px; border-radius: 20px; font-size: 13px; font-weight: 800; box-shadow: 0 2px 8px rgba(59, 130, 246, 0.25);">
                        <?php echo count($all_activity_data); ?> items
                    </span>
                </h2>
                <p style="margin: 0; font-size: 14px; color: #1e40af; line-height: 1.6;">
                    <i class="fas fa-info-circle"></i> Complete list of every activity, resource, and content item across all enrolled courses
                </p>
            </div>
            
            <!-- Enhanced Table -->
            <div style="background: white; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08); border: 2px solid #e0f2fe;">
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: separate; border-spacing: 0;">
                        <thead>
                            <tr style="background: linear-gradient(135deg, #3b82f6, #2563eb);">
                                <th style="padding: 16px 20px; text-align: left; color: white; font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; border-bottom: 3px solid #1d4ed8;">
                                    <i class="fas fa-tag"></i> Type
                                </th>
                                <th style="padding: 16px 20px; text-align: left; color: white; font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; border-bottom: 3px solid #1d4ed8;">
                                    <i class="fas fa-bookmark"></i> Activity Name
                                </th>
                                <th style="padding: 16px 20px; text-align: left; color: white; font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; border-bottom: 3px solid #1d4ed8;">
                                    <i class="fas fa-book"></i> Course
                                </th>
                                <th style="padding: 16px 20px; text-align: left; color: white; font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; border-bottom: 3px solid #1d4ed8;">
                                    <i class="fas fa-user"></i> Student
                                </th>
                                <th style="padding: 16px 20px; text-align: left; color: white; font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; border-bottom: 3px solid #1d4ed8;">
                                    <i class="fas fa-calendar"></i> Added
                                </th>
                                <th style="padding: 16px 20px; text-align: center; color: white; font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; border-bottom: 3px solid #1d4ed8;">
                                    <i class="fas fa-eye"></i> Status
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $row_index = 0;
                            foreach (array_slice($all_activity_data, 0, 100) as $activity): 
                                $row_bg = $row_index % 2 == 0 ? '#ffffff' : '#f8fafc';
                                
                                // Color coding by type
                                $type_colors = [
                                    'assign' => ['bg' => '#fef3c7', 'color' => '#92400e', 'icon' => 'file-alt'],
                                    'quiz' => ['bg' => '#f3e8ff', 'color' => '#6b21a8', 'icon' => 'clipboard-check'],
                                    'lesson' => ['bg' => '#dcfce7', 'color' => '#065f46', 'icon' => 'book-reader'],
                                    'forum' => ['bg' => '#fce7f3', 'color' => '#9f1239', 'icon' => 'comments'],
                                    'resource' => ['bg' => '#dbeafe', 'color' => '#1e40af', 'icon' => 'file'],
                                    'page' => ['bg' => '#e0f2fe', 'color' => '#075985', 'icon' => 'file-lines']
                                ];
                                
                                $type_config = $type_colors[$activity['module_type']] ?? ['bg' => '#f3f4f6', 'color' => '#374151', 'icon' => 'puzzle-piece'];
                                $row_index++;
                            ?>
                            <tr style="background: <?php echo $row_bg; ?>; transition: all 0.2s ease;">
                                <td style="padding: 14px 20px; border-bottom: 1px solid #f0f4f8;">
                                    <span style="background: linear-gradient(135deg, <?php echo $type_config['bg']; ?>, <?php echo $type_config['bg']; ?>); color: <?php echo $type_config['color']; ?>; padding: 6px 12px; border-radius: 8px; font-size: 11px; font-weight: 800; text-transform: uppercase; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 6px rgba(0, 0, 0, 0.1);">
                                        <i class="fas fa-<?php echo $type_config['icon']; ?>"></i>
                                        <?php echo htmlspecialchars($activity['module_type']); ?>
                                    </span>
                                </td>
                                <td style="padding: 14px 20px; border-bottom: 1px solid #f0f4f8;">
                                    <strong style="color: #4b5563; font-size: 14px; font-weight: 700;">
                                        <?php echo htmlspecialchars($activity['module_name']); ?>
                                    </strong>
                                </td>
                                <td style="padding: 14px 20px; border-bottom: 1px solid #f0f4f8; color: #4b5563; font-size: 13px; font-weight: 600;">
                                    <?php echo htmlspecialchars($activity['course_name']); ?>
                                </td>
                                <td style="padding: 14px 20px; border-bottom: 1px solid #f0f4f8; color: #6b7280; font-size: 13px; font-weight: 600;">
                                    <i class="fas fa-user-circle" style="color: #3b82f6;"></i>
                                    <?php echo htmlspecialchars($activity['child_name']); ?>
                                </td>
                                <td style="padding: 14px 20px; border-bottom: 1px solid #f0f4f8; color: #6b7280; font-size: 13px; font-weight: 600;">
                                    <i class="fas fa-calendar-plus" style="color: #3b82f6;"></i>
                                    <?php echo userdate($activity['added_date'], '%d %b %Y'); ?>
                                </td>
                                <td style="padding: 14px 20px; border-bottom: 1px solid #f0f4f8; text-align: center;">
                                    <?php if ($activity['visible']): ?>
                                    <span style="background: linear-gradient(135deg, #d1fae5, #a7f3d0); color: #065f46; padding: 5px 12px; border-radius: 16px; font-size: 11px; font-weight: 800; display: inline-flex; align-items: center; gap: 5px; box-shadow: 0 2px 6px rgba(16, 185, 129, 0.2);">
                                        <i class="fas fa-eye"></i> Visible
                                    </span>
                                    <?php else: ?>
                                    <span style="background: linear-gradient(135deg, #fef3c7, #fde68a); color: #92400e; padding: 5px 12px; border-radius: 16px; font-size: 11px; font-weight: 800; display: inline-flex; align-items: center; gap: 5px; box-shadow: 0 2px 6px rgba(245, 158, 11, 0.2);">
                                        <i class="fas fa-eye-slash"></i> Hidden
                                    </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <?php if (count($all_activity_data) > 100): ?>
            <div style="margin-top: 18px; padding: 14px 20px; background: linear-gradient(135deg, #eff6ff, #dbeafe); border-radius: 12px; text-align: center; color: #1e40af; font-weight: 700; box-shadow: 0 2px 8px rgba(59, 130, 246, 0.1);">
                <i class="fas fa-info-circle"></i> Showing first 100 of <strong><?php echo count($all_activity_data); ?></strong> activities
            </div>
            <?php endif; ?>
            
            <style>
            /* Enhanced Table Row Hover Effect */
            .parent-section table tbody tr {
                cursor: pointer;
            }
            .parent-section table tbody tr:hover {
                background: linear-gradient(135deg, #eff6ff, #dbeafe) !important;
                transform: scale(1.005);
                box-shadow: 0 4px 12px rgba(59, 130, 246, 0.15);
            }
            </style>
        </div>
        <?php endif; ?>

    </div>
</div>

<!-- JavaScript -->
<script>
// PHP selected child ID
const selectedChildId = '<?php echo $selected_child_id; ?>';

// Store children data
const childrenData = <?php echo json_encode($children); ?>;

// Select child and reload
function selectChild(childId) {
    console.log('🎯 Child selected:', childId);
    console.log('Type:', typeof childId);
    
    // Validate child ID
    if (!childId || childId === 'undefined' || childId === undefined) {
        console.error('❌ ERROR: Invalid child ID!', childId);
        alert('Error: Could not select child. Please try again.');
        return;
    }
    
    // Ensure it's a number
    childId = parseInt(childId);
    console.log('✅ Validated child ID:', childId);
    
    // Show loading overlay
    const loadingDiv = document.createElement('div');
    loadingDiv.style.cssText = 'position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(255,255,255,0.9); z-index: 9999; display: flex; align-items: center; justify-content: center;';
    loadingDiv.innerHTML = '<div style="background: white; padding: 40px; border-radius: 12px; box-shadow: 0 8px 32px rgba(59,130,246,0.15); border: 1px solid #bfdbfe; text-align: center;"><div style="width: 80px; height: 80px; margin: 0 auto 20px; border: 4px solid #dbeafe; border-top-color: #3b82f6; border-radius: 50%; animation: spin 1s linear infinite;"></div><p style="margin: 0; color: #3b82f6; font-weight: 600; font-size: 18px;">Loading child data...</p></div><style>@keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); }}</style>';
    document.body.appendChild(loadingDiv);
    
    // Redirect
    console.log('🔄 Redirecting to: ?child=' + childId);
    setTimeout(() => {
        window.location.href = '?child=' + childId;
    }, 500);
}

// Clear selection and show empty state
function clearSelection() {
    console.log('Clearing selection - showing empty state');
    
    // Show loading overlay
    const loadingDiv = document.createElement('div');
    loadingDiv.style.cssText = 'position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(255,255,255,0.9); z-index: 9999; display: flex; align-items: center; justify-content: center;';
    loadingDiv.innerHTML = '<div style="background: white; padding: 40px; border-radius: 12px; box-shadow: 0 8px 32px rgba(59,130,246,0.15); border: 1px solid #bfdbfe; text-align: center;"><div style="width: 80px; height: 80px; margin: 0 auto 20px; border: 4px solid #dbeafe; border-top-color: #3b82f6; border-radius: 50%; animation: spin 1s linear infinite;"></div><p style="margin: 0; color: #3b82f6; font-weight: 600; font-size: 18px;">Clearing selection...</p></div><style>@keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); }}</style>';
    document.body.appendChild(loadingDiv);
    
    // Redirect to empty state
    setTimeout(() => {
        window.location.href = '?child=0';
    }, 500);
}

// Refresh data
function refreshData() {
    location.reload();
}

// Table checkbox select all
document.addEventListener('DOMContentLoaded', function() {
    // Debug logging
    console.log('📊 Page loaded. Selected child ID:', selectedChildId);
    console.log('👶 Children data:', childrenData);
    console.log('🔍 Type of selectedChildId:', typeof selectedChildId);
    
    // Verify child cards
    const childCards = document.querySelectorAll('.child-card');
    console.log('🎯 Found', childCards.length, 'child cards');
    
    childCards.forEach((card, index) => {
        const childId = card.getAttribute('data-child-id');
        console.log(`Card ${index + 1}: ID = ${childId}, onclick set = ${card.onclick ? 'YES' : 'NO'}`);
        
        // Add click event listener as backup
        card.addEventListener('click', function() {
            const id = this.getAttribute('data-child-id');
            console.log('🖱️ Card clicked! Child ID from data attribute:', id);
            if (id && id !== 'undefined') {
                selectChild(parseInt(id));
            }
        });
    });
    
    document.querySelectorAll('thead .table-checkbox').forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            const table = this.closest('table');
            const checkboxes = table.querySelectorAll('tbody .table-checkbox');
            checkboxes.forEach(cb => cb.checked = this.checked);
        });
    });
    
    // Add visual indicator if child is selected
    if (selectedChildId && selectedChildId !== 'all' && selectedChildId != '0') {
        console.log('✅ Specific child selected, adding filter badge');
        const selectedName = childrenData.find(c => c.id == selectedChildId);
        if (selectedName) {
            // Add badge showing filtered view
            const breadcrumb = document.querySelector('.parent-breadcrumb');
            if (breadcrumb) {
                const badge = document.createElement('span');
                badge.style.cssText = 'background: #3b82f6; color: white; padding: 4px 12px; border-radius: 8px; font-size: 12px; font-weight: 600; margin-left: 10px;';
                badge.innerHTML = '<i class="fas fa-filter"></i> Filtered: ' + selectedName.name;
                breadcrumb.appendChild(badge);
            }
        }
    } else {
        console.log('⚪ No child selected (empty state)');
    }
});
</script>

<?php
echo $OUTPUT->footer();
?>

