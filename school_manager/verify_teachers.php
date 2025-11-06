<?php
/**
 * Verify Teachers - Check exactly which teachers belong to your school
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

echo "<h1>Verify Teachers in Your School</h1>";
echo "<p><strong>Company:</strong> " . htmlspecialchars($company_info->name) . " (ID: " . $company_info->id . ")</p>";

// Get ALL users in your company (not just teachers)
echo "<h2>All Users in Your Company</h2>";

$all_company_users = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, u.email, u.suspended, u.deleted,
            cu.managertype, cu.educator, cu.timecreated as company_joined
     FROM {user} u
     INNER JOIN {company_users} cu ON u.id = cu.userid
     WHERE cu.companyid = ? 
     AND u.deleted = 0
     ORDER BY u.firstname, u.lastname",
    [$company_info->id]
);

echo "<p><strong>Total users in your company:</strong> " . count($all_company_users) . "</p>";

echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Manager</th><th>Educator</th><th>Joined</th><th>Status</th></tr>";

foreach ($all_company_users as $user) {
    $status = $user->suspended ? 'Suspended' : 'Active';
    $manager = $user->managertype ? 'Yes' : 'No';
    $educator = $user->educator ? 'Yes' : 'No';
    $joined = date('Y-m-d H:i:s', $user->company_joined);
    
    echo "<tr>";
    echo "<td>" . $user->id . "</td>";
    echo "<td>" . htmlspecialchars($user->username) . "</td>";
    echo "<td>" . htmlspecialchars($user->firstname . ' ' . $user->lastname) . "</td>";
    echo "<td>" . htmlspecialchars($user->email) . "</td>";
    echo "<td>" . $manager . "</td>";
    echo "<td>" . $educator . "</td>";
    echo "<td>" . $joined . "</td>";
    echo "<td>" . $status . "</td>";
    echo "</tr>";
}
echo "</table>";

// Get only non-manager users (potential teachers)
echo "<h2>Non-Manager Users (Potential Teachers)</h2>";

$non_manager_users = $DB->get_records_sql(
    "SELECT u.id, u.username, u.firstname, u.lastname, u.email, u.suspended,
            cu.educator, cu.timecreated as company_joined
     FROM {user} u
     INNER JOIN {company_users} cu ON u.id = cu.userid
     WHERE cu.companyid = ? 
     AND u.deleted = 0
     AND cu.managertype = 0
     ORDER BY u.firstname, u.lastname",
    [$company_info->id]
);

echo "<p><strong>Non-manager users in your company:</strong> " . count($non_manager_users) . "</p>";

echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>Educator</th><th>Joined</th><th>Status</th></tr>";

foreach ($non_manager_users as $user) {
    $status = $user->suspended ? 'Suspended' : 'Active';
    $educator = $user->educator ? 'Yes' : 'No';
    $joined = date('Y-m-d H:i:s', $user->company_joined);
    
    echo "<tr>";
    echo "<td>" . $user->id . "</td>";
    echo "<td>" . htmlspecialchars($user->username) . "</td>";
    echo "<td>" . htmlspecialchars($user->firstname . ' ' . $user->lastname) . "</td>";
    echo "<td>" . htmlspecialchars($user->email) . "</td>";
    echo "<td>" . $educator . "</td>";
    echo "<td>" . $joined . "</td>";
    echo "<td>" . $status . "</td>";
    echo "</tr>";
}
echo "</table>";

// Check for specific target teachers
echo "<h2>Target Teachers Check</h2>";

$target_teachers = ['david warner', 'Tim david'];
foreach ($target_teachers as $target_name) {
    echo "<h3>Looking for: " . $target_name . "</h3>";
    
    // Check in all users
    $found_users = $DB->get_records_sql(
        "SELECT u.id, u.username, u.firstname, u.lastname, u.email
         FROM {user} u
         WHERE (LOWER(u.username) LIKE ? OR LOWER(CONCAT(u.firstname, ' ', u.lastname)) LIKE ?)
         AND u.deleted = 0",
        ['%' . strtolower($target_name) . '%', '%' . strtolower($target_name) . '%']
    );
    
    if ($found_users) {
        echo "<p>Found " . count($found_users) . " user(s) with similar names:</p>";
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Email</th><th>In Your Company?</th></tr>";
        
        foreach ($found_users as $user) {
            $in_company = $DB->get_record('company_users', ['userid' => $user->id, 'companyid' => $company_info->id]);
            $in_company_text = $in_company ? 'YES (Company ' . $in_company->companyid . ')' : 'NO';
            
            echo "<tr>";
            echo "<td>" . $user->id . "</td>";
            echo "<td>" . htmlspecialchars($user->username) . "</td>";
            echo "<td>" . htmlspecialchars($user->firstname . ' ' . $user->lastname) . "</td>";
            echo "<td>" . htmlspecialchars($user->email) . "</td>";
            echo "<td>" . $in_company_text . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>❌ No users found with name containing: " . $target_name . "</p>";
    }
}

echo "<h2>Summary</h2>";
echo "<p>This verification shows exactly which users belong to your company.</p>";
echo "<p>If you see 9 users in the 'Non-Manager Users' section, that's your correct teacher count.</p>";
echo "<p>If 'david warner' and 'Tim david' are not in your company, they need to be added to the company_users table.</p>";

echo "<p><a href='teacher_management.php'>← Back to Teacher Management</a></p>";
echo "<p><a href='targeted_fix.php'>🔧 Run Targeted Fix</a></p>";
?>





