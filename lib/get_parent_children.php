<?php
/**
 * Helper function to get parent's children
 * Reusable across all parent pages
 */

defined('MOODLE_INTERNAL') || die();

function get_parent_children($parent_userid) {
    global $DB;
    
    $children = [];
    $children_records = [];
    
    try {
        // Method 1: Iomad company approach
        if ($DB->get_manager()->table_exists('company_users')) {
            $parent_company = $DB->get_record('company_users', ['userid' => $parent_userid]);
            
            if ($parent_company) {
                $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.email, u.phone1,
                               u.address, u.city, u.country, u.timecreated,
                               c.id as cohortid, c.name as cohortname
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
                        AND u.deleted = 0
                        ORDER BY u.firstname, u.lastname";
                
                $children_records = $DB->get_records_sql($sql, [
                    'companyid' => $parent_company->companyid,
                    'parentid' => $parent_userid,
                    'ctxlevel' => CONTEXT_USER
                ]);
            }
        }
        
        // Method 2: Standard Moodle
        if (empty($children_records)) {
            $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.email, u.phone1,
                           u.address, u.city, u.country, u.timecreated,
                           c.id as cohortid, c.name as cohortname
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
                    AND u.deleted = 0
                    ORDER BY u.firstname, u.lastname";
            
            $children_records = $DB->get_records_sql($sql, [
                'parentid' => $parent_userid,
                'ctxlevel' => CONTEXT_USER
            ]);
        }
        
        // Process children with course data
        foreach ($children_records as $child) {
            $class = 'N/A';
            $section = 'A';
            if (!empty($child->cohortname)) {
                if (preg_match('/grade[\s]*(\d+)/i', $child->cohortname, $matches)) {
                    $class = $matches[1];
                }
                if (preg_match('/section[\s]*([A-Z])/i', $child->cohortname, $matches)) {
                    $section = $matches[1];
                }
            }
            
            // Get enrolled courses for this child
            $courses = enrol_get_users_courses($child->id, true);
            $course_count = count($courses);
            
            // Get course names
            $course_names = [];
            foreach ($courses as $course) {
                $course_names[] = $course->shortname;
            }
            
            $children[] = [
                'id' => $child->id,
                'name' => fullname($child),
                'class' => $class,
                'section' => $section,
                'email' => $child->email,
                'phone' => $child->phone1 ?? '',
                'cohortname' => $child->cohortname ?? '',
                'course_count' => $course_count,
                'courses' => $course_names,
                'timecreated' => $child->timecreated
            ];
        }
    } catch (Exception $e) {
        debugging('Error fetching children: ' . $e->getMessage());
    }
    
    return $children;
}

