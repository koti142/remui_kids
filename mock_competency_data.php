<?php
/**
 * Mock Competency and Rubric Data for Testing
 * 
 * This file provides sample data when competencies and rubrics are not enabled
 * in the Moodle system. Useful for testing and demonstration.
 * 
 * @package    theme_remui_kids
 * @copyright  2024 KodeIt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Get mock competency data for testing
 * 
 * @return array Mock competency data structure
 */
function get_mock_competency_data() {
    return [
        'competencies_data' => [
            [
                'name' => 'Reading Comprehension',
                'description' => 'Ability to read and understand grade-level texts with accuracy and fluency',
                'course' => 'English Language Arts',
                'framework' => 'Elementary Learning Framework',
                'proficiency' => 'Proficient ✓',
                'proficiency_class' => 'proficient',
                'grade' => 4,
                'scale' => 'Proficiency Scale (1-4)',
                'date' => date('d F Y', strtotime('-15 days'))
            ],
            [
                'name' => 'Mathematical Problem Solving',
                'description' => 'Apply mathematical concepts to solve real-world problems',
                'course' => 'Mathematics Grade 3',
                'framework' => 'Elementary Learning Framework',
                'proficiency' => 'Proficient ✓',
                'proficiency_class' => 'proficient',
                'grade' => 3,
                'scale' => 'Proficiency Scale (1-4)',
                'date' => date('d F Y', strtotime('-10 days'))
            ],
            [
                'name' => 'Scientific Inquiry',
                'description' => 'Ask questions and conduct simple investigations about the natural world',
                'course' => 'Science Basics',
                'framework' => 'Elementary Learning Framework',
                'proficiency' => 'In Progress',
                'proficiency_class' => 'in-progress',
                'grade' => 2,
                'scale' => 'Proficiency Scale (1-4)',
                'date' => date('d F Y', strtotime('-7 days'))
            ],
            [
                'name' => 'Creative Writing',
                'description' => 'Express ideas through written stories and narratives',
                'course' => 'English Language Arts',
                'framework' => 'Elementary Learning Framework',
                'proficiency' => 'Proficient ✓',
                'proficiency_class' => 'proficient',
                'grade' => 4,
                'scale' => 'Proficiency Scale (1-4)',
                'date' => date('d F Y', strtotime('-5 days'))
            ],
            [
                'name' => 'Digital Literacy',
                'description' => 'Use digital tools safely and effectively for learning',
                'course' => 'Computer Skills',
                'framework' => 'Technology Framework',
                'proficiency' => 'In Progress',
                'proficiency_class' => 'in-progress',
                'grade' => 3,
                'scale' => 'Proficiency Scale (1-4)',
                'date' => date('d F Y', strtotime('-3 days'))
            ],
            [
                'name' => 'Collaboration Skills',
                'description' => 'Work effectively with peers on group projects and activities',
                'course' => 'Social Studies',
                'framework' => 'Social-Emotional Learning',
                'proficiency' => 'Proficient ✓',
                'proficiency_class' => 'proficient',
                'grade' => 4,
                'scale' => 'Proficiency Scale (1-4)',
                'date' => date('d F Y', strtotime('-12 days'))
            ],
            [
                'name' => 'Number Sense',
                'description' => 'Understand place value and number relationships',
                'course' => 'Mathematics Grade 3',
                'framework' => 'Elementary Learning Framework',
                'proficiency' => 'Proficient ✓',
                'proficiency_class' => 'proficient',
                'grade' => 4,
                'scale' => 'Proficiency Scale (1-4)',
                'date' => date('d F Y', strtotime('-20 days'))
            ],
            [
                'name' => 'Critical Thinking',
                'description' => 'Analyze information and make reasoned judgments',
                'course' => 'Science Basics',
                'framework' => 'Elementary Learning Framework',
                'proficiency' => 'In Progress',
                'proficiency_class' => 'in-progress',
                'grade' => 2,
                'scale' => 'Proficiency Scale (1-4)',
                'date' => date('d F Y', strtotime('-2 days'))
            ]
        ],
        'competency_stats' => [
            'total' => 8,
            'proficient' => 5,
            'in_progress' => 3,
            'not_rated' => 0,
            'percentage' => 62.5
        ]
    ];
}

/**
 * Get mock rubric assessment data for testing
 * 
 * @return array Mock rubric assessment data structure
 */
function get_mock_rubric_data() {
    return [
        'rubric_assessments' => [
            [
                'item_name' => 'Creative Writing Project',
                'course' => 'English Language Arts',
                'rubric_name' => 'Writing Rubric - Narrative',
                'score' => 38,
                'max_score' => 40,
                'percentage' => 95,
                'criteria_count' => 4,
                'criteria' => [
                    [
                        'criterion' => 'Story Structure',
                        'score' => '10/10',
                        'remark' => 'Excellent organization with clear beginning, middle, and end'
                    ],
                    [
                        'criterion' => 'Character Development',
                        'score' => '9/10',
                        'remark' => 'Good character descriptions, could add more dialogue'
                    ],
                    [
                        'criterion' => 'Grammar and Spelling',
                        'score' => '10/10',
                        'remark' => 'Perfect spelling and grammar usage'
                    ],
                    [
                        'criterion' => 'Creativity and Originality',
                        'score' => '9/10',
                        'remark' => 'Very creative story with unique plot twist'
                    ]
                ]
            ],
            [
                'item_name' => 'Science Fair Project',
                'course' => 'Science Basics',
                'rubric_name' => 'Science Project Rubric',
                'score' => 43,
                'max_score' => 50,
                'percentage' => 86,
                'criteria_count' => 5,
                'criteria' => [
                    [
                        'criterion' => 'Scientific Method Application',
                        'score' => '9/10',
                        'remark' => 'Clear hypothesis and well-documented procedure'
                    ],
                    [
                        'criterion' => 'Data Collection',
                        'score' => '8/10',
                        'remark' => 'Good data recording, could use more trials'
                    ],
                    [
                        'criterion' => 'Analysis and Conclusion',
                        'score' => '9/10',
                        'remark' => 'Strong analysis with evidence-based conclusion'
                    ],
                    [
                        'criterion' => 'Presentation Quality',
                        'score' => '9/10',
                        'remark' => 'Excellent visual display and organization'
                    ],
                    [
                        'criterion' => 'Understanding of Concepts',
                        'score' => '8/10',
                        'remark' => 'Demonstrates good understanding of scientific principles'
                    ]
                ]
            ],
            [
                'item_name' => 'Math Problem Set',
                'course' => 'Mathematics Grade 3',
                'rubric_name' => 'Mathematics Problem Solving Rubric',
                'score' => 36,
                'max_score' => 40,
                'percentage' => 90,
                'criteria_count' => 4,
                'criteria' => [
                    [
                        'criterion' => 'Problem Understanding',
                        'score' => '10/10',
                        'remark' => 'Shows clear understanding of what each problem asks'
                    ],
                    [
                        'criterion' => 'Solution Strategy',
                        'score' => '9/10',
                        'remark' => 'Uses appropriate strategies to solve problems'
                    ],
                    [
                        'criterion' => 'Calculation Accuracy',
                        'score' => '8/10',
                        'remark' => 'Most calculations correct, minor arithmetic errors'
                    ],
                    [
                        'criterion' => 'Work Shown',
                        'score' => '9/10',
                        'remark' => 'Shows detailed work for most problems'
                    ]
                ]
            ],
            [
                'item_name' => 'Social Studies Report',
                'course' => 'Social Studies',
                'rubric_name' => 'Research Report Rubric',
                'score' => 40,
                'max_score' => 50,
                'percentage' => 80,
                'criteria_count' => 5,
                'criteria' => [
                    [
                        'criterion' => 'Research Quality',
                        'score' => '8/10',
                        'remark' => 'Good use of multiple reliable sources'
                    ],
                    [
                        'criterion' => 'Content Accuracy',
                        'score' => '9/10',
                        'remark' => 'Information is accurate and well-researched'
                    ],
                    [
                        'criterion' => 'Organization',
                        'score' => '8/10',
                        'remark' => 'Clear structure with logical flow'
                    ],
                    [
                        'criterion' => 'Visual Elements',
                        'score' => '7/10',
                        'remark' => 'Could use more diagrams or illustrations'
                    ],
                    [
                        'criterion' => 'Citations',
                        'score' => '8/10',
                        'remark' => 'Properly cited most sources'
                    ]
                ]
            ]
        ],
        'rubric_stats' => [
            'total' => 4,
            'average_score' => 87.75,
            'criteria_count' => 18
        ]
    ];
}

/**
 * Apply mock data to template context if real data is not available
 * 
 * @param array $templatecontext Current template context
 * @param bool $use_mock Whether to use mock data
 * @return array Updated template context with mock data
 */
function apply_mock_data_if_needed(&$templatecontext, $use_mock = false) {
    global $CFG;
    
    // Enable mock data in development or if requested
    $enable_mock = $use_mock || (isset($CFG->debugdisplay) && $CFG->debugdisplay);
    
    // Add mock competencies if none exist
    if ($enable_mock && empty($templatecontext['competencies_data'])) {
        $mock_comp = get_mock_competency_data();
        $templatecontext['competencies_data'] = $mock_comp['competencies_data'];
        $templatecontext['has_competencies'] = true;
        $templatecontext['competency_stats'] = $mock_comp['competency_stats'];
        error_log("Elementary MyReports: Using MOCK competency data for testing");
    }
    
    // Add mock rubrics if none exist
    if ($enable_mock && empty($templatecontext['rubric_assessments'])) {
        $mock_rubric = get_mock_rubric_data();
        $templatecontext['rubric_assessments'] = $mock_rubric['rubric_assessments'];
        $templatecontext['has_rubric_assessments'] = true;
        $templatecontext['rubric_stats'] = $mock_rubric['rubric_stats'];
        error_log("Elementary MyReports: Using MOCK rubric data for testing");
    }
    
    return $templatecontext;
}

