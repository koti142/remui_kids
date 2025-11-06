<?php
/**
 * Parent Dashboard - Grades & Reports Page
 * View children's grades and academic reports
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/parent_grades.php');
$PAGE->set_title('Grades & Reports - Parent Dashboard');
$PAGE->set_heading('Grades & Reports');
$PAGE->set_pagelayout('standard');

$userid = $USER->id;

// Include child session manager for persistent selection
require_once('lib/child_session.php');
$selected_child = get_selected_child();

// Get children (same query as attendance)
$children_records = [];
$children = [];

try {
    if ($DB->get_manager()->table_exists('company_users')) {
        $parent_company = $DB->get_record('company_users', ['userid' => $userid]);
        
        if ($parent_company) {
            $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.email,
                           c.name as cohortname
                    FROM {user} u
                    INNER JOIN {company_users} cu ON cu.userid = u.id
                    LEFT JOIN {cohort_members} cm ON cm.userid = u.id
                    LEFT JOIN {cohort} c ON c.id = cm.cohortid
                    WHERE cu.companyid = :companyid
                    AND u.id IN (
                        SELECT ctx.instanceid 
                        FROM {role_assignments} ra
                        JOIN {context} ctx ON ctx.id = ra.contextid
                        JOIN {role} r ON r.id = ra.roleid
                        WHERE ra.userid = :parentid
                        AND ctx.contextlevel = :ctxlevel
                        AND r.shortname = 'parent'
                    )
                    AND u.deleted = 0";
            
            $children_records = $DB->get_records_sql($sql, [
                'companyid' => $parent_company->companyid,
                'parentid' => $userid,
                'ctxlevel' => CONTEXT_USER
            ]);
        }
    }
    
    if (empty($children_records)) {
        $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.email,
                       c.name as cohortname
                FROM {user} u
                LEFT JOIN {cohort_members} cm ON cm.userid = u.id
                LEFT JOIN {cohort} c ON c.id = cm.cohortid
                WHERE u.id IN (
                    SELECT ctx.instanceid 
                    FROM {role_assignments} ra
                    JOIN {context} ctx ON ctx.id = ra.contextid
                    JOIN {role} r ON r.id = ra.roleid
                    WHERE ra.userid = :parentid
                    AND ctx.contextlevel = :ctxlevel
                    AND r.shortname = 'parent'
                )
                AND u.deleted = 0";
        
        $children_records = $DB->get_records_sql($sql, [
            'parentid' => $userid,
            'ctxlevel' => CONTEXT_USER
        ]);
    }
    
    foreach ($children_records as $child) {
        $class = 'N/A';
        if (!empty($child->cohortname) && preg_match('/grade[\s]*(\d+)/i', $child->cohortname, $matches)) {
            $class = $matches[1];
        }
        
        $children[] = [
            'id' => $child->id,
            'name' => fullname($child),
            'class' => $class
        ];
    }
} catch (Exception $e) {
    debugging('Error: ' . $e->getMessage());
}

// Get grade data
$grade_data = [];
$detailed_grades = [];  // Detailed breakdown per course
$grade_stats = [
    'total_courses' => 0,
    'average_percentage' => 0,
    'highest_grade' => 0,
    'lowest_grade' => 100,
    'passing_courses' => 0,
    'total_grade_items' => 0
];

$target_children = ($selected_child && $selected_child !== 'all' && $selected_child != 0) ? [$selected_child] : array_column($children, 'id');

if (!empty($target_children)) {
    list($insql, $params) = $DB->get_in_or_equal($target_children, SQL_PARAMS_NAMED);
    
    // Get course grades (overall)
    $sql_grades = "SELECT gg.id, gg.userid, gg.finalgrade, gg.rawgrademax,
                          gi.itemname, c.fullname as coursename, c.id as courseid,
                          u.firstname, u.lastname, gg.timemodified
                   FROM {grade_grades} gg
                   JOIN {grade_items} gi ON gi.id = gg.itemid
                   JOIN {course} c ON c.id = gi.courseid
                   JOIN {user} u ON u.id = gg.userid
                   WHERE gg.userid $insql
                   AND gi.itemtype = 'course'
                   AND gg.finalgrade IS NOT NULL
                   ORDER BY c.fullname, gg.timemodified DESC";
    
    try {
        $grades = $DB->get_records_sql($sql_grades, $params);
        
        $total_percentage = 0;
        
        foreach ($grades as $grade) {
            $percentage = ($grade->rawgrademax > 0) ? ($grade->finalgrade / $grade->rawgrademax) * 100 : 0;
            
            $letter = 'F';
            $color = '#ef4444';
            if ($percentage >= 90) { $letter = 'A+'; $color = '#10b981'; }
            else if ($percentage >= 80) { $letter = 'A'; $color = '#10b981'; }
            else if ($percentage >= 70) { $letter = 'B+'; $color = '#3b82f6'; }
            else if ($percentage >= 60) { $letter = 'B'; $color = '#3b82f6'; }
            else if ($percentage >= 50) { $letter = 'C'; $color = '#f59e0b'; }
            else if ($percentage >= 40) { $letter = 'D'; $color = '#f59e0b'; }
            
            $grade_data[] = [
                'student' => fullname($grade),
                'course' => $grade->coursename,
                'courseid' => $grade->courseid,
                'percentage' => number_format($percentage, 2),
                'grade' => $letter,
                'color' => $color,
                'marks' => number_format($grade->finalgrade, 2) . '/' . number_format($grade->rawgrademax, 2),
                'date' => userdate($grade->timemodified, '%d %b %Y')
            ];
            
            // Update statistics
            $grade_stats['total_courses']++;
            $total_percentage += $percentage;
            $grade_stats['highest_grade'] = max($grade_stats['highest_grade'], $percentage);
            $grade_stats['lowest_grade'] = min($grade_stats['lowest_grade'], $percentage);
            if ($percentage >= 50) {
                $grade_stats['passing_courses']++;
            }
        }
        
        if ($grade_stats['total_courses'] > 0) {
            $grade_stats['average_percentage'] = $total_percentage / $grade_stats['total_courses'];
        }
    } catch (Exception $e) {
        debugging('Error: ' . $e->getMessage());
    }
    
    // Get detailed grade items (assignments, quizzes, etc.)
    $sql_detailed = "SELECT gg.id, gg.userid, gg.finalgrade, gg.timemodified,
                            gg.feedback, gg.feedbackformat,
                            gi.itemname, gi.itemtype, gi.itemmodule, gi.grademax,
                            c.fullname as coursename, c.id as courseid,
                            u.firstname, u.lastname
                     FROM {grade_grades} gg
                     JOIN {grade_items} gi ON gi.id = gg.itemid
                     JOIN {course} c ON c.id = gi.courseid
                     JOIN {user} u ON u.id = gg.userid
                     WHERE gg.userid $insql
                     AND gi.itemtype IN ('mod', 'manual')
                     AND gg.finalgrade IS NOT NULL
                     ORDER BY c.fullname, gg.timemodified DESC
                     LIMIT 50";
    
    try {
        $detailed_items = $DB->get_records_sql($sql_detailed, $params);
        
        foreach ($detailed_items as $item) {
            if (!isset($detailed_grades[$item->courseid])) {
                $detailed_grades[$item->courseid] = [
                    'course_name' => $item->coursename,
                    'items' => []
                ];
            }
            
            $percentage = ($item->grademax > 0) ? ($item->finalgrade / $item->grademax) * 100 : 0;
            
            $detailed_grades[$item->courseid]['items'][] = [
                'name' => $item->itemname,
                'type' => $item->itemmodule ? ucfirst($item->itemmodule) : 'Manual',
                'marks' => number_format($item->finalgrade, 2) . '/' . number_format($item->grademax, 2),
                'percentage' => number_format($percentage, 2),
                'date' => userdate($item->timemodified, '%d %b %Y'),
                'feedback' => $item->feedback
            ];
            
            $grade_stats['total_grade_items']++;
        }
    } catch (Exception $e) {
        debugging('Error: ' . $e->getMessage());
    }
}

echo $OUTPUT->header();
include_once('components/parent_sidebar.php');
?>

<link rel="stylesheet" href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/style/parent_dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
/* Hover Effects for Grade Cards */
.parent-section > div > div:hover {
    transform: translateY(-4px);
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.12) !important;
}

/* Details Element Styling */
details[open] {
    border-color: #8b5cf6 !important;
}

details summary::-webkit-details-marker {
    display: none;
}

details summary::before {
    content: '▶';
    display: inline-block;
    margin-right: 8px;
    transition: transform 0.2s;
    color: #8b5cf6;
    font-size: 12px;
}

details[open] summary::before {
    transform: rotate(90deg);
}
</style>

<div class="parent-main-content">
    <div class="parent-content-wrapper">
        
        <nav class="parent-breadcrumb" style="margin-bottom: 12px; font-size: 12px;">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" class="breadcrumb-link">Dashboard</a>
            <i class="fas fa-chevron-right breadcrumb-separator" style="font-size: 10px;"></i>
            <span class="breadcrumb-current">Grades & Reports</span>
        </nav>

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
        <div style="display: inline-flex; align-items: center; gap: 6px; background: #dbeafe; padding: 6px 12px; border-radius: 12px; margin-bottom: 12px; border: 1px solid #93c5fd;">
            <i class="fas fa-user-check" style="color: #3b82f6; font-size: 11px;"></i>
            <span style="font-size: 12px; font-weight: 700; color: #3b82f6;"><?php echo htmlspecialchars($selected_child_name); ?></span>
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" 
               style="color: #3b82f6; text-decoration: none; font-size: 11px; font-weight: 600; margin-left: 2px;"
               title="Change Child">
                <i class="fas fa-sync-alt"></i>
            </a>
        </div>
        <?php endif; ?>

        <?php if (!empty($children)): ?>
        
        <!-- Clear Page Header -->
        <div style="background: linear-gradient(135deg, #3b82f6, #2563eb); padding: 20px 24px; border-radius: 12px; margin-bottom: 15px; color: white; box-shadow: 0 2px 8px rgba(59, 130, 246, 0.2);">
            <h1 style="margin: 0 0 8px 0; font-size: 22px; font-weight: 700;">
                <i class="fas fa-star"></i> Grades & Academic Reports
            </h1>
            <p style="margin: 0; font-size: 12px; opacity: 0.9; line-height: 1.5;">
                View all course grades, assignments scores, and academic performance
            </p>
        </div>

        <!-- Compact Grade Statistics -->
        <?php if ($grade_stats['total_courses'] > 0): ?>
        <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 15px;">
            <div style="background: linear-gradient(135deg, #3b82f6, #2563eb); color: white; padding: 12px; border-radius: 10px; border-left: 3px solid #1d4ed8;">
                <div style="font-size: 10px; opacity: 0.9; margin-bottom: 4px; font-weight: 700;">AVERAGE GRADE</div>
                <div style="font-size: 22px; font-weight: 700;"><?php echo number_format($grade_stats['average_percentage'], 1); ?>%</div>
            </div>
            <div style="background: linear-gradient(135deg, #10b981, #059669); color: white; padding: 12px; border-radius: 10px; border-left: 3px solid #047857;">
                <div style="font-size: 10px; opacity: 0.9; margin-bottom: 4px; font-weight: 700;">HIGHEST GRADE</div>
                <div style="font-size: 22px; font-weight: 700;"><?php echo number_format($grade_stats['highest_grade'], 1); ?>%</div>
            </div>
            <div style="background: linear-gradient(135deg, #f59e0b, #d97706); color: white; padding: 12px; border-radius: 10px; border-left: 3px solid #b45309;">
                <div style="font-size: 10px; opacity: 0.9; margin-bottom: 4px; font-weight: 700;">TOTAL COURSES</div>
                <div style="font-size: 22px; font-weight: 700;"><?php echo $grade_stats['total_courses']; ?></div>
            </div>
            <div style="background: linear-gradient(135deg, #8b5cf6, #7c3aed); color: white; padding: 12px; border-radius: 10px; border-left: 3px solid #6d28d9;">
                <div style="font-size: 10px; opacity: 0.9; margin-bottom: 4px; font-weight: 700;">PASSING</div>
                <div style="font-size: 22px; font-weight: 700;"><?php echo $grade_stats['passing_courses']; ?>/<?php echo $grade_stats['total_courses']; ?></div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Course Grades Table -->
        <div class="parent-section">
            <div style="background: linear-gradient(135deg, #f0fdf4, #dcfce7); padding: 12px 18px; border-radius: 10px; margin-bottom: 12px; border-left: 3px solid #10b981;">
                <h2 style="font-size: 14px; font-weight: 700; color: #065f46; margin: 0 0 4px 0;">
                    <i class="fas fa-chart-bar"></i> Course Grades Overview
                </h2>
                <p style="margin: 0; font-size: 10px; color: #059669;">
                    Overall grades for each enrolled course
                </p>
            </div>
            
            <?php if (!empty($grade_data)): ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 12px;">
                <?php foreach ($grade_data as $grade): ?>
                <div style="background: white; border-radius: 10px; padding: 15px; box-shadow: 0 2px 6px rgba(0,0,0,0.08); border-left: 3px solid <?php echo $grade['color']; ?>; transition: all 0.3s ease;">
                    <!-- Course Name & Student -->
                    <div style="margin-bottom: 10px;">
                        <h3 style="margin: 0 0 4px 0; font-size: 14px; font-weight: 700; color: #4b5563;">
                            <?php echo htmlspecialchars($grade['course']); ?>
                        </h3>
                        <div style="font-size: 11px; color: #6b7280; font-weight: 600;">
                            <i class="fas fa-user-circle" style="color: #3b82f6;"></i> <?php echo htmlspecialchars($grade['student']); ?>
                            <?php if (isset($detailed_grades[$grade['courseid']])): ?>
                            <span style="margin-left: 8px; background: #f3f4f6; padding: 2px 8px; border-radius: 6px;">
                                <i class="fas fa-tasks"></i> <?php echo count($detailed_grades[$grade['courseid']]['items']); ?> items
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Grade Display -->
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                        <div>
                            <div style="font-size: 32px; font-weight: 800; color: <?php echo $grade['color']; ?>; line-height: 1;">
                                <?php echo $grade['grade']; ?>
                            </div>
                            <div style="font-size: 11px; color: #6b7280; font-weight: 600; margin-top: 2px;">
                                <?php echo $grade['marks']; ?>
                            </div>
                        </div>
                        <div style="text-align: right;">
                            <div style="font-size: 24px; font-weight: 700; color: <?php echo $grade['color']; ?>;">
                                <?php echo $grade['percentage']; ?>%
                            </div>
                            <div style="font-size: 9px; color: #6b7280; font-weight: 700; text-transform: uppercase;">
                                Score
                            </div>
                        </div>
                    </div>
                    
                    <!-- Progress Bar -->
                    <div style="background: #f3f4f6; border-radius: 10px; height: 8px; overflow: hidden; margin-bottom: 8px;">
                        <div style="background: <?php echo $grade['color']; ?>; height: 100%; width: <?php echo $grade['percentage']; ?>%; transition: width 0.3s ease;"></div>
                    </div>
                    
                    <!-- Date -->
                    <div style="font-size: 10px; color: #6b7280; text-align: right; font-weight: 600;">
                        <i class="fas fa-calendar"></i> Updated: <?php echo $grade['date']; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div style="background: white; text-align: center; padding: 30px; color: #6b7280; border-radius: 10px; border: 2px dashed #e0f2fe;">
                <i class="fas fa-clipboard" style="font-size: 42px; color: #d1d5db; margin-bottom: 10px;"></i>
                <p style="margin: 0; font-size: 14px; font-weight: 600;">No grades available yet</p>
            </div>
            <?php endif; ?>
        </div>

        <!-- Detailed Grade Breakdown -->
        <?php if (!empty($detailed_grades)): ?>
        <div class="parent-section" style="margin-top: 15px;">
            <div style="background: linear-gradient(135deg, #f3e8ff, #e9d5ff); padding: 12px 18px; border-radius: 10px; margin-bottom: 12px; border-left: 3px solid #8b5cf6;">
                <h2 style="font-size: 14px; font-weight: 700; color: #6b21a8; margin: 0 0 4px 0;">
                    <i class="fas fa-list-alt"></i> Detailed Breakdown by Course
                </h2>
                <p style="margin: 0; font-size: 10px; color: #7c3aed;">
                    Individual grades for assignments, quizzes, and activities (<?php echo $grade_stats['total_grade_items']; ?> total items)
                </p>
            </div>
            
            <?php foreach ($detailed_grades as $courseid => $course_detail): ?>
            <details style="background: white; border-radius: 10px; padding: 15px; margin-bottom: 12px; border: 2px solid #e9d5ff; box-shadow: 0 1px 4px rgba(0,0,0,0.06);">
                <summary style="cursor: pointer; font-size: 14px; font-weight: 700; color: #4b5563; list-style: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <i class="fas fa-book" style="color: #8b5cf6;"></i> 
                            <?php echo htmlspecialchars($course_detail['course_name']); ?>
                        </div>
                        <span style="background: #f3e8ff; color: #6b21a8; padding: 4px 10px; border-radius: 8px; font-size: 10px; font-weight: 700;">
                            <?php echo count($course_detail['items']); ?> items
                        </span>
                    </div>
                </summary>
                
                <div style="margin-top: 12px;">
                    <div style="display: grid; gap: 8px;">
                        <?php foreach ($course_detail['items'] as $item): ?>
                        <div style="background: #fafbfc; border-radius: 8px; padding: 10px 12px; border-left: 2px solid #8b5cf6;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                <div style="flex: 1;">
                                    <div style="font-size: 13px; font-weight: 700; color: #1f2937; margin-bottom: 3px;">
                                        <?php echo htmlspecialchars($item['name']); ?>
                                    </div>
                                    <div style="font-size: 10px; color: #6b7280;">
                                        <span style="background: #dbeafe; color: #1e40af; padding: 2px 6px; border-radius: 4px; font-weight: 700;">
                                            <?php echo $item['type']; ?>
                                        </span>
                                        <span style="margin-left: 8px;">
                                            <i class="fas fa-calendar"></i> <?php echo $item['date']; ?>
                                        </span>
                                    </div>
                                </div>
                                <div style="text-align: right;">
                                    <div style="font-size: 20px; font-weight: 700; color: #10b981;">
                                        <?php echo $item['percentage']; ?>%
                                    </div>
                                    <div style="font-size: 10px; color: #6b7280; font-weight: 600;">
                                        <?php echo $item['marks']; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <?php if (!empty($item['feedback'])): ?>
                            <div style="background: #fef3c7; padding: 8px 10px; border-radius: 6px; border-left: 2px solid #f59e0b; margin-top: 6px;">
                                <div style="font-size: 10px; color: #92400e; font-weight: 700; margin-bottom: 3px;">
                                    <i class="fas fa-comment-dots"></i> Teacher Feedback:
                                </div>
                                <div style="font-size: 11px; color: #6b7280;">
                                    <?php echo format_text($item['feedback'], FORMAT_HTML); ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </details>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php else: ?>
        <div style="background: white; text-align: center; padding: 40px; border-radius: 10px; border: 2px dashed #e0f2fe;">
            <i class="fas fa-users" style="font-size: 48px; color: #d1d5db; margin-bottom: 12px;"></i>
            <h2 style="margin: 0 0 8px 0; font-size: 18px; color: #4b5563;">No Children Found</h2>
            <p style="margin: 0 0 15px 0; font-size: 12px; color: #6b7280;">Link children to view their grades</p>
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/quick_setup_parent.php" 
               style="display: inline-block; padding: 10px 20px; background: linear-gradient(135deg, #3b82f6, #2563eb); color: white; text-decoration: none; border-radius: 8px; font-size: 12px; font-weight: 700;">
                <i class="fas fa-plus"></i> Setup Now
            </a>
        </div>
        <?php endif; ?>

    </div>
</div>

<?php echo $OUTPUT->footer(); ?>

