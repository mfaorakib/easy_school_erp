<?php

namespace Modules\Builder\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Builder\Models\Message;

/**
 * Admin inbox for Contact / Newsletter submissions.
 *
 * There is no separate delete permission for the inbox, so (as before) whoever may read it may
 * also clear it; every deletion is a move to the trash and can be undone.
 */
class MessageController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:builder.messages.view'),
        ];
    }

    protected function trashModel(): string
    {
        return Message::class;
    }

    protected function trashName($model): string
    {
        return (string) ($model->subject ?: $model->name ?: $model->email ?: '#'.$model->getKey());
    }

    public function index(Request $request)
    {
        $messages = $this->scopeTrash(Message::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'email', 'subject', 'body']))
            ->when(in_array($request->query('type'), ['contact', 'subscribe'], true), fn ($q) => $q->where('type', $request->query('type')))
            ->latest()
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        // Mark the current page of messages as read (not while browsing the trash).
        if (! $request->boolean('trashed')) {
            Message::whereIn('id', $messages->pluck('id'))->where('is_read', false)->update(['is_read' => true]);
        }

        return view('builder::messages.index', compact('messages'));
    }

    /** One message in full - the list only shows the start of a long one. */
    public function show(Message $message)
    {
        if (! $message->is_read) {
            $message->update(['is_read' => true]);
        }

        return view('builder::messages.show', compact('message'));
    }

    public function destroy(Message $message)
    {
        $message->delete();

        return redirect()->route('builder.messages.index')->with('status', __('kit.trashed', ['name' => $this->trashName($message)]));
    }
}
