<?php

namespace Modules\Lesson\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Lesson\Models\Lesson;
use Modules\Lesson\Models\LessonTopic;
use Modules\Lesson\Services\LessonService;

class TopicController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:lesson.view', only: ['index', 'show']),
            new Middleware('permission:lesson.create', only: ['create', 'store']),
            new Middleware('permission:lesson.edit', only: ['edit', 'update', 'toggle']),
            new Middleware('permission:lesson.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly LessonService $service) {}

    protected function trashModel(): string
    {
        return LessonTopic::class;
    }

    public function index(Request $request)
    {
        $lessonId = $request->integer('lesson_id') ?: null;
        $lesson = $lessonId ? Lesson::with(['schoolClass', 'section', 'subject'])->find($lessonId) : null;

        $topics = $this->scopeTrash(LessonTopic::query()->where('lesson_id', $lesson?->id ?? 0), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title']))
            ->orderBy('position')->orderBy('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('lesson::topics.index', [
            'lessons' => $this->lessonOptions(),
            'lesson' => $lesson,
            'topics' => $topics,
        ]);
    }

    public function show(LessonTopic $topic)
    {
        $topic->load('lesson.schoolClass', 'lesson.section', 'lesson.subject');

        return view('lesson::topics.show', compact('topic'));
    }

    /** M-11: the "add" link used to hit a route that did not exist (404/405); topics now have a real create page. */
    public function create(Request $request)
    {
        $lesson = Lesson::findOrFail($request->integer('lesson_id'));

        return view('lesson::topics.form', ['topic' => new LessonTopic(['lesson_id' => $lesson->id]), 'lesson' => $lesson]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'lesson_id' => ['required', 'integer', Rule::exists('lessons', 'id')->whereNull('deleted_at')],
        ]);

        $lesson = Lesson::findOrFail($request->integer('lesson_id'));

        $data = $request->validate(['title' => $this->titleRules($lesson)], ['title.unique' => __('a5.topic_duplicate')]);

        $this->service->addTopic($lesson, $data['title']);

        return redirect()->route('lesson.topics.index', ['lesson_id' => $lesson->id])
            ->with('status', 'Topic added.');
    }

    public function edit(LessonTopic $topic)
    {
        return view('lesson::topics.form', ['topic' => $topic, 'lesson' => $topic->lesson]);
    }

    public function update(Request $request, LessonTopic $topic)
    {
        $data = $request->validate(['title' => $this->titleRules($topic->lesson, $topic)], ['title.unique' => __('a5.topic_duplicate')]);

        $topic->update($data);

        return redirect()->route('lesson.topics.index', ['lesson_id' => $topic->lesson_id])
            ->with('status', 'Topic updated.');
    }

    public function toggle(LessonTopic $topic)
    {
        $this->service->toggleTopic($topic);

        return back()->with('status', 'Topic updated.');
    }

    public function destroy(LessonTopic $topic)
    {
        $lessonId = $topic->lesson_id;

        $topic->delete();

        return redirect()->route('lesson.topics.index', ['lesson_id' => $lessonId])
            ->with('status', __('kit.trashed', ['name' => $topic->title]));
    }

    /**
     * A topic title can appear once in a lesson (case does not matter); a removed topic's title is
     * free to use again. Without this the same topic could be added twice and counted twice in
     * the lesson's progress.
     *
     * @return list<mixed>
     */
    private function titleRules(Lesson $lesson, ?LessonTopic $topic = null): array
    {
        return [
            'required', 'string', 'max:200',
            Rule::unique('lesson_topics', 'title')->where('lesson_id', $lesson->id)->whereNull('deleted_at')->ignore($topic?->id),
        ];
    }

    private function lessonOptions()
    {
        return Lesson::with(['schoolClass', 'section', 'subject'])->latest('id')->limit(500)->get()
            ->mapWithKeys(fn ($l) => [$l->id => $l->title.' — '.optional($l->schoolClass)->name.'/'.optional($l->section)->name.' · '.optional($l->subject)->name]);
    }
}
