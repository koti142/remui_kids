<?php
/**
 * User Detail Report - School Manager
 * Shows detailed information and courses for a specific user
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

// Get user ID from URL
$userid = required_param('userid', PARAM_INT);

// Verify user belongs to this company
$user_in_company = $DB->record_exists_sql(
    "SELECT 1 FROM {company_users} WHERE userid = ? AND companyid = ?",
    [$userid, $company_info->id]
);

if (!$user_in_company) {
    redirect($CFG->wwwroot . '/theme/remui_kids/school_manager/users_report.php', 
        'User not found in your school.', null, \core\output\notification::NOTIFY_ERROR);
}

// Get user details
$report_user = $DB->get_record('user', ['id' => $userid]);

if (!$report_user) {
    redirect($CFG->wwwroot . '/theme/remui_kids/school_manager/users_report.php', 
        'User not found.');
}

// Get user's enrolled courses
$user_courses = $DB->get_records_sql(
    "SELECT c.id, c.fullname, c.shortname, c.startdate, c.enddate,
            ue.timecreated as date_started,
            cc.timecompleted as date_completed,
            gg.finalgrade, gg.rawgrademax
     FROM {course} c
     INNER JOIN {enrol} e ON e.courseid = c.id
     INNER JOIN {user_enrolments} ue ON ue.enrolid = e.id
     INNER JOIN {company_course} compc ON compc.courseid = c.id
     LEFT JOIN {course_completions} cc ON cc.course = c.id AND cc.userid = ue.userid
     LEFT JOIN {grade_grades} gg ON gg.userid = ue.userid
     LEFT JOIN {grade_items} gi ON gi.id = gg.itemid AND gi.courseid = c.id AND gi.itemtype = 'course'
     WHERE ue.userid = ?
     AND compc.companyid = ?
     AND c.visible = 1
     AND ue.status = 0
     GROUP BY c.id, c.fullname, c.shortname, c.startdate, c.enddate, ue.timecreated, cc.timecompleted, gg.finalgrade, gg.rawgrademax
     ORDER BY c.fullname ASC",
    [$userid, $company_info->id]
);

// Prepare sidebar context
$sidebarcontext = [
    'company_name' => $company_info->name,
    'user_info' => ['fullname' => fullname($USER)],
    'current_page' => 'user_reports',
    'user_reports_active' => true,
    'config' => ['wwwroot' => $CFG->wwwroot]
];

$PAGE->set_context(context_system::instance());
$PAGE->set_url('/theme/remui_kids/school_manager/user_detail.php', ['userid' => $userid]);
$PAGE->set_title('Report for ' . fullname($report_user));

echo $OUTPUT->header();

try {
    echo $OUTPUT->render_from_template('theme_remui_kids/school_manager_sidebar', $sidebarcontext);
} catch (Exception $e) {
    echo "<!-- Sidebar error -->";
}

?>

<style>
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

.school-manager-main-content {
    position: fixed;
    top: 55px;
    left: 280px;
    right: 0;
    bottom: 0;
    overflow-y: auto;
    background: #f8fafc;
    font-family: 'Inter', sans-serif;
    padding: 20px;
}

.main-content {
    max-width: 1600px;
    margin: 0 auto;
}

.page-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 16px;
    padding: 40px;
    margin-bottom: 30px;
    color: white;
    box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.page-title {
    font-size: 2rem;
    font-weight: 700;
    margin: 0 0 5px 0;
}

.page-subtitle {
    font-size: 1rem;
    opacity: 0.95;
    margin: 0;
}

.back-btn {
    background: rgba(255, 255, 255, 0.2);
    color: white;
    padding: 12px 24px;
    border-radius: 10px;
    text-decoration: none;
    font-weight: 600;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.back-btn:hover {
    background: rgba(255, 255, 255, 0.3);
    transform: translateY(-2px);
}

.report-card {
    background: white;
    border-radius: 16px;
    padding: 35px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
}

.report-title {
    font-size: 1.5rem;
    font-weight: 700;
    color: #1f2937;
    margin: 0 0 25px 0;
}

.action-buttons-row {
    display: flex;
    gap: 15px;
    margin-bottom: 30px;
    flex-wrap: wrap;
}

.action-btn-outline {
    padding: 12px 24px;
    background: white;
    border: 2px solid #667eea;
    border-radius: 10px;
    color: #667eea;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.action-btn-outline:hover {
    background: #667eea;
    color: white;
}

.download-section {
    padding: 20px;
    background: #f9fafb;
    border-radius: 10px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 15px;
}

.download-label {
    font-weight: 600;
    color: #4b5563;
}

.download-select {
    padding: 10px 15px;
    border: 2px solid #e5e7eb;
    border-radius: 10px;
    font-size: 14px;
    background: white;
}

.download-btn {
    padding: 10px 24px;
    background: #667eea;
    color: white;
    border: none;
    border-radius: 10px;
    font-weight: 600;
    cursor: pointer;
}

.report-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
}

.report-table thead th {
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
    padding: 15px;
    text-align: left;
    font-weight: 600;
    font-size: 0.9rem;
    text-transform: uppercase;
}

.report-table thead th:first-child {
    border-radius: 10px 0 0 0;
}

.report-table thead th:last-child {
    border-radius: 0 10px 0 0;
}

.report-table tbody tr:hover {
    background: #f8fafc;
}

.report-table tbody td {
    padding: 15px;
    border-bottom: 1px solid #f3f4f6;
    color: #374151;
}

.course-name-btn {
    background: #667eea;
    color: white;
    padding: 8px 16px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 600;
    display: inline-block;
    transition: all 0.3s ease;
}

.course-name-btn:hover {
    background: #5568d3;
    transform: translateY(-2px);
}

.status-indicator {
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: #d1d5db;
    display: inline-block;
}

.grade-display {
    font-weight: 600;
    color: #374151;
}
</style>

<div class="school-manager-main-content">
    <div class="main-content">
        
        <!-- Page Header -->
        <div class="page-header">
            <div>
                <h1 class="page-title">Report information for <?php echo htmlspecialchars(fullname($report_user)); ?> (<?php echo htmlspecialchars($report_user->email); ?>)</h1>
            </div>
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/school_manager/users_report.php" class="back-btn">
                <i class="fa fa-arrow-left"></i> Back to Users
            </a>
        </div>
        
        <!-- Report Card -->
        <div class="report-card">
            
            <!-- Action Buttons -->
            <div class="action-buttons-row">
                <a href="#" class="action-btn-outline">
                    <i class="fa fa-graduation-cap"></i> Completion report by course
                </a>
                <a href="#" class="action-btn-outline">
                    <i class="fa fa-certificate"></i> Download certificates
                </a>
                <a href="#" class="action-btn-outline">
                    <i class="fa fa-edit"></i> Change course enrolments
                </a>
                <a href="#" class="action-btn-outline">
                    <i class="fa fa-key"></i> Change course licenses
                </a>
                <a href="#" class="action-btn-outline">
                    <i class="fa fa-trash"></i> Remove expired course results
                </a>
            </div>
            
            <!-- Download Section -->
            <div class="download-section">
                <span class="download-label">Download table data as</span>
                <select class="download-select">
                    <option>Comma separated values (.csv)</option>
                </select>
                <button class="download-btn" onclick="downloadUserCourses()">
                    <i class="fa fa-download"></i> Download
                </button>
            </div>
            
            <!-- Courses Table -->
            <table class="report-table" id="user_courses_table">
                <thead>
                    <tr>
                        <th>Course <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Status <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>License allocated <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Date started <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Date completed <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Grade <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Certificate <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Actions <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if (empty($user_courses)) {
                        echo "<tr><td colspan='8' style='text-align: center; padding: 40px; color: #9ca3af;'>No courses found for this user.</td></tr>";
                    } else {
                        foreach ($user_courses as $course) {
                            $date_started = $course->date_started ? date('Y-m-d', $course->date_started) : '-';
                            $date_completed = $course->date_completed ? date('Y-m-d', $course->date_completed) : '';
                            
                            // Calculate grade percentage
                            $grade_percent = 0;
                            if ($course->finalgrade && $course->rawgrademax > 0) {
                                $grade_percent = round(($course->finalgrade / $course->rawgrademax) * 100);
                            }
                            
                            echo "<tr>";
                            echo "<td><a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/course_completion.php?courseid={$course->id}&userid={$userid}' class='course-name-btn'>" . htmlspecialchars($course->fullname) . "</a></td>";
                            echo "<td><span class='status-indicator'></span></td>";
                            echo "<td></td>";
                            echo "<td>" . htmlspecialchars($date_started) . "</td>";
                            echo "<td>" . htmlspecialchars($date_completed) . "</td>";
                            echo "<td><span class='grade-display'>" . $grade_percent . "%</span></td>";
                            echo "<td></td>";
                            echo "<td></td>";
                            echo "</tr>";
                        }
                    }
                    ?>
                </tbody>
            </table>
        </div>
        
    </div>
</div>

<script>
function downloadUserCourses() {
    const table = document.getElementById('user_courses_table');
    let csv = [];
    const rows = table.querySelectorAll('tr');
    
    rows.forEach(row => {
        const cols = row.querySelectorAll('td, th');
        const rowData = [];
        
        cols.forEach(col => {
            let text = col.innerText.replace(/\n/g, ' ').trim();
            text = text.replace(/"/g, '""');
            if (text.includes(',')) {
                text = '"' + text + '"';
            }
            rowData.push(text);
        });
        
        csv.push(rowData.join(','));
    });
    
    const csvContent = csv.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    
    link.setAttribute('href', url);
    link.setAttribute('download', 'user_courses_<?php echo $report_user->username; ?>_<?php echo date('Y-m-d'); ?>.csv');
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}
</script>

<?php
echo $OUTPUT->footer();
?>



