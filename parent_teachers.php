<?php
/**
 * Parent Dashboard - Teachers Directory
 * Modern, professional teacher contact directory
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

// ========================================
// PARENT ACCESS CONTROL
// ========================================
$parent_role = $DB->get_record('role', ['shortname' => 'parent']);
$system_context = context_system::instance();

$is_parent = false;
if ($parent_role) {
    $is_parent = user_has_role_assignment($USER->id, $parent_role->id, $system_context->id);
    
    if (!$is_parent) {
        $parent_assignments = $DB->get_records_sql(
            "SELECT ra.id 
             FROM {role_assignments} ra
             JOIN {context} ctx ON ctx.id = ra.contextid
             WHERE ra.userid = ?
             AND ra.roleid = ?
             AND ctx.contextlevel = ?",
            [$USER->id, $parent_role->id, CONTEXT_USER]
        );
        $is_parent = !empty($parent_assignments);
    }
}

if (!$is_parent) {
    redirect(
        new moodle_url('/my/'),
        'You do not have permission to access the parent dashboard.',
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/parent_teachers.php');
$PAGE->set_title('Teachers Directory - Parent Dashboard');
$PAGE->set_pagelayout('standard');

$userid = $USER->id;

// Include child session manager for persistent selection
require_once('lib/child_session.php');
$selected_child = get_selected_child();

require_once('lib/get_parent_children.php');
$children = get_parent_children($userid);

// Get teachers for children's courses with enhanced information
$teachers = [];
$total_teachers = 0;
$teachers_with_phone = 0;
$courses_count = 0;
$target_children = ($selected_child && $selected_child !== 'all' && $selected_child != 0) ? [$selected_child] : array_column($children, 'id');

if (!empty($target_children)) {
    list($insql, $params) = $DB->get_in_or_equal($target_children, SQL_PARAMS_NAMED);
    
    // Enhanced query to get more teacher information
    $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.email, u.phone1, u.phone2,
                   u.department, u.institution, u.description, u.picture, u.imagealt,
                   GROUP_CONCAT(DISTINCT c.fullname ORDER BY c.fullname SEPARATOR '|||') as courses,
                   GROUP_CONCAT(DISTINCT c.id ORDER BY c.fullname SEPARATOR ',') as courseids,
                   COUNT(DISTINCT c.id) as course_count
            FROM {user} u
            JOIN {role_assignments} ra ON ra.userid = u.id
            JOIN {context} ctx ON ctx.id = ra.contextid
            JOIN {role} r ON r.id = ra.roleid
            JOIN {course} c ON c.id = ctx.instanceid
            WHERE r.shortname IN ('editingteacher', 'teacher')
            AND ctx.contextlevel = 50
            AND u.deleted = 0
            AND c.id IN (
                SELECT DISTINCT c2.id FROM {course} c2
                JOIN {enrol} e ON e.courseid = c2.id
                JOIN {user_enrolments} ue ON ue.enrolid = e.id
                WHERE ue.userid $insql
            )
            GROUP BY u.id, u.firstname, u.lastname, u.email, u.phone1, u.phone2,
                     u.department, u.institution, u.description, u.picture, u.imagealt
            ORDER BY u.firstname, u.lastname";
    
    try {
        $teacher_records = $DB->get_records_sql($sql, $params);
        
        // Avatar colors - All light blue shades for consistency
        $avatar_colors = ['#3b82f6', '#60a5fa', '#2563eb', '#1d4ed8', '#93c5fd', '#7dd3fc', '#0ea5e9', '#0284c7'];
        
        foreach ($teacher_records as $teacher) {
            // Get teacher's initials
            $initials = strtoupper(substr($teacher->firstname, 0, 1) . substr($teacher->lastname, 0, 1));
            
            // Assign color based on name hash
            $color_index = abs(crc32($teacher->firstname . $teacher->lastname)) % count($avatar_colors);
            $avatar_color = $avatar_colors[$color_index];
            
            // Split courses
            $courses_array = !empty($teacher->courses) ? explode('|||', $teacher->courses) : [];
            $course_ids = !empty($teacher->courseids) ? explode(',', $teacher->courseids) : [];
            
            // Count children taught
            $children_taught = 0;
            foreach ($target_children as $child_id) {
                foreach ($course_ids as $course_id) {
                    $enrolled = $DB->record_exists_sql(
                        "SELECT 1 FROM {user_enrolments} ue
                         JOIN {enrol} e ON e.id = ue.enrolid
                         WHERE ue.userid = ? AND e.courseid = ?",
                        [$child_id, $course_id]
                    );
                    if ($enrolled) {
                        $children_taught++;
                        break;
                    }
                }
            }
            
            $teachers[] = [
                'id' => $teacher->id,
                'firstname' => $teacher->firstname,
                'lastname' => $teacher->lastname,
                'fullname' => fullname($teacher),
                'email' => $teacher->email,
                'phone1' => $teacher->phone1 ?: '',
                'phone2' => $teacher->phone2 ?: '',
                'department' => $teacher->department ?: 'General',
                'institution' => $teacher->institution ?: '',
                'description' => strip_tags($teacher->description ?? ''),
                'courses' => $courses_array,
                'course_count' => (int)$teacher->course_count,
                'children_taught' => $children_taught,
                'initials' => $initials,
                'avatar_color' => $avatar_color
            ];
            
            $total_teachers++;
            if (!empty($teacher->phone1)) {
                $teachers_with_phone++;
            }
            $courses_count += (int)$teacher->course_count;
        }
    } catch (Exception $e) {
        error_log('Error fetching teachers: ' . $e->getMessage());
    }
}

echo $OUTPUT->header();
include_once('components/parent_sidebar.php');
?>

<link rel="stylesheet" href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/style/parent_dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
/* Modern Teachers Directory Styling */
.parent-main-content {
    margin-left: 280px;
    padding: 30px 40px;
    min-height: 100vh;
    background: linear-gradient(135deg, #f0f9ff 0%, #ffffff 100%);
}

.teachers-header {
    background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
    padding: 40px;
    border-radius: 20px;
    margin-bottom: 30px;
    box-shadow: 0 10px 40px rgba(59, 130, 246, 0.3);
    position: relative;
    overflow: hidden;
}

.teachers-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -10%;
    width: 500px;
    height: 500px;
    background: rgba(255, 255, 255, 0.1);
    border-radius: 50%;
}

.teachers-header h1 {
    color: white;
    font-size: 36px;
    font-weight: 800;
    margin: 0 0 10px 0;
    position: relative;
    z-index: 2;
}

.teachers-header p {
    color: rgba(255, 255, 255, 0.95);
    font-size: 16px;
    margin: 0;
    position: relative;
    z-index: 2;
}

/* Statistics Cards */
.stats-grid-teachers {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card-teacher {
    background: white;
    border-radius: 16px;
    padding: 24px;
    text-align: center;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    transition: all 0.3s ease;
    border-top: 5px solid;
}

.stat-card-teacher:hover {
    transform: translateY(-8px);
    box-shadow: 0 12px 24px rgba(59, 130, 246, 0.15);
}

.stat-icon-teacher {
    font-size: 40px;
    margin-bottom: 12px;
    display: inline-block;
}

.stat-value-teacher {
    font-size: 40px;
    font-weight: 800;
    margin: 8px 0;
    line-height: 1;
    color: #4b5563;
}

.stat-label-teacher {
    font-size: 11px;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: 1px;
    font-weight: 700;
}

/* Search Bar */
.search-bar-teacher {
    background: white;
    padding: 20px 25px;
    border-radius: 16px;
    margin-bottom: 30px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    display: flex;
    gap: 15px;
    align-items: center;
}

.search-input-teacher {
    flex: 1;
    padding: 14px 20px;
    border: 2px solid #e0f2fe;
    border-radius: 12px;
    font-size: 15px;
    font-weight: 500;
    transition: all 0.2s;
}

.search-input-teacher:focus {
    outline: none;
    border-color: #3b82f6;
    box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
}

.search-icon {
    font-size: 24px;
    color: #3b82f6;
}

/* Teacher Cards */
.teachers-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 24px;
}

.teacher-card-modern {
    background: white;
    border-radius: 16px;
    padding: 0;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    transition: all 0.3s ease;
    overflow: hidden;
    border: 2px solid #f3f4f6;
}

.teacher-card-modern:hover {
    transform: translateY(-8px);
    box-shadow: 0 12px 32px rgba(59, 130, 246, 0.15);
    border-color: #3b82f6;
}

.teacher-card-header {
    background: linear-gradient(135deg, #fafbfc, #f3f4f6);
    padding: 24px;
    border-bottom: 2px solid #e5e7eb;
}

.teacher-avatar-large {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 32px;
    font-weight: 800;
    margin: 0 auto 16px;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15);
}

.teacher-name {
    font-size: 22px;
    font-weight: 800;
    color: #4b5563;
    margin: 0 0 6px 0;
    text-align: center;
}

.teacher-department {
    font-size: 13px;
    color: #6b7280;
    text-align: center;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.teacher-card-body {
    padding: 24px;
}

.teacher-info-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid #f3f4f6;
}

.teacher-info-item:last-child {
    border-bottom: none;
}

.teacher-info-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    flex-shrink: 0;
    color: #3b82f6;
}

.teacher-info-content {
    flex: 1;
    min-width: 0;
}

.teacher-info-label {
    font-size: 11px;
    color: #9ca3af;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-weight: 700;
    margin-bottom: 4px;
}

.teacher-info-value {
    font-size: 14px;
    color: #4b5563;
    font-weight: 600;
    word-break: break-word;
}

.teacher-info-value a {
    color: #3b82f6;
    text-decoration: none;
    transition: all 0.2s;
}

.teacher-info-value a:hover {
    color: #1d4ed8;
    text-decoration: underline;
}

.courses-tag-container {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 8px;
}

.course-tag {
    background: linear-gradient(135deg, #eff6ff, #dbeafe);
    color: #1e40af;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    border: 1px solid #bfdbfe;
}

.teacher-stats-row {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
    margin-top: 20px;
    padding-top: 20px;
    border-top: 2px solid #f3f4f6;
}

.teacher-stat-item {
    text-align: center;
}

.teacher-stat-value {
    font-size: 24px;
    font-weight: 800;
    color: #3b82f6;
    line-height: 1;
    margin-bottom: 6px;
}

.teacher-stat-label {
    font-size: 10px;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-weight: 700;
}

.teacher-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin-top: 20px;
}

.btn-teacher {
    padding: 12px;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 700;
    text-align: center;
    text-decoration: none;
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.btn-message {
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: white;
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
}

.btn-message:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(59, 130, 246, 0.4);
    color: white;
    text-decoration: none;
}

.btn-email {
    background: white;
    color: #3b82f6;
    border: 2px solid #3b82f6;
}

.btn-email:hover {
    background: #3b82f6;
    color: white;
    transform: translateY(-2px);
    text-decoration: none;
}

/* Empty State */
.empty-state-teachers {
    text-align: center;
    padding: 80px 40px;
    background: linear-gradient(135deg, #f9fafb, #ffffff);
    border-radius: 20px;
    border: 2px dashed #e5e7eb;
}

.empty-icon-teachers {
    font-size: 80px;
    color: #d1d5db;
    margin-bottom: 24px;
    display: inline-block;
    animation: float 3s ease-in-out infinite;
}

@keyframes float {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-10px); }
}

.empty-title-teachers {
    font-size: 28px;
    font-weight: 800;
    color: #4b5563;
    margin: 0 0 12px 0;
}

.empty-text-teachers {
    font-size: 16px;
    color: #6b7280;
    margin: 0;
    line-height: 1.6;
}

/* Selected Child Banner */
.child-banner {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    background: linear-gradient(135deg, #dbeafe, #eff6ff);
    padding: 12px 20px;
    border-radius: 30px;
    margin-bottom: 25px;
    border: 2px solid #3b82f6;
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.2);
}

/* Responsive */
@media (max-width: 768px) {
    .parent-main-content {
        margin-left: 0;
        padding: 20px;
    }
    
    .teachers-grid {
        grid-template-columns: 1fr;
    }
    
    .stats-grid-teachers {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .teacher-actions {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="parent-main-content">
    <!-- Header -->
    <div class="teachers-header">
        <h1><i class="fas fa-chalkboard-teacher"></i> Teachers Directory</h1>
        <p>Connect with your child's educators and teaching staff</p>
    </div>

    <?php 
    // Show selected child banner
    if ($selected_child && $selected_child !== 'all' && $selected_child != 0):
        $selected_child_name = '';
        foreach ($children as $child) {
            if ($child['id'] == $selected_child) {
                $selected_child_name = $child['name'];
                break;
            }
        }
    ?>
    <div class="child-banner">
        <i class="fas fa-user-check" style="color: #3b82f6; font-size: 18px;"></i>
        <span style="font-size: 15px; font-weight: 700; color: #3b82f6;">Viewing: <?php echo htmlspecialchars($selected_child_name); ?></span>
        <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" 
           style="color: #3b82f6; text-decoration: none; font-size: 14px; font-weight: 700; margin-left: 5px; transition: all 0.2s;"
           title="Change Child"
           onmouseover="this.style.transform='scale(1.2)'"
           onmouseout="this.style.transform='scale(1)'">
            <i class="fas fa-sync-alt"></i>
        </a>
    </div>
    <?php endif; ?>

    <?php if (!empty($children)): ?>

    <!-- Statistics -->
    <?php if ($total_teachers > 0): ?>
    <div class="stats-grid-teachers">
        <div class="stat-card-teacher" style="border-top-color: #3b82f6;">
            <div class="stat-icon-teacher" style="color: #3b82f6;"><i class="fas fa-chalkboard-teacher"></i></div>
            <div class="stat-value-teacher"><?php echo $total_teachers; ?></div>
            <div class="stat-label-teacher">Total Teachers</div>
        </div>
        <div class="stat-card-teacher" style="border-top-color: #60a5fa;">
            <div class="stat-icon-teacher" style="color: #60a5fa;"><i class="fas fa-book"></i></div>
            <div class="stat-value-teacher"><?php echo $courses_count; ?></div>
            <div class="stat-label-teacher">Courses</div>
        </div>
        <div class="stat-card-teacher" style="border-top-color: #2563eb;">
            <div class="stat-icon-teacher" style="color: #2563eb;"><i class="fas fa-phone"></i></div>
            <div class="stat-value-teacher"><?php echo $teachers_with_phone; ?></div>
            <div class="stat-label-teacher">With Phone</div>
        </div>
        <div class="stat-card-teacher" style="border-top-color: #1d4ed8;">
            <div class="stat-icon-teacher" style="color: #1d4ed8;"><i class="fas fa-envelope"></i></div>
            <div class="stat-value-teacher"><?php echo $total_teachers; ?></div>
            <div class="stat-label-teacher">Email Available</div>
        </div>
    </div>

    <!-- Search Bar -->
    <div class="search-bar-teacher">
        <i class="fas fa-search search-icon"></i>
        <input type="text" 
               id="teacherSearch" 
               class="search-input-teacher" 
               placeholder="Search teachers by name, course, or department..." 
               onkeyup="searchTeachers()">
    </div>
    <?php endif; ?>

    <!-- Teachers Grid -->
    <?php if (!empty($teachers)): ?>
    <div class="teachers-grid" id="teachersContainer">
        <?php foreach ($teachers as $teacher): ?>
        <div class="teacher-card-modern teacher-item" 
             data-name="<?php echo htmlspecialchars(strtolower($teacher['fullname'])); ?>"
             data-courses="<?php echo htmlspecialchars(strtolower(implode(' ', $teacher['courses']))); ?>"
             data-department="<?php echo htmlspecialchars(strtolower($teacher['department'])); ?>">
            
            <!-- Card Header -->
            <div class="teacher-card-header">
                <div class="teacher-avatar-large" style="background: <?php echo $teacher['avatar_color']; ?>;">
                    <?php echo $teacher['initials']; ?>
                </div>
                <h3 class="teacher-name"><?php echo htmlspecialchars($teacher['fullname']); ?></h3>
                <p class="teacher-department"><?php echo htmlspecialchars($teacher['department']); ?></p>
            </div>
            
            <!-- Card Body -->
            <div class="teacher-card-body">
                <!-- Contact Information -->
                    <div class="teacher-info-item">
                    <div class="teacher-info-icon" style="background: #eff6ff;">
                        <i class="fas fa-envelope"></i>
                    </div>
                    <div class="teacher-info-content">
                        <div class="teacher-info-label">Email</div>
                        <div class="teacher-info-value">
                            <a href="mailto:<?php echo htmlspecialchars($teacher['email']); ?>">
                                <?php echo htmlspecialchars($teacher['email']); ?>
                            </a>
                        </div>
                    </div>
                </div>
                
                <?php if (!empty($teacher['phone1'])): ?>
                <div class="teacher-info-item">
                    <div class="teacher-info-icon" style="background: #dbeafe;">
                        <i class="fas fa-phone"></i>
                    </div>
                    <div class="teacher-info-content">
                        <div class="teacher-info-label">Phone</div>
                        <div class="teacher-info-value">
                            <a href="tel:<?php echo htmlspecialchars($teacher['phone1']); ?>">
                                <?php echo htmlspecialchars($teacher['phone1']); ?>
                            </a>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Courses -->
                <div class="teacher-info-item">
                    <div class="teacher-info-icon" style="background: #f0f9ff;">
                        <i class="fas fa-book"></i>
                    </div>
                    <div class="teacher-info-content">
                        <div class="teacher-info-label">Teaching Courses</div>
                        <div class="courses-tag-container">
                            <?php foreach (array_slice($teacher['courses'], 0, 3) as $course): ?>
                            <span class="course-tag" title="<?php echo htmlspecialchars($course); ?>">
                                <?php echo htmlspecialchars(strlen($course) > 20 ? substr($course, 0, 20) . '...' : $course); ?>
                            </span>
                            <?php endforeach; ?>
                            <?php if (count($teacher['courses']) > 3): ?>
                            <span class="course-tag" style="background: #f3f4f6; color: #6b7280; border-color: #e5e7eb;">
                                +<?php echo count($teacher['courses']) - 3; ?> more
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Statistics Row -->
                <div class="teacher-stats-row">
                    <div class="teacher-stat-item">
                        <div class="teacher-stat-value"><?php echo $teacher['course_count']; ?></div>
                        <div class="teacher-stat-label">Courses</div>
                    </div>
                    <div class="teacher-stat-item">
                        <div class="teacher-stat-value"><?php echo $teacher['children_taught']; ?></div>
                        <div class="teacher-stat-label">Your Children</div>
                    </div>
                    <div class="teacher-stat-item">
                        <div class="teacher-stat-value">
                            <i class="fas fa-star" style="color: #f59e0b;"></i>
                        </div>
                        <div class="teacher-stat-label">Active</div>
                    </div>
                </div>
                
                <!-- Action Buttons -->
                <div class="teacher-actions">
                    <a href="<?php echo $CFG->wwwroot; ?>/message/index.php?id=<?php echo $teacher['id']; ?>" class="btn-teacher btn-message">
                        <i class="fas fa-comment"></i> Message
                    </a>
                    <a href="mailto:<?php echo htmlspecialchars($teacher['email']); ?>" class="btn-teacher btn-email">
                        <i class="fas fa-envelope"></i> Email
                    </a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    
    <!-- No Results Message -->
    <div id="noTeachersResults" class="empty-state-teachers" style="display: none;">
        <div class="empty-icon-teachers"><i class="fas fa-search"></i></div>
        <h3 class="empty-title-teachers">No Teachers Found</h3>
        <p class="empty-text-teachers">Try adjusting your search criteria</p>
    </div>
    <?php else: ?>
    <div class="empty-state-teachers">
        <div class="empty-icon-teachers"><i class="fas fa-chalkboard-teacher"></i></div>
        <h3 class="empty-title-teachers">No Teachers Found</h3>
        <p class="empty-text-teachers">
            <?php echo ($selected_child && $selected_child !== 'all' && $selected_child != 0) 
                ? 'The selected child does not have any teachers assigned yet.' 
                : 'No teachers found for your children\'s courses.'; ?>
        </p>
    </div>
    <?php endif; ?>
    <?php else: ?>
    <div class="empty-state-teachers">
        <div class="empty-icon-teachers"><i class="fas fa-users"></i></div>
        <h3 class="empty-title-teachers">No Children Found</h3>
        <p class="empty-text-teachers">You don't have any children linked to your parent account yet.</p>
        <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/quick_setup_parent.php" 
           style="display: inline-block; margin-top: 24px; padding: 14px 32px; background: linear-gradient(135deg, #3b82f6, #1d4ed8); color: white; text-decoration: none; border-radius: 12px; font-weight: 700; font-size: 16px; box-shadow: 0 4px 16px rgba(59, 130, 246, 0.3);">
            <i class="fas fa-plus-circle"></i> Setup Now
        </a>
    </div>
    <?php endif; ?>
</div>

<script>
function searchTeachers() {
    const searchValue = document.getElementById('teacherSearch').value.toLowerCase();
    const teachers = document.querySelectorAll('.teacher-item');
    const noResults = document.getElementById('noTeachersResults');
    const container = document.getElementById('teachersContainer');
    let visibleCount = 0;
    
    teachers.forEach(teacher => {
        const name = teacher.getAttribute('data-name');
        const courses = teacher.getAttribute('data-courses');
        const department = teacher.getAttribute('data-department');
        
        if (name.includes(searchValue) || courses.includes(searchValue) || department.includes(searchValue)) {
            teacher.style.display = 'block';
            visibleCount++;
        } else {
            teacher.style.display = 'none';
        }
    });
    
    if (visibleCount === 0) {
        container.style.display = 'none';
        noResults.style.display = 'block';
    } else {
        container.style.display = 'grid';
        noResults.style.display = 'none';
    }
}

// Add entrance animations on page load
document.addEventListener('DOMContentLoaded', function() {
    console.log('Teachers Directory loaded successfully');
    
    // Animate cards on scroll (optional enhancement)
    const cards = document.querySelectorAll('.teacher-card-modern');
    cards.forEach((card, index) => {
        setTimeout(() => {
            card.style.opacity = '0';
            card.style.transform = 'translateY(20px)';
            card.style.transition = 'all 0.5s ease';
            
            setTimeout(() => {
                card.style.opacity = '1';
                card.style.transform = 'translateY(0)';
            }, 50);
        }, index * 100);
    });
});
</script>

<?php echo $OUTPUT->footer(); ?>
