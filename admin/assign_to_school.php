<?php
/**
 * Assign Courses to School - Modern UI
 * Beautiful animated interface for managing school course assignments
 */

require_once('../../../config.php');
require_login();

// Check admin capabilities
$context = context_system::instance();
require_capability('moodle/site:config', $context);

// Get current user
global $USER, $DB, $OUTPUT;

// Handle AJAX requests
if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    
    switch ($_GET['action']) {
        case 'get_schools':
            try {
                // First check if company table exists
                if (!$DB->get_manager()->table_exists('company')) {
                    error_log('Company table does not exist, falling back to course categories');
                    // Fallback to course categories if company table doesn't exist
                $schools = $DB->get_records_sql(
                    "SELECT id, name 
                     FROM {course_categories} 
                     WHERE visible = 1 
                     AND id > 1 
                     AND parent = 0
                     ORDER BY name ASC",
                    []
                );
                } else {
                    // Fetch schools from company table
                    $schools = $DB->get_records_sql(
                        "SELECT id, name 
                         FROM {company} 
                         ORDER BY name ASC",
                        []
                    );
                }
                
                // Debug: Log the result
                error_log('AJAX Schools fetched: ' . print_r($schools, true));
                
                // If no schools found, return empty array
                if (empty($schools)) {
                    $schools = [];
                }
                
                echo json_encode(['status' => 'success', 'schools' => array_values($schools)]);
            } catch (Exception $e) {
                error_log('Error fetching schools: ' . $e->getMessage());
                echo json_encode(['status' => 'error', 'message' => 'Failed to load schools: ' . $e->getMessage()]);
            }
            exit;
            
        case 'get_school_courses':
            $school_id = intval($_GET['school_id']);
            
            // DEBUG: Log GET school courses attempt
            error_log("=== GET SCHOOL COURSES DEBUG START ===");
            error_log("School ID: $school_id");
            
            try {
                // Get all course categories with full hierarchy
                $all_categories = $DB->get_records_sql(
                    "SELECT id, name, parent, path, depth, visible
                     FROM {course_categories} 
                     WHERE visible = 1 
                     AND id > 1
                     ORDER BY path ASC",
                    []
                );
                error_log("DEBUG: Found " . count($all_categories) . " categories");
                
                // Get all courses that are assigned to this company/school - EXACT IOMAD LOGIC
                // Use the exact same logic as current_company_course_selector
                
                // Get the company's parent node (like IOMAD does)
                require_once($CFG->dirroot . '/local/iomad/lib/company.php');
                $parentlevel = company::get_company_parentnode($school_id);
                error_log("DEBUG: Parent level - " . print_r($parentlevel, true));
                
                $departmentid = $parentlevel->id;
                error_log("DEBUG: Department ID: $departmentid");
                
                // Build department list (like IOMAD does)
                $departmentlist = array($departmentid => $departmentid) + company::get_department_parentnodes($departmentid);
                error_log("DEBUG: Department list - " . print_r($departmentlist, true));
                
                $department_list = implode(',', array_keys($departmentlist));
                error_log("DEBUG: Department list string: $department_list");
                
                // First, let's check what's in company_course table for this company
                $all_company_courses = $DB->get_records('company_course', ['companyid' => $school_id]);
                error_log("DEBUG: All company_course records for company $school_id: " . count($all_company_courses));
                foreach ($all_company_courses as $cc) {
                    $course = $DB->get_record('course', ['id' => $cc->courseid]);
                    error_log("DEBUG: Company course - ID: {$cc->id}, Course: " . ($course ? $course->fullname : 'NOT FOUND') . ", Dept: {$cc->departmentid}");
                }
                
                // Build the EXACT query that IOMAD uses for current courses
                $sql = "SELECT DISTINCT c.*, 
                            cc.name as category_name,
                            cc.id as category_id,
                            cc.parent as category_parent,
                            cc.path as category_path,
                            cc.depth as category_depth
                     FROM {course} c
                     INNER JOIN {company_course} cc_table ON (c.id = cc_table.courseid AND cc_table.companyid = ?)
                     LEFT JOIN {course_categories} cc ON c.category = cc.id
                     WHERE c.visible = 1 
                     AND c.id > 1
                     AND cc_table.departmentid IN ($department_list)
                     ORDER BY c.fullname ASC";
                     
                error_log("DEBUG: SQL Query: " . $sql);
                error_log("DEBUG: SQL Parameters: [$school_id]");
                
                $courses = $DB->get_records_sql($sql, [$school_id]);
                error_log("DEBUG: Found " . count($courses) . " assigned courses");
                foreach ($courses as $course) {
                    error_log("DEBUG: Assigned course - " . $course->fullname . " (ID: {$course->id}, Category: {$course->category_name})");
                }
                
                // Build hierarchical structure
                $hierarchy = [];
                $processed_categories = [];
                
                // First, build the category hierarchy
                foreach ($all_categories as $category) {
                    $path_parts = explode('/', trim($category->path, '/'));
                    
                    // Skip if this category is already processed
                    if (in_array($category->id, $processed_categories)) {
                        continue;
                    }
                    
                    $current_level = &$hierarchy;
                    $current_path = '';
                    
                    // Build nested structure based on path
                    for ($i = 0; $i < count($path_parts); $i++) {
                        $part_id = intval($path_parts[$i]);
                        if ($part_id <= 1) continue; // Skip root category
                        
                        $part_category = $all_categories[$part_id];
                        if (!$part_category) continue;
                        
                        if (!isset($current_level[$part_id])) {
                            $current_level[$part_id] = [
                                'category' => [
                                    'id' => $part_category->id,
                                    'name' => $part_category->name,
                                    'depth' => $part_category->depth,
                                    'parent' => $part_category->parent
                                ],
                                'courses' => [],
                                'subcategories' => []
                            ];
                            $processed_categories[] = $part_id;
                        }
                        
                        $current_level = &$current_level[$part_id]['subcategories'];
                    }
                }
                
                // Now assign courses to their categories
                foreach ($courses as $course) {
                    $category_id = $course->category_id;
                    
                    // Find the category in hierarchy and add the course
                    addCourseToHierarchy($hierarchy, $category_id, $course);
                }
                
                // Convert to flat array for frontend
                $flat_hierarchy = flattenHierarchy($hierarchy);
                error_log("DEBUG: Final flat hierarchy count: " . count($flat_hierarchy));
                error_log("DEBUG: Final flat hierarchy - " . print_r($flat_hierarchy, true));
                
                echo json_encode(['status' => 'success', 'courses' => $flat_hierarchy]);
            } catch (Exception $e) {
                error_log('Error in get_school_courses: ' . $e->getMessage());
                echo json_encode(['status' => 'error', 'message' => 'Failed to load school courses: ' . $e->getMessage()]);
            }
            
            error_log("=== GET SCHOOL COURSES DEBUG END ===");
            exit;
            
        case 'get_potential_courses':
            $school_id = intval($_GET['school_id']);
            
            // DEBUG: Log GET potential courses attempt
            error_log("=== GET POTENTIAL COURSES DEBUG START ===");
            error_log("School ID: $school_id");
            
            try {
                // Get all course categories with full hierarchy
                $all_categories = $DB->get_records_sql(
                    "SELECT id, name, parent, path, depth, visible
                     FROM {course_categories} 
                     WHERE visible = 1 
                     AND id > 1
                     ORDER BY path ASC",
                    []
                );
                error_log("DEBUG: Found " . count($all_categories) . " categories");
                
                // Get all courses that are NOT assigned to this company/school - SIMPLE AND RELIABLE
                $sql = "SELECT c.*, 
                            cc.name as category_name,
                            cc.id as category_id,
                            cc.parent as category_parent,
                            cc.path as category_path,
                            cc.depth as category_depth
                     FROM {course} c 
                     LEFT JOIN {course_categories} cc ON c.category = cc.id
                     LEFT JOIN {company_course} comp_course ON c.id = comp_course.courseid AND comp_course.companyid = ?
                     WHERE c.visible = 1 
                     AND c.id > 1 
                     AND c.category > 1
                     AND comp_course.courseid IS NULL
                     ORDER BY cc.path ASC, c.fullname ASC";
                     
                error_log("DEBUG: Potential courses SQL: " . $sql);
                error_log("DEBUG: Potential courses parameters: [$school_id]");
                
                $courses = $DB->get_records_sql($sql, [$school_id]);
                error_log("DEBUG: Found " . count($courses) . " potential courses");
                foreach ($courses as $course) {
                    error_log("DEBUG: Potential course - " . $course->fullname . " (ID: {$course->id}, Category: {$course->category_name})");
                }
                
                // Build hierarchical structure
                $hierarchy = [];
                $processed_categories = [];
                
                // First, build the category hierarchy
                foreach ($all_categories as $category) {
                    $path_parts = explode('/', trim($category->path, '/'));
                    
                    // Skip if this category is already processed
                    if (in_array($category->id, $processed_categories)) {
                        continue;
                    }
                    
                    $current_level = &$hierarchy;
                    $current_path = '';
                    
                    // Build nested structure based on path
                    for ($i = 0; $i < count($path_parts); $i++) {
                        $part_id = intval($path_parts[$i]);
                        if ($part_id <= 1) continue; // Skip root category
                        
                        $part_category = $all_categories[$part_id];
                        if (!$part_category) continue;
                        
                        if (!isset($current_level[$part_id])) {
                            $current_level[$part_id] = [
                                'category' => [
                                    'id' => $part_category->id,
                                    'name' => $part_category->name,
                                    'depth' => $part_category->depth,
                                    'parent' => $part_category->parent
                                ],
                                'courses' => [],
                                'subcategories' => []
                            ];
                            $processed_categories[] = $part_id;
                        }
                        
                        $current_level = &$current_level[$part_id]['subcategories'];
                    }
                }
                
                // Now assign courses to their categories
                foreach ($courses as $course) {
                    $category_id = $course->category_id;
                    
                    // Find the category in hierarchy and add the course
                    addCourseToHierarchy($hierarchy, $category_id, $course);
                }
                
                // Convert to flat array for frontend
                $flat_hierarchy = flattenHierarchy($hierarchy);
                error_log("DEBUG: Final potential flat hierarchy count: " . count($flat_hierarchy));
                
                echo json_encode(['status' => 'success', 'courses' => $flat_hierarchy]);
            } catch (Exception $e) {
                error_log('Error in get_potential_courses: ' . $e->getMessage());
                echo json_encode(['status' => 'error', 'message' => 'Failed to load potential courses: ' . $e->getMessage()]);
            }
            
            error_log("=== GET POTENTIAL COURSES DEBUG END ===");
            exit;
            
        case 'assign_course':
            $school_id = intval($_POST['school_id']);
            $course_id = intval($_POST['course_id']);
            
            // DEBUG: Log assignment attempt
            error_log("=== ASSIGN COURSE DEBUG START ===");
            error_log("School ID: $school_id");
            error_log("Course ID: $course_id");
            
            try {
                // Verify course exists
                $course = $DB->get_record('course', ['id' => $course_id]);
                if (!$course) {
                    error_log("DEBUG: Course not found with ID: $course_id");
                    echo json_encode(['status' => 'error', 'message' => 'Course not found']);
                    exit;
                }
                error_log("DEBUG: Course found - " . $course->fullname);
                
                // Verify company exists
                $companyrecord = $DB->get_record('company', ['id' => $school_id]);
                if (!$companyrecord) {
                    error_log("DEBUG: Company not found with ID: $school_id");
                    echo json_encode(['status' => 'error', 'message' => 'Company not found']);
                    exit;
                }
                error_log("DEBUG: Company found - " . $companyrecord->name);
                
                // Check if course is already assigned to this company
                $existing = $DB->get_record('company_course', ['companyid' => $school_id, 'courseid' => $course_id]);
                if ($existing) {
                    error_log("DEBUG: Course already assigned - " . print_r($existing, true));
                    echo json_encode(['status' => 'error', 'message' => 'Course is already assigned to this school']);
                    exit;
                }
                
                // USE IOMAD'S OFFICIAL METHOD - This is the key fix!
                require_once($CFG->dirroot . '/local/iomad/lib/company.php');
                $company = new company($school_id);
                
                // Get the parent level (top department) for the company
                $parentlevel = company::get_company_parentnode($school_id);
                $departmentid = $parentlevel->id;
                error_log("DEBUG: Using department ID: $departmentid");
                
                // Use the official add_course method - this handles everything properly:
                // - Inserts into company_course with correct department
                // - Ensures iomad_courses record exists
                // - Auto-enrolls managers/educators if configured
                // - Purges the cache (THIS IS CRITICAL!)
                $result = $company->add_course($course, $departmentid);
                
                if ($result) {
                    error_log("DEBUG: Course assigned successfully using official IOMAD method");
                    echo json_encode(['status' => 'success', 'message' => 'Course assigned successfully']);
                } else {
                    throw new Exception('Failed to assign course using IOMAD method');
                }
                
            } catch (Exception $e) {
                error_log('Error in assign_course: ' . $e->getMessage());
                echo json_encode(['status' => 'error', 'message' => 'Failed to assign course: ' . $e->getMessage()]);
            }
            
            error_log("=== ASSIGN COURSE DEBUG END ===");
            exit;
            
        case 'unassign_course':
            $school_id = intval($_POST['school_id']);
            $course_id = intval($_POST['course_id']);
            
            // DEBUG: Log unassignment attempt
            error_log("=== UNASSIGN COURSE DEBUG START ===");
            error_log("School ID: $school_id");
            error_log("Course ID: $course_id");
            
            try {
                // Verify course exists
                $course = $DB->get_record('course', ['id' => $course_id]);
                if (!$course) {
                    error_log("DEBUG: Course not found with ID: $course_id");
                    echo json_encode(['status' => 'error', 'message' => 'Course not found']);
                    exit;
                }
                error_log("DEBUG: Course found - " . $course->fullname);
                
                // Check if course is actually assigned to this company
                $existing = $DB->get_record('company_course', ['companyid' => $school_id, 'courseid' => $course_id]);
                if (!$existing) {
                    error_log("DEBUG: Course is not assigned to this company");
                    echo json_encode(['status' => 'error', 'message' => 'Course is not assigned to this school']);
                    exit;
                }
                error_log("DEBUG: Course is assigned, proceeding with removal");
                
                // USE IOMAD'S OFFICIAL METHOD - This is the key fix!
                require_once($CFG->dirroot . '/local/iomad/lib/company.php');
                
                // Use the official remove_course method - this handles everything properly:
                // - Removes from company_course
                // - Handles shared courses correctly
                // - Removes from licenses
                // - Unenrolls users if needed
                // - Purges the cache (THIS IS CRITICAL!)
                $result = company::remove_course($course, $school_id, 0);
                
                if ($result) {
                    error_log("DEBUG: Course unassigned successfully using official IOMAD method");
                    echo json_encode(['status' => 'success', 'message' => 'Course unassigned successfully']);
                } else {
                    throw new Exception('Failed to unassign course using IOMAD method');
                }
                
            } catch (Exception $e) {
                error_log('Error in unassign_course: ' . $e->getMessage());
                echo json_encode(['status' => 'error', 'message' => 'Failed to unassign course: ' . $e->getMessage()]);
            }
            
            error_log("=== UNASSIGN COURSE DEBUG END ===");
            exit;
    }
}

// Helper function to add course to hierarchy
function addCourseToHierarchy(&$hierarchy, $category_id, $course) {
    foreach ($hierarchy as $cat_id => &$category_data) {
        if ($cat_id == $category_id) {
            $category_data['courses'][] = $course;
            return true;
        }
        
        if (!empty($category_data['subcategories'])) {
            if (addCourseToHierarchy($category_data['subcategories'], $category_id, $course)) {
                return true;
            }
        }
    }
    return false;
}

// Helper function to flatten hierarchy for frontend and filter out empty categories
function flattenHierarchy($hierarchy) {
    $result = [];
    
    foreach ($hierarchy as $category_data) {
        // Count total courses in this category and all its subcategories
        $total_courses = count($category_data['courses']);
        if (!empty($category_data['subcategories'])) {
            $total_courses += countTotalCoursesRecursive($category_data['subcategories']);
        }
        
        // Only include categories that have courses
        if ($total_courses > 0) {
            $category_item = [
                'category' => $category_data['category'],
                'courses' => $category_data['courses'],
                'subcategories' => []
            ];
            
            // Recursively flatten subcategories (this will also filter empty ones)
            if (!empty($category_data['subcategories'])) {
                $flattened_subs = flattenHierarchy($category_data['subcategories']);
                if (!empty($flattened_subs)) {
                    $category_item['subcategories'] = $flattened_subs;
                }
            }
            
            $result[] = $category_item;
        }
    }
    
    return $result;
}

// Helper function to count total courses recursively
function countTotalCoursesRecursive($subcategories) {
    $total = 0;
    foreach ($subcategories as $subcategory_data) {
        $total += count($subcategory_data['courses']);
        if (!empty($subcategory_data['subcategories'])) {
            $total += countTotalCoursesRecursive($subcategory_data['subcategories']);
        }
    }
    return $total;
}

// Get all schools from company table
try {
    // First check if company table exists
    if (!$DB->get_manager()->table_exists('company')) {
        error_log('Company table does not exist, falling back to course categories');
        // Fallback to course categories if company table doesn't exist
    $schools = $DB->get_records_sql(
        "SELECT id, name 
         FROM {course_categories} 
         WHERE visible = 1 
         AND id > 1 
         AND parent = 0
         ORDER BY name ASC",
        []
    );
    } else {
        // Fetch schools from company table
        $schools = $DB->get_records_sql(
            "SELECT id, name 
             FROM {company} 
             ORDER BY name ASC",
            []
        );
    }
    
    // Debug: Log the result
    error_log('Main schools fetched: ' . print_r($schools, true));
    
    // If no schools found, return empty array
    if (empty($schools)) {
        $schools = [];
    }
} catch (Exception $e) {
    error_log('Error in main schools fetch: ' . $e->getMessage());
    // If all fails, return empty array
    $schools = [];
}

$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/admin/assign_to_school.php');
$PAGE->set_title('Assign Courses to School');
$PAGE->set_heading('Assign Courses to School');

echo $OUTPUT->header();

// Admin Sidebar Navigation
echo "<div class='admin-sidebar'>";
echo "<div class='sidebar-content'>";
echo "<!-- DASHBOARD Section -->";
echo "<div class='sidebar-section'>";
echo "<h3 class='sidebar-category'>DASHBOARD</h3>";
echo "<ul class='sidebar-menu'>";
echo "<li class='sidebar-item'>";
echo "<a href='{$CFG->wwwroot}/my/' class='sidebar-link'>";
echo "<i class='fa fa-th-large sidebar-icon'></i>";
echo "<span class='sidebar-text'>Admin Dashboard</span>";
echo "</a>";
echo "</li>";
echo "<li class='sidebar-item'>";
echo "<a href='{$CFG->wwwroot}/admin/search.php' class='sidebar-link'>";
echo "<i class='fa fa-cog sidebar-icon'></i>";
echo "<span class='sidebar-text'>Site Administration</span>";
echo "</a>";
echo "</li>";
echo "<li class='sidebar-item'>";
echo "<a href='#' class='sidebar-link'>";
echo "<i class='fa fa-users sidebar-icon'></i>";
echo "<span class='sidebar-text'>Community</span>";
echo "</a>";
echo "</li>";
echo "<li class='sidebar-item'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/admin/enrollments.php' class='sidebar-link'>";
echo "<i class='fa fa-graduation-cap sidebar-icon'></i>";
echo "<span class='sidebar-text'>Enrollments</span>";
echo "</a>";
echo "</li>";
echo "</ul>";
echo "</div>";

echo "<!-- TEACHERS Section -->";
echo "<div class='sidebar-section'>";
echo "<h3 class='sidebar-category'>TEACHERS</h3>";
echo "<ul class='sidebar-menu'>";
echo "<li class='sidebar-item'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/admin/teachers_list.php' class='sidebar-link'>";
echo "<i class='fa fa-users sidebar-icon'></i>";
echo "<span class='sidebar-text'>Teachers</span>";
echo "</a>";
echo "</li>";
echo "</ul>";
echo "</div>";

echo "<!-- COURSES & PROGRAMS Section -->";
echo "<div class='sidebar-section'>";
echo "<h3 class='sidebar-category'>COURSES & PROGRAMS</h3>";
echo "<ul class='sidebar-menu'>";
echo "<li class='sidebar-item'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/admin/courses.php' class='sidebar-link'>";
echo "<i class='fa fa-book sidebar-icon'></i>";
echo "<span class='sidebar-text'>Courses & Programs</span>";
echo "</a>";
echo "</li>";
echo "<li class='sidebar-item'>";
echo "<a href='#' class='sidebar-link'>";
echo "<i class='fa fa-graduation-cap sidebar-icon'></i>";
echo "<span class='sidebar-text'>Certifications</span>";
echo "</a>";
echo "</li>";
echo "<li class='sidebar-item'>";
echo "<a href='#' class='sidebar-link'>";
echo "<i class='fa fa-clipboard-list sidebar-icon'></i>";
echo "<span class='sidebar-text'>Assessments</span>";
echo "</a>";
echo "</li>";
echo "<li class='sidebar-item active'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/admin/schools_management.php' class='sidebar-link'>";
echo "<i class='fa fa-school sidebar-icon'></i>";
echo "<span class='sidebar-text'>Schools</span>";
echo "</a>";
echo "</li>";
echo "</ul>";
echo "</div>";

echo "<!-- INSIGHTS Section -->";
echo "<div class='sidebar-section'>";
echo "<h3 class='sidebar-category'>INSIGHTS</h3>";
echo "<ul class='sidebar-menu'>";
echo "<li class='sidebar-item'>";
echo "<a href='{$CFG->wwwroot}/local/edwiserreports/index.php' class='sidebar-link'>";
echo "<i class='fa fa-chart-bar sidebar-icon'></i>";
echo "<span class='sidebar-text'>Analytics</span>";
echo "</a>";
echo "</li>";
echo "<li class='sidebar-item'>";
echo "<a href='#' class='sidebar-link'>";
echo "<i class='fa fa-chart-line sidebar-icon'></i>";
echo "<span class='sidebar-text'>Predictive Models</span>";
echo "</a>";
echo "</li>";
echo "<li class='sidebar-item'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/admin/superreports/index.php' class='sidebar-link'>";
echo "<i class='fa fa-file-alt sidebar-icon'></i>";
echo "<span class='sidebar-text'>Reports</span>";
echo "</a>";
echo "</li>";
echo "<li class='sidebar-item'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/admin/competency_maps.php' class='sidebar-link'>";
echo "<i class='fa fa-map sidebar-icon'></i>";
echo "<span class='sidebar-text'>Competency</span>";
echo "</a>";
echo "</li>";
echo "</ul>";
echo "</div>";

echo "<!-- SETTINGS Section -->";
echo "<div class='sidebar-section'>";
echo "<h3 class='sidebar-category'>SETTINGS</h3>";
echo "<ul class='sidebar-menu'>";
echo "<li class='sidebar-item'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/admin/user_profile_management.php' class='sidebar-link'>";
echo "<i class='fa fa-cog sidebar-icon'></i>";
echo "<span class='sidebar-text'>System Settings</span>";
echo "</a>";
echo "</li>";
echo "<li class='sidebar-item'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/admin/users_management_dashboard.php' class='sidebar-link'>";
echo "<i class='fa fa-user-friends sidebar-icon'></i>";
echo "<span class='sidebar-text'>User Management</span>";
echo "</a>";
echo "</li>";
echo "<li class='sidebar-item'>";
echo "<a href='{$CFG->wwwroot}/theme/remui_kids/cohorts/index.php' class='sidebar-link'>";
echo "<i class='fa fa-users-cog sidebar-icon'></i>";
echo "<span class='sidebar-text'>Cohort Navigation</span>";
echo "</a>";
echo "</li>";
echo "</ul>";
echo "</div>";
echo "</div>";
echo "</div>";

// Sidebar toggle button for mobile
echo "<button class='sidebar-toggle' onclick='toggleSidebar()' aria-label='Toggle sidebar'>";
echo "<i class='fa fa-bars'></i>";
echo "</button>";

// Main content wrapper
echo "<div class='admin-main-content'>";
?>

<style>
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', sans-serif;
    background: linear-gradient(135deg, #fce4ec 0%, #f3e5f5 50%, #e8f5e8 100%);
    min-height: 100vh;
    overflow-x: hidden;
}

/* Admin Sidebar Navigation - Sticky on all pages */
.admin-sidebar {
    position: fixed !important;
    top: 0;
    left: 0;
    width: 280px;
    height: 100vh;
    background: white;
    border-right: 1px solid #e9ecef;
    z-index: 1000;
    overflow-y: auto;
    box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
    will-change: transform;
    backface-visibility: hidden;
}

.admin-sidebar .sidebar-content {
    padding: 6rem 0 2rem 0;
}

.admin-sidebar .sidebar-section {
    margin-bottom: 2rem;
}

.admin-sidebar .sidebar-category {
    font-size: 0.75rem;
    font-weight: 700;
    color: #6c757d;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 1rem;
    padding: 0 2rem;
    margin-top: 0;
}

.admin-sidebar .sidebar-menu {
    list-style: none;
    padding: 0;
    margin: 0;
}

.admin-sidebar .sidebar-item {
    margin-bottom: 0.25rem;
}

.admin-sidebar .sidebar-link {
    display: flex;
    align-items: center;
    padding: 1rem 2rem;
    color: #495057;
    text-decoration: none;
    transition: all 0.3s ease;
    position: relative;
    font-weight: 500;
    font-size: 0.95rem;
}

.admin-sidebar .sidebar-link:hover {
    background: #f8f9fa;
    color: #2196F3;
    padding-left: 2.5rem;
}

.admin-sidebar .sidebar-item.active .sidebar-link {
    background: linear-gradient(90deg, rgba(33, 150, 243, 0.1) 0%, transparent 100%);
    color: #2196F3;
    border-left: 4px solid #2196F3;
    font-weight: 600;
}

.admin-sidebar .sidebar-icon {
    margin-right: 1rem;
    font-size: 1.1rem;
    width: 20px;
    text-align: center;
}

/* Main content area with sidebar - FULL SCREEN */
.admin-main-content {
    position: fixed;
    top: 0;
    left: 280px;
    width: calc(100vw - 280px);
    height: 100vh;
    background-color: #ffffff;
    overflow-y: auto;
    z-index: 99;
    will-change: transform;
    backface-visibility: hidden;
    padding-top: 80px;
}

/* Sidebar toggle button for mobile */
.sidebar-toggle {
    display: none;
    position: fixed;
    top: 20px;
    left: 20px;
    z-index: 1001;
    background: #2196F3;
    color: white;
    border: none;
    width: 45px;
    height: 45px;
    border-radius: 50%;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(33, 150, 243, 0.4);
    transition: all 0.3s ease;
}

.sidebar-toggle:hover {
    background: #1976D2;
    transform: scale(1.1);
}

/* Mobile responsive */
@media (max-width: 768px) {
    .admin-sidebar {
        position: fixed;
        top: 0;
        left: -280px;
        transition: left 0.3s ease;
    }
    
    .admin-sidebar.sidebar-open {
        left: 0;
    }
    
    .admin-main-content {
        position: relative;
        left: 0;
        width: 100vw;
        height: auto;
        min-height: 100vh;
        padding-top: 20px;
    }
    
    .sidebar-toggle {
        display: flex;
        align-items: center;
        justify-content: center;
    }
}

<style>
/* Modern Assign to School Page Styles */
.assign-container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
    background: linear-gradient(135deg, #e1bee7 0%, #f8bbd9 100%);
    min-height: 100vh;
}

.assign-header {
    text-align: center;
    margin-bottom: 30px;
    color: #374151;
    position: relative;
}

.assign-header h1 {
    font-size: 2.2rem;
    font-weight: 700;
    margin-bottom: 8px;
    color: #1e293b;
    line-height: 1.2;
}

.assign-header p {
    font-size: 1rem;
    color: #64748b;
    margin-bottom: 0;
    font-weight: 500;
}

/* School Selection */
.school-selection {
    background: white;
    border-radius: 8px;
    padding: 16px 20px;
    margin-bottom: 20px;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
    border: 1px solid #e5e7eb;
    max-width: 800px;
    margin-left: 12px;
    margin-right: auto;
}

.school-selection-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
}

.school-selection h3 {
    color: #374151;
    margin: 0;
    font-size: 1.1rem;
    font-weight: 600;
}

.iomad-dashboard-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 16px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    text-decoration: none;
    border-radius: 6px;
    font-size: 0.9rem;
    font-weight: 500;
    transition: all 0.3s ease;
    box-shadow: 0 2px 4px rgba(102, 126, 234, 0.3);
}

.iomad-dashboard-btn:hover {
    background: linear-gradient(135deg, #5a6fd8 0%, #6a4190 100%);
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(102, 126, 234, 0.4);
    color: white;
    text-decoration: none;
}

.iomad-dashboard-btn i {
    font-size: 0.8rem;
}

.school-dropdown {
    position: relative;
    width: 100%;
}

.school-select {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    font-size: 1rem;
    background: white;
    cursor: pointer;
    transition: border-color 0.2s ease;
    appearance: none;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m6 8 4 4 4-4'/%3e%3c/svg%3e");
    background-position: right 12px center;
    background-repeat: no-repeat;
    background-size: 16px;
}

.school-select:focus {
    outline: none;
    border-color: #22c55e;
    box-shadow: 0 0 0 2px rgba(34, 197, 94, 0.1);
}

.school-select:hover {
    border-color: #9ca3af;
}

/* Main Assignment Interface */
.assignment-interface {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    gap: 20px;
    margin-bottom: 30px;
    animation: fadeInUp 0.8s ease-out;
}

.course-panel {
    background: white;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    border: 1px solid #e9ecef;
    transition: all 0.2s ease;
    min-height: 500px;
}

.course-panel:hover {
    box-shadow: 0 6px 16px rgba(0,0,0,0.15);
}

.panel-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid #e5e7eb;
}

.panel-title {
    font-size: 1.2rem;
    font-weight: 600;
    color: #374151;
    margin: 0;
}

.course-count {
    background: #22c55e;
    color: white;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 0.85rem;
    font-weight: 500;
}

.search-container {
    margin-bottom: 20px;
    position: relative;
}

.search-input {
    width: 100%;
    padding: 8px 12px 8px 36px;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    font-size: 0.95rem;
    transition: border-color 0.2s ease;
    background: white;
}

.search-input:focus {
    outline: none;
    border-color: #22c55e;
    box-shadow: 0 0 0 2px rgba(34, 197, 94, 0.1);
}

.search-input:hover {
    border-color: #9ca3af;
}

.search-icon {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #6b7280;
    font-size: 1rem;
}

.course-list {
    max-height: 500px;
    overflow-y: auto;
    border-radius: 15px;
    background: #f8f9fa;
    padding: 10px;
}

.course-item {
    background: white;
    border-radius: 12px;
    padding: 15px;
    margin-bottom: 10px;
    border: 2px solid transparent;
    transition: all 0.3s ease;
    cursor: pointer;
    position: relative;
    overflow: hidden;
}

.course-item::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    transform: scaleX(0);
    transition: transform 0.3s ease;
}

.course-item:hover::before {
    transform: scaleX(1);
}

.course-item:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    border-color: #667eea;
}

.course-item.selected {
    border-color: #28a745;
    background: linear-gradient(135deg, rgba(40, 167, 69, 0.1) 0%, rgba(40, 167, 69, 0.05) 100%);
}

.course-item.selected::before {
    background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
    transform: scaleX(1);
}

.course-name {
    font-size: 1.1rem;
    font-weight: 600;
    color: #333;
    margin-bottom: 5px;
    line-height: 1.3;
}

.course-category {
    font-size: 0.9rem;
    color: #6c757d;
    margin-bottom: 8px;
}

.course-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 0.85rem;
    color: #6c757d;
}

.enrollment-badge {
    background: #e3f2fd;
    color: #1976d2;
    padding: 4px 8px;
    border-radius: 12px;
    font-weight: 500;
}

.warning-badge {
    background: #fff3cd;
    color: #856404;
    padding: 4px 8px;
    border-radius: 12px;
    font-weight: 500;
}

/* Action Buttons */
.action-buttons {
    display: flex;
    flex-direction: column;
    gap: 12px;
    align-items: center;
    justify-content: center;
    padding: 20px 10px;
}

.action-btn {
    background: #22c55e;
    color: white;
    border: none;
    padding: 10px 16px;
    border-radius: 8px;
    font-size: 0.9rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    gap: 6px;
    width: 100px;
    justify-content: center;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.action-btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
}

.action-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    transform: none;
}

.action-btn.add {
    background: #22c55e;
    color: white;
}

.action-btn.add:hover {
    background: #16a34a;
}

.action-btn.remove {
    background: #ef4444;
    color: white;
}

.action-btn.remove:hover {
    background: #dc2626;
}

/* Warning Section */
.warning-section {
    background: rgba(255, 255, 255, 0.95);
    border-radius: 20px;
    padding: 25px;
    margin-bottom: 30px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255,255,255,0.3);
    animation: fadeInUp 1s ease-out;
}

.warning-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 15px;
}

.warning-icon {
    background: linear-gradient(135deg, #ffc107 0%, #ff8c00 100%);
    color: white;
    width: 50px;
    height: 50px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    animation: pulse 2s infinite;
}

.warning-title {
    font-size: 1.3rem;
    font-weight: 700;
    color: #333;
    margin: 0;
}

.warning-content {
    background: #fff3cd;
    border: 1px solid #ffeaa7;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 20px;
}

.warning-text {
    color: #856404;
    font-size: 1rem;
    line-height: 1.6;
    margin: 0;
}

.confirmation-section {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 15px;
    border: 2px solid #e9ecef;
}

.confirmation-checkbox {
    width: 20px;
    height: 20px;
    accent-color: #dc3545;
    cursor: pointer;
}

.confirmation-label {
    font-size: 1rem;
    font-weight: 600;
    color: #333;
    cursor: pointer;
    margin: 0;
}

/* Loading States */
.loading {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px;
    color: #6c757d;
}

.loading-spinner {
    width: 40px;
    height: 40px;
    border: 4px solid #f3f3f3;
    border-top: 4px solid #667eea;
    border-radius: 50%;
    animation: spin 1s linear infinite;
    margin-right: 15px;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Animations */
@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.course-item {
    animation: slideInLeft 0.3s ease-out;
}

@keyframes slideInLeft {
    from {
        opacity: 0;
        transform: translateX(-20px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

/* Responsive Design */
@media (max-width: 768px) {
    .assignment-interface {
        grid-template-columns: 1fr;
        gap: 20px;
    }
    
    .action-buttons {
        flex-direction: row;
        justify-content: center;
    }
    
    .assign-header h1 {
        font-size: 2rem;
    }
    
    .course-panel {
        padding: 20px;
    }
    
    .school-selection-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }
    
    .iomad-dashboard-btn {
        align-self: stretch;
        justify-content: center;
    }
}

/* Custom Scrollbar */
.course-list::-webkit-scrollbar {
    width: 8px;
}

.course-list::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 10px;
}

.course-list::-webkit-scrollbar-thumb {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 10px;
}

.course-list::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(135deg, #5a6fd8 0%, #6a4190 100%);
}

/* Hierarchical Course Structure - Clean and Simple */
.category-group {
    margin-bottom: 12px;
    border: 1px solid #e9ecef;
    border-radius: 8px;
    overflow: hidden;
    background: white;
    transition: border-color 0.2s ease;
}

.category-group:hover {
    border-color: #22c55e;
}

/* Nested category styling */
.category-group .category-group {
    margin-left: 24px;
    margin-bottom: 8px;
    border-left: 2px solid #22c55e;
    background: #f9fffe;
}

.category-group .category-group .category-group {
    margin-left: 24px;
    border-left: 2px solid #16a34a;
    background: #f0fdf4;
}

.category-header {
    background: #f8f9fa;
    color: #374151;
    padding: 12px 16px;
    cursor: pointer;
    display: flex;
    justify-content: space-between;
    align-items: center;
    transition: background-color 0.2s ease;
    border-bottom: 1px solid #e9ecef;
}

.category-header:hover {
    background: #e9ecef;
}

.category-header-left {
    display: flex;
    align-items: center;
    gap: 15px;
    flex: 1;
}

.category-select-all {
    background: white;
    color: #22c55e;
    border: 1px solid #22c55e;
    padding: 6px 12px;
    border-radius: 6px;
    font-size: 0.85rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
}

.category-select-all:hover {
    background: #22c55e;
    color: white;
}

.category-select-all.selected {
    background: #22c55e;
    color: white;
    border-color: #22c55e;
}

.category-select-all.selected:hover {
    background: #16a34a;
    border-color: #16a34a;
}

/* Subcategory header styling */
.category-header.subcategory-header {
    background: #f1f5f9;
    border-left: 2px solid #22c55e;
}

.category-header.subcategory-header:hover {
    background: #e2e8f0;
}

.category-title {
    margin: 0;
    font-size: 1rem;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 8px;
    color: #374151;
}

.category-count {
    background: #f3f4f6;
    color: #6b7280;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 0.85rem;
    font-weight: 500;
    border: 1px solid #e5e7eb;
}

.toggle-icon {
    transition: transform 0.2s ease;
    color: #6b7280;
}

.category-content {
    padding: 16px;
    background: white;
}

.direct-courses-section {
    margin-bottom: 16px;
    background: #f9fffe;
    border-radius: 6px;
    padding: 12px;
    border-left: 2px solid #22c55e;
}



.section-title {
    margin: 0 0 12px 0;
    font-size: 0.9rem;
    font-weight: 600;
    color: #374151;
    display: flex;
    align-items: center;
    gap: 6px;
}


.courses-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

/* Enhanced Course Item Styling */
.course-item {
    background: white;
    border-radius: 8px;
    padding: 12px;
    border: 1px solid #e0e0e0;
    transition: all 0.3s ease;
    cursor: pointer;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.course-item:hover {
    transform: translateX(5px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    border-color: #64b5f6;
}

.course-info {
    flex: 1;
}

.course-name {
    font-weight: 600;
    color: #333;
    margin-bottom: 4px;
    font-size: 0.95rem;
}

.course-category {
    font-size: 0.8rem;
    color: #666;
    display: flex;
    align-items: center;
    gap: 4px;
}

.course-meta {
    display: flex;
    flex-direction: column;
    gap: 4px;
    align-items: flex-end;
}

.enrollment-badge, .warning-badge {
    padding: 2px 6px;
    border-radius: 4px;
    font-size: 0.7rem;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 3px;
}

.enrollment-badge {
    background: #f0fdf4;
    color: #16a34a;
    border: 1px solid #bbf7d0;
}

.warning-badge {
    background: #fef3c7;
    color: #d97706;
    border: 1px solid #fde68a;
}
</style>

<div class="assign-container">
    <div class="assign-header">
        <h1>Assign Courses to School</h1>
        <p>Manage course assignments for educational institutions</p>
    </div>

    <!-- School Selection -->
    <div class="school-selection">
        <div class="school-selection-header">
            <h3>Select School</h3>
            <a href="<?php echo $CFG->wwwroot; ?>/blocks/iomad_company_admin/company_courses_form.php" 
               class="iomad-dashboard-btn" 
               title="Open IOMAD's official course assignment dashboard">
                <i class="fa fa-external-link-alt"></i>
                Manage Course Assigning through IOMAD Dashboard
            </a>
        </div>
        <div class="school-dropdown">
            <select class="school-select" id="schoolSelect">
                <option value="">Choose a school...</option>
                <?php foreach ($schools as $school): ?>
                    <option value="<?php echo $school->id; ?>"><?php echo htmlspecialchars($school->name); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <!-- Assignment Interface -->
    <div class="assignment-interface" id="assignmentInterface" style="display: none;">
        <!-- School Courses Panel -->
        <div class="course-panel">
            <div class="panel-header">
                <h3 class="panel-title">School Courses</h3>
                <div class="course-count" id="schoolCourseCount">0</div>
            </div>
            <div class="search-container">
                <i class="fa fa-search search-icon"></i>
                <input type="text" class="search-input" id="schoolSearch" placeholder="Search school courses...">
            </div>
            <div class="course-list" id="schoolCourseList">
                <div class="loading">
                    <div class="loading-spinner"></div>
                    Loading courses...
                </div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="action-buttons">
            <button class="action-btn add" id="addBtn" disabled>
                <i class="fa fa-arrow-left"></i>
                Add
            </button>
            <button class="action-btn remove" id="removeBtn" disabled>
                Remove
                <i class="fa fa-arrow-right"></i>
            </button>
        </div>

        <!-- Potential Courses Panel -->
        <div class="course-panel">
            <div class="panel-header">
                <h3 class="panel-title">Potential Courses</h3>
                <div class="course-count" id="potentialCourseCount">0</div>
            </div>
            <div class="search-container">
                <i class="fa fa-search search-icon"></i>
                <input type="text" class="search-input" id="potentialSearch" placeholder="Search potential courses...">
            </div>
            <div class="course-list" id="potentialCourseList">
                <div class="loading">
                    <div class="loading-spinner"></div>
                    Loading courses...
                </div>
            </div>
        </div>
    </div>

    <!-- Warning Section -->
    <div class="warning-section" id="warningSection" style="display: none;">
        <div class="warning-header">
            <div class="warning-icon">
                <i class="fa fa-exclamation-triangle"></i>
            </div>
            <h3 class="warning-title">Important Warning</h3>
        </div>
        <div class="warning-content">
            <p class="warning-text">
                <strong>WARNING:</strong> If "(existing enrollments)" is shown you must tick the box beneath to allow add or remove. 
                If you do this, all users will be unenrolled and ALL THEIR DATA (for that course) IS LOST. This cannot be undone.
            </p>
        </div>
        <div class="confirmation-section">
            <input type="checkbox" class="confirmation-checkbox" id="confirmUnenroll">
            <label for="confirmUnenroll" class="confirmation-label">OK to unenroll users</label>
        </div>
    </div>
</div>

<script>
// Global variables
let selectedSchool = null;
let schoolCourses = [];
let potentialCourses = [];
let selectedSchoolCourses = [];
let selectedPotentialCourses = [];

// Initialize page
document.addEventListener('DOMContentLoaded', function() {
    initializeEventListeners();
});

function initializeEventListeners() {
    // School selection
    document.getElementById('schoolSelect').addEventListener('change', handleSchoolChange);
    
    // Search functionality
    document.getElementById('schoolSearch').addEventListener('input', (e) => filterCourses('school', e.target.value));
    document.getElementById('potentialSearch').addEventListener('input', (e) => filterCourses('potential', e.target.value));
    
    // Action buttons
    document.getElementById('addBtn').addEventListener('click', addSelectedCourses);
    document.getElementById('removeBtn').addEventListener('click', removeSelectedCourses);
    
    // Confirmation checkbox
    document.getElementById('confirmUnenroll').addEventListener('change', updateActionButtons);
}

function handleSchoolChange(event) {
    const schoolId = event.target.value;
    if (schoolId) {
        selectedSchool = schoolId;
        document.getElementById('assignmentInterface').style.display = 'grid';
        loadSchoolCourses();
        loadPotentialCourses();
    } else {
        selectedSchool = null;
        document.getElementById('assignmentInterface').style.display = 'none';
        document.getElementById('warningSection').style.display = 'none';
    }
}

async function loadSchoolCourses() {
    try {
        showLoading('schoolCourseList');
        const response = await fetch(`?action=get_school_courses&school_id=${selectedSchool}`);
        const data = await response.json();
        
        if (data.status === 'success' && data.courses) {
            schoolCourses = data.courses;
            renderCourses('schoolCourseList', schoolCourses, 'school');
            updateCourseCount('schoolCourseCount', schoolCourses.length);
        } else {
            schoolCourses = [];
            renderCourses('schoolCourseList', [], 'school');
            updateCourseCount('schoolCourseCount', 0);
        }
    } catch (error) {
        console.error('Error loading school courses:', error);
        showError('schoolCourseList', 'Failed to load school courses');
    }
}

async function loadPotentialCourses() {
    try {
        showLoading('potentialCourseList');
        const response = await fetch(`?action=get_potential_courses&school_id=${selectedSchool}`);
        const data = await response.json();
        
        if (data.status === 'success' && data.courses) {
            potentialCourses = data.courses;
            renderCourses('potentialCourseList', potentialCourses, 'potential');
            updateCourseCount('potentialCourseCount', potentialCourses.length);
        } else {
            potentialCourses = [];
            renderCourses('potentialCourseList', [], 'potential');
            updateCourseCount('potentialCourseCount', 0);
        }
    } catch (error) {
        console.error('Error loading potential courses:', error);
        showError('potentialCourseList', 'Failed to load potential courses');
    }
}

function renderCourses(containerId, courses, type) {
    const container = document.getElementById(containerId);
    
    if (!container) {
        console.error('Container not found:', containerId);
        return;
    }
    
    if (!courses || courses.length === 0) {
        container.innerHTML = '<div class="loading">No courses found</div>';
        return;
    }
    
    // For both potential and school courses, render hierarchical structure if available
    if (courses[0] && courses[0].category) {
        const hierarchyHtml = renderCategoryHierarchy(courses, type);
        if (hierarchyHtml.trim() === '') {
            container.innerHTML = '<div class="loading">No courses found</div>';
            return;
        }
        container.innerHTML = hierarchyHtml;
    } else {
        // Fallback: render simple list for non-hierarchical data
        container.innerHTML = courses.map(course => {
            if (!course) return '';
            return `
                <div class="course-item" data-course-id="${course.id || ''}" data-type="${type}">
                    <div class="course-info">
                        <div class="course-name">${escapeHtml(course.fullname || 'Unknown Course')}</div>
                        <div class="course-category">
                            <i class="fa fa-tag"></i>
                            ${escapeHtml(course.category_name || 'Uncategorized')}
                        </div>
                    </div>
                    <div class="course-meta">
                        <span class="enrollment-badge">
                            <i class="fa fa-hashtag"></i>
                            ${course.idnumber || 'No ID'}
                        </span>
                        ${course.id > 1 ? '<span class="warning-badge"><i class="fa fa-users"></i> Existing enrollments</span>' : ''}
                    </div>
                </div>
            `;
        }).join('');
    }
    
    // Add click listeners
    container.querySelectorAll('.course-item').forEach(item => {
        item.addEventListener('click', () => toggleCourseSelection(item, type));
    });
}

function renderCategoryHierarchy(categories, type, level = 0) {
    return categories.map(categoryGroup => {
        if (!categoryGroup || !categoryGroup.category) return '';
        
        const category = categoryGroup.category;
        const totalCourses = countTotalCourses(categoryGroup);
        
        // Skip categories with no courses
        if (totalCourses === 0) return '';
        
        const indent = level * 20;
        
        // Create unique IDs for each panel to avoid conflicts
        const uniqueCategoryId = `${type}_${category.id}`;
        
        let html = `
            <div class="category-group" style="margin-left: ${indent}px;">
                <div class="category-header ${level > 0 ? 'subcategory-header' : ''}">
                    <div class="category-header-left" onclick="toggleCategory('${uniqueCategoryId}')">
                        <h4 class="category-title">
                            <i class="fa fa-folder${level > 0 ? '-open' : ''}"></i>
                            ${escapeHtml(category.name)}
                        </h4>
                        <span class="category-count">${totalCourses} courses</span>
                    </div>
                    <button class="category-select-all" 
                            data-category-id="${category.id}" 
                            onclick="event.stopPropagation(); selectAllInCategory('${category.id}', '${type}')"
                            title="Select all ${totalCourses} courses in this category">
                        <i class="fa fa-check-double"></i>
                        Select All (${totalCourses})
                    </button>
                    <i class="fa fa-chevron-down toggle-icon" id="toggle-${uniqueCategoryId}" onclick="toggleCategory('${uniqueCategoryId}')"></i>
                </div>
                <div class="category-content" id="category-${uniqueCategoryId}" style="display: none;">
        `;
        
        // Direct courses in this category
        if (categoryGroup.courses && categoryGroup.courses.length > 0) {
            html += `
                <div class="direct-courses-section">
                    <h5 class="section-title">
                        <i class="fa fa-book"></i>
                        Courses (${categoryGroup.courses.length})
                    </h5>
                    <div class="courses-list">
            `;
            categoryGroup.courses.forEach(course => {
                html += `
                    <div class="course-item" data-course-id="${course.id}" data-type="${type}">
                        <div class="course-info">
                            <div class="course-name">${escapeHtml(course.fullname || 'Unknown Course')}</div>
                            <div class="course-category">
                                <i class="fa fa-tag"></i>
                                ${escapeHtml(course.category_name || 'Uncategorized')}
                            </div>
                        </div>
                        <div class="course-meta">
                            <span class="enrollment-badge">
                                <i class="fa fa-hashtag"></i>
                                ${course.idnumber || 'No ID'}
                            </span>
                            ${course.id > 1 ? '<span class="warning-badge"><i class="fa fa-users"></i> Existing enrollments</span>' : ''}
                        </div>
                    </div>
                `;
            });
            html += '</div></div>';
        }
        
        // Subcategories - render directly without container headers (only if they have courses)
        if (categoryGroup.subcategories && categoryGroup.subcategories.length > 0) {
            const subcategoryHtml = renderCategoryHierarchy(categoryGroup.subcategories, type, level + 1);
            if (subcategoryHtml.trim() !== '') {
                html += subcategoryHtml;
            }
        }
        
        html += '</div></div>';
        return html;
    }).join('');
}

function countTotalCourses(categoryGroup) {
    let total = 0;
    
    // Count direct courses
    if (categoryGroup.courses) {
        total += categoryGroup.courses.length;
    }
    
    // Count courses in subcategories
    if (categoryGroup.subcategories) {
        categoryGroup.subcategories.forEach(sub => {
            total += countTotalCourses(sub);
        });
    }
    
    return total;
}

function toggleCourseSelection(item, type) {
    const courseId = item.dataset.courseId;
    
    if (type === 'school') {
        if (selectedSchoolCourses.includes(courseId)) {
            selectedSchoolCourses = selectedSchoolCourses.filter(id => id !== courseId);
            item.classList.remove('selected');
        } else {
            selectedSchoolCourses.push(courseId);
            item.classList.add('selected');
        }
    } else {
        if (selectedPotentialCourses.includes(courseId)) {
            selectedPotentialCourses = selectedPotentialCourses.filter(id => id !== courseId);
            item.classList.remove('selected');
        } else {
            selectedPotentialCourses.push(courseId);
            item.classList.add('selected');
        }
    }
    
    // Update category "Select All" button state for both types
    updateCategorySelectAllButtons(type);
    
    updateActionButtons();
}

function updateCategorySelectAllButtons(type) {
    // Get all category select-all buttons for the specific type
    const container = type === 'school' ? 'schoolCourseList' : 'potentialCourseList';
    const selectAllButtons = document.getElementById(container).querySelectorAll('.category-select-all');
    
    selectAllButtons.forEach(btn => {
        const categoryId = btn.dataset.categoryId;
        const uniqueCategoryId = `${type}_${categoryId}`;
        const categoryContent = document.getElementById(`category-${uniqueCategoryId}`);
        
        if (!categoryContent) return;
        
        const courseItems = categoryContent.querySelectorAll('.course-item');
        if (courseItems.length === 0) return;
        
        const totalCount = courseItems.length;
        const allSelected = Array.from(courseItems).every(item => item.classList.contains('selected'));
        
        if (allSelected) {
            btn.classList.add('selected');
            btn.innerHTML = `<i class="fa fa-times-circle"></i> Deselect All (${totalCount})`;
            btn.title = `Deselect all ${totalCount} courses in this category`;
        } else {
            btn.classList.remove('selected');
            btn.innerHTML = `<i class="fa fa-check-double"></i> Select All (${totalCount})`;
            btn.title = `Select all ${totalCount} courses in this category`;
        }
    });
}

function updateActionButtons() {
    const addBtn = document.getElementById('addBtn');
    const removeBtn = document.getElementById('removeBtn');
    const confirmCheckbox = document.getElementById('confirmUnenroll');
    
    // Update add button
    addBtn.disabled = selectedPotentialCourses.length === 0;
    
    // Update remove button
    removeBtn.disabled = selectedSchoolCourses.length === 0;
    
    // Show warning if needed
    const hasEnrollments = selectedSchoolCourses.some(courseId => {
        const course = schoolCourses.find(c => c.id == courseId);
        return course && course.id > 1;
    });
    
    if (hasEnrollments) {
        document.getElementById('warningSection').style.display = 'block';
        removeBtn.disabled = !confirmCheckbox.checked;
    } else {
        document.getElementById('warningSection').style.display = 'none';
    }
}

async function addSelectedCourses() {
    if (selectedPotentialCourses.length === 0) return;
    
    try {
        for (const courseId of selectedPotentialCourses) {
            const formData = new FormData();
            formData.append('school_id', selectedSchool);
            formData.append('course_id', courseId);
            
            const response = await fetch('?action=assign_course', {
                method: 'POST',
                body: formData
            });
            
            const data = await response.json();
            if (data.status !== 'success') {
                throw new Error(data.message);
            }
        }
        
        // Refresh both lists
        await loadSchoolCourses();
        await loadPotentialCourses();
        
        // Clear selections
        selectedPotentialCourses = [];
        clearSelections('potential');
        
        showMessage('Courses assigned successfully!', 'success');
    } catch (error) {
        console.error('Error assigning courses:', error);
        showMessage('Failed to assign courses: ' + error.message, 'error');
    }
}

async function removeSelectedCourses() {
    if (selectedSchoolCourses.length === 0) return;
    
    try {
        for (const courseId of selectedSchoolCourses) {
            const formData = new FormData();
            formData.append('school_id', selectedSchool);
            formData.append('course_id', courseId);
            
            const response = await fetch('?action=unassign_course', {
                method: 'POST',
                body: formData
            });
            
            const data = await response.json();
            if (data.status !== 'success') {
                throw new Error(data.message);
            }
        }
        
        // Refresh both lists
        await loadSchoolCourses();
        await loadPotentialCourses();
        
        // Clear selections
        selectedSchoolCourses = [];
        clearSelections('school');
        
        showMessage('Courses unassigned successfully!', 'success');
    } catch (error) {
        console.error('Error unassigning courses:', error);
        showMessage('Failed to unassign courses: ' + error.message, 'error');
    }
}

function clearSelections(type) {
    const container = type === 'school' ? 'schoolCourseList' : 'potentialCourseList';
    document.getElementById(container).querySelectorAll('.course-item.selected').forEach(item => {
        item.classList.remove('selected');
    });
    
    // Reset "Select All" buttons for potential courses
    if (type === 'potential') {
        document.querySelectorAll('.category-select-all').forEach(btn => {
            const categoryId = btn.dataset.categoryId;
            const categoryContent = document.getElementById(`category-${categoryId}`);
            
            if (categoryContent) {
                const totalCount = categoryContent.querySelectorAll('.course-item').length;
                btn.classList.remove('selected');
                btn.innerHTML = `<i class="fa fa-check-double"></i> Select All (${totalCount})`;
                btn.title = `Select all ${totalCount} courses in this category`;
            }
        });
    }
}

function filterCourses(type, searchTerm) {
    const container = type === 'school' ? 'schoolCourseList' : 'potentialCourseList';
    const courses = type === 'school' ? schoolCourses : potentialCourses;
    
    const filteredCourses = courses.filter(course => 
        course.fullname.toLowerCase().includes(searchTerm.toLowerCase()) ||
        (course.category_name && course.category_name.toLowerCase().includes(searchTerm.toLowerCase()))
    );
    
    renderCourses(container, filteredCourses, type);
}

function updateCourseCount(elementId, count) {
    document.getElementById(elementId).textContent = count;
}

function selectAllInCategory(categoryId, type) {
    // Get the specific panel's container to avoid cross-panel interference
    const panelContainer = type === 'school' ? 'schoolCourseList' : 'potentialCourseList';
    const uniqueCategoryId = `${type}_${categoryId}`;
    const categoryContent = document.getElementById(`category-${uniqueCategoryId}`);
    const selectAllBtn = document.getElementById(`${panelContainer}`).querySelector(`button.category-select-all[data-category-id="${categoryId}"]`);
    
    if (!categoryContent || !selectAllBtn) return;
    
    // Get all course items in this category (including nested ones) within the specific panel
    const courseItems = categoryContent.querySelectorAll('.course-item');
    const totalCount = courseItems.length;
    
    // Check if all courses are already selected
    const allSelected = Array.from(courseItems).every(item => item.classList.contains('selected'));
    
    if (allSelected) {
        // Deselect all courses in this category and its subcategories
        courseItems.forEach(item => {
            const courseId = item.dataset.courseId;
            if (type === 'potential' && selectedPotentialCourses.includes(courseId)) {
                selectedPotentialCourses = selectedPotentialCourses.filter(id => id !== courseId);
                item.classList.remove('selected');
            } else if (type === 'school' && selectedSchoolCourses.includes(courseId)) {
                selectedSchoolCourses = selectedSchoolCourses.filter(id => id !== courseId);
                item.classList.remove('selected');
            }
        });
        
        // Also update nested category select-all buttons within the same panel
        const nestedSelectAllBtns = categoryContent.querySelectorAll('.category-select-all');
        nestedSelectAllBtns.forEach(btn => {
            if (btn !== selectAllBtn) {
                btn.classList.remove('selected');
                const nestedCategoryId = btn.dataset.categoryId;
                const uniqueNestedCategoryId = `${type}_${nestedCategoryId}`;
                const nestedCategoryContent = document.getElementById(`category-${uniqueNestedCategoryId}`);
                if (nestedCategoryContent) {
                    const nestedCount = nestedCategoryContent.querySelectorAll('.course-item').length;
                    btn.innerHTML = `<i class="fa fa-check-double"></i> Select All (${nestedCount})`;
                    btn.title = `Select all ${nestedCount} courses in this category`;
                }
            }
        });
        
        selectAllBtn.classList.remove('selected');
        selectAllBtn.innerHTML = `<i class="fa fa-check-double"></i> Select All (${totalCount})`;
        selectAllBtn.title = `Select all ${totalCount} courses in this category`;
    } else {
        // Select all courses in this category and its subcategories
        courseItems.forEach(item => {
            const courseId = item.dataset.courseId;
            if (type === 'potential' && !selectedPotentialCourses.includes(courseId)) {
                selectedPotentialCourses.push(courseId);
                item.classList.add('selected');
            } else if (type === 'school' && !selectedSchoolCourses.includes(courseId)) {
                selectedSchoolCourses.push(courseId);
                item.classList.add('selected');
            }
        });
        
        // Also update nested category select-all buttons within the same panel
        const nestedSelectAllBtns = categoryContent.querySelectorAll('.category-select-all');
        nestedSelectAllBtns.forEach(btn => {
            if (btn !== selectAllBtn) {
                btn.classList.add('selected');
                const nestedCategoryId = btn.dataset.categoryId;
                const uniqueNestedCategoryId = `${type}_${nestedCategoryId}`;
                const nestedCategoryContent = document.getElementById(`category-${uniqueNestedCategoryId}`);
                if (nestedCategoryContent) {
                    const nestedCount = nestedCategoryContent.querySelectorAll('.course-item').length;
                    btn.innerHTML = `<i class="fa fa-times-circle"></i> Deselect All (${nestedCount})`;
                    btn.title = `Deselect all ${nestedCount} courses in this category`;
                }
            }
        });
        
        selectAllBtn.classList.add('selected');
        selectAllBtn.innerHTML = `<i class="fa fa-times-circle"></i> Deselect All (${totalCount})`;
        selectAllBtn.title = `Deselect all ${totalCount} courses in this category`;
    }
    
    updateActionButtons();
}

function toggleCategory(categoryId) {
    const content = document.getElementById(`category-${categoryId}`);
    const toggle = document.getElementById(`toggle-${categoryId}`);
    
    if (content.style.display === 'none') {
        content.style.display = 'block';
        toggle.style.transform = 'rotate(180deg)';
    } else {
        content.style.display = 'none';
        toggle.style.transform = 'rotate(0deg)';
    }
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function showLoading(containerId) {
    document.getElementById(containerId).innerHTML = `
        <div class="loading">
            <div class="loading-spinner"></div>
            Loading courses...
        </div>
    `;
}

function showError(containerId, message) {
    document.getElementById(containerId).innerHTML = `
        <div class="loading">
            <i class="fa fa-exclamation-triangle" style="color: #dc3545; margin-right: 10px;"></i>
            ${message}
        </div>
    `;
}

function showMessage(message, type) {
    const messageDiv = document.createElement('div');
    messageDiv.className = `message message-${type}`;
    messageDiv.textContent = message;
    messageDiv.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        padding: 15px 20px;
        border-radius: 10px;
        color: white;
        font-weight: 600;
        z-index: 1000;
        animation: slideInRight 0.3s ease-out;
        ${type === 'success' ? 'background: #28a745;' : 'background: #dc3545;'}
    `;
    
    document.body.appendChild(messageDiv);
    
    setTimeout(() => {
        messageDiv.style.animation = 'slideOutRight 0.3s ease-out';
        setTimeout(() => messageDiv.remove(), 300);
    }, 3000);
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Add CSS for animations
const style = document.createElement('style');
style.textContent = `
    @keyframes slideInRight {
        from { transform: translateX(100%); opacity: 0; }
        to { transform: translateX(0); opacity: 1; }
    }
    
    @keyframes slideOutRight {
        from { transform: translateX(0); opacity: 1; }
        to { transform: translateX(100%); opacity: 0; }
    }
`;
document.head.appendChild(style);
</script>

<script>
function toggleSidebar() {
    const sidebar = document.querySelector('.admin-sidebar');
    sidebar.classList.toggle('sidebar-open');
}

// Close sidebar when clicking outside on mobile
document.addEventListener('click', function(event) {
    const sidebar = document.querySelector('.admin-sidebar');
    const toggleBtn = document.querySelector('.sidebar-toggle');
    
    if (window.innerWidth <= 768) {
        if (!sidebar.contains(event.target) && !toggleBtn.contains(event.target)) {
            sidebar.classList.remove('sidebar-open');
        }
    }
});

// Handle window resize
window.addEventListener('resize', function() {
    const sidebar = document.querySelector('.admin-sidebar');
    if (window.innerWidth > 768) {
        sidebar.classList.remove('sidebar-open');
    }
});
</script>

<?php
echo "</div>"; // End admin-main-content
echo $OUTPUT->footer();
?>

