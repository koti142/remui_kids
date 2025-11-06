<?php
require_once('../../config.php');
require_once($CFG->libdir . '/adminlib.php');

// Ensure user is logged in
require_login();

// Get current user and company information
$user = $USER;
$company_id = null;
$company_info = null;

// Get company information for the current user
try {
    $company_info = $DB->get_record_sql(
        "SELECT c.*, cu.managertype 
         FROM {company} c 
         JOIN {company_users} cu ON c.id = cu.companyid 
         WHERE cu.userid = ? AND cu.managertype = 1",
        [$user->id]
    );
    
    if ($company_info) {
        $company_id = $company_info->id;
    }
} catch (Exception $e) {
    error_log("Error getting company info: " . $e->getMessage());
}

// Redirect if not a school manager
if (!$company_info) {
    redirect(new moodle_url('/my/'), 'Access denied. You must be a school manager to access this page.', null, \core\output\notification::NOTIFY_ERROR);
}

// Handle delete action
if (isset($_GET['action']) && isset($_GET['student_id'])) {
    $action = $_GET['action'];
    $student_id = (int)$_GET['student_id'];
    
    // Verify the student belongs to this company
    if ($company_info) {
        $student_in_company = $DB->record_exists_sql(
            "SELECT 1 FROM {company_users} cu 
             WHERE cu.userid = ? AND cu.companyid = ?",
            [$student_id, $company_info->id]
        );
        
        if ($student_in_company && $action === 'permanent_delete') {
            // Permanent delete - remove from database
            $user = $DB->get_record('user', ['id' => $student_id]);
            if ($user && confirm_sesskey()) {
                require_once($CFG->dirroot . '/user/lib.php');
                
                // Get full name before deletion
                $fullname = fullname($user);
                
                // Use Moodle's user_delete_user function for proper deletion
                if (user_delete_user($user)) {
                    $message = "Student '" . $fullname . "' has been permanently deleted.";
                    $type = \core\output\notification::NOTIFY_SUCCESS;
                } else {
                    $message = "Error deleting student '" . $fullname . "'.";
                    $type = \core\output\notification::NOTIFY_ERROR;
                }
                
                redirect(new moodle_url('/theme/remui_kids/student_management.php'), $message, null, $type);
            }
        }
    }
}

// Get search parameters
$search_query = optional_param('search', '', PARAM_TEXT);
$search_field = optional_param('search_field', 'all', PARAM_TEXT);

// Get students for this company (ONLY users with 'student' role)
$students = [];
try {
    // First try the IOMAD approach (company_users table exists)
    if ($DB->get_manager()->table_exists('company_users')) {
        // Primary query: Students in company_users with student role
        $students = $DB->get_records_sql(
            "SELECT u.id,
                    u.firstname,
                    u.lastname,
                    u.email,
                    u.phone1,
                    u.username,
                    u.suspended,
                    u.lastaccess,
                    cu.educator,
                    GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles,
                    uifd.data AS grade_level
               FROM {user} u
               INNER JOIN {company_users} cu ON cu.userid = u.id AND cu.companyid = ?
               INNER JOIN {role_assignments} ra ON ra.userid = u.id
               INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'student'
               LEFT JOIN {user_info_data} uifd ON uifd.userid = u.id
               LEFT JOIN {user_info_field} uiff ON uiff.id = uifd.fieldid AND uiff.shortname = 'gradelevel'
              WHERE u.deleted = 0
            GROUP BY u.id, u.firstname, u.lastname, u.email, u.phone1, u.username, u.suspended, u.lastaccess, cu.educator, uifd.data",
            [$company_id]
        );
        error_log("Found " . count($students) . " students using IOMAD approach for company ID: " . $company_id);
        
        // If no students found, try alternative approach: Students in company_users (any role)
        if (empty($students)) {
            error_log("No students found with student role, trying alternative query...");
            $alternative_students = $DB->get_records_sql(
                "SELECT u.id,
                        u.firstname,
                        u.lastname,
                        u.email,
                        u.phone1,
                        u.username,
                        u.suspended,
                        u.lastaccess,
                        cu.educator,
                        'student' as roles,
                        uifd.data AS grade_level
                   FROM {user} u
                   INNER JOIN {company_users} cu ON cu.userid = u.id AND cu.companyid = ?
                   LEFT JOIN {user_info_data} uifd ON uifd.userid = u.id
                   LEFT JOIN {user_info_field} uiff ON uiff.id = uifd.fieldid AND uiff.shortname = 'gradelevel'
                  WHERE u.deleted = 0 AND cu.educator = 0
                GROUP BY u.id, u.firstname, u.lastname, u.email, u.phone1, u.username, u.suspended, u.lastaccess, cu.educator, uifd.data",
                [$company_id]
            );
            
            if (!empty($alternative_students)) {
                error_log("Found " . count($alternative_students) . " students using alternative approach (company_users only)");
                
                // Assign student role to users who don't have it
                foreach ($alternative_students as $alt_student) {
                    $student_role = $DB->get_record('role', ['shortname' => 'student']);
                    if ($student_role) {
                        $has_student_role = $DB->record_exists('role_assignments', [
                            'userid' => $alt_student->id,
                            'roleid' => $student_role->id,
                            'contextid' => context_system::instance()->id
                        ]);
                        
                        if (!$has_student_role) {
                            try {
                                role_assign($student_role->id, $alt_student->id, context_system::instance()->id);
                                error_log("Assigned student role to user ID: " . $alt_student->id);
                            } catch (Exception $role_error) {
                                error_log("Error assigning student role to user " . $alt_student->id . ": " . $role_error->getMessage());
                            }
                        }
                    }
                }
                
                // Retry the primary query
                $students = $DB->get_records_sql(
                    "SELECT u.id,
                            u.firstname,
                            u.lastname,
                            u.email,
                            u.phone1,
                            u.username,
                            u.suspended,
                            u.lastaccess,
                            cu.educator,
                            GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles,
                            uifd.data AS grade_level
                       FROM {user} u
                       INNER JOIN {company_users} cu ON cu.userid = u.id AND cu.companyid = ?
                       INNER JOIN {role_assignments} ra ON ra.userid = u.id
                       INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'student'
                       LEFT JOIN {user_info_data} uifd ON uifd.userid = u.id
                       LEFT JOIN {user_info_field} uiff ON uiff.id = uifd.fieldid AND uiff.shortname = 'gradelevel'
                      WHERE u.deleted = 0
                    GROUP BY u.id, u.firstname, u.lastname, u.email, u.phone1, u.username, u.suspended, u.lastaccess, cu.educator, uifd.data",
                    [$company_id]
                );
                error_log("Found " . count($students) . " students after role assignment fix");
            }
        }
    } else {
        // Fallback: Get all users with student role (no company association)
        $students = $DB->get_records_sql(
            "SELECT u.id,
                    u.firstname,
                    u.lastname,
                    u.email,
                    u.phone1,
                    u.username,
                    u.suspended,
                    u.lastaccess,
                    '0' as educator,
                    GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles,
                    uifd.data AS grade_level
               FROM {user} u
               INNER JOIN {role_assignments} ra ON ra.userid = u.id
               INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'student'
               LEFT JOIN {user_info_data} uifd ON uifd.userid = u.id
               LEFT JOIN {user_info_field} uiff ON uiff.id = uifd.fieldid AND uiff.shortname = 'gradelevel'
              WHERE u.deleted = 0
            GROUP BY u.id, u.firstname, u.lastname, u.email, u.phone1, u.username, u.suspended, u.lastaccess, uifd.data",
            []
        );
        error_log("Found " . count($students) . " students using fallback approach (no company association)");
    }
} catch (Exception $e) {
    error_log("Error getting students: " . $e->getMessage());
    $students = [];
}

// Apply search filter if provided
if (!empty($search_query)) {
    $filtered_students = [];
    
    foreach ($students as $student) {
        $match = false;
        $relevance_score = 0;
        
        switch ($search_field) {
            case 'name':
                $name = strtolower($student->firstname . ' ' . $student->lastname);
                if (strpos($name, strtolower($search_query)) !== false) {
                    $match = true;
                    if ($name === strtolower($search_query)) $relevance_score = 100;
                    elseif (strpos($name, strtolower($search_query)) === 0) $relevance_score = 80;
                    else $relevance_score = 60;
                }
                break;
            case 'email':
                if (strpos(strtolower($student->email), strtolower($search_query)) !== false) {
                    $match = true;
                    if (strtolower($student->email) === strtolower($search_query)) $relevance_score = 100;
                    elseif (strpos(strtolower($student->email), strtolower($search_query)) === 0) $relevance_score = 80;
                    else $relevance_score = 60;
                }
                break;
            case 'cohort':
                if (strpos(strtolower($student->grade_level ?: ''), strtolower($search_query)) !== false) {
                    $match = true;
                    $relevance_score = 60;
                }
                break;
            case 'grade':
                if (strpos(strtolower($student->grade_level ?: ''), strtolower($search_query)) !== false) {
                    $match = true;
                    $relevance_score = 60;
                }
                break;
            case 'username':
                if (strpos(strtolower($student->username), strtolower($search_query)) !== false) {
                    $match = true;
                    if (strtolower($student->username) === strtolower($search_query)) $relevance_score = 100;
                    elseif (strpos(strtolower($student->username), strtolower($search_query)) === 0) $relevance_score = 80;
                    else $relevance_score = 60;
                }
                break;
            case 'all':
            default:
                $name = strtolower($student->firstname . ' ' . $student->lastname);
                $email = strtolower($student->email);
                $cohort = strtolower($student->grade_level ?: '');
                $username = strtolower($student->username);
                $search_lower = strtolower($search_query);
                
                if (strpos($name, $search_lower) !== false || 
                    strpos($email, $search_lower) !== false || 
                    strpos($cohort, $search_lower) !== false || 
                    strpos($username, $search_lower) !== false) {
                    $match = true;
                    
                    // Calculate relevance score
                    if ($name === $search_lower) $relevance_score = 100;
                    elseif (strpos($name, $search_lower) === 0) $relevance_score = 85;
                    elseif ($email === $search_lower || $username === $search_lower) $relevance_score = 90;
                    elseif (strpos($email, $search_lower) === 0 || strpos($username, $search_lower) === 0) $relevance_score = 75;
                    elseif (strpos($name, $search_lower) !== false) $relevance_score = 70;
                    elseif (strpos($email, $search_lower) !== false || strpos($username, $search_lower) !== false) $relevance_score = 60;
                    elseif (strpos($cohort, $search_lower) !== false) $relevance_score = 50;
                }
                break;
        }
        
        if ($match) {
            $student->relevance_score = $relevance_score;
            $filtered_students[] = $student;
        }
    }
    
    // Sort by relevance score
    usort($filtered_students, function($a, $b) {
        if ($a->relevance_score == $b->relevance_score) {
            return strcasecmp($a->firstname . ' ' . $a->lastname, $b->firstname . ' ' . $b->lastname);
        }
        return $b->relevance_score - $a->relevance_score;
    });
    
    $students = $filtered_students;
}

// Calculate statistics
$total_students = count($students);
$active_students = count(array_filter($students, function($s) { return !$s->suspended; }));
$suspended_students = count(array_filter($students, function($s) { return $s->suspended; }));

// Debug logging
error_log("Student Management Debug - Company ID: " . $company_id . ", Total Students: " . $total_students . ", Active: " . $active_students);
if (!empty($students)) {
    error_log("Sample student data: " . print_r(array_slice($students, 0, 1), true));
}

// Count enrolled students (students who are enrolled in courses) - ONLY 'student' role
$enrolled_students = 0;
try {
    $enrolled_students = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id)
           FROM {user} u
           INNER JOIN {company_users} cu ON cu.userid = u.id AND cu.companyid = ?
           INNER JOIN {role_assignments} ra ON ra.userid = u.id
           INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'student'
           INNER JOIN {user_enrolments} ue ON ue.userid = u.id
           INNER JOIN {enrol} e ON e.id = ue.enrolid
           INNER JOIN {course} c ON c.id = e.courseid
           INNER JOIN {company_course} cc ON cc.courseid = c.id AND cc.companyid = ?
          WHERE u.deleted = 0
            AND ue.status = 0
            AND e.status = 0
            AND c.visible = 1",
        [$company_id, $company_id]
    );
} catch (Exception $e) {
    error_log("Error counting enrolled students: " . $e->getMessage());
}

// Get school logo URL
$school_logo_url = '';
try {
    // Try to get company logo from company table
    if (!empty($company_info->logo)) {
        $school_logo_url = $company_info->logo;
    } else {
        // Fallback: try to get from company settings or use default
        $school_logo_url = $CFG->wwwroot . '/theme/remui_kids/pix/school-logo-default.svg';
    }
} catch (Exception $e) {
    error_log("Error getting school logo: " . $e->getMessage());
    $school_logo_url = $CFG->wwwroot . '/theme/remui_kids/pix/school-logo-default.svg';
}

// Prepare sidebar context
$sidebarcontext = [
    'company_name' => $company_info->name,
    'school_logo_url' => $school_logo_url,
    'user_info' => [
        'fullname' => fullname($user),
        'firstname' => $user->firstname,
        'lastname' => $user->lastname
    ],
    'current_page' => 'student_management',
    'students_active' => true,
    'config' => [
        'wwwroot' => $CFG->wwwroot
    ]
];

// Set page context
$PAGE->set_context(context_system::instance());
$PAGE->set_url('/theme/remui_kids/student_management.php');
$PAGE->set_title('Student Management - ' . $company_info->name);
$PAGE->set_heading('Student Management');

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
    echo "<a href='{$CFG->wwwroot}/theme/remui_kids/teacher_management.php' style='display: block; padding: 15px 20px; color: #495057; text-decoration: none;'>Teacher Management</a>";
    echo "<a href='{$CFG->wwwroot}/theme/remui_kids/student_management.php' style='display: block; padding: 15px 20px; color: #007cba; background: #e3f2fd; text-decoration: none; font-weight: 600;'>Student Management</a>";
    echo "</nav>";
    echo "</div>";
}

// Custom CSS for the student management layout
echo "<style>";
echo "
/* Import Google Fonts - Must be at the top */
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

/* School Manager Main Content Area with Sidebar */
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

/* Main content positioning to work with the new sidebar template */
.main-content {
    padding: 0;
    min-height: 100vh;
    max-width: 1400px;
    margin: 0 auto;
}

.students-container{
    background-color: #fff;
}
/* Page Header */
.page-header {
    background: linear-gradient(135deg, #E5CCEF 0%, #CCE5EF 50%, #BFEFEF 100%);
    color: #2c3e50;
    padding: 25px 30px;
    border-radius: 15px;
    margin-bottom: 30px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
    margin-top: 35px;
    position: relative;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.page-header-content {
    flex: 1;
    text-align: center;
}

.page-title {
    font-size: 2.2rem;
    font-weight: 700;
    margin: 0 0 8px 0;
    color: #2c3e50;
}

.page-subtitle {
    font-size: 1rem;
    color: #6c757d;
    margin: 0;
    font-weight: 400;
}

/* Back Button */
.back-button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: rgba(44, 62, 80, 0.1);
    color: #2c3e50;
    text-decoration: none;
    padding: 10px 16px;
    border-radius: 8px;
    font-weight: 500;
    transition: all 0.3s ease;
    backdrop-filter: blur(10px);
    font-size: 0.9rem;
}

.back-button:hover {
    background: rgba(44, 62, 80, 0.2);
    color: #2c3e50;
    text-decoration: none;
    transform: translateY(-2px);
}

/* Summary Cards */
.stats-section {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
    width: 100%;
}

.stat-card {
    background: white;
    border-radius: 0.75rem;
    padding: 1.2rem;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    border: 1px solid #e9ecef;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    min-height: 110px;
    border-top: 4px solid transparent;
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.12);
}

.stat-card.students-card {
    border-top-color: #f093fb;
}

.stat-card.active-students-card {
    border-top-color: #43e97b;
}

.stat-card.enrolled-students-card {
    border-top-color: #4facfe;
}

.stat-card.suspended-students-card {
    border-top-color: #ff6b6b;
}

.stat-content {
    flex: 1;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.stat-number {
    font-size: 2.2rem;
    font-weight: 700;
    color: #2c3e50;
    margin: 0 0 0.4rem 0;
    line-height: 1;
}

.stat-label {
    font-size: 0.85rem;
    color: #6c757d;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin: 0 0 0.3rem 0;
}

.stat-trend {
    display: flex;
    align-items: center;
    gap: 0.25rem;
}

.trend-arrow {
    font-size: 0.8rem;
    color: #28a745;
}

.trend-text {
    font-size: 0.8rem;
    color: #28a745;
    font-weight: 500;
}

.stat-icon {
    width: 50px;
    height: 50px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    color: white;
    margin-bottom: 0.8rem;
}

.students-card .stat-icon {
    background: linear-gradient(135deg, #f093fb, #fecfef);
}

.active-students-card .stat-icon {
    background: linear-gradient(135deg, #43e97b, #38f9d7);
}

.enrolled-students-card .stat-icon {
    background: linear-gradient(135deg, #4facfe, #00f2fe);
}

.suspended-students-card .stat-icon {
    background: linear-gradient(135deg, #ff6b6b, #ffa8a8);
}

.stat-action {
    position: absolute;
    bottom: 1rem;
    right: 1rem;
}

.stat-link {
    color: #6c757d;
    text-decoration: none;
    font-size: 1rem;
    transition: color 0.3s ease;
}

.stat-link:hover {
    color: #495057;
    text-decoration: none;
}

/* Search Section */
.search-section {
    background: white;
    border-radius: 15px;
    padding: 25px;
    margin-bottom: 30px;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
    border: 1px solid #e2e8f0;
}

.search-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 15px;
    border-bottom: 1px solid #e2e8f0;
}

.search-title {
    font-size: 1.3rem;
    font-weight: 600;
    color: #1a202c;
    margin: 0;
}

.add-student-btn {
    background: linear-gradient(135deg, #10b981, #059669);
    color: white;
    text-decoration: none;
    padding: 12px 20px;
    border-radius: 10px;
    font-weight: 600;
    font-size: 0.9rem;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.add-student-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(16, 185, 129, 0.3);
    color: white;
    text-decoration: none;
}

.search-container {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 20px;
}

.search-form {
    display: flex;
    align-items: center;
    gap: 15px;
    flex: 1;
}

.search-input-group {
    display: flex;
    align-items: center;
    gap: 10px;
    flex: 1;
}

.search-field-select {
    padding: 12px 15px;
    border: 2px solid #e2e8f0;
    border-radius: 10px;
    background: white;
    font-size: 0.9rem;
    color: #4a5568;
    min-width: 150px;
    transition: all 0.3s ease;
}

.search-field-select:focus {
    outline: none;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.search-input {
    flex: 1;
    padding: 12px 15px;
    border: 2px solid #e2e8f0;
    border-radius: 10px;
    font-size: 0.9rem;
    color: #4a5568;
    transition: all 0.3s ease;
}

.search-input:focus {
    outline: none;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.search-btn {
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
    border: none;
    padding: 12px 20px;
    border-radius: 10px;
    font-size: 0.9rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 8px;
}

.search-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
}

.clear-search-btn {
    background: #e2e8f0;
    color: #4a5568;
    border: none;
    padding: 12px 15px;
    border-radius: 10px;
    font-size: 0.9rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s ease;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 5px;
}

.clear-search-btn:hover {
    background: #cbd5e0;
    color: #2d3748;
    text-decoration: none;
}

.search-results-info {
    background: #f7fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 15px;
    margin-top: 15px;
    display: none;
}

.search-results-count {
    font-size: 0.9rem;
    color: #4a5568;
    font-weight: 500;
}

/* Add Student Button */
.add-student-btn {
    background: linear-gradient(135deg, #10b981, #059669);
    color: white;
    text-decoration: none;
    padding: 12px 20px;
    border-radius: 10px;
    font-size: 0.9rem;
    font-weight: 600;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.add-student-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(16, 185, 129, 0.3);
    color: white;
    text-decoration: none;
}

/* Student Actions Container */
.student-actions {
    display: flex;
    gap: 12px;
    align-items: center;
}

.bulk-upload-student-btn {
    background: linear-gradient(135deg, #3b82f6, #2563eb);
    color: white;
    text-decoration: none;
    padding: 12px 20px;
    border-radius: 10px;
    font-weight: 600;
    font-size: 0.9rem;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.bulk-upload-student-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(59, 130, 246, 0.3);
    color: white;
    text-decoration: none;
}

.bulk-upload-student-btn i {
    font-size: 14px;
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

.students-table tr {
    transition: opacity 0.2s ease;
}

.students-table tr.hidden {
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
.students-table {
    width: 100%;
    border-collapse: collapse;
}

.students-table th {
    background: #f8f9fa;
    padding: 15px 20px;
    text-align: left;
    font-weight: 600;
    color: #374151;
    border-bottom: 1px solid #e5e7eb;
    font-size: 0.9rem;
}

.students-table td {
    padding: 15px 20px;
    border-bottom: 1px solid #f3f4f6;
    vertical-align: middle;
}

/* Card-like row visuals */
.students-table tbody tr td { border-bottom: 0; }
.students-table tbody tr + tr td { border-top: 1px solid #f0f2f5; }

.user-cell { display: flex; align-items: center; gap: 12px; }
.user-avatar { position: relative; width: 36px; height: 36px; border-radius: 50%; background: #eef2ff; color: #4f46e5; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; transition: all 0.2s ease; overflow: hidden; }
.user-avatar img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; position: absolute; top: 0; left: 0; }
.status-dot { position: absolute; right: -2px; bottom: -2px; width: 9px; height: 9px; border-radius: 50%; background: #22c55e; border: 2px solid #fff; }
.user-meta { display: flex; flex-direction: column; line-height: 1.1; }
.user-meta .primary { font-weight: 600; color: #111827; }
.user-meta .secondary { font-size: 0.8rem; color: #6b7280; }

.students-table tbody tr:hover {
    background: #f8fafc;
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    transition: all 0.2s ease;
}

.students-table tbody tr:hover .user-avatar {
    transform: scale(1.05);
    box-shadow: 0 2px 8px rgba(79, 70, 229, 0.2);
}

/* Student Info */
.student-name {
    font-weight: 600;
    color: #1f2937;
}

.student-email {
    color: #6b7280;
    font-size: 0.9rem;
}

.student-cohort {
    color: #6b7280;
    font-size: 0.9rem;
}

.cohort-badge {
    background: #e0f2fe;
    color: #0369a1;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 0.8rem;
    font-weight: 500;
    display: inline-block;
}

.cohort-badge.no-cohort {
    background: #f3f4f6;
    color: #6b7280;
}

.student-grade {
    background: #e0f2fe;
    color: #0369a1;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 0.8rem;
    font-weight: 500;
}

/* Status Badge */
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

/* Last Access */
.last-access {
    color: #6b7280;
    font-size: 0.9rem;
}

/* Action Buttons */
.action-buttons {
    display: flex;
    gap: 8px;
}

/* Pagination Styles */
.pagination-container {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px;
    margin-top: 20px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
}

.pagination-info {
    font-size: 14px;
    color: #6b7280;
    font-weight: 500;
}

.pagination-info span {
    color: #1f2937;
    font-weight: 600;
}

.pagination-controls {
    display: flex;
    gap: 10px;
    align-items: center;
}

.pagination-btn {
    padding: 8px 16px;
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    color: #374151;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 6px;
}

.pagination-btn:hover:not(:disabled) {
    background: #f9fafb;
    border-color: #3b82f6;
    color: #3b82f6;
}

.pagination-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.pagination-numbers {
    display: flex;
    gap: 5px;
}

.pagination-number {
    padding: 8px 12px;
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    color: #374151;
    transition: all 0.3s ease;
    min-width: 40px;
    text-align: center;
}

.pagination-number:hover {
    background: #f9fafb;
    border-color: #3b82f6;
    color: #3b82f6;
}

.pagination-number.active {
    background: #3b82f6;
    border-color: #3b82f6;
    color: white;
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
    background: #f3f4f6;
    color: #374151;
}

.btn-view:hover {
    background: #e5e7eb;
    color: #1f2937;
    text-decoration: none;
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.btn-edit {
    background: #f3f4f6;
    color: #374151;
}

.btn-edit:hover {
    background: #e5e7eb;
    color: #1f2937;
    text-decoration: none;
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.btn-suspend {
    background: #fef3c7;
    color: #d97706;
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

/* Empty State */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #6b7280;
}

.empty-state i {
    font-size: 4rem;
    color: #cbd5e0;
    margin-bottom: 20px;
}

.empty-state h3 {
    font-size: 1.5rem;
    color: #4a5568;
    margin-bottom: 10px;
}

.empty-state p {
    font-size: 1rem;
    margin-bottom: 30px;
}

/* Responsive Design */
@media (max-width: 1200px) {
    .school-manager-main-content {
        position: relative;
        left: 0;
        right: 0;
        bottom: auto;
        overflow-y: visible;
    }
    
    .main-content {
        padding: 20px;
        min-height: 100vh;
    }
    
    .stats-section {
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 20px;
    }
}

@media (max-width: 768px) {
    .school-manager-main-content {
        position: relative;
        left: 0;
        right: 0;
        bottom: auto;
        overflow-y: visible;
    }
    
    .main-content {
        padding: 20px;
        min-height: 100vh;
    }
    
    .page-title {
        font-size: 2rem;
    }
    
    .stat-card {
        padding: 20px;
    }
    
    .stat-number {
        font-size: 2rem;
    }
    
    .students-table {
        font-size: 0.8rem;
    }
    
    .students-table th,
    .students-table td {
        padding: 15px 10px;
    }
    
    .action-buttons {
        flex-direction: column;
        gap: 5px;
    }
    
    .action-btn {
        padding: 6px 10px;
        font-size: 0.7rem;
    }
}

/* Loading Animation */
.loading {
    display: inline-block;
    width: 20px;
    height: 20px;
    border: 3px solid #f3f3f3;
    border-top: 3px solid #667eea;
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}
";
echo "</style>";

// Main content area
echo "<div class='school-manager-main-content'>";
echo "<div class='main-content'>";

// Page Header
echo "<div class='page-header'>";
echo "<div class='page-header-content'>";
echo "<h1 class='page-title'>Student Management</h1>";
echo "<p class='page-subtitle'>Manage and monitor all students in " . htmlspecialchars($company_info->name) . "</p>";
echo "</div>";
echo "<a href='{$CFG->wwwroot}/my/' class='back-button'>";
echo "<i class='fa fa-arrow-left'></i> Back to Dashboard";
echo "</a>";
echo "</div>";

// Summary Cards
echo "<div class='stats-section'>";
echo "<div class='stat-card students-card'>";
echo "<div class='stat-content'>";
echo "<h3 class='stat-number'>" . $total_students . "</h3>";
echo "<p class='stat-label'>Total Students</p>";
echo "<div class='stat-trend'>";
echo "<span class='trend-arrow'>↑</span>";
echo "<span class='trend-text'>All Students</span>";
echo "</div>";
echo "</div>";
echo "<div class='stat-icon'>";
echo "<i class='fa fa-users'></i>";
echo "</div>";
echo "<div class='stat-action'>";
echo "<a href='{$CFG->wwwroot}/user/index.php' class='stat-link'>";
echo "<i class='fa fa-arrow-right'></i>";
echo "</a>";
echo "</div>";
echo "</div>";

echo "<div class='stat-card active-students-card'>";
echo "<div class='stat-content'>";
echo "<h3 class='stat-number'>" . $active_students . "</h3>";
echo "<p class='stat-label'>Active Students</p>";
echo "<div class='stat-trend'>";
echo "<span class='trend-arrow'>↑</span>";
echo "<span class='trend-text'>Active</span>";
echo "</div>";
echo "</div>";
echo "<div class='stat-icon'>";
echo "<i class='fa fa-user-check'></i>";
echo "</div>";
echo "<div class='stat-action'>";
echo "<a href='{$CFG->wwwroot}/user/index.php' class='stat-link'>";
echo "<i class='fa fa-arrow-right'></i>";
echo "</a>";
echo "</div>";
echo "</div>";

echo "<div class='stat-card enrolled-students-card'>";
echo "<div class='stat-content'>";
echo "<h3 class='stat-number'>" . $enrolled_students . "</h3>";
echo "<p class='stat-label'>Enrolled Students</p>";
echo "<div class='stat-trend'>";
echo "<span class='trend-arrow'>↑</span>";
echo "<span class='trend-text'>In Courses</span>";
echo "</div>";
echo "</div>";
echo "<div class='stat-icon'>";
echo "<i class='fa fa-graduation-cap'></i>";
echo "</div>";
echo "<div class='stat-action'>";
echo "<a href='{$CFG->wwwroot}/enrol/users.php' class='stat-link'>";
echo "<i class='fa fa-arrow-right'></i>";
echo "</a>";
echo "</div>";
echo "</div>";

echo "<div class='stat-card suspended-students-card'>";
echo "<div class='stat-content'>";
echo "<h3 class='stat-number'>" . $suspended_students . "</h3>";
echo "<p class='stat-label'>Suspended Students</p>";
echo "<div class='stat-trend'>";
echo "<span class='trend-arrow'>↑</span>";
echo "<span class='trend-text'>Inactive</span>";
echo "</div>";
echo "</div>";
echo "<div class='stat-icon'>";
echo "<i class='fa fa-user-times'></i>";
echo "</div>";
echo "<div class='stat-action'>";
echo "<a href='{$CFG->wwwroot}/user/index.php' class='stat-link'>";
echo "<i class='fa fa-arrow-right'></i>";
echo "</a>";
echo "</div>";
echo "</div>";

echo "</div>"; // End stats-section

// Search Section
echo "<div class='search-section'>";
echo "<div class='search-header'>";
echo "<h2 class='search-title'>Search Students</h2>";
echo "<div class='student-actions'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/student_bulk_upload.php' class='bulk-upload-student-btn'>";
echo "<i class='fa fa-upload'></i> Bulk Upload Student";
echo "</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/add_student.php' class='add-student-btn'>";
echo "<i class='fa fa-plus'></i> Add New Student";
echo "</a>";
echo "</div>";
echo "</div>";
echo "<div class='search-container'>";
echo "<form method='GET' class='search-form'>";
echo "<div class='search-input-group'>";
echo "<select name='search_field' id='search-field-select' class='search-field-select'>";
echo "<option value='all'" . ($search_field === 'all' ? ' selected' : '') . ">Search All Fields</option>";
echo "<option value='name'" . ($search_field === 'name' ? ' selected' : '') . ">Name</option>";
echo "<option value='email'" . ($search_field === 'email' ? ' selected' : '') . ">Email</option>";
echo "<option value='cohort'" . ($search_field === 'cohort' ? ' selected' : '') . ">Cohort/Grade</option>";
echo "<option value='role'" . ($search_field === 'role' ? ' selected' : '') . ">Role</option>";
echo "<option value='username'" . ($search_field === 'username' ? ' selected' : '') . ">Username</option>";
echo "</select>";
echo "<input type='text' name='search' id='search-input' placeholder='Enter search term...' value='" . htmlspecialchars($search_query) . "' class='search-input'>";
echo "<button type='submit' class='search-btn'>";
echo "<i class='fa fa-search'></i> Search";
echo "</button>";
echo "</div>";
echo "</form>";
if (!empty($search_query)) {
    echo "<a href='{$CFG->wwwroot}/theme/remui_kids/student_management.php' class='clear-search-btn'>";
    echo "<i class='fa fa-times'></i> Clear";
    echo "</a>";
}
echo "</div>";

if (!empty($search_query)) {
    echo "<div class='search-results-info'>";
    echo "<div class='search-results-count'>Found " . count($students) . " student(s) matching '" . htmlspecialchars($search_query) . "'</div>";
    echo "</div>";
}
echo "</div>";

// Students List Section
echo "<div class='students-container'>";
echo "<h2 style='color: #1a202c; font-size: 1.5rem; font-weight: 600; margin: 0 0 20px 0;'>Students List</h2>";

if (empty($students)) {
    echo "<div class='empty-state'>";
    echo "<i class='fa fa-users'></i>";
    echo "<h3>No Students Found</h3>";
    echo "<p>There are no students in this school yet.</p>";
    echo "<a href='{$CFG->wwwroot}/user/edit.php' class='add-student-btn'>";
    echo "<i class='fa fa-plus'></i> Add First Student";
    echo "</a>";
    echo "</div>";
} else {
    echo "<table class='students-table' id='students-table'>";
    echo "<thead>";
    echo "<tr>";
    echo "<th>Student</th>";
    echo "<th>Email</th>";
    echo "<th>Cohort/Grade</th>";
    echo "<th>Role</th>";
    echo "<th>Status</th>";
    echo "<th>Last Access</th>";
    echo "<th>Actions</th>";
    echo "</tr>";
    echo "</thead>";
    echo "<tbody>";
    
    foreach ($students as $student) {
        $status_class = $student->suspended ? 'status-suspended' : 'status-active';
        $status_text = $student->suspended ? 'Suspended' : 'Active';
        $last_access = $student->lastaccess ? date('M j, Y', $student->lastaccess) : 'Never';
        
        echo "<tr data-name='" . htmlspecialchars(strtolower($student->firstname . ' ' . $student->lastname)) . "' data-email='" . htmlspecialchars(strtolower($student->email)) . "' data-phone='" . htmlspecialchars(strtolower($student->phone1 ?: '')) . "' data-grade='" . htmlspecialchars(strtolower($student->grade_level ?: '')) . "' data-username='" . htmlspecialchars(strtolower($student->username)) . "'>";
        
        // Get student profile image using Moodle's user_picture class
        $student_user = $DB->get_record('user', ['id' => $student->id]);
        
        // Check if student has a profile picture
        $has_profile_picture = false;
        $profile_image_url = '';
        
        if ($student_user && $student_user->picture > 0) {
            // Verify the file actually exists in file storage
            $user_context = context_user::instance($student_user->id);
            $fs = get_file_storage();
            
            // Check if file exists in 'icon' area (where Moodle stores profile pics)
            $files = $fs->get_area_files($user_context->id, 'user', 'icon', 0, 'filename', false);
            
            if (!empty($files)) {
                // File exists, safe to generate URL
                try {
                    $user_picture = new user_picture($student_user);
                    $user_picture->size = 1; // f1 = full size
                    $profile_image_url = $user_picture->get_url($PAGE)->out();
                    $has_profile_picture = true;
                } catch (Exception $e) {
                    error_log("Error generating student profile image URL for user ID " . $student_user->id . ": " . $e->getMessage());
                }
            } else {
                // Picture field is set but file doesn't exist - reset the field
                error_log("⚠️ Student ID " . $student_user->id . " has picture field set but no file exists. Resetting picture field.");
                $student_user->picture = 0;
                $student_user->timemodified = time();
                $DB->update_record('user', $student_user);
            }
        }
        
        // Fallback initials if no profile image
        $initials = strtoupper(substr($student->firstname, 0, 1) . substr($student->lastname, 0, 1));
        
        echo "<td>";
        echo "<div class='user-cell'>";
        echo "  <div class='user-avatar'>";
        
        if ($has_profile_picture && !empty($profile_image_url)) {
            echo "    <img src='" . htmlspecialchars($profile_image_url) . "' alt='" . htmlspecialchars($student->firstname . ' ' . $student->lastname) . "' onerror='this.style.display=\"none\"; this.nextElementSibling.style.display=\"flex\"' style='width: 100%; height: 100%; border-radius: 50%; object-fit: cover;'>";
            echo "    <span style='display: none;'>" . htmlspecialchars($initials) . "</span>";
        } else {
            echo "    <span style='display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;'>" . htmlspecialchars($initials) . "</span>";
        }
        
        echo (!$student->suspended ? "<span class='status-dot'></span>" : "") . "</div>";
        echo "  <div class='user-meta'>";
        echo "    <span class='primary'>" . htmlspecialchars($student->firstname . ' ' . $student->lastname) . "</span>";
        echo "    <span class='secondary'>@" . htmlspecialchars($student->username) . "</span>";
        echo "  </div>";
        echo "</div>";
        echo "</td>";
        echo "<td class='student-email'>" . htmlspecialchars($student->email) . "</td>";
        echo "<td class='student-cohort'>";
        if (!empty($student->grade_level)) {
            echo "<span class='cohort-badge'>" . htmlspecialchars($student->grade_level) . "</span>";
        } else {
            echo "<span class='cohort-badge no-cohort'>Not assigned</span>";
        }
        echo "</td>";
        echo "<td>";
        $role_label = 'student';
        if (!empty($student->roles)) {
            // Show the first role in a readable way
            $roleparts = explode(',', strtolower($student->roles));
            $role_label = str_replace('_', ' ', trim($roleparts[0]));
        }
        echo "<span class='student-grade'>" . htmlspecialchars(ucwords($role_label)) . "</span>";
        echo "</td>";
        echo "<td><span class='status-badge " . $status_class . "'>" . $status_text . "</span></td>";
        echo "<td class='last-access'>" . $last_access . "</td>";
        echo "<td>";
        echo "<div class='action-buttons'>";
        echo "<a href='{$CFG->wwwroot}/theme/remui_kids/student_profile.php?id=" . $student->id . "' class='action-btn btn-view' title='View Profile'>";
        echo "<i class='fa fa-eye'></i> View";
        echo "</a>";
        echo "<a href='{$CFG->wwwroot}/user/edit.php?id=" . $student->id . "' class='action-btn btn-edit' title='Edit Student'>";
        echo "<i class='fa fa-edit'></i> Edit";
        echo "</a>";
        
        // Delete button (Permanent deletion)
        echo "<a href='?action=permanent_delete&student_id=" . $student->id . "&sesskey=" . sesskey() . "' class='action-btn btn-delete' title='Delete Student Permanently' onclick='return confirm(\"⚠️ WARNING: This will permanently delete the student and all their data from the database.\\n\\nThis action cannot be undone!\\n\\nAre you absolutely sure you want to delete " . addslashes(fullname($student)) . "?\")'>";
        echo "<i class='fa fa-trash'></i> Delete";
        echo "</a>";
        
        // Suspend/Unsuspend button
        if (!$student->suspended) {
            echo "<a href='{$CFG->wwwroot}/admin/user.php?action=suspend&user=" . $student->id . "' class='action-btn btn-suspend' title='Suspend Student' onclick='return confirm(\"Are you sure you want to suspend this student?\")'>";
            echo "<i class='fa fa-ban'></i> Suspend";
            echo "</a>";
        } else {
            echo "<a href='{$CFG->wwwroot}/admin/user.php?action=unsuspend&user=" . $student->id . "' class='action-btn btn-view' title='Unsuspend Student' onclick='return confirm(\"Are you sure you want to unsuspend this student?\")'>";
            echo "<i class='fa fa-check'></i> Unsuspend";
            echo "</a>";
        }
        echo "</div>";
        echo "</td>";
        echo "</tr>";
    }
    
    echo "</tbody>";
    echo "</table>";
    
    // Pagination
    $total_students = count($students);
    $per_page = 10;
    $total_pages = ceil($total_students / $per_page);
    
    if ($total_pages > 1) {
        echo "<div class='pagination-container'>";
        echo "<div class='pagination-info'>Showing <span id='current_start'>1</span>-<span id='current_end'>" . min($per_page, $total_students) . "</span> of <span id='total_count'>$total_students</span> students</div>";
        echo "<div class='pagination-controls' id='pagination_controls'>";
        echo "<button class='pagination-btn' id='prev_page' onclick='changePage(-1)' disabled>";
        echo "<i class='fa fa-chevron-left'></i> Previous";
        echo "</button>";
        echo "<div class='pagination-numbers' id='pagination_numbers'></div>";
        echo "<button class='pagination-btn' id='next_page' onclick='changePage(1)'>";
        echo "Next <i class='fa fa-chevron-right'></i>";
        echo "</button>";
        echo "</div>";
        echo "</div>";
    }
}

echo "</div>"; // End students-container

echo "</div>"; // End main content
echo "</div>"; // End school-manager-main-content

// Add pagination JavaScript
echo "<script>
// Pagination variables
let currentPage = 1;
const perPage = 10;
let totalPages = 1;
let allRows = [];

// Initialize pagination immediately
(function initPaginationNow() {
    const studentsTable = document.getElementById('students_table');
    if (!studentsTable) return;
    
    const tbody = studentsTable.querySelector('tbody');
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
    const studentsTable = document.getElementById('students_table');
    if (studentsTable) {
        studentsTable.scrollIntoView({ behavior: 'smooth', block: 'start' });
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
    const studentsTable = document.getElementById('students-table');
    const searchResultsInfo = document.querySelector('.search-results-info');
    
    if (!searchInput || !studentsTable) {
        console.log('Search elements not found');
        return;
    }
    
    // Function to perform live search
    function performLiveSearch() {
        const searchTerm = searchInput.value.toLowerCase().trim();
        const searchField = searchFieldSelect.value;
        const tableRows = studentsTable.querySelectorAll('tbody tr');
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
                const cohort = row.getAttribute('data-grade') || '';
                const username = row.getAttribute('data-username') || '';
                
                // Check match based on selected field
                switch (searchField) {
                    case 'name':
                        match = name.includes(searchTerm);
                        break;
                    case 'email':
                        match = email.includes(searchTerm);
                        break;
                    case 'cohort':
                        match = cohort.includes(searchTerm);
                        break;
                    case 'username':
                        match = username.includes(searchTerm);
                        break;
                    case 'all':
                    default:
                        match = name.includes(searchTerm) || 
                               email.includes(searchTerm) || 
                               cohort.includes(searchTerm) || 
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
        const tbody = studentsTable.querySelector('tbody');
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
                    countElement.textContent = `Found ${visibleCount} student(s) matching '${searchTerm}'`;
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
    
    console.log('Live search functionality initialized for students');
});
</script>

<!-- Floating Action Buttons -->
<div class="floating-action-buttons">
    <!-- Accessibility Button -->
    <div class="fab fab-accessibility" id="accessibilityFab" title="Accessibility Options">
        <i class="fa fa-universal-access"></i>
    </div>
    
    <!-- Help Button -->
    <div class="fab fab-help" id="helpFab" title="Help & Support">
        <i class="fa fa-question"></i>
    </div>
</div>

<!-- Accessibility Panel -->
<div class="accessibility-panel" id="accessibilityPanel">
    <div class="accessibility-header">
        <h3>Accessibility Options</h3>
        <button class="close-panel" onclick="closeAccessibilityPanel()">
            <i class="fa fa-times"></i>
        </button>
    </div>
    <div class="accessibility-content">
        <div class="accessibility-option">
            <label>
                <input type="checkbox" id="highContrast" onchange="toggleHighContrast()">
                High Contrast Mode
            </label>
        </div>
        <div class="accessibility-option">
            <label>
                <input type="checkbox" id="largeText" onchange="toggleLargeText()">
                Large Text
            </label>
        </div>
        <div class="accessibility-option">
            <label>
                <input type="checkbox" id="reduceMotion" onchange="toggleReduceMotion()">
                Reduce Motion
            </label>
        </div>
        <div class="accessibility-option">
            <label>
                Font Size: 
                <input type="range" id="fontSizeSlider" min="12" max="24" value="16" onchange="changeFontSize(this.value)">
                <span id="fontSizeValue">16px</span>
            </label>
        </div>
    </div>
</div>

<!-- Help Panel -->
<div class="help-panel" id="helpPanel">
    <div class="help-header">
        <h3>Help & Support</h3>
        <button class="close-panel" onclick="closeHelpPanel()">
            <i class="fa fa-times"></i>
        </button>
    </div>
    <div class="help-content">
        <div class="help-section">
            <h4>Quick Links</h4>
            <ul>
                <li><a href="#" onclick="showHelp('dashboard')">Dashboard Guide</a></li>
                <li><a href="#" onclick="showHelp('teachers')">Teacher Management</a></li>
                <li><a href="#" onclick="showHelp('students')">Student Management</a></li>
                <li><a href="#" onclick="showHelp('courses')">Course Management</a></li>
            </ul>
        </div>
        <div class="help-section">
            <h4>Support</h4>
            <ul>
                <li><a href="mailto:support@kodeit.com">Email Support</a></li>
                <li><a href="#" onclick="showHelp('faq')">FAQ</a></li>
                <li><a href="#" onclick="showHelp('tutorials')">Video Tutorials</a></li>
            </ul>
        </div>
    </div>
</div>

<style>
/* Floating Action Buttons */
.floating-action-buttons {
    position: fixed;
    right: 20px;
    bottom: 20px;
    z-index: 1000;
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.fab {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    transition: all 0.3s ease;
    font-size: 20px;
    color: white;
    position: relative;
    overflow: hidden;
}

.fab:hover {
    transform: scale(1.1);
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.25);
}

.fab-accessibility {
    background: linear-gradient(135deg, #6c757d, #495057);
}

.fab-help {
    background: linear-gradient(135deg, #6f42c1, #5a359a);
}

.fab::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(255, 255, 255, 0.1);
    border-radius: 50%;
    transform: scale(0);
    transition: transform 0.3s ease;
}

.fab:active::before {
    transform: scale(1);
}

/* Accessibility Panel */
.accessibility-panel {
    position: fixed;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    background: white;
    border-radius: 15px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
    z-index: 1001;
    width: 400px;
    max-width: 90vw;
    display: none;
    animation: panelSlideIn 0.3s ease-out;
}

.accessibility-header {
    background: linear-gradient(135deg, #6c757d, #495057);
    color: white;
    padding: 20px;
    border-radius: 15px 15px 0 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.accessibility-header h3 {
    margin: 0;
    font-size: 1.3rem;
    font-weight: 600;
}

.close-panel {
    background: none;
    border: none;
    color: white;
    font-size: 1.5rem;
    cursor: pointer;
    padding: 5px;
    border-radius: 50%;
    transition: background 0.3s ease;
}

.close-panel:hover {
    background: rgba(255, 255, 255, 0.2);
}

.accessibility-content {
    padding: 25px;
}

.accessibility-option {
    margin-bottom: 20px;
}

.accessibility-option label {
    display: flex;
    align-items: center;
    gap: 10px;
    font-weight: 500;
    color: #2c3e50;
    cursor: pointer;
}

.accessibility-option input[type="checkbox"] {
    width: 18px;
    height: 18px;
    accent-color: #6c757d;
}

.accessibility-option input[type="range"] {
    width: 100px;
    margin: 0 10px;
    accent-color: #6c757d;
}

#fontSizeValue {
    font-weight: 600;
    color: #6c757d;
    min-width: 40px;
}

/* Help Panel */
.help-panel {
    position: fixed;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    background: white;
    border-radius: 15px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
    z-index: 1001;
    width: 400px;
    max-width: 90vw;
    display: none;
    animation: panelSlideIn 0.3s ease-out;
}

.help-header {
    background: linear-gradient(135deg, #6f42c1, #5a359a);
    color: white;
    padding: 20px;
    border-radius: 15px 15px 0 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.help-header h3 {
    margin: 0;
    font-size: 1.3rem;
    font-weight: 600;
}

.help-content {
    padding: 25px;
}

.help-section {
    margin-bottom: 25px;
}

.help-section h4 {
    color: #2c3e50;
    margin-bottom: 15px;
    font-size: 1.1rem;
    font-weight: 600;
}

.help-section ul {
    list-style: none;
    padding: 0;
    margin: 0;
}

.help-section li {
    margin-bottom: 10px;
}

.help-section a {
    color: #6f42c1;
    text-decoration: none;
    font-weight: 500;
    transition: color 0.3s ease;
}

.help-section a:hover {
    color: #5a359a;
    text-decoration: underline;
}

/* Panel Animations */
@keyframes panelSlideIn {
    from {
        opacity: 0;
        transform: translate(-50%, -60%);
    }
    to {
        opacity: 1;
        transform: translate(-50%, -50%);
    }
}

/* Accessibility Features */
.high-contrast {
    filter: contrast(150%) brightness(120%);
}

.large-text {
    font-size: 1.2em !important;
}

.large-text h1, .large-text h2, .large-text h3 {
    font-size: 1.5em !important;
}

.reduce-motion * {
    animation-duration: 0.01ms !important;
    animation-iteration-count: 1 !important;
    transition-duration: 0.01ms !important;
}

/* Overlay */
.panel-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.5);
    z-index: 1000;
    display: none;
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .floating-action-buttons {
        right: 15px;
        bottom: 15px;
    }
    
    .fab {
        width: 50px;
        height: 50px;
        font-size: 18px;
    }
    
    .accessibility-panel,
    .help-panel {
        width: 95vw;
        margin: 0 2.5vw;
    }
}
</style>

<script>
// Floating Action Button functionality
document.addEventListener('DOMContentLoaded', function() {
    const accessibilityFab = document.getElementById('accessibilityFab');
    const helpFab = document.getElementById('helpFab');
    const accessibilityPanel = document.getElementById('accessibilityPanel');
    const helpPanel = document.getElementById('helpPanel');
    
    // Accessibility button click
    accessibilityFab.addEventListener('click', function() {
        helpPanel.style.display = 'none';
        accessibilityPanel.style.display = 'block';
        createOverlay();
    });
    
    // Help button click
    helpFab.addEventListener('click', function() {
        accessibilityPanel.style.display = 'none';
        helpPanel.style.display = 'block';
        createOverlay();
    });
    
    // Close panels when clicking outside
    document.addEventListener('click', function(e) {
        if (!accessibilityPanel.contains(e.target) && !accessibilityFab.contains(e.target)) {
            accessibilityPanel.style.display = 'none';
        }
        if (!helpPanel.contains(e.target) && !helpFab.contains(e.target)) {
            helpPanel.style.display = 'none';
        }
        if (accessibilityPanel.style.display === 'none' && helpPanel.style.display === 'none') {
            removeOverlay();
        }
    });
});

function createOverlay() {
    if (!document.querySelector('.panel-overlay')) {
        const overlay = document.createElement('div');
        overlay.className = 'panel-overlay';
        document.body.appendChild(overlay);
    }
}

function removeOverlay() {
    const overlay = document.querySelector('.panel-overlay');
    if (overlay) {
        overlay.remove();
    }
}

function closeAccessibilityPanel() {
    document.getElementById('accessibilityPanel').style.display = 'none';
    removeOverlay();
}

function closeHelpPanel() {
    document.getElementById('helpPanel').style.display = 'none';
    removeOverlay();
}

// Accessibility functions
function toggleHighContrast() {
    const checkbox = document.getElementById('highContrast');
    if (checkbox.checked) {
        document.body.classList.add('high-contrast');
        localStorage.setItem('highContrast', 'true');
    } else {
        document.body.classList.remove('high-contrast');
        localStorage.setItem('highContrast', 'false');
    }
}

function toggleLargeText() {
    const checkbox = document.getElementById('largeText');
    if (checkbox.checked) {
        document.body.classList.add('large-text');
        localStorage.setItem('largeText', 'true');
    } else {
        document.body.classList.remove('large-text');
        localStorage.setItem('largeText', 'false');
    }
}

function toggleReduceMotion() {
    const checkbox = document.getElementById('reduceMotion');
    if (checkbox.checked) {
        document.body.classList.add('reduce-motion');
        localStorage.setItem('reduceMotion', 'true');
    } else {
        document.body.classList.remove('reduce-motion');
        localStorage.setItem('reduceMotion', 'false');
    }
}

function changeFontSize(size) {
    document.documentElement.style.fontSize = size + 'px';
    document.getElementById('fontSizeValue').textContent = size + 'px';
    localStorage.setItem('fontSize', size);
}

// Help functions
function showHelp(topic) {
    const helpMessages = {
        dashboard: 'Dashboard shows overview of your school with key statistics and quick access to main features.',
        teachers: 'Teacher Management allows you to view, add, edit, and manage all teachers in your school.',
        students: 'Student Management helps you manage student enrollments, view progress, and handle student data.',
        courses: 'Course Management lets you view all courses available for your school and manage course content.',
        faq: 'Frequently Asked Questions will be available soon. Contact support for immediate assistance.',
        tutorials: 'Video tutorials are being prepared. Check back soon for comprehensive guides.'
    };
    
    alert(helpMessages[topic] || 'Help information not available for this topic.');
}

// Load saved accessibility preferences
document.addEventListener('DOMContentLoaded', function() {
    // Load high contrast
    if (localStorage.getItem('highContrast') === 'true') {
        document.getElementById('highContrast').checked = true;
        document.body.classList.add('high-contrast');
    }
    
    // Load large text
    if (localStorage.getItem('largeText') === 'true') {
        document.getElementById('largeText').checked = true;
        document.body.classList.add('large-text');
    }
    
    // Load reduce motion
    if (localStorage.getItem('reduceMotion') === 'true') {
        document.getElementById('reduceMotion').checked = true;
        document.body.classList.add('reduce-motion');
    }
    
    // Load font size
    const savedFontSize = localStorage.getItem('fontSize');
    if (savedFontSize) {
        document.documentElement.style.fontSize = savedFontSize + 'px';
        document.getElementById('fontSizeValue').textContent = savedFontSize + 'px';
        document.getElementById('fontSizeSlider').value = savedFontSize;
    }
});
</script>