<?php
/**
 * My Profile Page - Parent's Own Profile
 * View and manage current user's profile information
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/my_profile.php');
$PAGE->set_title('My Profile');
$PAGE->set_heading('My Profile');
$PAGE->set_pagelayout('standard');

$userid = $USER->id;

// Get user's full profile data
$user_profile = $DB->get_record('user', ['id' => $userid], '*');

// Get user's role(s)
$roles = [];
try {
    $role_assignments = $DB->get_records_sql(
        "SELECT DISTINCT r.id, r.name, r.shortname
         FROM {role_assignments} ra
         JOIN {role} r ON r.id = ra.roleid
         WHERE ra.userid = :userid",
        ['userid' => $userid]
    );

    foreach ($role_assignments as $role) {
        $roles[] = $role->name;
    }
} catch (Exception $e) {
    // Could not get roles
}

// Get cohort information
$cohort_info = null;
try {
    $cohort_info = $DB->get_record_sql(
        "SELECT c.id, c.name, c.description
         FROM {cohort} c
         JOIN {cohort_members} cm ON cm.cohortid = c.id
         WHERE cm.userid = :userid
         LIMIT 1",
        ['userid' => $userid]
    );
} catch (Exception $e) {
    // Cohort not available
}

// Get children count (if parent)
$children_count = 0;
try {
    $parent_role = $DB->get_record('role', ['shortname' => 'parent']);
    if ($parent_role) {
        $children_count = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT ctx.instanceid)
             FROM {role_assignments} ra
             JOIN {context} ctx ON ctx.id = ra.contextid
             WHERE ra.userid = :userid
             AND ra.roleid = :roleid
             AND ctx.contextlevel = :ctxlevel",
            ['userid' => $userid, 'roleid' => $parent_role->id, 'ctxlevel' => CONTEXT_USER]
        );
    }
} catch (Exception $e) {
    // Could not get children count
}

// Get activity statistics
$stats = [
    'messages_sent' => 0,
    'messages_received' => 0,
    'total_logins' => 0,
    'children_linked' => $children_count
];

// Safely get message counts
try {
    $stats['messages_sent'] = $DB->count_records('message', ['useridfrom' => $userid]);
} catch (Exception $e) {
    // Table doesn't exist or different structure
}

try {
    $stats['messages_received'] = $DB->count_records('message', ['useridto' => $userid]);
} catch (Exception $e) {
    // Table doesn't exist or different structure
}

// Get login count safely
try {
    $stats['total_logins'] = $DB->count_records('logstore_standard_log', [
        'userid' => $userid,
        'action' => 'loggedin'
    ]);
} catch (Exception $e) {
    // Logstore not available
}

// Get recent activity
$recent_activity = [];
try {
    $recent_activity = $DB->get_records_sql(
        "SELECT id, timecreated, action, target, objecttable
         FROM {logstore_standard_log}
         WHERE userid = :userid
         ORDER BY timecreated DESC
         LIMIT 15",
        ['userid' => $userid]
    );
} catch (Exception $e) {
    // Logstore not available
}

echo $OUTPUT->header();
include_once('components/parent_sidebar.php');
?>

<link rel="stylesheet" href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/style/parent_dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
.profile-card {
    background: white;
    border-radius: 12px;
    padding: 25px;
    box-shadow: 0 2px 8px rgba(59,130,246,0.1);
    margin-bottom: 20px;
    border: 1px solid #bfdbfe;
}
.info-row {
    display: flex;
    justify-content: space-between;
    padding: 12px 0;
    border-bottom: 1px solid #e5e7eb;
}
.info-row:last-child {
    border-bottom: none;
}
.info-label {
    color: #6b7280;
    font-size: 14px;
    font-weight: 500;
}
.info-value {
    color: #1f2937;
    font-size: 14px;
    font-weight: 600;
}
.stat-card-profile {
    background: #dbeafe;
    border-radius: 10px;
    padding: 20px;
    text-align: center;
    box-shadow: 0 2px 8px rgba(59,130,246,0.1);
    transition: transform 0.2s ease;
    border: 1px solid #93c5fd;
}
.stat-card-profile:hover {
    transform: translateY(-4px);
}
.activity-timeline {
    background: #f0f9ff;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 12px;
    border-left: 4px solid #3b82f6;
    border: 1px solid #bfdbfe;
    transition: all 0.2s ease;
}
.activity-timeline:hover {
    transform: translateX(5px);
    box-shadow: 0 4px 12px rgba(59,130,246,0.15);
}
</style>

<div class="parent-main-content">
    <div class="parent-content-wrapper">
        
        <nav class="parent-breadcrumb">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" class="breadcrumb-link">Dashboard</a>
            <i class="fas fa-chevron-right breadcrumb-separator"></i>
            <span class="breadcrumb-current">My Profile</span>
        </nav>

        <!-- Profile Header -->
        <div style="background: linear-gradient(135deg, #60a5fa, #3b82f6); padding: 40px; border-radius: 16px; margin-bottom: 30px; color: white; box-shadow: 0 4px 20px rgba(59, 130, 246, 0.3);">
            <div style="display: flex; align-items: center; gap: 30px;">
                <!-- Avatar -->
                <div style="width: 120px; height: 120px; background: rgba(255,255,255,0.2); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 52px; border: 4px solid rgba(255,255,255,0.3);">
                    <?php echo strtoupper(substr($user_profile->firstname, 0, 1)); ?>
                </div>
                
                <!-- Profile Info -->
                <div style="flex: 1;">
                    <h1 style="margin: 0 0 10px 0; font-size: 36px; font-weight: 700;">
                        <?php echo fullname($user_profile); ?>
                    </h1>
                    <p style="margin: 0 0 8px 0; font-size: 18px; opacity: 0.9;">
                        <?php echo !empty($roles) ? implode(', ', $roles) : 'User'; ?>
                    </p>
                    <p style="margin: 0; font-size: 14px; opacity: 0.8;">
                        <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($user_profile->email); ?>
                    </p>
                </div>
                
                <!-- Edit Button -->
                <a href="<?php echo $CFG->wwwroot; ?>/user/edit.php?id=<?php echo $userid; ?>" 
                   style="background: rgba(255,255,255,0.2); color: white; padding: 12px 24px; border-radius: 8px; text-decoration: none; font-weight: 600; border: 2px solid rgba(255,255,255,0.3); transition: all 0.2s;"
                   onmouseover="this.style.background='rgba(255,255,255,0.3)';"
                   onmouseout="this.style.background='rgba(255,255,255,0.2)';">
                    <i class="fas fa-edit"></i> Edit Profile
                </a>
            </div>
        </div>

        <!-- Statistics Overview -->
        <div class="parent-section">
            <h2 class="section-title">
                <i class="fas fa-chart-bar"></i>
                Account Statistics
            </h2>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 25px;">
                <div class="stat-card-profile">
                    <div style="font-size: 40px; color: #3b82f6; margin-bottom: 8px;">
                        <i class="fas fa-sign-in-alt"></i>
                    </div>
                    <div style="font-size: 32px; font-weight: 700; color: #1e3a8a; margin-bottom: 5px;">
                        <?php echo $stats['total_logins']; ?>
                    </div>
                    <div style="font-size: 13px; color: #1e40af; font-weight: 600;">Total Logins</div>
                </div>
                
                <div class="stat-card-profile">
                    <div style="font-size: 40px; color: #3b82f6; margin-bottom: 8px;">
                        <i class="fas fa-paper-plane"></i>
                    </div>
                    <div style="font-size: 32px; font-weight: 700; color: #1e3a8a; margin-bottom: 5px;">
                        <?php echo $stats['messages_sent']; ?>
                    </div>
                    <div style="font-size: 13px; color: #1e40af; font-weight: 600;">Messages Sent</div>
                </div>
                
                <div class="stat-card-profile">
                    <div style="font-size: 40px; color: #3b82f6; margin-bottom: 8px;">
                        <i class="fas fa-inbox"></i>
                    </div>
                    <div style="font-size: 32px; font-weight: 700; color: #1e3a8a; margin-bottom: 5px;">
                        <?php echo $stats['messages_received']; ?>
                    </div>
                    <div style="font-size: 13px; color: #1e40af; font-weight: 600;">Messages Received</div>
                </div>
                
                <div class="stat-card-profile">
                    <div style="font-size: 40px; color: #3b82f6; margin-bottom: 8px;">
                        <i class="fas fa-users"></i>
                    </div>
                    <div style="font-size: 32px; font-weight: 700; color: #1e3a8a; margin-bottom: 5px;">
                        <?php echo $stats['children_linked']; ?>
                    </div>
                    <div style="font-size: 13px; color: #1e40af; font-weight: 600;">Children Linked</div>
                </div>
            </div>
        </div>

        <!-- Personal Information -->
        <div class="parent-section">
            <h2 class="section-title">
                <i class="fas fa-user"></i>
                Personal Information
            </h2>
            
            <div class="profile-card">
                <div class="info-row">
                    <span class="info-label">Full Name</span>
                    <span class="info-value"><?php echo fullname($user_profile); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Username</span>
                    <span class="info-value"><?php echo htmlspecialchars($user_profile->username); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Email Address</span>
                    <span class="info-value"><?php echo htmlspecialchars($user_profile->email); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">City</span>
                    <span class="info-value"><?php echo htmlspecialchars($user_profile->city ?: 'Not specified'); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Country</span>
                    <span class="info-value"><?php echo htmlspecialchars($user_profile->country ?: 'Not specified'); ?></span>
                </div>
                <?php if ($cohort_info): ?>
                <div class="info-row">
                    <span class="info-label">Group/Cohort</span>
                    <span class="info-value"><?php echo htmlspecialchars($cohort_info->name); ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Account Information -->
        <div class="parent-section">
            <h2 class="section-title">
                <i class="fas fa-user-clock"></i>
                Account Details
            </h2>
            
            <div class="profile-card">
                <div class="info-row">
                    <span class="info-label">User ID</span>
                    <span class="info-value">#<?php echo $user_profile->id; ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Account Created</span>
                    <span class="info-value"><?php echo userdate($user_profile->timecreated, '%d %B %Y'); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">First Access</span>
                    <span class="info-value">
                        <?php echo $user_profile->firstaccess ? userdate($user_profile->firstaccess, '%d %B %Y, %H:%M') : 'Never'; ?>
                    </span>
                </div>
                <div class="info-row">
                    <span class="info-label">Last Access</span>
                    <span class="info-value">
                        <?php echo $user_profile->lastaccess ? userdate($user_profile->lastaccess, '%d %B %Y, %H:%M') : 'Never'; ?>
                    </span>
                </div>
                <div class="info-row">
                    <span class="info-label">Last Login IP</span>
                    <span class="info-value"><?php echo htmlspecialchars($user_profile->lastip ?: 'Unknown'); ?></span>
                </div>
            </div>
        </div>

        <!-- Role Information -->
        <?php if (!empty($roles)): ?>
        <div class="parent-section">
            <h2 class="section-title">
                <i class="fas fa-user-tag"></i>
                Roles & Permissions
            </h2>
            
            <div class="profile-card">
                <div style="display: flex; flex-wrap: gap; gap: 10px;">
                    <?php foreach ($roles as $role): ?>
                    <div style="background: #dbeafe; color: #1e40af; padding: 8px 16px; border-radius: 8px; font-size: 14px; font-weight: 600; border: 1px solid #93c5fd;">
                        <i class="fas fa-user-shield"></i> <?php echo htmlspecialchars($role); ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Recent Activity -->
        <?php if (!empty($recent_activity)): ?>
        <div class="parent-section">
            <h2 class="section-title">
                <i class="fas fa-history"></i>
                Recent Activity
            </h2>
            
            <div style="display: grid; gap: 12px;">
                <?php 
                $count = 0;
                foreach ($recent_activity as $activity): 
                    if ($count >= 10) break; // Show only 10
                    $count++;
                    $icon = 'circle';
                    if ($activity->action == 'loggedin') $icon = 'sign-in-alt';
                    elseif ($activity->action == 'loggedout') $icon = 'sign-out-alt';
                    elseif ($activity->action == 'viewed') $icon = 'eye';
                    elseif ($activity->action == 'created') $icon = 'plus-circle';
                    elseif ($activity->action == 'updated') $icon = 'edit';
                ?>
                <div class="activity-timeline">
                    <div style="display: flex; align-items: center; gap: 15px;">
                        <div style="width: 40px; height: 40px; background: #dbeafe; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #3b82f6;">
                            <i class="fas fa-<?php echo $icon; ?>"></i>
                        </div>
                        <div style="flex: 1;">
                            <div style="font-size: 14px; font-weight: 600; color: #1e3a8a;">
                                <?php echo ucfirst($activity->action); ?> <?php echo ucfirst($activity->target); ?>
                            </div>
                            <div style="font-size: 12px; color: #6b7280; margin-top: 2px;">
                                <?php echo userdate($activity->timecreated, '%d %B %Y, %H:%M'); ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Quick Actions -->
        <div class="parent-section">
            <h2 class="section-title">
                <i class="fas fa-bolt"></i>
                Quick Actions
            </h2>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                <a href="<?php echo $CFG->wwwroot; ?>/user/edit.php?id=<?php echo $userid; ?>" 
                   style="background: #dbeafe; padding: 20px; border-radius: 10px; text-decoration: none; text-align: center; border: 2px solid #93c5fd; transition: all 0.2s;"
                   onmouseover="this.style.transform='translateY(-4px)'; this.style.boxShadow='0 4px 12px rgba(59,130,246,0.2)';"
                   onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='none';">
                    <div style="font-size: 32px; color: #3b82f6; margin-bottom: 10px;">
                        <i class="fas fa-edit"></i>
                    </div>
                    <div style="font-size: 14px; font-weight: 600; color: #1e40af;">Edit Profile</div>
                </a>
                
                <a href="<?php echo $CFG->wwwroot; ?>/login/change_password.php" 
                   style="background: #dbeafe; padding: 20px; border-radius: 10px; text-decoration: none; text-align: center; border: 2px solid #93c5fd; transition: all 0.2s;"
                   onmouseover="this.style.transform='translateY(-4px)'; this.style.boxShadow='0 4px 12px rgba(59,130,246,0.2)';"
                   onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='none';">
                    <div style="font-size: 32px; color: #3b82f6; margin-bottom: 10px;">
                        <i class="fas fa-key"></i>
                    </div>
                    <div style="font-size: 14px; font-weight: 600; color: #1e40af;">Change Password</div>
                </a>
                
                <a href="<?php echo $CFG->wwwroot; ?>/user/preferences.php" 
                   style="background: #dbeafe; padding: 20px; border-radius: 10px; text-decoration: none; text-align: center; border: 2px solid #93c5fd; transition: all 0.2s;"
                   onmouseover="this.style.transform='translateY(-4px)'; this.style.boxShadow='0 4px 12px rgba(59,130,246,0.2)';"
                   onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='none';">
                    <div style="font-size: 32px; color: #3b82f6; margin-bottom: 10px;">
                        <i class="fas fa-cog"></i>
                    </div>
                    <div style="font-size: 14px; font-weight: 600; color: #1e40af;">Preferences</div>
                </a>
                
                <a href="<?php echo $CFG->wwwroot; ?>/message/index.php" 
                   style="background: #dbeafe; padding: 20px; border-radius: 10px; text-decoration: none; text-align: center; border: 2px solid #93c5fd; transition: all 0.2s;"
                   onmouseover="this.style.transform='translateY(-4px)'; this.style.boxShadow='0 4px 12px rgba(59,130,246,0.2)';"
                   onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='none';">
                    <div style="font-size: 32px; color: #3b82f6; margin-bottom: 10px;">
                        <i class="fas fa-comments"></i>
                    </div>
                    <div style="font-size: 14px; font-weight: 600; color: #1e40af;">Messages</div>
                </a>
            </div>
        </div>

    </div>
</div>

<?php
echo $OUTPUT->footer();
?>

