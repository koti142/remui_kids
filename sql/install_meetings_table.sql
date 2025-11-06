-- Parent-Teacher Meetings Table
-- Run this SQL to create the custom meetings table for enhanced functionality
-- NOTE: The system works without this table using calendar events only

CREATE TABLE IF NOT EXISTS mdl_parent_teacher_meetings (
    id BIGINT(10) NOT NULL AUTO_INCREMENT,
    eventid BIGINT(10) NOT NULL,
    parentid BIGINT(10) NOT NULL,
    teacherid BIGINT(10) NOT NULL,
    childid BIGINT(10) DEFAULT NULL,
    subject VARCHAR(255) NOT NULL,
    meeting_type VARCHAR(20) DEFAULT 'in-person',
    location VARCHAR(255) DEFAULT NULL,
    meeting_link TEXT DEFAULT NULL,
    status VARCHAR(20) DEFAULT 'scheduled',
    notes TEXT DEFAULT NULL,
    outcome TEXT DEFAULT NULL,
    timecreated BIGINT(10) NOT NULL,
    timemodified BIGINT(10) NOT NULL,
    PRIMARY KEY (id),
    KEY eventid (eventid),
    KEY parentid (parentid),
    KEY teacherid (teacherid),
    KEY childid (childid),
    KEY status (status),
    KEY timecreated (timecreated)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Parent-Teacher meeting records';

-- Create indexes for better performance
CREATE INDEX idx_parent_status ON mdl_parent_teacher_meetings(parentid, status);
CREATE INDEX idx_teacher_status ON mdl_parent_teacher_meetings(teacherid, status);
CREATE INDEX idx_child ON mdl_parent_teacher_meetings(childid);

-- Optional: Create notifications table for meeting reminders
CREATE TABLE IF NOT EXISTS mdl_meeting_notifications (
    id BIGINT(10) NOT NULL AUTO_INCREMENT,
    meetingid BIGINT(10) NOT NULL,
    userid BIGINT(10) NOT NULL,
    notification_type VARCHAR(50) NOT NULL,
    sent_time BIGINT(10) DEFAULT NULL,
    status VARCHAR(20) DEFAULT 'pending',
    PRIMARY KEY (id),
    KEY meetingid (meetingid),
    KEY userid (userid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Meeting notification tracking';


