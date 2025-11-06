<?php
/**
 * Parent Dashboard - Assignments Page
 * View children's assignments and submissions
 */

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $OUTPUT, $PAGE;

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/theme/remui_kids/parent_assignments.php');
$PAGE->set_title('Assignments - Parent Dashboard');
$PAGE->set_heading('Assignments');
$PAGE->set_pagelayout('standard');

$userid = $USER->id;

// Include child session manager for persistent selection
require_once('lib/child_session.php');
$selected_child = get_selected_child();

// Get children (reuse query)
require_once('lib/get_parent_children.php');
$children = get_parent_children($userid);

// Get assignments with complete information
$assignments = [];
$assignment_stats = [
    'total' => 0,
    'submitted' => 0,
    'pending' => 0,
    'overdue' => 0,
    'graded' => 0
];

$target_children = ($selected_child && $selected_child !== 'all' && $selected_child != 0) ? [$selected_child] : array_column($children, 'id');

if (!empty($target_children)) {
    list($insql, $params) = $DB->get_in_or_equal($target_children, SQL_PARAMS_NAMED);
    
    // Enhanced query with grades and feedback
    $sql = "SELECT a.id, a.name, a.duedate, a.allowsubmissionsfromdate,
                   a.grade as maxgrade, a.intro,
                   c.fullname as coursename, c.id as courseid,
                   u.firstname, u.lastname, u.id as userid,
                   asub.status, asub.timemodified as submitted_time,
                   asub.attemptnumber,
                   ag.grade as received_grade, ag.grader, ag.timemodified as graded_time,
                   ag.feedback as grade_feedback
            FROM {assign} a
            JOIN {course} c ON c.id = a.course
            JOIN {user_enrolments} ue ON ue.userid $insql
            JOIN {enrol} e ON e.id = ue.enrolid AND e.courseid = c.id
            JOIN {user} u ON u.id = ue.userid
            LEFT JOIN {assign_submission} asub ON asub.assignment = a.id AND asub.userid = u.id
            LEFT JOIN {assign_grades} ag ON ag.assignment = a.id AND ag.userid = u.id
            ORDER BY a.duedate DESC
            LIMIT 50";
    
    try {
        $params_with_users = array_merge($params);
        $assignment_records = $DB->get_records_sql($sql, $params_with_users);
        
        // Process assignments and calculate statistics
        foreach ($assignment_records as $assign) {
            $assignment_stats['total']++;
            
            // Determine status
            $status_label = 'Pending';
            $status_color = '#fef3c7';
            $status_text_color = '#92400e';
            
            if ($assign->status === 'submitted') {
                $status_label = 'Submitted';
                $status_color = '#d1fae5';
                $status_text_color = '#065f46';
                $assignment_stats['submitted']++;
                
                // Check if late
                if ($assign->submitted_time > $assign->duedate) {
                    $status_label = 'Submitted (Late)';
                    $status_color = '#fef3c7';
                    $status_text_color = '#92400e';
                }
            } elseif ($assign->duedate < time()) {
                $status_label = 'Overdue';
                $status_color = '#fee2e2';
                $status_text_color = '#991b1b';
                $assignment_stats['overdue']++;
            } else {
                $assignment_stats['pending']++;
            }
            
            // Check if graded
            $is_graded = ($assign->received_grade !== null);
            if ($is_graded) {
                $assignment_stats['graded']++;
            }
            
            // Calculate grade percentage
            $grade_percentage = 0;
            if ($is_graded && $assign->maxgrade > 0) {
                $grade_percentage = ($assign->received_grade / $assign->maxgrade) * 100;
            }
            
            $assignments[] = [
                'id' => $assign->id,
                'name' => $assign->name,
                'course' => $assign->coursename,
                'student' => fullname($assign),
                'due_date' => $assign->duedate,
                'submitted_time' => $assign->submitted_time,
                'status' => $status_label,
                'status_color' => $status_color,
                'status_text_color' => $status_text_color,
                'is_graded' => $is_graded,
                'grade' => $assign->received_grade,
                'maxgrade' => $assign->maxgrade,
                'grade_percentage' => $grade_percentage,
                'feedback' => $assign->grade_feedback,
                'intro' => $assign->intro
            ];
        }
    } catch (Exception $e) {
        debugging('Error: ' . $e->getMessage());
    }
}

echo $OUTPUT->header();
include_once('components/parent_sidebar.php');
echo '<link rel="stylesheet" href="' . $CFG->wwwroot . '/theme/remui_kids/style/parent_dashboard.css">';
echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">';
?>

<div class="parent-main-content">
    <div class="parent-content-wrapper">
        
        <nav class="parent-breadcrumb">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" class="breadcrumb-link">Dashboard</a>
            <i class="fas fa-chevron-right breadcrumb-separator"></i>
            <span class="breadcrumb-current">Assignments</span>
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
        <div style="display: inline-flex; align-items: center; gap: 8px; background: #dbeafe; padding: 8px 14px; border-radius: 20px; margin-bottom: 15px; border: 1px solid #93c5fd;">
            <i class="fas fa-user-check" style="color: #3b82f6; font-size: 14px;"></i>
            <span style="font-size: 14px; font-weight: 600; color: #3b82f6;"><?php echo htmlspecialchars($selected_child_name); ?></span>
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" 
               style="color: #3b82f6; text-decoration: none; font-size: 13px; font-weight: 600; margin-left: 4px;"
               title="Change Child">
                <i class="fas fa-sync-alt"></i>
            </a>
        </div>
        <?php endif; ?>

        <?php if (!empty($children)): ?>

        <!-- Assignment Statistics Cards -->
        <?php if ($assignment_stats['total'] > 0): ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 30px;">
            <div style="background: linear-gradient(135deg, #3b82f6, #2563eb); color: white; padding: 20px; border-radius: 12px;">
                <div style="font-size: 14px; opacity: 0.9; margin-bottom: 5px;">Total Assignments</div>
                <div style="font-size: 32px; font-weight: 700;"><?php echo $assignment_stats['total']; ?></div>
            </div>
            <div style="background: linear-gradient(135deg, #10b981, #059669); color: white; padding: 20px; border-radius: 12px;">
                <div style="font-size: 14px; opacity: 0.9; margin-bottom: 5px;">Submitted</div>
                <div style="font-size: 32px; font-weight: 700;"><?php echo $assignment_stats['submitted']; ?></div>
            </div>
            <div style="background: linear-gradient(135deg, #f59e0b, #d97706); color: white; padding: 20px; border-radius: 12px;">
                <div style="font-size: 14px; opacity: 0.9; margin-bottom: 5px;">Pending</div>
                <div style="font-size: 32px; font-weight: 700;"><?php echo $assignment_stats['pending']; ?></div>
            </div>
            <div style="background: linear-gradient(135deg, #ef4444, #dc2626); color: white; padding: 20px; border-radius: 12px;">
                <div style="font-size: 14px; opacity: 0.9; margin-bottom: 5px;">Overdue</div>
                <div style="font-size: 32px; font-weight: 700;"><?php echo $assignment_stats['overdue']; ?></div>
            </div>
            <div style="background: linear-gradient(135deg, #8b5cf6, #7c3aed); color: white; padding: 20px; border-radius: 12px;">
                <div style="font-size: 14px; opacity: 0.9; margin-bottom: 5px;">Graded</div>
                <div style="font-size: 32px; font-weight: 700;"><?php echo $assignment_stats['graded']; ?></div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Assignments List -->
        <div class="parent-section">
            <h2 class="section-title">
                <i class="fas fa-file-alt"></i>
                Assignments Overview
            </h2>
            
            <?php if (!empty($assignments)): ?>
            <div class="table-container">
                <table class="parent-table">
                    <thead>
                        <tr>
                            <th>Assignment</th>
                            <th>Course</th>
                            <th>Student</th>
                            <th>Due Date</th>
                            <th>Status</th>
                            <th>Grade</th>
                            <th>Submitted On</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($assignments as $assign): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($assign['name']); ?></strong>
                                <?php if ($assign['is_graded']): ?>
                                <br><small style="color: #8b5cf6;"><i class="fas fa-check-circle"></i> Graded</small>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($assign['course']); ?></td>
                            <td><?php echo htmlspecialchars($assign['student']); ?></td>
                            <td>
                                <?php 
                                $days_until = floor(($assign['due_date'] - time()) / 86400);
                                $due_color = $days_until < 0 ? '#ef4444' : ($days_until <= 2 ? '#f59e0b' : '#6b7280');
                                ?>
                                <span style="color: <?php echo $due_color; ?>;">
                                    <?php echo date('M d, Y', $assign['due_date']); ?>
                                </span>
                                <?php if ($days_until >= 0 && $days_until <= 7): ?>
                                <br><small style="color: <?php echo $due_color; ?>;">
                                    <?php echo $days_until; ?> days left
                                </small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span style="background: <?php echo $assign['status_color']; ?>; color: <?php echo $assign['status_text_color']; ?>; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600;">
                                    <?php echo $assign['status']; ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($assign['is_graded']): ?>
                                    <div style="font-weight: 600; color: #10b981;">
                                        <?php echo number_format($assign['grade'], 1); ?>/<?php echo number_format($assign['maxgrade'], 1); ?>
                                    </div>
                                    <small style="color: #6b7280;">
                                        <?php echo number_format($assign['grade_percentage'], 1); ?>%
                                    </small>
                                    <?php if (!empty($assign['feedback'])): ?>
                                    <br><small style="color: #8b5cf6;"><i class="fas fa-comment"></i> Has feedback</small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="color: #9ca3af;">Not graded</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $assign['submitted_time'] ? date('M d, Y', $assign['submitted_time']) : '-'; ?></td>
                        </tr>
                        <?php if ($assign['is_graded'] && !empty($assign['feedback'])): ?>
                        <tr style="background: #f9fafb;">
                            <td colspan="7" style="padding: 15px;">
                                <div style="background: #fef3c7; padding: 12px; border-radius: 8px; border-left: 3px solid #f59e0b;">
                                    <div style="font-size: 12px; color: #92400e; font-weight: 600; margin-bottom: 5px;">
                                        <i class="fas fa-comment-dots"></i> Teacher Feedback:
                                    </div>
                                    <div style="color: #374151;">
                                        <?php echo format_text($assign['feedback'], FORMAT_HTML); ?>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div style="text-align: center; padding: 40px; color: #6b7280;">
                <i class="fas fa-tasks" style="font-size: 48px; color: #d1d5db; margin-bottom: 10px;"></i>
                <p>No assignments found</p>
            </div>
            <?php endif; ?>
        </div>

        <?php else: ?>
        <div class="parent-section" style="text-align: center; padding: 60px;">
            <i class="fas fa-users" style="font-size: 64px; color: #d1d5db;"></i>
            <h2>No Children Found</h2>
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/quick_setup_parent.php" style="display: inline-block; margin-top: 20px; padding: 12px 24px; background: linear-gradient(135deg, #60a5fa, #3b82f6); color: white; text-decoration: none; border-radius: 8px;">Setup Now</a>
        </div>
        <?php endif; ?>

    </div>
</div>

<?php echo $OUTPUT->footer(); ?>

