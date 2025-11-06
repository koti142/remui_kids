# Parent Dashboard - Real Iomad/Moodle Data Integration

## ✅ All Pages Now Use REAL Data

### Data Sources by Page:

#### 1. Dashboard (parent_dashboard.php)
- ✅ Children: company_users + role_assignments
- ✅ Progress stats: quiz_attempts, courses, assignments
- ✅ Notifications: messages + forum_posts
- ✅ Upcoming activities: assign table with due dates
- ✅ Exam results: quiz_attempts + quiz_grades

#### 2. Attendance (parent_attendance.php)
- ✅ Primary: attendance_log table (if attendance module exists)
- ✅ Fallback: logstore_standard_log (course access logs)
- ✅ Stats: Calculated from real records
- ✅ Status: Present/Absent from attendance module

#### 3. Grades (parent_grades.php)
- ✅ grade_grades + grade_items tables
- ✅ Real course grades and percentages
- ✅ Automatic letter grade calculation

#### 4. Assignments (parent_assignments.php)
- ✅ assign + assign_submission tables
- ✅ Due dates, submission status
- ✅ Overdue detection

#### 5. Exams (parent_exams.php)
- ✅ quiz_attempts + quiz_grades tables
- ✅ Real quiz scores and percentages
- ✅ Grade calculation

#### 6. Schedule (parent_schedule.php)
- ✅ enrol_get_users_courses() - real enrolled courses
- ✅ Course names and short names
- ✅ Auto-generated weekly grid from courses

#### 7. Teachers (parent_teachers.php)
- ✅ role_assignments (teacher roles)
- ✅ Real teacher contact info
- ✅ Courses taught

#### 8. Activities (parent_activities.php)
- ✅ course_modules table
- ✅ All activity types
- ✅ Real course enrollments

#### 9. Lessons (parent_lessons.php)
- ✅ lesson table
- ✅ Real lesson modules
- ✅ Available and deadline dates

#### 10. Progress (parent_progress.php)
- ✅ completion_info API
- ✅ Real course completion status
- ✅ Completed vs in-progress tracking

#### 11. Messages (parent_messages.php)
- ✅ messages table
- ✅ Real inbox and sent messages
- ✅ Read/unread status

#### 12. Notifications (parent_notifications.php)
- ✅ forum_posts table
- ✅ Real announcements from news forums

#### 13. Events (parent_events.php)
- ✅ event table
- ✅ Real calendar events
- ✅ Course events

## 🔗 Parent-Child Linking

Uses Iomad company system:
1. Parent must be in company_users table
2. Children must be in same company
3. Parent role assigned in child's user context (contextlevel = 30)

## 🚀 Setup

Run: quick_setup_parent.php
Automatically links parent to all students in company

---
All data is real and live from Moodle/Iomad!







