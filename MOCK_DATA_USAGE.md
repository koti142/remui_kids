# Mock Competency & Rubric Data - Usage Guide

## Overview
This file explains how to use the mock data system for testing competencies and rubric assessments when they are not enabled in your Moodle/IOMAD installation.

## Files Involved

### 1. `mock_competency_data.php`
Contains sample data for:
- **Competencies**: 8 sample learning competencies across different subjects
- **Rubric Assessments**: 4 detailed rubric evaluations with criteria

### 2. `elementary_myreports.php`
Integrates mock data automatically when real data is not available.

## How to Enable/Disable Mock Data

### **Enable Mock Data** (For Testing)

Open `elementary_myreports.php` and find line ~1296:

```php
$use_mock_data = true; // Change to false in production
```

**Set to `true`** to enable mock data for testing.

### **Disable Mock Data** (For Production)

```php
$use_mock_data = false; // Production mode - use only real data
```

**Set to `false`** to show only real Moodle data.

## Mock Data Included

### **Competencies (8 Sample Items)**

1. **Reading Comprehension** - Proficient ✓
   - Framework: Elementary Learning Framework
   - Grade: 4/4
   - Course: English Language Arts

2. **Mathematical Problem Solving** - Proficient ✓
   - Framework: Elementary Learning Framework
   - Grade: 3/4
   - Course: Mathematics Grade 3

3. **Scientific Inquiry** - In Progress
   - Framework: Elementary Learning Framework
   - Grade: 2/4
   - Course: Science Basics

4. **Creative Writing** - Proficient ✓
   - Framework: Elementary Learning Framework
   - Grade: 4/4
   - Course: English Language Arts

5. **Digital Literacy** - In Progress
   - Framework: Technology Framework
   - Grade: 3/4
   - Course: Computer Skills

6. **Collaboration Skills** - Proficient ✓
   - Framework: Social-Emotional Learning
   - Grade: 4/4
   - Course: Social Studies

7. **Number Sense** - Proficient ✓
   - Framework: Elementary Learning Framework
   - Grade: 4/4
   - Course: Mathematics Grade 3

8. **Critical Thinking** - In Progress
   - Framework: Elementary Learning Framework
   - Grade: 2/4
   - Course: Science Basics

**Statistics:**
- Total: 8 competencies
- Proficient: 5 (62.5%)
- In Progress: 3 (37.5%)
- Not Rated: 0

---

### **Rubric Assessments (4 Sample Items)**

#### **1. Creative Writing Project** - 95% (38/40)
**Course:** English Language Arts  
**Criteria:**
- Story Structure: 10/10 - Excellent organization
- Character Development: 9/10 - Good descriptions
- Grammar and Spelling: 10/10 - Perfect usage
- Creativity and Originality: 9/10 - Very creative

#### **2. Science Fair Project** - 86% (43/50)
**Course:** Science Basics  
**Criteria:**
- Scientific Method: 9/10 - Clear hypothesis
- Data Collection: 8/10 - Good recording
- Analysis: 9/10 - Strong evidence-based conclusion
- Presentation: 9/10 - Excellent visual display
- Understanding: 8/10 - Good grasp of concepts

#### **3. Math Problem Set** - 90% (36/40)
**Course:** Mathematics Grade 3  
**Criteria:**
- Problem Understanding: 10/10 - Clear comprehension
- Solution Strategy: 9/10 - Appropriate methods
- Calculation Accuracy: 8/10 - Minor errors
- Work Shown: 9/10 - Detailed steps

#### **4. Social Studies Report** - 80% (40/50)
**Course:** Social Studies  
**Criteria:**
- Research Quality: 8/10 - Multiple sources
- Content Accuracy: 9/10 - Well-researched
- Organization: 8/10 - Logical flow
- Visual Elements: 7/10 - Could use more
- Citations: 8/10 - Properly cited

**Statistics:**
- Total: 4 rubric assessments
- Average Score: 87.75%
- Total Criteria: 18 evaluation points

---

## When Mock Data is Used

Mock data **automatically applies** when:

1. **No competency data** exists in `{competency_usercomp}` table
2. **No rubric data** exists in `{grading_definitions}` table
3. **Debug mode** is enabled (`$CFG->debugdisplay = true`)
4. **Manual override** set to `$use_mock_data = true`

## What You'll See

### **Competencies Tab:**
- 4 colorful summary cards (Green, Blue, Purple, Orange)
- Detailed table with 8 competencies
- Status badges (Proficient, In Progress, Not Rated)
- Framework names and assessment dates

### **Rubric Assessments Tab:**
- 3 purple summary cards
- 4 expandable assessment cards
- Detailed criteria breakdown with scores
- Teacher remarks/feedback for each criterion

## Customizing Mock Data

### **Add More Competencies:**

Edit `mock_competency_data.php` and add to the `competencies_data` array:

```php
[
    'name' => 'Your Competency Name',
    'description' => 'Description of the skill',
    'course' => 'Course Name',
    'framework' => 'Framework Name',
    'proficiency' => 'Proficient ✓', // or 'In Progress'
    'proficiency_class' => 'proficient', // or 'in-progress'
    'grade' => '4',
    'scale' => 'Proficiency Scale (1-4)',
    'date' => date('d F Y')
]
```

### **Add More Rubrics:**

Add to the `rubric_assessments` array:

```php
[
    'item_name' => 'Your Assignment Name',
    'course' => 'Course Name',
    'rubric_name' => 'Rubric Type',
    'score' => 45,
    'max_score' => 50,
    'percentage' => 90,
    'criteria_count' => 5,
    'criteria' => [
        [
            'criterion' => 'Criterion Name',
            'score' => '9/10',
            'remark' => 'Feedback comment'
        ]
        // Add more criteria...
    ]
]
```

## Testing Workflow

### **Step 1: Enable Mock Data**
Set `$use_mock_data = true` in `elementary_myreports.php`

### **Step 2: Access Page**
Navigate to: `/theme/remui_kids/elementary_myreports.php`

### **Step 3: Verify Display**
- Click **"Competencies"** tab
- Click **"Rubric Assessments"** tab
- Verify all data displays correctly

### **Step 4: Switch to Real Data**
Once your Moodle has real competencies and rubrics:
- Set `$use_mock_data = false`
- Real data will automatically display

## Troubleshooting

### **Mock Data Not Showing:**
1. Check `$use_mock_data = true` is set
2. Clear Moodle cache: Site Admin → Development → Purge all caches
3. Check error logs for "Using MOCK competency data" message

### **Real Data Not Showing:**
1. Verify competencies are enabled: Site Admin → Competencies
2. Ensure rubrics are created in your assignments
3. Check that you have competency frameworks set up
4. Set `$use_mock_data = false`

## Production Deployment

**Before going live:**

```php
// In elementary_myreports.php, change:
$use_mock_data = false; // Production - real data only
```

This ensures only real student data is displayed in production.

## Benefits of Mock Data

✅ **Testing UI**: Test the interface design without setting up competencies  
✅ **Demonstrations**: Show clients/administrators what the page looks like  
✅ **Development**: Develop and style without real database data  
✅ **Training**: Train teachers on what competency reports look like  
✅ **Quality Assurance**: Verify all visual elements work correctly  

## Technical Details

### **Data Structure Compatibility**
Mock data matches the exact structure of real Moodle data:
- Same field names
- Same data types
- Same nested array structure
- Compatible with Mustache templates

### **Function Reference**

**`get_mock_competency_data()`**  
Returns: Array with competencies_data and competency_stats

**`get_mock_rubric_data()`**  
Returns: Array with rubric_assessments and rubric_stats

**`apply_mock_data_if_needed(&$templatecontext, $use_mock)`**  
Applies mock data to template context if needed

---

## Support

For issues or questions:
1. Check Moodle error logs
2. Verify mock_competency_data.php is included
3. Ensure $use_mock_data flag is set correctly
4. Clear Moodle caches
5. Check browser console for JavaScript errors

---

**Created:** October 2025  
**Version:** 1.0  
**Compatible with:** Moodle 3.11+, IOMAD 3.11+



