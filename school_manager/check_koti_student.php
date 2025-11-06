<?php
/**
 * Check Koti Student - Specific diagnostic for koti.student user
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
$PAGE->set_url(new moodle_url('/theme/remui_kids/school_manager/check_koti_student.php'));
$PAGE->set_title('Check Koti Student');
$PAGE->set_heading('Check Koti Student');
$PAGE->set_pagelayout('admin');

echo $OUTPUT->header();

echo "<div style='max-width: 1200px; margin: 0 auto; padding: 20px;'>";
echo "<h1>🔍 Check Koti Student Status</h1>";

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
    echo "<p>No company information found for the current school manager.</p>";
    echo "</div>";
    echo "</div>";
    echo $OUTPUT->footer();
    exit;
}

echo "<div style='background: #e6f3ff; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
echo "<h3>🏫 Company Information</h3>";
echo "<p><strong>Company:</strong> {$company_info->name} (ID: {$company_info->id})</p>";
echo "</div>";

// Check koti.student specifically
echo "<h2>🔍 Checking koti.student (ID: 272)</h2>";

$koti_user = $DB->get_record('user', ['username' => 'koti.student']);
if (!$koti_user) {
    echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
    echo "<h3>❌ User Not Found</h3>";
    echo "<p>User 'koti.student' not found in the database.</p>";
    echo "</div>";
} else {
    echo "<div style='background: #d4edda; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
    echo "<h3>✅ User Found</h3>";
    echo "<p><strong>ID:</strong> {$koti_user->id}</p>";
    echo "<p><strong>Username:</strong> {$koti_user->username}</p>";
    echo "<p><strong>Name:</strong> {$koti_user->firstname} {$koti_user->lastname}</p>";
    echo "<p><strong>Email:</strong> {$koti_user->email}</p>";
    echo "<p><strong>Confirmed:</strong> " . ($koti_user->confirmed ? 'Yes' : 'No') . "</p>";
    echo "<p><strong>Suspended:</strong> " . ($koti_user->suspended ? 'Yes' : 'No') . "</p>";
    echo "<p><strong>Deleted:</strong> " . ($koti_user->deleted ? 'Yes' : 'No') . "</p>";
    echo "</div>";
    
    // Check if koti has student role
    echo "<h3>🎓 Student Role Check</h3>";
    $student_role = $DB->get_record('role', ['shortname' => 'student']);
    if ($student_role) {
        $has_student_role = $DB->record_exists('role_assignments', [
            'userid' => $koti_user->id,
            'roleid' => $student_role->id,
            'contextid' => $context->id
        ]);
        
        if ($has_student_role) {
            echo "<div style='color: green; background: #d4edda; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
            echo "<h4>✅ Has Student Role</h4>";
            echo "<p>koti.student has the 'student' role assigned.</p>";
            echo "</div>";
        } else {
            echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
            echo "<h4>❌ Missing Student Role</h4>";
            echo "<p>koti.student does NOT have the 'student' role assigned.</p>";
            echo "</div>";
        }
    } else {
        echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
        echo "<h4>❌ Student Role Not Found</h4>";
        echo "<p>The 'student' role does not exist in the system.</p>";
        echo "</div>";
    }
    
    // Check if koti is in company_users
    echo "<h3>🏫 Company Association Check</h3>";
    $in_company = $DB->get_record('company_users', [
        'userid' => $koti_user->id,
        'companyid' => $company_info->id
    ]);
    
    if ($in_company) {
        echo "<div style='color: green; background: #d4edda; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
        echo "<h4>✅ In Company</h4>";
        echo "<p>koti.student is associated with your company.</p>";
        echo "<p><strong>Manager Type:</strong> " . ($in_company->managertype ? 'Yes' : 'No') . "</p>";
        echo "<p><strong>Educator:</strong> " . ($in_company->educator ? 'Yes' : 'No') . "</p>";
        echo "<p><strong>Time Created:</strong> " . date('Y-m-d H:i:s', $in_company->timecreated) . "</p>";
        echo "</div>";
    } else {
        echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
        echo "<h4>❌ Not In Company</h4>";
        echo "<p>koti.student is NOT associated with your company.</p>";
        echo "</div>";
    }
    
    // Check all roles for koti
    echo "<h3>👤 All Roles for koti.student</h3>";
    $all_roles = $DB->get_records_sql(
        "SELECT r.shortname, r.name, ra.timemodified
         FROM {role_assignments} ra 
         JOIN {role} r ON ra.roleid = r.id 
         WHERE ra.userid = ? AND ra.contextid = ?
         ORDER BY r.shortname",
        [$koti_user->id, $context->id]
    );
    
    if (!empty($all_roles)) {
        echo "<table border='1' style='border-collapse: collapse; width: 100%; margin: 10px 0;'>";
        echo "<tr style='background: #f0f0f0;'>";
        echo "<th style='padding: 8px;'>Role Shortname</th>";
        echo "<th style='padding: 8px;'>Role Name</th>";
        echo "<th style='padding: 8px;'>Assigned Date</th>";
        echo "</tr>";
        
        foreach ($all_roles as $role) {
            $assigned_date = date('Y-m-d H:i:s', $role->timemodified);
            echo "<tr>";
            echo "<td style='padding: 8px;'>{$role->shortname}</td>";
            echo "<td style='padding: 8px;'>{$role->name}</td>";
            echo "<td style='padding: 8px;'>{$assigned_date}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
        echo "<h4>❌ No Roles Found</h4>";
        echo "<p>koti.student has no roles assigned in the system context.</p>";
        echo "</div>";
    }
}

// Handle fix action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fix_koti'])) {
    echo "<h2>🔧 Fixing koti.student...</h2>";
    
    if ($koti_user) {
        $fixed_issues = [];
        
        // Fix student role if missing
        $student_role = $DB->get_record('role', ['shortname' => 'student']);
        if ($student_role) {
            $has_student_role = $DB->record_exists('role_assignments', [
                'userid' => $koti_user->id,
                'roleid' => $student_role->id,
                'contextid' => $context->id
            ]);
            
            if (!$has_student_role) {
                try {
                    role_assign($student_role->id, $koti_user->id, $context->id);
                    $fixed_issues[] = "✅ Assigned student role";
                } catch (Exception $e) {
                    echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
                    echo "<h4>❌ Error assigning student role</h4>";
                    echo "<p>" . $e->getMessage() . "</p>";
                    echo "</div>";
                }
            } else {
                $fixed_issues[] = "ℹ️ Student role already assigned";
            }
        }
        
        // Fix company association if missing
        $in_company = $DB->get_record('company_users', [
            'userid' => $koti_user->id,
            'companyid' => $company_info->id
        ]);
        
        if (!$in_company) {
            try {
                $company_user = new stdClass();
                $company_user->userid = $koti_user->id;
                $company_user->companyid = $company_info->id;
                $company_user->managertype = 0; // Regular user, not manager
                $company_user->educator = 0; // Student, not educator
                $company_user->timecreated = time();
                $company_user->timemodified = time();
                
                $company_user_id = $DB->insert_record('company_users', $company_user);
                $fixed_issues[] = "✅ Added to company association";
            } catch (Exception $e) {
                echo "<div style='color: red; background: #ffe6e6; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
                echo "<h4>❌ Error adding company association</h4>";
                echo "<p>" . $e->getMessage() . "</p>";
                echo "</div>";
            }
        } else {
            $fixed_issues[] = "ℹ️ Company association already exists";
        }
        
        if (!empty($fixed_issues)) {
            echo "<div style='background: #d4edda; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
            echo "<h3>✅ Fix Complete</h3>";
            echo "<ul>";
            foreach ($fixed_issues as $issue) {
                echo "<li>$issue</li>";
            }
            echo "</ul>";
            echo "</div>";
        }
    }
} else {
    // Show fix button if needed
    if ($koti_user) {
        $student_role = $DB->get_record('role', ['shortname' => 'student']);
        $has_student_role = false;
        $in_company = false;
        
        if ($student_role) {
            $has_student_role = $DB->record_exists('role_assignments', [
                'userid' => $koti_user->id,
                'roleid' => $student_role->id,
                'contextid' => $context->id
            ]);
        }
        
        $in_company = $DB->record_exists('company_users', [
            'userid' => $koti_user->id,
            'companyid' => $company_info->id
        ]);
        
        if (!$has_student_role || !$in_company) {
            echo "<div style='background: #fff3cd; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
            echo "<h3>⚠️ Issues Found</h3>";
            echo "<p>koti.student has some issues that need to be fixed:</p>";
            echo "<ul>";
            if (!$has_student_role) echo "<li>Missing student role</li>";
            if (!$in_company) echo "<li>Not associated with your company</li>";
            echo "</ul>";
            echo "<form method='POST' style='margin-top: 15px;'>";
            echo "<button type='submit' name='fix_koti' style='background: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer;'>🔧 Fix koti.student</button>";
            echo "</form>";
            echo "</div>";
        } else {
            echo "<div style='background: #d4edda; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
            echo "<h3>✅ All Good!</h3>";
            echo "<p>koti.student is properly configured with student role and company association.</p>";
            echo "</div>";
        }
    }
}

echo "<div style='margin: 20px 0;'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/student_management.php' class='btn btn-primary' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>View Student Management</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/add_student.php' class='btn btn-success' style='background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-right: 10px;'>Add New Student</a>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/school_manager/diagnose_student_issue.php' class='btn btn-info' style='background: #17a2b8; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Full Diagnosis</a>";
echo "</div>";

echo "</div>";

echo $OUTPUT->footer();
?>


