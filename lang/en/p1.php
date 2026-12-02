<?php

/** Printing: exam admit cards, seat-plan sheets and the shared print-page strings. */
return [
    // ---- admit cards: picker
    'admit_cards' => 'Admit Cards',
    'admit_cards_hint' => 'Pick an exam, then a class and section. Tick the students, or print the whole section.',
    'pc_admit_card' => 'Exam admit cards: routine, room and seat, two to a page.',
    'admit_two_per_page' => '2 cards per page',
    'admit_one_per_page' => '1 card per page',
    'admit_picker_no_schedule' => 'No exam schedule has been set for this class and section in the chosen exam. Add it under Exam Schedule before printing admit cards.',
    'admit_picker_ready' => 'Papers scheduled for this class: :count.',
    'admit_picker_seat_yes' => 'A seat plan exists, so each card will show the room and seat.',
    'admit_picker_seat_no' => 'No seat plan has been generated for this exam yet, so the cards will print without a seat.',

    // ---- admit cards: messages
    'admit_exam_missing' => 'This exam was not found in the current academic year.',
    'admit_no_schedule' => 'No exam schedule has been set for :class in ":exam". Add its subjects and dates under Exam Schedule first.',
    'admit_nobody' => 'There is no student with a current class to print an admit card for.',

    // ---- admit card (the printed card)
    'admit_card' => 'Admit Card',
    'session' => 'Session',
    'class_section' => 'Class / Section',
    'father_guardian' => 'Father / Guardian',
    'exam_seat' => 'Exam seat',
    'instructions' => 'Instructions',
    'instruction_1' => 'Bring this admit card to every paper. You will not be allowed into the hall without it.',
    'instruction_2' => 'Be seated in the exam hall at least 15 minutes before the paper starts.',
    'instruction_3' => 'Mobile phones, smart watches and other electronic devices are not allowed in the hall.',
    'instruction_4' => 'Bring your own pens, pencils and instruments; borrowing during the paper is not allowed.',

    // ---- weekdays, indexed like Carbon::dayOfWeek (0 = Sunday)
    'day_0' => 'Sunday',
    'day_1' => 'Monday',
    'day_2' => 'Tuesday',
    'day_3' => 'Wednesday',
    'day_4' => 'Thursday',
    'day_5' => 'Friday',
    'day_6' => 'Saturday',

    // ---- seat plan sheet
    'roll_no' => 'Roll No',
    'student_name' => 'Student Name',
    'no_seats_assigned' => 'No seats assigned.',
];
