<?php

namespace Modules\Chat\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\ClassTeacherAssignment;
use Modules\AcademicCore\Models\Guardian;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\Chat\Models\ChatBlock;
use Modules\Chat\Models\ChatGroup;
use Modules\Chat\Models\ChatGroupMember;
use Modules\Chat\Models\ChatGroupMessage;
use Modules\Chat\Models\ChatMessage;
use Modules\HumanResource\Models\Staff;

/**
 * Chat engine: direct 1-to-1 messaging, group messaging, blocking and read
 * tracking. Direct read state lives on the message (read_at); group read state
 * lives per-member (chat_group_members.last_read_at) so unread is derived, not
 * duplicated per message.
 */
class ChatService
{
    // ------------------------------------------------------------- Blocking

    /** True if either user has blocked the other. */
    public function isBlocked(int $a, int $b): bool
    {
        return ChatBlock::where(fn ($q) => $q->where('blocker_id', $a)->where('blocked_id', $b))
            ->orWhere(fn ($q) => $q->where('blocker_id', $b)->where('blocked_id', $a))
            ->exists();
    }

    public function block(int $byId, int $toId): void
    {
        if ($byId === $toId) {
            return;
        }

        // An unblock only soft-deletes the row, and the (blocker, blocked) pair is a unique
        // key - so blocking someone again must bring the old row back, not insert a second.
        $block = ChatBlock::withTrashed()->firstOrCreate(['blocker_id' => $byId, 'blocked_id' => $toId]);

        if ($block->trashed()) {
            $block->restore();
        }
    }

    public function unblock(int $byId, int $toId): void
    {
        ChatBlock::where('blocker_id', $byId)->where('blocked_id', $toId)->delete();
    }

    /** IDs the given user has blocked (outgoing blocks only). */
    public function blockedByMe(int $userId): array
    {
        return ChatBlock::where('blocker_id', $userId)->pluck('blocked_id')->all();
    }

    // ------------------------------------------------------------- Contacts

    /** Roles that can see every student and parent, whatever class they sit in. */
    private const SCHOOL_WIDE_ROLES = ['super-admin', 'admin', 'accountant', 'receptionist'];

    /**
     * A teacher (and nobody with a school-wide role) only talks to the students
     * and parents of THEIR classes (QA item CH-1) - the contact list used to be
     * every parent and student in the school.
     */
    public function isClassScoped(User $user): bool
    {
        return $user->hasRole('teacher') && ! $user->hasAnyRole(self::SCHOOL_WIDE_ROLES);
    }

    /** Class ids a teacher teaches a subject in, or is class teacher of (this session). */
    public function teacherClassIds(User $user): array
    {
        $staffId = Staff::query()->where('user_id', $user->id)->value('id');

        if (! $staffId) {
            return [];
        }

        $taught = SubjectAssignment::query()->where('teacher_id', $staffId)->where('is_active', true)->pluck('class_id');
        $headed = ClassTeacherAssignment::query()
            ->whereHas('teachers', fn ($q) => $q->where('staff.id', $staffId))
            ->pluck('class_id');

        return $taught->concat($headed)->filter()->unique()->values()->all();
    }

    /**
     * The people $me may start a conversation with / add to a group: every other
     * active user - except that a class-scoped teacher sees only the students and
     * parents of their own classes (staff colleagues stay visible).
     *
     * @return Builder<User>
     */
    public function contactsFor(User $me): Builder
    {
        $query = User::query()->where('users.id', '!=', $me->id)->where('users.is_active', true);

        if (! $this->isClassScoped($me)) {
            return $query;
        }

        $enrolled = StudentRecord::query()->live()->whereIn('class_id', $this->teacherClassIds($me))->select('student_id');
        $studentUsers = Student::query()->whereIn('id', $enrolled)->whereNotNull('user_id')->select('user_id');
        $guardianUsers = Guardian::query()
            ->whereIn('id', Student::query()->whereIn('id', $enrolled)->whereNotNull('guardian_id')->select('guardian_id'))
            ->whereNotNull('user_id')
            ->select('user_id');

        return $query->where(function ($w) use ($studentUsers, $guardianUsers) {
            $w->whereDoesntHave('roles', fn ($r) => $r->whereIn('name', ['student', 'parent']))
                ->orWhereIn('users.id', $studentUsers)
                ->orWhereIn('users.id', $guardianUsers);
        });
    }

    /** May $me open a NEW conversation with $other? (An existing thread is always reachable.) */
    public function canMessage(User $me, User $other): bool
    {
        if (! $this->isClassScoped($me)) {
            return true;
        }

        return $this->contactsFor($me)->whereKey($other->id)->exists()
            || ChatMessage::between($me->id, $other->id)->exists();
    }

    // --------------------------------------------------------------- Direct

    /** @param array{body?:?string, message_type?:string, attachment_path?:?string, attachment_name?:?string, reply_to_id?:?int} $data */
    public function sendDirect(int $senderId, int $recipientId, array $data): ChatMessage
    {
        if ($senderId === $recipientId) {
            throw ValidationException::withMessages(['recipient' => 'You cannot message yourself.']);
        }
        if ($this->isBlocked($senderId, $recipientId)) {
            throw ValidationException::withMessages(['recipient' => 'Messaging is blocked between you and this user.']);
        }

        return ChatMessage::create([
            'sender_id' => $senderId,
            'recipient_id' => $recipientId,
            'body' => $data['body'] ?? null,
            'message_type' => $data['message_type'] ?? 'text',
            'attachment_path' => $data['attachment_path'] ?? null,
            'attachment_name' => $data['attachment_name'] ?? null,
            'reply_to_id' => $this->replyIdWithinThread($data['reply_to_id'] ?? null, $senderId, $recipientId),
        ]);
    }

    /**
     * A reply id is only accepted when it names a message from THIS thread.
     *
     * The id arrives straight from the form, and the quoted message's text is
     * rendered back above the reply — so without this check any chat user
     * could name a message id from a conversation between two other people
     * and read it back, walking the whole table id by id. Silently dropping a
     * foreign id (rather than erroring) keeps a stale reply box from blocking
     * a legitimate message.
     */
    private function replyIdWithinThread(mixed $replyToId, int $senderId, int $recipientId): ?int
    {
        if (empty($replyToId)) {
            return null;
        }

        $belongs = ChatMessage::whereKey((int) $replyToId)
            ->whereIn('sender_id', [$senderId, $recipientId])
            ->whereIn('recipient_id', [$senderId, $recipientId])
            ->exists();

        return $belongs ? (int) $replyToId : null;
    }

    /**
     * The most recent page of a thread between two users, oldest-first for
     * display. Pass $beforeId (the oldest message id currently shown) to
     * fetch the next older page — used by the conversation view's
     * "load older messages" button so opening a years-old thread only ever
     * loads a bounded page, not the entire history.
     *
     * @return array{messages: Collection, hasMore: bool}
     */
    public function conversation(int $userId, int $otherId, ?int $beforeId = null, int $perPage = 50): array
    {
        $query = ChatMessage::between($userId, $otherId)
            ->with(['sender', 'replyTo'])
            ->when($beforeId, fn ($q) => $q->where('id', '<', $beforeId))
            ->orderByDesc('id')
            ->limit($perPage + 1);

        $page = $query->get();
        $hasMore = $page->count() > $perPage;

        return ['messages' => $page->take($perPage)->reverse()->values(), 'hasMore' => $hasMore];
    }

    /** Mark every message from $otherId to $userId as read. */
    public function markConversationRead(int $userId, int $otherId): void
    {
        ChatMessage::where('sender_id', $otherId)
            ->where('recipient_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    /**
     * Conversation partners with the last message and unread count, newest
     * first. Built from two small grouped-aggregate queries (one per
     * partner id, one for unread counts) instead of loading every message
     * the user has ever sent or received — a user with years of chat
     * history previously paid for a full table scan just to render their
     * inbox list.
     *
     * @return Collection<int,array{user:User, last:ChatMessage, unread:int}>
     */
    public function directThreads(int $userId): Collection
    {
        $lastIdPerPartner = ChatMessage::selectRaw(
            'IF(sender_id = ?, recipient_id, sender_id) as partner_id, MAX(id) as last_id',
            [$userId]
        )
            ->where(fn ($q) => $q->where('sender_id', $userId)->orWhere('recipient_id', $userId))
            ->groupBy('partner_id')
            ->pluck('last_id', 'partner_id');

        if ($lastIdPerPartner->isEmpty()) {
            return collect();
        }

        $lastMessages = ChatMessage::whereIn('id', $lastIdPerPartner->values())
            ->with(['sender', 'recipient'])
            ->get()
            ->keyBy('id');

        $unreadByPartner = ChatMessage::where('recipient_id', $userId)
            ->whereNull('read_at')
            ->selectRaw('sender_id, COUNT(*) as total')
            ->groupBy('sender_id')
            ->pluck('total', 'sender_id');

        return $lastIdPerPartner
            ->map(function ($lastId, $partnerId) use ($userId, $lastMessages, $unreadByPartner) {
                $last = $lastMessages->get($lastId);
                if (! $last) {
                    return null;
                }
                $other = $last->sender_id === $userId ? $last->recipient : $last->sender;

                return $other ? [
                    'user' => $other,
                    'last' => $last,
                    'unread' => (int) ($unreadByPartner[$partnerId] ?? 0),
                ] : null;
            })
            ->filter()
            ->sortByDesc(fn ($row) => $row['last']->id)
            ->values();
    }

    /**
     * directThreads() as one page, optionally narrowed to partners whose name
     * contains $search. The thread list is built in memory from two small
     * aggregate queries, so paging it here costs nothing extra.
     */
    public function directThreadsPage(int $userId, int $perPage, ?string $search = null, int $page = 1, array $options = []): LengthAwarePaginator
    {
        $threads = $this->directThreads($userId);

        if ($search !== null && $search !== '') {
            $needle = mb_strtolower($search);
            $threads = $threads->filter(fn ($row) => str_contains(mb_strtolower((string) $row['user']->name), $needle))->values();
        }

        return new LengthAwarePaginator(
            $threads->forPage($page, $perPage)->values(),
            $threads->count(),
            $perPage,
            $page,
            $options,
        );
    }

    public function directUnreadTotal(int $userId): int
    {
        return ChatMessage::where('recipient_id', $userId)->whereNull('read_at')->count();
    }

    // ---------------------------------------------------------------- Groups

    /**
     * Create a group, making the creator an admin and adding the given members.
     *
     * @param  array{name:string, description?:?string, type?:string, class_id?:?int, section_id?:?int, subject_id?:?int, photo_path?:?string}  $data
     */
    public function createGroup(array $data, int $creatorId, array $memberIds = []): ChatGroup
    {
        return DB::transaction(function () use ($data, $creatorId, $memberIds) {
            $group = ChatGroup::create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'type' => $data['type'] ?? ChatGroup::TYPE_OPEN,
                'photo_path' => $data['photo_path'] ?? null,
                'created_by' => $creatorId,
                'class_id' => $data['class_id'] ?? null,
                'section_id' => $data['section_id'] ?? null,
                'subject_id' => $data['subject_id'] ?? null,
            ]);

            $this->addMember($group, $creatorId, ChatGroupMember::ROLE_ADMIN);
            foreach (array_unique($memberIds) as $uid) {
                if ((int) $uid !== $creatorId) {
                    $this->addMember($group, (int) $uid);
                }
            }

            return $group;
        });
    }

    public function addMember(ChatGroup $group, int $userId, string $role = ChatGroupMember::ROLE_MEMBER): ChatGroupMember
    {
        return ChatGroupMember::firstOrCreate(
            ['group_id' => $group->id, 'user_id' => $userId],
            ['role' => $role],
        );
    }

    public function removeMember(ChatGroup $group, int $userId): void
    {
        $this->guardLastAdmin($group, $userId, 'remove the last admin');

        ChatGroupMember::where('group_id', $group->id)->where('user_id', $userId)->delete();
    }

    public function setRole(ChatGroup $group, int $userId, string $role): void
    {
        if ($role !== ChatGroupMember::ROLE_ADMIN) {
            $this->guardLastAdmin($group, $userId, 'demote the last admin');
        }

        ChatGroupMember::where('group_id', $group->id)->where('user_id', $userId)->update(['role' => $role]);
    }

    /**
     * Refuse to leave a group with members but no admin.
     *
     * Only an admin may add members, change roles or (in an admin_only group)
     * post, so a group that loses its last one is permanently dead: the
     * remaining members get 403 on every management route, and the departed
     * admin is no longer a member, so even they cannot get back in. Guarded
     * here rather than in the controller so both ways of losing the last
     * admin — removal and demotion — are covered.
     */
    private function guardLastAdmin(ChatGroup $group, int $userId, string $action): void
    {
        $member = $this->membership($group, $userId);

        if (! $member || ! $member->isAdmin()) {
            return;
        }

        $otherAdmins = ChatGroupMember::where('group_id', $group->id)
            ->where('user_id', '!=', $userId)
            ->where('role', ChatGroupMember::ROLE_ADMIN)
            ->exists();

        if ($otherAdmins) {
            return;
        }

        $othersRemain = ChatGroupMember::where('group_id', $group->id)
            ->where('user_id', '!=', $userId)
            ->exists();

        if ($othersRemain) {
            throw ValidationException::withMessages([
                'group' => "You cannot {$action} while other members remain. Promote another member to admin first.",
            ]);
        }
    }

    public function membership(ChatGroup $group, int $userId): ?ChatGroupMember
    {
        return ChatGroupMember::where('group_id', $group->id)->where('user_id', $userId)->first();
    }

    public function isMember(ChatGroup $group, int $userId): bool
    {
        return $this->membership($group, $userId) !== null;
    }

    /** A member may post if the group is open, or if they are an admin of an admin-only group. */
    public function canPost(ChatGroup $group, int $userId): bool
    {
        $member = $this->membership($group, $userId);
        if (! $member) {
            return false;
        }

        return ! $group->isAdminOnly() || $member->isAdmin();
    }

    /** @param array{body?:?string, message_type?:string, attachment_path?:?string, attachment_name?:?string} $data */
    public function sendGroup(ChatGroup $group, int $senderId, array $data): ChatGroupMessage
    {
        if (! $this->canPost($group, $senderId)) {
            throw ValidationException::withMessages(['group' => 'You are not allowed to post in this group.']);
        }

        $message = ChatGroupMessage::create([
            'group_id' => $group->id,
            'sender_id' => $senderId,
            'body' => $data['body'] ?? null,
            'message_type' => $data['message_type'] ?? 'text',
            'attachment_path' => $data['attachment_path'] ?? null,
            'attachment_name' => $data['attachment_name'] ?? null,
        ]);

        // The sender has implicitly read up to their own message.
        $this->markGroupRead($group, $senderId);

        return $message;
    }

    /**
     * The most recent page of a group's messages, oldest-first for display —
     * see conversation()'s docblock for why this is paginated rather than
     * loading a group's entire history on every open.
     *
     * @return array{messages: Collection, hasMore: bool}
     */
    public function groupMessages(ChatGroup $group, ?int $beforeId = null, int $perPage = 50): array
    {
        $query = $group->messages()
            ->with('sender')
            ->when($beforeId, fn ($q) => $q->where('id', '<', $beforeId))
            ->orderByDesc('id')
            ->limit($perPage + 1);

        $page = $query->get();
        $hasMore = $page->count() > $perPage;

        return ['messages' => $page->take($perPage)->reverse()->values(), 'hasMore' => $hasMore];
    }

    public function markGroupRead(ChatGroup $group, int $userId): void
    {
        ChatGroupMember::where('group_id', $group->id)->where('user_id', $userId)
            ->update(['last_read_at' => now()]);
    }

    /** Group messages after the member's last_read_at, not sent by them. */
    public function groupUnread(ChatGroup $group, int $userId): int
    {
        $member = $this->membership($group, $userId);
        if (! $member) {
            return 0;
        }

        return $group->messages()
            ->where('sender_id', '!=', $userId)
            ->when($member->last_read_at, fn ($q) => $q->where('created_at', '>', $member->last_read_at))
            ->count();
    }

    /**
     * Groups the user belongs to, with last message + unread count, newest activity first.
     *
     * @return Collection<int,array{group:ChatGroup, last:?ChatGroupMessage, unread:int}>
     */
    public function userGroups(int $userId): Collection
    {
        $groupIds = ChatGroupMember::where('user_id', $userId)->pluck('group_id');

        return $this->withActivity(ChatGroup::whereIn('id', $groupIds)->get(), $userId)
            ->sortByDesc(fn ($row) => optional($row['last'])->id ?? 0)
            ->values();
    }

    /**
     * Pair each group with its newest message and the user's unread count.
     * (The newest message per group comes from one grouped query: an eager
     * load with limit(1) limits the WHOLE result, not each group, so only one
     * group ever got a preview.)
     *
     * @param  iterable<ChatGroup>  $groups
     * @return Collection<int,array{group:ChatGroup, last:?ChatGroupMessage, unread:int}>
     */
    public function withActivity(iterable $groups, int $userId): Collection
    {
        $groups = collect($groups);

        if ($groups->isEmpty()) {
            return collect();
        }

        $lastIds = ChatGroupMessage::whereIn('group_id', $groups->pluck('id'))
            ->selectRaw('group_id, MAX(id) as last_id')
            ->groupBy('group_id')
            ->pluck('last_id', 'group_id');

        $lasts = ChatGroupMessage::whereIn('id', $lastIds->values())->get()->keyBy('group_id');

        return $groups->map(fn ($group) => [
            'group' => $group,
            'last' => $lasts->get($group->id),
            'unread' => $this->groupUnread($group, $userId),
        ])->values();
    }
}
