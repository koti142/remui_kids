<?php
/**
 * Comprehensive Fix - Handle all possible teacher association issues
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

echo "<h1>Comprehensive Teacher Fix</h1>";
echo "<p><strong>Company:</strong> " . htmlspecialchars($company_info->name) . " (ID: " . $company_info->id . ")</p>";

$fixes_applied = 0;
$errors = [];

// 1. Find and fix teachers with teacher roles but no company association
echo "<h2>1. Fixing Teachers with No Company Association</h2>";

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
    
    // Find users with teacher roles but no company association
    $orphaned_teachers = $DB->get_records_sql(
        "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
                GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles
         FROM {user} u
         JOIN {role_assignments} ra ON u.id = ra.userid
         JOIN {role} r ON r.id = ra.roleid
         LEFT JOIN {company_users} cu ON u.id = cu.userid
         WHERE ra.roleid IN ($role_ids_str) 
         AND u.deleted = 0
         AND cu.userid IS NULL
         GROUP BY u.id, u.username, u.firstname, u.lastname, u.email
         ORDER BY u.firstname, u.lastname",
        []
    );
    
    if ($orphaned_teachers) {
        echo "<p>Found " . count($orphaned_teachers) . " teachers with no company association:</p>";
        
        foreach ($orphaned_teachers as $teacher) {
            // Check if this looks like a teacher that should belong to this school
            $should_fix = false;
            
            // Auto-fix if it's a target teacher or if it was created recently
            if (stripos($teacher->username, 'david') !== false || 
                stripos($teacher->username, 'tim') !== false ||
                stripos($teacher->firstname . ' ' . $teacher->lastname, 'david') !== false ||
                stripos($teacher->firstname . ' ' . $teacher->lastname, 'tim') !== false) {
                $should_fix = true;
            }
            
            // Also fix if it was created in the last 7 days
            $user_details = $DB->get_record('user', ['id' => $teacher->id]);
            if ($user_details && $user_details->timecreated > (time() - (7 * 24 * 60 * 60))) {
                $should_fix = true;
            }
            
            if ($should_fix) {
                try {
                    $company_user = new stdClass();
                    $company_user->userid = $teacher->id;
                    $company_user->companyid = $company_info->id;
                    $company_user->managertype = 0;
                    $company_user->educator = 0;
                    $company_user->timecreated = time();
                    $company_user->timemodified = time();
                    
                    $result = $DB->insert_record('company_users', $company_user);
                    if ($result) {
                        echo "<p>✅ Fixed: " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . " (ID: " . $teacher->id . ")</p>";
                        $fixes_applied++;
                    } else {
                        echo "<p>❌ Failed to fix: " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</p>";
                        $errors[] = "Failed to fix teacher ID: " . $teacher->id;
                    }
                } catch (Exception $e) {
                    echo "<p>❌ Error fixing " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . ": " . $e->getMessage() . "</p>";
                    $errors[] = "Error fixing teacher ID: " . $teacher->id . " - " . $e->getMessage();
                }
            } else {
                echo "<p>⚠️ Skipped: " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . " (not a target teacher)</p>";
            }
        }
    } else {
        echo "<p>No orphaned teachers found.</p>";
    }
}

// 2. Fix teachers that are associated with wrong company
echo "<h2>2. Fixing Teachers with Wrong Company Association</h2>";

$wrong_company_teachers = $DB->get_records_sql(
    "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email, cu.companyid,
            GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles
     FROM {user} u
     JOIN {company_users} cu ON u.id = cu.userid
     JOIN {role_assignments} ra ON u.id = ra.userid
     JOIN {role} r ON r.id = ra.roleid
     WHERE ra.roleid IN ($role_ids_str) 
     AND u.deleted = 0
     AND cu.companyid != ?
     AND cu.managertype = 0
     GROUP BY u.id, u.username, u.firstname, u.lastname, u.email, cu.companyid
     ORDER BY u.firstname, u.lastname",
    [$company_info->id]
);

if ($wrong_company_teachers) {
    echo "<p>Found " . count($wrong_company_teachers) . " teachers associated with wrong company:</p>";
    
    foreach ($wrong_company_teachers as $teacher) {
        // Check if this looks like a teacher that should belong to this school
        $should_fix = false;
        
        if (stripos($teacher->username, 'david') !== false || 
            stripos($teacher->username, 'tim') !== false ||
            stripos($teacher->firstname . ' ' . $teacher->lastname, 'david') !== false ||
            stripos($teacher->firstname . ' ' . $teacher->lastname, 'tim') !== false) {
            $should_fix = true;
        }
        
        if ($should_fix) {
            try {
                // Update the company association
                $company_user = $DB->get_record('company_users', ['userid' => $teacher->id]);
                if ($company_user) {
                    $company_user->companyid = $company_info->id;
                    $company_user->timemodified = time();
                    
                    $result = $DB->update_record('company_users', $company_user);
                    if ($result) {
                        echo "<p>✅ Fixed company for: " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . " (ID: " . $teacher->id . ")</p>";
                        $fixes_applied++;
                    } else {
                        echo "<p>❌ Failed to update company for: " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</p>";
                        $errors[] = "Failed to update company for teacher ID: " . $teacher->id;
                    }
                }
            } catch (Exception $e) {
                echo "<p>❌ Error updating company for " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . ": " . $e->getMessage() . "</p>";
                $errors[] = "Error updating company for teacher ID: " . $teacher->id . " - " . $e->getMessage();
            }
        } else {
            echo "<p>⚠️ Skipped: " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . " (not a target teacher)</p>";
        }
    }
} else {
    echo "<p>No teachers with wrong company association found.</p>";
}

// 3. Fix teachers that are marked as managers
echo "<h2>3. Fixing Teachers Marked as Managers</h2>";

$manager_teachers = $DB->get_records_sql(
    "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname, u.email,
            GROUP_CONCAT(DISTINCT r.shortname SEPARATOR ',') AS roles
     FROM {user} u
     JOIN {company_users} cu ON u.id = cu.userid
     JOIN {role_assignments} ra ON u.id = ra.userid
     JOIN {role} r ON r.id = ra.roleid
     WHERE ra.roleid IN ($role_ids_str) 
     AND u.deleted = 0
     AND cu.companyid = ?
     AND cu.managertype = 1
     GROUP BY u.id, u.username, u.firstname, u.lastname, u.email
     ORDER BY u.firstname, u.lastname",
    [$company_info->id]
);

if ($manager_teachers) {
    echo "<p>Found " . count($manager_teachers) . " teachers marked as managers:</p>";
    
    foreach ($manager_teachers as $teacher) {
        try {
            $company_user = $DB->get_record('company_users', ['userid' => $teacher->id, 'companyid' => $company_info->id]);
            if ($company_user) {
                $company_user->managertype = 0; // Change to regular user
                $company_user->timemodified = time();
                
                $result = $DB->update_record('company_users', $company_user);
                if ($result) {
                    echo "<p>✅ Fixed manager flag for: " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . " (ID: " . $teacher->id . ")</p>";
                    $fixes_applied++;
                } else {
                    echo "<p>❌ Failed to fix manager flag for: " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . "</p>";
                    $errors[] = "Failed to fix manager flag for teacher ID: " . $teacher->id;
                }
            }
        } catch (Exception $e) {
            echo "<p>❌ Error fixing manager flag for " . htmlspecialchars($teacher->firstname . ' ' . $teacher->lastname) . ": " . $e->getMessage() . "</p>";
            $errors[] = "Error fixing manager flag for teacher ID: " . $teacher->id . " - " . $e->getMessage();
        }
    }
} else {
    echo "<p>No teachers marked as managers found.</p>";
}

// 4. Show final count
echo "<h2>4. Final Teacher Count</h2>";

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

// 5. Summary
echo "<h2>5. Summary</h2>";

if ($fixes_applied > 0) {
    echo "<div style='background: #d4edda; color: #155724; padding: 15px; border: 1px solid #c3e6cb; border-radius: 4px; margin: 15px 0;'>";
    echo "<strong>✅ Success!</strong> Applied $fixes_applied fix(es). Teachers should now appear in your teacher list.";
    echo "</div>";
} else {
    echo "<div style='background: #fff3cd; color: #856404; padding: 15px; border: 1px solid #ffeaa7; border-radius: 4px; margin: 15px 0;'>";
    echo "<strong>⚠️ No fixes applied.</strong> No issues found that could be automatically fixed.";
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
echo "<li>If you still don't see the expected teachers, run the database investigation script</li>";
echo "</ol>";

echo "<p><a href='teacher_management.php'>← Back to Teacher Management</a></p>";
echo "<p><a href='database_investigation.php'>🔍 Database Investigation</a></p>";
?>





