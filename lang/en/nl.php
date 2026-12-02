<?php

/**
 * Menu link labels that must differ from the page's own name so no two sidebar links read the same.
 *
 * Only the sidebar / "More" page / search use these; each page keeps its own title. The old wording stays
 * searchable (SidebarNav folds every locale's `ui.<slug>` text into the link's search keywords).
 */
return [
    'leave_applications' => 'Leave Applications',
    'online_exams' => 'Online Exams',
    'online_results' => 'Online Results',
    'qb_settings' => 'Question Paper Settings',
    'biometric_settings' => 'Biometric Settings',
    'payroll_summary' => 'Payroll Summary',
    'accounts_summary' => 'Accounts Summary',
    'homework_overview' => 'Homework Overview',
    'messages_inbox' => 'Website Messages',

    // Print Center: the printable copy of a page that also exists as a screen elsewhere in the menu.
    'print_tabulation' => 'Tabulation Sheet (Print)',
    'print_seat_plan' => 'Seat Plan (Print)',
    'print_student_list' => 'Student List (Print)',
    'print_class_routine' => 'Class Routine (Print)',
    'print_teacher_routine' => 'Teacher Routine (Print)',
];
