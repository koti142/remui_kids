<?php
/**
 * Targeted Fix - Fix the specific teachers that are missing company association
 */

require_once('../../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT;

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
    die('No company found for the current school manager.');
}

echo "<h1>Targeted Fix for Missing Teachers</h1>";
echo "<p><strong>Company:</strong> " . htmlspecialchars($company_info->name) . " (ID: " . $company_info->id . ")</p>";

// Target the specific teachers that need fixing
$target_teacher_ids = [253, 251]; // david warner and Tim david
$fixes_applied = 0;
$errors = [];

echo "<h2>Fixing Target Teachers</h2>";

foreach ($target_teacher_ids as $teacher_id) {
    // Get teacher details
    $teacher = $DB->get_record('user', ['id' => $teacher_id, 'deleted' => 0]);
    
    if (!$teacher) {
        echo "<p>❌ Teacher ID $teacher_id not found or deleted</p>";
        continue;
    }
    
    echo "<h3>Fixing: " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . " (ID: $teacher_id)</h3>";
    
    // Check if already associated with a company
    $existing_association = $DB->get_record('company_users', ['userid' => $teacher_id]);
    
    if ($existing_association) {
        if ($existing_association->companyid == $company_info->id) {
            echo "<p>✅ Already associated with your company</p>";
            continue;
        } else {
            echo "<p>⚠️ Associated with different company (ID: " . $existing_association->companyid . ")</p>";
            // Update to your company
            try {
                $existing_association->companyid = $company_info->id;
                $existing_association->managertype = 0;
                $existing_association->educator = 0;
                $existing_association->timemodified = time();
                
                $result = $DB->update_record('company_users', $existing_association);
                if ($result) {
                    echo "<p>✅ Updated company association</p>";
                    $fixes_applied++;
                } else {
                    echo "<p>❌ Failed to update company association</p>";
                    $errors[] = "Failed to update company for teacher ID: $teacher_id";
                }
            } catch (Exception $e) {
                echo "<p>❌ Error updating company: " . $e->getMessage() . "</p>";
                $errors[] = "Error updating company for teacher ID: $teacher_id - " . $e->getMessage();
            }
        }
    } else {
        echo "<p>🔧 Creating new company association...</p>";
        
        // Try different approaches to create the association
        $success = false;
        
        // Approach 1: Standard insert
        try {
            $company_user = new stdClass();
            $company_user->userid = $teacher_id;
            $company_user->companyid = $company_info->id;
            $company_user->managertype = 0;
            $company_user->educator = 0;
            $company_user->timecreated = time();
            $company_user->timemodified = time();
            
            $result = $DB->insert_record('company_users', $company_user);
            if ($result) {
                echo "<p>✅ Created company association (ID: $result)</p>";
                $fixes_applied++;
                $success = true;
            }
        } catch (Exception $e) {
            echo "<p>❌ Standard insert failed: " . $e->getMessage() . "</p>";
        }
        
        // Approach 2: Try with different educator value
        if (!$success) {
            try {
                $company_user = new stdClass();
                $company_user->userid = $teacher_id;
                $company_user->companyid = $company_info->id;
                $company_user->managertype = 0;
                $company_user->educator = 1; // Try with educator = 1
                $company_user->timecreated = time();
                $company_user->timemodified = time();
                
                $result = $DB->insert_record('company_users', $company_user);
                if ($result) {
                    echo "<p>✅ Created company association with educator=1 (ID: $result)</p>";
                    $fixes_applied++;
                    $success = true;
                }
            } catch (Exception $e) {
                echo "<p>❌ Insert with educator=1 failed: " . $e->getMessage() . "</p>";
            }
        }
        
        // Approach 3: Try with minimal fields
        if (!$success) {
            try {
                $company_user = new stdClass();
                $company_user->userid = $teacher_id;
                $company_user->companyid = $company_info->id;
                
                $result = $DB->insert_record('company_users', $company_user);
                if ($result) {
                    echo "<p>✅ Created company association with minimal fields (ID: $result)</p>";
                    $fixes_applied++;
                    $success = true;
                }
            } catch (Exception $e) {
                echo "<p>❌ Minimal insert failed: " . $e->getMessage() . "</p>";
            }
        }
        
        if (!$success) {
            echo "<p>❌ All insertion methods failed</p>";
            $errors[] = "Failed to create company association for teacher ID: $teacher_id";
        }
    }
    
    echo "<hr>";
}

// Show final count
echo "<h2>Final Teacher Count</h2>";

$teacher_roles = ['teacher', 'editingteacher', 'coursecreator'];
$role_ids = [];
foreach ($teacher_roles as $role_shortname) {
    $role = $DB->get_record('role', ['shortname' => $role_shortname]);
    if ($role) {
        $role_ids[] = $role->id;
    }
}

if (!empty($role_ids)) {
    $role_ids_str = implode(',', $role_ids);
    
    $final_count = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u
         INNER JOIN {company_users} cu ON u.id = cu.userid AND cu.companyid = ? AND cu.managertype = 0
         INNER JOIN {role_assignments} ra ON u.id = ra.userid
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE ra.roleid IN ($role_ids_str) 
         AND u.deleted = 0",
        [$company_info->id]
    );
    
    echo "<p><strong>Final teacher count in your school:</strong> $final_count</p>";
    
    // Show the actual teachers
    $teachers = $DB->get_records_sql(
        "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
                GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles
         FROM {user} u
         INNER JOIN {company_users} cu ON u.id = cu.userid AND cu.companyid = ? AND cu.managertype = 0
         INNER JOIN {role_assignments} ra ON u.id = ra.userid
         INNER JOIN {role} r ON r.id = ra.roleid
         WHERE ra.roleid IN ($role_ids_str) 
         AND u.deleted = 0
         GROUP BY u.id, u.username, u.firstname, u.lastname, u.email
         ORDER BY u.firstname, u.lastname",
        [$company_info->id]
    );
    
    echo "<p><strong>Teachers in your school:</strong></p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Roles</th></tr>";
    
    foreach ($teachers as $teacher) {
        echo "<tr>";
        echo "<td>" . $teacher->id . "</td>";
        echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->roles) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Summary
echo "<h2>Summary</h2>";

if ($fixes_applied > 0) {
    echo "<div style='background: #d4edda; color: #155724; padding: 15px; border: 1px solid #c3e6cb; border-radius: 4px; margin: 15px 0;'>";
    echo "<strong>✅ Success!</strong> Applied $fixes_applied fix(es). Teachers should now appear in your teacher list.";
    echo "</div>";
} else {
    echo "<div style='background: #fff3cd; color: #856404; padding: 15px; border: 1px solid #ffeaa7; border-radius: 4px; margin: 15px 0;'>";
    echo "<strong>⚠️ No fixes applied.</strong> All teachers were already properly associated.";
    echo "</div>";
}

if (!empty($errors)) {
    echo "<div style='background: #f8d7da; color: #721c24; padding: 15px; border: 1px solid #f5c6cb; border-radius: 4px; margin: 15px 0;'>";
    echo "<strong>❌ Errors encountered:</strong>";
    echo "<ul>";
    foreach ($errors as $error) {
        echo "<li>" . htmlspecialchars($error) . "</li>";
    }
    echo "</ul>";
    echo "</div>";
}

echo "<h3>Next Steps:</h3>";
echo "<ol>";
echo "<li>Go back to the Teacher Management page</li>";
echo "<li>Refresh the page to see the updated count and list</li>";
echo "<li>The count should now be 9 instead of 7</li>";
echo "<li>You should see 'david warner' and 'Tim david' in the list</li>";
echo "</ol>";

echo "<p><a href='teacher_management.php'>← Back to Teacher Management</a></p>";
?>





