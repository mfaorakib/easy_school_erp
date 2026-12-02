<?php

namespace Modules\Communication\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Communication\Models\Broadcast;
use Modules\Communication\Models\MessageTemplate;
use Modules\Communication\Services\BroadcastService;

/**
 * "Send message": compose, preview who it reaches, send, and read the log of what went out.
 *
 * Preview comes first on purpose. With push there is no delivery report from a gateway, so the honest
 * numbers (how many have a login, how many turned notifications on, how many students nobody can reach)
 * are shown BEFORE sending, when they can still change what the school does.
 */
class BroadcastController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        // The same permission that lets someone post to the notice board lets them message people.
        return [new Middleware('permission:communication.notices')];
    }

    public function __construct(private readonly BroadcastService $service) {}

    public function index(Request $request)
    {
        $broadcasts = Broadcast::query()->with('sender:id,name')
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'body']))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('communication::broadcasts.index', compact('broadcasts'));
    }

    public function create(Request $request)
    {
        $template = $request->integer('template') ? MessageTemplate::active()->find($request->integer('template')) : null;

        return view('communication::broadcasts.create', $this->formData([
            'audience' => old('audience', $request->query('audience', 'guardians')),
            'title' => old('title', $template?->title),
            'body' => old('body', $template?->body),
            'preview' => null,
        ]));
    }

    /** Re-shows the form with the reach numbers; nothing is sent. */
    public function preview(Request $request)
    {
        [$audience, $params, $title, $body] = $this->validated($request);

        return view('communication::broadcasts.create', $this->formData([
            'audience' => $audience, 'title' => $title, 'body' => $body,
            'preview' => $this->service->preview($audience, $params, $title, $body),
        ]));
    }

    public function store(Request $request)
    {
        [$audience, $params, $title, $body] = $this->validated($request);

        $broadcast = $this->service->send($audience, $params, $title, $body, $request->user()->id);

        return redirect()->route('communication.broadcasts.show', $broadcast)
            ->with('status', __('bc.sent_to', ['n' => $broadcast->recipient_count]));
    }

    public function show(Request $request, Broadcast $broadcast)
    {
        $broadcast->load('sender:id,name');

        $recipients = $broadcast->recipients()->with('user:id,name')
            ->when($request->filled('q'), fn ($q) => $q->whereHas('user', fn ($u) => $u->where('name', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $request->query('q')).'%')))
            ->orderBy('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('communication::broadcasts.show', compact('broadcast', 'recipients'));
    }

    /** @return array{0:string, 1:array<string,mixed>, 2:string, 3:string} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'audience' => ['required', Rule::in(BroadcastService::AUDIENCES)],
            'class_id' => ['required_if:audience,class', 'nullable', 'integer', 'exists:classes,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'min_due' => ['nullable', 'numeric', 'min:0.01', 'max:9999999'],
            'date' => ['nullable', 'date', 'after:1999-12-31', 'before:2101-01-01'],
            'title' => ['required', 'string', 'max:120'],
            // A push shows only a few lines; a long text is cut off on the phone, so cap it here.
            'body' => ['required', 'string', 'max:500'],
        ]);

        // A {placeholder} this audience cannot fill would be sent as the literal text "{due}".
        $unknown = BroadcastService::unknownPlaceholders($data['audience'], $data['title'].' '.$data['body']);
        if ($unknown) {
            throw ValidationException::withMessages([
                'body' => __('bc.bad_placeholders', ['list' => '{'.implode('}, {', $unknown).'}', 'ok' => '{'.implode('}, {', BroadcastService::placeholdersFor($data['audience'])).'}']),
            ]);
        }

        // Keep only the settings that audience actually uses, so the log does not carry stale choices.
        $params = match ($data['audience']) {
            'class' => ['class_id' => (int) $data['class_id'], 'section_id' => $data['section_id'] ?? null],
            'fee_due' => ['min_due' => (float) ($data['min_due'] ?? 1)],
            'absent' => ['date' => $data['date'] ?? now()->toDateString()],
            default => [],
        };

        return [$data['audience'], array_filter($params, fn ($v) => $v !== null), trim($data['title']), trim($data['body'])];
    }

    /** @param array<string,mixed> $extra */
    private function formData(array $extra): array
    {
        return $extra + [
            'audiences' => collect(BroadcastService::AUDIENCES)->mapWithKeys(fn ($a) => [$a => __('bc.aud_'.$a)])->all(),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'templates' => MessageTemplate::active()->orderBy('name')->pluck('name', 'id'),
            'placeholders' => collect(BroadcastService::AUDIENCES)->mapWithKeys(fn ($a) => [$a => BroadcastService::placeholdersFor($a)])->all(),
        ];
    }
}
