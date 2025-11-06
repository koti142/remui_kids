<?php
/**
 * Parent Dashboard - Attendance & Activity Tracking
 * View children's attendance, login/logout activities, and time spent
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/parent_attendance.php');
$PAGE->set_title('Attendance & Activity - Parent Dashboard');
$PAGE->set_heading('Attendance & Activity');
$PAGE->set_pagelayout('standard');

$userid = $USER->id;

// Get view parameter (daily, weekly, monthly)
$view = optional_param('view', 'daily', PARAM_ALPHA);
$date_param = optional_param('date', date('Y-m-d'), PARAM_TEXT);
$debug = optional_param('debug', 0, PARAM_INT); // Add ?debug=1 to URL to see raw data

// Include child session manager for persistent selection
require_once('lib/child_session.php');
$selected_child = get_selected_child();

// Get children
$children_records = [];
$children = [];

try {
    if ($DB->get_manager()->table_exists('company_users')) {
        $parent_company = $DB->get_record('company_users', ['userid' => $userid]);
        
        if ($parent_company) {
            $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.email, u.timecreated,
                           c.id as cohortid, c.name as cohortname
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
    
    if (empty($children_records)) {
        $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.email, u.timecreated,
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
    
    foreach ($children_records as $child) {
        $class = 'N/A';
        if (!empty($child->cohortname) && preg_match('/grade[\s]*(\d+)/i', $child->cohortname, $matches)) {
            $class = $matches[1];
        }
        
        $children[] = [
            'id' => $child->id,
            'name' => fullname($child),
            'class' => $class,
            'email' => $child->email
        ];
    }
} catch (Exception $e) {
    debugging('Error: ' . $e->getMessage());
}

// Calculate date ranges based on view
$start_time = 0;
$end_time = time();

switch ($view) {
    case 'daily':
        $date = new DateTime($date_param);
        $start_time = $date->setTime(0, 0, 0)->getTimestamp();
        $end_time = $date->setTime(23, 59, 59)->getTimestamp();
        break;
    case 'weekly':
        $date = new DateTime($date_param);
        $date->modify('monday this week');
        $start_time = $date->setTime(0, 0, 0)->getTimestamp();
        $date->modify('+6 days');
        $end_time = $date->setTime(23, 59, 59)->getTimestamp();
        break;
    case 'monthly':
        $date = new DateTime($date_param);
        $start_time = mktime(0, 0, 0, $date->format('n'), 1, $date->format('Y'));
        $end_time = mktime(23, 59, 59, $date->format('n'), $date->format('t'), $date->format('Y'));
        break;
}

// Get target children
$target_children = ($selected_child && $selected_child !== 'all' && $selected_child != 0) ? [$selected_child] : array_column($children, 'id');

// Initialize data arrays
$login_logout_activities = [];
$daily_time_spent = [];
$attendance_summary = [
    'total_days_present' => 0,
    'total_days_absent' => 0,
    'total_login_sessions' => 0,
    'average_time_per_day' => 0,
    'total_time_spent' => 0
];

if (!empty($target_children)) {
    list($insql, $params) = $DB->get_in_or_equal($target_children, SQL_PARAMS_NAMED);
    $params['start_time'] = $start_time;
    $params['end_time'] = $end_time;
    
    // APPROACH 1: Try to get explicit login/logout events first
    $sql = "SELECT id, userid, timecreated, action
            FROM {logstore_standard_log}
            WHERE userid $insql
            AND timecreated >= :start_time
            AND timecreated <= :end_time
            AND action IN ('loggedin', 'loggedout')
            ORDER BY userid ASC, timecreated ASC";
    
    try {
        $login_logout_events = $DB->get_records_sql($sql, $params);
        
        // Pair login with logout events for each child
        if (!empty($login_logout_events)) {
            $events_by_user = [];
            foreach ($login_logout_events as $event) {
                if (!isset($events_by_user[$event->userid])) {
                    $events_by_user[$event->userid] = [];
                }
                $events_by_user[$event->userid][] = $event;
            }
            
            foreach ($events_by_user as $userid => $events) {
                $child_name = '';
                foreach ($children as $child) {
                    if ($child['id'] == $userid) {
                        $child_name = $child['name'];
                        break;
                    }
                }
                
                $current_login = null;
                foreach ($events as $event) {
                    if ($event->action === 'loggedin') {
                        $current_login = $event->timecreated;
                    } elseif ($event->action === 'loggedout' && $current_login !== null) {
                        $duration = $event->timecreated - $current_login;
                        $date_key = date('Y-m-d', $current_login);
                        
                        $login_logout_activities[] = [
                            'child_id' => $userid,
                            'child_name' => $child_name,
                            'login_time' => $current_login,
                            'logout_time' => $event->timecreated,
                            'duration' => $duration,
                            'date' => $date_key,
                            'type' => 'explicit' // Explicit login/logout pair
                        ];
                        
                        if (!isset($daily_time_spent[$date_key])) {
                            $daily_time_spent[$date_key] = 0;
                        }
                        $daily_time_spent[$date_key] += $duration;
                        
                        $current_login = null;
                    }
                }
            }
            
            $attendance_summary['total_login_sessions'] = count($login_logout_activities);
        }
    } catch (Exception $e) {
        debugging('Login/Logout query error: ' . $e->getMessage());
    }
    
    // APPROACH 2: Activity-based session detection (more reliable for time tracking)
    // Get all user activities to detect active sessions
    $sql = "SELECT id, userid, timecreated, action, target, courseid
            FROM {logstore_standard_log}
            WHERE userid $insql
            AND timecreated >= :start_time2
            AND timecreated <= :end_time2
            ORDER BY userid ASC, timecreated ASC
            LIMIT 1000";
    
    $params2 = $params;
    $params2['start_time2'] = $start_time;
    $params2['end_time2'] = $end_time;
    
    try {
        $all_activities = $DB->get_records_sql($sql, $params2);
        
        if (!empty($all_activities)) {
            // Group activities by user
            $activities_by_user = [];
            foreach ($all_activities as $activity) {
                if (!isset($activities_by_user[$activity->userid])) {
                    $activities_by_user[$activity->userid] = [];
                }
                $activities_by_user[$activity->userid][] = $activity;
            }
            
            // Detect sessions based on activity patterns (30-minute inactivity = new session)
            $INACTIVITY_THRESHOLD = 30 * 60; // 30 minutes
            
            foreach ($activities_by_user as $userid => $activities) {
                $child_name = '';
                foreach ($children as $child) {
                    if ($child['id'] == $userid) {
                        $child_name = $child['name'];
                        break;
                    }
                }
                
                $current_session_start = null;
                $last_activity_time = null;
                
                foreach ($activities as $activity) {
                    if ($current_session_start === null) {
                        // Start new session
                        $current_session_start = $activity->timecreated;
                        $last_activity_time = $activity->timecreated;
                    } elseif (($activity->timecreated - $last_activity_time) > $INACTIVITY_THRESHOLD) {
                        // Inactivity detected, close current session
                        $duration = $last_activity_time - $current_session_start;
                        $date_key = date('Y-m-d', $current_session_start);
                        
                        // Only add if duration is reasonable (more than 1 minute, less than 24 hours)
                        if ($duration >= 60 && $duration <= (24 * 60 * 60)) {
                            // Check if we already have explicit login/logout for this time
                            $is_duplicate = false;
                            foreach ($login_logout_activities as $existing) {
                                if ($existing['child_id'] == $userid && 
                                    abs($existing['login_time'] - $current_session_start) < 300) { // Within 5 minutes
                                    $is_duplicate = true;
                                    break;
                                }
                            }
                            
                            if (!$is_duplicate) {
                                $login_logout_activities[] = [
                                    'child_id' => $userid,
                                    'child_name' => $child_name,
                                    'login_time' => $current_session_start,
                                    'logout_time' => $last_activity_time,
                                    'duration' => $duration,
                                    'date' => $date_key,
                                    'type' => 'detected' // Activity-based detection
                                ];
                                
                                if (!isset($daily_time_spent[$date_key])) {
                                    $daily_time_spent[$date_key] = 0;
                                }
                                $daily_time_spent[$date_key] += $duration;
                            }
                        }
                        
                        // Start new session
                        $current_session_start = $activity->timecreated;
                        $last_activity_time = $activity->timecreated;
                    } else {
                        // Continue current session
                        $last_activity_time = $activity->timecreated;
                    }
                }
                
                // Close final session
                if ($current_session_start !== null && $last_activity_time !== null) {
                    $duration = $last_activity_time - $current_session_start;
                    $date_key = date('Y-m-d', $current_session_start);
                    
                    if ($duration >= 60 && $duration <= (24 * 60 * 60)) {
                        $is_duplicate = false;
                        foreach ($login_logout_activities as $existing) {
                            if ($existing['child_id'] == $userid && 
                                abs($existing['login_time'] - $current_session_start) < 300) {
                                $is_duplicate = true;
                                break;
                            }
                        }
                        
                        if (!$is_duplicate) {
                            $login_logout_activities[] = [
                                'child_id' => $userid,
                                'child_name' => $child_name,
                                'login_time' => $current_session_start,
                                'logout_time' => $last_activity_time,
                                'duration' => $duration,
                                'date' => $date_key,
                                'type' => 'detected'
                            ];
                            
                            if (!isset($daily_time_spent[$date_key])) {
                                $daily_time_spent[$date_key] = 0;
                            }
                            $daily_time_spent[$date_key] += $duration;
                        }
                    }
                }
            }
            
            // Update session count
            $attendance_summary['total_login_sessions'] = count($login_logout_activities);
            
            // Calculate days present based on activities
            $activities_by_date = [];
            foreach ($all_activities as $activity) {
                $date_key = date('Y-m-d', $activity->timecreated);
                $activities_by_date[$date_key] = true;
            }
            $attendance_summary['total_days_present'] = count($activities_by_date);
            
            // Calculate total days in range
            $days_in_range = ceil(($end_time - $start_time) / (24 * 60 * 60));
            $attendance_summary['total_days_absent'] = max(0, $days_in_range - $attendance_summary['total_days_present']);
        }
    } catch (Exception $e) {
        debugging('Activity detection error: ' . $e->getMessage());
    }
    
    // Sort activities by time (most recent first)
    usort($login_logout_activities, function($a, $b) {
        return $b['login_time'] - $a['login_time'];
    });
    
    // Calculate average time per day
    if (count($daily_time_spent) > 0) {
        $attendance_summary['total_time_spent'] = array_sum($daily_time_spent);
        $attendance_summary['average_time_per_day'] = $attendance_summary['total_time_spent'] / count($daily_time_spent);
    }
    
    // Debug information (only shown when ?debug=1 is in URL)
    if ($debug) {
        $debug_info = [
            'query_time' => date('Y-m-d H:i:s'),
            'date_range' => [
                'start' => date('Y-m-d H:i:s', $start_time),
                'end' => date('Y-m-d H:i:s', $end_time),
                'unix_start' => $start_time,
                'unix_end' => $end_time
            ],
            'target_children' => $target_children,
            'activities_found' => count($login_logout_activities),
            'days_with_activity' => count($daily_time_spent),
            'raw_activities' => $login_logout_activities,
            'daily_totals' => $daily_time_spent,
            'summary' => $attendance_summary
        ];
    }
}

// Helper function to format duration
function format_duration($seconds) {
    $hours = floor($seconds / 3600);
    $minutes = floor(($seconds % 3600) / 60);
    
    if ($hours > 0) {
        return $hours . 'h ' . $minutes . 'm';
    } elseif ($minutes > 0) {
        return $minutes . 'm';
    } else {
        return '< 1m';
    }
}

echo $OUTPUT->header();
include_once('components/parent_sidebar.php');
?>

<link rel="stylesheet" href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/style/parent_dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<style>
/* Compact Styles */
.view-tabs {
    display: flex;
    gap: 8px;
    margin-bottom: 15px;
    background: white;
    padding: 6px;
    border-radius: 10px;
    box-shadow: 0 1px 4px rgba(0,0,0,0.06);
}
.view-tab {
    flex: 1;
    padding: 8px 14px;
    text-align: center;
    border-radius: 6px;
    text-decoration: none;
    color: #6b7280;
    font-weight: 600;
    font-size: 12px;
    transition: all 0.2s ease;
    border: 1px solid transparent;
}
.view-tab:hover {
    background: #f3f4f6;
    color: #6b7280;
}
.view-tab.active {
    background: linear-gradient(135deg, #3b82f6, #2563eb);
    color: white;
    box-shadow: 0 2px 6px rgba(59, 130, 246, 0.3);
}
.attendance-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
    margin-bottom: 15px;
}
.stat-card {
    background: white;
    padding: 12px;
    border-radius: 10px;
    box-shadow: 0 1px 4px rgba(0,0,0,0.06);
    text-align: center;
    border-left: 3px solid;
}
.stat-icon {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 8px;
    font-size: 16px;
    color: white;
}
.stat-value {
    font-size: 22px;
    font-weight: 700;
    margin-bottom: 4px;
    line-height: 1;
}
.stat-label {
    font-size: 10px;
    color: #6b7280;
    text-transform: uppercase;
    font-weight: 700;
}
.date-navigator {
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: white;
    padding: 12px 15px;
    border-radius: 10px;
    margin-bottom: 15px;
    box-shadow: 0 1px 4px rgba(0,0,0,0.06);
}
.date-nav-btn {
    background: #f3f4f6;
    border: none;
    padding: 6px 12px;
    border-radius: 6px;
    cursor: pointer;
    color: #6b7280;
    font-weight: 600;
    font-size: 12px;
    transition: all 0.2s ease;
}
.date-nav-btn:hover {
    background: #e5e7eb;
}
.date-display {
    font-size: 14px;
    font-weight: 700;
    color: #4b5563;
}
.timeline-container {
    background: white;
    border-radius: 10px;
    padding: 15px;
    box-shadow: 0 1px 4px rgba(0,0,0,0.06);
    margin-bottom: 15px;
}
.timeline-item {
    display: flex;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid #f0f4f8;
    position: relative;
}
.timeline-item:last-child {
    border-bottom: none;
}
.timeline-time {
    min-width: 80px;
    color: #6b7280;
    font-weight: 600;
    font-size: 11px;
}
.timeline-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    margin-top: 3px;
    flex-shrink: 0;
}
.timeline-dot.login {
    background: #10b981;
}
.timeline-dot.logout {
    background: #ef4444;
}
.timeline-content {
    flex: 1;
}
.timeline-title {
    font-weight: 600;
    color: #4b5563;
    margin-bottom: 2px;
    font-size: 13px;
}
.timeline-duration {
    color: #6b7280;
    font-size: 11px;
}
.chart-container {
    background: white;
    border-radius: 10px;
    padding: 15px;
    box-shadow: 0 1px 4px rgba(0,0,0,0.06);
    margin-bottom: 15px;
}
.chart-wrapper {
    position: relative;
    height: 200px;
}
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #9ca3af;
}
.empty-state i {
    font-size: 64px;
    margin-bottom: 20px;
    opacity: 0.5;
}
</style>

<div class="parent-main-content">
    <div class="parent-content-wrapper">
        
        <nav class="parent-breadcrumb" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
            <div style="font-size: 12px;">
                <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" class="breadcrumb-link">Dashboard</a>
                <i class="fas fa-chevron-right breadcrumb-separator" style="font-size: 10px;"></i>
                <span class="breadcrumb-current">Attendance & Activity</span>
            </div>
            <?php if (!$debug): ?>
            <a href="?view=<?php echo $view; ?>&date=<?php echo $date_param; ?>&debug=1" 
               style="background: #1f2937; color: #10b981; padding: 4px 10px; border-radius: 6px; text-decoration: none; font-size: 10px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;">
                <i class="fas fa-bug"></i> Debug
            </a>
            <?php endif; ?>
        </nav>

        <?php 
        // Show selected child banner
        if ($selected_child && $selected_child !== 'all' && $selected_child != 0):
            $selected_child_name = '';
            foreach ($children as $child) {
                if ($child['id'] == $selected_child) {
                    $selected_child_name = $child['name'];
                    break;
                }
            }
        ?>
        <div style="display: inline-flex; align-items: center; gap: 6px; background: #dbeafe; padding: 6px 12px; border-radius: 12px; margin-bottom: 12px; border: 1px solid #93c5fd;">
            <i class="fas fa-user-check" style="color: #3b82f6; font-size: 11px;"></i>
            <span style="font-size: 12px; font-weight: 700; color: #3b82f6;"><?php echo htmlspecialchars($selected_child_name); ?></span>
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" 
               style="color: #3b82f6; text-decoration: none; font-size: 11px; font-weight: 600; margin-left: 2px;"
               title="Change Child">
                <i class="fas fa-sync-alt"></i>
            </a>
        </div>
        <?php endif; ?>

        <!-- Clear Page Header -->
        <div style="background: linear-gradient(135deg, #3b82f6, #2563eb); padding: 20px 24px; border-radius: 12px; margin-bottom: 15px; color: white; box-shadow: 0 2px 8px rgba(59, 130, 246, 0.2);">
            <h1 style="margin: 0 0 8px 0; font-size: 22px; font-weight: 700;">
                <i class="fas fa-calendar-check"></i> Attendance & Activity Tracking
            </h1>
            <p style="margin: 0; font-size: 12px; opacity: 0.9; line-height: 1.5;">
                Track when your child logs in, how long they study, and what they do on the platform
            </p>
        </div>

        <?php if (!empty($children)): ?>

        <!-- DEBUG MODE - Shows raw data being fetched -->
        <?php if ($debug && isset($debug_info)): ?>
        <div style="background: #1f2937; color: #10b981; padding: 20px; border-radius: 12px; margin-bottom: 20px; font-family: 'Courier New', monospace; font-size: 13px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <h3 style="color: #10b981; margin: 0;">🔍 DEBUG MODE - REAL DATA VERIFICATION</h3>
                <span style="background: #ef4444; color: white; padding: 4px 12px; border-radius: 4px; font-size: 11px; animation: blink 1s infinite;">LIVE</span>
            </div>
            <div style="background: #111827; padding: 15px; border-radius: 8px; margin-bottom: 10px;">
                <strong style="color: #3b82f6;">Query Executed At:</strong> <?php echo $debug_info['query_time']; ?><br>
                <strong style="color: #3b82f6;">Date Range:</strong> <?php echo $debug_info['date_range']['start']; ?> to <?php echo $debug_info['date_range']['end']; ?><br>
                <strong style="color: #3b82f6;">Unix Timestamps:</strong> <?php echo $debug_info['date_range']['unix_start']; ?> - <?php echo $debug_info['date_range']['unix_end']; ?><br>
                <strong style="color: #3b82f6;">Target Child IDs:</strong> <?php echo implode(', ', $debug_info['target_children']); ?><br>
                <strong style="color: #3b82f6;">Database Tables Used:</strong> mdl_logstore_standard_log, mdl_user<br>
                <strong style="color: #3b82f6;">Data Source:</strong> <span style="color: #10b981; font-weight: bold;">REAL MOODLE DATABASE</span>
            </div>
            <div style="background: #111827; padding: 15px; border-radius: 8px; margin-bottom: 10px;">
                <strong style="color: #f59e0b;">Results Summary:</strong><br>
                • Activities Found: <strong style="color: #10b981;"><?php echo $debug_info['activities_found']; ?></strong><br>
                • Days with Activity: <strong style="color: #10b981;"><?php echo $debug_info['days_with_activity']; ?></strong><br>
                • Days Present: <strong style="color: #10b981;"><?php echo $debug_info['summary']['total_days_present']; ?></strong><br>
                • Total Sessions: <strong style="color: #10b981;"><?php echo $debug_info['summary']['total_login_sessions']; ?></strong><br>
                • Total Time: <strong style="color: #10b981;"><?php echo format_duration($debug_info['summary']['total_time_spent']); ?></strong>
            </div>
            <?php if (!empty($debug_info['raw_activities'])): ?>
            <details style="background: #111827; padding: 15px; border-radius: 8px;">
                <summary style="cursor: pointer; color: #f59e0b; font-weight: bold;">View Raw Activity Data (<?php echo count($debug_info['raw_activities']); ?> records)</summary>
                <pre style="margin-top: 10px; white-space: pre-wrap; font-size: 11px; max-height: 400px; overflow-y: auto;"><?php echo htmlspecialchars(json_encode($debug_info['raw_activities'], JSON_PRETTY_PRINT)); ?></pre>
            </details>
            <?php endif; ?>
            <div style="margin-top: 15px; padding: 10px; background: #059669; border-radius: 6px; color: white;">
                <strong>✅ VERIFICATION COMPLETE:</strong> All data displayed on this page is fetched in real-time from your Moodle database. No mock or fake data is used.
            </div>
            <div style="margin-top: 10px; text-align: center;">
                <a href="?view=<?php echo $view; ?>&date=<?php echo $date_param; ?>" style="color: #60a5fa; text-decoration: underline;">Hide Debug Info</a>
            </div>
        </div>
        <style>
            @keyframes blink { 0%, 100% { opacity: 1; } 50% { opacity: 0.5; } }
        </style>
        <?php endif; ?>

        <!-- Step 1: Choose Time Period -->
        <div style="background: white; padding: 15px 18px; border-radius: 10px; margin-bottom: 15px; box-shadow: 0 1px 4px rgba(0,0,0,0.06); border-left: 3px solid #3b82f6;">
            <div style="font-size: 11px; color: #6b7280; font-weight: 700; text-transform: uppercase; margin-bottom: 8px;">
                <i class="fas fa-filter"></i> STEP 1: Choose Time Period
            </div>
            <div class="view-tabs" style="margin-bottom: 0;">
                <a href="?view=daily&date=<?php echo date('Y-m-d'); ?>" class="view-tab <?php echo $view === 'daily' ? 'active' : ''; ?>">
                    <i class="fas fa-calendar-day"></i> Daily
                </a>
                <a href="?view=weekly&date=<?php echo date('Y-m-d'); ?>" class="view-tab <?php echo $view === 'weekly' ? 'active' : ''; ?>">
                    <i class="fas fa-calendar-week"></i> Weekly
                </a>
                <a href="?view=monthly&date=<?php echo date('Y-m-d'); ?>" class="view-tab <?php echo $view === 'monthly' ? 'active' : ''; ?>">
                    <i class="fas fa-calendar-alt"></i> Monthly
                </a>
            </div>
        </div>

        <!-- Step 2: Select Date -->
        <div style="background: white; padding: 12px 18px; border-radius: 10px; margin-bottom: 15px; box-shadow: 0 1px 4px rgba(0,0,0,0.06); border-left: 3px solid #10b981;">
            <div style="font-size: 11px; color: #6b7280; font-weight: 700; text-transform: uppercase; margin-bottom: 8px;">
                <i class="fas fa-calendar"></i> STEP 2: Navigate Date
            </div>
            <div class="date-navigator" style="margin-bottom: 0; padding: 8px 12px;">
            <?php 
            $prev_date = '';
            $next_date = '';
            $current_display = '';
            
            switch ($view) {
                case 'daily':
                    $date_obj = new DateTime($date_param);
                    $current_display = $date_obj->format('l, F j, Y');
                    $prev_date = $date_obj->modify('-1 day')->format('Y-m-d');
                    $date_obj = new DateTime($date_param);
                    $next_date = $date_obj->modify('+1 day')->format('Y-m-d');
                    break;
                case 'weekly':
                    $date_obj = new DateTime($date_param);
                    $date_obj->modify('monday this week');
                    $week_start = clone $date_obj;
                    $week_end = clone $date_obj;
                    $week_end->modify('+6 days');
                    $current_display = $week_start->format('M j') . ' - ' . $week_end->format('M j, Y');
                    $prev_date = $week_start->modify('-7 days')->format('Y-m-d');
                    $next_date = $week_start->modify('+14 days')->format('Y-m-d');
                    break;
                case 'monthly':
                    $date_obj = new DateTime($date_param);
                    $current_display = $date_obj->format('F Y');
                    $prev_date = $date_obj->modify('-1 month')->format('Y-m-d');
                    $date_obj = new DateTime($date_param);
                    $next_date = $date_obj->modify('+1 month')->format('Y-m-d');
                    break;
            }
            ?>
            <button class="date-nav-btn" onclick="window.location.href='?view=<?php echo $view; ?>&date=<?php echo $prev_date; ?>'">
                <i class="fas fa-chevron-left"></i> Previous
            </button>
            <div class="date-display">
                <?php echo $current_display; ?>
            </div>
            <button class="date-nav-btn" onclick="window.location.href='?view=<?php echo $view; ?>&date=<?php echo $next_date; ?>'">
                Next <i class="fas fa-chevron-right"></i>
            </button>
            </div>
        </div>

        <!-- Color Guide Legend -->
        <div style="background: white; padding: 12px 15px; border-radius: 10px; margin-bottom: 15px; border: 2px solid #e5e7eb; box-shadow: 0 1px 4px rgba(0,0,0,0.04);">
            <div style="font-size: 11px; color: #6b7280; font-weight: 700; margin-bottom: 8px;">
                <i class="fas fa-palette"></i> COLOR GUIDE
            </div>
            <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; font-size: 10px;">
                <div style="display: flex; align-items: center; gap: 6px;">
                    <div style="width: 3px; height: 20px; background: #10b981; border-radius: 2px;"></div>
                    <span style="color: #065f46; font-weight: 600;">✓ Verified Login</span>
                </div>
                <div style="display: flex; align-items: center; gap: 6px;">
                    <div style="width: 3px; height: 20px; background: #3b82f6; border-radius: 2px;"></div>
                    <span style="color: #1e40af; font-weight: 600;">~ Estimated Session</span>
                </div>
                <div style="display: flex; align-items: center; gap: 6px;">
                    <div style="width: 3px; height: 20px; background: #f59e0b; border-radius: 2px;"></div>
                    <span style="color: #92400e; font-weight: 600;">📊 Time Tracking</span>
                </div>
                <div style="display: flex; align-items: center; gap: 6px;">
                    <div style="width: 3px; height: 20px; background: #8b5cf6; border-radius: 2px;"></div>
                    <span style="color: #6b21a8; font-weight: 600;">📋 Activity Log</span>
                </div>
            </div>
        </div>
        
        <!-- Summary Statistics (Quick Overview) -->
        <div style="background: linear-gradient(135deg, #eff6ff, #dbeafe); padding: 15px 18px; border-radius: 10px; margin-bottom: 15px; border-left: 3px solid #f59e0b;">
            <div style="font-size: 11px; color: #1e40af; font-weight: 700; text-transform: uppercase; margin-bottom: 4px;">
                <i class="fas fa-chart-pie"></i> QUICK SUMMARY
            </div>
            <div style="font-size: 10px; color: #3b82f6; margin-bottom: 10px;">
                Key metrics for the selected period
            </div>
        
        <!-- Compact Statistics Cards -->
        <div class="attendance-stats">
            <div class="stat-card" style="border-left-color: #10b981;">
                <div class="stat-icon" style="background: linear-gradient(135deg, #10b981, #059669);">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-value" style="color: #10b981;">
                    <?php echo $attendance_summary['total_days_present']; ?>
                </div>
                <div class="stat-label">Days Active</div>
            </div>
            
            <div class="stat-card" style="border-left-color: #3b82f6;">
                <div class="stat-icon" style="background: linear-gradient(135deg, #3b82f6, #2563eb);">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-value" style="color: #3b82f6;">
                    <?php echo format_duration($attendance_summary['average_time_per_day']); ?>
                </div>
                <div class="stat-label">Avg Time/Day</div>
            </div>
            
            <div class="stat-card" style="border-left-color: #f59e0b;">
                <div class="stat-icon" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                    <i class="fas fa-hourglass-half"></i>
                </div>
                <div class="stat-value" style="color: #f59e0b;">
                    <?php echo format_duration($attendance_summary['total_time_spent']); ?>
                </div>
                <div class="stat-label">Total Time</div>
            </div>
            
            <div class="stat-card" style="border-left-color: #8b5cf6;">
                <div class="stat-icon" style="background: linear-gradient(135deg, #8b5cf6, #7c3aed);">
                    <i class="fas fa-sign-in-alt"></i>
                </div>
                <div class="stat-value" style="color: #8b5cf6;">
                    <?php echo $attendance_summary['total_login_sessions']; ?>
                </div>
                <div class="stat-label">Sessions</div>
            </div>
        </div>
        </div>

        <!-- Daily Time Spent Breakdown -->
        <?php if (!empty($daily_time_spent)): ?>
        <div class="parent-section">
            <div style="background: linear-gradient(135deg, #f0fdf4, #dcfce7); padding: 12px 18px; border-radius: 10px; margin-bottom: 12px; border-left: 3px solid #10b981;">
                <h2 style="font-size: 14px; font-weight: 700; color: #065f46; margin: 0 0 4px 0;">
                    <i class="fas fa-table"></i> Daily Breakdown
                </h2>
                <p style="margin: 0; font-size: 10px; color: #059669;">
                    Time spent on the platform each day
                </p>
            </div>
            
            <div class="table-container">
                <table class="parent-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Day of Week</th>
                            <th>Time Spent</th>
                            <th>Sessions</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        // Sort by date (most recent first)
                        krsort($daily_time_spent);
                        
                        foreach ($daily_time_spent as $date => $total_seconds): 
                            // Count sessions for this day
                            $day_sessions = array_filter($login_logout_activities, function($activity) use ($date) {
                                return $activity['date'] === $date;
                            });
                            $session_count = count($day_sessions);
                            
                            // Format time
                            $hours = floor($total_seconds / 3600);
                            $minutes = floor(($total_seconds % 3600) / 60);
                            $time_display = '';
                            if ($hours > 0) {
                                $time_display = $hours . 'h ' . $minutes . 'm';
                            } else {
                                $time_display = $minutes . 'm';
                            }
                            
                            // Get day name
                            $timestamp = strtotime($date);
                            $day_name = date('l', $timestamp);
                            $formatted_date = date('M j, Y', $timestamp);
                            
                            // Determine status based on time spent
                            $status_class = '';
                            $status_text = '';
                            if ($hours >= 2) {
                                $status_class = 'status-paid'; // Green
                                $status_text = 'Excellent';
                            } elseif ($hours >= 1 || $minutes >= 30) {
                                $status_class = 'status-pending'; // Yellow/Orange
                                $status_text = 'Good';
                            } else {
                                $status_class = 'status-due'; // Red
                                $status_text = 'Low';
                            }
                        ?>
                        <tr>
                            <td><strong><?php echo $formatted_date; ?></strong></td>
                            <td><?php echo $day_name; ?></td>
                            <td>
                                <span style="font-size: 16px; font-weight: 700; color: #3b82f6;">
                                    <?php echo $time_display; ?>
                                </span>
                            </td>
                            <td>
                                <span style="background: #dbeafe; color: #1e40af; padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 600;">
                                    <?php echo $session_count; ?> session<?php echo $session_count != 1 ? 's' : ''; ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $status_class; ?>">
                                    <?php echo $status_text; ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr style="background: #f9fafb; font-weight: bold;">
                            <td colspan="2">TOTAL</td>
                            <td>
                                <span style="font-size: 18px; font-weight: 700; color: #1f2937;">
                                    <?php echo format_duration($attendance_summary['total_time_spent']); ?>
                                </span>
                            </td>
                            <td>
                                <span style="background: #3b82f6; color: white; padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 600;">
                                    <?php echo $attendance_summary['total_login_sessions']; ?> sessions
                                </span>
                            </td>
                            <td>
                                <span style="color: #10b981; font-weight: 700;">
                                    <?php echo count($daily_time_spent); ?> days
                                </span>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            
            <!-- Compact Daily Average Info -->
            <div style="background: linear-gradient(135deg, #dbeafe, #bfdbfe); padding: 12px 15px; border-radius: 10px; margin-top: 15px; border-left: 3px solid #3b82f6;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <div style="width: 36px; height: 36px; background: #3b82f6; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 16px;">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <div style="flex: 1;">
                        <div style="font-size: 11px; color: #1e40af; font-weight: 700; margin-bottom: 3px;">Average Time Per Day</div>
                        <div style="font-size: 18px; font-weight: 700; color: #3b82f6;">
                            <?php echo format_duration($attendance_summary['average_time_per_day']); ?>
                        </div>
                    </div>
                    <div style="text-align: right;">
                        <div style="font-size: 10px; color: #1e40af; margin-bottom: 3px;">Based on</div>
                        <div style="font-size: 16px; font-weight: 700; color: #3b82f6;">
                            <?php echo count($daily_time_spent); ?> days
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Time Spent Chart -->
        <?php if (!empty($daily_time_spent)): ?>
        <div class="parent-section">
            <div style="background: linear-gradient(135deg, #fef3c7, #fde68a); padding: 12px 18px; border-radius: 10px; margin-bottom: 12px; border-left: 3px solid #f59e0b;">
                <h3 style="font-size: 14px; font-weight: 700; color: #92400e; margin: 0 0 4px 0;">
                    <i class="fas fa-chart-bar"></i> Visual Chart
                </h3>
                <p style="margin: 0; font-size: 10px; color: #d97706;">
                    Time spent trends over selected period
                </p>
            </div>
            <div class="chart-container" style="margin-bottom: 0;">
                <div class="chart-wrapper">
                    <canvas id="timeSpentChart"></canvas>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Login/Logout Activity Timeline -->
        <?php if (!empty($login_logout_activities)): ?>
        <div class="parent-section">
            <div style="background: linear-gradient(135deg, #fce7f3, #fbcfe8); padding: 12px 18px; border-radius: 10px; margin-bottom: 12px; border-left: 3px solid #ec4899;">
                <h3 style="font-size: 14px; font-weight: 700; color: #9f1239; margin: 0 0 4px 0;">
                    <i class="fas fa-history"></i> Detailed Sessions
                </h3>
                <p style="margin: 0; font-size: 10px; color: #db2777;">
                    Individual login and logout times with duration
                </p>
            </div>
        <div class="timeline-container" style="margin-bottom: 0;">
            
            <?php 
            // Group activities by date
            $activities_by_date = [];
            foreach ($login_logout_activities as $activity) {
                $date_key = date('Y-m-d', $activity['login_time']);
                if (!isset($activities_by_date[$date_key])) {
                    $activities_by_date[$date_key] = [];
                }
                $activities_by_date[$date_key][] = $activity;
            }
            
            // Display grouped by day
            foreach ($activities_by_date as $date => $day_activities): 
                $timestamp = strtotime($date);
                $day_name = date('l', $timestamp);
                $formatted_date = date('F j, Y', $timestamp);
                
                // Calculate total time for this day
                $day_total = 0;
                foreach ($day_activities as $act) {
                    $day_total += $act['duration'];
                }
            ?>
            
            <!-- Day Header with Clear Labels -->
            <div style="background: linear-gradient(135deg, #f3f4f6, #e5e7eb); padding: 12px 15px; border-radius: 8px; margin: 15px 0 10px 0; border-left: 3px solid #3b82f6; box-shadow: 0 1px 4px rgba(0,0,0,0.04);">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: #1f2937; margin-bottom: 4px;">
                            <i class="fas fa-calendar-day" style="color: #3b82f6; font-size: 12px;"></i>
                            <?php echo $formatted_date; ?> (<?php echo $day_name; ?>)
                        </div>
                        <div style="font-size: 10px; color: #6b7280; display: flex; gap: 12px;">
                            <span>
                                <i class="fas fa-sign-in-alt" style="color: #10b981;"></i> 
                                <?php echo count($day_activities); ?> session<?php echo count($day_activities) != 1 ? 's' : ''; ?>
                            </span>
                            <span>
                                <i class="fas fa-clock" style="color: #3b82f6;"></i> 
                                <?php echo format_duration($day_total); ?> total
                            </span>
                        </div>
                    </div>
                    <div style="background: #3b82f6; color: white; padding: 5px 12px; border-radius: 8px; font-size: 11px; font-weight: 700;">
                        <?php echo date('M j', $timestamp); ?>
                    </div>
                </div>
            </div>
            
            <!-- Clear Session Cards -->
            <?php foreach ($day_activities as $activity): ?>
            <div style="background: white; margin: 8px 0; padding: 14px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.08); border-left: 3px solid <?php echo $activity['type'] === 'explicit' ? '#10b981' : '#3b82f6'; ?>;">
                <div style="display: grid; grid-template-columns: auto auto auto 1fr auto; gap: 12px; align-items: center;">
                    <!-- Login Time -->
                    <div style="text-align: center; min-width: 70px;">
                        <div style="font-size: 9px; color: #6b7280; font-weight: 700; margin-bottom: 3px;">
                            LOGIN
                        </div>
                        <div style="font-size: 15px; font-weight: 700; color: #10b981;">
                            <?php echo date('g:i A', $activity['login_time']); ?>
                        </div>
                    </div>
                    
                    <!-- Arrow -->
                    <div style="color: #d1d5db; font-size: 18px;">
                        →
                    </div>
                    
                    <!-- Logout Time -->
                    <div style="text-align: center; min-width: 70px;">
                        <div style="font-size: 9px; color: #6b7280; font-weight: 700; margin-bottom: 3px;">
                            LOGOUT
                        </div>
                        <div style="font-size: 15px; font-weight: 700; color: #ef4444;">
                            <?php echo date('g:i A', $activity['logout_time']); ?>
                        </div>
                    </div>
                    
                    <!-- Duration -->
                    <div>
                        <div style="background: linear-gradient(135deg, #dbeafe, #bfdbfe); padding: 8px 14px; border-radius: 6px; text-align: center;">
                            <div style="font-size: 9px; color: #1e40af; font-weight: 700; margin-bottom: 2px;">
                                TIME SPENT
                            </div>
                            <div style="font-size: 16px; font-weight: 700; color: #3b82f6;">
                                <?php echo format_duration($activity['duration']); ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Type Badge -->
                    <div>
                        <?php if (isset($activity['type'])): ?>
                            <?php if ($activity['type'] === 'explicit'): ?>
                                <span style="background: #10b981; color: white; padding: 5px 10px; border-radius: 6px; font-size: 9px; font-weight: 700; white-space: nowrap;">
                                    ✓ Verified
                                </span>
                            <?php else: ?>
                                <span style="background: #3b82f6; color: white; padding: 5px 10px; border-radius: 6px; font-size: 9px; font-weight: 700; white-space: nowrap;">
                                    ~ Estimated
                                </span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            
            <?php endforeach; ?>
            
            <!-- Summary Footer with Legend -->
            <div style="background: linear-gradient(135deg, #ecfdf5, #d1fae5); padding: 12px 15px; border-radius: 8px; margin-top: 15px; border-left: 3px solid #10b981;">
                <div style="font-size: 9px; color: #065f46; font-weight: 700; margin-bottom: 8px; text-transform: uppercase;">
                    PERIOD TOTALS
                </div>
                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; text-align: center;">
                    <div>
                        <div style="font-size: 20px; font-weight: 700; color: #047857;">
                            <?php echo count($activities_by_date); ?>
                        </div>
                        <div style="font-size: 9px; color: #065f46; font-weight: 700;">DAYS ACTIVE</div>
                    </div>
                    <div>
                        <div style="font-size: 20px; font-weight: 700; color: #047857;">
                            <?php echo count($login_logout_activities); ?>
                        </div>
                        <div style="font-size: 9px; color: #065f46; font-weight: 700;">TOTAL SESSIONS</div>
                    </div>
                    <div>
                        <div style="font-size: 20px; font-weight: 700; color: #047857;">
                            <?php echo format_duration($attendance_summary['total_time_spent']); ?>
                        </div>
                        <div style="font-size: 9px; color: #065f46; font-weight: 700;">TOTAL TIME</div>
                    </div>
                </div>
            </div>
        </div>
        </div>
        <?php else: ?>
        <div style="background: white; padding: 40px; border-radius: 10px; text-align: center; border: 2px dashed #e0f2fe;">
            <i class="fas fa-calendar-times" style="font-size: 48px; color: #bfdbfe; margin-bottom: 12px;"></i>
            <h3 style="margin: 0 0 6px 0; font-size: 16px; color: #1f2937;">No Activity Data</h3>
            <p style="margin: 0; font-size: 12px; color: #6b7280;">No login/logout activities found for the selected period.</p>
        </div>
        <?php endif; ?>

        <!-- Hour-by-Hour Breakdown -->
        <?php if ($view === 'daily' && !empty($daily_time_spent)): ?>
        <div class="parent-section">
            <div style="background: linear-gradient(135deg, #fef3c7, #fde68a); padding: 12px 18px; border-radius: 10px; margin-bottom: 12px; border-left: 3px solid #f59e0b;">
                <h2 style="font-size: 14px; font-weight: 700; color: #92400e; margin: 0 0 4px 0;">
                    <i class="fas fa-clock"></i> Hour-by-Hour Breakdown
                </h2>
                <p style="margin: 0; font-size: 10px; color: #d97706;">
                    Today's activity broken down by time
                </p>
            </div>
            
            <div class="table-container">
                <table class="parent-table">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Activity</th>
                            <th>Duration</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($login_logout_activities as $activity): ?>
                        <tr>
                            <td><?php echo date('g:i A', $activity['login_time']); ?></td>
                            <td>System Access</td>
                            <td><?php echo format_duration($activity['duration']); ?></td>
                            <td>
                                <span class="status-badge status-paid">
                                    <i class="fas fa-check-circle"></i> Active
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Student Activity Log -->
        <?php if (!empty($target_children)): ?>
        <div class="parent-section">
            <div style="background: linear-gradient(135deg, #f3e8ff, #e9d5ff); padding: 12px 18px; border-radius: 10px; margin-bottom: 12px; border-left: 3px solid #8b5cf6;">
                <h2 style="font-size: 14px; font-weight: 700; color: #6b21a8; margin: 0 0 4px 0;">
                    <i class="fas fa-clipboard-list"></i> Detailed Activity Log
                </h2>
                <p style="margin: 0; font-size: 10px; color: #7c3aed;">
                    All actions performed on the platform (views, submissions, updates, etc.)
                </p>
            </div>
            
            <?php
            // Fetch detailed activity logs
            list($insql_log, $params_log) = $DB->get_in_or_equal($target_children, SQL_PARAMS_NAMED);
            $params_log['start_time'] = $start_time;
            $params_log['end_time'] = $end_time;
            
            $sql_activities = "SELECT id, userid, timecreated, eventname, action, target, 
                                      component, courseid, contextlevel, contextinstanceid
                               FROM {logstore_standard_log}
                               WHERE userid $insql_log
                               AND timecreated >= :start_time
                               AND timecreated <= :end_time
                               ORDER BY timecreated DESC
                               LIMIT 100";
            
            try {
                $activity_logs = $DB->get_records_sql($sql_activities, $params_log);
                
                if (!empty($activity_logs)):
                    // Group by date
                    $logs_by_date = [];
                    foreach ($activity_logs as $log) {
                        $date_key = date('Y-m-d', $log->timecreated);
                        if (!isset($logs_by_date[$date_key])) {
                            $logs_by_date[$date_key] = [];
                        }
                        $logs_by_date[$date_key][] = $log;
                    }
            ?>
            
            <div class="table-container">
                <?php foreach ($logs_by_date as $date => $logs): ?>
                    <!-- Compact Date Header -->
                    <div style="background: linear-gradient(135deg, #f3f4f6, #e5e7eb); padding: 8px 15px; border-radius: 8px; margin: 12px 0 8px 0; border-left: 3px solid #8b5cf6;">
                        <div style="font-weight: 700; color: #1f2937; font-size: 12px;">
                            <i class="fas fa-calendar-day" style="color: #8b5cf6; font-size: 11px;"></i>
                            <?php echo date('M j, Y - D', strtotime($date)); ?>
                            <span style="background: #8b5cf6; color: white; padding: 3px 8px; border-radius: 8px; font-size: 9px; margin-left: 8px; font-weight: 800;">
                                <?php echo count($logs); ?> activities
                            </span>
                        </div>
                    </div>
                    
                    <table class="parent-table" style="margin-bottom: 25px;">
                        <thead>
                            <tr>
                                <th style="width: 100px;">Time</th>
                                <th style="width: 150px;">Action</th>
                                <th>Activity Details</th>
                                <th style="width: 120px;">Course/Context</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $log): 
                                // Get child name
                                $child_name = '';
                                foreach ($children as $child) {
                                    if ($child['id'] == $log->userid) {
                                        $child_name = $child['name'];
                                        break;
                                    }
                                }
                                
                                // Get course name if available
                                $course_name = '-';
                                if ($log->courseid > 0) {
                                    try {
                                        $course = $DB->get_record('course', ['id' => $log->courseid], 'fullname');
                                        if ($course) {
                                            $course_name = $course->fullname;
                                        }
                                    } catch (Exception $e) {
                                        // Ignore
                                    }
                                }
                                
                                // Format action
                                $action_display = ucfirst($log->action);
                                $action_icon = 'fa-circle';
                                $action_color = '#6b7280';
                                
                                switch($log->action) {
                                    case 'viewed':
                                        $action_icon = 'fa-eye';
                                        $action_color = '#3b82f6';
                                        break;
                                    case 'submitted':
                                        $action_icon = 'fa-paper-plane';
                                        $action_color = '#10b981';
                                        break;
                                    case 'created':
                                        $action_icon = 'fa-plus-circle';
                                        $action_color = '#8b5cf6';
                                        break;
                                    case 'updated':
                                        $action_icon = 'fa-edit';
                                        $action_color = '#f59e0b';
                                        break;
                                    case 'deleted':
                                        $action_icon = 'fa-trash';
                                        $action_color = '#ef4444';
                                        break;
                                    case 'loggedin':
                                        $action_icon = 'fa-sign-in-alt';
                                        $action_color = '#10b981';
                                        $action_display = 'Logged In';
                                        break;
                                    case 'loggedout':
                                        $action_icon = 'fa-sign-out-alt';
                                        $action_color = '#ef4444';
                                        $action_display = 'Logged Out';
                                        break;
                                }
                                
                                // Format target
                                $target_display = ucfirst(str_replace('_', ' ', $log->target));
                                
                                // Extract readable event name
                                $event_parts = explode('\\', $log->eventname);
                                $event_short = end($event_parts);
                                $event_readable = preg_replace('/([a-z])([A-Z])/', '$1 $2', $event_short);
                            ?>
                            <tr>
                                <td>
                                    <strong style="color: #1f2937;"><?php echo date('g:i A', $log->timecreated); ?></strong>
                                    <div style="font-size: 10px; color: #9ca3af;"><?php echo date('H:i:s', $log->timecreated); ?></div>
                                </td>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <i class="fas <?php echo $action_icon; ?>" style="color: <?php echo $action_color; ?>; font-size: 16px;"></i>
                                        <span style="font-weight: 600; color: <?php echo $action_color; ?>;">
                                            <?php echo $action_display; ?>
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: #1f2937; margin-bottom: 4px;">
                                        <?php echo htmlspecialchars($target_display); ?>
                                    </div>
                                    <div style="font-size: 12px; color: #6b7280;">
                                        <?php echo htmlspecialchars($event_readable); ?>
                                    </div>
                                    <?php if ($log->component): ?>
                                    <div style="font-size: 10px; color: #9ca3af; margin-top: 2px;">
                                        <code><?php echo htmlspecialchars($log->component); ?></code>
                                    </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($course_name !== '-'): ?>
                                        <div style="font-size: 12px; color: #3b82f6; font-weight: 600;">
                                            <i class="fas fa-book"></i>
                                            <?php echo htmlspecialchars(strlen($course_name) > 30 ? substr($course_name, 0, 30) . '...' : $course_name); ?>
                                        </div>
                                    <?php else: ?>
                                        <span style="color: #9ca3af;">System</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endforeach; ?>
            </div>
            
            <?php else: ?>
            <div style="text-align: center; padding: 40px; color: #6b7280;">
                <i class="fas fa-clipboard-list" style="font-size: 48px; color: #d1d5db; margin-bottom: 15px;"></i>
                <p style="font-size: 16px; margin-bottom: 8px;">No activity logs found for the selected period</p>
                <p style="font-size: 14px; color: #9ca3af;">Activities will appear here when your child uses the system</p>
            </div>
            <?php endif; ?>
            
            <?php
            } catch (Exception $e) {
                echo '<div style="padding: 20px; background: #fee2e2; border-radius: 8px; color: #991b1b;">';
                echo '<i class="fas fa-exclamation-triangle"></i> Error loading activity logs: ' . htmlspecialchars($e->getMessage());
                echo '</div>';
            }
            ?>
        </div>
        <?php endif; ?>

        <?php else: ?>
        <div class="parent-section" style="text-align: center; padding: 60px;">
            <i class="fas fa-users" style="font-size: 64px; color: #d1d5db;"></i>
            <h2>No Children Found</h2>
            <p>Please link children to view attendance and activity tracking.</p>
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/quick_setup_parent.php" class="btn-primary" style="display: inline-block; margin-top: 20px; padding: 12px 24px; background: linear-gradient(135deg, #60a5fa, #3b82f6); color: white; text-decoration: none; border-radius: 8px;">Setup Now</a>
        </div>
        <?php endif; ?>

    </div>
</div>

<!-- Chart.js Script -->
<script>
<?php if (!empty($daily_time_spent)): ?>
// Prepare data for chart
const chartLabels = <?php echo json_encode(array_keys($daily_time_spent)); ?>;
const chartData = <?php echo json_encode(array_map(function($seconds) {
    return round($seconds / 3600, 2); // Convert to hours
}, array_values($daily_time_spent))); ?>;

// Create chart
const ctx = document.getElementById('timeSpentChart');
if (ctx) {
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: chartLabels.map(label => {
                const date = new Date(label);
                return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
            }),
            datasets: [{
                label: 'Hours Spent',
                data: chartData,
                backgroundColor: 'rgba(59, 130, 246, 0.8)',
                borderColor: 'rgba(59, 130, 246, 1)',
                borderWidth: 2,
                borderRadius: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return 'Time: ' + context.parsed.y.toFixed(2) + ' hours';
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return value + 'h';
                        }
                    },
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            }
        }
    });
}
<?php endif; ?>
</script>

<?php echo $OUTPUT->footer(); ?>

