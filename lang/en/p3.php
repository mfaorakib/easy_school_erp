<?php

/** Bulk printing: fee receipts and payslips (ticked rows, or everything matching the list's filters). */
return [
    // shared
    'layout' => 'Layout',
    'layout_1' => 'One per page',
    'layout_2' => 'Two per A4 page',
    'print' => 'Print',
    'download_pdf' => 'Download PDF',
    'back' => 'Back',
    'printed_on' => 'Printed on :date',

    // fee receipts
    'receipts_title' => 'Fee receipts',
    'print_receipts' => 'Print receipts',
    'print_all_matching' => 'Print all matching (:n)',
    'print_cap_hint' => 'Everything that matches the current filters, up to :cap at a time.',
    'receipts_count' => 'Receipts: :n',
    'voided_skipped' => ':n voided receipts were left out.',
    'unavailable_skipped' => ':n selected receipts could not be found and were left out.',
    'capped_note' => 'Showing the first :cap of :total. Narrow the filters to print the rest.',
    'no_receipts' => 'There are no receipts to print for this selection.',
    'student_receipts' => 'Print all receipts',

    // payslips
    'payslips_title' => 'Payslips',
    'print_payslips' => 'Print payslips',
    'payslips_count' => 'Payslips: :n',
    'payslips_capped_note' => 'Showing the first :cap of :total. Narrow the filters to print the rest.',
    'no_payslips' => 'There are no payslips to print for this selection.',
    'trashed_skipped' => ':n deleted payslips were left out.',
    'payslips_unavailable_skipped' => ':n selected payslips could not be found and were left out.',
    'staff_no' => 'Staff no.',
    'designation' => 'Designation',
    'department' => 'Department',
    'employee_signature' => 'Employee signature',
    'authorized_signature' => 'Authorized signature',

    // Print Center tiles
    'hub_receipts_title' => 'Bulk fee receipts',
    'hub_receipts_desc' => 'Print many receipts at once: tick them on the Receipts list, or print everything that matches a filter.',
    'hub_payslips_title' => 'Bulk payslips',
    'hub_payslips_desc' => 'Print the payslips of a whole month, one per page or two per A4 page.',
];
