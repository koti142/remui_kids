<?php
/**
 * Quick Setup - Auto-link Parent to Children
 * This will automatically set up everything for you
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG;

// Must be admin or have capability
if (!is_siteadmin()) {
    echo "You must be an administrator to use this tool.";
    die();
}

$parent_id = optional_param('parent_id', 8, PARAM_INT); // Default to Parent 1 (ID: 8)
$auto_setup = optional_param('auto', 0, PARAM_INT);

echo "<!DOCTYPE html><html><head><title>Quick Parent Setup</title>";
echo "<style>
    body { font-family: Arial, sans-serif; max-width: 900px; margin: 30px auto; padding: 20px; background: #f0f9ff; }
    .card { background: white; padding: 30px; border-radius: 12px; margin: 20px 0; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
    h1 { color: #1e40af; }
    .btn { background: linear-gradient(135deg, #60a5fa, #3b82f6); color: white; padding: 15px 30px; 
           text-decoration: none; border-radius: 8px; display: inline-block; font-weight: bold; 
           border: none; cursor: pointer; font-size: 16px; }
    .btn:hover { opacity: 0.9; }
    .success { background: #d1fae5; border-left: 4px solid #10b981; padding: 15px; margin: 10px 0; }
    .error { background: #fee2e2; border-left: 4px solid #ef4444; padding: 15px; margin: 10px 0; }
    .info { background: #dbeafe; border-left: 4px solid #60a5fa; padding: 15px; margin: 10px 0; }
    table { width: 100%; border-collapse: collapse; margin: 15px 0; }
    th, td { padding: 12px; border-bottom: 1px solid #e5e7eb; }
    th { background: #f9fafb; font-weight: bold; text-align: left; }
</style></head><body>";

echo "<h1>⚡ Quick Setup for Parent 1</h1>";

if ($auto_setup && confirm_sesskey()) {
    echo "<div class='card'>";
    echo "<h2>🔧 Running Auto-Setup...</h2>";
    
    // Step 1: Add parent to first available company
    $has_company_table = $DB->get_manager()->table_exists('company_users');
    
    if ($has_company_table) {
        $parent_in_company = $DB->get_record('company_users', ['userid' => $parent_id]);
        
        if (!$parent_in_company) {
            // Get first company
            $first_company = $DB->get_record_sql("SELECT * FROM {company} ORDER BY id ASC LIMIT 1");
            
            if ($first_company) {
                try {
                    $record = new stdClass();
                    $record->companyid = $first_company->id;
                    $record->userid = $parent_id;
                    $record->managertype = 0;
                    $DB->insert_record('company_users', $record);
                    
                    echo "<p class='success'>✓ Added Parent 1 to company: <strong>" . $first_company->name . "</strong></p>";
                } catch (Exception $e) {
                    echo "<p class='error'>✗ Error adding to company: " . $e->getMessage() . "</p>";
                }
            } else {
                echo "<p class='error'>✗ No companies found. Create a company first.</p>";
            }
        } else {
            $company = $DB->get_record('company', ['id' => $parent_in_company->companyid]);
            echo "<p class='success'>✓ Parent 1 already in company: <strong>" . $company->name . "</strong></p>";
        }
    }
    
    // Step 2: Get students from same company and assign parent role
    $parent_company = $DB->get_record('company_users', ['userid' => $parent_id]);
    
    if ($parent_company) {
        // Get students in same company
        $students_in_company = $DB->get_records_sql(
            "SELECT DISTINCT u.*
             FROM {user} u
             INNER JOIN {company_users} cu ON cu.userid = u.id
             INNER JOIN {role_assignments} ra ON ra.userid = u.id
             INNER JOIN {role} r ON r.id = ra.roleid
             WHERE cu.companyid = :companyid
             AND r.shortname = 'student'
             AND u.deleted = 0
             LIMIT 10",
            ['companyid' => $parent_company->companyid]
        );
        
        if ($students_in_company) {
            echo "<p class='info'>Found " . count($students_in_company) . " students in company. Assigning parent role...</p>";
            
            $parent_role = $DB->get_record('role', ['shortname' => 'parent']);
            
            foreach ($students_in_company as $student) {
                try {
                    $child_context = context_user::instance($student->id);
                    
                    // Check if already assigned
                    $existing = $DB->get_record('role_assignments', [
                        'roleid' => $parent_role->id,
                        'contextid' => $child_context->id,
                        'userid' => $parent_id
                    ]);
                    
                    if (!$existing) {
                        role_assign($parent_role->id, $parent_id, $child_context->id);
                        echo "<p class='success'>✓ Linked to: <strong>" . fullname($student) . "</strong> (ID: " . $student->id . ")</p>";
                    } else {
                        echo "<p class='info'>Already linked to: " . fullname($student) . "</p>";
                    }
                } catch (Exception $e) {
                    echo "<p class='error'>✗ Error linking " . fullname($student) . ": " . $e->getMessage() . "</p>";
                }
            }
            
            echo "<hr>";
            echo "<h3 style='color: #10b981;'>🎉 Setup Complete!</h3>";
            echo "<p><a href='parent_dashboard.php' class='btn'>View Parent Dashboard →</a></p>";
            echo "<p><a href='debug_parent_children.php' class='btn' style='background: #6b7280;'>Run Diagnostic →</a></p>";
        } else {
            echo "<p class='error'>✗ No students found in company</p>";
        }
    }
    
    echo "</div>";
} else {
    // Show instructions
    echo "<div class='card'>";
    echo "<h2>🚀 Automatic Setup</h2>";
    echo "<p style='font-size: 16px; color: #1f2937;'>This tool will automatically:</p>";
    echo "<ol style='font-size: 15px;'>";
    echo "<li>Add <strong>Parent 1</strong> to an Iomad company</li>";
    echo "<li>Link Parent 1 to all students in that company</li>";
    echo "<li>Assign parent role in correct USER context</li>";
    echo "</ol>";
    
    // Show parent info
    $parent = $DB->get_record('user', ['id' => $parent_id]);
    if ($parent) {
        echo "<div class='info'>";
        echo "<p><strong>Parent User:</strong> " . fullname($parent) . "</p>";
        echo "<p><strong>User ID:</strong> " . $parent->id . "</p>";
        echo "<p><strong>Email:</strong> " . $parent->email . "</p>";
        echo "</div>";
    }
    
    echo "<form method='post'>";
    echo "<input type='hidden' name='sesskey' value='" . sesskey() . "'>";
    echo "<input type='hidden' name='auto' value='1'>";
    echo "<input type='hidden' name='parent_id' value='" . $parent_id . "'>";
    echo "<button type='submit' class='btn' style='font-size: 18px; padding: 18px 40px;'>⚡ Run Automatic Setup</button>";
    echo "</form>";
    
    echo "<p style='margin-top: 20px; color: #6b7280; font-size: 14px;'>Or use manual setup: <a href='setup_parent_child.php'>setup_parent_child.php</a></p>";
    echo "</div>";
}

echo "</body></html>";
?>







