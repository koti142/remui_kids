<?php
/**
 * Install Parent-Teacher Meetings Database Table
 * Run this once to create the custom meetings table
 */

require_once('../../config.php');
require_login();

global $DB, $CFG, $OUTPUT, $PAGE, $USER;

// Require admin access
require_capability('moodle/site:config', context_system::instance());

$PAGE->set_context(context_system::instance());
$PAGE->set_url('/theme/remui_kids/install_meetings_db.php');
$PAGE->set_title('Install Meetings Database');
$PAGE->set_pagelayout('admin');

$action = optional_param('action', '', PARAM_ALPHA);
$confirm = optional_param('confirm', 0, PARAM_INT);

echo $OUTPUT->header();
?>

<style>
.install-container {
    max-width: 800px;
    margin: 40px auto;
    padding: 40px;
    background: white;
    border-radius: 20px;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
}

.install-header {
    background: linear-gradient(135deg, #60a5fa, #3b82f6);
    color: white;
    padding: 30px;
    border-radius: 16px;
    margin-bottom: 30px;
}

.install-header h1 {
    margin: 0 0 10px 0;
    font-size: 32px;
    font-weight: 800;
}

.install-header p {
    margin: 0;
    opacity: 0.95;
}

.status-box {
    padding: 20px;
    border-radius: 12px;
    margin-bottom: 20px;
    border-left: 4px solid;
}

.status-success {
    background: #d1fae5;
    border-color: #10b981;
    color: #065f46;
}

.status-warning {
    background: #fef3c7;
    border-color: #f59e0b;
    color: #92400e;
}

.status-error {
    background: #fee2e2;
    border-color: #ef4444;
    color: #991b1b;
}

.status-info {
    background: #dbeafe;
    border-color: #3b82f6;
    color: #1e40af;
}

.btn-install {
    background: linear-gradient(135deg, #60a5fa, #3b82f6);
    color: white;
    padding: 14px 32px;
    border: none;
    border-radius: 12px;
    font-size: 16px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s;
    box-shadow: 0 4px 16px rgba(59, 130, 246, 0.3);
}

.btn-install:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(59, 130, 246, 0.4);
}

.code-block {
    background: #1f2937;
    color: #f3f4f6;
    padding: 20px;
    border-radius: 12px;
    font-family: monospace;
    font-size: 13px;
    overflow-x: auto;
    margin: 15px 0;
}
</style>

<div class="install-container">
    <div class="install-header">
        <h1><i class="fas fa-database"></i> Parent-Teacher Meetings Database</h1>
        <p>Install database table for enhanced meeting functionality</p>
    </div>

    <?php
    $dbman = $DB->get_manager();
    $table_exists = $dbman->table_exists('parent_teacher_meetings');
    
    if ($action === 'install' && $confirm === 1) {
        // Create the table
        try {
            $sql = "CREATE TABLE IF NOT EXISTS {parent_teacher_meetings} (
                id BIGINT(10) NOT NULL AUTO_INCREMENT,
                eventid BIGINT(10) NOT NULL,
                parentid BIGINT(10) NOT NULL,
                teacherid BIGINT(10) NOT NULL,
                childid BIGINT(10) DEFAULT NULL,
                subject VARCHAR(255) NOT NULL,
                meeting_type VARCHAR(20) DEFAULT 'in-person',
                location VARCHAR(255) DEFAULT NULL,
                meeting_link TEXT DEFAULT NULL,
                status VARCHAR(20) DEFAULT 'scheduled',
                notes TEXT DEFAULT NULL,
                outcome TEXT DEFAULT NULL,
                timecreated BIGINT(10) NOT NULL,
                timemodified BIGINT(10) NOT NULL,
                PRIMARY KEY (id),
                KEY eventid (eventid),
                KEY parentid (parentid),
                KEY teacherid (teacherid)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            
            $DB->execute($sql);
            
            echo '<div class="status-box status-success">';
            echo '<h3 style="margin: 0 0 10px 0;"><i class="fas fa-check-circle"></i> Installation Successful!</h3>';
            echo '<p style="margin: 0;">The parent_teacher_meetings table has been created successfully.</p>';
            echo '</div>';
            
            $table_exists = true;
        } catch (Exception $e) {
            echo '<div class="status-box status-error">';
            echo '<h3 style="margin: 0 0 10px 0;"><i class="fas fa-exclamation-circle"></i> Installation Failed</h3>';
            echo '<p style="margin: 0;">Error: ' . $e->getMessage() . '</p>';
            echo '</div>';
        }
    }
    ?>

    <?php if ($table_exists): ?>
    <div class="status-box status-success">
        <h3 style="margin: 0 0 10px 0;"><i class="fas fa-check-circle"></i> Table Already Exists</h3>
        <p style="margin: 0;">The parent_teacher_meetings table is already installed and ready to use!</p>
    </div>
    
    <div style="margin-top: 30px;">
        <h3 style="color: #1f2937; margin-bottom: 15px;">✅ You're all set!</h3>
        <p style="color: #6b7280; margin-bottom: 20px;">The parent-teacher meetings system is ready to use.</p>
        <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_teacher_meetings.php" class="btn-install">
            <i class="fas fa-arrow-right"></i> Go to Meetings Page
        </a>
    </div>
    
    <?php else: ?>
    <div class="status-box status-warning">
        <h3 style="margin: 0 0 10px 0;"><i class="fas fa-exclamation-triangle"></i> Table Not Installed</h3>
        <p style="margin: 0;">The custom meetings table is not installed. The system will work using calendar events only, but installing the table provides enhanced features.</p>
    </div>

    <div style="margin: 30px 0;">
        <h3 style="color: #1f2937; margin-bottom: 15px;">Benefits of Installing:</h3>
        <ul style="color: #4b5563; line-height: 2;">
            <li><strong>Enhanced meeting data:</strong> Store meeting notes, outcomes, and status</li>
            <li><strong>Better organization:</strong> Separate meeting data from calendar</li>
            <li><strong>Advanced features:</strong> Meeting types, links, locations</li>
            <li><strong>Better reporting:</strong> Track meeting history and outcomes</li>
        </ul>
    </div>

    <div style="margin-top: 30px;">
        <h3 style="color: #1f2937; margin-bottom: 15px;">Option 1: Automatic Installation</h3>
        <p style="color: #6b7280; margin-bottom: 20px;">Click the button below to automatically create the table:</p>
        <form method="post" action="">
            <input type="hidden" name="action" value="install">
            <input type="hidden" name="confirm" value="1">
            <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
            <button type="submit" class="btn-install">
                <i class="fas fa-magic"></i> Install Automatically
            </button>
        </form>
    </div>

    <div style="margin-top: 40px;">
        <h3 style="color: #1f2937; margin-bottom: 15px;">Option 2: Manual Installation</h3>
        <p style="color: #6b7280; margin-bottom: 15px;">Run this SQL in your database (phpMyAdmin or command line):</p>
        <div class="code-block">
CREATE TABLE mdl_parent_teacher_meetings (
  id BIGINT(10) NOT NULL AUTO_INCREMENT,
  eventid BIGINT(10) NOT NULL,
  parentid BIGINT(10) NOT NULL,
  teacherid BIGINT(10) NOT NULL,
  childid BIGINT(10) DEFAULT NULL,
  subject VARCHAR(255) NOT NULL,
  meeting_type VARCHAR(20) DEFAULT 'in-person',
  location VARCHAR(255) DEFAULT NULL,
  meeting_link TEXT DEFAULT NULL,
  status VARCHAR(20) DEFAULT 'scheduled',
  notes TEXT DEFAULT NULL,
  outcome TEXT DEFAULT NULL,
  timecreated BIGINT(10) NOT NULL,
  timemodified BIGINT(10) NOT NULL,
  PRIMARY KEY (id),
  KEY eventid (eventid),
  KEY parentid (parentid),
  KEY teacherid (teacherid),
  KEY childid (childid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        </div>
    </div>

    <div class="status-box status-info" style="margin-top: 30px;">
        <h3 style="margin: 0 0 10px 0;"><i class="fas fa-info-circle"></i> System Will Work Without This Table</h3>
        <p style="margin: 0;">The meetings system uses Moodle's calendar events and will function even without this custom table. Installing it just adds extra features and better organization.</p>
    </div>
    <?php endif; ?>
</div>

<?php echo $OUTPUT->footer(); ?>

