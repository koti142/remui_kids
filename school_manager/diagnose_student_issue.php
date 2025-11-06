<?php
/**
 * Diagnose Student Issue - Check why students aren't appearing in student management
 */

require_once('../../../config.php');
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

// Set page context
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/theme/remui_kids/school_manager/diagnose_student_issue.php'));
$PAGE->set_title('Diagnose Student Issue');
$PAGE->set_heading('Diagnose Student Issue');
$PAGE->set_pagelayout('admin');

echo $OUTPUT->header();

echo "<div style='max-width: 1200px; margin: 0 auto; padding: 20px;'>";
echo "<h1>🔍 Student Issue Diagnosis</h1>";

// Get company information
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

if (!$company_info) {
    echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
    echo "<h3>❌ No Company Found</h3>";
    echo "<p>No company information found for the current school manager. This is required for student management.</p>";
    echo "</div>";
    echo "</div>";
    echo $OUTPUT->footer();
    exit;
}

echo "<div style='background: #e6f3ff; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
echo "<h3>🏫 Company Information</h3>";
echo "<p><strong>Company:</strong> {$company_info->name} (ID: {$company_info->id})</p>";
echo "</div>";

// Check 1: Student role exists
echo "<h2>Step 1: Check Student Role</h2>";
$student_role = $DB->get_record('role', ['shortname' => 'student']);
if ($student_role) {
    echo "✅ <strong>Student role exists</strong> (ID: {$student_role->id}, Name: {$student_role->name})<br>";
} else {
    echo "❌ <strong>Student role NOT found</strong> - This is a critical issue!<br>";
    echo "</div>";
    echo $OUTPUT->footer();
    exit;
}

// Check 2: All users in company
echo "<h2>Step 2: All Users in Your Company</h2>";
$all_company_users = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, u.email, u.suspended, u.deleted, u.confirmed,
            cu.managertype, cu.educator, cu.timecreated as company_joined
     FROM {user} u
     INNER JOIN {company_users} cu ON u.id = cu.userid
     WHERE cu.companyid = ? 
     AND u.deleted = 0
     ORDER BY u.firstname, u.lastname",
    [$company_info->id]
);

echo "<p><strong>Total users in your company:</strong> " . count($all_company_users) . "</p>";

if (!empty($all_company_users)) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%; margin: 10px 0;'>";
    echo "<tr style='background: #f0f0f0;'>";
    echo "<th style='padding: 8px;'>ID</th>";
    echo "<th style='padding: 8px;'>Username</th>";
    echo "<th style='padding: 8px;'>Name</th>";
    echo "<th style='padding: 8px;'>Email</th>";
    echo "<th style='padding: 8px;'>Manager</th>";
    echo "<th style='padding: 8px;'>Educator</th>";
    echo "<th style='padding: 8px;'>Status</th>";
    echo "<th style='padding: 8px;'>Confirmed</th>";
    echo "<th style='padding: 8px;'>Roles</th>";
    echo "</tr>";
    
    foreach ($all_company_users as $user) {
        $status = $user->suspended ? '❌ Suspended' : '✅ Active';
        $confirmed = $user->confirmed ? '✅ Yes' : '❌ No';
        $manager_type = $user->managertype ? '✅ Yes' : '❌ No';
        $educator = $user->educator ? '✅ Yes' : '❌ No';
        
        // Get user roles
        $user_roles = $DB->get_records_sql(
            "SELECT r.shortname, r.name 
             FROM {role_assignments} ra 
             JOIN {role} r ON ra.roleid = r.id 
             WHERE ra.userid = ? AND ra.contextid = ?",
            [$user->id, $context->id]
        );
        
        $role_names = [];
        foreach ($user_roles as $role) {
            $role_names[] = $role->shortname;
        }
        $roles_text = !empty($role_names) ? implode(', ', $role_names) : 'No roles';
        
        // Check if this user should be a student
        $should_be_student = !$user->managertype && !$user->educator;
        $has_student_role = in_array('student', $role_names);
        
        $row_style = '';
        if ($should_be_student && !$has_student_role) {
            $row_style = 'background: #fff3cd;'; // Yellow for missing student role
        } elseif ($should_be_student && $has_student_role) {
            $row_style = 'background: #d4edda;'; // Green for correct student
        }
        
        echo "<tr style='$row_style'>";
        echo "<td style='padding: 8px;'>{$user->id}</td>";
        echo "<td style='padding: 8px;'>{$user->username}</td>";
        echo "<td style='padding: 8px;'>{$user->firstname} {$user->lastname}</td>";
        echo "<td style='padding: 8px;'>{$user->email}</td>";
        echo "<td style='padding: 8px;'>{$manager_type}</td>";
        echo "<td style='padding: 8px;'>{$educator}</td>";
        echo "<td style='padding: 8px;'>{$status}</td>";
        echo "<td style='padding: 8px;'>{$confirmed}</td>";
        echo "<td style='padding: 8px;'>{$roles_text}</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Check 3: Users with student role
echo "<h2>Step 3: Users with Student Role</h2>";
$users_with_student_role = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, u.email
     FROM {user} u
     INNER JOIN {role_assignments} ra ON u.id = ra.userid
     INNER JOIN {role} r ON ra.roleid = r.id
     WHERE r.shortname = 'student' AND ra.contextid = ? AND u.deleted = 0
     ORDER BY u.firstname, u.lastname",
    [$context->id]
);

echo "<p><strong>Total users with student role:</strong> " . count($users_with_student_role) . "</p>";

if (!empty($users_with_student_role)) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%; margin: 10px 0;'>";
    echo "<tr style='background: #f0f0f0;'>";
    echo "<th style='padding: 8px;'>ID</th>";
    echo "<th style='padding: 8px;'>Username</th>";
    echo "<th style='padding: 8px;'>Name</th>";
    echo "<th style='padding: 8px;'>Email</th>";
    echo "<th style='padding: 8px;'>In Your Company?</th>";
    echo "</tr>";
    
    foreach ($users_with_student_role as $user) {
        // Check if this user is in the company
        $in_company = $DB->record_exists('company_users', [
            'userid' => $user->id,
            'companyid' => $company_info->id
        ]);
        
        $in_company_text = $in_company ? '✅ Yes' : '❌ No';
        $row_style = $in_company ? 'background: #d4edda;' : 'background: #f8d7da;';
        
        echo "<tr style='$row_style'>";
        echo "<td style='padding: 8px;'>{$user->id}</td>";
        echo "<td style='padding: 8px;'>{$user->username}</td>";
        echo "<td style='padding: 8px;'>{$user->firstname} {$user->lastname}</td>";
        echo "<td style='padding: 8px;'>{$user->email}</td>";
        echo "<td style='padding: 8px;'>{$in_company_text}</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Check 4: Test the exact query used by student management
echo "<h2>Step 4: Test Student Management Query</h2>";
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
    [$company_info->id]
);

echo "<p><strong>Students found by student management query:</strong> " . count($students) . "</p>";

if (!empty($students)) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%; margin: 10px 0;'>";
    echo "<tr style='background: #f0f0f0;'>";
    echo "<th style='padding: 8px;'>ID</th>";
    echo "<th style='padding: 8px;'>Name</th>";
    echo "<th style='padding: 8px;'>Username</th>";
    echo "<th style='padding: 8px;'>Email</th>";
    echo "<th style='padding: 8px;'>Roles</th>";
    echo "<th style='padding: 8px;'>Status</th>";
    echo "</tr>";
    
    foreach ($students as $student) {
        $status = $student->suspended ? '❌ Suspended' : '✅ Active';
        echo "<tr>";
        echo "<td style='padding: 8px;'>{$student->id}</td>";
        echo "<td style='padding: 8px;'>{$student->firstname} {$student->lastname}</td>";
        echo "<td style='padding: 8px;'>{$student->username}</td>";
        echo "<td style='padding: 8px;'>{$student->email}</td>";
        echo "<td style='padding: 8px;'>{$student->roles}</td>";
        echo "<td style='padding: 8px;'>{$status}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
    echo "<h3>❌ No Students Found</h3>";
    echo "<p>The student management query found no students. This means either:</p>";
    echo "<ul>";
    echo "<li>Students don't have the 'student' role assigned</li>";
    echo "<li>Students aren't properly associated with your company</li>";
    echo "<li>There's an issue with the query itself</li>";
    echo "</ul>";
    echo "</div>";
}

// Summary and recommendations
echo "<h2>📋 Summary & Recommendations</h2>";
echo "<div style='background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 10px 0;'>";

$total_company_users = count($all_company_users);
$total_student_roles = count($users_with_student_role);
$total_found_students = count($students);

echo "<h3>Current Status:</h3>";
echo "<ul>";
echo "<li><strong>Total users in your company:</strong> $total_company_users</li>";
echo "<li><strong>Total users with student role:</strong> $total_student_roles</li>";
echo "<li><strong>Students found by management query:</strong> $total_found_students</li>";
echo "</ul>";

if ($total_found_students == 0 && $total_company_users > 0) {
    echo "<h3>🔧 Recommended Actions:</h3>";
    echo "<ol>";
    echo "<li><strong>Fix missing student roles:</strong> Some users in your company don't have the 'student' role assigned</li>";
    echo "<li><strong>Check company association:</strong> Some users with 'student' role aren't associated with your company</li>";
    echo "<li><strong>Test student creation:</strong> Try adding a new student to see if the issue persists</li>";
    echo "</ol>";
    
    echo "<div style='margin: 20px 0;'>";
    echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/add_student.php' class='btn btn-primary' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Add New Student (Test)</a>";
    echo "<a href='{$CFG->wwwroot}/theme/remui_kids/student_management.php' class='btn btn-secondary' style='background: #6c757d; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Student Management</a>";
    echo "</div>";
} else {
    echo "<h3>✅ Everything looks good!</h3>";
    echo "<p>Students are being found correctly by the management query.</p>";
}

echo "</div>";

echo "</div>";

echo $OUTPUT->footer();
?>


