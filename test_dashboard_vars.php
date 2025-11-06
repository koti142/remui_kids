<?php
/**
 * Test script to verify dashboard variables
 */

require_once('../../config.php');
require_login();

// Only allow school managers to access this test script
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

if (!$is_company_manager) {
    die('Access denied. This script is only for school managers.');
}

echo "<h2>Dashboard Variables Test</h2>";
echo "<p><strong>Current User:</strong> " . fullname($USER) . " (ID: {$USER->id})</p>";

// Get company information for the current user
$company_info = $DB->get_record_sql(
    "SELECT c.* 
     FROM {company} c 
     JOIN {company_users} cu ON c.id = cu.companyid 
     WHERE cu.userid = ? AND cu.managertype = 1",
    [$USER->id]
);

if ($company_info) {
    echo "<h3>Company Information</h3>";
    echo "<p><strong>Company Name:</strong> {$company_info->name}</p>";
    echo "<p><strong>Company ID:</strong> {$company_info->id}</p>";
    
    $company_id = $company_info->id;
    
    // Test all dashboard variables
    echo "<h3>Dashboard Variables Test</h3>";
    
    // Test total_teachers
    $total_teachers = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         WHERE cu.companyid = ? AND cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0",
        [$company_id]
    );
    echo "<p><strong>Total Teachers:</strong> {$total_teachers}</p>";
    
    // Test total_students
    $total_students = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         WHERE cu.companyid = ? AND (cu.educator = 0 OR cu.educator IS NULL) AND u.deleted = 0 AND u.suspended = 0",
        [$company_id]
    );
    echo "<p><strong>Total Students:</strong> {$total_students}</p>";
    
    // Test total_courses
    $total_courses = 0;
    if ($DB->get_manager()->table_exists('company_course')) {
        $total_courses = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT cc.courseid) 
             FROM {company_course} cc 
             WHERE cc.companyid = ?",
            [$company_id]
        );
    }
    echo "<p><strong>Total Courses:</strong> {$total_courses}</p>";
    
    // Test active_enrollments
    $active_enrollments = 0;
    if ($DB->get_manager()->table_exists('company_course')) {
        $active_enrollments = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT ue.id) 
             FROM {user_enrolments} ue 
             JOIN {enrol} e ON ue.enrolid = e.id 
             JOIN {course} c ON e.courseid = c.id 
             JOIN {company_course} cc ON c.id = cc.courseid 
             JOIN {user} u ON ue.userid = u.id
             JOIN {company_users} cu ON u.id = cu.userid
             WHERE cc.companyid = ? AND cu.companyid = ? AND ue.status = 0 AND e.status = 0 AND u.deleted = 0",
            [$company_id, $company_id]
        );
    }
    echo "<p><strong>Active Enrollments:</strong> {$active_enrollments}</p>";
    
    // Test template context
    echo "<h3>Template Context Test</h3>";
    $templatecontext = [
        'company_name' => $company_info ? $company_info->name : 'School Dashboard',
        'total_teachers' => $total_teachers,
        'total_students' => $total_students,
        'total_courses' => $total_courses,
        'active_enrollments' => $active_enrollments,
    ];
    
    echo "<pre>";
    echo "Template Context:\n";
    print_r($templatecontext);
    echo "</pre>";
    
    // Test Mustache rendering
    echo "<h3>Mustache Template Test</h3>";
    echo "<p>Testing student count display:</p>";
    echo "<div style='border: 1px solid #ccc; padding: 10px; margin: 10px 0;'>";
    echo "<h3>Total Students: " . $total_students . "</h3>";
    echo "</div>";
    
} else {
    echo "<h3>Error</h3>";
    echo "<p>No company found for this user.</p>";
}

echo "<hr>";
echo "<p><a href='{$CFG->wwwroot}/my/'>← Back to Dashboard</a></p>";
?>

