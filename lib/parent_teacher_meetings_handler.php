<?php
/**
 * Parent-Teacher Meetings Handler
 * Backend functions for managing parent-teacher meetings
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/calendar/lib.php');

/**
 * Create custom meetings table if it doesn't exist
 */
function ensure_meetings_table_exists() {
    global $DB;
    
    $dbman = $DB->get_manager();
    
    // Check if table exists
    if (!$dbman->table_exists('parent_teacher_meetings')) {
        // Table will be created via Moodle's XML database definition
        // For now, we'll use the event table with custom fields
    }
}

/**
 * Create a parent-teacher meeting
 */
function create_parent_teacher_meeting($data) {
    global $DB, $USER;
    
    try {
        // Create calendar event
        $event = new stdClass();
        $event->name = $data['subject'];
        $event->description = $data['description'] ?? '';
        $event->format = FORMAT_HTML;
        $event->courseid = $data['courseid'] ?? 0; // 0 for user event
        $event->groupid = 0;
        $event->userid = $USER->id; // Parent's user ID
        $event->repeatid = 0;
        $event->modulename = '';
        $event->instance = 0;
        $event->eventtype = 'parent_teacher_meeting';
        $event->timestart = $data['timestart'];
        $event->timeduration = $data['duration'] * 60; // Convert minutes to seconds
        $event->timesort = $data['timestart'];
        $event->visible = 1;
        $event->priority = null;
        
        // Create the event
        $calendar_event = calendar_event::create($event, false);
        
        if ($calendar_event) {
            // Store additional meeting data in custom fields or separate table
            $meeting = new stdClass();
            $meeting->eventid = $calendar_event->id;
            $meeting->parentid = $USER->id;
            $meeting->teacherid = $data['teacherid'];
            $meeting->childid = $data['childid'] ?? null;
            $meeting->subject = $data['subject'];
            $meeting->meeting_type = $data['type'] ?? 'in-person'; // 'in-person' or 'virtual'
            $meeting->location = $data['location'] ?? '';
            $meeting->meeting_link = $data['meeting_link'] ?? '';
            $meeting->status = 'scheduled'; // scheduled, completed, cancelled
            $meeting->notes = $data['notes'] ?? '';
            $meeting->timecreated = time();
            $meeting->timemodified = time();
            
            // Try to insert into custom table, fallback to event table only if not exists
            try {
                if ($DB->get_manager()->table_exists('parent_teacher_meetings')) {
                    $meeting->id = $DB->insert_record('parent_teacher_meetings', $meeting);
                } else {
                    // Store in event table description as JSON
                    $event_data = [
                        'meeting_data' => $meeting,
                        'description' => $data['description'] ?? ''
                    ];
                    $calendar_event->properties->description = json_encode($event_data);
                    $DB->update_record('event', $calendar_event->properties);
                }
            } catch (Exception $e) {
                // If table doesn't exist, just use calendar event
                error_log("Meetings table not found, using calendar only: " . $e->getMessage());
            }
            
            // Send notification to teacher
            send_meeting_notification($calendar_event->id, $data['teacherid'], 'new');
            
            return $calendar_event->id;
        }
        
        return false;
    } catch (Exception $e) {
        error_log("Error creating meeting: " . $e->getMessage());
        return false;
    }
}

/**
 * Get all meetings for a parent
 */
function get_parent_meetings($parentid, $status = 'all') {
    global $DB;
    
    $meetings = [];
    
    try {
        // Get events from calendar
        $sql = "SELECT e.*, u.firstname as teacher_firstname, u.lastname as teacher_lastname,
                       u.email as teacher_email, u.phone1 as teacher_phone
                FROM {event} e
                LEFT JOIN {user} u ON u.id = CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(e.description, '\"teacherid\":', -1), ',', 1) AS UNSIGNED)
                WHERE e.userid = :parentid
                AND e.eventtype = 'parent_teacher_meeting'
                AND e.timestart >= :cutoff_past
                ORDER BY e.timestart ASC";
        
        // Show meetings from 30 days ago onwards
        $cutoff = time() - (30 * 24 * 60 * 60);
        
        $events = $DB->get_records_sql($sql, ['parentid' => $parentid, 'cutoff_past' => $cutoff]);
        
        foreach ($events as $event) {
            // Try to get meeting data
            $meeting_data = null;
            
            // Try custom table first
            if ($DB->get_manager()->table_exists('parent_teacher_meetings')) {
                $meeting_data = $DB->get_record('parent_teacher_meetings', ['eventid' => $event->id]);
            }
            
            // If not in custom table, try to parse from event description
            if (!$meeting_data) {
                $decoded = json_decode($event->description, true);
                if ($decoded && isset($decoded['meeting_data'])) {
                    $meeting_data = (object)$decoded['meeting_data'];
                }
            }
            
            // Determine status based on time
            $now = time();
            $event_status = 'scheduled';
            
            if ($event->timestart < $now) {
                $event_status = 'completed';
            }
            
            if ($meeting_data && isset($meeting_data->status)) {
                $event_status = $meeting_data->status;
            }
            
            // Filter by status if requested
            if ($status !== 'all') {
                if ($status === 'upcoming' && $event_status !== 'scheduled') continue;
                if ($status === 'past' && $event_status === 'scheduled') continue;
            }
            
            $meetings[] = [
                'id' => $event->id,
                'subject' => $event->name,
                'teacher_id' => $meeting_data->teacherid ?? 0,
                'teacher_name' => $meeting_data ? 
                    ($event->teacher_firstname ? $event->teacher_firstname . ' ' . $event->teacher_lastname : 'Teacher') :
                    'Teacher',
                'teacher_email' => $event->teacher_email ?? '',
                'teacher_phone' => $event->teacher_phone ?? '',
                'child_id' => $meeting_data->childid ?? null,
                'date' => userdate($event->timestart, '%d %B %Y'),
                'time' => userdate($event->timestart, '%I:%M %p'),
                'timestamp' => $event->timestart,
                'duration' => round($event->timeduration / 60),
                'type' => $meeting_data->meeting_type ?? 'in-person',
                'location' => $meeting_data->location ?? 'TBA',
                'meeting_link' => $meeting_data->meeting_link ?? '',
                'status' => $event_status,
                'notes' => $meeting_data->notes ?? '',
                'description' => $meeting_data && isset($decoded['description']) ? $decoded['description'] : $event->description
            ];
        }
        
    } catch (Exception $e) {
        error_log("Error fetching meetings: " . $e->getMessage());
    }
    
    return $meetings;
}

/**
 * Update meeting status
 */
function update_meeting_status($eventid, $status) {
    global $DB;
    
    try {
        if ($DB->get_manager()->table_exists('parent_teacher_meetings')) {
            $DB->set_field('parent_teacher_meetings', 'status', $status, ['eventid' => $eventid]);
            $DB->set_field('parent_teacher_meetings', 'timemodified', time(), ['eventid' => $eventid]);
        }
        return true;
    } catch (Exception $e) {
        error_log("Error updating meeting status: " . $e->getMessage());
        return false;
    }
}

/**
 * Cancel/Delete a meeting
 */
function cancel_parent_teacher_meeting($eventid) {
    global $DB;
    
    try {
        // Load and delete calendar event
        $calendar_event = calendar_event::load($eventid);
        if ($calendar_event) {
            // Send cancellation notification
            if ($DB->get_manager()->table_exists('parent_teacher_meetings')) {
                $meeting = $DB->get_record('parent_teacher_meetings', ['eventid' => $eventid]);
                if ($meeting && $meeting->teacherid) {
                    send_meeting_notification($eventid, $meeting->teacherid, 'cancelled');
                }
            }
            
            // Delete from custom table
            if ($DB->get_manager()->table_exists('parent_teacher_meetings')) {
                $DB->delete_records('parent_teacher_meetings', ['eventid' => $eventid]);
            }
            
            // Delete calendar event
            $calendar_event->delete();
            
            return true;
        }
    } catch (Exception $e) {
        error_log("Error cancelling meeting: " . $e->getMessage());
        return false;
    }
    
    return false;
}

/**
 * Send meeting notification to teacher
 */
function send_meeting_notification($eventid, $teacherid, $type = 'new') {
    global $DB, $USER;
    
    try {
        $event = calendar_event::load($eventid);
        
        $message = new \core\message\message();
        $message->component = 'moodle';
        $message->name = 'instantmessage';
        $message->userfrom = $USER;
        $message->userto = $teacherid;
        $message->subject = 'Parent-Teacher Meeting: ' . $event->name;
        
        if ($type === 'new') {
            $message->fullmessage = "A parent has scheduled a meeting with you.\n\n" .
                                   "Subject: " . $event->name . "\n" .
                                   "Date: " . userdate($event->timestart, '%d %B %Y %I:%M %p') . "\n\n" .
                                   "Please login to confirm.";
        } else if ($type === 'cancelled') {
            $message->fullmessage = "A parent has cancelled a meeting with you.\n\n" .
                                   "Subject: " . $event->name . "\n" .
                                   "Originally scheduled for: " . userdate($event->timestart, '%d %B %Y %I:%M %p');
        }
        
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = 'Meeting notification';
        $message->notification = 1;
        
        message_send($message);
        
        return true;
    } catch (Exception $e) {
        error_log("Error sending notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Get teacher's available time slots (optional - for future enhancement)
 */
function get_teacher_availability($teacherid, $date) {
    // TODO: Implement teacher availability system
    // For now, return all business hours
    return [
        '09:00', '10:00', '11:00', '12:00', 
        '13:00', '14:00', '15:00', '16:00', '17:00'
    ];
}


