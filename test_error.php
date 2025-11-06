<?php
/**
 * Test error display
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once(__DIR__ . '/../../config.php');

echo "<h1>Testing Dashboard Rendering</h1>";

try {
    // Require login
    require_login();
    
    global $USER, $DB, $PAGE, $OUTPUT;
    
    $PAGE->set_context(context_system::instance());
    $PAGE->set_url('/theme/remui_kids/test_error.php');
    $PAGE->set_pagelayout('base');
    $PAGE->set_title('Test Error');
    
    echo "<p>User ID: " . $USER->id . "</p>";
    echo "<p>Page loaded successfully!</p>";
    
    // Test template rendering
    echo "<h2>Testing Template Rendering</h2>";
    
    $templatecontext = [
        'custom_dashboard' => true,
        'dashboard_type' => 'elementary',
        'elementary' => true,
        'middle' => false,
        'highschool' => false,
        'default' => false,
        'student_name' => $USER->firstname,
        'elementary_stats' => [
            'total_courses' => 5,
            'lessons_completed' => 10,
            'activities_completed' => 20,
            'overall_progress' => 75
        ],
        'elementary_courses' => [],
        'has_elementary_courses' => false,
        'elementary_active_sections' => [],
        'has_elementary_active_sections' => false,
        'elementary_active_lessons' => [],
        'has_elementary_active_lessons' => false,
        'mycoursesurl' => '/my/',
        'dashboardurl' => '/my/',
        'lessonsurl' => '/my/',
        'activitiesurl' => '/my/',
        'achievementsurl' => '/my/',
        'competenciesurl' => '/my/',
        'scheduleurl' => '/my/',
        'scratchemulatorurl' => '/my/',
        'treeviewurl' => '/my/',
        'settingsurl' => '/my/',
        'profileurl' => '/my/',
        'logouturl' => '/login/logout.php',
    ];
    
    echo "<pre>";
    print_r($templatecontext);
    echo "</pre>";
    
    echo "<h2>Rendering Template...</h2>";
    echo $OUTPUT->header();
    
    echo $OUTPUT->render_from_template('theme_remui_kids/elementary_dashboard', $templatecontext);
    
    echo $OUTPUT->footer();
    
    echo "<p>Template rendered successfully!</p>";
    
} catch (Exception $e) {
    echo "<h2>Error:</h2>";
    echo "<p>" . $e->getMessage() . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}
?>


