<?php

/** Fee rules (automatic late fines switch), fines / fee reductions by their own rights, and the free-text "Reference" (who recommended it). */
return [
    // --- Fee rules screen -----------------------------------------------------
    'rules_title' => 'Fee rules',
    'rules_sub' => 'School-wide switches that change how fees are worked out.',
    'nav_fee_rules' => 'Fee rules',
    'late_fines_section' => 'Late fines',
    'late_fines_section_hint' => 'Whether a student is fined automatically for paying after the due date.',
    'auto_late_fine' => 'Automatic late fines',
    'auto_late_fine_hint' => 'ON: an unpaid fee past its due date is fined automatically, using the late-fine setting saved on each fee. OFF (recommended): nobody is fined automatically; a person imposes a fine on a specific student under Student fines.',
    'auto_late_fine_state_on' => 'Automatic late fines are ON: overdue fees are fined by the late-fine setting on each fee.',
    'auto_late_fine_state_off' => 'Automatic late fines are OFF: no student is fined automatically. Fines are imposed on specific students under Student fines.',
    'stored_fines_note' => 'Fee structures with a late fine saved: :n. They are kept as they are and only charged while this switch is ON. Fines already collected are never changed.',
    'go_to_student_fines' => 'Go to Student fines',
    'rules_saved' => 'Fee rules saved.',
    'master_fine_off_note' => 'Automatic late fines are switched off, so there is no late-fine setting on a fee. To turn it on, go to',

    // --- Reference (who recommended it) ------------------------------------------
    'reference_name' => 'Reference (recommended by)',
    'reference_hint' => 'Optional. The name of the person who recommended it, up to 150 characters.',
    'reference_short' => 'Reference',
    'waive_reference_name' => 'Reference for the waiver (recommended by)',
    'waived_by' => 'Waived by',
    'applied_by' => 'Applied by',

    // --- reducing a student's fee ------------------------------------------------
    'reduce_fee' => 'Reduce fee',

    // --- money guard on fines ------------------------------------------------------
    'fine_collected_needs_collect' => 'A fine that has already been collected is part of the books. Only someone who may collect fees can delete or restore it.',
    'fine_collected_skipped' => ':n already-collected fine(s) were left alone: only someone who may collect fees can delete or restore those.',
];
