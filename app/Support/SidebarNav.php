<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Modules\Access\Enums\Role;
use Modules\Settings\Models\SidebarGroupAssignment;
use Modules\Settings\Models\SidebarSection;
use Modules\Settings\Services\SidebarPositionService;
use Modules\Settings\Services\SidebarVisibilityService;

/**
 * Builds the admin sidebar's structure: ~30 leaf sub-groups (each a real,
 * route()-driven list of links) grouped into 10 umbrella sections. Display
 * ORDER (which section/sub-group/link shows first) and per-Admin-role
 * VISIBILITY can both be customized via the Sidebar Manager (see
 * SidebarPositionService / SidebarVisibilityService) — but the actual links,
 * routes, and active-state detection below are always the same regardless of
 * order or visibility, so no customization here can ever break navigation.
 */
class SidebarNav
{
    /**
     * Icon per sub-group, keyed by group slug.
     *
     * A three-level sidebar needs each level to read as lighter than the one
     * above, so these are rendered small and muted rather than in the section
     * colours -- colour is what marks the top level, and repeating it here
     * would flatten the two into one. The third level (the links themselves)
     * deliberately has no icons: names like "Fee Types" and "Room Types" have
     * no distinct icon, and filling 169 rows with near-identical glyphs makes
     * the eye scan shapes instead of words.
     *
     * A group with no entry simply renders without an icon, which is also what
     * a group added later does until someone picks one.
     */
    private const GROUP_ICONS = [
        // Academic
        'academic' => 'fa-solid fa-chalkboard-user',
        'students' => 'fa-solid fa-user-graduate',
        'admission_applications' => 'fa-solid fa-file-signature',
        'timetable' => 'fa-solid fa-calendar-days',

        // Examinations
        'examination' => 'fa-solid fa-file-pen',
        'online_exam' => 'fa-solid fa-laptop-file',
        'question_bank' => 'fa-solid fa-file-circle-question',

        // Teaching
        'homework' => 'fa-solid fa-book',
        'lesson' => 'fa-solid fa-house-laptop',
        'download_center' => 'fa-solid fa-cloud-arrow-down',

        // Human resource
        'hr' => 'fa-solid fa-id-card-clip',
        'leave' => 'fa-solid fa-plane-departure',
        'payroll' => 'fa-solid fa-money-check-dollar',

        // Finance
        'fees' => 'fa-solid fa-money-bill-transfer',
        'accounting' => 'fa-solid fa-book-bookmark',
        'wallet' => 'fa-solid fa-wallet',
        'assets' => 'fa-solid fa-couch',
        'inventory' => 'fa-solid fa-boxes-stacked',

        // Student services
        'library' => 'fa-solid fa-book-open-reader',
        'transport' => 'fa-solid fa-bus',
        'dormitory' => 'fa-solid fa-bed',
        'behaviour' => 'fa-solid fa-face-smile',
        'alumni' => 'fa-solid fa-user-group',

        // Communication
        'communication' => 'fa-solid fa-newspaper',
        'chat' => 'fa-solid fa-comments',
        'front_office' => 'fa-solid fa-bell-concierge',

        // Documents, reports, website
        'documents' => 'fa-solid fa-id-card',
        'print_center' => 'fa-solid fa-print',
        'reports' => 'fa-solid fa-chart-bar',
        'builder' => 'fa-solid fa-globe',

        // System
        'settings' => 'fa-solid fa-sliders',
        'roles' => 'fa-solid fa-user-shield',
        'biometric' => 'fa-solid fa-fingerprint',
    ];

    /**
     * Links that are set up once and rarely touched again - master data, templates, designs, rules, settings.
     *
     * A group with a dozen links is hard to use when the three a clerk opens every day are mixed in with the
     * eight they open once a term, so each group lists its daily work first and tucks these under a collapsed
     * "Setup" heading (sidebar, and the phone "More" page). Keyed by link slug.
     *
     * A group is only split when it has BOTH kinds: a group that is all setup (Academic, Settings, Roles) or
     * all daily (Wallet, Reports) is left exactly as it was. And an admin who has arranged a group's links by
     * hand in the Sidebar Manager keeps their own order - it is never reshuffled underneath them.
     *
     * The slug is what is classified, not the label, so it survives a rename or a translation.
     */
    public const SETUP_LINKS = [
        // Students
        'student_categories', 'student_groups', 'document_types',
        // Admission
        'id_format',
        // Timetable
        'timetable_builder', 'periods', 'classrooms',
        // Examination / online exam / question bank
        'exam_types', 'grades', 'question_groups', 'qb_chapters', 'qb_paper_design', 'qb_settings',
        // HR / leave / payroll
        'designations', 'departments', 'leave_types', 'shifts', 'assign_shifts', 'salary_templates', 'extra_rates',
        // Fees
        'fee_masters', 'fee_assign', 'fee_groups', 'fee_types', 'fee_discounts', 'receipt_design', 'fee_rules',
        'fee_reminders', 'fee_carry_forward', 'stipend_programs',
        // Accounting / assets / inventory
        'account_heads', 'bank_accounts', 'asset_categories', 'asset_locations', 'suppliers', 'item_stores', 'item_categories',
        // Student services
        'book_categories', 'transport_routes', 'vehicles', 'rooms', 'dormitories', 'room_types', 'behaviour_types',
        // Office / content / communication
        'complaint_types', 'content_types', 'message_templates',
        // Documents / website / devices
        'id_card_templates', 'certificate_templates', 'menus', 'sliders', 'testimonials', 'site_settings',
        'biometric_devices', 'biometric_settings',
    ];

    /** Locales whose labels are folded into each link's search keywords. */
    private const SEARCH_LOCALES = ['en', 'bn', 'ar'];

    /**
     * Extra words a link should be found by, beyond its own labels.
     *
     * The translated label is one wording of a thing that staff call several
     * names: the menu says "উপস্থিতি" but people type "হাজিরা", it says
     * "বেতন" but they type "স্যালারি". Without these the search is only as
     * good as whichever synonym the translator happened to pick.
     *
     * Keyed by link slug. Keep these to words a school would actually type --
     * every entry widens what a query matches, so padding the list with loose
     * associations makes the results worse, not better.
     */
    private const SEARCH_SYNONYMS = [
        // Attendance -- "হাজিরা" is the everyday word; the labels say "উপস্থিতি".
        'student_attendance' => 'হাজিরা ছাত্র হাজিরা attendance roll call',
        'staff_attendance' => 'হাজিরা শিক্ষক হাজিরা কর্মচারী attendance',
        'attendance_report' => 'হাজিরা রিপোর্ট attendance',
        'biometric_logs' => 'হাজিরা ফিঙ্গারপ্রিন্ট আঙুলের ছাপ fingerprint punch',
        'biometric_devices' => 'ফিঙ্গারপ্রিন্ট আঙুলের ছাপ মেশিন fingerprint device',

        // Payroll -- "বেতন" is in the labels, but staff also say "স্যালারি"/"মাইনে".
        'staff_salaries' => 'স্যালারি মাইনে বেতন salary',
        'salary_templates' => 'স্যালারি মাইনে বেতন কাঠামো salary structure',
        'generate_payroll' => 'স্যালারি মাইনে বেতন তৈরি payroll',
        'payslips' => 'স্যালারি স্লিপ বেতন পত্র payslip',
        'salary_advances' => 'অগ্রিম আগাম স্যালারি advance',

        // Fees -- "ফি" is the label; parents and clerks say "টাকা"/"বকেয়া".
        'fee_collect' => 'টাকা আদায় কালেকশন collect payment',
        'fees_due_report' => 'বকেয়া বাকি পাওনা due outstanding arrear',
        'student_fines' => 'জরিমানা ফাইন penalty',
        'fee_rules' => 'জরিমানা ফাইন দেরি নিয়ম late fine rules',
        'fee_carry_forward' => 'বকেয়া পূর্বের বকেয়া স্থানান্তর বছর শেষ carry forward previous dues year end arrear',
        'fee_reminders' => 'ফি রিমাইন্ডার বকেয়া তাগাদা স্মরণ নোটিফিকেশন fee reminder due notification overdue',
        'fee_discounts' => 'ছাড় মওকুফ ডিসকাউন্ট waiver',
        'stipend_awards' => 'উপবৃত্তি বৃত্তি stipend scholarship',
        'stipend_programs' => 'উপবৃত্তি বৃত্তি stipend scholarship',
        'stipend_report' => 'উপবৃত্তি বৃত্তি stipend scholarship',

        // Exams -- "রেজাল্ট" and "পরীক্ষা" are typed far more than the labels.
        'results' => 'রেজাল্ট ফল result',
        'exam_result_report' => 'রেজাল্ট ফল result',
        'marks_entry' => 'নম্বর মার্কস নাম্বার marks',
        'exam_schedule' => 'রুটিন সময়সূচি routine',
        'grades' => 'গ্রেড জিপিএ gpa grade point',
        'board_exam' => 'বোর্ড এসএসসি জেএসসি রেজিস্ট্রেশন ssc jsc board',
        'seat_plan' => 'সিট আসন বিন্যাস seat',
        'exam_duties' => 'পরীক্ষার ডিউটি পাহারা গার্ড ইনভিজিলেটর invigilator guard duty',
        'extra_duties' => 'অতিরিক্ত ডিউটি সম্মানী ভাতা honorarium extra duty overtime',
        'class_routine' => 'রুটিন ক্লাস রুটিন routine',
        'teacher_timetable' => 'রুটিন শিক্ষক রুটিন routine',
        'proxy_board' => 'প্রক্সি বদলি ক্লাস অনুপস্থিত শিক্ষক proxy substitute',
        'proxy_log' => 'প্রক্সি বদলি ক্লাস লগ proxy substitute',
        'proxy_report' => 'প্রক্সি বদলি ক্লাস রিপোর্ট proxy substitute',

        // Student care -- health, parent meetings, clubs and awards.
        'care_visits' => 'স্বাস্থ্য অসুস্থ নার্স ডাক্তার health sick nurse medical',
        'care_meetings' => 'অভিভাবক সভা কাউন্সেলিং মিটিং parent meeting counselling counseling',
        'care_activities' => 'ক্লাব খেলাধুলা পুরস্কার প্রতিযোগিতা club sport award competition',
        'care_contacts' => 'জরুরি যোগাযোগ অভিভাবক নিয়ে যাওয়া emergency contact pickup guardian',

        // Students / staff -- the two words most often typed first.
        'all_students' => 'ছাত্র ছাত্রী শিক্ষার্থী student',
        'at_risk' => 'ঝুঁকি ঝুঁকিপূর্ণ সতর্কতা দুর্বল শিক্ষার্থী risk at-risk warning',
        'admission' => 'ভর্তি নতুন ছাত্র admission enroll',
        'applications' => 'ভর্তি আবেদন admission application',
        'promotion' => 'ক্লাস উন্নীত প্রমোশন promote',
        'staff' => 'শিক্ষক কর্মচারী টিচার teacher employee',
        'designations' => 'পদবি পদ designation',

        // Money -- "খরচ"/"আয়" are the words used, not the accounting labels.
        'income' => 'আয় জমা income',
        'expense' => 'খরচ ব্যয় expense cost',
        'bank_accounts' => 'ব্যাংক হিসাব account',

        // Documents and printing.
        'id_cards' => 'আইডি কার্ড পরিচয়পত্র id card',
        'certificates' => 'সার্টিফিকেট সনদ প্রশংসাপত্র certificate',
        'marksheet' => 'মার্কশিট নম্বরপত্র marksheet',
        'fee_statement' => 'বিল রসিদ statement invoice',

        // Communication.
        'notices' => 'নোটিশ বিজ্ঞপ্তি ঘোষণা notice announcement',
        'messages' => 'মেসেজ বার্তা চ্যাট message chat',
        // "Send message" is what staff call an SMS to parents, though it goes out as a push notification.
        'broadcast_send' => 'বার্তা পাঠান মেসেজ এসএমএস নোটিফিকেশন অভিভাবক পুশ সবাইকে send message sms notify broadcast bulk push',
        'broadcast_log' => 'বার্তা লগ পাঠানো ইতিহাস message log sent history broadcast sms log',
        'message_templates' => 'বার্তা টেমপ্লেট নমুনা message template sms template',
        'sms_settings' => 'এসএমএস মোবাইল বার্তা sms',
        'email_settings' => 'ইমেইল মেইল email',

        // Library / transport / dormitory.
        'books' => 'বই পুস্তক লাইব্রেরি book library',
        'issue_return' => 'বই ইস্যু ফেরত issue return',
        'transport_routes' => 'গাড়ি বাস রুট transport bus',
        'vehicles' => 'গাড়ি বাস যানবাহন vehicle bus',
        'rooms' => 'রুম কক্ষ হোস্টেল room hostel',
        'dormitories' => 'হোস্টেল ছাত্রাবাস dormitory hostel',

        // System.
        'users' => 'ইউজার ব্যবহারকারী user account',
        'roles' => 'রোল ভূমিকা অনুমতি role permission',
        'activity_log' => 'লগ ইতিহাস অডিট log audit history',
        'general_settings' => 'সেটিংস সেটিং settings config',
        'holidays' => 'ছুটি বন্ধ holiday',
        'board_settings' => 'বোর্ড ইআইআইএন eiin board',

        // "Question bank" means two different screens here -- Online Exam's
        // on-screen MCQs, and the printed paper module's written questions.
        // Staff type the same words for both, so each keeps the shared terms
        // AND the ones that tell them apart.
        'question_bank' => 'প্রশ্ন ব্যাংক এমসিকিউ নৈর্ব্যক্তিক বহুনির্বাচনী mcq question bank objective online',
        'question_groups' => 'প্রশ্ন গ্রুপ এমসিকিউ বিভাগ mcq question group category',
        'qb_questions' => 'প্রশ্ন ব্যাংক লিখিত রচনামূলক সৃজনশীল written question bank essay creative',
        'qb_papers' => 'প্রশ্নপত্র প্রশ্ন পত্র সেট question paper set',
        'qb_chapters' => 'অধ্যায় চ্যাপ্টার পাঠ chapter',
        'qb_ai_generate' => 'এআই কৃত্রিম বুদ্ধিমত্তা পিডিএফ অটো ai pdf generate auto',
        'licences' => 'লাইসেন্স মেয়াদ কেনা সাবস্ক্রিপশন licence license subscription expiry',
    ];

    /**
     * renderableSubgroups() results, per section key, for the life of this
     * instance. The sidebar renders them and the global search / "More" page
     * ask for the same thing, so without this every page build would walk the
     * ~170 links (and their translations) twice. Safe because the answer only
     * depends on the signed-in user and the current route, both fixed within
     * one request, and the service is resolved fresh for each request.
     *
     * @var array<string, Collection>
     */
    private array $renderable = [];

    /** groups() for the life of this instance - see $renderable. */
    private ?array $groupCache = null;

    /** Groups whose links the admin has ordered by hand (so they are not split into daily / setup). @var string[]|null */
    private ?array $customOrdered = null;

    public function __construct(
        private readonly SidebarPositionService $positions,
        private readonly SidebarVisibilityService $visibility,
        private readonly FeatureLicense $licence,
    ) {}

    /** Every leaf sub-group (label + real links), keyed by a stable slug. Each link is [slug, label, url, active, permission]. */
    public function groups(): array
    {
        return [
            'academic' => ['label' => __('ui.academic'), 'links' => [
                ['academic_years', __('ui.academic_years'), route('foundation.academic-years.index'), request()->routeIs('foundation.academic-years.*'), 'settings.view'],
                ['classes', __('ui.classes'), route('academic.classes.index'), request()->routeIs('academic.classes.*'), 'academic.view'],
                ['sections', __('ui.sections'), route('academic.sections.index'), request()->routeIs('academic.sections.*'), 'academic.view'],
                ['subjects', __('ui.subjects'), route('academic.subjects.index'), request()->routeIs('academic.subjects.*'), 'academic.view'],
                ['subject_assign', __('ui.subject_assign'), route('academic.subject-assignments.index'), request()->routeIs('academic.subject-assignments.*'), 'academic.view'],
                ['class_teacher', __('ui.class_teacher'), route('academic.class-teachers.index'), request()->routeIs('academic.class-teachers.*'), 'academic.view'],
            ]],
            'students' => ['label' => __('ui.students'), 'links' => [
                ['all_students', __('ui.all_students'), route('academic.students.index'), request()->routeIs('academic.students.index'), 'students.view'],
                ['admission', __('ui.admission'), route('academic.students.create'), request()->routeIs('academic.students.create'), 'students.create'],
                ['promotion', __('ui.promotion'), route('academic.promotion.create'), request()->routeIs('academic.promotion.create', 'academic.promotion.store'), 'students.promote'],
                ['promotion_history', __('a1.promotion_history'), route('academic.promotion.history'), request()->routeIs('academic.promotion.history'), 'students.promote'],
                ['student_categories', __('a1.student_categories'), route('academic.student-categories.index'), request()->routeIs('academic.student-categories.*'), 'academic.view'],
                ['student_groups', __('a1.student_groups'), route('academic.student-groups.index'), request()->routeIs('academic.student-groups.*'), 'academic.view'],
                ['at_risk', __('p10.at_risk_title'), route('academic.risk.index'), request()->routeIs('academic.risk.*'), 'students.view'],
                ['student_attendance', __('ui.student_attendance'), route('attendance.student.index'), request()->routeIs('attendance.student.*'), 'attendance.student.view'],
                ['student_leave', __('ui.student_leave'), route('leave.student.index'), request()->routeIs('leave.student.*'), 'leave.approve'],
                ['care_visits', __('p9.title_visits'), route('academic.care.visits.index'), request()->routeIs('academic.care.visits.*'), 'studentcare.view'],
                ['care_meetings', __('p9.title_meetings'), route('academic.care.meetings.index'), request()->routeIs('academic.care.meetings.*'), 'studentcare.view'],
                ['care_activities', __('p9.title_activities'), route('academic.care.activities.index'), request()->routeIs('academic.care.activities.*'), 'studentcare.view'],
                ['care_contacts', __('p9.title_contacts'), route('academic.care.contacts.index'), request()->routeIs('academic.care.contacts.*'), 'studentcare.view'],
                ['document_types', __('ui.document_types'), route('academic.document-types.index'), request()->routeIs('academic.document-types.*'), 'academic.view'],
            ]],
            'admission_applications' => ['label' => __('ui.admission_applications'), 'links' => [
                ['applications', __('ui.applications'), route('admission.admin.applications.index'), request()->routeIs('admission.admin.applications.*'), 'admission.view'],
                ['id_format', __('ui.id_format'), route('admission.admin.settings.edit'), request()->routeIs('admission.admin.settings.*'), 'admission.settings'],
                ['apply_now', __('ui.apply_now').' ('.__('ui.view_site').')', route('admission.apply'), false, null],
            ]],
            'timetable' => ['label' => __('ui.timetable'), 'links' => [
                ['class_routine', __('ui.class_routine'), route('timetable.routine'), request()->routeIs('timetable.routine'), 'timetable.view'],
                ['timetable_builder', __('ui.timetable_builder'), route('timetable.builder'), request()->routeIs('timetable.builder'), 'timetable.view'],
                ['teacher_timetable', __('ui.teacher_timetable'), route('timetable.teacher'), request()->routeIs('timetable.teacher'), 'timetable.view'],
                ['proxy_board', __('p6.proxy_board'), route('timetable.proxy.board'), request()->routeIs('timetable.proxy.board*'), 'timetable.create'],
                ['proxy_log', __('p6.proxy_log'), route('timetable.proxy.index'), request()->routeIs('timetable.proxy.index', 'timetable.proxy.show', 'timetable.proxy.edit'), 'timetable.view'],
                ['proxy_report', __('p6.proxy_report'), route('timetable.proxy.report'), request()->routeIs('timetable.proxy.report*'), 'timetable.view'],
                ['periods', __('ui.periods'), route('timetable.periods.index'), request()->routeIs('timetable.periods.*'), 'timetable.view'],
                ['classrooms', __('ui.classrooms'), route('timetable.classrooms.index'), request()->routeIs('timetable.classrooms.*'), 'timetable.view'],
            ]],
            'examination' => ['label' => __('ui.examination'), 'links' => [
                ['exams', __('ui.exams'), route('exam.exams.index'), request()->routeIs('exam.exams.*'), 'examination.view'],
                ['exam_types', __('ui.exam_types'), route('exam.types.index'), request()->routeIs('exam.types.*'), 'examination.view'],
                ['grades', __('ui.grades'), route('exam.grades.index'), request()->routeIs('exam.grades.*'), 'examination.view'],
                ['exam_schedule', __('ui.exam_schedule'), route('exam.schedules.index'), request()->routeIs('exam.schedules.*'), 'examination.view'],
                ['marks_entry', __('ui.marks_entry'), route('exam.marks.index'), request()->routeIs('exam.marks.*'), 'examination.marks.enter'],
                ['results', __('ui.results'), route('exam.results.index'), request()->routeIs('exam.results.*'), 'examination.results.view'],
                ['tabulation_sheet', __('ui.tabulation_sheet'), route('exam.tabulationSheet.index'), request()->routeIs('exam.tabulationSheet.*'), 'examination.results.view'],
                ['seat_plan', __('ui.seat_plan'), route('exam.seat_plan.index'), request()->routeIs('exam.seat_plan.*'), 'examination.view'],
                ['exam_duties', __('p8.nav_exam_duties'), route('exam.duties.index'), request()->routeIs('exam.duties.*'), 'examination.view'],
                ['board_exam', __('ui.board_candidates'), route('exam.board.index'), request()->routeIs('exam.board.*'), 'examination.results.view'],
            ]],
            'online_exam' => ['label' => __('ui.online_exam'), 'links' => [
                ['exams', __('nl.online_exams'), route('onlineexam.exams.index'), request()->routeIs('onlineexam.exams.*'), 'online_exam.view'],
                ['question_bank', __('ui.question_bank'), route('onlineexam.questions.index'), request()->routeIs('onlineexam.questions.*'), 'online_exam.view'],
                ['question_groups', __('ui.question_groups'), route('onlineexam.groups.index'), request()->routeIs('onlineexam.groups.*'), 'online_exam.view'],
                ['results', __('nl.online_results'), route('onlineexam.results.index'), request()->routeIs('onlineexam.results.*'), 'online_exam.view'],
                ['my_exams', __('ui.my_exams'), route('onlineexam.student.index'), request()->routeIs('onlineexam.student.*'), 'online_exam.take'],
            ]],
            'question_bank' => ['label' => __('ui.qb_papers'), 'links' => [
                ['qb_chapters', __('ui.qb_chapters'), route('qb.chapters.index'), request()->routeIs('qb.chapters.*'), 'qbank.view'],
                ['qb_questions', __('ui.qb_questions'), route('qb.questions.index'), request()->routeIs('qb.questions.*'), 'qbank.view'],
                ['qb_uploads', __('ui.qb_ai_generate'), route('qb.uploads.index'), request()->routeIs('qb.uploads.*'), 'qbank.view'],
                ['qb_papers', __('ui.qb_papers'), route('qb.papers.index'), request()->routeIs('qb.papers.*'), 'qbank.view'],
                ['qb_paper_design', __('ui.paper_design'), route('qb.paperTemplate.edit'), request()->routeIs('qb.paperTemplate.*'), 'qbank.view'],
                ['qb_settings', __('nl.qb_settings'), route('qb.settings.edit'), request()->routeIs('qb.settings.*'), 'qbank.view'],
            ]],
            'hr' => ['label' => __('ui.staff'), 'links' => [
                ['staff', __('ui.staff'), route('hr.staff.index'), request()->routeIs('hr.staff.*'), 'hr.view'],
                ['designations', __('ui.designations'), route('hr.designations.index'), request()->routeIs('hr.designations.*'), 'hr.view'],
                ['departments', __('ui.departments'), route('hr.departments.index'), request()->routeIs('hr.departments.*'), 'hr.view'],
                ['resignations', __('ui.resignations'), route('hr.resignations.index'), request()->routeIs('hr.resignations.*'), 'hr.view'],
                ['staff_attendance', __('ui.staff_attendance'), route('attendance.staff.index'), request()->routeIs('attendance.staff.*'), 'attendance.staff.view'],
            ]],
            'leave' => ['label' => __('ui.leave'), 'links' => [
                ['apply_leave', __('ui.apply_leave'), route('leave.applications.create'), request()->routeIs('leave.applications.create'), 'leave.apply'],
                ['leave_applications', __('nl.leave_applications'), route('leave.applications.index'), request()->routeIs('leave.applications.index'), 'leave.view'],
                ['approvals', __('ui.approvals'), route('leave.approvals.index'), request()->routeIs('leave.approvals.*'), 'leave.approve'],
                ['leave_balance', __('ui.leave_balance'), route('leave.balance'), request()->routeIs('leave.balance'), 'leave.view'],
                ['leave_types', __('ui.leave_types'), route('leave.types.index'), request()->routeIs('leave.types.*'), 'leave.types.manage'],
                ['evaluations', __('ui.evaluations'), route('leave.evaluations.index'), request()->routeIs('leave.evaluations.*'), 'leave.evaluation.manage'],
                ['shifts', __('ui.shifts'), route('leave.shifts.index'), request()->routeIs('leave.shifts.*'), 'leave.shifts.manage'],
                ['assign_shifts', __('ui.assign_shifts'), route('leave.shifts.assign'), request()->routeIs('leave.shifts.assign'), 'leave.shifts.manage'],
            ]],
            'payroll' => ['label' => __('ui.payroll'), 'links' => [
                ['salary_templates', __('ui.salary_templates'), route('payroll.templates.index'), request()->routeIs('payroll.templates.*'), 'payroll.view'],
                ['staff_salaries', __('ui.staff_salaries'), route('payroll.staff.index'), request()->routeIs('payroll.staff.*'), 'payroll.view'],
                ['generate_payroll', __('ui.generate_payroll'), route('payroll.generate.create'), request()->routeIs('payroll.generate.*'), 'payroll.view'],
                ['payslips', __('ui.payslips'), route('payroll.payslips.index'), request()->routeIs('payroll.payslips.*'), 'payroll.view'],
                ['salary_advances', __('ui.salary_advances'), route('payroll.advances.index'), request()->routeIs('payroll.advances.*'), 'payroll.view'],
                ['extra_duties', __('p8.nav_extra_duties'), route('payroll.extras.index'), request()->routeIs('payroll.extras.*'), 'payroll.view'],
                ['extra_rates', __('p8.nav_extra_rates'), route('payroll.extra-rates.edit'), request()->routeIs('payroll.extra-rates.*'), 'payroll.edit'],
                ['bank_advice', __('ui.bank_advice'), route('payroll.payslips.bankAdvice'), request()->routeIs('payroll.payslips.bankAdvice'), 'payroll.view'],
                ['summary', __('nl.payroll_summary'), route('payroll.summary'), request()->routeIs('payroll.summary'), 'payroll.view'],
            ]],
            'fees' => ['label' => __('ui.fees'), 'links' => [
                ['fee_collect', __('ui.fee_collect'), route('fees.collect.index'), request()->routeIs('fees.collect.*'), 'fees.view'],
                ['confirm_payment', __('ui.confirm_payment'), route('fees.intents.index'), request()->routeIs('fees.intents.*'), 'fees.view'],
                ['fee_masters', __('ui.fee_masters'), route('fees.masters.index'), request()->routeIs('fees.masters.*'), 'fees.masters.view'],
                ['fee_assign', __('ui.fee_assign'), route('fees.assign.index'), request()->routeIs('fees.assign.*'), 'fees.view'],
                ['fee_assignments', __('a4.all_assignments'), route('fees.assignments.index'), request()->routeIs('fees.assignments.*'), 'fees.view'],
                ['fee_receipts', __('ui.receipts'), route('fees.payments.index'), request()->routeIs('fees.payments.*'), 'fees.view'],
                ['fee_groups', __('ui.fee_groups'), route('fees.groups.index'), request()->routeIs('fees.groups.*'), 'fees.masters.view'],
                ['fee_types', __('ui.fee_types'), route('fees.types.index'), request()->routeIs('fees.types.*'), 'fees.masters.view'],
                ['fee_discounts', __('ui.fee_discounts'), route('fees.discounts.index'), request()->routeIs('fees.discounts.*'), 'fees.masters.view'],
                ['student_fines', __('ui.student_fines'), route('fees.fines.index'), request()->routeIs('fees.fines.*'), 'fees.view'],
                ['receipt_design', __('ui.receipt_design'), route('fees.receiptTemplate.edit'), request()->routeIs('fees.receiptTemplate.*'), 'fees.masters.view'],
                ['fee_rules', __('p12.nav_fee_rules'), route('fees.rules.edit'), request()->routeIs('fees.rules.*'), 'fees.masters.edit'],
                ['fee_reminders', __('fr.nav_reminders'), route('fees.reminders.edit'), request()->routeIs('fees.reminders.*'), 'fees.masters.edit'],
                ['fee_carry_forward', __('fr.nav_carry'), route('fees.carry.index'), request()->routeIs('fees.carry.*'), 'fees.masters.edit'],
                ['stipend_awards', __('ui.stipend_awards'), route('fees.stipends.awards.index'), request()->routeIs('fees.stipends.awards.*'), 'stipends.view'],
                ['stipend_programs', __('ui.stipend_programs'), route('fees.stipends.programs.index'), request()->routeIs('fees.stipends.programs.*'), 'stipends.view'],
                ['stipend_report', __('ui.stipend_report'), route('fees.stipends.report'), request()->routeIs('fees.stipends.report*'), 'stipends.view'],
            ]],
            'accounting' => ['label' => __('ui.accounting'), 'links' => [
                ['income', __('ui.income'), route('accounting.transactions.index', ['type' => 'income']), request()->routeIs('accounting.transactions.*'), 'accounting.view'],
                ['expense', __('ui.expense'), route('accounting.transactions.index', ['type' => 'expense']), false, 'accounting.view'],
                ['account_heads', __('ui.account_heads'), route('accounting.heads.index'), request()->routeIs('accounting.heads.*'), 'accounting.view'],
                ['bank_accounts', __('ui.bank_accounts'), route('accounting.banks.index'), request()->routeIs('accounting.banks.*'), 'accounting.view'],
                ['transfers', __('ui.transfers'), route('accounting.transfers.index'), request()->routeIs('accounting.transfers.*'), 'accounting.view'],
                ['summary', __('nl.accounts_summary'), route('accounting.summary'), request()->routeIs('accounting.summary'), 'accounting.view'],
            ]],
            'assets' => ['label' => __('ui.fixed_assets'), 'links' => [
                ['assets', __('ui.fixed_assets'), route('assets.index'), request()->routeIs('assets.index') || request()->routeIs('assets.show') || request()->routeIs('assets.create') || request()->routeIs('assets.edit'), 'assets.view'],
                ['asset_categories', __('ui.asset_categories'), route('assets.categories.index'), request()->routeIs('assets.categories.*'), 'assets.masters.view'],
                ['asset_locations', __('ui.asset_locations'), route('assets.locations.index'), request()->routeIs('assets.locations.*'), 'assets.masters.view'],
            ]],
            'wallet' => ['label' => __('ui.wallet'), 'links' => [
                ['deposit_withdraw', __('ui.deposit_withdraw'), route('wallet.transactions.index'), request()->routeIs('wallet.transactions.*'), 'wallet.view'],
                ['wallets', __('ui.wallets'), route('wallet.wallets.index'), request()->routeIs('wallet.wallets.*'), 'wallet.view'],
                ['history', __('ui.history'), route('wallet.history.index'), request()->routeIs('wallet.history.*'), 'wallet.view'],
            ]],
            'inventory' => ['label' => __('ui.inventory'), 'links' => [
                ['items', __('ui.items'), route('inventory.items.index'), request()->routeIs('inventory.items.*'), 'inventory.view'],
                ['receive', __('ui.receive'), route('inventory.receive.index'), request()->routeIs('inventory.receive.*'), 'inventory.view'],
                ['issue', __('ui.issue'), route('inventory.issue.index'), request()->routeIs('inventory.issue.*'), 'inventory.view'],
                ['sell', __('ui.sell'), route('inventory.sell.index'), request()->routeIs('inventory.sell.*'), 'inventory.view'],
                ['suppliers', __('ui.suppliers'), route('inventory.suppliers.index'), request()->routeIs('inventory.suppliers.*'), 'inventory.view'],
                ['item_stores', __('ui.item_stores'), route('inventory.stores.index'), request()->routeIs('inventory.stores.*'), 'inventory.view'],
                ['item_categories', __('ui.item_categories'), route('inventory.categories.index'), request()->routeIs('inventory.categories.*'), 'inventory.view'],
            ]],
            'library' => ['label' => __('ui.library'), 'links' => [
                ['issue_return', __('ui.issue_return'), route('library.issue.index'), request()->routeIs('library.issue.*'), 'library.view'],
                ['book_issue_history', __('ui.book_issue_history'), route('library.issue.history'), request()->routeIs('library.issue.history'), 'library.view'],
                ['books', __('ui.books'), route('library.books.index'), request()->routeIs('library.books.*'), 'library.view'],
                ['book_categories', __('ui.book_categories'), route('library.categories.index'), request()->routeIs('library.categories.*'), 'library.view'],
                ['library_members', __('ui.library_members'), route('library.members.index'), request()->routeIs('library.members.*'), 'library.view'],
            ]],
            'transport' => ['label' => __('ui.transport'), 'links' => [
                ['transport_routes', __('ui.transport_routes'), route('transport.routes.index'), request()->routeIs('transport.routes.*'), 'transport.view'],
                ['vehicles', __('ui.vehicles'), route('transport.vehicles.index'), request()->routeIs('transport.vehicles.*'), 'transport.view'],
                ['assign_vehicles', __('ui.assign_vehicles'), route('transport.assign-vehicles.index'), request()->routeIs('transport.assign-vehicles.*'), 'transport.view'],
                ['student_transport', __('ui.student_transport'), route('transport.students.index'), request()->routeIs('transport.students.*'), 'transport.view'],
            ]],
            'dormitory' => ['label' => __('ui.dormitory'), 'links' => [
                ['room_allocation', __('ui.room_allocation'), route('dormitory.students.index'), request()->routeIs('dormitory.students.*'), 'dormitory.view'],
                ['rooms', __('ui.rooms'), route('dormitory.rooms.index'), request()->routeIs('dormitory.rooms.*'), 'dormitory.view'],
                ['dormitories', __('ui.dormitories'), route('dormitory.dormitories.index'), request()->routeIs('dormitory.dormitories.*'), 'dormitory.view'],
                ['room_types', __('ui.room_types'), route('dormitory.room-types.index'), request()->routeIs('dormitory.room-types.*'), 'dormitory.view'],
            ]],
            'behaviour' => ['label' => __('ui.behaviour'), 'links' => [
                ['behaviour_record', __('ui.behaviour_record'), route('behaviour.records.index'), request()->routeIs('behaviour.records.*'), 'behaviour.view'],
                ['behaviour_report', __('ui.behaviour_report'), route('behaviour.report.index'), request()->routeIs('behaviour.report.*'), 'behaviour.view'],
                ['behaviour_types', __('ui.behaviour_types'), route('behaviour.types.index'), request()->routeIs('behaviour.types.*'), 'behaviour.view'],
            ]],
            'alumni' => ['label' => __('ui.alumni'), 'links' => [
                ['alumni', __('ui.alumni'), route('alumni.index'), request()->routeIs('alumni.*'), 'alumni.view'],
            ]],
            'front_office' => ['label' => __('ui.front_office'), 'links' => [
                ['enquiries', __('ui.enquiries'), route('frontoffice.enquiries.index'), request()->routeIs('frontoffice.enquiries.*'), 'front_office.view'],
                ['visitors', __('ui.visitors'), route('frontoffice.visitors.index'), request()->routeIs('frontoffice.visitors.*'), 'front_office.view'],
                ['postal', __('ui.postal'), route('frontoffice.postal.index'), request()->routeIs('frontoffice.postal.*'), 'front_office.view'],
                ['complaints', __('ui.complaints'), route('frontoffice.complaints.index'), request()->routeIs('frontoffice.complaints.*'), 'front_office.view'],
                ['complaint_types', __('ui.complaint_types'), route('frontoffice.complaintTypes.index'), request()->routeIs('frontoffice.complaintTypes.*'), 'front_office.view'],
                ['call_log', __('ui.call_log'), route('frontoffice.callLogs.index'), request()->routeIs('frontoffice.callLogs.*'), 'front_office.view'],
            ]],
            'homework' => ['label' => __('ui.homework'), 'links' => [
                ['homeworks', __('ui.homeworks'), route('homework.homeworks.index'), request()->routeIs('homework.homeworks.*'), 'homework.view'],
                ['evaluate', __('ui.evaluate'), route('homework.evaluate.index'), request()->routeIs('homework.evaluate.*'), 'homework.evaluate'],
                ['overview', __('nl.homework_overview'), route('homework.overview.index'), request()->routeIs('homework.overview.*'), 'homework.view'],
                ['notebook', __('p7.nav_notebook'), route('homework.notebook.index'), request()->routeIs('homework.notebook.*') && ! request()->routeIs('homework.notebook.report*'), 'homework.view'],
                ['notebook_report', __('p7.nav_notebook_report'), route('homework.notebook.report'), request()->routeIs('homework.notebook.report*'), 'homework.view'],
            ]],
            'lesson' =>['label' => __('ui.lesson'), 'links' => [
                ['lessons', __('ui.lessons'), route('lesson.lessons.index'), request()->routeIs('lesson.lessons.*'), 'lesson.view'],
                ['topics', __('ui.topics'), route('lesson.topics.index'), request()->routeIs('lesson.topics.*'), 'lesson.view'],
                ['lesson_progress', __('ui.lesson_progress'), route('lesson.overview.index'), request()->routeIs('lesson.overview.*'), 'lesson.view'],
            ]],
            'download_center' => ['label' => __('ui.download_center'), 'links' => [
                ['downloads', __('ui.downloads'), route('downloadcenter.center.index'), request()->routeIs('downloadcenter.center.*'), 'download_center.view'],
                ['contents', __('ui.contents'), route('downloadcenter.contents.index'), request()->routeIs('downloadcenter.contents.*'), 'download_center.view'],
                ['content_types', __('ui.content_types'), route('downloadcenter.types.index'), request()->routeIs('downloadcenter.types.*'), 'download_center.view'],
            ]],
            'communication' => ['label' => __('ui.nav_notices_events'), 'links' => [
                ['notice_board', __('ui.notice_board'), route('communication.board.index'), request()->routeIs('communication.board.*'), 'communication.view'],
                ['notices', __('ui.notices'), route('communication.notices.index'), request()->routeIs('communication.notices.*'), 'communication.notices'],
                ['events', __('ui.events'), route('communication.events.index'), request()->routeIs('communication.events.*'), 'communication.events'],
                ['broadcast_send', __('bc.nav_send'), route('communication.broadcasts.create'), request()->routeIs('communication.broadcasts.create', 'communication.broadcasts.preview', 'communication.broadcasts.store'), 'communication.notices'],
                ['broadcast_log', __('bc.nav_log'), route('communication.broadcasts.index'), request()->routeIs('communication.broadcasts.index', 'communication.broadcasts.show'), 'communication.notices'],
                ['message_templates', __('bc.nav_templates'), route('communication.templates.index'), request()->routeIs('communication.templates.*'), 'communication.notices'],
            ]],
            'chat' => ['label' => __('ui.chat'), 'links' => [
                ['messages', __('ui.messages'), route('chat.index'), request()->routeIs('chat.index') || request()->routeIs('chat.show'), 'chat.use'],
                ['groups', __('ui.groups'), route('chat.groups.index'), request()->routeIs('chat.groups.*'), 'chat.use'],
                ['contacts', __('ui.contacts'), route('chat.contacts'), request()->routeIs('chat.contacts'), 'chat.use'],
            ]],
            'reports' => ['label' => __('ui.reports'), 'links' => [
                ['student_report', __('ui.student_report'), route('reports.students'), request()->routeIs('reports.students'), 'reports.view'],
                ['guardian_report', __('ui.guardian_report'), route('reports.guardians'), request()->routeIs('reports.guardians'), 'reports.view'],
                ['attendance_report', __('ui.attendance_report'), route('reports.attendance'), request()->routeIs('reports.attendance'), 'reports.view'],
                ['fees_collection_report', __('ui.fees_collection_report'), route('reports.fees.collection'), request()->routeIs('reports.fees.collection'), 'reports.view'],
                ['fees_due_report', __('ui.fees_due_report'), route('reports.fees.due'), request()->routeIs('reports.fees.due'), 'reports.view'],
                ['wallet_report', __('ui.wallet_report'), route('reports.wallet'), request()->routeIs('reports.wallet'), 'reports.view'],
                ['exam_result_report', __('ui.exam_result_report'), route('reports.exam.results'), request()->routeIs('reports.exam.results'), 'reports.view'],
                ['merit_list_report', __('ui.merit_list_report'), route('reports.exam.merit'), request()->routeIs('reports.exam.merit'), 'reports.view'],
            ]],
            'documents' => ['label' => __('ui.documents'), 'links' => [
                ['id_cards', __('ui.id_cards'), route('documents.idCards.index'), request()->routeIs('documents.idCards.*'), 'documents.generate'],
                ['certificates', __('ui.certificates'), route('documents.certificates.index'), request()->routeIs('documents.certificates.*'), 'documents.generate'],
                ['id_card_templates', __('ui.id_card_templates'), route('documents.idCardTemplates.index'), request()->routeIs('documents.idCardTemplates.*'), 'documents.templates.view'],
                ['certificate_templates', __('ui.certificate_templates'), route('documents.certificateTemplates.index'), request()->routeIs('documents.certificateTemplates.*'), 'documents.templates.view'],
            ]],
            'print_center' => ['label' => __('ui.print_center'), 'links' => [
                ['marksheet', __('ui.marksheet'), route('printing.marksheet'), request()->routeIs('printing.marksheet'), 'printing.use'],
                ['tabulation', __('nl.print_tabulation'), route('printing.tabulation'), request()->routeIs('printing.tabulation'), 'printing.use'],
                ['progress_card', __('ui.progress_card'), route('printing.progress'), request()->routeIs('printing.progress'), 'printing.use'],
                ['fee_statement', __('ui.fee_statement'), route('printing.invoice'), request()->routeIs('printing.invoice'), 'printing.use'],
                ['seat_plan', __('nl.print_seat_plan'), route('printing.seat_plan'), request()->routeIs('printing.seat_plan*'), 'printing.use'],
                ['admit_cards', __('p1.admit_cards'), route('printing.admit_card'), request()->routeIs('printing.admit_card*'), 'printing.use'],
                ['student_list', __('nl.print_student_list'), route('printing.roster'), request()->routeIs('printing.roster*'), 'printing.use'],
                ['attendance_register', __('p2.attendance_title'), route('printing.attendance_sheet'), request()->routeIs('printing.attendance_sheet*'), 'printing.use'],
                ['class_routine_print', __('nl.print_class_routine'), route('printing.class_routine'), request()->routeIs('printing.class_routine*'), 'printing.use'],
                ['teacher_routine_print', __('nl.print_teacher_routine'), route('printing.teacher_routine'), request()->routeIs('printing.teacher_routine*'), 'printing.use'],
                ['due_notices', __('p2.due_notices_title'), route('printing.due_notices'), request()->routeIs('printing.due_notices*'), 'printing.use'],
                ['staff_directory', __('p2.staff_directory_title'), route('printing.staff_directory'), request()->routeIs('printing.staff_directory*'), 'printing.use'],
                ['print_center', __('ui.print_center'), route('printing.index'), request()->routeIs('printing.index'), 'printing.use'],
            ]],
            'builder' => ['label' => __('ui.builder'), 'links' => [
                ['pages', __('ui.pages'), route('builder.pages.index'), request()->routeIs('builder.pages.*') || request()->routeIs('builder.blocks.*'), 'builder.pages.view'],
                ['menus', __('ui.menus'), route('builder.menus.index'), request()->routeIs('builder.menus.*'), 'builder.settings.manage'],
                ['sliders', __('ui.sliders'), route('builder.sliders.index'), request()->routeIs('builder.sliders.*'), 'builder.settings.manage'],
                ['testimonials', __('ui.testimonials'), route('builder.testimonials.index'), request()->routeIs('builder.testimonials.*'), 'builder.settings.manage'],
                ['messages_inbox', __('nl.messages_inbox'), route('builder.messages.index'), request()->routeIs('builder.messages.*'), 'builder.messages.view'],
                ['site_settings', __('ui.site_settings'), route('builder.settings.edit'), request()->routeIs('builder.settings.*'), 'builder.settings.manage'],
                ['view_site', __('ui.view_site'), url('/'), false, null],
            ]],
            'settings' => ['label' => __('ui.settings'), 'links' => [
                ['general_settings', __('ui.general_settings'), route('settings.general'), request()->routeIs('settings.general') || request()->routeIs('settings.index'), 'settings.view'],
                ['localization', __('ui.localization'), route('settings.localization'), request()->routeIs('settings.localization'), 'settings.view'],
                ['email_settings', __('ui.email_settings'), route('settings.email'), request()->routeIs('settings.email'), 'settings.view'],
                ['sms_settings', __('ui.sms_settings'), route('settings.sms'), request()->routeIs('settings.sms'), 'settings.view'],
                ['board_settings', __('ui.board_settings'), route('settings.board'), request()->routeIs('settings.board'), 'settings.view'],
                ['appearance', __('ui.appearance'), route('settings.appearance'), request()->routeIs('settings.appearance'), 'settings.view'],
                ['holidays', __('ui.holidays'), route('settings.holidays.index'), request()->routeIs('settings.holidays.*'), 'settings.view'],
                ['payment_methods', __('ui.payment_methods'), route('settings.paymentMethods.index'), request()->routeIs('settings.paymentMethods.*'), 'settings.view'],
                ['licences', __('ui.licences'), route('settings.licences'), request()->routeIs('settings.licences'), 'settings.view'],
                ['sidebar_manager', __('ui.sidebar_manager'), route('settings.sidebarManager.edit'), request()->routeIs('settings.sidebarManager.*'), 'settings.view'],
            ]],
            'roles' => ['label' => __('ui.roles'), 'links' => [
                ['roles', __('ui.roles'), route('access.roles.index'), request()->routeIs('access.roles.*'), 'roles.view'],
                ['users', __('ui.users'), route('access.users.index'), request()->routeIs('access.users.*'), 'users.view'],
                ['activity_log', __('ui.activity_log'), route('access.activity-logs.index'), request()->routeIs('access.activity-logs.*'), 'activity_log.view'],
            ]],
            'biometric' => ['label' => __('ui.biometric_devices'), 'links' => [
                ['biometric_devices', __('ui.biometric_devices'), route('biometric.devices.index'), request()->routeIs('biometric.devices.*'), 'biometric.view'],
                ['biometric_enrollments', __('ui.biometric_enrollments'), route('biometric.enrollments.index'), request()->routeIs('biometric.enrollments.*'), 'biometric.view'],
                ['biometric_logs', __('ui.logs'), route('biometric.logs.index'), request()->routeIs('biometric.logs.*'), 'biometric.view'],
                ['biometric_settings', __('nl.biometric_settings'), route('biometric.settings.edit'), request()->routeIs('biometric.settings.*'), 'biometric.view'],
            ]],
        ];
    }

    /** The umbrella sections in their built-in DEFAULT order (before any customization). */
    public function defaultSections(): array
    {
        return [
            ['key' => 'academic_affairs', 'label' => __('ui.nav_academic'), 'icon' => 'fa-solid fa-school', 'groups' => ['academic', 'students', 'admission_applications', 'timetable']],
            ['key' => 'examinations', 'label' => __('ui.nav_examinations'), 'icon' => 'fa-solid fa-clipboard-check', 'groups' => ['examination', 'online_exam', 'question_bank']],
            ['key' => 'teaching_content', 'label' => __('ui.nav_teaching'), 'icon' => 'fa-solid fa-book-open', 'groups' => ['homework', 'lesson', 'download_center']],
            ['key' => 'human_resource', 'label' => __('ui.hr'), 'icon' => 'fa-solid fa-users', 'groups' => ['hr', 'leave', 'payroll']],
            ['key' => 'finance', 'label' => __('ui.nav_finance'), 'icon' => 'fa-solid fa-sack-dollar', 'groups' => ['fees', 'accounting', 'wallet', 'assets']],
            ['key' => 'store', 'label' => __('ui.inventory'), 'icon' => 'fa-solid fa-boxes-stacked', 'groups' => ['inventory']],
            ['key' => 'student_services', 'label' => __('ui.nav_student_services'), 'icon' => 'fa-solid fa-hands-holding-child', 'groups' => ['library', 'transport', 'dormitory', 'behaviour', 'alumni']],
            ['key' => 'communication', 'label' => __('ui.communication'), 'icon' => 'fa-solid fa-bullhorn', 'groups' => ['communication', 'chat', 'front_office']],
            ['key' => 'reports', 'label' => __('ui.reports'), 'icon' => 'fa-solid fa-chart-bar', 'groups' => ['reports']],
            ['key' => 'documents_print', 'label' => __('ui.nav_documents_print'), 'icon' => 'fa-solid fa-print', 'groups' => ['documents', 'print_center']],
            ['key' => 'website', 'label' => __('ui.nav_website'), 'icon' => 'fa-solid fa-globe', 'groups' => ['builder']],
            ['key' => 'system', 'label' => __('ui.nav_system'), 'icon' => 'fa-solid fa-gear', 'groups' => ['settings', 'roles', 'biometric']],
        ];
    }

    /** Admin-created sections beyond the 10 built-in ones, each starting with no sub-groups (nothing assigned to it yet). */
    public function customSections(): array
    {
        return SidebarSection::orderBy('id')->get()->map(fn ($s) => [
            'key' => $s->key, 'label' => $s->label, 'icon' => $s->icon, 'groups' => [], 'is_custom' => true,
        ])->all();
    }

    /** Which section (built-in or custom) a sub-group belongs to by DEFAULT, before any admin override. */
    private function defaultSectionKeyFor(string $itemKey): ?string
    {
        foreach ($this->defaultSections() as $section) {
            if (in_array($itemKey, $section['groups'], true)) {
                return $section['key'];
            }
        }

        return null;
    }

    /**
     * Every section (10 built-in + any custom ones), each with its 'groups'
     * list recomputed from CURRENT assignments — a sub-group with no admin
     * override sits under its default section exactly as before; one with an
     * override sits wherever it was moved to. An override pointing at a
     * since-deleted custom section falls back to the default placement
     * automatically (defence against a dangling reference), on top of
     * destroySection() already cleaning up its own assignment rows.
     */
    public function allSections(): array
    {
        // Plain array, not a Collection — mutating a nested ['groups'][] on a
        // Collection's array-access item triggers PHP's "indirect
        // modification of overloaded property" (offsetGet doesn't return by
        // reference), so this has to stay a real array to append into.
        $sections = [];
        foreach ($this->defaultSections() as $s) {
            // Explicit overwrite, NOT array-union (`+` keeps the LEFT side's
            // value on a key collision, so `$s + ['groups' => []]` would
            // silently keep defaultSections()'s already-populated 'groups'
            // instead of resetting it — the reassignment loop below would
            // then append onto that stale list, duplicating every item and
            // leaving moved ones behind in their old section too).
            $s['groups'] = [];
            $sections[$s['key']] = $s + ['is_custom' => false];
        }
        foreach ($this->customSections() as $s) {
            $s['groups'] = [];
            $sections[$s['key']] = $s;
        }

        $overrides = SidebarGroupAssignment::pluck('section_key', 'item_key');

        foreach (array_keys($this->groups()) as $itemKey) {
            $targetKey = $overrides->get($itemKey) ?? $this->defaultSectionKeyFor($itemKey);
            if (! $targetKey || ! isset($sections[$targetKey])) {
                $targetKey = $this->defaultSectionKeyFor($itemKey);
            }
            if ($targetKey && isset($sections[$targetKey])) {
                $sections[$targetKey]['groups'][] = $itemKey;
            }
        }

        return array_values($sections);
    }

    /** All sections in the admin-CUSTOMIZED order (falls back to default order for anything unconfigured). */
    public function orderedSections(): array
    {
        $sections = $this->allSections();
        $byKey = collect($sections)->keyBy('key');
        $orderedKeys = $this->positions->orderedKeys('', array_column($sections, 'key'));

        return collect($orderedKeys)->map(fn ($k) => $byKey[$k])->values()->all();
    }

    /** One section's own sub-group keys, in the admin-CUSTOMIZED order (falls back to that section's default order). */
    public function orderedGroupKeys(array $section): array
    {
        return $this->positions->orderedKeys($section['key'], $section['groups']);
    }

    /** One group's own links, in the admin-CUSTOMIZED order (falls back to the built-in array order). Each $links entry is [slug, label, url, active]. */
    public function orderedLinks(string $groupKey, array $links): array
    {
        $byKey = collect($links)->keyBy(fn ($l) => $l[0]);
        $orderedKeys = $this->positions->orderedKeys($groupKey, array_column($links, 0));

        return collect($orderedKeys)->map(fn ($k) => $byKey[$k])->values()->all();
    }

    /**
     * True if $itemKey (a section key, a group key, or a link slug) is
     * hidden from the CURRENTLY authenticated user — only ever true for a
     * user holding the Admin role (Super Admin always sees everything, and
     * no other role is affected by this toggle today). Used only by the real
     * sidebar layout; the Sidebar Manager page itself must keep showing
     * every item unfiltered so Super Admin can find and un-hide them.
     */
    public function isHiddenForCurrentUser(string $itemKey): bool
    {
        $user = Auth::user();
        if (! $user || $user->isSuperAdmin() || ! $user->hasRole(Role::Admin->value)) {
            return false;
        }

        return $this->visibility->isHidden(Role::Admin->value, $itemKey);
    }

    /**
     * True if the given permission (a link's 5th tuple element) is held by
     * the CURRENTLY authenticated user — null means the link is always
     * visible to any authenticated user (e.g. a genuinely permission-free
     * link like "View Site"). Purely additive to the existing
     * isHiddenForCurrentUser() admin-configurable toggle above; does not
     * replace or interact with it.
     */
    public function isPermittedForCurrentUser(?string $permission): bool
    {
        if ($permission === null) {
            return true;
        }

        return Auth::user()?->can($permission) ?? false;
    }

    /**
     * Render-ready sub-groups for one section: admin-ordered, with any
     * UNLICENSED group removed outright (a feature the school has not
     * bought is absent rather than present-but-403), any Admin-hidden
     * groups (and, within each surviving group, any Admin-hidden or
     * not-permitted links) removed, and any group left with no visible
     * links after that filtering dropped entirely (so no empty group header
     * renders). The Sidebar Manager itself does NOT use this —
     * it calls orderedGroupKeys()/groups() directly and unfiltered.
     */
    public function renderableSubgroups(array $section): Collection
    {
        return $this->renderable[$section['key']] ??= $this->buildRenderableSubgroups($section);
    }

    /**
     * Every page the signed-in user can open from the menu, flattened and in
     * menu order, for the global search box and the phone "More" page.
     *
     * One entry per link: its label, the "Section › Group" it lives under (so a
     * result says where it is, not just what it is), its URL, the multi-language
     * search keywords the sidebar search already uses, and its section's icon.
     * Built from renderableSubgroups(), so it can never offer a page the
     * sidebar itself would hide - licence, Sidebar Manager and permission
     * filtering all apply.
     *
     * @return array<int, array{slug:string, key:string, label:string, path:string, url:string, keywords:string, icon:string, section:string, active:bool}>
     */
    public function searchIndex(): array
    {
        $out = [];

        foreach ($this->visibleSections() as $section) {
            foreach ($this->renderableSubgroups($section) as $sub) {
                foreach ($sub['links'] as $link) {
                    $out[] = [
                        'slug' => (string) $link[0],
                        // Slugs repeat across groups ("exams", "results", "summary", "seat_plan"), so a page's
                        // stable identity - what a pin is stored by - is "<group>:<slug>".
                        'key' => $sub['key'].':'.$link[0],
                        'label' => (string) $link[1],
                        'path' => $section['label'].' › '.$sub['label'],
                        'url' => (string) $link[2],
                        'keywords' => (string) ($link[5] ?? ''),
                        'icon' => (string) $section['icon'],
                        'section' => (string) $section['key'],
                        // True for the page being viewed right now (the same flag the sidebar highlights by).
                        'active' => ! empty($link[3]),
                    ];
                }
            }
        }

        return $out;
    }

    /** The sections the sidebar actually shows this user: non-empty, not Admin-hidden, with at least one renderable link. */
    public function visibleSections(): array
    {
        return array_values(array_filter(
            $this->orderedSections(),
            fn ($section) => ! empty($section['groups'])
                && ! $this->isHiddenForCurrentUser($section['key'])
                && $this->renderableSubgroups($section)->isNotEmpty(),
        ));
    }

    /**
     * Daily work first, setup after: reorders a group's already-filtered links that way and records where setup
     * begins in `setup_from` (null = not split). `links` stays ONE flat list, so everything that only wants the
     * pages (the search index, the phone tabs) is untouched; only the two places that draw the menu look at
     * `setup_from` to draw the "Setup" heading. See SETUP_LINKS for when a group is left alone.
     *
     * @param  array<string, mixed>  $group
     * @return array<string, mixed>
     */
    private function splitDailyAndSetup(array $group): array
    {
        $group['setup_from'] = null;

        // The admin arranged this group's links by hand: their order wins, untouched.
        $this->customOrdered ??= $this->positions->customParentKeys();
        if (in_array($group['key'], $this->customOrdered, true)) {
            return $group;
        }

        $daily = [];
        $setup = [];
        foreach ($group['links'] as $link) {
            if (in_array($link[0], self::SETUP_LINKS, true)) {
                $setup[] = $link;
            } else {
                $daily[] = $link;
            }
        }

        // Nothing to separate: all daily, or all setup.
        if ($daily === [] || $setup === []) {
            return $group;
        }

        $group['links'] = array_merge($daily, $setup);
        $group['setup_from'] = count($daily);

        return $group;
    }

    private function buildRenderableSubgroups(array $section): Collection
    {
        // groups() resolves ~170 route() URLs; one copy per request is plenty, not one per section.
        $groupsByKey = $this->groupCache ??= $this->groups();

        return collect($this->orderedGroupKeys($section))
            ->reject(fn ($k) => $this->licence->hidesGroup($k))
            ->reject(fn ($k) => $this->isHiddenForCurrentUser($k))
            ->map(function ($k) use ($groupsByKey) {
                if (! isset($groupsByKey[$k])) {
                    return null;
                }

                $group = array_merge(['key' => $k, 'icon' => self::GROUP_ICONS[$k] ?? null], $groupsByKey[$k]);
                $group['links'] = collect($this->orderedLinks($k, $group['links']))
                    ->reject(fn ($l) => $this->isHiddenForCurrentUser($l[0]) || ! $this->isPermittedForCurrentUser($l[4] ?? null))
                    ->map(fn ($l) => array_pad($l, 5, null) + [5 => $this->searchKeywords($l[0], $l[1] ?? '')])
                    ->values()
                    ->all();

                return $this->splitDailyAndSetup($group);
            })
            ->filter()
            ->filter(fn ($group) => ! empty($group['links']))
            ->values();
    }

    /**
     * Every word the sidebar search should match this link on, in one string.
     *
     * The search used to compare only the rendered label, so a Bengali term
     * found nothing while the interface was in English (and the reverse) --
     * which is how staff here actually type, mixing the two. Each link carries
     * its label in ALL locales so either language finds it whatever the
     * interface is set to.
     *
     * A link's slug is the same string as its ui.* translation key for all but
     * a handful of links, so the slug is looked up first; where there is no
     * such key the rendered label is used on its own. The slug itself is
     * included too, so "qb_papers" matches as readily as the words, and
     * SEARCH_SYNONYMS adds the words staff type that no label uses.
     */
    private function searchKeywords(string $slug, string $label): string
    {
        $parts = [$label, str_replace('_', ' ', $slug), self::SEARCH_SYNONYMS[$slug] ?? ''];

        foreach (self::SEARCH_LOCALES as $locale) {
            $line = __('ui.'.$slug, [], $locale);

            // __() hands back the key itself when nothing is defined for it.
            if ($line !== 'ui.'.$slug && is_string($line)) {
                $parts[] = $line;
            }
        }

        return mb_strtolower(implode(' ', array_unique(array_filter($parts))));
    }
}
