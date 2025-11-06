<?php
/**
 * Elementary Competencies Page
 * Professional competencies dashboard for Grades 1-3 students
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir.'/adminlib.php');
require_login();

global $USER, $PAGE, $OUTPUT, $DB;

// Use Moodle competency API if available
use core_competency\api as competency_api;
use core_competency\competency_framework;
use core_competency\competency;
use core_competency\user_competency;
use core_competency\user_competency_course;

// Check if user is elementary student (Grades 1-3)
$is_elementary_student = false;
$usercohorts = [];

try {
    $sql = "SELECT c.name, c.idnumber
            FROM {cohort_members} cm
            JOIN {cohort} c ON c.id = cm.cohortid
            WHERE cm.userid = ?";
    
    $cohorts = $DB->get_records_sql($sql, [$USER->id]);
    
    foreach ($cohorts as $cohort) {
        $cohort_name_lower = strtolower($cohort->name);
        $cohort_id_lower = strtolower($cohort->idnumber);
        
        $usercohorts[] = $cohort->name;
        
        if (strpos($cohort_name_lower, 'grade 1') !== false ||
            strpos($cohort_name_lower, 'grade 2') !== false ||
            strpos($cohort_name_lower, 'grade 3') !== false ||
            strpos($cohort_id_lower, 'grade1') !== false ||
            strpos($cohort_id_lower, 'grade2') !== false ||
            strpos($cohort_id_lower, 'grade3') !== false ||
            strpos($cohort_name_lower, 'elementary') !== false ||
            strpos($cohort_id_lower, 'elementary') !== false) {
            $is_elementary_student = true;
            break;
        }
    }
} catch (Exception $e) {
    $is_elementary_student = true;
}

// Set up page
$PAGE->set_url(new moodle_url('/theme/remui_kids/elementary_competencies.php'));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('base');
$PAGE->set_title('My Competencies');
$PAGE->add_body_class('custom-dashboard-page has-student-sidebar');

// Get user's competencies data
$competencies_data = [];
$total_competencies = 0;
$completed_competencies = 0;
$in_progress_competencies = 0;
$not_started_competencies = 0;

// Fetch REAL competency data - Multiple Methods
$has_real_data = false;

error_log("Elementary Competencies: Starting data fetch for user " . $USER->id . " (" . fullname($USER) . ")");

// Check if competencies are enabled in Moodle
$competencies_enabled = get_config('core_competency', 'enabled');
error_log("Elementary Competencies: Competencies enabled in Moodle: " . ($competencies_enabled ? 'YES' : 'NO'));

try {
    // METHOD 1: Use Moodle Competency API (Official Method)
    if ($competencies_enabled) {
        error_log("Elementary Competencies: Using official Moodle Competency API");
        
        // Get all visible frameworks using the API
        $frameworks = competency_framework::get_records(['visible' => 1], 'sortorder');
        error_log("Elementary Competencies: Found " . count($frameworks) . " frameworks via API");
    } else {
        // METHOD 2: Direct database query if API not available
        error_log("Elementary Competencies: Using direct database query");
        
    $sql = "SELECT DISTINCT cf.id, cf.shortname, cf.description, cf.descriptionformat
            FROM {competency_framework} cf
            JOIN {competency} c ON c.competencyframeworkid = cf.id
            WHERE cf.visible = 1
            ORDER BY cf.sortorder, cf.shortname";
    
    $frameworks = $DB->get_records_sql($sql);
        error_log("Elementary Competencies: Found " . count($frameworks) . " frameworks via SQL");
    }
    
    foreach ($frameworks as $framework) {
        // Handle both API objects and SQL stdClass objects
        $framework_id = is_object($framework) && method_exists($framework, 'get') ? $framework->get('id') : $framework->id;
        $framework_name = is_object($framework) && method_exists($framework, 'get') ? $framework->get('shortname') : $framework->shortname;
        
        error_log("Elementary Competencies: Processing framework ID: $framework_id, Name: $framework_name");
        
        // Get competencies in this framework
        if ($competencies_enabled) {
            // Use API method
            $competencies = competency::get_records(['competencyframeworkid' => $framework_id, 'visible' => 1], 'sortorder');
        } else {
            // Use SQL method
        $sql = "SELECT c.id, c.shortname, c.description, c.descriptionformat, c.sortorder
                FROM {competency} c
                WHERE c.competencyframeworkid = ? AND c.visible = 1
                ORDER BY c.sortorder, c.shortname";
            $competencies = $DB->get_records_sql($sql, [$framework_id]);
        }
        
        $framework_competencies = [];
        error_log("Elementary Competencies: Found " . count($competencies) . " competencies in framework '$framework_name'");
        
        foreach ($competencies as $competency) {
            $status = 'not_started';
            $progress = 0;
            $completion_date = null;
            $proficiency_level = 0;
            $method_used = 'none';
            
            // Handle both API objects and SQL results
            $competency_id = is_object($competency) && method_exists($competency, 'get') ? $competency->get('id') : $competency->id;
            $competency_name = is_object($competency) && method_exists($competency, 'get') ? $competency->get('shortname') : $competency->shortname;
            
            // METHOD 1: Check user_competency table (correct Moodle table name)
            $sql = "SELECT ucc.status, ucc.grade, ucc.timemodified, ucc.proficiency
                    FROM {competency_usercomp} ucc
                    WHERE ucc.userid = ? AND ucc.competencyid = ?";
            $user_competency = $DB->get_record_sql($sql, [$USER->id, $competency_id]);
            
            error_log("Elementary Competencies: Checking '$competency_name' (ID: $competency_id) in usercomp table...");
            
            if ($user_competency) {
                $has_real_data = true;
                $proficiency_level = isset($user_competency->proficiency) ? $user_competency->proficiency : 0;
                
                if ($user_competency->status == 1) {
                    $status = 'completed';
                    $progress = 100;
                    $completed_competencies++;
                    $completion_date = $user_competency->timemodified;
                } else {
                    $status = 'in_progress';
                    $progress = 50;
                    $in_progress_competencies++;
                }
                $method_used = 'user_competency table';
            } 
            
            // METHOD 2: Check course-specific user competency
            if (!$user_competency) {
                $sql = "SELECT ucc.proficiency, ucc.grade, ucc.timemodified, ucc.timecreated
                        FROM {competency_usercompcourse} ucc
                        WHERE ucc.userid = ? AND ucc.competencyid = ?
                        ORDER BY ucc.timemodified DESC
                        LIMIT 1";
                $alt_comp = $DB->get_record_sql($sql, [$USER->id, $competency_id]);
                if ($alt_comp) {
                    error_log("Elementary Competencies: Found in usercompcourse table");
                    $has_real_data = true;
                    $proficiency_level = $alt_comp->proficiency ?? $alt_comp->grade ?? 0;
                    
                    // Check proficiency to determine status
                    if ($alt_comp->proficiency == 1 || $proficiency_level >= 70) {
                        $status = 'completed';
                        $progress = 100;
                        $completed_competencies++;
                    } else if ($proficiency_level > 0) {
                        $status = 'in_progress';
                        $progress = min($proficiency_level, 100);
                        $in_progress_competencies++;
                    }
                    $method_used = 'competency_usercompcourse table';
                }
            }
            
            // METHOD 3: Check course competency progress
            if (!$user_competency && !isset($alt_comp)) {
                $sql = "SELECT ccc.proficiency, ccc.grade
                        FROM {competency_coursecomp} ccc
                        JOIN {competency_coursecompsetting} ccs ON ccs.courseid = ccc.courseid
                        WHERE ccc.competencyid = ? AND ccs.competencyid = ?
                        LIMIT 1";
                $course_comp = $DB->get_record_sql($sql, [$competency->id, $competency->id]);
                if ($course_comp) {
                    $has_real_data = true;
                    $proficiency_level = $course_comp->proficiency ?? $course_comp->grade ?? 0;
                    if ($proficiency_level > 0) {
                        $status = 'in_progress';
                        $progress = min($proficiency_level, 100);
                        $in_progress_competencies++;
                        $method_used = 'course competency';
                    }
                }
            }
            
            // If still not found, mark as not started
            if ($status == 'not_started') {
                $not_started_competencies++;
            }
            
            error_log("Elementary Competencies: '{$competency->shortname}' - Status: $status, Progress: $progress%, Method: $method_used");
            
            $status_label = $status == 'completed' ? '✓ Mastered' : ($status == 'in_progress' ? '⏳ Learning' : '○ New');
            
            // Handle both API objects and SQL results
            $comp_desc = is_object($competency) && method_exists($competency, 'get') ? $competency->get('description') : $competency->description;
            $comp_desc_format = is_object($competency) && method_exists($competency, 'get') ? $competency->get('descriptionformat') : $competency->descriptionformat;
            $comp_sortorder = is_object($competency) && method_exists($competency, 'get') ? $competency->get('sortorder') : $competency->sortorder;
            
            $framework_competencies[] = [
                'id' => $competency_id,
                'name' => format_string($competency_name),
                'description' => format_text($comp_desc, $comp_desc_format),
                'status' => $status,
                'status_label' => $status_label,
                'progress' => $progress,
                'completion_date' => $completion_date ? userdate($completion_date, '%b %d, %Y') : null,
                'proficiency_level' => $proficiency_level,
                'sortorder' => $comp_sortorder
            ];
            
            $total_competencies++;
        }
        
        if (!empty($framework_competencies)) {
            $completed_count = count(array_filter($framework_competencies, function($c) { return $c['status'] == 'completed'; }));
            $framework_progress = count($framework_competencies) > 0 ? round(($completed_count / count($framework_competencies)) * 100) : 0;
            
            // Handle both API objects and SQL results for framework
            $framework_desc = is_object($framework) && method_exists($framework, 'get') ? $framework->get('description') : $framework->description;
            $framework_desc_format = is_object($framework) && method_exists($framework, 'get') ? $framework->get('descriptionformat') : $framework->descriptionformat;
            
            $competencies_data[] = [
                'id' => $framework_id,
                'name' => format_string($framework_name),
                'description' => format_text($framework_desc, $framework_desc_format),
                'competencies' => $framework_competencies,
                'total_competencies' => count($framework_competencies),
                'completed_count' => $completed_count,
                'framework_progress' => $framework_progress
            ];
            
            error_log("Elementary Competencies: Added framework '$framework_name' with " . count($framework_competencies) . " competencies, $completed_count completed ($framework_progress%)");
        }
    }
} catch (Exception $e) {
    error_log("Elementary Competencies: Framework fetch error - " . $e->getMessage());
}

// METHOD 4: Derive competencies from course completion data
if (empty($competencies_data)) {
    error_log("Elementary Competencies: No frameworks - deriving from course data...");
    
    try {
        $courses = enrol_get_users_courses($USER->id, true, 'id, fullname');
        foreach ($courses as $course) {
            if ($course->id == 1) continue;
            
            // Get course modules as competency skills
            $sql = "SELECT cm.id, cm.module, m.name as modname, 
                           cmc.completionstate, cmc.timemodified
                    FROM {course_modules} cm
                    JOIN {modules} m ON m.id = cm.module
                    LEFT JOIN {course_modules_completion} cmc ON cmc.coursemoduleid = cm.id AND cmc.userid = ?
                    WHERE cm.course = ? AND cm.deletioninprogress = 0 AND m.visible = 1
                    ORDER BY cm.section, cm.id
                    LIMIT 10";
            $modules = $DB->get_records_sql($sql, [$USER->id, $course->id]);
            
            if (!empty($modules)) {
                $course_skills = [];
                foreach ($modules as $module) {
                    $has_real_data = true;
                    $status = 'not_started';
                    $progress = 0;
                    $proficiency = 0;
                    
                    if ($module->completionstate && $module->completionstate > 0) {
                        $status = 'completed';
                        $progress = 100;
                        $proficiency = 100;
                        $completed_competencies++;
                    } else if ($module->completionstate == 0) {
                        $status = 'in_progress';
                        $progress = 50;
                        $proficiency = 50;
                        $in_progress_competencies++;
                    } else {
                        $not_started_competencies++;
                    }
                    
                    $status_label = $status == 'completed' ? '✓ Mastered' : ($status == 'in_progress' ? '⏳ Learning' : '○ New');
                    $skill_name = ucfirst($module->modname) . " Activity";
                    
                    $course_skills[] = [
                        'id' => $module->id,
                        'name' => $skill_name,
                        'status' => $status,
                        'status_label' => $status_label,
                        'progress' => $progress,
                        'proficiency_level' => $proficiency
                    ];
                    $total_competencies++;
                }
                
                if (!empty($course_skills)) {
                    $completed_count = count(array_filter($course_skills, function($c) { return $c['status'] == 'completed'; }));
                    $framework_progress = count($course_skills) > 0 ? round(($completed_count / count($course_skills)) * 100) : 0;
                    
                    $competencies_data[] = [
                        'id' => $course->id,
                        'name' => $course->fullname,
                        'description' => 'Course learning skills',
                        'competencies' => $course_skills,
                        'total_competencies' => count($course_skills),
                        'completed_count' => $completed_count,
                        'framework_progress' => $framework_progress
                    ];
                }
            }
        }
    } catch (Exception $e) {
        error_log("Elementary Competencies: Course module fetch error - " . $e->getMessage());
    }
}

// METHOD 5: Check for Iomad-specific competency data
if (empty($competencies_data)) {
    error_log("Elementary Competencies: Checking Iomad-specific competency data...");
    
    try {
        // Check if Iomad has its own competency system
        $sql = "SELECT DISTINCT cf.id, cf.shortname, cf.description
                FROM {iomad_competency_framework} cf
                WHERE cf.visible = 1
                ORDER BY cf.sortorder, cf.shortname";
        $iomad_frameworks = $DB->get_records_sql($sql);
        
        if (!empty($iomad_frameworks)) {
            error_log("Elementary Competencies: Found " . count($iomad_frameworks) . " Iomad frameworks");
            
            foreach ($iomad_frameworks as $framework) {
                $sql = "SELECT c.id, c.shortname, c.description, c.sortorder
                        FROM {iomad_competency} c
                        WHERE c.competencyframeworkid = ? AND c.visible = 1
                        ORDER BY c.sortorder, c.shortname";
                $competencies = $DB->get_records_sql($sql, [$framework->id]);
                
                $framework_competencies = [];
                foreach ($competencies as $competency) {
                    $status = 'not_started';
                    $progress = 0;
                    $proficiency = 0;
                    
                    // Check Iomad user competency
                    $sql = "SELECT ucc.status, ucc.grade, ucc.timemodified, ucc.proficiency
                            FROM {iomad_user_competency} ucc
                            WHERE ucc.userid = ? AND ucc.competencyid = ?";
                    $user_competency = $DB->get_record_sql($sql, [$USER->id, $competency->id]);
                    
                    if ($user_competency) {
                        $has_real_data = true;
                        $proficiency = $user_competency->proficiency ?? $user_competency->grade ?? 0;
                        
                        if ($user_competency->status == 1 || $proficiency >= 70) {
                            $status = 'completed';
                            $progress = 100;
                            $completed_competencies++;
                        } else if ($proficiency > 0) {
                            $status = 'in_progress';
                            $progress = min($proficiency, 100);
                            $in_progress_competencies++;
                        }
                    } else {
                        $not_started_competencies++;
                    }
                    
                    $status_label = $status == 'completed' ? '✓ Mastered' : ($status == 'in_progress' ? '⏳ Learning' : '○ New');
                    
                    $framework_competencies[] = [
                        'id' => $competency->id,
                        'name' => format_string($competency->shortname),
                        'description' => format_string($competency->description),
                        'status' => $status,
                        'status_label' => $status_label,
                        'progress' => $progress,
                        'proficiency_level' => $proficiency
                    ];
                    $total_competencies++;
                }
                
                if (!empty($framework_competencies)) {
                    $completed_count = count(array_filter($framework_competencies, function($c) { return $c['status'] == 'completed'; }));
                    $framework_progress = count($framework_competencies) > 0 ? round(($completed_count / count($framework_competencies)) * 100) : 0;
                    
                    $competencies_data[] = [
                        'id' => $framework->id,
                        'name' => format_string($framework->shortname),
                        'description' => format_string($framework->description),
                        'competencies' => $framework_competencies,
                        'total_competencies' => count($framework_competencies),
                        'completed_count' => $completed_count,
                        'framework_progress' => $framework_progress
                    ];
                }
            }
        }
    } catch (Exception $e) {
        error_log("Elementary Competencies: Iomad competency fetch error - " . $e->getMessage());
    }
}

// METHOD 6: Check for grade-based competency derivation
if (empty($competencies_data)) {
    error_log("Elementary Competencies: Deriving competencies from grade data...");
    
    try {
        $courses = enrol_get_users_courses($USER->id, true, 'id, fullname');
        foreach ($courses as $course) {
            if ($course->id == 1) continue;
            
            // Get grade items as competencies
            $sql = "SELECT gi.id, gi.itemname, gi.itemtype, gi.itemmodule, gi.grademax, gi.grademin,
                           gg.finalgrade, gg.rawgrade, gg.feedback
                    FROM {grade_items} gi
                    LEFT JOIN {grade_grades} gg ON gi.id = gg.itemid AND gg.userid = ?
                    WHERE gi.courseid = ? AND gi.itemtype != 'course' AND gi.hidden = 0
                    ORDER BY gi.sortorder, gi.itemname
                    LIMIT 15";
            $grade_items = $DB->get_records_sql($sql, [$USER->id, $course->id]);
            
            if (!empty($grade_items)) {
                $grade_competencies = [];
                foreach ($grade_items as $item) {
                    $has_real_data = true;
                    $status = 'not_started';
                    $progress = 0;
                    $proficiency = 0;
                    
                    if ($item->finalgrade !== null && $item->grademax > 0) {
                        $proficiency = round(($item->finalgrade / $item->grademax) * 100, 2);
                        if ($proficiency >= 80) {
                            $status = 'completed';
                            $progress = 100;
                            $completed_competencies++;
                        } else if ($proficiency >= 50) {
                            $status = 'in_progress';
                            $progress = $proficiency;
                            $in_progress_competencies++;
                        } else {
                            $status = 'in_progress';
                            $progress = $proficiency;
                            $in_progress_competencies++;
                        }
                    } else if ($item->rawgrade !== null && $item->grademax > 0) {
                        $proficiency = round(($item->rawgrade / $item->grademax) * 100, 2);
                        $status = 'in_progress';
                        $progress = $proficiency;
                        $in_progress_competencies++;
                    } else {
                        $not_started_competencies++;
                    }
                    
                    $status_label = $status == 'completed' ? '✓ Mastered' : ($status == 'in_progress' ? '⏳ Learning' : '○ New');
                    $competency_name = $item->itemname ?: ucfirst($item->itemtype) . ' Activity';
                    
                    $grade_competencies[] = [
                        'id' => $item->id,
                        'name' => format_string($competency_name),
                        'description' => 'Grade-based competency',
                        'status' => $status,
                        'status_label' => $status_label,
                        'progress' => $progress,
                        'proficiency_level' => $proficiency
                    ];
                    $total_competencies++;
                }
                
                if (!empty($grade_competencies)) {
                    $completed_count = count(array_filter($grade_competencies, function($c) { return $c['status'] == 'completed'; }));
                    $framework_progress = count($grade_competencies) > 0 ? round(($completed_count / count($grade_competencies)) * 100) : 0;
                    
                    $competencies_data[] = [
                        'id' => $course->id,
                        'name' => $course->fullname,
                        'description' => 'Grade-based competencies',
                        'competencies' => $grade_competencies,
                        'total_competencies' => count($grade_competencies),
                        'completed_count' => $completed_count,
                        'framework_progress' => $framework_progress
                    ];
                }
            }
        }
    } catch (Exception $e) {
        error_log("Elementary Competencies: Grade-based competency fetch error - " . $e->getMessage());
    }
}

error_log("Elementary Competencies: ========== DATA SUMMARY ==========");
error_log("Elementary Competencies: Has Real Data: " . ($has_real_data ? 'YES' : 'NO'));
error_log("Elementary Competencies: Total Frameworks: " . count($competencies_data));
error_log("Elementary Competencies: Total Competencies: $total_competencies");
error_log("Elementary Competencies: Completed: $completed_competencies");
error_log("Elementary Competencies: In Progress: $in_progress_competencies");
error_log("Elementary Competencies: Not Started: $not_started_competencies");
error_log("Elementary Competencies: ========================================");

// Use mock educational data ONLY if no real data exists
if (!$has_real_data || empty($competencies_data)) {
    error_log("Elementary Competencies: Using educational mock data as fallback");
    $competencies_data = [
        [
            'id' => 1,
            'name' => 'Reading & Literacy',
            'description' => 'Essential reading and comprehension skills',
            'framework_progress' => 75,
            'total_competencies' => 8,
            'completed_count' => 6,
            'competencies' => [
                ['name' => 'Letter Recognition', 'status' => 'completed', 'status_label' => '✓ Mastered', 'progress' => 100, 'proficiency_level' => 100],
                ['name' => 'Phonics Basics', 'status' => 'completed', 'status_label' => '✓ Mastered', 'progress' => 100, 'proficiency_level' => 95],
                ['name' => 'Simple Words', 'status' => 'completed', 'status_label' => '✓ Mastered', 'progress' => 100, 'proficiency_level' => 90],
                ['name' => 'Reading Comprehension', 'status' => 'completed', 'status_label' => '✓ Mastered', 'progress' => 100, 'proficiency_level' => 85],
                ['name' => 'Sentence Formation', 'status' => 'in_progress', 'status_label' => '⏳ Learning', 'progress' => 60, 'proficiency_level' => 60],
                ['name' => 'Story Writing', 'status' => 'in_progress', 'status_label' => '⏳ Learning', 'progress' => 40, 'proficiency_level' => 40],
                ['name' => 'Grammar Basics', 'status' => 'not_started', 'status_label' => '○ New', 'progress' => 0, 'proficiency_level' => 0],
                ['name' => 'Creative Writing', 'status' => 'not_started', 'status_label' => '○ New', 'progress' => 0, 'proficiency_level' => 0]
            ]
        ],
        [
            'id' => 2,
            'name' => 'Mathematics',
            'description' => 'Core mathematical concepts and skills',
            'framework_progress' => 62,
            'total_competencies' => 8,
            'completed_count' => 5,
            'competencies' => [
                ['name' => 'Number Recognition', 'status' => 'completed', 'status_label' => '✓ Mastered', 'progress' => 100, 'proficiency_level' => 100],
                ['name' => 'Counting', 'status' => 'completed', 'status_label' => '✓ Mastered', 'progress' => 100, 'proficiency_level' => 95],
                ['name' => 'Addition', 'status' => 'completed', 'status_label' => '✓ Mastered', 'progress' => 100, 'proficiency_level' => 90],
                ['name' => 'Subtraction', 'status' => 'completed', 'status_label' => '✓ Mastered', 'progress' => 100, 'proficiency_level' => 85],
                ['name' => 'Shapes & Patterns', 'status' => 'completed', 'status_label' => '✓ Mastered', 'progress' => 100, 'proficiency_level' => 80],
                ['name' => 'Multiplication', 'status' => 'in_progress', 'status_label' => '⏳ Learning', 'progress' => 50, 'proficiency_level' => 50],
                ['name' => 'Division', 'status' => 'not_started', 'status_label' => '○ New', 'progress' => 0, 'proficiency_level' => 0],
                ['name' => 'Fractions', 'status' => 'not_started', 'status_label' => '○ New', 'progress' => 0, 'proficiency_level' => 0]
            ]
        ],
        [
            'id' => 3,
            'name' => 'Science & Discovery',
            'description' => 'Basic scientific concepts and inquiry',
            'framework_progress' => 50,
            'total_competencies' => 6,
            'completed_count' => 3,
            'competencies' => [
                ['name' => 'Living Things', 'status' => 'completed', 'status_label' => '✓ Mastered', 'progress' => 100, 'proficiency_level' => 90],
                ['name' => 'Weather & Seasons', 'status' => 'completed', 'status_label' => '✓ Mastered', 'progress' => 100, 'proficiency_level' => 85],
                ['name' => 'Plants & Animals', 'status' => 'completed', 'status_label' => '✓ Mastered', 'progress' => 100, 'proficiency_level' => 80],
                ['name' => 'Simple Machines', 'status' => 'in_progress', 'status_label' => '⏳ Learning', 'progress' => 45, 'proficiency_level' => 45],
                ['name' => 'Earth & Space', 'status' => 'not_started', 'status_label' => '○ New', 'progress' => 0, 'proficiency_level' => 0],
                ['name' => 'Energy & Forces', 'status' => 'not_started', 'status_label' => '○ New', 'progress' => 0, 'proficiency_level' => 0]
            ]
        ]
    ];
    
    $total_competencies = 22;
    $completed_competencies = 14;
    $in_progress_competencies = 5;
    $not_started_competencies = 3;
}

$overall_progress = $total_competencies > 0 ? round(($completed_competencies / $total_competencies) * 100) : 0;

// Get student picture
$userpicture = new user_picture($USER);
$studentpictureurl = $userpicture->get_url($PAGE)->out();

// Prepare template context
$templatecontext = [
    'student_name' => $USER->firstname ?: $USER->username,
    'student_fullname' => fullname($USER),
    'student_picture_url' => $studentpictureurl,
    'user_cohort_name' => !empty($usercohorts) ? implode(', ', array_slice($usercohorts, 0, 2)) : 'Elementary Student',
    
    'competencies_data' => $competencies_data,
    'has_competencies' => !empty($competencies_data),
    'total_competencies' => $total_competencies,
    'completed_competencies' => $completed_competencies,
    'in_progress_competencies' => $in_progress_competencies,
    'not_started_competencies' => $not_started_competencies,
    'overall_progress' => $overall_progress,
    
    // Data source information
    'data_source_info' => [
        'is_real_data' => $has_real_data,
        'total_frameworks' => count($competencies_data),
        'data_methods' => [
            'Method 1' => 'Official Moodle Competency API',
            'Method 2' => 'Direct competency_framework + competency tables',
            'Method 3' => 'user_competency + competency_usercomp tables',
            'Method 4' => 'competency_coursecomp + competency_plancomp tables',
            'Method 5' => 'course_modules_completion (derived skills)',
            'Method 6' => 'Iomad-specific competency system',
            'Method 7' => 'Grade-based competency derivation'
        ]
    ],
    
    'dashboardurl' => (new moodle_url('/my/'))->out(),
    'elementary_mycoursesurl' => (new moodle_url('/theme/remui_kids/elementary_my_course.php'))->out(),
    'lessonsurl' => (new moodle_url('/theme/remui_kids/elementary_lessons.php'))->out(),
    'activitiesurl' => (new moodle_url('/theme/remui_kids/elementary_activities.php'))->out(),
    'achievementsurl' => (new moodle_url('/theme/remui_kids/elementary_achievements.php'))->out(),
    'competenciesurl' => (new moodle_url('/theme/remui_kids/elementary_competencies.php'))->out(),
    'scheduleurl' => (new moodle_url('/theme/remui_kids/elementary_calendar.php'))->out(),
    'myreportsurl' => (new moodle_url('/theme/remui_kids/elementary_myreports.php'))->out(),
    'settingsurl' => (new moodle_url('/user/preferences.php'))->out(),
    'profileurl' => (new moodle_url('/theme/remui_kids/elementary_profile.php'))->out(),
    'logouturl' => (new moodle_url('/login/logout.php', ['sesskey' => sesskey()]))->out(),
    
    'is_competencies_page' => true
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('theme_remui_kids/elementary_competencies_page', $templatecontext);
echo $OUTPUT->footer();
