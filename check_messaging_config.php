<?php
/**
 * Check Messaging Configuration
 * Verify messaging is properly configured
 */

require_once('../../config.php');
require_login();
require_capability('moodle/site:config', context_system::instance());

global $CFG, $DB;

echo "<!DOCTYPE html>";
echo "<html><head>";
echo "<title>Messaging Configuration Check</title>";
echo "<style>
    body { font-family: Arial, sans-serif; max-width: 900px; margin: 50px auto; padding: 20px; background: #f5f5f5; }
    .box { background: white; padding: 25px; border-radius: 8px; margin: 20px 0; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
    .success { background: #d1fae5; color: #065f46; padding: 15px; border-radius: 6px; margin: 10px 0; }
    .error { background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 6px; margin: 10px 0; }
    .warning { background: #fef3c7; color: #92400e; padding: 15px; border-radius: 6px; margin: 10px 0; }
    .info { background: #dbeafe; color: #1e40af; padding: 15px; border-radius: 6px; margin: 10px 0; }
    h1 { color: #1f2937; }
    h2 { color: #374151; border-bottom: 2px solid #60a5fa; padding-bottom: 10px; }
    table { width: 100%; border-collapse: collapse; margin: 15px 0; }
    th, td { padding: 12px; text-align: left; border-bottom: 1px solid #e5e7eb; }
    th { background: #f9fafb; font-weight: bold; }
    .btn { background: linear-gradient(135deg, #60a5fa, #3b82f6); color: white; padding: 12px 24px; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; text-decoration: none; display: inline-block; }
    .btn:hover { opacity: 0.9; }
</style>
</head><body>";

echo "<h1>📬 Messaging Configuration Check</h1>";

// Check 1: Is messaging enabled?
echo "<div class='box'>";
echo "<h2>1. Messaging System Status</h2>";
if (!empty($CFG->messaging)) {
    echo "<div class='success'>✅ Messaging is ENABLED</div>";
} else {
    echo "<div class='error'>❌ Messaging is DISABLED</div>";
    echo "<p><strong>Fix:</strong> Enable messaging in Site Administration → Advanced features → Messaging</p>";
}
echo "</div>";

// Check 2: Site-wide messaging
echo "<div class='box'>";
echo "<h2>2. Site-Wide Messaging (messagingallusers)</h2>";
if (!empty($CFG->messagingallusers)) {
    echo "<div class='success'>✅ Site-wide messaging is ENABLED</div>";
    echo "<p>Users can message anyone on the site (subject to privacy settings).</p>";
} else {
    echo "<div class='warning'>⚠️ Site-wide messaging is DISABLED</div>";
    echo "<p>Users can only message:</p>";
    echo "<ul>";
    echo "<li>People in the same courses</li>";
    echo "<li>Their contacts</li>";
    echo "</ul>";
    echo "<p><strong>To enable:</strong> Add this to config.php:</p>";
    echo "<pre>\$CFG->messagingallusers = 1;</pre>";
    echo "<p><strong>Or via admin:</strong> Site Administration → Messaging → Messaging settings → Check 'Allow users to message anyone'</p>";
}
echo "</div>";

// Check 3: Default privacy setting
echo "<div class='box'>";
echo "<h2>3. Default Message Privacy Setting</h2>";
$defaultprivacy = get_config('message', 'messagingdefaultpressenter');
echo "<p>Default privacy: <strong>" . get_config('message', 'message_provider_moodle_instantmessage_permitted') . "</strong></p>";
echo "<div class='info'>ℹ️ Users can change this in their preferences.</div>";
echo "</div>";

// Check 4: Messaging capabilities
echo "<div class='box'>";
echo "<h2>4. Messaging Capabilities</h2>";

$capabilities = [
    'moodle/site:sendmessage' => 'Send messages',
    'moodle/site:readallmessages' => 'Read all messages (admin)',
    'moodle/site:messageanyuser' => 'Message any user (bypass restrictions)'
];

echo "<table>";
echo "<tr><th>Capability</th><th>Description</th><th>Status</th></tr>";
foreach ($capabilities as $cap => $desc) {
    $hascap = has_capability($cap, context_system::instance(), $USER->id);
    $status = $hascap ? "<span style='color: #10b981;'>✅ You have this</span>" : "<span style='color: #ef4444;'>❌ You don't have this</span>";
    echo "<tr><td><code>$cap</code></td><td>$desc</td><td>$status</td></tr>";
}
echo "</table>";
echo "</div>";

// Check 5: Test specific user
$userid = optional_param('testuser', 0, PARAM_INT);
if ($userid) {
    echo "<div class='box'>";
    echo "<h2>5. Test Messaging to User ID: $userid</h2>";
    
    $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0]);
    if ($user) {
        echo "<p>Testing if you can message: <strong>" . fullname($user) . "</strong> (ID: $userid)</p>";
        
        // Check if can send message
        $cansend = \core_message\api::can_send_message($userid, $USER->id);
        
        if ($cansend) {
            echo "<div class='success'>✅ YOU CAN message this user!</div>";
            echo "<p><a href='" . $CFG->wwwroot . "/message/index.php?id=$userid' class='btn'>Send Message Now</a></p>";
        } else {
            echo "<div class='error'>❌ YOU CANNOT message this user</div>";
            
            // Diagnose why
            echo "<h3>Diagnosis:</h3>";
            
            // Check if blocked
            $isblocked = \core_message\api::is_blocked($userid, $USER->id);
            if ($isblocked) {
                echo "<p>⛔ This user has BLOCKED you.</p>";
            }
            
            // Check if in same course
            $sharedcourses = enrol_get_shared_courses($userid, $USER->id, true);
            if (empty($sharedcourses)) {
                echo "<p>📚 You are NOT in any courses together.</p>";
            } else {
                echo "<p>📚 You share " . count($sharedcourses) . " course(s) together.</p>";
            }
            
            // Check if contacts
            $iscontact = \core_message\api::is_contact($USER->id, $userid);
            if ($iscontact) {
                echo "<p>👥 You ARE contacts.</p>";
            } else {
                echo "<p>👥 You are NOT contacts.</p>";
            }
            
            // Check user privacy setting
            $privacy = \core_message\api::get_user_privacy_messaging_preference($userid);
            echo "<p>🔒 User privacy setting: <strong>";
            if ($privacy == \core_message\api::MESSAGE_PRIVACY_SITE) {
                echo "Anyone on the site";
            } elseif ($privacy == \core_message\api::MESSAGE_PRIVACY_COURSEMEMBER) {
                echo "Contacts and course members only";
            } else {
                echo "Contacts only";
            }
            echo "</strong></p>";
            
            echo "<h3>Solutions:</h3>";
            echo "<ul>";
            if (empty($CFG->messagingallusers)) {
                echo "<li>Enable site-wide messaging (messagingallusers)</li>";
            }
            if (empty($sharedcourses)) {
                echo "<li>Enroll both users in the same course</li>";
            }
            if (!$iscontact) {
                echo "<li>Add each other as contacts</li>";
            }
            if ($privacy != \core_message\api::MESSAGE_PRIVACY_SITE) {
                echo "<li>Have user change their message privacy to 'Anyone on the site'</li>";
            }
            echo "</ul>";
        }
    } else {
        echo "<div class='error'>❌ User ID $userid not found or deleted</div>";
    }
    echo "</div>";
}

// Test form
echo "<div class='box'>";
echo "<h2>Test Messaging to a User</h2>";
echo "<form method='GET'>";
echo "<p>Enter User ID to test: <input type='number' name='testuser' value='6' style='padding: 8px; border: 1px solid #ddd; border-radius: 4px; width: 100px;'>";
echo " <button type='submit' class='btn'>Test</button></p>";
echo "</form>";
echo "</div>";

// Summary
echo "<div class='box'>";
echo "<h2>📋 Quick Fixes</h2>";
echo "<h3>To enable site-wide messaging:</h3>";
echo "<pre style='background: #f9fafb; padding: 15px; border-radius: 6px;'>";
echo "// Add to config.php:\n";
echo "\$CFG->messagingallusers = 1;\n";
echo "\$CFG->keepmessagingallusersenabled = true;";
echo "</pre>";

echo "<h3>Or via Admin Interface:</h3>";
echo "<ol>";
echo "<li>Go to: Site Administration → Messaging → Messaging settings</li>";
echo "<li>Check: 'Allow users to message anyone'</li>";
echo "<li>Save changes</li>";
echo "</ol>";

echo "<h3>User Privacy Settings:</h3>";
echo "<p>Each user can control who can message them:</p>";
echo "<ul>";
echo "<li><strong>Anyone on the site</strong> - Most open (requires messagingallusers enabled)</li>";
echo "<li><strong>Contacts and course members</strong> - Medium</li>";
echo "<li><strong>Contacts only</strong> - Most restrictive</li>";
echo "</ul>";
echo "<p>Users change this at: User menu → Preferences → Message preferences</p>";
echo "</div>";

echo "</body></html>";
?>





