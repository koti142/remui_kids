<?php
/**
 * Teacher Management - School Manager
 * List and manage teachers assigned to the school
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT;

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
$PAGE->set_url('/theme/remui_kids/teacher_management.php');
$PAGE->set_title('Teacher Management');
$PAGE->set_heading('Teacher Management');

// Handle actions (delete, activate, deactivate)
if (isset($_GET['action']) && isset($_GET['teacher_id'])) {
    $action = $_GET['action'];
    $teacher_id = (int)$_GET['teacher_id'];
    
    // Verify the teacher belongs to this company
    if ($company_info) {
        $teacher_in_company = $DB->record_exists_sql(
            "SELECT 1 FROM {company_users} cu 
             WHERE cu.userid = ? AND cu.companyid = ?",
            [$teacher_id, $company_info->id]
        );
        
        if ($teacher_in_company) {
            switch ($action) {
                case 'delete':
                    // Soft delete - suspend the user
                    $user = $DB->get_record('user', ['id' => $teacher_id]);
                    if ($user) {
                        $user->suspended = 1;
                        $user->timemodified = time();
                        $DB->update_record('user', $user);
                        $message = "Teacher '" . fullname($user) . "' has been suspended.";
                        $type = \core\output\notification::NOTIFY_SUCCESS;
                    }
                    break;
                
                case 'permanent_delete':
                    // Permanent delete - remove from database
                    $user = $DB->get_record('user', ['id' => $teacher_id]);
                    if ($user && confirm_sesskey()) {
                        require_once($CFG->dirroot . '/user/lib.php');
                        
                        // Get full name before deletion
                        $fullname = fullname($user);
                        
                        // Use Moodle's user_delete_user function for proper deletion
                        // This handles all related records properly
                        if (user_delete_user($user)) {
                            $message = "Teacher '" . $fullname . "' has been permanently deleted.";
                            $type = \core\output\notification::NOTIFY_SUCCESS;
                        } else {
                            $message = "Error deleting teacher '" . $fullname . "'.";
                            $type = \core\output\notification::NOTIFY_ERROR;
                        }
                    }
                    break;
                    
                case 'activate':
                    $user = $DB->get_record('user', ['id' => $teacher_id]);
                    if ($user) {
                        $user->suspended = 0;
                        $user->timemodified = time();
                        $DB->update_record('user', $user);
                        $message = "Teacher '" . fullname($user) . "' has been activated.";
                        $type = \core\output\notification::NOTIFY_SUCCESS;
                    }
                    break;
            }
            
            if (isset($message)) {
                redirect(new moodle_url('/theme/remui_kids/teacher_management.php'), $message, null, $type);
            }
        }
    }
}

// ULTRA-STRICT TEACHER LOGIC - Only show teachers that actually belong to THIS specific school
$teachers = [];

if ($company_info) {
    error_log("Teacher Management: Starting with company ID: " . $company_info->id . " (Company: " . $company_info->name . ")");
    
    // STEP 1: Get ALL users in this company first (for debugging)
    $all_company_users = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, cu.managertype, cu.educator
         FROM {user} u
         INNER JOIN {company_users} cu ON u.id = cu.userid
         WHERE cu.companyid = ? AND u.deleted = 0",
        [$company_info->id]
    );
    
    error_log("ALL company users for company " . $company_info->id . ": " . count($all_company_users));
    foreach ($all_company_users as $user) {
        error_log("Company user: ID=" . $user->id . ", Name=" . $user->firstname . " " . $user->lastname . ", Manager=" . $user->managertype . ", Educator=" . $user->educator);
    }
    
    // STEP 2: ULTRA-STRICT APPROACH - Only get non-manager users with teacher roles
    $teachers = $DB->get_records_sql(
        "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
                u.phone1, u.city, u.country, u.suspended, u.lastaccess, u.timecreated,
                GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles,
                cu.managertype, cu.educator
         FROM {user} u
         INNER JOIN {company_users} cu ON u.id = cu.userid AND cu.companyid = ? AND cu.managertype = 0
         INNER JOIN {role_assignments} ra ON u.id = ra.userid
         INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname IN ('teacher', 'editingteacher', 'coursecreator')
         WHERE u.deleted = 0
         GROUP BY u.id, u.username, u.firstname, u.lastname, u.email, u.phone1, u.city, u.country, u.suspended, u.lastaccess, u.timecreated, cu.managertype, cu.educator
         ORDER BY u.firstname, u.lastname",
        [$company_info->id]
    );
    
    error_log("ULTRA-STRICT APPROACH: Found " . count($teachers) . " teachers for company ID: " . $company_info->id);
    
    // Log all teacher details for debugging
    foreach ($teachers as $teacher) {
        error_log("Teacher: ID=" . $teacher->id . ", Name=" . $teacher->firstname . " " . $teacher->lastname . ", Roles=" . $teacher->roles . ", Manager=" . $teacher->managertype . ", Educator=" . $teacher->educator);
    }
    
    // STEP 3: Additional verification - Check if we have the expected teachers
    $expected_teachers = ['david warner', 'Tim david'];
    foreach ($expected_teachers as $expected_name) {
        $found = false;
        foreach ($teachers as $teacher) {
            $full_name = strtolower($teacher->firstname . ' ' . $teacher->lastname);
            if (strpos($full_name, strtolower($expected_name)) !== false) {
                $found = true;
                error_log("Found expected teacher: " . $teacher->firstname . " " . $teacher->lastname . " (ID: " . $teacher->id . ")");
                break;
            }
        }
        if (!$found) {
            error_log("MISSING expected teacher: " . $expected_name);
        }
    }
    
    // STEP 4: Final verification - Ensure no managers are included
    $manager_count = 0;
    foreach ($teachers as $teacher) {
        if ($teacher->managertype == 1) {
            $manager_count++;
            error_log("ERROR: Found manager in teacher list: " . $teacher->firstname . " " . $teacher->lastname);
        }
    }
    
    if ($manager_count > 0) {
        error_log("CRITICAL ERROR: " . $manager_count . " managers found in teacher list!");
    }
}

// Get school logo URL
$school_logo_url = '';
try {
    // Try to get company logo from company table
    if ($company_info && !empty($company_info->logo)) {
        $school_logo_url = $company_info->logo;
    } else {
        // Fallback: try to get from company settings or use default
        $school_logo_url = $CFG->wwwroot . '/theme/remui_kids/pix/school-logo-default.svg';
    }
} catch (Exception $e) {
    error_log("Error getting school logo: " . $e->getMessage());
    $school_logo_url = $CFG->wwwroot . '/theme/remui_kids/pix/school-logo-default.svg';
}

// Prepare template data for the school manager sidebar
$sidebarcontext = [
    'config' => [
        'wwwroot' => $CFG->wwwroot
    ],
    'company_name' => $company_info ? $company_info->name : 'School Manager',
    'school_logo_url' => $school_logo_url,
    'user_info' => [
        'fullname' => fullname($USER),
        'firstname' => $USER->firstname,
        'lastname' => $USER->lastname
    ],
    'teachers_active' => true, // This page is for teacher management
    'dashboard_active' => false,
    'students_active' => false,
    'courses_active' => false,
    'enrollments_active' => false,
    'analytics_active' => false,
    'reports_active' => false,
    'course_reports_active' => false,
    'settings_active' => false,
    'help_active' => false
];

// Output the header first
echo $OUTPUT->header();

// Render the school manager sidebar using the correct Moodle method
try {
    echo $OUTPUT->render_from_template('theme_remui_kids/school_manager_sidebar', $sidebarcontext);
} catch (Exception $e) {
    // Fallback: show error message and basic sidebar
    echo "<div style='color: red; padding: 20px;'>Error loading sidebar: " . htmlspecialchars($e->getMessage()) . "</div>";
    echo "<div class='school-manager-sidebar' style='position: fixed; top: 0; left: 0; width: 280px; height: 100vh; background: #d4edda; z-index: 1000;'>";
    echo "<div style='padding: 20px; text-align: center;'>";
    echo "<h2 style='color: #2c3e50; margin: 0;'>" . htmlspecialchars($sidebarcontext['company_name']) . "</h2>";
    echo "<p style='color: #495057; margin: 10px 0;'>" . htmlspecialchars($sidebarcontext['user_info']['fullname']) . "</p>";
    echo "<div style='background: #007bff; color: white; padding: 5px 15px; border-radius: 15px; display: inline-block;'>School Manager</div>";
    echo "</div>";
    echo "<nav style='padding: 20px 0;'>";
    echo "<a href='{$CFG->wwwroot}/my/' style='display: block; padding: 15px 20px; color: #495057; text-decoration: none;'>School Admin Dashboard</a>";
    echo "<a href='{$CFG->wwwroot}/theme/remui_kids/teacher_management.php' style='display: block; padding: 15px 20px; color: #007cba; background: #e3f2fd; text-decoration: none; font-weight: 600;'>Teacher Management</a>";
    echo "</nav>";
    echo "</div>";
}

// Custom CSS for the teacher management layout
echo "<style>";
echo "
/* Import Google Fonts - Must be at the top */
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

/* Reset and base styles */
body {
    margin: 0;
    padding: 0;
    font-family: 'Inter', 'Segoe UI', 'Roboto', sans-serif;
    background-color: #f8f9fa;
    overflow-x: hidden;
}

/* School Manager Main Content Area with Sidebar */
.school-manager-main-content {
    position: fixed;
    top: 55px;
    left: 280px;
    width: calc(100vw - 280px);
    height: calc(100vh - 55px);
    background: linear-gradient(135deg, #f8f9ff 0%, #ffffff 100%);
    overflow-y: auto;
    z-index: 99;
    will-change: transform;
    backface-visibility: hidden;
    padding: 20px;
    box-sizing: border-box;
}

/* Main content positioning to work with the new sidebar template */
.main-content {
    padding: 0;
    min-height: 100vh;
    background: transparent;
}

/* Header */
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    margin-top: 25px;
    padding: 0 40px;
}

.page-title {
    font-size: 2rem;
    font-weight: 600;
    color: #1f2937;
    margin: 0;
}

.back-button {
    background: #6b7280;
    color: white;
    padding: 10px 20px;
    border: none;
    border-radius: 6px;
    text-decoration: none;
    font-weight: 500;
    transition: background-color 0.2s ease;
}

.back-button:hover {
    background: #4b5563;
    color: white;
    text-decoration: none;
}

/* Stats Cards - Dashboard Style */
.stats-section {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
    padding: 0 40px;
}

.stat-card {
    background: white;
    border-radius: 0.75rem;
    padding: 1.5rem;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    border: 1px solid #e9ecef;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    min-height: 140px;
    border-top: 4px solid transparent;
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.12);
}

.stat-card:nth-child(1) {
    border-top-color: #667eea; /* Purple for Total Teachers */
}

.stat-card:nth-child(2) {
    border-top-color: #43e97b; /* Green for Active Teachers */
}

.stat-card:nth-child(3) {
    border-top-color: #f093fb; /* Pink for Suspended Teachers */
}

.stat-content {
    flex: 1;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.stat-number {
    font-size: 2.25rem;
    font-weight: 700;
    color: #2c3e50;
    margin-bottom: 0.5rem;
    line-height: 1;
}

.stat-label {
    font-size: 0.75rem;
    color: #6c757d;
    margin-bottom: 0.75rem;
    font-weight: 600;
    letter-spacing: 0.5px;
    text-transform: uppercase;
}

.stat-trend {
    display: flex;
    align-items: center;
    gap: 0.25rem;
}

.stat-trend .trend-arrow {
    color: #28a745;
    font-size: 0.75rem;
    font-weight: 600;
}

.stat-trend .trend-text {
    color: #28a745;
    font-size: 0.75rem;
    font-weight: 600;
}

.stat-icon {
    position: absolute;
    top: 1rem;
    right: 1rem;
    width: 3rem;
    height: 3rem;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
    color: white;
    transition: all 0.3s ease;
}

.stat-card:nth-child(1) .stat-icon {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
}

.stat-card:nth-child(2) .stat-icon {
    background: linear-gradient(135deg, #43e97b 0%, #38d9a9 100%);
}

.stat-card:nth-child(3) .stat-icon {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
}

.stat-action {
    position: absolute;
    bottom: 1rem;
    right: 1rem;
    opacity: 0.6;
    transition: opacity 0.3s ease;
}

.stat-card:hover .stat-action {
    opacity: 1;
}

.stat-link {
    color: #6c757d;
    text-decoration: none;
    font-size: 1.25rem;
    transition: color 0.3s ease;
}

.stat-link:hover {
    color: #495057;
}

/* Teachers Table */
.teachers-container {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
    margin: 0 40px;
    overflow: hidden;
}

.teachers-header {
    background: #f8f9fa;
    padding: 20px 30px;
    border-bottom: 1px solid #e5e7eb;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.teachers-title {
    font-size: 1.25rem;
    font-weight: 600;
    color: #1f2937;
    margin: 0;
}

.add-teacher-btn {
    background: #3b82f6;
    color: white;
    padding: 10px 20px;
    border: none;
    border-radius: 6px;
    text-decoration: none;
    font-weight: 500;
    transition: background-color 0.2s ease;
}

.add-teacher-btn:hover {
    background: #2563eb;
    color: white;
    text-decoration: none;
}

/* Teacher Actions Container */
.teacher-actions {
    display: flex;
    gap: 12px;
    align-items: center;
}

.bulk-upload-teacher-btn {
    background: #10b981;
    color: white;
    padding: 10px 20px;
    border: none;
    border-radius: 6px;
    text-decoration: none;
    font-weight: 500;
    transition: background-color 0.2s ease;
    display: flex;
    align-items: center;
    gap: 8px;
}

.bulk-upload-teacher-btn:hover {
    background: #059669;
    color: white;
    text-decoration: none;
}

.bulk-upload-teacher-btn i {
    font-size: 14px;
}


/* Search Bar Styles */
.search-section {
    background: white;
    border-radius: 0.75rem;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    border: 1px solid #e9ecef;
}

.search-container {
    max-width: 100%;
}

.search-form {
    width: 100%;
}

.search-input-group {
    display: flex;
    gap: 0.75rem;
    align-items: center;
    flex-wrap: wrap;
}

.search-field-select {
    padding: 0.75rem 1rem;
    border: 1px solid #d1d5db;
    border-radius: 0.5rem;
    background: white;
    font-size: 0.9rem;
    color: #374151;
    min-width: 160px;
    transition: all 0.2s ease;
}

.search-field-select:focus {
    outline: none;
    border-color: #007bff;
    box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
}

.search-input {
    flex: 1;
    padding: 0.75rem 1rem;
    border: 1px solid #d1d5db;
    border-radius: 0.5rem;
    font-size: 0.9rem;
    color: #374151;
    min-width: 200px;
    transition: all 0.2s ease;
}

.search-input:focus {
    outline: none;
    border-color: #007bff;
    box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
}

.search-input::placeholder {
    color: #9ca3af;
}

.search-btn {
    padding: 0.75rem 1.5rem;
    background: linear-gradient(135deg, #007bff, #0056b3);
    color: white;
    border: none;
    border-radius: 0.5rem;
    font-size: 0.9rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    white-space: nowrap;
}

.search-btn:hover {
    background: linear-gradient(135deg, #0056b3, #004085);
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(0, 123, 255, 0.3);
}

.clear-search-btn {
    padding: 0.75rem 1rem;
    background: #6c757d;
    color: white;
    text-decoration: none;
    border-radius: 0.5rem;
    font-size: 0.9rem;
    font-weight: 600;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    white-space: nowrap;
}

.clear-search-btn:hover {
    background: #5a6268;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(108, 117, 125, 0.3);
    color: white;
    text-decoration: none;
}

.search-results-info {
    margin-top: 1rem;
    padding: 0.75rem 1rem;
    background: #e3f2fd;
    border-radius: 0.5rem;
    border-left: 4px solid #007bff;
}

.search-results-count {
    font-size: 0.9rem;
    color: #1976d2;
    font-weight: 500;
}

/* Live Search Enhancements */
.search-input:focus {
    border-color: #007bff !important;
    box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1) !important;
}

.search-input.searching {
    background-image: url('data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'20\' height=\'20\' viewBox=\'0 0 24 24\'%3E%3Cpath fill=\'%23999\' d=\'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z\'/%3E%3C/svg%3E');
    background-repeat: no-repeat;
    background-position: right 10px center;
    background-size: 16px 16px;
}

.teachers-table tr {
    transition: opacity 0.2s ease;
}

.teachers-table tr.hidden {
    display: none !important;
}

.search-results-info {
    transition: all 0.3s ease;
}

/* Responsive Search Bar */
@media (max-width: 768px) {
    .search-input-group {
        flex-direction: column;
        align-items: stretch;
    }
    
    .search-field-select,
    .search-input {
        min-width: auto;
        width: 100%;
    }
    
    .search-btn,
    .clear-search-btn {
        width: 100%;
        justify-content: center;
    }
}

/* Table Styles */
.teachers-table {
    width: 100%;
    border-collapse: collapse;
}

.teachers-table th {
    background: #f8f9fa;
    padding: 15px 20px;
    text-align: left;
    font-weight: 600;
    color: #374151;
    border-bottom: 1px solid #e5e7eb;
    font-size: 0.9rem;
}

.teachers-table td {
    padding: 15px 20px;
    border-bottom: 1px solid #f3f4f6;
    vertical-align: middle;
}

/* Card-like row visuals inspired by provided mock */
.teachers-table tbody tr {
    background: #fff;
}

.teachers-table tbody tr td {
    border-bottom: 0;
}

.teachers-table tbody tr + tr td {
    border-top: 1px solid #f0f2f5;
}

.user-cell {
    display: flex;
    align-items: center;
    gap: 12px;
}

.user-avatar {
    position: relative;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: #eef2ff;
    color: #4f46e5;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    transition: all 0.2s ease;
    overflow: hidden;
}

.user-avatar img {
    width: 100%;
    height: 100%;
    border-radius: 50%;
    object-fit: cover;
    position: absolute;
    top: 0;
    left: 0;
}

.status-dot {
    position: absolute;
    right: -2px;
    bottom: -2px;
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #22c55e; /* active */
    border: 2px solid #fff;
}

.user-meta {
    display: flex;
    flex-direction: column;
    line-height: 1.1;
}

.user-meta .primary {
    font-weight: 600;
    color: #111827;
}

.user-meta .secondary {
    font-size: 0.8rem;
    color: #6b7280;
}

.teachers-table tbody tr:hover {
    background: #f8fafc;
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    transition: all 0.2s ease;
}

.teachers-table tbody tr:hover .user-avatar {
    transform: scale(1.05);
    box-shadow: 0 2px 8px rgba(79, 70, 229, 0.2);
}

.teacher-name {
    font-weight: 600;
    color: #1f2937;
}

.teacher-email {
    color: #6b7280;
    font-size: 0.9rem;
}

.teacher-grade {
    background: #e0f2fe;
    color: #0369a1;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 0.8rem;
    font-weight: 500;
}

.status-badge {
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 0.8rem;
    font-weight: 500;
}

.status-active {
    background: #dcfce7;
    color: #166534;
}

.status-suspended {
    background: #fef2f2;
    color: #dc2626;
}

.action-buttons {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
    justify-content: flex-start;
}

.action-btn {
    padding: 6px 12px;
    border: none;
    border-radius: 4px;
    font-size: 0.8rem;
    font-weight: 500;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.2s ease;
}

.btn-view {
    background: #dbeafe;
    color: #1e40af;
    display: flex;
    align-items: center;
    gap: 4px;
}

.btn-view:hover {
    background: #bfdbfe;
    color: #1e3a8a;
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(30, 64, 175, 0.2);
}

.btn-edit {
    background: #f3f4f6;
    color: #374151;
    display: flex;
    align-items: center;
    gap: 4px;
}

.btn-edit:hover {
    background: #e5e7eb;
    color: #1f2937;
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.btn-suspend {
    background: #fef3c7;
    color: #d97706;
    display: flex;
    align-items: center;
    gap: 4px;
}

.btn-suspend:hover {
    background: #fde68a;
    color: #b45309;
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(217, 119, 6, 0.2);
}

.btn-delete {
    background: #fee2e2;
    color: #dc2626;
    display: flex;
    align-items: center;
    gap: 4px;
}

.btn-delete:hover {
    background: #fecaca;
    color: #b91c1c;
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(220, 38, 38, 0.2);
}

.btn-activate {
    background: #dcfce7;
    color: #166534;
    display: flex;
    align-items: center;
    gap: 4px;
}

.btn-activate:hover {
    background: #bbf7d0;
    color: #14532d;
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(22, 101, 52, 0.2);
}

.btn-delete {
    background: #fef2f2;
    color: #dc2626;
}

.btn-delete:hover {
    background: #fecaca;
    color: #b91c1c;
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(220, 38, 38, 0.2);
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #6b7280;
}

.empty-state-icon {
    font-size: 4rem;
    color: #d1d5db;
    margin-bottom: 20px;
}

.empty-state-title {
    font-size: 1.25rem;
    font-weight: 600;
    color: #374151;
    margin-bottom: 10px;
}

.empty-state-text {
    font-size: 1rem;
    color: #6b7280;
    margin-bottom: 20px;
}

/* Responsive Design */
@media (max-width: 768px) {
    .school-manager-main-content {
        position: relative;
        left: 0;
        width: 100vw;
        height: auto;
        min-height: 100vh;
    }
    
    .main-content {
        padding: 20px;
        min-height: 100vh;
    }
    
    .page-header {
        padding: 0 20px;
        flex-direction: column;
        gap: 15px;
        align-items: flex-start;
    }
    
    .stats-section {
        padding: 0 20px;
        grid-template-columns: 1fr;
    }
    
    .teachers-container {
        margin: 0 20px;
    }
    
    .teachers-header {
        padding: 15px 20px;
        flex-direction: column;
        gap: 15px;
        align-items: flex-start;
    }
    
    .teachers-table {
        font-size: 0.9rem;
    }
    
    .teachers-table th,
    .teachers-table td {
        padding: 10px 15px;
    }
    
    .action-buttons {
        flex-direction: column;
        gap: 5px;
    }
}
";
echo "</style>";

// Main content area
echo "<div class='school-manager-main-content'>";
echo "<div class='main-content'>";

// Page header
echo "<div class='page-header'>";
echo "<h1 class='page-title'>Teacher Management</h1>";
echo "<a href='{$CFG->wwwroot}/my/' class='back-button'>← Back to Dashboard</a>";
echo "</div>";

// Statistics cards
$total_teachers = count($teachers);
$active_teachers = count(array_filter($teachers, function($teacher) { return !$teacher->suspended; }));
$suspended_teachers = $total_teachers - $active_teachers;

// Enhanced debug output for troubleshooting
echo "<!-- DEBUG: Company ID: " . ($company_info ? $company_info->id : 'NULL') . " -->";
echo "<!-- DEBUG: Total teachers found: " . $total_teachers . " -->";
echo "<!-- DEBUG: Teacher IDs: " . implode(', ', array_column($teachers, 'id')) . " -->";
echo "<!-- DEBUG: Teacher names: " . implode(', ', array_map(function($t) { return $t->firstname . ' ' . $t->lastname; }, $teachers)) . " -->";

// Additional debug: Show all users in company_users for this company
if ($company_info) {
    $all_company_users_debug = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, cu.managertype, cu.educator
         FROM {user} u
         JOIN {company_users} cu ON u.id = cu.userid
         WHERE cu.companyid = ? AND u.deleted = 0",
        [$company_info->id]
    );
    echo "<!-- DEBUG: All company users: " . json_encode($all_company_users_debug) . " -->";
    
    // Check for specific teachers
    $target_teachers_debug = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname
         FROM {user} u
         WHERE (u.username LIKE '%david%' OR u.username LIKE '%tim%' OR CONCAT(u.firstname, ' ', u.lastname) LIKE '%david%' OR CONCAT(u.firstname, ' ', u.lastname) LIKE '%tim%') AND u.deleted = 0",
        []
    );
    echo "<!-- DEBUG: Target teachers found: " . json_encode($target_teachers_debug) . " -->";
    
    // Check if target teachers have company association
    foreach ($target_teachers_debug as $target) {
        $company_association = $DB->get_record('company_users', ['userid' => $target->id]);
        echo "<!-- DEBUG: Teacher " . $target->id . " (" . $target->firstname . " " . $target->lastname . ") company association: " . ($company_association ? "YES (company " . $company_association->companyid . ")" : "NO") . " -->";
    }
}

echo "<div class='stats-section'>";
echo "<div class='stat-card'>";
echo "<div class='stat-content'>";
echo "<div class='stat-number'>" . $total_teachers . "</div>";
echo "<div class='stat-label'>TOTAL TEACHERS</div>";
echo "<div class='stat-trend'>";
echo "<span class='trend-arrow'>↑</span>";
echo "<span class='trend-text'>Active</span>";
echo "</div>";
echo "</div>";
echo "<div class='stat-icon'>";
echo "<i class='fa fa-chalkboard-teacher'></i>";
echo "</div>";
echo "<div class='stat-action'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/teacher_management.php' class='stat-link'>";
echo "<i class='fa fa-arrow-right'></i>";
echo "</a>";
echo "</div>";
echo "</div>";
echo "<div class='stat-card'>";
echo "<div class='stat-content'>";
echo "<div class='stat-number'>" . $active_teachers . "</div>";
echo "<div class='stat-label'>ACTIVE TEACHERS</div>";
echo "<div class='stat-trend'>";
echo "<span class='trend-arrow'>↑</span>";
echo "<span class='trend-text'>Active</span>";
echo "</div>";
echo "</div>";
echo "<div class='stat-icon'>";
echo "<i class='fa fa-user-check'></i>";
echo "</div>";
echo "<div class='stat-action'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/teacher_management.php' class='stat-link'>";
echo "<i class='fa fa-arrow-right'></i>";
echo "</a>";
echo "</div>";
echo "</div>";
echo "<div class='stat-card'>";
echo "<div class='stat-content'>";
echo "<div class='stat-number'>" . $suspended_teachers . "</div>";
echo "<div class='stat-label'>SUSPENDED TEACHERS</div>";
echo "<div class='stat-trend'>";
echo "<span class='trend-arrow'>↓</span>";
echo "<span class='trend-text'>Inactive</span>";
echo "</div>";
echo "</div>";
echo "<div class='stat-icon'>";
echo "<i class='fa fa-user-times'></i>";
echo "</div>";
echo "<div class='stat-action'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/teacher_management.php' class='stat-link'>";
echo "<i class='fa fa-arrow-right'></i>";
echo "</a>";
echo "</div>";
echo "</div>";
echo "</div>";

// Teachers table
echo "<div class='teachers-container'>";
echo "<div class='teachers-header'>";
echo "<h2 class='teachers-title'>Teachers List</h2>";
echo "<div class='teacher-actions'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/teacher_bulk_upload.php' class='bulk-upload-teacher-btn'>";
echo "<i class='fa fa-upload'></i> Bulk Upload Teacher";
echo "</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/add_teacher.php' class='add-teacher-btn'>+ Add New Teacher</a>";
echo "</div>";
echo "</div>";

// Add search functionality
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$search_field = isset($_GET['search_field']) ? $_GET['search_field'] : 'all';

// Filter teachers based on search if provided
if (!empty($search_query)) {
    $filtered_teachers = [];
    $search_lower = strtolower($search_query);
    
    foreach ($teachers as $teacher) {
        $match = false;
        $relevance_score = 0;
        
        switch ($search_field) {
            case 'name':
                $full_name = strtolower($teacher->firstname . ' ' . $teacher->lastname);
                $first_name = strtolower($teacher->firstname);
                $last_name = strtolower($teacher->lastname);
                
                if ($full_name === $search_lower) {
                    $match = true;
                    $relevance_score = 100; // Exact match
                } elseif ($first_name === $search_lower || $last_name === $search_lower) {
                    $match = true;
                    $relevance_score = 90; // Exact first or last name match
                } elseif (strpos($full_name, $search_lower) === 0) {
                    $match = true;
                    $relevance_score = 80; // Starts with search term
                } elseif (strpos($first_name, $search_lower) === 0 || strpos($last_name, $search_lower) === 0) {
                    $match = true;
                    $relevance_score = 70; // First or last name starts with search term
                } elseif (strpos($full_name, $search_lower) !== false) {
                    $match = true;
                    $relevance_score = 60; // Contains search term
                }
                break;
                
            case 'email':
                $email_lower = strtolower($teacher->email);
                if ($email_lower === $search_lower) {
                    $match = true;
                    $relevance_score = 100; // Exact match
                } elseif (strpos($email_lower, $search_lower) === 0) {
                    $match = true;
                    $relevance_score = 80; // Starts with search term
                } elseif (strpos($email_lower, $search_lower) !== false) {
                    $match = true;
                    $relevance_score = 60; // Contains search term
                }
                break;
                
            case 'phone':
                $phone = strtolower($teacher->phone1);
                if ($phone === $search_lower) {
                    $match = true;
                    $relevance_score = 100; // Exact match
                } elseif (strpos($phone, $search_lower) !== false) {
                    $match = true;
                    $relevance_score = 60; // Contains search term
                }
                break;
                
            case 'role':
                $role_lower = strtolower($teacher->roles ?: '');
                if ($role_lower === $search_lower) {
                    $match = true;
                    $relevance_score = 100; // Exact match
                } elseif (strpos($role_lower, $search_lower) !== false) {
                    $match = true;
                    $relevance_score = 60; // Contains search term
                }
                break;
                
            case 'username':
                $username_lower = strtolower($teacher->username);
                if ($username_lower === $search_lower) {
                    $match = true;
                    $relevance_score = 100; // Exact match
                } elseif (strpos($username_lower, $search_lower) === 0) {
                    $match = true;
                    $relevance_score = 80; // Starts with search term
                } elseif (strpos($username_lower, $search_lower) !== false) {
                    $match = true;
                    $relevance_score = 60; // Contains search term
                }
                break;
                
            case 'all':
            default:
                $full_name = strtolower($teacher->firstname . ' ' . $teacher->lastname);
                $first_name = strtolower($teacher->firstname);
                $last_name = strtolower($teacher->lastname);
                $email_lower = strtolower($teacher->email);
                $username_lower = strtolower($teacher->username);
                $phone = strtolower($teacher->phone1);
                $role_lower = strtolower($teacher->roles ?: '');
                
                // Check for exact matches first
                if ($full_name === $search_lower) {
                    $match = true;
                    $relevance_score = 100;
                } elseif ($first_name === $search_lower || $last_name === $search_lower) {
                    $match = true;
                    $relevance_score = 95;
                } elseif ($email_lower === $search_lower || $username_lower === $search_lower) {
                    $match = true;
                    $relevance_score = 90;
                }
                // Check for starts with matches
                elseif (strpos($full_name, $search_lower) === 0) {
                    $match = true;
                    $relevance_score = 85;
                } elseif (strpos($first_name, $search_lower) === 0 || strpos($last_name, $search_lower) === 0) {
                    $match = true;
                    $relevance_score = 80;
                } elseif (strpos($email_lower, $search_lower) === 0 || strpos($username_lower, $search_lower) === 0) {
                    $match = true;
                    $relevance_score = 75;
                }
                // Check for contains matches
                elseif (strpos($full_name, $search_lower) !== false) {
                    $match = true;
                    $relevance_score = 70;
                } elseif (strpos($first_name, $search_lower) !== false || strpos($last_name, $search_lower) !== false) {
                    $match = true;
                    $relevance_score = 65;
                } elseif (strpos($email_lower, $search_lower) !== false || strpos($username_lower, $search_lower) !== false) {
                    $match = true;
                    $relevance_score = 60;
                } elseif (strpos($phone, $search_lower) !== false || strpos($role_lower, $search_lower) !== false) {
                    $match = true;
                    $relevance_score = 50;
                }
                break;
        }
        
        if ($match) {
            // Add relevance score to teacher object for sorting
            $teacher->relevance_score = $relevance_score;
            $filtered_teachers[] = $teacher;
        }
    }
    
    // Sort by relevance score (highest first), then by name
    usort($filtered_teachers, function($a, $b) {
        if ($a->relevance_score == $b->relevance_score) {
            // If same relevance, sort by name
            return strcasecmp($a->firstname . ' ' . $a->lastname, $b->firstname . ' ' . $b->lastname);
        }
        return $b->relevance_score - $a->relevance_score;
    });
    
    $teachers = $filtered_teachers;
}

// Search Bar
echo "<div class='search-section'>";
echo "<div class='search-container'>";
echo "<form method='GET' class='search-form'>";
echo "<div class='search-input-group'>";
echo "<select name='search_field' id='search-field-select' class='search-field-select'>";
echo "<option value='all'" . ($search_field === 'all' ? ' selected' : '') . ">Search All Fields</option>";
echo "<option value='name'" . ($search_field === 'name' ? ' selected' : '') . ">Name</option>";
echo "<option value='email'" . ($search_field === 'email' ? ' selected' : '') . ">Email</option>";
echo "<option value='phone'" . ($search_field === 'phone' ? ' selected' : '') . ">Phone</option>";
echo "<option value='role'" . ($search_field === 'role' ? ' selected' : '') . ">Role</option>";
echo "<option value='username'" . ($search_field === 'username' ? ' selected' : '') . ">Username</option>";
echo "</select>";
echo "<input type='text' name='search' id='search-input' placeholder='Enter search term...' value='" . htmlspecialchars($search_query) . "' class='search-input'>";
echo "<button type='submit' class='search-btn'>";
echo "<i class='fa fa-search'></i> Search";
echo "</button>";
if (!empty($search_query)) {
    echo "<a href='{$CFG->wwwroot}/theme/remui_kids/teacher_management.php' class='clear-search-btn'>";
    echo "<i class='fa fa-times'></i> Clear";
    echo "</a>";
}
echo "</div>";
echo "</form>";
echo "</div>";

// Search results info
if (!empty($search_query)) {
    $total_teachers_count = count($teachers);
    echo "<div class='search-results-info'>";
    echo "<span class='search-results-count'>Found {$total_teachers_count} teacher(s) matching '{$search_query}'</span>";
    echo "</div>";
}

echo "</div>";

if (empty($teachers)) {
    echo "<div class='empty-state'>";
    echo "<div class='empty-state-icon'>👨‍🏫</div>";
    echo "<div class='empty-state-title'>No Teachers Found</div>";
    echo "<div class='empty-state-text'>There are no teachers assigned to your school yet.</div>";
    echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/add_teacher.php' class='add-teacher-btn'>Add Your First Teacher</a>";
    echo "</div>";
} else {
    echo "<table class='teachers-table' id='teachers-table'>";
    echo "<thead>";
    echo "<tr>";
    echo "<th>Teacher</th>";
    echo "<th>Email</th>";
    echo "<th>Phone</th>";
    echo "<th>Role</th>";
    echo "<th>Status</th>";
    echo "<th>Last Access</th>";
    echo "<th>Actions</th>";
    echo "</tr>";
    echo "</thead>";
    echo "<tbody>";
    
    foreach ($teachers as $teacher) {
        $status_class = $teacher->suspended ? 'status-suspended' : 'status-active';
        $status_text = $teacher->suspended ? 'Suspended' : 'Active';
        
        $last_access = $teacher->lastaccess ? date('M j, Y', $teacher->lastaccess) : 'Never';
        
        echo "<tr data-name='" . htmlspecialchars(strtolower($teacher->firstname . ' ' . $teacher->lastname)) . "' data-email='" . htmlspecialchars(strtolower($teacher->email)) . "' data-phone='" . htmlspecialchars(strtolower($teacher->phone1 ?: '')) . "' data-role='" . htmlspecialchars(strtolower($teacher->roles ?: '')) . "' data-username='" . htmlspecialchars(strtolower($teacher->username)) . "'>";
        
        // Get teacher profile image using Moodle's user_picture class
        $teacher_user = $DB->get_record('user', ['id' => $teacher->id]);
        
        // Check if teacher has a profile picture
        $has_profile_picture = false;
        $profile_image_url = '';
        
        if ($teacher_user && $teacher_user->picture > 0) {
            // Verify the file actually exists in file storage
            $user_context = context_user::instance($teacher_user->id);
            $fs = get_file_storage();
            
            // Log checking process
            error_log("🔍 Checking profile image for teacher: " . fullname($teacher_user) . " (ID: " . $teacher_user->id . ", picture field: " . $teacher_user->picture . ")");
            
            // Check if file exists in 'icon' area (where Moodle stores profile pics)
            $files = $fs->get_area_files($user_context->id, 'user', 'icon', 0, 'filename', false);
            
            error_log("   Found " . count($files) . " files in icon area");
            
            if (!empty($files)) {
                // File exists, safe to generate URL
                try {
                    $user_picture = new user_picture($teacher_user);
                    $user_picture->size = 1; // f1 = full size
                    $profile_image_url = $user_picture->get_url($PAGE)->out();
                    $has_profile_picture = true;
                    error_log("   ✅ Image URL generated: " . $profile_image_url);
                } catch (Exception $e) {
                    error_log("   ❌ Error generating teacher profile image URL for user ID " . $teacher_user->id . ": " . $e->getMessage());
                }
            } else {
                // Picture field is set but file doesn't exist - reset the field
                error_log("   ⚠️ No file found! Resetting picture field to 0");
                $teacher_user->picture = 0;
                $teacher_user->timemodified = time();
                $DB->update_record('user', $teacher_user);
                error_log("   ✅ Picture field reset successfully");
            }
        }
        
        // Fallback initials if no profile image
        $initials = strtoupper(substr($teacher->firstname, 0, 1) . substr($teacher->lastname, 0, 1));
        
        echo "<td>";
        echo "<div class='user-cell'>";
        echo "  <div class='user-avatar'>";
        
        if ($has_profile_picture && !empty($profile_image_url)) {
            echo "    <img src='" . htmlspecialchars($profile_image_url) . "' alt='" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "' onerror='this.onerror=null; this.style.display=\"none\"; this.nextElementSibling.style.display=\"flex\";' style='width: 100%; height: 100%; border-radius: 50%; object-fit: cover;'>";
            echo "    <span style='display: none;'>" . htmlspecialchars($initials) . "</span>";
        } else {
            echo "    <span style='display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;'>" . htmlspecialchars($initials) . "</span>";
        }
        
        // Additional safety: Add a data attribute to help debug
        if ($teacher_user) {
            echo "<!-- Teacher ID: " . $teacher_user->id . ", Picture field: " . $teacher_user->picture . " -->";
        }
        
        echo (!$teacher->suspended ? "<span class='status-dot'></span>" : "") . "</div>";
        echo "  <div class='user-meta'>";
        echo "    <span class='primary'>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</span>";
        echo "    <span class='secondary'>@" . htmlspecialchars($teacher->username) . "</span>";
        echo "  </div>";
        echo "</div>";
        echo "</td>";
        echo "<td class='teacher-email'>" . htmlspecialchars($teacher->email) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->phone1 ?: '-') . "</td>";
        echo "<td>";
        $role_label = 'teacher';
        if (!empty($teacher->roles)) {
            $roleparts = explode(',', strtolower($teacher->roles));
            $role_label = str_replace('_', ' ', trim($roleparts[0]));
        }
        echo "<span class='teacher-grade'>" . htmlspecialchars(ucwords($role_label)) . "</span>";
        echo "</td>";
        echo "<td><span class='status-badge $status_class'>$status_text</span></td>";
        echo "<td>" . $last_access . "</td>";
        echo "<td>";
        echo "<div class='action-buttons'>";
        
        // View button
        echo "<a href='{$CFG->wwwroot}/theme/remui_kids/teacher_profile.php?id=" . $teacher->id . "' class='action-btn btn-view' title='View Teacher Profile'>";
        echo "<i class='fa fa-eye'></i> View";
        echo "</a>";
        
        // Edit button
        echo "<a href='{$CFG->wwwroot}/user/edit.php?id=" . $teacher->id . "' class='action-btn btn-edit' title='Edit Teacher'>";
        echo "<i class='fa fa-edit'></i> Edit";
        echo "</a>";
        
        // Delete button (Permanent deletion)
        echo "<a href='?action=permanent_delete&teacher_id=" . $teacher->id . "&sesskey=" . sesskey() . "' class='action-btn btn-delete' title='Delete Teacher Permanently' onclick='return confirm(\"⚠️ WARNING: This will permanently delete the teacher and all their data from the database.\\n\\nThis action cannot be undone!\\n\\nAre you absolutely sure you want to delete " . addslashes(fullname($teacher)) . "?\")'>";
        echo "<i class='fa fa-trash'></i> Delete";
        echo "</a>";
        
        // Suspend/Activate button
        if ($teacher->suspended) {
            echo "<a href='?action=activate&teacher_id=" . $teacher->id . "' class='action-btn btn-activate' title='Activate Teacher' onclick='return confirm(\"Are you sure you want to activate this teacher?\")'>";
            echo "<i class='fa fa-check'></i> Activate";
            echo "</a>";
        } else {
            echo "<a href='?action=delete&teacher_id=" . $teacher->id . "' class='action-btn btn-suspend' title='Suspend Teacher' onclick='return confirm(\"Are you sure you want to suspend this teacher?\")'>";
            echo "<i class='fa fa-ban'></i> Suspend";
            echo "</a>";
        }
        
        echo "</div>";
        echo "</td>";
        echo "</tr>";
    }
    
    echo "</tbody>";
    echo "</table>";
}

echo "</div>"; // End teachers-container

echo "</div>"; // End main content
echo "</div>"; // End school-manager-main-content

// Add pagination JavaScript
echo "<script>
// Pagination variables
let currentPage = 1;
const perPage = 10;
let totalPages = 1;
let allRows = [];

// Initialize pagination immediately (IIFE)
(function initPaginationNow() {
    const teachersTable = document.getElementById('teachers_table');
    if (!teachersTable) return;
    
    const tbody = teachersTable.querySelector('tbody');
    allRows = Array.from(tbody.querySelectorAll('tr'));
    totalPages = Math.ceil(allRows.length / perPage);
    
    if (totalPages > 1) {
        // Immediately hide rows beyond first page
        allRows.forEach((row, index) => {
            if (index >= perPage) {
                row.style.display = 'none';
            }
        });
        
        renderPaginationNumbers();
    }
})();

function showPage(page) {
    currentPage = page;
    
    // Hide all rows first
    allRows.forEach((row, index) => {
        const startIndex = (page - 1) * perPage;
        const endIndex = startIndex + perPage;
        
        if (index >= startIndex && index < endIndex) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
    
    // Update pagination info
    const startNum = ((page - 1) * perPage) + 1;
    const endNum = Math.min(page * perPage, allRows.length);
    const startEl = document.getElementById('current_start');
    const endEl = document.getElementById('current_end');
    
    if (startEl) startEl.textContent = startNum;
    if (endEl) endEl.textContent = endNum;
    
    // Update buttons
    const prevBtn = document.getElementById('prev_page');
    const nextBtn = document.getElementById('next_page');
    
    if (prevBtn) prevBtn.disabled = (page === 1);
    if (nextBtn) nextBtn.disabled = (page === totalPages);
    
    // Update page numbers
    renderPaginationNumbers();
    
    // Scroll to top of table
    const teachersTable = document.getElementById('teachers_table');
    if (teachersTable) {
        teachersTable.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function renderPaginationNumbers() {
    const container = document.getElementById('pagination_numbers');
    if (!container) return;
    
    container.innerHTML = '';
    
    // Show max 5 page numbers
    let startPage = Math.max(1, currentPage - 2);
    let endPage = Math.min(totalPages, startPage + 4);
    
    if (endPage - startPage < 4) {
        startPage = Math.max(1, endPage - 4);
    }
    
    for (let i = startPage; i <= endPage; i++) {
        const pageBtn = document.createElement('button');
        pageBtn.className = 'pagination-number' + (i === currentPage ? ' active' : '');
        pageBtn.textContent = i;
        pageBtn.onclick = () => showPage(i);
        container.appendChild(pageBtn);
    }
}

function changePage(direction) {
    const newPage = currentPage + direction;
    if (newPage >= 1 && newPage <= totalPages) {
        showPage(newPage);
    }
}
</script>";

echo $OUTPUT->footer();
?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('search-input');
    const searchFieldSelect = document.getElementById('search-field-select');
    const teachersTable = document.getElementById('teachers-table');
    const searchResultsInfo = document.querySelector('.search-results-info');
    
    if (!searchInput || !teachersTable) {
        console.log('Search elements not found');
        return;
    }
    
    // Function to perform live search
    function performLiveSearch() {
        const searchTerm = searchInput.value.toLowerCase().trim();
        const searchField = searchFieldSelect.value;
        const tableRows = teachersTable.querySelectorAll('tbody tr');
        let visibleCount = 0;
        
        tableRows.forEach(function(row) {
            let match = false;
            
            if (searchTerm === '') {
                // Show all rows if search is empty
                match = true;
            } else {
                // Get data attributes from the row
                const name = row.getAttribute('data-name') || '';
                const email = row.getAttribute('data-email') || '';
                const phone = row.getAttribute('data-phone') || '';
                const grade = row.getAttribute('data-grade') || '';
                const username = row.getAttribute('data-username') || '';
                
                // Check match based on selected field
                switch (searchField) {
                    case 'name':
                        match = name.includes(searchTerm);
                        break;
                    case 'email':
                        match = email.includes(searchTerm);
                        break;
                    case 'phone':
                        match = phone.includes(searchTerm);
                        break;
                    case 'grade':
                        match = grade.includes(searchTerm);
                        break;
                    case 'username':
                        match = username.includes(searchTerm);
                        break;
                    case 'all':
                    default:
                        match = name.includes(searchTerm) || 
                               email.includes(searchTerm) || 
                               phone.includes(searchTerm) || 
                               grade.includes(searchTerm) || 
                               username.includes(searchTerm);
                        break;
                }
            }
            
            // Show/hide row based on match
            if (match) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });
        
        // Update search results info
        updateSearchResultsInfo(searchTerm, visibleCount, tableRows.length);
        
        // Sort visible rows by relevance if there's a search term
        if (searchTerm !== '') {
            sortRowsByRelevance(searchTerm, searchField);
        }
    }
    
    // Function to sort rows by relevance
    function sortRowsByRelevance(searchTerm, searchField) {
        const tbody = teachersTable.querySelector('tbody');
        const visibleRows = Array.from(tbody.querySelectorAll('tr')).filter(row => row.style.display !== 'none');
        
        visibleRows.sort(function(a, b) {
            const aScore = calculateRelevanceScore(a, searchTerm, searchField);
            const bScore = calculateRelevanceScore(b, searchTerm, searchField);
            
            if (aScore === bScore) {
                // If same relevance, sort by name
                const aName = a.getAttribute('data-name') || '';
                const bName = b.getAttribute('data-name') || '';
                return aName.localeCompare(bName);
            }
            
            return bScore - aScore; // Higher score first
        });
        
        // Re-append sorted rows
        visibleRows.forEach(function(row) {
            tbody.appendChild(row);
        });
    }
    
    // Function to calculate relevance score
    function calculateRelevanceScore(row, searchTerm, searchField) {
        const name = row.getAttribute('data-name') || '';
        const email = row.getAttribute('data-email') || '';
        const phone = row.getAttribute('data-phone') || '';
        const grade = row.getAttribute('data-grade') || '';
        const username = row.getAttribute('data-username') || '';
        
        let score = 0;
        
        switch (searchField) {
            case 'name':
                if (name === searchTerm) score = 100;
                else if (name.startsWith(searchTerm)) score = 80;
                else if (name.includes(searchTerm)) score = 60;
                break;
            case 'email':
                if (email === searchTerm) score = 100;
                else if (email.startsWith(searchTerm)) score = 80;
                else if (email.includes(searchTerm)) score = 60;
                break;
            case 'phone':
                if (phone === searchTerm) score = 100;
                else if (phone.includes(searchTerm)) score = 60;
                break;
            case 'grade':
                if (grade === searchTerm) score = 100;
                else if (grade.includes(searchTerm)) score = 60;
                break;
            case 'username':
                if (username === searchTerm) score = 100;
                else if (username.startsWith(searchTerm)) score = 80;
                else if (username.includes(searchTerm)) score = 60;
                break;
            case 'all':
            default:
                // Check all fields and give highest score
                if (name === searchTerm) score = 100;
                else if (name.startsWith(searchTerm)) score = 85;
                else if (email === searchTerm || username === searchTerm) score = 90;
                else if (email.startsWith(searchTerm) || username.startsWith(searchTerm)) score = 75;
                else if (name.includes(searchTerm)) score = 70;
                else if (email.includes(searchTerm) || username.includes(searchTerm)) score = 60;
                else if (phone.includes(searchTerm) || grade.includes(searchTerm)) score = 50;
                break;
        }
        
        return score;
    }
    
    // Function to update search results info
    function updateSearchResultsInfo(searchTerm, visibleCount, totalCount) {
        if (searchResultsInfo) {
            if (searchTerm === '') {
                searchResultsInfo.style.display = 'none';
            } else {
                searchResultsInfo.style.display = 'block';
                const countElement = searchResultsInfo.querySelector('.search-results-count');
                if (countElement) {
                    countElement.textContent = `Found ${visibleCount} teacher(s) matching '${searchTerm}'`;
                }
            }
        }
    }
    
    // Add event listeners
    searchInput.addEventListener('input', function() {
        // Add a small delay to prevent too many searches while typing
        clearTimeout(this.searchTimeout);
        this.searchTimeout = setTimeout(performLiveSearch, 300);
    });
    
    searchFieldSelect.addEventListener('change', function() {
        // Re-search when field selection changes
        performLiveSearch();
    });
    
    // Add visual feedback for live search
    searchInput.addEventListener('input', function() {
        if (this.value.trim() !== '') {
            this.style.borderColor = '#007bff';
            this.style.boxShadow = '0 0 0 3px rgba(0, 123, 255, 0.1)';
        } else {
            this.style.borderColor = '#d1d5db';
            this.style.boxShadow = 'none';
        }
    });
    
    // Add loading indicator
    let searchTimeout;
    searchInput.addEventListener('input', function() {
        // Show loading state
        this.style.backgroundImage = 'url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'20\' height=\'20\' viewBox=\'0 0 24 24\'%3E%3Cpath fill=\'%23999\' d=\'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z\'/%3E%3C/svg%3E")';
        this.style.backgroundRepeat = 'no-repeat';
        this.style.backgroundPosition = 'right 10px center';
        this.style.backgroundSize = '16px 16px';
        
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(() => {
            this.style.backgroundImage = 'none';
        }, 300);
    });
    
    // Initial search to handle any existing search terms
    performLiveSearch();
    
    console.log('Live search functionality initialized');
});
</script>