<?php

namespace Modules\Documents\Support;

/**
 * The certificates and letters a school expects to find ready on day one.
 *
 * ONE definition, used twice: DocumentsDatabaseSeeder (fresh installs) and the
 * additive data migration that adds the missing ones to a database that already
 * exists. Both insert by NAME and never touch a template that is already there
 * (edited, trashed or not), so a school's own wording is never overwritten.
 *
 * Every body carries {{serial_no}}; the numbered documents (TC, experience letter,
 * appointment letter) additionally carry the permanent {{document_no}}.
 *
 * Wording notes
 *  - {{parentage}} / {{he_she}} / {{his_her}} / {{him_her}} / {{son_daughter}} are
 *    resolved by DocumentService and degrade neutrally (blank / "he/she") when the
 *    parent or gender is not recorded, so no sentence is left with a gap in it.
 *  - {{class}} already names the class ("Class 5"), so the text never says "Class
 *    {{class}}" (which printed "Class Class 5").
 *  - Letters are wrapped in <div class="letter"> (left-aligned, like a real letter);
 *    certificates stay centred around the holder's name.
 */
final class DefaultTemplates
{
    /** @return list<array<string,mixed>> every default certificate template, name included */
    public static function all(): array
    {
        return array_merge(self::existing(), self::added());
    }

    /** The six that shipped first (the four certificates here; the two ID cards stay in the seeder). */
    public static function existing(): array
    {
        return [
            [
                'name' => 'Character Certificate',
                'holder_type' => 'student',
                'heading' => 'Certificate of Character',
                'orientation' => 'landscape',
                'signature_left_label' => 'Class Teacher',
                'signature_right_label' => 'Principal',
                'body' => self::ref()
                    .'This is to certify that <span class="holder">{{name}}</span>{{parentage}} '
                    .'bearing Roll No. {{roll}} of {{class}} ({{section}}), was a student of {{school_name}} '
                    .'during the session {{session}} and, to the best of our knowledge, bears a good moral character.'
                    .'<br><br>We wish {{him_her}} every success in life.',
            ],
            [
                'name' => 'Transfer Certificate',
                'holder_type' => 'student',
                'document_prefix' => 'TC',
                'heading' => 'Transfer Certificate',
                'orientation' => 'landscape',
                'signature_left_label' => 'Class Teacher',
                'signature_right_label' => 'Principal',
                'body' => self::ref(true)
                    .'This is to certify that <span class="holder">{{name}}</span>{{parentage}} '
                    .'bearing Admission No. {{admission_no}} and Roll No. {{roll}} of {{class}} ({{section}}), '
                    .'was a bona fide student of {{school_name}} during the session {{session}}.'
                    .'<br><br>This Transfer Certificate is issued at the request of the guardian.',
            ],
            [
                'name' => 'Experience Certificate',
                'holder_type' => 'staff',
                'document_prefix' => 'EXP',
                'heading' => 'Certificate of Experience',
                'orientation' => 'landscape',
                'signature_left_label' => 'HR / Admin',
                'signature_right_label' => 'Principal',
                'body' => self::ref(true)
                    .'This is to certify that <span class="holder">{{name}}</span> '
                    .'(Staff ID: {{staff_no}}) served {{school_name}} as {{designation}} '
                    .'from {{joining_date}} to {{leaving_date}}, a period of {{duration}}.'
                    .'<br><br>During this time, we found {{him_her}} sincere, hardworking, and dedicated to {{his_her}} duties. '
                    .'We wish {{him_her}} success in all future endeavors.',
            ],
            [
                'name' => 'Appointment Letter',
                'holder_type' => 'staff',
                'document_prefix' => 'APT',
                'heading' => 'Letter of Appointment',
                'orientation' => 'portrait',
                'signature_left_label' => 'HR / Admin',
                'signature_right_label' => 'Principal',
                'body' => self::ref(true)
                    .'<div class="letter">Dear <strong>{{name}}</strong>,<br><br>'
                    .'We are pleased to appoint you as <strong>{{designation}}</strong> at {{school_name}}, '
                    .'effective from <strong>{{joining_date}}</strong>. Your Staff ID is {{staff_no}}.'
                    .'<br><br>We look forward to a successful association and wish you the very best in your new role.</div>',
            ],
        ];
    }

    /** The thirteen added later - the ones the additive data migration inserts when they are missing. */
    public static function added(): array
    {
        $studentCert = ['holder_type' => 'student', 'orientation' => 'landscape', 'signature_left_label' => 'Class Teacher', 'signature_right_label' => 'Principal'];
        $staffLetter = ['holder_type' => 'staff', 'orientation' => 'portrait', 'border_style' => 'simple', 'signature_left_label' => 'HR / Admin', 'signature_right_label' => 'Principal'];

        return [
            // ---------------------------------------------------------- students
            [
                'name' => 'Testimonial',
                'heading' => 'Testimonial',
                'holder_type' => 'student', 'orientation' => 'portrait', 'signature_left_label' => 'Class Teacher', 'signature_right_label' => 'Principal',
                'body' => self::ref()
                    .'This is to certify that <span class="holder">{{name}}</span>{{parentage}} '
                    .'bearing Admission No. {{admission_no}} and Roll No. {{roll}}, was a student of {{school_name}} '
                    .'in {{class}} (Section {{section}}) during the session {{session}}.'
                    .'<br><br>To the best of my knowledge, {{he_she}} bears a good moral character and, during {{his_her}} stay '
                    .'at this institution, was not found involved in any activity subversive of discipline or of the State.'
                    .'<br><br>I wish {{him_her}} every success in life.',
            ],
            [
                'name' => 'Bonafide / Studentship Certificate',
                'heading' => 'Bonafide Certificate',
                'body' => self::ref()
                    .'This is to certify that <span class="holder">{{name}}</span>{{parentage}} '
                    .'is a bona fide student of {{school_name}}, studying in {{class}} (Section {{section}}) '
                    .'with Roll No. {{roll}} and Admission No. {{admission_no}} in the session {{session}}.'
                    .'<br><br>As per the records of the school, {{he_she}} is a regular student of this institution and bears a good moral character.'
                    .'<br><br>This certificate is issued at the request of the guardian for whatever purpose it may serve, '
                    .'without any responsibility on the part of the school.',
            ] + $studentCert,
            [
                'name' => 'Date of Birth Certificate',
                'heading' => 'Date of Birth Certificate',
                'body' => self::ref()
                    .'This is to certify that <span class="holder">{{name}}</span>{{parentage}} '
                    .'bearing Admission No. {{admission_no}}, is a student of {{school_name}}, studying in {{class}} (Section {{section}}).'
                    .'<br><br>According to the admission register of this institution, {{his_her}} date of birth is recorded as'
                    .'<br><strong>{{dob}}</strong><br>{{dob_words}}'
                    .'<br><br>This certificate is issued on the basis of the school records and the documents submitted at the time of admission.',
            ] + $studentCert,
            [
                'name' => 'Study Certificate',
                'heading' => 'Study Certificate',
                'body' => self::ref()
                    .'This is to certify that <span class="holder">{{name}}</span>{{parentage}} '
                    .'bearing Admission No. {{admission_no}}, has been studying at {{school_name}} since {{admission_date}} '
                    .'and is presently a regular student of {{class}} (Section {{section}}), Roll No. {{roll}}, in the session {{session}}.'
                    .'<br><br>During this period, {{his_her}} attendance, discipline and academic progress have been found satisfactory.',
            ] + $studentCert,
            [
                'name' => 'Merit / Achievement Certificate',
                'heading' => 'Certificate of Merit',
                'font_family' => 'elegant',
                'body' => self::ref()
                    .'This Certificate of Merit is proudly awarded to'
                    .'<span class="holder">{{name}}</span>'
                    .'of {{class}} (Section {{section}}), Roll No. {{roll}}, in recognition of outstanding academic achievement '
                    .'and commendable performance during the session {{session}}.'
                    .'<div class="result">{{result_summary}}</div>'
                    .'We congratulate {{him_her}} and wish {{him_her}} continued success in all future endeavours.',
            ] + $studentCert,
            [
                'name' => 'Participation Certificate',
                'heading' => 'Certificate of Participation',
                'body' => self::ref()
                    .'This is to certify that <span class="holder">{{name}}</span>'
                    .'of {{class}} (Section {{section}}), Roll No. {{roll}}, has actively participated in the programmes '
                    .'organised by {{school_name}} during the session {{session}}.'
                    .'<br><br>We appreciate {{his_her}} enthusiasm, discipline and team spirit, and wish {{him_her}} every success in the future.',
            ] + $studentCert,
            [
                'name' => 'Sports / Co-curricular Certificate',
                'heading' => 'Sports & Co-curricular Certificate',
                'signature_left_label' => 'Sports Teacher',
                'body' => self::ref()
                    .'This certificate is awarded to <span class="holder">{{name}}</span>'
                    .'of {{class}} (Section {{section}}), Roll No. {{roll}}, in recognition of outstanding participation '
                    .'and performance in the sports and co-curricular activities of {{school_name}} during the session {{session}}.'
                    .'<br><br>Through sportsmanship, dedication and team spirit, {{he_she}} has brought credit to the institution.',
            ] + $studentCert,
            [
                'name' => 'Appreciation Certificate',
                'heading' => 'Certificate of Appreciation',
                'font_family' => 'elegant',
                'body' => self::ref()
                    .'This Certificate of Appreciation is presented to <span class="holder">{{name}}</span>'
                    .'of {{class}} (Section {{section}}), Roll No. {{roll}}, in sincere appreciation of {{his_her}} dedication, '
                    .'good conduct and valuable contribution to the life of {{school_name}} during the session {{session}}.'
                    .'<br><br>Thank you, and keep up the good work.',
            ] + $studentCert,

            // ------------------------------------------------------------- staff
            [
                'name' => 'Joining Letter',
                'heading' => 'Joining Letter',
                'body' => self::ref()
                    .'<div class="letter">Dear <strong>{{name}}</strong>,<br><br>'
                    .'We are pleased to acknowledge that you have joined {{school_name}} as <strong>{{designation}}</strong> '
                    .'on <strong>{{joining_date}}</strong>, in accordance with the terms of your letter of appointment.'
                    .self::particulars(['Staff ID' => 'staff_no', 'Designation' => 'designation', 'Department' => 'department', 'Date of joining' => 'joining_date'])
                    .'You are requested to carry out the duties assigned to you with sincerity and diligence, and to abide by the rules '
                    .'and regulations of the institution as amended from time to time.'
                    .'<br><br>We welcome you and wish you a long and successful association with us.</div>',
            ] + $staffLetter,
            [
                'name' => 'Relieving / Release Letter',
                'heading' => 'Relieving Letter',
                'body' => self::ref()
                    .'<div class="letter">Dear <strong>{{name}}</strong>,<br><br>'
                    .'With reference to your request for release, this is to confirm that you have been relieved from the post of '
                    .'<strong>{{designation}}</strong> at {{school_name}} with effect from the close of working hours on <strong>{{leaving_date}}</strong>.'
                    .self::particulars(['Staff ID' => 'staff_no', 'Designation' => 'designation', 'Date of joining' => 'joining_date', 'Date of relieving' => 'leaving_date', 'Period of service' => 'duration'])
                    .'We thank you for the services rendered to the institution and wish you every success in your future career.</div>',
            ] + $staffLetter,
            [
                'name' => 'Salary Certificate',
                'heading' => 'Salary Certificate',
                'signature_left_label' => 'Accountant',
                'body' => self::ref()
                    .'<div class="letter"><strong>TO WHOM IT MAY CONCERN</strong><br><br>'
                    .'This is to certify that <strong>{{name}}</strong> (Staff ID: {{staff_no}}) is employed at {{school_name}} '
                    .'as <strong>{{designation}}</strong> and has been serving the institution since {{joining_date}}.'
                    .self::particulars(['Designation' => 'designation', 'Department' => 'department', 'Date of joining' => 'joining_date', 'Monthly basic salary' => 'salary'])
                    .'This certificate is issued at the request of the employee for whatever lawful purpose it may serve, '
                    .'without any liability on the part of the institution.</div>',
            ] + $staffLetter,
            [
                'name' => 'Warning Letter',
                'heading' => 'Warning Letter',
                'body' => self::ref()
                    .'<div class="letter">To,<br><strong>{{name}}</strong><br>{{designation}} (Staff ID: {{staff_no}})<br><br>'
                    .'<strong>Subject: Official warning regarding conduct and discipline</strong><br><br>'
                    .'Dear {{name}},<br><br>'
                    .'It has come to the notice of the management of {{school_name}} that your recent conduct and the performance of your duties '
                    .'as {{designation}} have fallen short of the standard expected of a member of our staff.'
                    .'<br><br>Nature of the lapse: ______________________________________________'
                    .'<br><br>You are hereby warned to improve your conduct and performance with immediate effect, and to submit a written '
                    .'explanation to the Principal within three (3) working days of receiving this letter. Any further lapse may lead to '
                    .'disciplinary action in accordance with the service rules of the institution.'
                    .'<br><br>A copy of this letter will be placed in your personal file.</div>',
            ] + $staffLetter,
            [
                'name' => 'Promotion Letter',
                'heading' => 'Letter of Promotion',
                'body' => self::ref()
                    .'<div class="letter">Dear <strong>{{name}}</strong>,<br><br>'
                    .'In recognition of your sincere service, dedication and good performance, the management of {{school_name}} is pleased to '
                    .'promote you to the post of <strong>{{designation}}</strong> with effect from the date of this letter.'
                    .self::particulars(['Staff ID' => 'staff_no', 'Designation' => 'designation', 'Department' => 'department', 'Date of joining' => 'joining_date'])
                    .'All other terms and conditions of your service remain unchanged unless intimated otherwise in writing.'
                    .'<br><br>We congratulate you on this well-deserved promotion and trust that you will continue to serve the institution '
                    .'with the same commitment.</div>',
            ] + $staffLetter,
        ];
    }

    /**
     * The exact bodies the first release seeded for the four older certificates.
     * The data migration upgrades a stored template ONLY while its body is still
     * byte-for-byte one of these, i.e. the school never edited it.
     *
     * @return array<string,string> template name => original body
     */
    public static function legacyBodies(): array
    {
        return [
            'Character Certificate' => 'This is to certify that <span class="holder">{{name}}</span>, '
                .'Roll No. {{roll}} of Class {{class}} ({{section}}), a student of {{school_name}} '
                .'during the session {{session}}, bears a good moral character to the best of our knowledge.'
                .'<br><br>We wish every success in life.',
            'Transfer Certificate' => 'TC No: <strong>{{document_no}}</strong><br><br>'
                .'This is to certify that <span class="holder">{{name}}</span>, '
                .'Admission No. {{admission_no}}, Roll No. {{roll}} of Class {{class}} ({{section}}), '
                .'was a bona fide student of {{school_name}} during the session {{session}}.'
                .'<br><br>This Transfer Certificate is issued on {{date}} at the request of the guardian.',
            'Experience Certificate' => 'Ref No: <strong>{{document_no}}</strong><br><br>'
                .'This is to certify that <span class="holder">{{name}}</span> '
                .'(Staff ID: {{staff_no}}) served {{school_name}} as {{designation}} '
                .'from {{joining_date}} to {{leaving_date}}, a period of {{duration}}.'
                .'<br><br>During this time, we found them sincere, hardworking, and dedicated to their duties. '
                .'We wish them success in all future endeavors.',
            'Appointment Letter' => 'Ref No: <strong>{{document_no}}</strong><br><br>'
                .'Dear <span class="holder">{{name}}</span>,<br><br>'
                .'We are pleased to appoint you as <strong>{{designation}}</strong> at {{school_name}}, '
                .'effective from <strong>{{joining_date}}</strong>. Your Staff ID is {{staff_no}}.'
                .'<br><br>We look forward to a successful association and wish you the very best in your new role.'
                .'<br><br>Date of Issue: {{date}}',
        ];
    }

    /** Serial number (and, for the numbered documents, the permanent document no) on the left, the date on the right. */
    private static function ref(bool $documentNo = false): string
    {
        return '<table class="docref"><tr><td>Serial No: <strong>{{serial_no}}</strong>'
            .($documentNo ? '<br>Ref No: <strong>{{document_no}}</strong>' : '')
            .'</td><td class="r">Date: {{date}}</td></tr></table>';
    }

    /**
     * A small label | value table for a letter. A blank value leaves an empty cell,
     * never a gap in a sentence.
     *
     * @param  array<string,string>  $rows  label => placeholder key
     */
    private static function particulars(array $rows): string
    {
        $html = '<table class="particulars">';
        foreach ($rows as $label => $key) {
            $html .= '<tr><td>'.$label.'</td><td><strong>{{'.$key.'}}</strong></td></tr>';
        }

        return $html.'</table>';
    }
}
