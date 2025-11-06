<?php
/**
 * Debug New Teachers - Check why newly added teachers aren't showing in school manager view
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

echo "<h1>Debug New Teachers Issue</h1>";
echo "<p><strong>School Manager:</strong> " . htmlspecialchars(fullname($USER)) . " (ID: " . $USER->id . ")</p>";
echo "<p><strong>Company:</strong> " . htmlspecialchars($company_info->name) . " (ID: " . $company_info->id . ")</p>";

// Check for the specific teachers mentioned in the images
$target_teachers = ['davidwarner', 'tim.david', 'david warner', 'Tim david'];

echo "<h2>1. Search for Target Teachers by Username/Name</h2>";
foreach ($target_teachers as $target) {
    $users = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, u.email, u.deleted, u.suspended
         FROM {user} u
         WHERE (u.username LIKE ? OR CONCAT(u.firstname, ' ', u.lastname) LIKE ?) AND u.deleted = 0",
        ['%' . $target . '%', '%' . $target . '%']
    );
    
    if ($users) {
        echo "<h3>Found users matching '$target':</h3>";
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Deleted</th><th>Suspended</th></tr>";
        foreach ($users as $user) {
            echo "<tr>";
            echo "<td>" . $user->id . "</td>";
            echo "<td>" . htmlspecialchars($user->username) . "</td>";
            echo "<td>" . htmlspecialchars($user->firstname . ' ' . $user->lastname) . "</td>";
            echo "<td>" . htmlspecialchars($user->email) . "</td>";
            echo "<td>" . ($user->deleted ? 'Yes' : 'No') . "</td>";
            echo "<td>" . ($user->suspended ? 'Yes' : 'No') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>No users found matching '$target'</p>";
    }
}

echo "<h2>2. Check Company Association for Target Teachers</h2>";
foreach ($target_teachers as $target) {
    $users = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, u.email
         FROM {user} u
         WHERE (u.username LIKE ? OR CONCAT(u.firstname, ' ', u.lastname) LIKE ?) AND u.deleted = 0",
        ['%' . $target . '%', '%' . $target . '%']
    );
    
    foreach ($users as $user) {
        echo "<h3>User: " . htmlspecialchars($user->firstname . ' ' . $user->lastname) . " (ID: " . $user->id . ")</h3>";
        
        // Check company_users association
        $company_user = $DB->get_record('company_users', ['userid' => $user->id]);
        if ($company_user) {
            echo "<p><strong>Company Association:</strong> Company ID " . $company_user->companyid . ", Manager Type: " . $company_user->managertype . ", Educator: " . $company_user->educator . "</p>";
            
            // Get company name
            $company = $DB->get_record('company', ['id' => $company_user->companyid]);
            if ($company) {
                echo "<p><strong>Company Name:</strong> " . htmlspecialchars($company->name) . "</p>";
            }
        } else {
            echo "<p><strong>Company Association:</strong> NOT FOUND - User is not associated with any company!</p>";
        }
        
        // Check role assignments
        $role_assignments = $DB->get_records_sql(
            "SELECT r.shortname, ra.roleid, ra.contextid
             FROM {role_assignments} ra
             JOIN {role} r ON r.id = ra.roleid
             WHERE ra.userid = ?",
            [$user->id]
        );
        
        if ($role_assignments) {
            echo "<p><strong>Role Assignments:</strong> ";
            $roles = [];
            foreach ($role_assignments as $assignment) {
                $roles[] = $assignment->shortname . " (ID: " . $assignment->roleid . ", Context: " . $assignment->contextid . ")";
            }
            echo implode(', ', $roles) . "</p>";
        } else {
            echo "<p><strong>Role Assignments:</strong> NONE FOUND!</p>";
        }
        
        // Check if this user would appear in school manager's teacher list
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
            $would_appear = $DB->record_exists_sql(
                "SELECT 1 FROM {user} u
                 INNER JOIN {company_users} cu ON u.id = cu.userid
                 INNER JOIN {role_assignments} ra ON u.id = ra.userid
                 INNER JOIN {role} r ON r.id = ra.roleid
                 WHERE u.id = ? 
                 AND cu.companyid = ? 
                 AND ra.roleid IN ($role_ids_str) 
                 AND u.deleted = 0
                 AND cu.managertype = 0",
                [$user->id, $company_info->id]
            );
            
            if ($would_appear) {
                echo "<p><strong>Would appear in school manager list:</strong> YES ✅</p>";
            } else {
                echo "<p><strong>Would appear in school manager list:</strong> NO ❌</p>";
                
                // Diagnose why not
                echo "<p><strong>Diagnosis:</strong></p>";
                echo "<ul>";
                
                if (!$company_user) {
                    echo "<li>❌ User not in company_users table</li>";
                } elseif ($company_user->companyid != $company_info->id) {
                    echo "<li>❌ User belongs to different company (ID: " . $company_user->companyid . " vs expected: " . $company_info->id . ")</li>";
                } elseif ($company_user->managertype == 1) {
                    echo "<li>❌ User is marked as manager (managertype = 1)</li>";
                } else {
                    echo "<li>✅ User company association is correct</li>";
                }
                
                if (empty($role_assignments)) {
                    echo "<li>❌ User has no role assignments</li>";
                } else {
                    $has_teacher_role = false;
                    foreach ($role_assignments as $assignment) {
                        if (in_array($assignment->roleid, $role_ids)) {
                            $has_teacher_role = true;
                            break;
                        }
                    }
                    if ($has_teacher_role) {
                        echo "<li>✅ User has teacher role assignment</li>";
                    } else {
                        echo "<li>❌ User has no teacher role assignment</li>";
                    }
                }
                
                echo "</ul>";
            }
        }
        
        echo "<hr>";
    }
}

echo "<h2>3. Recent Teacher Additions (Last 24 hours)</h2>";
$recent_teachers = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, u.email, u.timecreated
     FROM {user} u
     WHERE u.timecreated > ? AND u.deleted = 0
     ORDER BY u.timecreated DESC",
    [time() - 86400] // Last 24 hours
);

if ($recent_teachers) {
    echo "<p>Found " . count($recent_teachers) . " users created in the last 24 hours:</p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Created</th><th>Company</th><th>Roles</th></tr>";
    
    foreach ($recent_teachers as $teacher) {
        echo "<tr>";
        echo "<td>" . $teacher->id . "</td>";
        echo "<td>" . htmlspecialchars($teacher->username) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</td>";
        echo "<td>" . htmlspecialchars($teacher->email) . "</td>";
        echo "<td>" . date('Y-m-d H:i:s', $teacher->timecreated) . "</td>";
        
        // Check company association
        $company_user = $DB->get_record('company_users', ['userid' => $teacher->id]);
        if ($company_user) {
            $company = $DB->get_record('company', ['id' => $company_user->companyid]);
            echo "<td>" . ($company ? htmlspecialchars($company->name) : 'Unknown') . " (ID: " . $company_user->companyid . ")</td>";
        } else {
            echo "<td>❌ No company association</td>";
        }
        
        // Check roles
        $roles = $DB->get_records_sql(
            "SELECT r.shortname
             FROM {role_assignments} ra
             JOIN {role} r ON r.id = ra.roleid
             WHERE ra.userid = ?",
            [$teacher->id]
        );
        $role_names = array_column($roles, 'shortname');
        echo "<td>" . implode(', ', $role_names) . "</td>";
        
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No users created in the last 24 hours.</p>";
}

echo "<h2>4. Summary</h2>";
echo "<p>This debug script helps identify why newly added teachers aren't appearing in the school manager's teacher list.</p>";
echo "<p>Common issues:</p>";
echo "<ul>";
echo "<li><strong>Missing Company Association:</strong> Teacher created but not added to company_users table</li>";
echo "<li><strong>Wrong Company:</strong> Teacher associated with different company</li>";
echo "<li><strong>Missing Role Assignment:</strong> Teacher created but no teacher role assigned</li>";
echo "<li><strong>Manager Flag:</strong> Teacher marked as manager instead of regular user</li>";
echo "</ul>";

echo "<p><a href='teacher_management.php'>← Back to Teacher Management</a></p>";
?>





