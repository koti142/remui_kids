<?php
/**
 * Parent Dashboard - Child Profile Page
 * View detailed information about child's profile and academic progress
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/parent_profile.php');
$PAGE->set_title('Child Profile - Parent Dashboard');
$PAGE->set_heading('Child Profile');
$PAGE->set_pagelayout('standard');

$userid = $USER->id;

// Include child session manager for persistent selection
require_once('lib/child_session.php');

// Check if child ID is passed via URL parameter
$child_param = optional_param('child', 0, PARAM_INT);

// If child parameter exists, use it and save to session
if ($child_param > 0) {
    set_selected_child($child_param);
    $selected_child = $child_param;
} else {
    $selected_child = get_selected_child();
}

require_once('lib/get_parent_children.php');
$children = get_parent_children($userid);

// Get child profile data
$child_profile = null;
$enrolled_courses = [];
$recent_activity = [];
$academic_stats = [
    'total_courses' => 0,
    'assignments_completed' => 0,
    'quizzes_taken' => 0,
    'average_grade' => 0,
    'attendance_rate' => 0,
    'active_days' => 0
];

$target_child_id = ($selected_child && $selected_child !== 'all' && $selected_child != 0) ? $selected_child : null;

if ($target_child_id) {
    // Get child's detailed profile
    try {
        $child_user = $DB->get_record('user', ['id' => $target_child_id], '*');
        
        if ($child_user) {
            // Get cohort/class information
            $cohort_info = null;
            try {
                $cohort_info = $DB->get_record_sql(
                    "SELECT c.id, c.name, c.description
                     FROM {cohort} c
                     JOIN {cohort_members} cm ON cm.cohortid = c.id
                     WHERE cm.userid = :userid
                     LIMIT 1",
                    ['userid' => $target_child_id]
                );
            } catch (Exception $e) {
                // Cohort not available
            }
            
            // Extract grade from cohort name
            $grade_level = 'N/A';
            if ($cohort_info && preg_match('/grade[\s]*(\d+)/i', $cohort_info->name, $matches)) {
                $grade_level = 'Grade ' . $matches[1];
            }
            
            $child_profile = [
                'id' => $child_user->id,
                'firstname' => $child_user->firstname,
                'lastname' => $child_user->lastname,
                'fullname' => fullname($child_user),
                'email' => $child_user->email,
                'username' => $child_user->username,
                'firstaccess' => $child_user->firstaccess,
                'lastaccess' => $child_user->lastaccess,
                'timecreated' => $child_user->timecreated,
                'grade_level' => $grade_level,
                'cohort_name' => $cohort_info ? $cohort_info->name : 'Not Assigned',
                'city' => $child_user->city,
                'country' => $child_user->country
            ];
            
            // Get academic statistics
            // 1. Total courses
            $courses = enrol_get_users_courses($target_child_id, true);
            $academic_stats['total_courses'] = count($courses);
            
            // 2. Assignments completed
            try {
                $academic_stats['assignments_completed'] = $DB->count_records_sql(
                    "SELECT COUNT(*)
                     FROM {assign_submission}
                     WHERE userid = :userid AND status = 'submitted'",
                    ['userid' => $target_child_id]
                );
            } catch (Exception $e) {
                $academic_stats['assignments_completed'] = 0;
            }
            
            // 3. Quizzes taken
            try {
                $academic_stats['quizzes_taken'] = $DB->count_records_sql(
                    "SELECT COUNT(*)
                     FROM {quiz_attempts}
                     WHERE userid = :userid AND state = 'finished'",
                    ['userid' => $target_child_id]
                );
            } catch (Exception $e) {
                $academic_stats['quizzes_taken'] = 0;
            }
            
            // 4. Average grade
            try {
                $avg_grade = $DB->get_record_sql(
                    "SELECT AVG((finalgrade / rawgrademax) * 100) as average
                     FROM {grade_grades} gg
                     JOIN {grade_items} gi ON gi.id = gg.itemid
                     WHERE gg.userid = :userid AND gg.finalgrade IS NOT NULL AND gi.rawgrademax > 0",
                    ['userid' => $target_child_id]
                );
                $academic_stats['average_grade'] = $avg_grade && $avg_grade->average ? round($avg_grade->average, 1) : 0;
            } catch (Exception $e) {
                $academic_stats['average_grade'] = 0;
            }
            
            // 5. Active days (last 30 days)
            try {
                $academic_stats['active_days'] = $DB->count_records_sql(
                    "SELECT COUNT(DISTINCT DATE(FROM_UNIXTIME(timecreated)))
                     FROM {logstore_standard_log}
                     WHERE userid = :userid AND timecreated > :since",
                    ['userid' => $target_child_id, 'since' => time() - (30 * 24 * 60 * 60)]
                );
            } catch (Exception $e) {
                $academic_stats['active_days'] = 0;
            }
            
            // Get enrolled courses with progress
            require_once($CFG->libdir . '/completionlib.php');
            foreach ($courses as $course) {
                $completion = new completion_info($course);
                $percentage = 0;
                
                if ($completion->is_enabled()) {
                    $completions = $completion->get_completions($target_child_id);
                    if (!empty($completions)) {
                        $completed = 0;
                        $total = count($completions);
                        foreach ($completions as $c) {
                            if ($c->is_complete()) {
                                $completed++;
                            }
                        }
                        $percentage = $total > 0 ? round(($completed / $total) * 100) : 0;
                    }
                }
                
                $enrolled_courses[] = [
                    'id' => $course->id,
                    'fullname' => $course->fullname,
                    'shortname' => $course->shortname,
                    'progress' => $percentage
                ];
            }
            
            // Get recent activity (last 10)
            try {
                $recent_logs = $DB->get_records_sql(
                    "SELECT id, timecreated, action, target, objecttable
                     FROM {logstore_standard_log}
                     WHERE userid = :userid
                     ORDER BY timecreated DESC
                     LIMIT 10",
                    ['userid' => $target_child_id]
                );
                
                foreach ($recent_logs as $log) {
                    $recent_activity[] = [
                        'time' => $log->timecreated,
                        'action' => ucfirst($log->action),
                        'target' => ucfirst($log->target),
                        'description' => ucfirst($log->action) . ' ' . ucfirst($log->target)
                    ];
                }
            } catch (Exception $e) {
                // Logstore not available
            }
        }
    } catch (Exception $e) {
        // Error handling
    }
}

echo $OUTPUT->header();
include_once('components/parent_sidebar.php');
?>

<link rel="stylesheet" href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/style/parent_dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
/* Compact Profile Styles */
.profile-card {
    background: white;
    border-radius: 10px;
    padding: 15px;
    box-shadow: 0 1px 4px rgba(59,130,246,0.08);
    margin-bottom: 15px;
    border: 1px solid #e0f2fe;
}
.info-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
    border-bottom: 1px solid #f0f4f8;
}
.info-row:last-child {
    border-bottom: none;
}
.info-label {
    color: #6b7280;
    font-size: 12px;
    font-weight: 600;
}
.info-value {
    color: #4b5563;
    font-size: 12px;
    font-weight: 700;
    text-align: right;
}
.stat-card-profile {
    background: #dbeafe;
    border-radius: 10px;
    padding: 12px;
    text-align: center;
    box-shadow: 0 1px 4px rgba(59,130,246,0.08);
    border-left: 3px solid #3b82f6;
}
.course-badge {
    background: #f0f9ff;
    border-radius: 8px;
    padding: 12px;
    box-shadow: 0 1px 4px rgba(59,130,246,0.06);
    border-left: 3px solid #3b82f6;
    border: 1px solid #e0f2fe;
}
</style>

<div class="parent-main-content">
    <div class="parent-content-wrapper">
        
        <nav class="parent-breadcrumb">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" class="breadcrumb-link">Dashboard</a>
            <i class="fas fa-chevron-right breadcrumb-separator"></i>
            <span class="breadcrumb-current">Child Profile</span>
        </nav>

        <?php if (!empty($children)): ?>

        <!-- Child Selector (if no specific child selected) -->
        <?php if (!$selected_child || $selected_child === 'all' || $selected_child == 0): ?>
        <div class="parent-section">
            <h2 class="section-title">
                <i class="fas fa-user-friends"></i>
                Select a Child to View Profile
            </h2>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 20px;">
                <?php foreach ($children as $child): 
                    // Generate avatar color
                    $colors = ['#60a5fa', '#3b82f6', '#2563eb', '#1d4ed8', '#93c5fd', '#7dd3fc'];
                    $color_index = $child['id'] % count($colors);
                    $avatar_color = $colors[$color_index];
                ?>
                <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_profile.php?child=<?php echo intval($child['id']); ?>" 
                   style="display: block; background: white; border-radius: 12px; padding: 25px; text-align: center; text-decoration: none; box-shadow: 0 2px 8px rgba(59,130,246,0.1); transition: all 0.3s; border: 2px solid #bfdbfe;"
                   onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 8px 20px rgba(59,130,246,0.2)'; this.style.borderColor='#3b82f6';"
                   onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 2px 8px rgba(59,130,246,0.1)'; this.style.borderColor='#bfdbfe';">
                    
                    <!-- Avatar -->
                    <div style="width: 80px; height: 80px; background: <?php echo $avatar_color; ?>; border-radius: 50%; margin: 0 auto 15px; display: flex; align-items: center; justify-content: center; font-size: 32px; font-weight: 700; color: white;">
                        <?php echo strtoupper(substr($child['name'], 0, 1)); ?>
                    </div>
                    
                    <!-- Name -->
                    <h3 style="margin: 0 0 8px 0; font-size: 18px; font-weight: 700; color: #1f2937;">
                        <?php echo htmlspecialchars($child['name']); ?>
                    </h3>
                    
                    <!-- Class -->
                    <p style="margin: 0 0 12px 0; font-size: 13px; color: #6b7280;">
                        <?php echo htmlspecialchars($child['class']); ?>
                    </p>
                    
                    <!-- Button -->
                    <div style="background: #3b82f6; color: white; padding: 10px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; margin-top: 15px;">
                        <i class="fas fa-user-circle"></i> View Profile
                    </div>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php elseif ($child_profile): ?>

        <!-- Compact Profile Header -->
        <div style="background: linear-gradient(135deg, #3b82f6, #2563eb); padding: 18px 20px; border-radius: 12px; margin-bottom: 20px; color: white; box-shadow: 0 2px 8px rgba(59, 130, 246, 0.2);">
            <div style="display: flex; align-items: center; gap: 15px;">
                <!-- Avatar -->
                <div style="width: 60px; height: 60px; background: rgba(255,255,255,0.2); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 24px; border: 2px solid rgba(255,255,255,0.3);">
                    <i class="fas fa-user"></i>
                </div>
                
                <!-- Profile Info -->
                <div style="flex: 1;">
                    <h1 style="margin: 0 0 4px 0; font-size: 20px; font-weight: 700;">
                        <?php echo htmlspecialchars($child_profile['fullname']); ?>
                    </h1>
                    <p style="margin: 0; font-size: 12px; opacity: 0.9;">
                        <?php echo htmlspecialchars($child_profile['grade_level']); ?> • 
                        <?php echo htmlspecialchars($child_profile['cohort_name']); ?>
                    </p>
                </div>
                
                <!-- Back Button -->
                <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" 
                   style="background: rgba(255,255,255,0.2); color: white; padding: 8px 16px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 12px; border: 1px solid rgba(255,255,255,0.3);">
                    <i class="fas fa-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- Compact Academic Overview -->
        <div class="parent-section">
            <h2 class="section-title" style="font-size: 16px; font-weight: 700; color: #1f2937; margin-bottom: 12px;">
                <i class="fas fa-chart-bar" style="color: #3b82f6;"></i>
                Academic Overview
            </h2>
            
            <div style="display: grid; grid-template-columns: repeat(5, 1fr); gap: 10px; margin-bottom: 20px;">
                <div class="stat-card-profile">
                    <div style="font-size: 22px; font-weight: 700; color: #3b82f6; margin-bottom: 4px;">
                        <?php echo $academic_stats['total_courses']; ?>
                    </div>
                    <div style="font-size: 10px; color: #1e40af; font-weight: 700; text-transform: uppercase;">Courses</div>
                </div>
                
                <div class="stat-card-profile">
                    <div style="font-size: 22px; font-weight: 700; color: #3b82f6; margin-bottom: 4px;">
                        <?php echo $academic_stats['assignments_completed']; ?>
                    </div>
                    <div style="font-size: 10px; color: #1e40af; font-weight: 700; text-transform: uppercase;">Assignments</div>
                </div>
                
                <div class="stat-card-profile">
                    <div style="font-size: 22px; font-weight: 700; color: #3b82f6; margin-bottom: 4px;">
                        <?php echo $academic_stats['quizzes_taken']; ?>
                    </div>
                    <div style="font-size: 10px; color: #1e40af; font-weight: 700; text-transform: uppercase;">Quizzes</div>
                </div>
                
                <div class="stat-card-profile">
                    <div style="font-size: 22px; font-weight: 700; color: #3b82f6; margin-bottom: 4px;">
                        <?php echo $academic_stats['average_grade']; ?>%
                    </div>
                    <div style="font-size: 10px; color: #1e40af; font-weight: 700; text-transform: uppercase;">Avg Grade</div>
                </div>
                
                <div class="stat-card-profile">
                    <div style="font-size: 22px; font-weight: 700; color: #3b82f6; margin-bottom: 4px;">
                        <?php echo $academic_stats['active_days']; ?>
                    </div>
                    <div style="font-size: 10px; color: #1e40af; font-weight: 700; text-transform: uppercase;">Active Days</div>
                </div>
            </div>
        </div>

        <!-- Compact Information Grid -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 20px;">
            <!-- Personal Information -->
            <div class="parent-section">
                <h2 class="section-title" style="font-size: 16px; font-weight: 700; color: #1f2937; margin-bottom: 12px;">
                    <i class="fas fa-info-circle" style="color: #3b82f6;"></i>
                    Personal Information
                </h2>
                
                <div class="profile-card">
                    <div class="info-row">
                        <span class="info-label">Full Name</span>
                        <span class="info-value"><?php echo htmlspecialchars($child_profile['fullname']); ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Username</span>
                        <span class="info-value"><?php echo htmlspecialchars($child_profile['username']); ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Email</span>
                        <span class="info-value"><?php echo htmlspecialchars($child_profile['email']); ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Grade Level</span>
                        <span class="info-value"><?php echo htmlspecialchars($child_profile['grade_level']); ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Class/Cohort</span>
                        <span class="info-value"><?php echo htmlspecialchars($child_profile['cohort_name']); ?></span>
                    </div>
                </div>
            </div>

            <!-- Account Information -->
            <div class="parent-section">
                <h2 class="section-title" style="font-size: 16px; font-weight: 700; color: #1f2937; margin-bottom: 12px;">
                    <i class="fas fa-user-clock" style="color: #3b82f6;"></i>
                    Account Information
                </h2>
                
                <div class="profile-card">
                    <div class="info-row">
                        <span class="info-label">Account Created</span>
                        <span class="info-value"><?php echo userdate($child_profile['timecreated'], '%d %b %Y'); ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">First Access</span>
                        <span class="info-value">
                            <?php echo $child_profile['firstaccess'] ? userdate($child_profile['firstaccess'], '%d %b %y') : 'Never'; ?>
                        </span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Last Access</span>
                        <span class="info-value">
                            <?php echo $child_profile['lastaccess'] ? userdate($child_profile['lastaccess'], '%d %b %y') : 'Never'; ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Compact Courses & Activity -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
            <!-- Enrolled Courses -->
            <?php if (!empty($enrolled_courses)): ?>
            <div class="parent-section">
                <h2 class="section-title" style="font-size: 16px; font-weight: 700; color: #1f2937; margin-bottom: 12px;">
                    <i class="fas fa-book" style="color: #3b82f6;"></i>
                    Enrolled Courses (<?php echo count($enrolled_courses); ?>)
                </h2>
                
                <div style="display: grid; gap: 10px;">
                    <?php foreach ($enrolled_courses as $course): 
                        $progress_color = $course['progress'] >= 75 ? '#3b82f6' : ($course['progress'] >= 50 ? '#60a5fa' : '#93c5fd');
                    ?>
                    <div class="course-badge">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                            <h3 style="margin: 0; font-size: 13px; font-weight: 700; color: #3b82f6;">
                                <?php echo htmlspecialchars($course['fullname']); ?>
                            </h3>
                            <span style="font-size: 12px; font-weight: 700; color: <?php echo $progress_color; ?>;">
                                <?php echo $course['progress']; ?>%
                            </span>
                        </div>
                        <div style="background: #e5e7eb; border-radius: 10px; height: 6px; overflow: hidden;">
                            <div style="background: <?php echo $progress_color; ?>; height: 100%; width: <?php echo $course['progress']; ?>%; transition: width 0.3s;"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Recent Activity -->
            <?php if (!empty($recent_activity)): ?>
            <div class="parent-section">
                <h2 class="section-title" style="font-size: 16px; font-weight: 700; color: #1f2937; margin-bottom: 12px;">
                    <i class="fas fa-history" style="color: #3b82f6;"></i>
                    Recent Activity
                </h2>
                
                <div style="background: white; border-radius: 10px; padding: 12px; box-shadow: 0 1px 4px rgba(59,130,246,0.08); border: 1px solid #e0f2fe;">
                    <?php foreach ($recent_activity as $index => $activity): ?>
                    <div style="display: flex; align-items: center; gap: 10px; padding: 8px 0; <?php echo $index < count($recent_activity) - 1 ? 'border-bottom: 1px solid #f0f4f8;' : ''; ?>">
                        <div style="width: 32px; height: 32px; background: #dbeafe; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #3b82f6; font-size: 12px; flex-shrink: 0;">
                            <i class="fas fa-<?php echo $activity['action'] == 'Viewed' ? 'eye' : ($activity['action'] == 'Submitted' ? 'paper-plane' : 'check'); ?>"></i>
                        </div>
                        <div style="flex: 1; min-width: 0;">
                            <div style="font-size: 12px; font-weight: 600; color: #1f2937;">
                                <?php echo htmlspecialchars($activity['description']); ?>
                            </div>
                            <div style="font-size: 10px; color: #6b7280; margin-top: 2px;">
                                <?php echo userdate($activity['time'], '%d %b %y, %H:%M'); ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <?php else: ?>
        <div style="text-align: center; padding: 60px 40px; background: #f0f9ff; border-radius: 12px; border: 2px dashed #bfdbfe;">
            <i class="fas fa-exclamation-circle" style="font-size: 64px; color: #3b82f6; margin-bottom: 20px;"></i>
            <h3 style="margin: 0 0 10px 0; color: #3b82f6; font-size: 24px;">Profile Not Found</h3>
            <p style="color: #6b7280; margin: 0 0 20px 0;">Unable to load the selected child's profile.</p>
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" 
               style="display: inline-block; background: #3b82f6; color: white; padding: 12px 24px; border-radius: 8px; text-decoration: none; font-weight: 600;">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
        <?php endif; ?>

        <?php else: ?>
        <div style="text-align: center; padding: 60px 40px; background: #f0f9ff; border-radius: 12px; border: 2px dashed #bfdbfe;">
            <i class="fas fa-users-slash" style="font-size: 64px; color: #3b82f6; margin-bottom: 20px;"></i>
            <h3 style="margin: 0 0 10px 0; color: #3b82f6; font-size: 24px;">No Children Found</h3>
            <p style="color: #6b7280; margin: 0;">You don't have any children linked to your account.</p>
        </div>
        <?php endif; ?>

    </div>
</div>

<?php
echo $OUTPUT->footer();
?>
