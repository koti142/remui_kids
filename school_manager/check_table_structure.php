<?php
/**
 * Check Table Structure - Investigate database constraints
 */

require_once('../../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT;

echo "<h1>Database Table Structure Check</h1>";

// Check company_users table structure
echo "<h2>Company Users Table Structure</h2>";

if ($DB->get_manager()->table_exists('company_users')) {
    echo "<p>✅ company_users table exists</p>";
    
    // Get table structure
    $table_info = $DB->get_records_sql("DESCRIBE {company_users}", []);
    
    if ($table_info) {
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
        
        foreach ($table_info as $field) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($field->Field) . "</td>";
            echo "<td>" . htmlspecialchars($field->Type) . "</td>";
            echo "<td>" . htmlspecialchars($field->Null) . "</td>";
            echo "<td>" . htmlspecialchars($field->Key) . "</td>";
            echo "<td>" . htmlspecialchars($field->Default) . "</td>";
            echo "<td>" . htmlspecialchars($field->Extra) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
    // Check for unique constraints
    $constraints = $DB->get_records_sql("SHOW INDEX FROM {company_users}", []);
    
    if ($constraints) {
        echo "<h3>Indexes and Constraints</h3>";
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>Table</th><th>Non_unique</th><th>Key_name</th><th>Seq_in_index</th><th>Column_name</th></tr>";
        
        foreach ($constraints as $constraint) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($constraint->Table) . "</td>";
            echo "<td>" . htmlspecialchars($constraint->Non_unique) . "</td>";
            echo "<td>" . htmlspecialchars($constraint->Key_name) . "</td>";
            echo "<td>" . htmlspecialchars($constraint->Seq_in_index) . "</td>";
            echo "<td>" . htmlspecialchars($constraint->Column_name) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
    // Check existing data for the target users
    echo "<h3>Existing Company Users Data for Target Teachers</h3>";
    
    $target_ids = [253, 251]; // david warner and Tim david
    
    foreach ($target_ids as $user_id) {
        $existing = $DB->get_records('company_users', ['userid' => $user_id]);
        
        if ($existing) {
            echo "<p><strong>User ID $user_id:</strong></p>";
            echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
            echo "<tr><th>ID</th><th>User ID</th><th>Company ID</th><th>Manager Type</th><th>Educator</th><th>Time Created</th></tr>";
            
            foreach ($existing as $record) {
                echo "<tr>";
                echo "<td>" . $record->id . "</td>";
                echo "<td>" . $record->userid . "</td>";
                echo "<td>" . $record->companyid . "</td>";
                echo "<td>" . $record->managertype . "</td>";
                echo "<td>" . $record->educator . "</td>";
                echo "<td>" . date('Y-m-d H:i:s', $record->timecreated) . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        } else {
            echo "<p><strong>User ID $user_id:</strong> No company_users record found</p>";
        }
    }
    
} else {
    echo "<p>❌ company_users table does not exist</p>";
}

// Test a simple insert to see what error we get
echo "<h2>Test Insert</h2>";

try {
    // Try to insert a test record
    $test_record = new stdClass();
    $test_record->userid = 999999; // Non-existent user ID
    $test_record->companyid = 1;
    $test_record->managertype = 0;
    $test_record->educator = 0;
    $test_record->timecreated = time();
    $test_record->timemodified = time();
    
    $result = $DB->insert_record('company_users', $test_record);
    echo "<p>✅ Test insert successful (ID: $result)</p>";
    
    // Clean up the test record
    $DB->delete_records('company_users', ['id' => $result]);
    echo "<p>✅ Test record cleaned up</p>";
    
} catch (Exception $e) {
    echo "<p>❌ Test insert failed: " . $e->getMessage() . "</p>";
}

// Check if there are any foreign key constraints
echo "<h2>Foreign Key Constraints</h2>";

try {
    $foreign_keys = $DB->get_records_sql("
        SELECT 
            CONSTRAINT_NAME,
            TABLE_NAME,
            COLUMN_NAME,
            REFERENCED_TABLE_NAME,
            REFERENCED_COLUMN_NAME
        FROM 
            INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
        WHERE 
            REFERENCED_TABLE_NAME IS NOT NULL 
            AND TABLE_NAME = 'company_users'
    ", []);
    
    if ($foreign_keys) {
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>Constraint Name</th><th>Table</th><th>Column</th><th>Referenced Table</th><th>Referenced Column</th></tr>";
        
        foreach ($foreign_keys as $fk) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($fk->CONSTRAINT_NAME) . "</td>";
            echo "<td>" . htmlspecialchars($fk->TABLE_NAME) . "</td>";
            echo "<td>" . htmlspecialchars($fk->COLUMN_NAME) . "</td>";
            echo "<td>" . htmlspecialchars($fk->REFERENCED_TABLE_NAME) . "</td>";
            echo "<td>" . htmlspecialchars($fk->REFERENCED_COLUMN_NAME) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>No foreign key constraints found</p>";
    }
    
} catch (Exception $e) {
    echo "<p>❌ Error checking foreign keys: " . $e->getMessage() . "</p>";
}

echo "<p><a href='targeted_fix.php'>🔧 Run Targeted Fix</a></p>";
echo "<p><a href='teacher_management.php'>← Back to Teacher Management</a></p>";
?>





