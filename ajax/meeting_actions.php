<?php
/**
 * AJAX Handler for Parent-Teacher Meeting Actions
 */

define('AJAX_SCRIPT', true);

require_once('../../../config.php');
require_once('../lib/parent_teacher_meetings_handler.php');

require_login();

global $USER, $DB;

$action = required_param('action', PARAM_ALPHA);

// Verify parent role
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
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    die();
}

switch ($action) {
    case 'create':
        $teacherid = required_param('teacherid', PARAM_INT);
        $childid = optional_param('childid', 0, PARAM_INT);
        $subject = required_param('subject', PARAM_TEXT);
        $description = optional_param('description', '', PARAM_TEXT);
        $date = required_param('date', PARAM_TEXT);
        $time = required_param('time', PARAM_TEXT);
        $duration = required_param('duration', PARAM_INT);
        $type = required_param('type', PARAM_TEXT);
        $location = optional_param('location', '', PARAM_TEXT);
        $meeting_link = optional_param('meeting_link', '', PARAM_URL);
        $notes = optional_param('notes', '', PARAM_TEXT);
        
        // Convert date and time to timestamp
        $datetime = strtotime($date . ' ' . $time);
        
        if ($datetime === false || $datetime < time()) {
            echo json_encode(['success' => false, 'message' => 'Invalid date/time. Must be in the future.']);
            die();
        }
        
        $meeting_data = [
            'teacherid' => $teacherid,
            'childid' => $childid,
            'subject' => $subject,
            'description' => $description,
            'timestart' => $datetime,
            'duration' => $duration,
            'type' => $type,
            'location' => $location,
            'meeting_link' => $meeting_link,
            'notes' => $notes
        ];
        
        $eventid = create_parent_teacher_meeting($meeting_data);
        
        if ($eventid) {
            echo json_encode([
                'success' => true, 
                'message' => 'Meeting scheduled successfully!',
                'eventid' => $eventid
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to create meeting']);
        }
        break;
        
    case 'cancel':
        $eventid = required_param('eventid', PARAM_INT);
        
        // Verify this is the parent's meeting
        $event = $DB->get_record('event', ['id' => $eventid, 'userid' => $USER->id]);
        
        if (!$event) {
            echo json_encode(['success' => false, 'message' => 'Meeting not found or access denied']);
            die();
        }
        
        $result = cancel_parent_teacher_meeting($eventid);
        
        if ($result) {
            echo json_encode(['success' => true, 'message' => 'Meeting cancelled successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to cancel meeting']);
        }
        break;
        
    case 'update_status':
        $eventid = required_param('eventid', PARAM_INT);
        $status = required_param('status', PARAM_TEXT);
        
        // Verify ownership
        $event = $DB->get_record('event', ['id' => $eventid, 'userid' => $USER->id]);
        
        if (!$event) {
            echo json_encode(['success' => false, 'message' => 'Meeting not found or access denied']);
            die();
        }
        
        $result = update_meeting_status($eventid, $status);
        
        if ($result) {
            echo json_encode(['success' => true, 'message' => 'Meeting status updated']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update status']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}


