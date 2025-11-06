# Parent Dashboard - Complete Moodle Data Fetching Guide

## Overview
This document outlines all the useful Moodle data that should be fetched for a comprehensive parent dashboard.

---

## 📊 **1. CHILD INFORMATION**

### **Basic Profile Data**
```php
// Tables: {user}, {cohort}, {cohort_members}
- Full name
- Email address
- Grade level (from cohort)
- Class/Section
- Student ID
- Date of enrollment
- Profile picture
- Contact information (optional)
```

### **SQL Example:**
```sql
SELECT u.id, u.firstname, u.lastname, u.email, u.timecreated,
       c.id as cohortid, c.name as cohortname, c.idnumber
FROM {user} u
LEFT JOIN {cohort_members} cm ON cm.userid = u.id
LEFT JOIN {cohort} c ON c.id = cm.cohortid
WHERE u.id IN (SELECT ctx.instanceid 
               FROM {role_assignments} ra
               JOIN {context} ctx ON ctx.id = ra.contextid
               WHERE ra.userid = :parentid AND ctx.contextlevel = 30)
```

---

## 📚 **2. COURSE ENROLLMENT & PROGRESS**

### **Enrolled Courses**
```php
// Tables: {course}, {enrol}, {user_enrolments}
- Course name
- Course code/shortname
- Teacher(s) name
- Enrollment date
- Course start/end dates
- Course category
- Course completion status
- Overall progress percentage
```

### **Course Progress Details**
```php
// Tables: {course_modules}, {course_modules_completion}
- Total activities in course
- Completed activities
- In-progress activities
- Not started activities
- Completion percentage
- Last activity date
```

### **SQL Example:**
```sql
SELECT c.id, c.fullname, c.shortname, c.startdate, c.enddate,
       COUNT(cm.id) as total_modules,
       COUNT(CASE WHEN cmc.completionstate > 0 THEN 1 END) as completed_modules,
       ROUND(COUNT(CASE WHEN cmc.completionstate > 0 THEN 1 END) * 100.0 / COUNT(cm.id), 2) as progress
FROM {course} c
JOIN {enrol} e ON e.courseid = c.id
JOIN {user_enrolments} ue ON ue.enrolid = e.id
LEFT JOIN {course_modules} cm ON cm.course = c.id AND cm.completion > 0
LEFT JOIN {course_modules_completion} cmc ON cmc.coursemoduleid = cm.id AND cmc.userid = ue.userid
WHERE ue.userid = :childid
GROUP BY c.id
```

---

## 📝 **3. ASSIGNMENTS & SUBMISSIONS**

### **Assignment Data**
```php
// Tables: {assign}, {assign_submission}, {assign_grades}
- Assignment name
- Due date
- Submission status (submitted/not submitted/late)
- Submission date
- Grade received
- Max grade possible
- Percentage score
- Teacher feedback
- File attachments submitted
- Time spent (if tracked)
```

### **Recent Submissions**
```sql
SELECT a.name as assignname, a.duedate, 
       asub.status, asub.timecreated, asub.timemodified,
       ag.grade, a.grade as maxgrade,
       ROUND((ag.grade / a.grade) * 100, 2) as percentage,
       ag.feedback, c.fullname as coursename
FROM {assign_submission} asub
JOIN {assign} a ON a.id = asub.assignment
JOIN {course} c ON c.id = a.course
LEFT JOIN {assign_grades} ag ON ag.assignment = a.id AND ag.userid = asub.userid
WHERE asub.userid = :childid
ORDER BY asub.timemodified DESC
LIMIT 20
```

### **Upcoming Assignments**
```sql
SELECT a.id, a.name, a.duedate, c.fullname as coursename,
       CASE 
         WHEN asub.id IS NOT NULL THEN 'submitted'
         WHEN a.duedate < UNIX_TIMESTAMP() THEN 'overdue'
         ELSE 'pending'
       END as status
FROM {assign} a
JOIN {course} c ON c.id = a.course
JOIN {enrol} e ON e.courseid = c.id
JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.userid = :childid
LEFT JOIN {assign_submission} asub ON asub.assignment = a.id AND asub.userid = :childid
WHERE a.duedate > UNIX_TIMESTAMP()
ORDER BY a.duedate ASC
LIMIT 10
```

---

## 🎯 **4. QUIZ RESULTS & PERFORMANCE**

### **Quiz Attempts**
```php
// Tables: {quiz}, {quiz_attempts}, {quiz_grades}
- Quiz name
- Date taken
- Score achieved
- Maximum score
- Percentage
- Grade letter (A, B, C, etc.)
- Time taken
- Number of attempts
- Best attempt
- Review available (yes/no)
```

### **SQL Example:**
```sql
SELECT q.name as quizname, qa.timestart, qa.timefinish,
       qg.grade, q.grade as maxgrade,
       ROUND((qg.grade / q.grade) * 100, 2) as percentage,
       (qa.timefinish - qa.timestart) as time_taken,
       qa.attempt, c.fullname as coursename
FROM {quiz_attempts} qa
JOIN {quiz} q ON q.id = qa.quiz
JOIN {quiz_grades} qg ON qg.quiz = q.id AND qg.userid = qa.userid
JOIN {course} c ON c.id = q.course
WHERE qa.userid = :childid AND qa.state = 'finished'
ORDER BY qa.timefinish DESC
LIMIT 20
```

---

## 📖 **5. LESSON ACTIVITIES**

### **Lesson Progress**
```php
// Tables: {lesson}, {lesson_attempts}, {lesson_grades}
- Lesson name
- Pages viewed
- Questions attempted
- Correct answers
- Score
- Time spent
- Completion status
```

### **SQL Example:**
```sql
SELECT l.name as lessonname, 
       COUNT(DISTINCT la.pageid) as pages_viewed,
       COUNT(la.id) as total_attempts,
       COUNT(CASE WHEN la.correct = 1 THEN 1 END) as correct_answers,
       lg.grade, l.grade as maxgrade,
       c.fullname as coursename
FROM {lesson} l
JOIN {course} c ON c.id = l.course
LEFT JOIN {lesson_attempts} la ON la.lessonid = l.id AND la.userid = :childid
LEFT JOIN {lesson_grades} lg ON lg.lessonid = l.id AND lg.userid = :childid
WHERE l.course IN (SELECT DISTINCT courseid FROM {enrol} e 
                   JOIN {user_enrolments} ue ON ue.enrolid = e.id 
                   WHERE ue.userid = :childid)
GROUP BY l.id
```

---

## 💬 **6. FORUM PARTICIPATION**

### **Forum Activity**
```php
// Tables: {forum}, {forum_discussions}, {forum_posts}
- Forum name
- Discussion topic
- Post subject
- Post content (truncated)
- Date posted
- Number of replies
- Number of views
- Ratings received (if enabled)
```

### **SQL Example:**
```sql
SELECT f.name as forumname, fd.name as discussionname,
       fp.subject, fp.message, fp.created,
       COUNT(DISTINCT fp2.id) as replies,
       c.fullname as coursename
FROM {forum_posts} fp
JOIN {forum_discussions} fd ON fd.id = fp.discussion
JOIN {forum} f ON f.id = fd.forum
JOIN {course} c ON c.id = f.course
LEFT JOIN {forum_posts} fp2 ON fp2.parent = fp.id
WHERE fp.userid = :childid
GROUP BY fp.id
ORDER BY fp.created DESC
LIMIT 20
```

---

## 📈 **7. GRADES & PERFORMANCE**

### **Overall Grades**
```php
// Tables: {grade_items}, {grade_grades}
- Course name
- Grade item name
- Grade achieved
- Maximum grade
- Percentage
- Letter grade
- Date graded
- Teacher feedback
- Course average (for comparison)
```

### **SQL Example:**
```sql
SELECT gi.itemname, gi.itemtype, gi.itemmodule,
       gg.finalgrade, gi.grademax, gi.grademin,
       ROUND((gg.finalgrade / gi.grademax) * 100, 2) as percentage,
       gg.feedback, gg.timemodified,
       c.fullname as coursename
FROM {grade_grades} gg
JOIN {grade_items} gi ON gi.id = gg.itemid
JOIN {course} c ON c.id = gi.courseid
WHERE gg.userid = :childid AND gg.finalgrade IS NOT NULL
ORDER BY gg.timemodified DESC
```

### **Course-Level Grades**
```sql
SELECT c.id, c.fullname,
       gi.grademax, gg.finalgrade,
       ROUND((gg.finalgrade / gi.grademax) * 100, 2) as course_percentage
FROM {course} c
JOIN {grade_items} gi ON gi.courseid = c.id AND gi.itemtype = 'course'
JOIN {grade_grades} gg ON gg.itemid = gi.id
WHERE gg.userid = :childid
```

---

## 🎖️ **8. BADGES & ACHIEVEMENTS**

### **Earned Badges**
```php
// Tables: {badge}, {badge_issued}
- Badge name
- Badge description
- Date earned
- Badge image
- Issuer information
- Criteria met
```

### **SQL Example:**
```sql
SELECT b.name, b.description, b.timecreated as badge_created,
       bi.dateissued, bi.uniquehash,
       c.fullname as coursename
FROM {badge_issued} bi
JOIN {badge} b ON b.id = bi.badgeid
LEFT JOIN {course} c ON c.id = b.courseid
WHERE bi.userid = :childid
ORDER BY bi.dateissued DESC
```

---

## 📅 **9. ATTENDANCE**

### **Attendance Records**
```php
// Tables: {attendance}, {attendance_sessions}, {attendance_log}
- Session date
- Session description
- Status (Present/Absent/Late/Excused)
- Course name
- Teacher name
- Time marked
- Remarks
```

### **SQL Example:**
```sql
SELECT ats.sessdate, ats.description,
       atst.acronym, atst.description as status_desc,
       atl.remarks, c.fullname as coursename
FROM {attendance_log} atl
JOIN {attendance_sessions} ats ON ats.id = atl.sessionid
JOIN {attendance_statuses} atst ON atst.id = atl.statusid
JOIN {attendance} a ON a.id = ats.attendanceid
JOIN {course} c ON c.id = a.course
WHERE atl.studentid = :childid
ORDER BY ats.sessdate DESC
LIMIT 30
```

### **Attendance Summary**
```sql
SELECT 
    COUNT(*) as total_sessions,
    COUNT(CASE WHEN atst.acronym = 'P' THEN 1 END) as present,
    COUNT(CASE WHEN atst.acronym = 'A' THEN 1 END) as absent,
    COUNT(CASE WHEN atst.acronym = 'L' THEN 1 END) as late,
    COUNT(CASE WHEN atst.acronym = 'E' THEN 1 END) as excused,
    ROUND(COUNT(CASE WHEN atst.acronym = 'P' THEN 1 END) * 100.0 / COUNT(*), 2) as attendance_rate
FROM {attendance_log} atl
JOIN {attendance_statuses} atst ON atst.id = atl.statusid
WHERE atl.studentid = :childid
```

---

## 📆 **10. CALENDAR EVENTS & DEADLINES**

### **Upcoming Events**
```php
// Tables: {event}
- Event name
- Event type (assignment/quiz/meeting/etc.)
- Date/time
- Course name
- Description
- Duration
```

### **SQL Example:**
```sql
SELECT e.name, e.eventtype, e.timestart, e.timeduration,
       e.description, c.fullname as coursename
FROM {event} e
LEFT JOIN {course} c ON c.id = e.courseid
WHERE (e.userid = :childid OR e.courseid IN (
    SELECT DISTINCT c.id FROM {course} c
    JOIN {enrol} en ON en.courseid = c.id
    JOIN {user_enrolments} ue ON ue.enrolid = en.id
    WHERE ue.userid = :childid
))
AND e.timestart > UNIX_TIMESTAMP()
ORDER BY e.timestart ASC
LIMIT 15
```

---

## 💬 **11. MESSAGES & NOTIFICATIONS**

### **Recent Messages**
```php
// Tables: {messages}, {message_conversations}
- From teacher/admin
- Subject
- Message content
- Date sent
- Read status
```

### **SQL Example:**
```sql
SELECT m.subject, m.fullmessage, m.timecreated,
       ufrom.firstname, ufrom.lastname,
       m.timeread
FROM {messages} m
JOIN {user} ufrom ON ufrom.id = m.useridfrom
WHERE m.useridto = :childid
ORDER BY m.timecreated DESC
LIMIT 10
```

---

## 🔔 **12. TEACHER FEEDBACK & COMMENTS**

### **Recent Feedback**
```php
// Tables: Various grade and assignment tables
- Teacher name
- Feedback text
- Date given
- Related activity
- Grade (if applicable)
```

### **SQL Example:**
```sql
SELECT 
    'assignment' as type,
    a.name as activity_name,
    ag.feedback as feedback_text,
    ag.timemodified as feedback_date,
    u.firstname, u.lastname,
    c.fullname as coursename
FROM {assign_grades} ag
JOIN {assign} a ON a.id = ag.assignment
JOIN {course} c ON c.id = a.course
JOIN {user} u ON u.id = ag.grader
WHERE ag.userid = :childid AND ag.feedback IS NOT NULL

UNION ALL

SELECT 
    'quiz' as type,
    q.name as activity_name,
    qf.feedbacktext as feedback_text,
    qa.timefinish as feedback_date,
    u.firstname, u.lastname,
    c.fullname as coursename
FROM {quiz_attempts} qa
JOIN {quiz} q ON q.id = qa.quiz
JOIN {quiz_feedback} qf ON qf.quizid = q.id
JOIN {course} c ON c.id = q.course
LEFT JOIN {user} u ON u.id = qa.userid
WHERE qa.userid = :childid

ORDER BY feedback_date DESC
LIMIT 15
```

---

## 📊 **13. COMPETENCY/SKILLS TRACKING**

### **Competencies**
```php
// Tables: {competency}, {competency_coursecomp}, {competency_usercomp}
- Competency name
- Proficiency level
- Date achieved
- Evidence
- Course name
```

### **SQL Example:**
```sql
SELECT comp.shortname, comp.description,
       uc.proficiency, uc.grade, uc.timecreated,
       c.fullname as coursename
FROM {competency_usercomp} uc
JOIN {competency} comp ON comp.id = uc.competencyid
LEFT JOIN {competency_coursecomp} cc ON cc.competencyid = comp.id
LEFT JOIN {course} c ON c.id = cc.courseid
WHERE uc.userid = :childid
ORDER BY uc.timecreated DESC
```

---

## 📱 **14. LOGIN ACTIVITY & ENGAGEMENT**

### **Last Login Times**
```php
// Tables: {logstore_standard_log}
- Last login date/time
- Login frequency (last 30 days)
- Most active day/time
- Total time spent (approximation)
```

### **SQL Example:**
```sql
SELECT 
    MAX(timecreated) as last_login,
    COUNT(DISTINCT DATE(FROM_UNIXTIME(timecreated))) as active_days_last_30,
    COUNT(*) as total_actions
FROM {logstore_standard_log}
WHERE userid = :childid
AND action = 'loggedin'
AND timecreated > (UNIX_TIMESTAMP() - (30 * 24 * 60 * 60))
```

### **Course Access Frequency**
```sql
SELECT c.fullname,
       COUNT(*) as access_count,
       MAX(l.timecreated) as last_access
FROM {logstore_standard_log} l
JOIN {course} c ON c.id = l.courseid
WHERE l.userid = :childid
AND l.action = 'viewed'
AND l.target = 'course'
AND l.timecreated > (UNIX_TIMESTAMP() - (30 * 24 * 60 * 60))
GROUP BY c.id
ORDER BY access_count DESC
```

---

## 📄 **15. COURSE RESOURCES ACCESSED**

### **Resource Views**
```php
// Tables: {resource}, {logstore_standard_log}
- Resource name
- Resource type (PDF, video, document)
- Times viewed
- Last viewed date
```

### **SQL Example:**
```sql
SELECT r.name, r.intro,
       COUNT(l.id) as view_count,
       MAX(l.timecreated) as last_viewed,
       c.fullname as coursename
FROM {logstore_standard_log} l
JOIN {course_modules} cm ON cm.id = l.contextinstanceid
JOIN {modules} m ON m.id = cm.module AND m.name = 'resource'
JOIN {resource} r ON r.id = cm.instance
JOIN {course} c ON c.id = r.course
WHERE l.userid = :childid
AND l.target = 'course_module'
GROUP BY r.id
ORDER BY last_viewed DESC
LIMIT 20
```

---

## 🎯 **RECOMMENDED DASHBOARD SECTIONS**

### **Priority 1: Essential Information**
1. ✅ Child selection (if multiple children)
2. ✅ Overall academic progress cards
   - Total courses
   - Completion rate
   - Average grade
   - Attendance percentage
3. ✅ Upcoming deadlines (next 7-14 days)
4. ✅ Recent grades (last 10-15)

### **Priority 2: Important Details**
5. ✅ Course list with progress bars
6. ✅ Recent submissions status
7. ✅ Teacher feedback/comments
8. ✅ Attendance summary

### **Priority 3: Additional Insights**
9. Forum participation
10. Badge achievements
11. Competency progress
12. Login activity/engagement
13. Calendar events
14. Messages from teachers

---

## 🔧 **PERFORMANCE OPTIMIZATION TIPS**

### **1. Use Indexes**
```sql
-- Add indexes on frequently queried columns
CREATE INDEX idx_userid_timecreated ON {logstore_standard_log} (userid, timecreated);
CREATE INDEX idx_userid_status ON {assign_submission} (userid, status);
```

### **2. Cache Heavy Queries**
```php
$cache = cache::make('theme_remui_kids', 'parent_dashboard');
$cachekey = 'child_progress_' . $childid;

if (!$data = $cache->get($cachekey)) {
    $data = $DB->get_records_sql($sql, $params);
    $cache->set($cachekey, $data);
}
```

### **3. Limit Results**
- Always use LIMIT on large result sets
- Paginate tables with many rows
- Load details on-demand (AJAX)

### **4. Batch Queries**
- Combine multiple children in single query using IN()
- Use JOINs instead of multiple queries

---

## 📝 **IMPLEMENTATION CHECKLIST**

- [ ] Fetch child profile & enrollment info
- [ ] Get course list with progress
- [ ] Fetch recent submissions (last 20)
- [ ] Get upcoming assignments (next 10)
- [ ] Fetch quiz results (last 20)
- [ ] Get recent grades with feedback
- [ ] Calculate attendance percentage
- [ ] Fetch badges earned
- [ ] Get calendar events (next 15)
- [ ] Fetch teacher messages
- [ ] Get forum participation stats
- [ ] Calculate login activity
- [ ] Fetch competency progress
- [ ] Optimize queries with proper indexes
- [ ] Implement caching for heavy queries
- [ ] Add error handling for all data fetching
- [ ] Test with multiple children
- [ ] Test with large datasets

---

## 🎨 **UI/UX RECOMMENDATIONS**

1. **Summary Cards** - Show key metrics at top (courses, grades, attendance)
2. **Progress Bars** - Visual progress for courses and activities
3. **Color Coding** - Green (good), Yellow (needs attention), Red (critical)
4. **Timeline View** - Show recent activities in chronological order
5. **Expandable Sections** - Collapse detailed data to reduce clutter
6. **Quick Filters** - Filter by course, date range, activity type
7. **Export Options** - Allow parents to export reports (PDF/CSV)
8. **Mobile Responsive** - Ensure dashboard works on phones/tablets

---

## 📚 **USEFUL MOODLE FUNCTIONS**

```php
// Get user courses
$courses = enrol_get_users_courses($userid, $onlyactive = true);

// Get course completion info
$completion = new completion_info($course);
$is_complete = $completion->is_course_complete($userid);

// Get grade for specific activity
$grade = grade_get_grades($courseid, 'mod', $modulename, $instanceid, $userid);

// Get user's cohorts
$cohorts = cohort_get_user_cohorts($userid);

// Get user picture/avatar
$userpicture = new user_picture($userobject);
$pictureurl = $userpicture->get_url($PAGE);

// Get course context
$context = context_course::instance($courseid);

// Check user capability
$can_view = has_capability('moodle/course:view', $context, $userid);
```

---

## 🔗 **RELATED MOODLE DOCUMENTATION**

- [Grade API](https://docs.moodle.org/dev/Grades)
- [Completion API](https://docs.moodle.org/dev/Activity_completion_API)
- [Data Manipulation API](https://docs.moodle.org/dev/Data_manipulation_API)
- [Events API](https://docs.moodle.org/dev/Events_API)
- [Badges API](https://docs.moodle.org/dev/Badges)

---

**Document Version:** 1.0  
**Last Updated:** October 31, 2025  
**Maintainer:** School Management System Team





