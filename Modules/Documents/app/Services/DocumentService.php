<?php

namespace Modules\Documents\Services;

use App\Support\RichTextSanitizer;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Modules\AcademicCore\Models\Student;
use Modules\Builder\Models\SiteSetting;
use Modules\Documents\Models\CertificateTemplate;
use Modules\Documents\Models\DocumentIssuance;
use Modules\Documents\Models\IdCardTemplate;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Foundation\Models\AcademicYear;
use Modules\Foundation\Models\BaseSetup;
use Modules\Foundation\Services\SettingService;
use Modules\Foundation\Support\IdPattern;

/**
 * Resolves a student/staff into the data an ID card or certificate needs, and
 * fills certificate placeholders. Missing fields degrade gracefully to blank.
 */
class DocumentService
{
    /** Absolute URL, a data: URI, or a public-disk path — passed through as-is except the last case. */
    public static function media(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        return Str::startsWith($value, ['http://', 'https://', '/', 'data:']) ? $value : asset('storage/'.$value);
    }

    public function schoolName(): string
    {
        return \App\Support\School::name();
    }

    public function session(): string
    {
        return (string) optional(AcademicYear::current())->title;
    }

    // ------------------------------------------------------------- ID cards

    /**
     * Normalised card data for one holder.
     *
     * @return array{name:string, subtitle:string, photo:?string, id_label:string, id_no:string, rows:array<int,array{0:string,1:string}>}
     */
    public function idCardData(IdCardTemplate $template, Model $holder): array
    {
        return $template->holder_type === IdCardTemplate::HOLDER_STAFF
            ? $this->staffCard($template, $holder)
            : $this->studentCard($template, $holder);
    }

    /**
     * Normalised BACK-side data for one holder — only meaningful when
     * `$template->back_enabled`. A different, fuller field set than the
     * front (front is identity-at-a-glance; back is reference/contact info),
     * so this is a separate method rather than reusing idCardData()'s rows.
     *
     * @return array{rows:array<int,array{0:string,1:string}>}
     */
    public function idCardBackData(IdCardTemplate $template, Model $holder): array
    {
        return $template->holder_type === IdCardTemplate::HOLDER_STAFF
            ? $this->staffCardBack($template, $holder)
            : $this->studentCardBack($template, $holder);
    }

    private function studentCard(IdCardTemplate $template, Student $student): array
    {
        // currentRecord(), not liveRecord(): a reprinted card for a promoted or
        // graduated student must still name a class and roll, not go blank.
        $record = $student->currentRecord();
        $class = $record ? trim(optional($record->schoolClass)->name.' · '.optional($record->section)->name, ' ·') : '';

        $rows = $this->pickRows($template, [
            ['roll', 'Roll', optional($record)->roll_no],
            ['blood_group', 'Blood', optional(BaseSetup::find($student->blood_group_id))->name],
            ['phone', 'Phone', $student->mobile],
            ['dob', 'DOB', optional($student->date_of_birth)->format('d M Y')],
            ['address', 'Address', $student->current_address],
            ['session', 'Session', $this->session()],
        ]);

        return [
            'name' => (string) $student->full_name,
            'subtitle' => $class,
            'photo' => static::media($student->photo),
            'id_label' => $student->unique_id ? 'Student ID' : 'Admission No',
            'id_no' => (string) ($student->unique_id ?: $student->admission_no),
            'rows' => $rows,
        ];
    }

    private function studentCardBack(IdCardTemplate $template, Student $student): array
    {
        $guardian = $student->guardian;

        $rows = $this->pickBackRows($template, [
            ['permanent_address', 'Permanent Address', $student->permanent_address],
            ['guardian_name', 'Guardian', optional($guardian)->guardian_name ?: optional($guardian)->father_name],
            ['guardian_phone', 'Guardian Phone', optional($guardian)->guardian_mobile ?: optional($guardian)->father_mobile],
            ['email', 'Email', $student->email],
            ['national_id_no', 'NID/Birth Reg.', $student->national_id_no],
            ['blood_group', 'Blood Group', optional(BaseSetup::find($student->blood_group_id))->name],
            ['dob', 'DOB', optional($student->date_of_birth)->format('d M Y')],
            ['session', 'Session', $this->session()],
        ]);

        return ['rows' => $rows];
    }

    private function staffCard(IdCardTemplate $template, Model $staff): array
    {
        $rows = $this->pickRows($template, [
            ['phone', 'Phone', $staff->mobile],
            ['department', 'Dept', optional($staff->department)->name],
            ['dob', 'DOB', optional($staff->date_of_birth)->format('d M Y')],
            ['address', 'Address', $staff->current_address],
        ]);

        return [
            'name' => (string) $staff->full_name,
            'subtitle' => (string) optional($staff->designation)->title,
            'photo' => static::media($staff->photo),
            'id_label' => 'Staff ID',
            'id_no' => (string) $staff->staff_no,
            'rows' => $rows,
        ];
    }

    private function staffCardBack(IdCardTemplate $template, Model $staff): array
    {
        $rows = $this->pickBackRows($template, [
            ['permanent_address', 'Permanent Address', $staff->permanent_address],
            ['email', 'Email', $staff->email],
            ['blood_group', 'Blood Group', null],
            ['dob', 'DOB', optional($staff->date_of_birth)->format('d M Y')],
            ['department', 'Dept', optional($staff->department)->name],
            ['joining_date', 'Joined', optional($staff->date_of_joining)->format('d M Y')],
        ]);

        return ['rows' => $rows];
    }

    /**
     * Keep only the [key,label,value] triples the template shows and that have a value.
     *
     * @param  array<int,array{0:string,1:string,2:mixed}>  $candidates
     * @return array<int,array{0:string,1:string}>
     */
    private function pickRows(IdCardTemplate $template, array $candidates): array
    {
        $rows = [];
        foreach ($candidates as [$key, $label, $value]) {
            if ($template->showsField($key) && $value !== null && $value !== '') {
                $rows[] = [$label, (string) $value];
            }
        }

        return $rows;
    }

    /** Same as pickRows(), against the template's BACK field checklist. */
    private function pickBackRows(IdCardTemplate $template, array $candidates): array
    {
        $rows = [];
        foreach ($candidates as [$key, $label, $value]) {
            if ($template->showsBackField($key) && $value !== null && $value !== '') {
                $rows[] = [$label, (string) $value];
            }
        }

        return $rows;
    }

    // --------------------------------------------------------- Certificates

    /**
     * Every {{placeholder}} a certificate body may use, with its (translated) label.
     * The key list is also what unknownPlaceholders() accepts.
     *
     * @return array<int,array{key:string,label:string}>
     */
    public function placeholders(): array
    {
        $keys = [
            'name', 'class', 'section', 'roll', 'admission_no', 'admission_date',
            'dob', 'dob_words', 'father_name', 'mother_name', 'parentage',
            'he_she', 'his_her', 'him_her', 'son_daughter',
            'gpa', 'grade', 'result', 'exam_name', 'position', 'result_summary',
            'staff_no', 'designation', 'department', 'qualification', 'joining_date', 'leaving_date', 'duration', 'salary',
            'address', 'document_no', 'serial_no', 'session', 'date',
            'school_name', 'school_address', 'school_phone',
        ];

        return array_map(fn (string $key) => ['key' => $key, 'label' => __('p4.ph_'.$key)], $keys);
    }

    /**
     * Fill {{placeholders}} in the template body for a holder (student or staff, or null).
     * $serial is the printed serial number of this issue (see DocumentSerials); the
     * caller owns minting it, so a replay can hand back the SAME one.
     */
    public function resolveCertificate(CertificateTemplate $template, ?Model $holder, ?string $serial = null): string
    {
        return $this->fillPlaceholders(
            (string) $template->body,
            $this->placeholderValues($template, $holder, $serial)
        );
    }

    /**
     * Substitute {{key}} / {{ key }} from $data, then blank anything left over.
     *
     * The clean-up matters: a placeholder that is merely mis-typed, or one from
     * an older template whose field no longer exists, used to be printed to the
     * certificate verbatim - "{{student_id}}" on a document handed to a parent.
     * Blanking it degrades the same way a known-but-empty field already does.
     * (New templates cannot be saved with an unknown placeholder at all - see
     * unknownPlaceholders() - so this only protects older rows.)
     * Only well-formed {{identifier}} tokens are cleared, so ordinary braces in
     * the body text survive untouched.
     *
     * The result is printed as raw HTML, so it is made safe on the way in AND
     * out (QA item XS-1): the template body is sanitised (an older row saved
     * before sanitising existed may still hold a <script>), the substituted
     * values are HTML-escaped (a student called "<img onerror=...>" must print
     * as text), and the finished markup is sanitised once more (a placeholder
     * dropped into an attribute, e.g. href="{{name}}", cannot smuggle a
     * javascript: link past the first pass).
     */
    private function fillPlaceholders(string $body, array $data): string
    {
        $body = RichTextSanitizer::clean($body);

        foreach ($data as $key => $value) {
            $body = str_replace(['{{'.$key.'}}', '{{ '.$key.' }}'], e((string) $value), $body);
        }

        $body = (string) preg_replace('/\{\{\s*[A-Za-z_][A-Za-z0-9_]*\s*\}\}/', '', $body);

        return RichTextSanitizer::clean($body);
    }

    /**
     * Any {{...}} in the body that is not one of the known placeholders.
     * A mis-typed one ({{student_name}}) used to print as a blank gap with no
     * word to the person writing the template (QA item CERT-1).
     *
     * @return list<string> the offending tokens, as typed, without braces
     */
    public function unknownPlaceholders(?string $body): array
    {
        if ($body === null || $body === '') {
            return [];
        }

        preg_match_all('/\{\{\s*([^{}]*?)\s*\}\}/u', $body, $found);

        $known = array_column($this->placeholders(), 'key');

        return array_values(array_unique(array_diff($found[1], $known)));
    }

    public function holderName(?Model $holder): string
    {
        return (string) (optional($holder)->full_name ?? '');
    }

    /**
     * The template's numbered document reference for this holder (e.g. a TC
     * number) — generated once on first use and reused on every reprint, so
     * an official document number never changes underneath someone. Blank
     * for a template with no `document_prefix` set (most certificates don't
     * need a formal number).
     */
    public function documentNumber(CertificateTemplate $template, ?Model $holder): string
    {
        if (! $holder || ! $template->document_prefix) {
            return '';
        }

        $holderType = $holder instanceof Student ? 'student' : 'staff';

        // withTrashed(): a trashed issuance still owns the (template, holder) unique key,
        // so looking only at live rows would try to insert a second one and fail.
        $issuance = DocumentIssuance::withTrashed()->firstOrCreate(
            [
                'certificate_template_id' => $template->id,
                'holder_type' => $holderType,
                'holder_id' => $holder->id,
            ],
            [
                'document_no' => IdPattern::format(
                    $template->document_prefix.'-{YYYY}-{SEQ:5}',
                    (int) date('Y'),
                    DocumentIssuance::withTrashed()->where('certificate_template_id', $template->id)->count() + 1,
                ),
                'issued_at' => now()->toDateString(),
                'issued_by' => Auth::id(),
            ],
        );

        if ($issuance->trashed()) {
            $issuance->restore();
        }

        return $issuance->document_no;
    }

    /**
     * Render a template's body with SAMPLE placeholder data — used by the
     * "Preview" action so an admin can see how a certificate looks while
     * still editing it, without generating a real numbered document (never
     * touches DocumentIssuance/documentNumber()/DocumentSerials, unlike
     * resolveCertificate()).
     */
    public function previewBody(CertificateTemplate $template): string
    {
        $dob = Carbon::create(2012, 5, 12);

        $sample = [
            'name' => 'John Doe',
            'class' => 'Class 5',
            'section' => 'A',
            'roll' => '12',
            'admission_no' => 'ADM-2026-0001',
            'admission_date' => now()->subYears(2)->format('d M Y'),
            'dob' => $dob->format('d M Y'),
            'dob_words' => $this->dateInWords($dob),
            'father_name' => 'Richard Doe',
            'mother_name' => 'Jane Doe',
            'parentage' => 'son of Richard Doe and Jane Doe,',
            'he_she' => 'he',
            'his_her' => 'his',
            'him_her' => 'him',
            'son_daughter' => 'son',
            'gpa' => '5.00',
            'grade' => 'A+',
            'result' => 'Passed',
            'exam_name' => 'Annual Examination',
            'position' => '1',
            'result_summary' => 'Annual Examination: GPA 5.00, Grade A+, Position 1',
            'staff_no' => 'STF-0001',
            'designation' => 'Senior Teacher',
            'department' => 'Science',
            'qualification' => 'M.Sc., B.Ed.',
            'joining_date' => now()->subYears(2)->format('d M Y'),
            'leaving_date' => now()->format('d M Y'),
            'duration' => '2 years',
            'salary' => $this->money(25000),
            'address' => '12 School Road, Dhaka',
            'document_no' => $template->document_prefix ? $template->document_prefix.'-SAMPLE-00001' : '',
            'serial_no' => app(DocumentSerials::class)->format((int) date('Y'), 1),
            'session' => $this->session(),
            'date' => now()->format('d M Y'),
            'school_name' => $this->schoolName(),
            'school_address' => $this->setting('address'),
            'school_phone' => $this->setting('phone'),
        ];

        // Same rules as the real thing, so the preview shows the operator
        // exactly what will print — including a mis-typed placeholder vanishing.
        return $this->fillPlaceholders((string) $template->body, $sample);
    }

    /** A human "X years Y months" span between two dates (or up to today if $to is null). */
    private function duration(?\DateTimeInterface $from, ?\DateTimeInterface $to): string
    {
        if (! $from) {
            return '';
        }

        $diff = Carbon::instance($from)->diff($to ? Carbon::instance($to) : now());
        $parts = [];
        if ($diff->y) {
            $parts[] = $diff->y.' year'.($diff->y > 1 ? 's' : '');
        }
        if ($diff->m) {
            $parts[] = $diff->m.' month'.($diff->m > 1 ? 's' : '');
        }

        return $parts ? implode(' ', $parts) : 'Less than a month';
    }

    /** @return array<string,string> */
    private function placeholderValues(CertificateTemplate $template, ?Model $holder, ?string $serial = null): array
    {
        $base = [
            'session' => $this->session(),
            'date' => now()->format('d M Y'),
            'school_name' => $this->schoolName(),
            'school_address' => $this->setting('address'),
            'school_phone' => $this->setting('phone'),
            'name' => $this->holderName($holder),
            'class' => '', 'section' => '', 'roll' => '',
            'admission_no' => '', 'admission_date' => '',
            'dob' => '', 'dob_words' => '',
            'father_name' => '', 'mother_name' => '', 'parentage' => '',
            'gpa' => '', 'grade' => '', 'result' => '', 'exam_name' => '', 'position' => '', 'result_summary' => '',
            'staff_no' => '', 'designation' => '', 'department' => '', 'qualification' => '',
            'joining_date' => '', 'leaving_date' => '', 'duration' => '', 'salary' => '',
            'address' => '',
            'document_no' => $this->documentNumber($template, $holder),
            'serial_no' => (string) $serial,
        ] + $this->pronouns($holder);

        if ($holder instanceof Student) {
            // See studentCard(): a leaving certificate is printed precisely
            // when the student no longer has a live enrollment.
            $record = $holder->currentRecord();
            $base['class'] = (string) optional(optional($record)->schoolClass)->name;
            $base['section'] = (string) optional(optional($record)->section)->name;
            $base['roll'] = (string) optional($record)->roll_no;
            $base['admission_no'] = (string) $holder->admission_no;
            $base['admission_date'] = $holder->admission_date ? $holder->admission_date->format('d M Y') : '';
            $base['dob'] = $holder->date_of_birth ? $holder->date_of_birth->format('d M Y') : '';
            $base['dob_words'] = $this->dateInWords($holder->date_of_birth);
            $base['address'] = (string) $holder->current_address;

            $guardian = $holder->guardian;
            $base['father_name'] = (string) optional($guardian)->father_name;
            $base['mother_name'] = (string) optional($guardian)->mother_name;
            $base['parentage'] = $this->parentage($base['father_name'], $base['mother_name'], $base['son_daughter']);

            $base = $this->examResult($holder) + $base;
        } elseif ($holder) {
            $base['staff_no'] = (string) $holder->staff_no;
            $base['designation'] = (string) optional($holder->designation)->title;
            $base['department'] = (string) optional($holder->department)->name;
            $base['qualification'] = (string) $holder->qualification;
            $base['dob'] = $holder->date_of_birth ? $holder->date_of_birth->format('d M Y') : '';
            $base['dob_words'] = $this->dateInWords($holder->date_of_birth);
            $base['address'] = (string) $holder->current_address;
            $base['joining_date'] = $holder->date_of_joining ? $holder->date_of_joining->format('d M Y') : '';
            $base['leaving_date'] = $holder->leaving_date ? $holder->leaving_date->format('d M Y') : '';
            $base['duration'] = $this->duration($holder->date_of_joining, $holder->leaving_date);
            $base['salary'] = $this->money((float) $holder->basic_salary);
        }

        return $base;
    }

    // ---------------------------------------------------- placeholder helpers

    /** gender_id => name, so a batch of 500 does not look the same row up 500 times. */
    private array $genderNames = [];

    /** A value from the school's general settings (address, phone, ...), blank if unset. */
    private function setting(string $key): string
    {
        try {
            return trim((string) app(SettingService::class)->get($key, ''));
        } catch (\Throwable) {
            return '';   // settings table missing (fresh install / early boot)
        }
    }

    /** 25,000.00 with the school's currency symbol in front; blank when there is no amount. */
    private function money(float $amount): string
    {
        if ($amount <= 0) {
            return '';
        }

        return trim($this->setting('currency_symbol').' '.number_format($amount, 2));
    }

    /**
     * he/his/him/son for a male holder, she/her/her/daughter for a female one, and the
     * neutral "he/she" forms when the gender is not recorded, so a certificate never
     * guesses.
     *
     * @return array{he_she:string,his_her:string,him_her:string,son_daughter:string}
     */
    private function pronouns(?Model $holder): array
    {
        $gender = $holder && $holder->gender_id
            ? strtolower((string) ($this->genderNames[$holder->gender_id] ??= (string) optional(BaseSetup::find($holder->gender_id))->name))
            : '';

        return match ($gender) {
            'male' => ['he_she' => 'he', 'his_her' => 'his', 'him_her' => 'him', 'son_daughter' => 'son'],
            'female' => ['he_she' => 'she', 'his_her' => 'her', 'him_her' => 'her', 'son_daughter' => 'daughter'],
            default => ['he_she' => 'he/she', 'his_her' => 'his/her', 'him_her' => 'him/her', 'son_daughter' => 'son/daughter'],
        };
    }

    /**
     * "son of Abdul Karim and Rahima Begum," - with its trailing comma, or blank when
     * neither parent is recorded, so "{{name}}{{parentage}} bearing ..." reads right
     * either way.
     */
    private function parentage(string $father, string $mother, string $sonDaughter): string
    {
        $parents = implode(' and ', array_filter([trim($father), trim($mother)]));

        return $parents === '' ? '' : $sonDaughter.' of '.$parents.',';
    }

    /**
     * The student's most recent exam result (gpa, grade, pass/fail, position), or blanks
     * when they have none. Read across years on purpose: a merit certificate is often
     * printed after the result's year has closed.
     *
     * @return array<string,string>
     */
    private function examResult(Student $student): array
    {
        $blank = ['gpa' => '', 'grade' => '', 'result' => '', 'exam_name' => '', 'position' => '', 'result_summary' => ''];

        try {
            $row = ExamResult::withoutGlobalScopes()->where('student_id', $student->id)->latest('id')->first();
        } catch (\Throwable) {
            return $blank;   // examination tables missing
        }

        if (! $row) {
            return $blank;
        }

        $exam = (string) optional(Exam::withoutGlobalScopes()->withTrashed()->find($row->exam_id))->name;
        $gpa = number_format((float) $row->gpa, 2);
        $position = $row->position ? (string) $row->position : '';

        $parts = array_filter(['GPA '.$gpa, $row->grade ? 'Grade '.$row->grade : '', $position !== '' ? 'Position '.$position : '']);

        return [
            'gpa' => $gpa,
            'grade' => (string) $row->grade,
            'result' => $row->is_pass ? 'Passed' : 'Failed',
            'exam_name' => $exam,
            'position' => $position,
            'result_summary' => trim($exam.($exam !== '' ? ': ' : '').implode(', ', $parts)),
        ];
    }

    /** "(Twelfth of May, Two Thousand Twelve)" - the form a date-of-birth certificate repeats in words. Blank without a date. */
    private function dateInWords(?\DateTimeInterface $date): string
    {
        if (! $date) {
            return '';
        }

        $d = Carbon::instance($date);
        $ordinals = [
            1 => 'First', 2 => 'Second', 3 => 'Third', 4 => 'Fourth', 5 => 'Fifth', 6 => 'Sixth', 7 => 'Seventh',
            8 => 'Eighth', 9 => 'Ninth', 10 => 'Tenth', 11 => 'Eleventh', 12 => 'Twelfth', 13 => 'Thirteenth',
            14 => 'Fourteenth', 15 => 'Fifteenth', 16 => 'Sixteenth', 17 => 'Seventeenth', 18 => 'Eighteenth',
            19 => 'Nineteenth', 20 => 'Twentieth', 21 => 'Twenty-First', 22 => 'Twenty-Second', 23 => 'Twenty-Third',
            24 => 'Twenty-Fourth', 25 => 'Twenty-Fifth', 26 => 'Twenty-Sixth', 27 => 'Twenty-Seventh',
            28 => 'Twenty-Eighth', 29 => 'Twenty-Ninth', 30 => 'Thirtieth', 31 => 'Thirty-First',
        ];

        return '('.$ordinals[$d->day].' of '.$d->format('F').', '.$this->numberInWords($d->year).')';
    }

    /** 2012 => "Two Thousand Twelve" (for 1 to 9999). */
    private function numberInWords(int $n): string
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
            'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        if ($n < 20) {
            return $ones[$n];
        }
        if ($n < 100) {
            return $tens[intdiv($n, 10)].($n % 10 ? '-'.$ones[$n % 10] : '');
        }
        if ($n < 1000) {
            return $ones[intdiv($n, 100)].' Hundred'.($n % 100 ? ' '.$this->numberInWords($n % 100) : '');
        }

        return $this->numberInWords(intdiv($n, 1000)).' Thousand'.($n % 1000 ? ' '.$this->numberInWords($n % 1000) : '');
    }
}
