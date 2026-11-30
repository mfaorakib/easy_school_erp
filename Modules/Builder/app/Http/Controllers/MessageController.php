<?php

namespace Modules\Builder\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Builder\Models\Message;

/** Admin inbox for Contact / Newsletter submissions. */
class MessageController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:builder.messages.view'),
        ];
    }

    public function index()
    {
        $messages = Message::latest()->paginate(20);

        // Mark the current page of messages as read.
        Message::whereIn('id', $messages->pluck('id'))->where('is_read', false)->update(['is_read' => true]);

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

        return redirect()->route('builder.messages.index')->with('status', 'Message deleted.');
    }
}
