<?php
/**
 * Course Summary Detail - School Manager
 * Shows enrolled students for a specific course
 */

require_once(__DIR__ . '/../../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

// Check if user has company manager role
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

if (!$is_company_manager) {
    redirect($CFG->wwwroot . '/my/', 'Access denied. School manager role required.', null, \core\output\notification::NOTIFY_ERROR);
}

// Get company information
$company_info = $DB->get_record_sql(
    "SELECT c.* FROM {company} c JOIN {company_users} cu ON c.id = cu.companyid 
     WHERE cu.userid = ? AND cu.managertype = 1",
    [$USER->id]
);

if (!$company_info) {
    redirect($CFG->wwwroot . '/my/', 'Company information not found.');
}

// Get course ID from URL
$courseid = required_param('courseid', PARAM_INT);

// Verify course belongs to this company
$course_in_company = $DB->record_exists('company_course', ['courseid' => $courseid, 'companyid' => $company_info->id]);

if (!$course_in_company) {
    redirect($CFG->wwwroot . '/theme/remui_kids/school_manager/course_reports.php', 
        'Course not found in your school.', null, \core\output\notification::NOTIFY_ERROR);
}

// Get course details
$course = $DB->get_record('course', ['id' => $courseid]);

if (!$course) {
    redirect($CFG->wwwroot . '/theme/remui_kids/school_manager/course_reports.php', 
        'Course not found.');
}

// Get all enrolled students from this company for this course (students only, no teachers/managers)
$enrolled_students = $DB->get_records_sql(
    "SELECT DISTINCT u.id, u.firstname, u.lastname, u.email,
           ue.timecreated as date_started,
           cc.timecompleted as date_completed,
           gg.finalgrade, gg.rawgrademax
    FROM {user} u
    INNER JOIN {user_enrolments} ue ON ue.userid = u.id
    INNER JOIN {enrol} e ON e.id = ue.enrolid
    INNER JOIN {company_users} cu ON cu.userid = u.id
    INNER JOIN {role_assignments} ra ON ra.userid = u.id
    INNER JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = 50 AND ctx.instanceid = e.courseid
    INNER JOIN {role} r ON r.id = ra.roleid
    LEFT JOIN {course_completions} cc ON cc.userid = u.id AND cc.course = e.courseid
    LEFT JOIN {grade_grades} gg ON gg.userid = u.id 
    LEFT JOIN {grade_items} gi ON gi.id = gg.itemid AND gi.courseid = e.courseid AND gi.itemtype = 'course'
    WHERE e.courseid = ?
    AND cu.companyid = ?
    AND u.deleted = 0
    AND u.suspended = 0
    AND ue.status = 0
    AND r.shortname = 'student'
    ORDER BY u.firstname ASC, u.lastname ASC",
    [$courseid, $company_info->id]
);

// Set page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/school_manager/course_summary_detail.php', ['courseid' => $courseid]);
$PAGE->set_title('Course Summary: ' . $course->fullname);
$PAGE->set_heading('Course Summary: ' . $course->fullname);

// Prepare sidebar context
$sidebarcontext = [
    'company_name' => $company_info->name,
    'user_info' => [
        'fullname' => fullname($USER),
        'firstname' => $USER->firstname,
        'lastname' => $USER->lastname
    ],
    'current_page' => 'course_reports',
    'course_reports_active' => true,
    'config' => [
        'wwwroot' => $CFG->wwwroot
    ]
];

echo $OUTPUT->header();

// Render sidebar
try {
    echo $OUTPUT->render_from_template('theme_remui_kids/school_manager_sidebar', $sidebarcontext);
} catch (Exception $e) {
    echo "<!-- Sidebar error: " . $e->getMessage() . " -->";
}

?>

<style>
@import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap');

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

.school-manager-main-content {
    position: fixed;
    top: 55px;
    left: 280px;
    right: 0;
    bottom: 0;
    overflow-y: auto;
    background: linear-gradient(135deg, #f5f7fa 0%, #e8ecf1 100%);
    font-family: 'Poppins', sans-serif;
    padding: 25px;
}

.main-content {
    max-width: 1700px;
    margin: 0 auto;
}

/* Header Section */
.page-header {
    background: transparent;
    border-radius: 0;
    padding: 20px 0;
    margin-bottom: 30px;
    box-shadow: none;
    display: flex;
    justify-content: space-between;
    align-items: center;
    position: relative;
    overflow: visible;
}

.page-header::before {
    display: none;
}

.page-header > div {
    position: relative;
    z-index: 1;
}

.page-title {
    font-size: 2.2rem;
    font-weight: 700;
    margin: 0 0 8px 0;
    color: #1f2937;
    letter-spacing: -0.5px;
    position: relative;
    display: inline-block;
    padding-bottom: 8px;
}

.page-title::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    width: 60px;
    height: 4px;
    background: linear-gradient(90deg, #3b82f6 0%, #60a5fa 100%);
    border-radius: 2px;
}

.page-subtitle {
    font-size: 1.05rem;
    margin: 0;
    color: #6b7280;
    font-weight: 400;
}

.back-button {
    padding: 10px 20px;
    background: #ffffff;
    color: #4b5563;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 500;
    font-size: 0.9rem;
    transition: all 0.2s ease;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.back-button:hover {
    background: #f9fafb;
    color: #1f2937;
    border-color: #9ca3af;
    transform: none;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
}

/* Statistics Grid */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-box {
    background: #ffffff;
    padding: 20px 25px;
    border-radius: 12px;
    color: #1f2937;
    text-align: left;
    position: relative;
    overflow: visible;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
    border: 1px solid #e5e7eb;
    transition: all 0.2s ease;
}

.stat-box::before {
    display: none;
}

.stat-box:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    border-color: #d1d5db;
}

.stat-number {
    font-size: 2.5rem;
    font-weight: 700;
    margin: 0 0 5px 0;
    position: relative;
    z-index: 1;
    color: #1f2937;
}

.stat-label {
    font-size: 0.9rem;
    opacity: 1;
    margin: 0;
    text-transform: none;
    letter-spacing: normal;
    font-weight: 500;
    position: relative;
    z-index: 1;
    color: #6b7280;
}

/* Content Card */
.content-card {
    background: #ffffff;
    border-radius: 20px;
    padding: 30px;
    box-shadow: 0 3px 15px rgba(0, 0, 0, 0.06);
    margin-bottom: 25px;
    border: 1px solid rgba(167, 219, 216, 0.2);
}

/* Download Section */
.download-section {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 20px;
    padding: 15px 20px;
    background: #ffffff;
    border-radius: 8px;
    border: 1px solid #e5e7eb;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.download-controls {
    display: flex;
    align-items: center;
    gap: 12px;
}

.download-label {
    font-weight: 500;
    color: #4b5563;
    font-size: 0.9rem;
    white-space: nowrap;
}

.download-select {
    padding: 8px 12px;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    font-size: 0.9rem;
    background: white;
    cursor: pointer;
    transition: all 0.2s ease;
    font-family: 'Poppins', sans-serif;
    font-weight: 400;
    color: #374151;
    min-width: 200px;
}

.download-select:hover {
    border-color: #9ca3af;
}

.download-select:focus {
    outline: none;
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
}

.download-btn {
    padding: 8px 16px;
    background: #3b82f6;
    color: #ffffff;
    border: none;
    border-radius: 6px;
    font-weight: 500;
    font-size: 0.9rem;
    cursor: pointer;
    transition: all 0.2s ease;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.download-btn:hover {
    background: #2563eb;
    box-shadow: 0 2px 6px rgba(59, 130, 246, 0.3);
}

.download-btn:active {
    transform: scale(0.98);
}

/* Students Table */
.students-table {
    width: 100%;
    border-collapse: collapse;
    background: white;
    border-radius: 0;
}

.students-table thead {
    background: #ffffff;
    border-bottom: 1px solid #e0e0e0;
}

.students-table th {
    padding: 15px 20px;
    text-align: left;
    font-weight: 600;
    font-size: 0.9rem;
    color: #1f2937;
    white-space: nowrap;
    border-bottom: 1px solid #e0e0e0;
}

.students-table thead tr:last-child th {
    display: none;
}

.students-table tbody tr {
    border-bottom: 1px solid #f0f0f0;
    transition: background-color 0.2s ease;
    background: #ffffff;
}

.students-table tbody tr:hover {
    background: #f9fafb;
}

.students-table tbody tr:last-child {
    border-bottom: none;
}

.students-table td {
    padding: 12px 20px;
    font-size: 0.9rem;
    color: #4b5563;
    font-weight: 400;
    vertical-align: middle;
}

.student-name-cell {
    display: flex;
    align-items: center;
    gap: 12px;
}

.student-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: #e0e8f9;
    color: #3b82f6;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 0.85rem;
    flex-shrink: 0;
}

.student-info {
    display: flex;
    flex-direction: column;
}

.student-name-link {
    color: #1f2937;
    text-decoration: none;
    font-weight: 600;
    font-size: 0.9rem;
    transition: color 0.2s ease;
}

.student-name-link:hover {
    color: #3b82f6;
}

.student-email-small {
    font-size: 0.8rem;
    color: #6b7280;
    margin-top: 2px;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 12px;
    border-radius: 6px;
    font-size: 0.8rem;
    font-weight: 500;
}

.status-badge.active {
    background: #d1fae5;
    color: #059669;
}

.status-badge.completed {
    background: #d1fae5;
    color: #059669;
}

.status-badge.in-progress {
    background: #e0e8f9;
    color: #3b82f6;
}

.status-badge.not-started {
    background: #fee2e2;
    color: #dc2626;
}

.status-indicator {
    width: 8px;
    height: 8px;
    background: currentColor;
    border-radius: 50%;
    display: inline-block;
}

.grade-display {
    display: inline-block;
    padding: 4px 10px;
    background: #f3f4f6;
    color: #4b5563;
    border-radius: 6px;
    font-size: 0.8rem;
    font-weight: 500;
}

.no-students-message {
    text-align: center;
    padding: 80px 20px;
    color: #9ca3af;
    font-size: 1.2rem;
    font-weight: 500;
}

/* Scrollbar Styling */
.school-manager-main-content::-webkit-scrollbar {
    width: 10px;
}

.school-manager-main-content::-webkit-scrollbar-track {
    background: #f1f3f5;
}

.school-manager-main-content::-webkit-scrollbar-thumb {
    background: linear-gradient(135deg, #e0bbe4 0%, #a7dbd8 100%);
    border-radius: 10px;
}

.school-manager-main-content::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(135deg, #d4aed8 0%, #95ccc9 100%);
}

/* Responsive Design */
@media (max-width: 1024px) {
    .school-manager-main-content {
        left: 0;
        width: 100%;
        padding: 20px;
    }
    
    .stats-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 20px;
        padding: 20px 0;
    }
    
    .page-title {
        font-size: 1.8rem;
    }
    
    .page-subtitle {
        font-size: 0.95rem;
    }
    
    .back-button {
        width: 100%;
        justify-content: center;
    }
    
    .download-section {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
    }
    
    .download-controls {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
    }
    
    .download-select,
    .download-btn {
        width: 100%;
        min-width: auto;
    }
    
    .students-table {
        font-size: 0.85rem;
    }
    
    .students-table th,
    .students-table td {
        padding: 12px 10px;
    }
    
    .stat-number {
        font-size: 2.5rem;
    }
}

@media (max-width: 480px) {
    .school-manager-main-content {
        padding: 15px;
    }
    
    .page-header {
        padding: 20px;
    }
    
    .page-title {
        font-size: 1.5rem;
    }
    
    .content-card {
        padding: 20px;
    }
    
    .stat-box {
        padding: 20px 15px;
    }
}
</style>

<div class="school-manager-main-content">
    <div class="main-content">
        
        <!-- Page Header -->
        <div class="page-header">
            <div>
                <h1 class="page-title"><?php echo htmlspecialchars($course->fullname); ?></h1>
                <p class="page-subtitle">Enrolled Students from <?php echo htmlspecialchars($company_info->name); ?></p>
            </div>
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/school_manager/course_reports.php" class="back-button">
                <i class="fa fa-arrow-left"></i> Back to Reports
            </a>
        </div>
        
        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-box">
                <p class="stat-number"><?php echo count($enrolled_students); ?></p>
                <p class="stat-label">Total Enrolled Students</p>
            </div>
            <div class="stat-box">
                <p class="stat-number">
                    <?php 
                    $completed_count = 0;
                    foreach ($enrolled_students as $student) {
                        if ($student->date_completed) $completed_count++;
                    }
                    echo $completed_count;
                    ?>
                </p>
                <p class="stat-label">Completed</p>
            </div>
            <div class="stat-box">
                <p class="stat-number">
                    <?php 
                    $in_progress = 0;
                    foreach ($enrolled_students as $student) {
                        if (!$student->date_completed && $student->date_started) $in_progress++;
                    }
                    echo $in_progress;
                    ?>
                </p>
                <p class="stat-label">In Progress</p>
            </div>
        </div>
        
        <!-- Download Section -->
        <div class="download-section">
            <div class="download-controls">
                <span class="download-label">Download table data as</span>
                <select class="download-select" id="downloadFormat">
                    <option value="csv">Comma separated values (.csv)</option>
                    <option value="excel">Excel (.xlsx)</option>
                </select>
            </div>
            <button class="download-btn" onclick="downloadTableData()">
                <i class="fa fa-download"></i> Download
            </button>
        </div>
        
        <!-- Students Table -->
        <div class="content-card">
            <div style="overflow-x: auto;">
                <table class="students-table">
                    <thead>
                        <tr>
                            <th>First name / Last name</th>
                            <th>Department</th>
                            <th>Email address</th>
                            <th>Status</th>
                            <th>Date started</th>
                            <th>Date completed</th>
                            <th>Grade</th>
                            <th>Certificate</th>
                            <th>Actions</th>
                        </tr>
                        <tr>
                            <th>-</th>
                            <th>-</th>
                            <th>-</th>
                            <th>-</th>
                            <th>-</th>
                            <th>-</th>
                            <th>-</th>
                            <th>-</th>
                            <th>-</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if (empty($enrolled_students)) {
                            echo "<tr><td colspan='9' class='no-students-message'>No students enrolled in this course from your school.</td></tr>";
                        } else {
                            foreach ($enrolled_students as $student) {
                                $date_started = $student->date_started ? date('Y-m-d', $student->date_started) : '-';
                                $date_completed = $student->date_completed ? date('Y-m-d', $student->date_completed) : '';
                                
                                // Calculate grade percentage
                                $grade_percent = 0;
                                if ($student->finalgrade && $student->rawgrademax > 0) {
                                    $grade_percent = round(($student->finalgrade / $student->rawgrademax) * 100);
                                }
                                
                                // Determine status
                                $status_class = 'not-started';
                                $status_text = 'Not Started';
                                if ($student->date_completed) {
                                    $status_class = 'completed';
                                    $status_text = 'Completed';
                                } elseif ($student->date_started) {
                                    $status_class = 'in-progress';
                                    $status_text = 'In Progress';
                                }
                                
                                // Get initials for avatar
                                $initials = strtoupper(substr($student->firstname, 0, 1) . substr($student->lastname, 0, 1));
                                
                                echo "<tr>";
                                
                                // Name column with avatar
                                echo "<td>";
                                echo "<div class='student-name-cell'>";
                                echo "<div class='student-avatar'>" . $initials . "</div>";
                                echo "<div class='student-info'>";
                                echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/user_detail.php?userid={$student->id}' class='student-name-link'>" . htmlspecialchars(fullname($student)) . "</a>";
                                echo "</div>";
                                echo "</div>";
                                echo "</td>";
                                
                                echo "<td>" . htmlspecialchars($company_info->name) . "</td>";
                                echo "<td>" . htmlspecialchars($student->email) . "</td>";
                                
                                // Status badge
                                echo "<td><span class='status-badge {$status_class}'><span class='status-indicator'></span>" . $status_text . "</span></td>";
                                
                                echo "<td>" . htmlspecialchars($date_started) . "</td>";
                                echo "<td>" . htmlspecialchars($date_completed) . "</td>";
                                echo "<td><span class='grade-display'>" . $grade_percent . "%</span></td>";
                                echo "<td>-</td>";
                                echo "<td>-</td>";
                                echo "</tr>";
                            }
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
        
    </div>
</div>

<script>
function downloadTableData() {
    const format = document.getElementById('downloadFormat').value;
    const courseid = <?php echo $courseid; ?>;
    
    // Create download URL
    let url = '<?php echo $CFG->wwwroot; ?>/theme/remui_kids/school_manager/download_course_students.php';
    url += '?courseid=' + courseid + '&format=' + format;
    
    // Trigger download
    window.location.href = url;
}
</script>

<?php
echo $OUTPUT->footer();
?>