# 🔍 Debug Child Selection - Troubleshooting Guide

## 🚨 **ISSUE: Child selected but data not showing**

### **SOLUTION: Use Debug Mode**

```
http://localhost/social/iomad/my/?debug=1
```

---

## 📊 **WHAT YOU'LL SEE IN DEBUG MODE:**

### **🟡 Yellow Box (Top):**
```
DEBUG: Child Selection
- Selected Child ID: [value]
- Type: [integer/string]
- URL Parameter: [value]
- Session Value: [value]
- Is Specific Child Selected?: YES or NO
```

### **🔵 Blue Box (Data Filtering):**
```
DEBUG: Data Filtering
- Total Children Records: X
- Filtered Stats Children: X
- Total Quiz Attempts: X
- Total Enrolled Courses: X
```

### **🟣 Purple Box (Course Filtering):**
```
🔍 DETAILED COMPARISON:
- selected_child_id = [value] (type: [type])
- Is filtering? YES or NO
- Available children IDs: X, Y, Z
```

### **🔴 PINK Box (Section Visibility) - NEW!**
```
🔍 DEBUG: Section Visibility Check
- selected_child_id: [value] (type: [type])
- Is NOT 'all'? YES or NO
- Is NOT 0? YES or NO
- Is truthy? YES or NO
- SHOULD SHOW SECTIONS? ✅ YES or ❌ NO
- Stats Children Count: X
- Total Results: X
- Total Courses: X
```

---

## 🎯 **DIAGNOSIS STEPS:**

### **Step 1: Check Selection**
1. Enable debug: `?debug=1`
2. Select a child
3. Look at **PINK BOX**

**If it says:** `SHOULD SHOW SECTIONS? ❌ NO`
**Problem:** Child not being recognized as selected

**If it says:** `SHOULD SHOW SECTIONS? ✅ YES`
**Problem:** Data not being fetched

---

### **Step 2: Check Child ID Type**

**Look at PINK BOX:**
```
selected_child_id: 3 (type: integer)
```

**GOOD:**
- Value: 3, 4, 5, etc. (any number)
- Type: integer

**BAD:**
- Value: 'all' or 0
- Type: string (when expecting integer)

---

### **Step 3: Check Filtering Status**

**Look at BLUE BOX:**
```
Filtered Stats Children: 1
```

**GOOD:** Should be 1 when child selected
**BAD:** Should be 0 or >1

---

### **Step 4: Check Data Counts**

**Look at PINK BOX:**
```
Total Results: 5
Total Courses: 3
```

**GOOD:** Numbers > 0 (child has data)
**BAD:** All zeros (child has no courses/activities)

---

## 🔧 **COMMON ISSUES & FIXES:**

### **Issue 1: SHOULD SHOW SECTIONS? ❌ NO**

**Possible Causes:**
```
a) selected_child_id = 0
   → Child selection didn't save
   
b) selected_child_id = 'all'
   → Wrong value in session
   
c) selected_child_id = null/empty
   → Session not working
```

**Fix:**
1. Clear browser cookies
2. Try selecting child again
3. Check URL shows `?child=3` (with actual number)

---

### **Issue 2: SHOULD SHOW SECTIONS? ✅ YES but No Data**

**Possible Causes:**
```
a) Total Courses: 0
   → Child not enrolled in courses
   
b) Stats Children Count: 0
   → Child not in children_records
   
c) Total Results: 0
   → Child hasn't taken quizzes
```

**Fix:**
1. Enroll child in courses in Moodle
2. Verify child has activities
3. Check child is linked to parent

---

### **Issue 3: Type Mismatch**

**If PINK BOX shows:**
```
selected_child_id: '3' (type: string)
```

**Problem:** Should be integer, not string

**Fix:** Already handled in code, but if persists:
1. Clear session
2. Try different child

---

## 📋 **TESTING CHECKLIST:**

### **Test 1: Empty State**
- [ ] Go to dashboard (no ?child parameter)
- [ ] See circle cards
- [ ] See orange "No Child Selected" indicator
- [ ] See empty state message
- [ ] NO data sections visible

### **Test 2: With Debug**
- [ ] Go to: `?debug=1`
- [ ] Check PINK BOX appears
- [ ] Note: `SHOULD SHOW SECTIONS? ❌ NO`
- [ ] All boxes show appropriate values

### **Test 3: Select Child**
- [ ] Click a child card (e.g., Alice)
- [ ] Loading animation shows
- [ ] Page reloads with `?child=3` in URL
- [ ] PINK BOX now says: `SHOULD SHOW SECTIONS? ✅ YES`
- [ ] Blue border on Alice's card
- [ ] ALL data sections appear

### **Test 4: Verify Data**
- [ ] Stats cards show numbers
- [ ] Courses section appears
- [ ] Activities section appears
- [ ] Exams section appears

---

## 🆘 **STILL NOT WORKING?**

### **Share These Debug Values:**

From PINK BOX:
1. `selected_child_id` = ?
2. Type = ?
3. `Is NOT 'all'?` = ?
4. `Is NOT 0?` = ?
5. `Is truthy?` = ?
6. `SHOULD SHOW SECTIONS?` = ?

From BLUE BOX:
7. `Filtered Stats Children` = ?
8. `Total Courses` = ?

From PURPLE BOX:
9. `Is filtering?` = ?
10. `Available children IDs` = ?

From Browser:
11. What's in the URL bar after selecting child?
12. Any JavaScript errors in console (F12)?

---

## 💡 **QUICK FIXES:**

### **Fix 1: Force Child Selection**
Add to URL manually:
```
http://localhost/social/iomad/my/?child=3&debug=1
```
(Replace 3 with actual child ID from database)

### **Fix 2: Clear Session**
```php
// Add this temporarily at top of parent_dashboard.php:
unset($SESSION->parent_selected_child);
```

### **Fix 3: Check Child Has Data**
1. Log into Moodle as admin
2. Check child user is enrolled in courses
3. Verify courses have activities
4. Check child has submissions/grades

---

## 🎯 **EXPECTED DEBUG OUTPUT (When Working):**

**When NO child selected:**
```
🔴 PINK BOX:
selected_child_id: 0 (type: integer)
Is NOT 'all'? YES
Is NOT 0? NO
Is truthy? NO
SHOULD SHOW SECTIONS? ❌ NO
```

**When child ID 3 selected:**
```
🔴 PINK BOX:
selected_child_id: 3 (type: integer)
Is NOT 'all'? YES
Is NOT 0? YES
Is truthy? YES
SHOULD SHOW SECTIONS? ✅ YES
Stats Children Count: 1
Total Courses: 2
```

---

## 🧪 **TEST WITH DEBUG NOW:**

```
http://localhost/social/iomad/my/?debug=1
```

**Tell me what the PINK BOX shows!** 🔴







