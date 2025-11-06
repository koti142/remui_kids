# Data Fetching Patterns in Admin Dashboard

## Overview
This document outlines how schools, courses, and students are fetched in the remui_kids theme admin dashboard.

## 🏫 **Schools Data Fetching**

### Primary Source: `company` table
```php
// Get all schools
$all_schools = $DB->get_records('company', [], 'name ASC');

// Get total schools count
$total_schools = $DB->count_records('company');

// Get active schools (with courses)
$active_schools = $DB->count_records_sql(
    "SELECT COUNT(DISTINCT c.id) 
     FROM {company} c 
     JOIN {company_course} cc ON cc.companyid = c.id"
);

// Get school details with user counts
$chart_data = $DB->get_records_sql(
    "SELECT 
        c.name as school_name,
        COUNT(DISTINCT cu.userid) as total_users
     FROM {company} c
     LEFT JOIN {company_users} cu ON cu.companyid = c.id
     GROUP BY c.id, c.name
     HAVING total_users > 0
     ORDER BY total_users DESC
     LIMIT 8"
);
```

### School-User Relationships
```php
// Get teachers count for a school
$teachers_count = $DB->count_records_sql(
    "SELECT COUNT(DISTINCT u.id) 
     FROM {user} u
     JOIN {company_users} cu ON cu.userid = u.id
     JOIN {role_assignments} ra ON ra.userid = u.id
     JOIN {role} r ON r.id = ra.roleid
     WHERE cu.companyid = ? AND r.shortname = 'editingteacher' AND u.deleted = 0",
    [$selected_school_id]
);

// Get students count for a school
$students_count = $DB->count_records_sql(
    "SELECT COUNT(DISTINCT u.id) 
     FROM {user} u
     JOIN {company_users} cu ON cu.userid = u.id
     JOIN {role_assignments} ra ON ra.userid = u.id
     JOIN {role} r ON r.id = ra.roleid
     WHERE cu.companyid = ? AND r.shortname = 'student' AND u.deleted = 0",
    [$selected_school_id]
);
```

## 📚 **Courses Data Fetching**

### Primary Source: `course` table
```php
// Get all visible courses
$courses = $DB->get_records('course', array('visible' => 1), 'fullname ASC');

// Get total courses count
$total_courses = $DB->count_records_sql(
    "SELECT COUNT(*) FROM {course} WHERE visible = 1 AND id > 1"
);

// Get course categories
$categories = $DB->get_records('course_categories', ['visible' => 1], 'name ASC');
```

### Course-User Relationships
```php
// Get user's enrolled courses
$courses = enrol_get_all_users_courses($userid, true);

// Get course enrollments count
$total_enrollments = $DB->count_records_sql(
    "SELECT COUNT(DISTINCT ue.id)
     FROM {user_enrolments} ue
     JOIN {enrol} e ON ue.enrolid = e.id
     JOIN {course} c ON e.courseid = c.id
     WHERE c.visible = 1"
);
```

### Course Activities and Sections
```php
// Get course sections
$sections = $DB->get_records('course_sections', ['course' => $course->id], 'section ASC');

// Get course modules/activities
$activities = $DB->get_records('course_modules', ['course' => $course->id, 'visible' => 1]);

// Get course completion data
$completion_data = $DB->get_records_sql(
    "SELECT cc.*, c.fullname as course_name
     FROM {course_completions} cc
     JOIN {course} c ON cc.course = c.id
     WHERE cc.userid = ?",
    [$userid]
);
```

## 👥 **Students Data Fetching**

### Primary Source: `user` table with role assignments
```php
// Get total students
$studentrole = $DB->get_record('role', ['shortname' => 'student']);
$total_students = 0;
if ($studentrole) {
    $total_students = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT u.id) 
         FROM {user} u 
         JOIN {role_assignments} ra ON u.id = ra.userid 
         WHERE ra.roleid = ? AND u.deleted = 0",
        [$studentrole->id]
    );
}

// Get active students (logged in within last 30 days)
$active_students = $DB->count_records_sql(
    "SELECT COUNT(DISTINCT u.id) 
     FROM {user} u 
     JOIN {user_lastaccess} ul ON u.id = ul.userid 
     WHERE u.deleted = 0 AND ul.timeaccess > ?",
    [time() - (30 * 24 * 60 * 60)]
);
```

### Student-Course Relationships
```php
// Get student enrollments
$enrollments = $DB->get_records_sql(
    "SELECT ue.*, c.fullname as course_name, e.enrol
     FROM {user_enrolments} ue
     JOIN {enrol} e ON ue.enrolid = e.id
     JOIN {course} c ON e.courseid = c.id
     WHERE ue.userid = ?",
    [$userid]
);

// Get student progress
$progress = $DB->get_records_sql(
    "SELECT c.id, c.fullname, cc.completionstate, cc.timecompleted
     FROM {course_completions} cc
     JOIN {course} c ON cc.course = c.id
     WHERE cc.userid = ? AND c.visible = 1",
    [$userid]
);
```

## 🔗 **Key Database Tables Used**

### Core Tables
- **`user`** - User accounts and profiles
- **`course`** - Course information
- **`company`** - School/organization data
- **`cohort`** - Groups/classes
- **`role`** - User roles and permissions

### Relationship Tables
- **`user_enrolments`** - User course enrollments
- **`enrol`** - Enrollment methods
- **`role_assignments`** - User role assignments
- **`company_users`** - School-user relationships
- **`cohort_members`** - Cohort membership

### Activity Tables
- **`course_sections`** - Course sections/lessons
- **`course_modules`** - Course activities
- **`course_completions`** - Completion tracking
- **`grade_items`** - Grade items
- **`grade_grades`** - Student grades

## 📊 **Common Query Patterns**

### 1. Count Records with Conditions
```php
$count = $DB->count_records('table_name', ['condition' => 'value']);
$count = $DB->count_records_sql("SELECT COUNT(*) FROM {table} WHERE condition = ?", [$value]);
```

### 2. Get Records with Joins
```php
$records = $DB->get_records_sql(
    "SELECT t1.*, t2.field 
     FROM {table1} t1 
     JOIN {table2} t2 ON t1.id = t2.foreign_id 
     WHERE t1.condition = ?",
    [$value]
);
```

### 3. Get User's Enrolled Courses
```php
$courses = enrol_get_all_users_courses($userid, true);
$courses = enrol_get_my_courses(['id', 'fullname'], 'fullname ASC');
```

### 4. Get Role-Based Users
```php
$role = $DB->get_record('role', ['shortname' => 'student']);
$users = $DB->get_records_sql(
    "SELECT u.* FROM {user} u 
     JOIN {role_assignments} ra ON u.id = ra.userid 
     WHERE ra.roleid = ? AND u.deleted = 0",
    [$role->id]
);
```

## 🛠️ **Custom Grader Report Integration**

Based on these patterns, the custom grader report should use:

### Schools Filter
```php
$schools = $DB->get_records('company', [], 'name ASC');
```

### Courses Filter  
```php
$courses = $DB->get_records('course', ['visible' => 1], 'fullname ASC');
```

### Students with Grades
```php
$students = $DB->get_records_sql(
    "SELECT u.id, u.firstname, u.lastname, u.email,
            c.name as school_name,
            co.fullname as course_name,
            AVG(gg.finalgrade) as average_grade
     FROM {user} u
     LEFT JOIN {company_users} cu ON u.id = cu.userid
     LEFT JOIN {company} c ON cu.companyid = c.id
     LEFT JOIN {user_enrolments} ue ON u.id = ue.userid
     LEFT JOIN {enrol} e ON ue.enrolid = e.id
     LEFT JOIN {course} co ON e.courseid = co.id
     LEFT JOIN {grade_items} gi ON co.id = gi.courseid
     LEFT JOIN {grade_grades} gg ON gi.id = gg.itemid AND u.id = gg.userid
     WHERE u.deleted = 0 AND u.suspended = 0
     GROUP BY u.id, u.firstname, u.lastname, u.email, c.name, co.fullname"
);
```

This pattern ensures consistency with the existing admin dashboard data fetching methods.



