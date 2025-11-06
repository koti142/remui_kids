<?php
/**
 * Course Completion Report - School Manager
 * Shows completion details for a specific course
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
    redirect($CFG->wwwroot . '/my/', 'Access denied.');
}

// Get company information
$company_info = $DB->get_record_sql(
    "SELECT c.* FROM {company} c JOIN {company_users} cu ON c.id = cu.companyid 
     WHERE cu.userid = ? AND cu.managertype = 1",
    [$USER->id]
);

// Get parameters
$courseid = required_param('courseid', PARAM_INT);
$userid = optional_param('userid', 0, PARAM_INT);

// Get course details
$course = $DB->get_record('course', ['id' => $courseid]);

if (!$course) {
    redirect($CFG->wwwroot . '/theme/remui_kids/school_manager/users_report.php', 'Course not found.');
}

// Get filter parameters
$firstname_filter = optional_param('firstname', '', PARAM_ALPHA);
$lastname_filter = optional_param('lastname', '', PARAM_ALPHA);

// Get all users enrolled in this course
$sql = "SELECT u.id, u.firstname, u.lastname, u.email,
               ue.timecreated as date_started,
               cc.timecompleted as date_completed,
               gg.finalgrade, gg.rawgrademax
        FROM {user} u
        INNER JOIN {user_enrolments} ue ON ue.userid = u.id
        INNER JOIN {enrol} e ON e.id = ue.enrolid
        INNER JOIN {company_users} cu ON cu.userid = u.id
        LEFT JOIN {course_completions} cc ON cc.course = ? AND cc.userid = u.id
        LEFT JOIN {grade_grades} gg ON gg.userid = u.id
        LEFT JOIN {grade_items} gi ON gi.id = gg.itemid AND gi.courseid = ? AND gi.itemtype = 'course'
        WHERE e.courseid = ?
        AND cu.companyid = ?
        AND u.deleted = 0
        AND ue.status = 0";

$params = [$courseid, $courseid, $courseid, $company_info->id];

if (!empty($firstname_filter)) {
    $sql .= " AND " . $DB->sql_like('u.firstname', ':firstname', false);
    $params['firstname'] = $firstname_filter . '%';
}

if (!empty($lastname_filter)) {
    $sql .= " AND " . $DB->sql_like('u.lastname', ':lastname', false);
    $params['lastname'] = $lastname_filter . '%';
}

$sql .= " GROUP BY u.id, u.firstname, u.lastname, u.email, ue.timecreated, cc.timecompleted, gg.finalgrade, gg.rawgrademax
          ORDER BY u.lastname ASC, u.firstname ASC";

$enrolled_users = $DB->get_records_sql($sql, $params);

// Prepare sidebar
$sidebarcontext = [
    'company_name' => $company_info->name,
    'user_info' => ['fullname' => fullname($USER)],
    'current_page' => 'user_reports',
    'user_reports_active' => true,
    'config' => ['wwwroot' => $CFG->wwwroot]
];

$PAGE->set_context(context_system::instance());
$PAGE->set_url('/theme/remui_kids/school_manager/course_completion.php', ['courseid' => $courseid]);
$PAGE->set_title('Completion report for ' . $course->fullname);

echo $OUTPUT->header();

try {
    echo $OUTPUT->render_from_template('theme_remui_kids/school_manager_sidebar', $sidebarcontext);
} catch (Exception $e) {}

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

.department-display {
    margin-bottom: 30px;
}

.department-label {
    font-weight: 700;
    color: #374151;
    font-size: 1.1rem;
    margin-bottom: 10px;
}

.department-value {
    padding: 12px 20px;
    background: #f3f4f6;
    border-radius: 10px;
    color: #6b7280;
    font-weight: 500;
}

.filters-section {
    margin-bottom: 30px;
}

.filters-title {
    font-size: 1.2rem;
    font-weight: 700;
    color: #374151;
    margin: 0 0 20px 0;
}

.filter-row {
    display: flex;
    gap: 15px;
    align-items: center;
    margin-bottom: 15px;
}

.filter-label {
    font-weight: 600;
    color: #4b5563;
    min-width: 100px;
}

.alpha-filter {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
}

.alpha-btn {
    padding: 8px 12px;
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    color: #374151;
    transition: all 0.3s ease;
    text-decoration: none;
    min-width: 40px;
    text-align: center;
}

.alpha-btn:hover {
    background: #f9fafb;
    border-color: #667eea;
    color: #667eea;
}

.alpha-btn.active {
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

.user-name-link {
    color: #667eea;
    font-weight: 600;
    text-decoration: none;
}

.user-name-link:hover {
    color: #764ba2;
    text-decoration: underline;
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
}
</style>

<div class="school-manager-main-content">
    <div class="main-content">
        
        <!-- Page Header -->
        <div class="page-header">
            <div>
                <h1 class="page-title">Completion report for <?php echo htmlspecialchars($course->fullname); ?></h1>
            </div>
            <a href="<?php echo $userid > 0 ? $CFG->wwwroot . '/theme/remui_kids/school_manager/user_detail.php?userid=' . $userid : $CFG->wwwroot . '/theme/remui_kids/school_manager/users_report.php'; ?>" class="back-btn">
                <i class="fa fa-arrow-left"></i> Back
            </a>
        </div>
        
        <!-- Report Card -->
        <div class="report-card">
            <h2 class="report-title">Completion report for <?php echo htmlspecialchars($course->fullname); ?></h2>
            
            <!-- Department Display -->
            <div class="department-display">
                <div class="department-label">Department: <?php echo htmlspecialchars($company_info->name); ?></div>
                <div class="department-value"><?php echo htmlspecialchars($company_info->name); ?></div>
            </div>
            
            <!-- Filters Section -->
            <div class="filters-section">
                <h3 class="filters-title">User search</h3>
                
                <div class="filter-row">
                    <span class="filter-label">First name</span>
                    <div class="alpha-filter">
                        <a href="?courseid=<?php echo $courseid; ?><?php echo $userid > 0 ? '&userid=' . $userid : ''; ?>" class="alpha-btn <?php echo empty($firstname_filter) ? 'active' : ''; ?>">All</a>
                        <?php
                        foreach (range('A', 'Z') as $letter) {
                            $active = ($firstname_filter === $letter) ? 'active' : '';
                            $params_url = 'courseid=' . $courseid . '&firstname=' . $letter;
                            if ($userid > 0) $params_url .= '&userid=' . $userid;
                            if (!empty($lastname_filter)) $params_url .= '&lastname=' . $lastname_filter;
                            echo "<a href='?{$params_url}' class='alpha-btn $active'>$letter</a>";
                        }
                        ?>
                    </div>
                </div>
                
                <div class="filter-row">
                    <span class="filter-label">Last name</span>
                    <div class="alpha-filter">
                        <a href="?courseid=<?php echo $courseid; ?><?php echo $userid > 0 ? '&userid=' . $userid : ''; ?>" class="alpha-btn <?php echo empty($lastname_filter) ? 'active' : ''; ?>">All</a>
                        <?php
                        foreach (range('A', 'Z') as $letter) {
                            $active = ($lastname_filter === $letter) ? 'active' : '';
                            $params_url = 'courseid=' . $courseid . '&lastname=' . $letter;
                            if ($userid > 0) $params_url .= '&userid=' . $userid;
                            if (!empty($firstname_filter)) $params_url .= '&firstname=' . $firstname_filter;
                            echo "<a href='?{$params_url}' class='alpha-btn $active'>$letter</a>";
                        }
                        ?>
                    </div>
                </div>
            </div>
            
            <!-- Download Section -->
            <div class="download-section">
                <span class="download-label">Download table data as</span>
                <select class="download-select">
                    <option>Comma separated values (.csv)</option>
                </select>
                <button class="download-btn" onclick="downloadCompletion()">
                    <i class="fa fa-download"></i> Download
                </button>
            </div>
            
            <!-- Completion Table -->
            <table class="report-table" id="completion_table">
                <thead>
                    <tr>
                        <th>First name / Last name <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Department <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Email address <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Status <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Date started <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Date completed <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Grade <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Certificate <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                        <th>Actions <br><span style="font-size: 12px; font-weight: 400;">-</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if (empty($enrolled_users)) {
                        echo "<tr><td colspan='9' style='text-align: center; padding: 40px; color: #9ca3af;'>No users found for this course.</td></tr>";
                    } else {
                        foreach ($enrolled_users as $user) {
                            $date_started = $user->date_started ? date('Y-m-d', $user->date_started) : '-';
                            $date_completed = $user->date_completed ? date('Y-m-d', $user->date_completed) : '';
                            
                            $grade_percent = 0;
                            if ($user->finalgrade && $user->rawgrademax > 0) {
                                $grade_percent = round(($user->finalgrade / $user->rawgrademax) * 100);
                            }
                            
                            echo "<tr>";
                            echo "<td><a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/user_detail.php?userid={$user->id}' class='user-name-link'>" . htmlspecialchars(fullname($user)) . "</a></td>";
                            echo "<td>" . htmlspecialchars($company_info->name) . "</td>";
                            echo "<td>" . htmlspecialchars($user->email) . "</td>";
                            echo "<td><span class='status-indicator'></span></td>";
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
function downloadCompletion() {
    const table = document.getElementById('completion_table');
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
    link.setAttribute('download', 'course_completion_<?php echo $course->shortname; ?>_<?php echo date('Y-m-d'); ?>.csv');
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}
</script>

<?php
echo $OUTPUT->footer();
?>



