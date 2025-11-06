<?php
/**
 * Fix Student Associations - Associate existing students with the school
 */

require_once('../../../config.php');
require_login();

global $USER, $DB, $CFG;

// Check if user has company manager role
$companymanagerrole = $DB->get_record('role', ['shortname' => 'companymanager']);
$is_company_manager = false;

if ($companymanagerrole) {
    $context = context_system::instance();
    $is_company_manager = user_has_role_assignment($USER->id, $companymanagerrole->id, $context->id);
}

if (!$is_company_manager) {
    die('Access denied. School manager role required.');
}

// Get company info
$company_info = $DB->get_record_sql(
    "SELECT c.* 
     FROM {company} c 
     JOIN {company_users} cu ON c.id = cu.companyid 
     WHERE cu.userid = ? AND cu.managertype = 1",
    [$USER->id]
);

if (!$company_info) {
    die('No company found for current user.');
}

echo "<h1>Fix Student Associations</h1>";
echo "<p><strong>Company:</strong> {$company_info->name} (ID: {$company_info->id})</p>";

// Find students with student role who are not in company_users
$students_to_fix = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, u.email
     FROM {user} u
     INNER JOIN {role_assignments} ra ON ra.userid = u.id
     INNER JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'student'
     LEFT JOIN {company_users} cu ON cu.userid = u.id AND cu.companyid = ?
     WHERE u.deleted = 0 AND cu.userid IS NULL
     ORDER BY u.timecreated DESC",
    [$company_info->id]
);

echo "<h2>Students to Fix</h2>";
echo "<p>Found " . count($students_to_fix) . " students with 'student' role who are not associated with this company.</p>";

if ($students_to_fix) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Action</th></tr>";
    
    foreach ($students_to_fix as $student) {
        echo "<tr>";
        echo "<td>{$student->id}</td>";
        echo "<td>{$student->username}</td>";
        echo "<td>{$student->firstname} {$student->lastname}</td>";
        echo "<td>{$student->email}</td>";
        echo "<td>";
        
        // Check if already exists
        $existing = $DB->get_record('company_users', [
            'userid' => $student->id,
            'companyid' => $company_info->id
        ]);
        
        if ($existing) {
            echo "<span style='color: green;'>Already associated</span>";
        } else {
            echo "<a href='?action=fix&user_id={$student->id}' style='color: blue;'>Fix Association</a>";
        }
        
        echo "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Handle fix action
    if (isset($_GET['action']) && $_GET['action'] === 'fix' && isset($_GET['user_id'])) {
        $user_id = (int)$_GET['user_id'];
        
        try {
            // Check if user exists and has student role
            $user = $DB->get_record('user', ['id' => $user_id, 'deleted' => 0]);
            if (!$user) {
                throw new Exception('User not found');
            }
            
            $has_student_role = $DB->record_exists_sql(
                "SELECT 1 FROM {role_assignments} ra
                 JOIN {role} r ON ra.roleid = r.id
                 WHERE ra.userid = ? AND r.shortname = 'student'",
                [$user_id]
            );
            
            if (!$has_student_role) {
                throw new Exception('User does not have student role');
            }
            
            // Check if already associated
            $existing = $DB->get_record('company_users', [
                'userid' => $user_id,
                'companyid' => $company_info->id
            ]);
            
            if ($existing) {
                echo "<p style='color: orange;'>User is already associated with this company.</p>";
            } else {
                // Create company association
                $company_user = new stdClass();
                $company_user->userid = $user_id;
                $company_user->companyid = $company_info->id;
                $company_user->managertype = 0; // Regular user, not manager
                $company_user->educator = 0; // Student, not educator
                $company_user->timecreated = time();
                $company_user->timemodified = time();
                
                $company_user_id = $DB->insert_record('company_users', $company_user);
                
                if ($company_user_id) {
                    echo "<p style='color: green;'>✅ Successfully associated user {$user->username} with company {$company_info->name}.</p>";
                    
                    // Verify the association
                    $verify = $DB->get_record('company_users', [
                        'userid' => $user_id,
                        'companyid' => $company_info->id
                    ]);
                    
                    if ($verify) {
                        echo "<p style='color: green;'>✅ Verification successful - association confirmed.</p>";
                    } else {
                        echo "<p style='color: red;'>❌ Verification failed - association not found.</p>";
                    }
                } else {
                    echo "<p style='color: red;'>❌ Failed to create company association.</p>";
                }
            }
            
        } catch (Exception $e) {
            echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
        }
        
        echo "<p><a href='?'>Refresh Page</a></p>";
    }
    
    // Bulk fix option
    if (count($students_to_fix) > 0) {
        echo "<h3>Bulk Fix</h3>";
        echo "<p><a href='?action=bulk_fix' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Fix All Students</a></p>";
        
        if (isset($_GET['action']) && $_GET['action'] === 'bulk_fix') {
            echo "<h3>Bulk Fix Results</h3>";
            $success_count = 0;
            $error_count = 0;
            
            foreach ($students_to_fix as $student) {
                try {
                    // Check if already exists
                    $existing = $DB->get_record('company_users', [
                        'userid' => $student->id,
                        'companyid' => $company_info->id
                    ]);
                    
                    if ($existing) {
                        echo "<p style='color: orange;'>User {$student->username} already associated.</p>";
                        continue;
                    }
                    
                    // Create company association
                    $company_user = new stdClass();
                    $company_user->userid = $student->id;
                    $company_user->companyid = $company_info->id;
                    $company_user->managertype = 0;
                    $company_user->educator = 0;
                    $company_user->timecreated = time();
                    $company_user->timemodified = time();
                    
                    $company_user_id = $DB->insert_record('company_users', $company_user);
                    
                    if ($company_user_id) {
                        echo "<p style='color: green;'>✅ Fixed: {$student->username}</p>";
                        $success_count++;
                    } else {
                        echo "<p style='color: red;'>❌ Failed: {$student->username}</p>";
                        $error_count++;
                    }
                    
                } catch (Exception $e) {
                    echo "<p style='color: red;'>❌ Error for {$student->username}: " . $e->getMessage() . "</p>";
                    $error_count++;
                }
            }
            
            echo "<h4>Summary</h4>";
            echo "<p><strong>Successfully fixed:</strong> {$success_count} students</p>";
            echo "<p><strong>Errors:</strong> {$error_count} students</p>";
        }
    }
    
} else {
    echo "<p style='color: green;'>✅ All students with 'student' role are already properly associated with this company.</p>";
}

echo "<p><a href='../student_management.php'>Back to Student Management</a></p>";
echo "<p><a href='debug_student_association.php'>Debug Student Association</a></p>";
?>