<?php
/**
 * Child Selection Session Manager
 * Maintains selected child across all parent pages
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Set selected child in session
 */
function set_selected_child($child_id) {
    global $SESSION;
    $SESSION->parent_selected_child = $child_id;
}

/**
 * Get selected child from session
 */
function get_selected_child() {
    global $SESSION;
    
    // Check if child was passed in URL (allows changing selection)
    // Use PARAM_RAW to handle both 'all' string and integer IDs
    $url_child = optional_param('child', null, PARAM_RAW);
    if ($url_child !== null && $url_child !== '') {
        // Validate: must be 'all' or a positive integer
        if ($url_child === 'all' || (is_numeric($url_child) && intval($url_child) > 0)) {
            $url_child = ($url_child === 'all') ? 'all' : intval($url_child);
            set_selected_child($url_child);
            return $url_child;
        }
    }
    
    // Return from session, default to 0 (none selected) if not set
    return isset($SESSION->parent_selected_child) ? $SESSION->parent_selected_child : 0;
}

/**
 * Clear selected child
 */
function clear_selected_child() {
    global $SESSION;
    unset($SESSION->parent_selected_child);
}

/**
 * Get selected child info
 */
function get_selected_child_info($children) {
    $selected_id = get_selected_child();
    
    if ($selected_id === 'all' || $selected_id === 0) {
        return null;
    }
    
    foreach ($children as $child) {
        if ($child['id'] == $selected_id) {
            return $child;
        }
    }
    
    return null;
}

