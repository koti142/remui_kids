<?php
/**
 * Debug script to check teacher count in IOMAD
 * This script helps verify that the teacher count logic is working correctly
 */

require_once('C:/wamp64/www/kodeit/iomad/config.php');
require_login();

// Only allow school managers to access this debug script
if (!user_has_role_assignment($USER->id, 'companymanager')) {
    die('Access denied. This script is only for school managers.');
}

echo "<h2>IOMAD Teacher Count Debug</h2>";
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
    
    // Check total educators in the company
    $total_educators = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         WHERE cu.companyid = ? AND cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0",
        [$company_id]
    );
    
    echo "<h3>Teacher Count Results</h3>";
    echo "<p><strong>Total Teachers (Educators) in Company:</strong> {$total_educators}</p>";
    
    // Show detailed list of educators
    $educators = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, u.email, cu.educator, cu.managertype
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         WHERE cu.companyid = ? AND cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0
         ORDER BY u.lastname, u.firstname",
        [$company_id]
    );
    
    if ($educators) {
        echo "<h4>List of Educators in Company:</h4>";
        echo "<table border='1' cellpadding='5' cellspacing='0'>";
        echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Manager Type</th></tr>";
        foreach ($educators as $educator) {
            echo "<tr>";
            echo "<td>{$educator->id}</td>";
            echo "<td>{$educator->username}</td>";
            echo "<td>{$educator->firstname} {$educator->lastname}</td>";
            echo "<td>{$educator->email}</td>";
            echo "<td>{$educator->managertype}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p><em>No educators found in this company.</em></p>";
    }
    
    // Check enrolled educators using multiple approaches
    echo "<h4>Enrolled Teachers Analysis:</h4>";
    
    // Approach 1: Educators with teaching roles in courses
    $teachers_with_roles = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         JOIN {role_assignments} ra ON u.id = ra.userid 
         JOIN {role} r ON ra.roleid = r.id 
         JOIN {context} ctx ON ra.contextid = ctx.id 
         JOIN {course} c ON ctx.instanceid = c.id
         WHERE cu.companyid = ? AND cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0 
         AND ctx.contextlevel = ? AND c.visible = 1
         AND r.shortname IN ('teacher', 'editingteacher', 'coursecreator')",
        [$company_id, CONTEXT_COURSE]
    );
    echo "<p><strong>Educators with Teaching Roles in Courses:</strong> {$teachers_with_roles}</p>";
    
    // Approach 2: Educators enrolled as students
    $teachers_enrolled_as_students = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         JOIN {user_enrolments} ue ON u.id = ue.userid 
         JOIN {enrol} e ON ue.enrolid = e.id 
         JOIN {course} c ON e.courseid = c.id
         WHERE cu.companyid = ? AND cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0 
         AND ue.status = 0 AND e.status = 0 AND c.visible = 1",
        [$company_id]
    );
    echo "<p><strong>Educators Enrolled as Students:</strong> {$teachers_enrolled_as_students}</p>";
    
    // Approach 3: Educators in company courses
    $teachers_in_company_courses = 0;
    if ($DB->get_manager()->table_exists('company_course')) {
        $teachers_in_company_courses = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT u.id) 
             FROM {user} u 
             JOIN {company_users} cu ON u.id = cu.userid 
             JOIN {user_enrolments} ue ON u.id = ue.userid 
             JOIN {enrol} e ON ue.enrolid = e.id 
             JOIN {course} c ON e.courseid = c.id
             JOIN {company_course} cc ON c.id = cc.courseid
             WHERE cu.companyid = ? AND cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0 
             AND ue.status = 0 AND e.status = 0 AND c.visible = 1 AND cc.companyid = ?",
            [$company_id, $company_id]
        );
        echo "<p><strong>Educators in Company Courses:</strong> {$teachers_in_company_courses}</p>";
    }
    
    // Final enrolled count (highest of all approaches)
    $enrolled_educators = max($teachers_with_roles, $teachers_enrolled_as_students, $teachers_in_company_courses);
    echo "<p><strong>Final Enrolled Teachers Count:</strong> {$enrolled_educators}</p>";
    
    // Check total educators in system
    $all_educators = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u 
         JOIN {company_users} cu ON u.id = cu.userid 
         WHERE cu.educator = 1 AND u.deleted = 0 AND u.suspended = 0"
    );
    
    echo "<p><strong>Total Educators in System:</strong> {$all_educators}</p>";
    
    // Check course counts
    echo "<h4>Course Count Analysis:</h4>";
    
    // Approach 1: Company assigned courses
    $company_assigned_courses = 0;
    if ($DB->get_manager()->table_exists('company_course')) {
        $company_assigned_courses = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT cc.courseid) 
             FROM {company_course} cc 
             JOIN {course} c ON cc.courseid = c.id
             WHERE cc.companyid = ? AND c.visible = 1",
            [$company_id]
        );
        echo "<p><strong>Company Assigned Courses:</strong> {$company_assigned_courses}</p>";
    } else {
        echo "<p><strong>Company Assigned Courses:</strong> company_course table doesn't exist</p>";
    }
    
    // Approach 2: Courses with company users
    $courses_with_company_users = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT c.id) 
         FROM {course} c 
         JOIN {enrol} e ON c.id = e.courseid 
         JOIN {user_enrolments} ue ON e.id = ue.enrolid 
         JOIN {user} u ON ue.userid = u.id 
         JOIN {company_users} cu ON u.id = cu.userid 
         WHERE cu.companyid = ? AND c.visible = 1 AND ue.status = 0 AND e.status = 0 AND u.deleted = 0",
        [$company_id]
    );
    echo "<p><strong>Courses with Company Users:</strong> {$courses_with_company_users}</p>";
    
    // Approach 3: All visible courses
    $all_visible_courses = $DB->count_records_sql(
        "SELECT COUNT(*) FROM {course} WHERE visible = 1 AND id > 1"
    );
    echo "<p><strong>All Visible Courses in System:</strong> {$all_visible_courses}</p>";
    
    // Final count
    $final_course_count = max($company_assigned_courses, $courses_with_company_users);
    if ($final_course_count == 0 && $all_visible_courses > 0) {
        $final_course_count = $all_visible_courses;
    }
    echo "<p><strong>Final Course Count:</strong> {$final_course_count}</p>";
    
    // Show sample courses if any exist
    if ($final_course_count > 0) {
        $sample_courses = $DB->get_records_sql(
            "SELECT c.id, c.fullname, c.shortname, c.visible
             FROM {course} c
             WHERE c.visible = 1 AND c.id > 1
             ORDER BY c.fullname
             LIMIT 5"
        );
        
        if ($sample_courses) {
            echo "<h4>Sample Courses:</h4>";
            echo "<table border='1' cellpadding='5' cellspacing='0'>";
            echo "<tr><th>ID</th><th>Full Name</th><th>Short Name</th><th>Visible</th></tr>";
            foreach ($sample_courses as $course) {
                echo "<tr>";
                echo "<td>{$course->id}</td>";
                echo "<td>{$course->fullname}</td>";
                echo "<td>{$course->shortname}</td>";
                echo "<td>" . ($course->visible ? 'Yes' : 'No') . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        }
    }
    
    // Check active enrollments
    echo "<h4>Active Enrollments Analysis:</h4>";
    
    // Approach 1: Enrollments in company-assigned courses
    $enrollments_in_company_courses = 0;
    if ($DB->get_manager()->table_exists('company_course')) {
        $enrollments_in_company_courses = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT ue.id) 
             FROM {user_enrolments} ue 
             JOIN {enrol} e ON ue.enrolid = e.id 
             JOIN {course} c ON e.courseid = c.id 
             JOIN {company_course} cc ON c.id = cc.courseid 
             JOIN {user} u ON ue.userid = u.id
             JOIN {company_users} cu ON u.id = cu.userid
             WHERE cc.companyid = ? AND cu.companyid = ? AND ue.status = 0 AND e.status = 0 AND u.deleted = 0 AND c.visible = 1",
            [$company_id, $company_id]
        );
        echo "<p><strong>Enrollments in Company Courses:</strong> {$enrollments_in_company_courses}</p>";
    } else {
        echo "<p><strong>Enrollments in Company Courses:</strong> company_course table doesn't exist</p>";
    }
    
    // Approach 2: All enrollments for company users
    $company_user_enrollments = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT ue.id) 
         FROM {user_enrolments} ue 
         JOIN {enrol} e ON ue.enrolid = e.id 
         JOIN {course} c ON e.courseid = c.id 
         JOIN {user} u ON ue.userid = u.id
         JOIN {company_users} cu ON u.id = cu.userid
         WHERE cu.companyid = ? AND ue.status = 0 AND e.status = 0 AND u.deleted = 0 AND c.visible = 1",
        [$company_id]
    );
    echo "<p><strong>Company User Enrollments:</strong> {$company_user_enrollments}</p>";
    
    // Approach 3: All active enrollments in system
    $all_active_enrollments = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT ue.id) 
         FROM {user_enrolments} ue 
         JOIN {enrol} e ON ue.enrolid = e.id 
         JOIN {course} c ON e.courseid = c.id 
         JOIN {user} u ON ue.userid = u.id
         WHERE ue.status = 0 AND e.status = 0 AND u.deleted = 0 AND c.visible = 1"
    );
    echo "<p><strong>All Active Enrollments in System:</strong> {$all_active_enrollments}</p>";
    
    // Final count
    $final_enrollments_count = max($enrollments_in_company_courses, $company_user_enrollments);
    if ($final_enrollments_count == 0 && $all_active_enrollments > 0) {
        $final_enrollments_count = $all_active_enrollments;
    }
    echo "<p><strong>Final Active Enrollments Count:</strong> {$final_enrollments_count}</p>";
    
    // Show sample enrollments if any exist
    if ($final_enrollments_count > 0) {
        $sample_enrollments = $DB->get_records_sql(
            "SELECT ue.id, u.firstname, u.lastname, c.fullname as course_name, e.status as enrollment_status
             FROM {user_enrolments} ue 
             JOIN {enrol} e ON ue.enrolid = e.id 
             JOIN {course} c ON e.courseid = c.id 
             JOIN {user} u ON ue.userid = u.id
             JOIN {company_users} cu ON u.id = cu.userid
             WHERE cu.companyid = ? AND ue.status = 0 AND e.status = 0 AND u.deleted = 0 AND c.visible = 1
             ORDER BY u.lastname, u.firstname
             LIMIT 5",
            [$company_id]
        );
        
        if ($sample_enrollments) {
            echo "<h4>Sample Active Enrollments:</h4>";
            echo "<table border='1' cellpadding='5' cellspacing='0'>";
            echo "<tr><th>User</th><th>Course</th><th>Enrollment Status</th></tr>";
            foreach ($sample_enrollments as $enrollment) {
                echo "<tr>";
                echo "<td>{$enrollment->firstname} {$enrollment->lastname}</td>";
                echo "<td>{$enrollment->course_name}</td>";
                echo "<td>" . ($enrollment->enrollment_status == 0 ? 'Active' : 'Inactive') . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        }
    }
    
} else {
    echo "<h3>Error</h3>";
    echo "<p>No company found for this user. User may not be a company manager.</p>";
    
    // Check if user has companymanager role
    $has_role = $DB->record_exists_sql(
        "SELECT 1 FROM {role_assignments} ra 
         JOIN {role} r ON ra.roleid = r.id 
         WHERE ra.userid = ? AND r.shortname = 'companymanager'",
        [$USER->id]
    );
    
    echo "<p><strong>Has companymanager role:</strong> " . ($has_role ? 'Yes' : 'No') . "</p>";
}

// Check company_users table structure
echo "<h3>Database Table Check</h3>";
$table_exists = $DB->get_manager()->table_exists('company_users');
echo "<p><strong>company_users table exists:</strong> " . ($table_exists ? 'Yes' : 'No') . "</p>";

if ($table_exists) {
    // Show sample company_users records
    $sample_records = $DB->get_records_sql(
        "SELECT cu.*, u.username, u.firstname, u.lastname 
         FROM {company_users} cu 
         JOIN {user} u ON cu.userid = u.id 
         WHERE cu.educator = 1 
         LIMIT 5"
    );
    
    if ($sample_records) {
        echo "<h4>Sample Educator Records:</h4>";
        echo "<table border='1' cellpadding='5' cellspacing='0'>";
        echo "<tr><th>User ID</th><th>Company ID</th><th>Username</th><th>Name</th><th>Educator</th><th>Manager Type</th></tr>";
        foreach ($sample_records as $record) {
            echo "<tr>";
            echo "<td>{$record->userid}</td>";
            echo "<td>{$record->companyid}</td>";
            echo "<td>{$record->username}</td>";
            echo "<td>{$record->firstname} {$record->lastname}</td>";
            echo "<td>{$record->educator}</td>";
            echo "<td>{$record->managertype}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p><em>No educator records found in company_users table.</em></p>";
    }
}

echo "<hr>";
echo "<p><a href='{$CFG->wwwroot}/my/'>← Back to Dashboard</a></p>";
?>
