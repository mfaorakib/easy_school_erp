<?php

namespace Modules\DownloadCenter\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\Guardian;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;

class DownloadContent extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    /** Uploads live on the PRIVATE disk (storage/app/private) and are streamed through an authorised route. */
    public const DISK = 'local';

    /** Roles that only ever see what is targeted at their own class(es). */
    private const CLASS_BOUND_ROLES = ['student', 'parent'];

    /** Anyone holding one of these is staff first, so class targeting never narrows their view. */
    private const STAFF_ROLES = ['super-admin', 'admin', 'teacher', 'accountant', 'receptionist', 'librarian', 'driver'];

    protected $fillable = [
        'content_type_id', 'title', 'description', 'class_id', 'section_id',
        'audiences', 'file_path', 'external_url', 'publish_date', 'is_published',
        'academic_year_id', 'uploaded_by',
    ];

    protected $casts = [
        'audiences' => 'array',
        'publish_date' => 'date',
        'is_published' => 'boolean',
    ];

    public function type(): BelongsTo
    {
        return $this->belongsTo(ContentType::class, 'content_type_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * Content the audience may actually see now. "Publish Date" is offered on
     * the form as a date picker, so staff post-date a paper to release it on
     * the day of an exam; without the date check the flag alone decided
     * visibility and the file appeared in the Download Centre the moment it was
     * saved. A blank date means "as soon as published", so it stays visible.
     */
    public function scopePublished($q)
    {
        return $q->where('is_published', true)
            ->where(fn ($w) => $w->whereNull('publish_date')
                ->orWhere('publish_date', '<=', now()->toDateString()));
    }

    /** Content visible to a given role slug (audiences contains 'all' or the role). */
    public function scopeForRole($q, string $role)
    {
        return $q->where(function ($w) use ($role) {
            $w->whereJsonContains('audiences', 'all')
                ->orWhereJsonContains('audiences', $role)
                ->orWhereNull('audiences');
        });
    }

    /**
     * What this user may see and download: published, due, aimed at one of
     * their roles - and, for a student or a parent, aimed at their own class
     * (or not aimed at a class at all). Super-admin sees everything published.
     * The same rule lists the Download Center AND authorises each file fetch,
     * so a link that is not shown is not downloadable either.
     */
    public function scopeVisibleTo($q, User $user)
    {
        $q->published();

        if ($user->isSuperAdmin()) {
            return $q;
        }

        $roles = $user->getRoleNames()->all() ?: ['all'];

        $q->where(function ($w) use ($roles) {
            $w->whereNull('audiences')->orWhereJsonContains('audiences', 'all');
            foreach ($roles as $role) {
                $w->orWhereJsonContains('audiences', $role);
            }
        });

        if ($user->hasAnyRole(self::CLASS_BOUND_ROLES) && ! $user->hasAnyRole(self::STAFF_ROLES)) {
            $pairs = static::classPairsOf($user);

            $q->where(function ($w) use ($pairs) {
                $w->whereNull('class_id');
                foreach ($pairs as [$classId, $sectionId]) {
                    $w->orWhere(fn ($c) => $c->where('class_id', $classId)
                        ->where(fn ($s) => $s->whereNull('section_id')->orWhere('section_id', $sectionId)));
                }
            });
        }

        return $q;
    }

    /**
     * (class, section) pairs a student - or a guardian's children - are enrolled in now.
     *
     * @return list<array{0:int,1:?int}>
     */
    public static function classPairsOf(User $user): array
    {
        $studentIds = Student::query()->where('user_id', $user->id)->pluck('id');

        $guardianId = Guardian::query()->where('user_id', $user->id)->value('id');
        if ($guardianId) {
            $studentIds = $studentIds->merge(Student::query()->where('guardian_id', $guardianId)->pluck('id'));
        }

        if ($studentIds->isEmpty()) {
            return [];
        }

        return StudentRecord::query()->live()
            ->whereIn('student_id', $studentIds->unique()->all())
            ->get(['class_id', 'section_id'])
            ->map(fn ($r) => [(int) $r->class_id, $r->section_id ? (int) $r->section_id : null])
            ->unique(fn ($p) => $p[0].'-'.$p[1])
            ->values()
            ->all();
    }

    public function hasFile(): bool
    {
        return filled($this->file_path);
    }

    /** Where to send someone who wants this content: its external link, else the authorised file route. */
    public function link(): ?string
    {
        if ($this->external_url) {
            return $this->external_url;
        }

        return $this->hasFile() ? route('downloadcenter.files.show', $this) : null;
    }
}
