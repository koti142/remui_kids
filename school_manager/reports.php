<?php
/**
 * User Reports - School Manager
 * Main reports menu page
 */

require_once(__DIR__ . '/../../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

// Check if user has company manager role (school manager)
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

// If not a company manager, redirect
if (!$is_company_manager) {
    redirect($CFG->wwwroot . '/my/', 'Access denied. School manager role required.', null, \core\output\notification::NOTIFY_ERROR);
}

// Get company information for the current user
$company_info = null;
if ($DB->get_manager()->table_exists('company') && $DB->get_manager()->table_exists('company_users')) {
    $company_info = $DB->get_record_sql(
        "SELECT c.* 
         FROM {company} c 
         JOIN {company_users} cu ON c.id = cu.companyid 
         WHERE cu.userid = ? AND cu.managertype = 1",
        [$USER->id]
    );
}

// Set page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/school_manager/reports.php');
$PAGE->set_title('User Reports');
$PAGE->set_heading('User Reports');

// Prepare sidebar context
$sidebarcontext = [
    'company_name' => $company_info ? $company_info->name : 'School',
    'user_info' => [
        'fullname' => fullname($USER),
        'firstname' => $USER->firstname,
        'lastname' => $USER->lastname
    ],
    'current_page' => 'user_reports',
    'user_reports_active' => true,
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
    box-sizing: border-box;
}

.main-content {
    max-width: 1400px;
    margin: 0 auto;
}

.page-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 16px;
    padding: 40px;
    margin-bottom: 30px;
    color: white;
    box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
}

.page-title {
    font-size: 2.5rem;
    font-weight: 700;
    margin: 0 0 10px 0;
}

.page-subtitle {
    font-size: 1.1rem;
    opacity: 0.95;
    margin: 0;
}

.reports-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: 25px;
    margin-bottom: 30px;
}

.report-card {
    background: white;
    border-radius: 16px;
    padding: 30px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
    transition: all 0.3s ease;
    cursor: pointer;
    text-decoration: none;
    display: block;
}

.report-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
}

.report-card-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 15px;
}

.report-icon {
    width: 60px;
    height: 60px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 28px;
}

.report-icon.blue {
    background: linear-gradient(135deg, #e0f2fe, #bae6fd);
    color: #0284c7;
}

.report-icon.purple {
    background: linear-gradient(135deg, #f3e8ff, #e9d5ff);
    color: #9333ea;
}

.report-title {
    font-size: 1.4rem;
    font-weight: 700;
    color: #1f2937;
    margin: 0;
}

.report-description {
    color: #6b7280;
    font-size: 0.95rem;
    line-height: 1.6;
    margin: 0;
}

.report-arrow {
    margin-left: auto;
    font-size: 24px;
    color: #9ca3af;
    transition: all 0.3s ease;
}

.report-card:hover .report-arrow {
    color: #667eea;
    transform: translateX(5px);
}

@media (max-width: 768px) {
    .school-manager-main-content {
        left: 0;
        width: 100%;
    }
    
    .page-header {
        padding: 30px 20px;
    }
    
    .page-title {
        font-size: 2rem;
    }
    
    .reports-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="school-manager-main-content">
    <div class="main-content">
        
        <!-- Page Header -->
        <div class="page-header">
            <h1 class="page-title">User Reports</h1>
            <p class="page-subtitle">Access comprehensive user reports and analytics for <?php echo htmlspecialchars($company_info ? $company_info->name : 'your school'); ?></p>
        </div>
        
        <!-- Reports Grid -->
        <div class="reports-grid">
            
            <!-- User Login Reports -->
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/school_manager/user_login_report.php" class="report-card">
                <div class="report-card-header">
                    <div class="report-icon blue">
                        <i class="fa fa-sign-in-alt"></i>
                    </div>
                    <div style="flex: 1;">
                        <h3 class="report-title">User Login Reports</h3>
                    </div>
                    <i class="fa fa-arrow-right report-arrow"></i>
                </div>
                <p class="report-description">
                    View detailed login statistics, access patterns, and user activity across your school. Track when users last logged in, total login counts, and identify inactive accounts.
                </p>
            </a>
            
            <!-- Users Report -->
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/school_manager/users_report.php" class="report-card">
                <div class="report-card-header">
                    <div class="report-icon purple">
                        <i class="fa fa-users"></i>
                    </div>
                    <div style="flex: 1;">
                        <h3 class="report-title">Users Report</h3>
                    </div>
                    <i class="fa fa-arrow-right report-arrow"></i>
                </div>
                <p class="report-description">
                    Comprehensive overview of all users in your school. View user profiles, roles, status, and enrollment information. Export data for external analysis.
                </p>
            </a>
            
        </div>
        
    </div>
</div>

<?php
echo $OUTPUT->footer();
?>

