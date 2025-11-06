<?php
/**
 * Parent Dashboard Sidebar Component
 * Reusable sidebar for Parent Dashboard
 */

// Include this file in any page that needs the Parent sidebar
// Usage: include_once('components/parent_sidebar.php');

global $CFG, $USER;
?>

<!-- Parent Dashboard Sidebar -->
<style>
/* Parent Sidebar Styles */
.parent-sidebar {
    position: fixed;
    left: 0;
    top: 0;
    width: 280px;
    height: 100vh;
    background: #ffffff;
    border-right: 1px solid #e5e7eb;
    box-shadow: 2px 0 10px rgba(0, 0, 0, 0.05);
    z-index: 1000;
    overflow-y: auto;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
}

/* Header Section */
.parent-sidebar-header {
    background: linear-gradient(135deg, #60a5fa 0%, #3b82f6 100%);
    padding: 25px 20px;
    color: white;
    position: relative;
    overflow: hidden;
}

.parent-sidebar-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -20px;
    width: 120px;
    height: 120px;
    background: rgba(255, 255, 255, 0.1);
    border-radius: 50%;
}

.parent-logo-container {
    display: flex;
    align-items: center;
    gap: 12px;
    position: relative;
    z-index: 2;
}

.parent-logo {
    width: 50px;
    height: 50px;
    background: linear-gradient(135deg, #60a5fa, #3b82f6, #2563eb);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    color: white;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
}

.parent-brand {
    flex: 1;
}

.parent-brand-name {
    font-size: 20px;
    font-weight: 700;
    margin: 0;
    line-height: 1.2;
    letter-spacing: -0.5px;
}

.parent-brand-subtitle {
    font-size: 12px;
    font-weight: 400;
    margin: 3px 0 0 0;
    opacity: 0.95;
    line-height: 1.3;
}

/* User Profile Section */
.parent-user-profile {
    padding: 20px;
    background: linear-gradient(to bottom, #fafafa, #ffffff);
    border-bottom: 1px solid #f0f0f0;
}

.parent-user-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.parent-user-avatar {
    width: 45px;
    height: 45px;
    border-radius: 50%;
    background: linear-gradient(135deg, #60a5fa, #3b82f6);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 700;
    font-size: 18px;
    box-shadow: 0 2px 8px rgba(96, 165, 250, 0.3);
}

.parent-user-details {
    flex: 1;
}

.parent-user-name {
    font-size: 14px;
    font-weight: 600;
    color: #1f2937;
    margin: 0 0 3px 0;
}

.parent-user-role {
    font-size: 12px;
    color: #6b7280;
    margin: 0;
}

/* Navigation Content */
.parent-nav-content {
    padding: 0 0 20px 0;
    background: #ffffff;
}

/* Section Headers */
.parent-section-header {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 20px 20px 12px 20px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: #60a5fa;
    position: relative;
}

.parent-section-dot {
    width: 5px;
    height: 5px;
    background: #60a5fa;
    border-radius: 50%;
}

/* Navigation Items */
.parent-nav-item {
    margin: 0 12px 4px 12px;
    border-radius: 10px;
    overflow: hidden;
}

.parent-nav-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 16px;
    text-decoration: none;
    color: #374151;
    font-size: 14px;
    font-weight: 500;
    transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    border-radius: 10px;
    position: relative;
}

.parent-nav-link:hover {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    color: #60a5fa;
    text-decoration: none;
    transform: translateX(3px);
}

.parent-nav-link.active {
    background: linear-gradient(135deg, #60a5fa 0%, #3b82f6 100%);
    color: white;
    box-shadow: 0 4px 12px rgba(96, 165, 250, 0.3);
}

.parent-nav-link.active .parent-nav-icon {
    color: white;
}

.parent-nav-icon {
    width: 22px;
    height: 22px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #6b7280;
    font-size: 16px;
    transition: all 0.25s ease;
}

.parent-nav-link:hover .parent-nav-icon {
    color: #60a5fa;
}

.parent-nav-link.active:hover .parent-nav-icon {
    color: white;
}

.parent-nav-text {
    flex: 1;
}

.parent-nav-badge {
    background: #ef4444;
    color: white;
    font-size: 10px;
    font-weight: 600;
    padding: 2px 8px;
    border-radius: 12px;
    min-width: 20px;
    text-align: center;
}

/* Responsive Design */
@media (max-width: 768px) {
    .parent-sidebar {
        transform: translateX(-100%);
        transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }
    
    .parent-sidebar.sidebar-open {
        transform: translateX(0);
    }
    
    .parent-sidebar-toggle {
        position: fixed;
        top: 20px;
        left: 20px;
        z-index: 1001;
        background: linear-gradient(135deg, #60a5fa, #3b82f6);
        color: white;
        border: none;
        border-radius: 12px;
        padding: 12px 15px;
        cursor: pointer;
        box-shadow: 0 4px 16px rgba(96, 165, 250, 0.4);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
    }
}

/* Scrollbar Styling */
.parent-sidebar::-webkit-scrollbar {
    width: 5px;
}

.parent-sidebar::-webkit-scrollbar-track {
    background: #f8fafc;
}

.parent-sidebar::-webkit-scrollbar-thumb {
    background: linear-gradient(to bottom, #60a5fa, #3b82f6);
    border-radius: 10px;
}

.parent-sidebar::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(to bottom, #3b82f6, #2563eb);
}
</style>

<!-- Sidebar Toggle Button for Mobile -->
<button class="parent-sidebar-toggle" onclick="toggleParentSidebar()" style="display: none;">
    <i class="fas fa-bars"></i>
</button>

<!-- Main Sidebar -->
<div class="parent-sidebar" id="parent-sidebar">
    <!-- Header -->
    <div class="parent-sidebar-header">
        <div class="parent-logo-container">
            <div class="parent-logo">
                <i class="fas fa-user-friends"></i>
            </div>
            <div class="parent-brand">
                <h1 class="parent-brand-name">Parent Portal</h1>
                <p class="parent-brand-subtitle">School Management System</p>
            </div>
        </div>
    </div>

    <!-- User Profile -->
    <div class="parent-user-profile">
        <div class="parent-user-info">
            <div class="parent-user-avatar">
                <?php echo strtoupper(substr($USER->firstname, 0, 1)); ?>
            </div>
            <div class="parent-user-details">
                <p class="parent-user-name"><?php echo htmlspecialchars($USER->firstname . ' ' . $USER->lastname); ?></p>
                <p class="parent-user-role">Parent Account</p>
            </div>
        </div>
    </div>

    <!-- Navigation Content -->
    <div class="parent-nav-content">
        <!-- Main Menu Section -->
        <div class="parent-section-header">
            <div class="parent-section-dot"></div>
            <span>MAIN MENU</span>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_dashboard.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-th-large"></i>
                </div>
                <span class="parent-nav-text">Dashboard</span>
            </a>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_children.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-child"></i>
                </div>
                <span class="parent-nav-text">My Children</span>
            </a>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_profile.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-user-circle"></i>
                </div>
                <span class="parent-nav-text">Child Profile</span>
            </a>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_attendance.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <span class="parent-nav-text">Attendance</span>
            </a>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_grades.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-chart-line"></i>
                </div>
                <span class="parent-nav-text">Grades & Reports</span>
            </a>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_assignments.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-book-open"></i>
                </div>
                <span class="parent-nav-text">Assignments</span>
            </a>
        </div>

        <!-- Academic Section -->
        <div class="parent-section-header">
            <div class="parent-section-dot"></div>
            <span>ACADEMIC</span>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_schedule.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <span class="parent-nav-text">Class Schedule</span>
            </a>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_teachers.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-chalkboard-teacher"></i>
                </div>
                <span class="parent-nav-text">Teachers</span>
            </a>
        </div>

        <!-- Learning Progress Section -->
        <div class="parent-section-header">
            <div class="parent-section-dot"></div>
            <span>LEARNING PROGRESS</span>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_activities.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-tasks"></i>
                </div>
                <span class="parent-nav-text">Activities</span>
            </a>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_lessons.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-book-open"></i>
                </div>
                <span class="parent-nav-text">Lessons</span>
            </a>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_progress.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-chart-bar"></i>
                </div>
                <span class="parent-nav-text">Progress Reports</span>
            </a>
        </div>

        <!-- Communication Section -->
        <div class="parent-section-header">
            <div class="parent-section-dot"></div>
            <span>COMMUNICATION</span>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_teacher_meetings.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-users"></i>
                </div>
                <span class="parent-nav-text">Teacher Meetings</span>
            </a>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_communications.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-comments"></i>
                </div>
                <span class="parent-nav-text">Communications</span>
            </a>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/parent_events.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-calendar-day"></i>
                </div>
                <span class="parent-nav-text">Events</span>
            </a>
        </div>

        <!-- Settings Section -->
        <div class="parent-section-header">
            <div class="parent-section-dot"></div>
            <span>SETTINGS</span>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/theme/remui_kids/my_profile.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-user-circle"></i>
                </div>
                <span class="parent-nav-text">My Profile</span>
            </a>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/user/preferences.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-cog"></i>
                </div>
                <span class="parent-nav-text">Settings</span>
            </a>
        </div>
        
        <div class="parent-nav-item">
            <a href="<?php echo $CFG->wwwroot; ?>/login/logout.php" class="parent-nav-link">
                <div class="parent-nav-icon">
                    <i class="fas fa-sign-out-alt"></i>
                </div>
                <span class="parent-nav-text">Logout</span>
            </a>
        </div>
    </div>

    <!-- Sidebar Footer removed - no help card needed -->
</div>

<!-- JavaScript for Sidebar Functionality -->
<script>
function toggleParentSidebar() {
    const sidebar = document.getElementById('parent-sidebar');
    sidebar.classList.toggle('sidebar-open');
}

// Show/hide toggle button based on screen size
function checkParentScreenSize() {
    const toggleBtn = document.querySelector('.parent-sidebar-toggle');
    const sidebar = document.getElementById('parent-sidebar');
    
    if (window.innerWidth <= 768) {
        if (toggleBtn) toggleBtn.style.display = 'flex';
        sidebar.classList.remove('sidebar-open');
    } else {
        if (toggleBtn) toggleBtn.style.display = 'none';
        sidebar.classList.add('sidebar-open');
    }
}

// Check screen size on load and resize
window.addEventListener('load', checkParentScreenSize);
window.addEventListener('resize', checkParentScreenSize);

// Close sidebar when clicking outside on mobile
document.addEventListener('click', function(event) {
    const sidebar = document.getElementById('parent-sidebar');
    const toggleBtn = document.querySelector('.parent-sidebar-toggle');
    
    if (window.innerWidth <= 768) {
        if (!sidebar.contains(event.target) && !toggleBtn.contains(event.target)) {
            sidebar.classList.remove('sidebar-open');
        }
    }
});

// Add active class to current page
document.addEventListener('DOMContentLoaded', function() {
    const currentPath = window.location.pathname;
    const currentFilename = currentPath.split('/').pop().split('?')[0]; // Get just the filename
    const navLinks = document.querySelectorAll('.parent-nav-link');
    
    console.log('Current page:', currentFilename);
    
    // Remove all active classes first
    navLinks.forEach(l => l.classList.remove('active'));
    
    // Find and activate the matching link
    let foundMatch = false;
    navLinks.forEach(link => {
        const href = link.getAttribute('href');
        if (href) {
            const linkFilename = href.split('/').pop().split('?')[0]; // Get just the filename from href
            console.log('Checking:', linkFilename);
            
            if (linkFilename === currentFilename) {
                link.classList.add('active');
                foundMatch = true;
                console.log('✓ Match found:', linkFilename);
            }
        }
    });
    
    // If no match found (like for profile/settings pages), don't highlight anything
    if (!foundMatch) {
        console.log('No sidebar match for:', currentFilename);
    }
});
</script>

