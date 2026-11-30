<?php

namespace Modules\Builder\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Builder\Models\Message;

/** Captures public Contact / Newsletter section submissions. No auth. */
class ContactController extends Controller
{
    public function submit(Request $request)
    {
        $type = $request->input('type') === 'subscribe' ? 'subscribe' : 'contact';

        return $type === 'subscribe' ? $this->subscribe($request) : $this->contact($request);
    }

    private function contact(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        if ($validator->fails()) {
            // Errors go in their own bag, and the visitor lands back on the form
            // with what they typed: the Contact and Newsletter sections can share
            // a page, and neither should show the other's problems.
            return redirect($this->formUrl($request, 'cms-contact'))
                ->withErrors($validator, 'contact')
                ->withInput($request->except('_token'));
        }

        Message::create($validator->validated() + ['type' => 'contact']);

        return redirect($this->formUrl($request, 'cms-contact'))
            ->with('cms_sent', __('ui.message_sent_ok'))
            ->with('cms_sent_type', 'contact');
    }

    private function subscribe(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:255'],
        ]);

        if ($validator->fails()) {
            return redirect($this->formUrl($request, 'cms-newsletter'))
                ->withErrors($validator, 'subscribe')
                ->withInput($request->except('_token'));
        }

        $email = Str::lower(trim($validator->validated()['email']));

        // Case-insensitive: Name@x.com and name@x.com are the same subscriber.
        // The visitor gets the same thanks either way, so the form can't be used
        // to find out who is already on the list.
        $exists = Message::where('type', 'subscribe')->whereRaw('LOWER(email) = ?', [$email])->exists();

        if (! $exists) {
            Message::create(['type' => 'subscribe', 'email' => $email]);
        }

        return redirect($this->formUrl($request, 'cms-newsletter'))
            ->with('cms_sent', __('ui.subscribed_ok'))
            ->with('cms_sent_type', 'subscribe');
    }

    /**
     * The page the form was on, jumping to the form itself so the message or
     * error is in view rather than somewhere off-screen above it. Only this
     * site's own pages are honoured, so the Referer can't be used to bounce a
     * visitor elsewhere.
     */
    private function formUrl(Request $request, string $anchor): string
    {
        $previous = (string) url()->previous();
        $base = parse_url($previous, PHP_URL_HOST) === $request->getHost()
            ? (string) strtok($previous, '#')
            : url('/');

        return $base.'#'.$anchor;
    }
}
