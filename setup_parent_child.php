<?php
/**
 * Setup Parent-Child Relationship Helper
 * Use this to quickly link a parent to children
 */

require_once('../../config.php');
require_login();
require_capability('moodle/role:assign', context_system::instance());

global $USER, $DB, $CFG;

// Get parameters
$parent_id = optional_param('parent_id', 0, PARAM_INT);
$child_id = optional_param('child_id', 0, PARAM_INT);
$company_id = optional_param('company_id', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_TEXT);

echo "<!DOCTYPE html>";
echo "<html><head>";
echo "<title>Setup Parent-Child Relationship</title>";
echo "<style>
    body { font-family: Arial, sans-serif; max-width: 1000px; margin: 50px auto; padding: 20px; background: #f5f5f5; }
    .box { background: white; padding: 25px; border-radius: 8px; margin: 20px 0; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
    .success { background: #d1fae5; color: #065f46; padding: 15px; border-radius: 6px; margin: 10px 0; }
    .error { background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 6px; margin: 10px 0; }
    .form-group { margin: 15px 0; }
    label { display: block; font-weight: bold; margin-bottom: 5px; }
    input, select { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; }
    button { background: linear-gradient(135deg, #60a5fa, #3b82f6); color: white; padding: 12px 24px; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; font-size: 16px; }
    button:hover { opacity: 0.9; }
    table { width: 100%; border-collapse: collapse; margin: 15px 0; }
    th, td { padding: 10px; text-align: left; border-bottom: 1px solid #e5e7eb; }
    th { background: #f9fafb; font-weight: bold; }
</style>
</head><body>";

echo "<h1>🔗 Setup Parent-Child Relationship</h1>";

// Process action
if ($action === 'add_to_company' && $parent_id && $company_id && confirm_sesskey()) {
    try {
        // Check if already in company
        $existing = $DB->get_record('company_users', ['userid' => $parent_id, 'companyid' => $company_id]);
        
        if (!$existing) {
            $record = new stdClass();
            $record->companyid = $company_id;
            $record->userid = $parent_id;
            $record->managertype = 0;
            $DB->insert_record('company_users', $record);
            
            echo "<div class='success'>✓ Parent successfully added to company!</div>";
        } else {
            echo "<div class='success'>✓ Parent already in company!</div>";
        }
    } catch (Exception $e) {
        echo "<div class='error'>Error: " . $e->getMessage() . "</div>";
    }
}

if ($action === 'assign_role' && $parent_id && $child_id && confirm_sesskey()) {
    try {
        // Get parent role
        $parent_role = $DB->get_record('role', ['shortname' => 'parent']);
        if (!$parent_role) {
            throw new Exception("Parent role not found!");
        }
        
        // Get child's user context
        $child_context = context_user::instance($child_id);
        
        // Check if already assigned
        $existing = $DB->get_record('role_assignments', [
            'roleid' => $parent_role->id,
            'contextid' => $child_context->id,
            'userid' => $parent_id
        ]);
        
        if (!$existing) {
            // Assign role
            role_assign($parent_role->id, $parent_id, $child_context->id);
            echo "<div class='success'>✓ Parent role assigned to child's user context!</div>";
        } else {
            echo "<div class='success'>✓ Parent role already assigned!</div>";
        }
    } catch (Exception $e) {
        echo "<div class='error'>Error: " . $e->getMessage() . "</div>";
    }
}

// Get all companies
$companies = [];
if ($DB->get_manager()->table_exists('company')) {
    $companies = $DB->get_records('company', null, 'name ASC');
}

// Get all users with parent role at system level
$parents = $DB->get_records_sql(
    "SELECT DISTINCT u.* 
     FROM {user} u
     JOIN {role_assignments} ra ON ra.userid = u.id
     JOIN {role} r ON r.id = ra.roleid
     WHERE r.shortname = 'parent'
     AND u.deleted = 0
     ORDER BY u.firstname, u.lastname"
);

// Get all students
$students = $DB->get_records_sql(
    "SELECT DISTINCT u.*
     FROM {user} u
     JOIN {role_assignments} ra ON ra.userid = u.id
     JOIN {role} r ON r.id = ra.roleid
     WHERE r.shortname = 'student'
     AND u.deleted = 0
     ORDER BY u.firstname, u.lastname
     LIMIT 50"
);

echo "<div class='box'>";
echo "<h2>Step 1: Add Parent to Company</h2>";
echo "<form method='post'>";
echo "<input type='hidden' name='sesskey' value='" . sesskey() . "'>";
echo "<input type='hidden' name='action' value='add_to_company'>";

echo "<div class='form-group'>";
echo "<label>Select Parent:</label>";
echo "<select name='parent_id' required>";
echo "<option value=''>-- Select Parent --</option>";
foreach ($parents as $p) {
    $selected = ($p->id == 8) ? 'selected' : '';
    echo "<option value='" . $p->id . "' $selected>" . fullname($p) . " (ID: " . $p->id . ", " . $p->email . ")</option>";
}
echo "</select>";
echo "</div>";

echo "<div class='form-group'>";
echo "<label>Select Company:</label>";
echo "<select name='company_id' required>";
echo "<option value=''>-- Select Company --</option>";
foreach ($companies as $c) {
    echo "<option value='" . $c->id . "'>" . $c->name . " (ID: " . $c->id . ")</option>";
}
echo "</select>";
echo "</div>";

echo "<button type='submit'>Add Parent to Company</button>";
echo "</form>";
echo "</div>";

echo "<div class='box'>";
echo "<h2>Step 2: Assign Parent to Child</h2>";
echo "<form method='post'>";
echo "<input type='hidden' name='sesskey' value='" . sesskey() . "'>";
echo "<input type='hidden' name='action' value='assign_role'>";

echo "<div class='form-group'>";
echo "<label>Select Parent:</label>";
echo "<select name='parent_id' required>";
echo "<option value=''>-- Select Parent --</option>";
foreach ($parents as $p) {
    $selected = ($p->id == 8) ? 'selected' : '';
    echo "<option value='" . $p->id . "' $selected>" . fullname($p) . " (ID: " . $p->id . ", " . $p->email . ")</option>";
}
echo "</select>";
echo "</div>";

echo "<div class='form-group'>";
echo "<label>Select Child (Student):</label>";
echo "<select name='child_id' required>";
echo "<option value=''>-- Select Student --</option>";
foreach ($students as $s) {
    echo "<option value='" . $s->id . "'>" . fullname($s) . " (ID: " . $s->id . ", " . $s->email . ")</option>";
}
echo "</select>";
echo "</div>";

echo "<button type='submit'>Assign Parent Role to Child</button>";
echo "</form>";
echo "</div>";

// Show current status
echo "<div class='box'>";
echo "<h2>Current Status</h2>";

// Check Parent 1 company status
$parent1_company = $DB->get_record('company_users', ['userid' => 8]);
if ($parent1_company) {
    $company = $DB->get_record('company', ['id' => $parent1_company->companyid]);
    echo "<p class='success'>✓ Parent 1 is in company: <strong>" . $company->name . "</strong></p>";
} else {
    echo "<p class='error'>✗ Parent 1 is NOT in any company yet. Complete Step 1 above.</p>";
}

// Check role assignments for Parent 1
$parent1_children = $DB->get_records_sql(
    "SELECT ra.id, ctx.instanceid, u.firstname, u.lastname, u.email
     FROM {role_assignments} ra
     JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'parent'
     JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = 30
     JOIN {user} u ON u.id = ctx.instanceid
     WHERE ra.userid = 8"
);

if ($parent1_children) {
    echo "<p class='success'>✓ Parent 1 has " . count($parent1_children) . " child(ren) linked:</p>";
    echo "<table>";
    echo "<tr><th>Child ID</th><th>Name</th><th>Email</th></tr>";
    foreach ($parent1_children as $c) {
        echo "<tr><td>" . $c->instanceid . "</td><td>" . fullname($c) . "</td><td>" . $c->email . "</td></tr>";
    }
    echo "</table>";
} else {
    echo "<p class='error'>✗ Parent 1 has NO children linked yet. Complete Step 2 above.</p>";
}

echo "</div>";

echo "<div class='box'>";
echo "<h2>After Setup</h2>";
echo "<p>Once you complete both steps above:</p>";
echo "<ol>";
echo "<li>Run diagnostic again: <a href='debug_parent_children.php'>debug_parent_children.php</a></li>";
echo "<li>Visit parent dashboard: <a href='parent_dashboard.php'>parent_dashboard.php</a></li>";
echo "<li>You should see children in 'My Kids' section!</li>";
echo "</ol>";
echo "</div>";

echo "</body></html>";
?>







