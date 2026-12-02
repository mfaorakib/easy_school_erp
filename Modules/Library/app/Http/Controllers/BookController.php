<?php

namespace Modules\Library\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\UniqueScoped;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Library\Models\Book;
use Modules\Library\Models\BookCategory;

class BookController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:library.view', only: ['index', 'show', 'export']),
            new Middleware('permission:library.create', only: ['create', 'store']),
            new Middleware('permission:library.edit', only: ['edit', 'update']),
            new Middleware('permission:library.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Book::class;
    }

    /** The filters shared by the list and its export, so "export" always matches what the page shows. */
    private function filtered(Builder $query, Request $request): Builder
    {
        return $query
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'author', 'isbn', 'publisher', 'rack']))
            ->when($request->filled('category_id'), fn ($q) => $q->where('book_category_id', (int) $request->input('category_id')));
    }

    public function index(Request $request)
    {
        $books = $this->filtered($this->scopeTrash(Book::with('category'), $request), $request)
            ->orderBy('title')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('library::books.index', [
            'books' => $books,
            'categories' => BookCategory::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    /** Same query as index(), minus pagination — every matching book, not just the current page. */
    public function export(string $format, Request $request, TableExporter $exporter)
    {
        $books = $this->filtered(Book::with('category'), $request)->orderBy('title')->get();

        $headers = [__('a7.title'), __('a7.author'), __('ui.category'), __('a7.rack'), __('ui.quantity'), __('ui.available')];
        $rows = $books->map(fn ($b) => [
            $b->title,
            $b->author,
            optional($b->category)->name,
            $b->rack,
            $b->quantity,
            $b->available,
        ])->all();

        return match ($format) {
            'csv' => $exporter->csv('Books', $headers, $rows),
            'excel' => $exporter->excel('Books', $headers, $rows),
            'pdf' => $exporter->pdf('Books', $headers, $rows),
            default => abort(404),
        };
    }

    public function show(Book $book)
    {
        $book->load('category');

        return view('library::books.show', [
            'book' => $book,
            'loans' => $book->issues()->with('member.user')->latest('issue_date')->latest('id')->paginate(10)->withQueryString(),
        ]);
    }

    public function create()
    {
        return view('library::books.form', ['book' => new Book(['quantity' => 1, 'is_active' => true]), 'categories' => $this->categories()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['available'] = $data['quantity']; // new stock is fully available
        $book = Book::create($data);

        return redirect()->route('library.books.index')->with('status', __('a7.created', ['name' => $book->title]));
    }

    public function edit(Book $book)
    {
        return view('library::books.form', ['book' => $book, 'categories' => $this->categories($book)]);
    }

    public function update(Request $request, Book $book)
    {
        $data = $this->validated($request);
        // Keep available in step with quantity changes without going negative.
        $issued = $book->quantity - $book->available;
        $data['available'] = max(0, $data['quantity'] - $issued);
        $book->update($data);

        return redirect()->route('library.books.index')->with('status', __('a7.updated', ['name' => $book->title]));
    }

    public function destroy(Book $book)
    {
        // Deleting a title that is still on loan leaves the loan pointing at a
        // book that no longer exists: the issue list showed the borrower with
        // a blank book name, and the return could not be matched to a title.
        if ($message = $this->onLoanMessage($book)) {
            return redirect()->route('library.books.index')->with('error', $message);
        }

        $book->delete();

        return redirect()->route('library.books.index')->with('status', __('kit.trashed', ['name' => $book->title]));
    }

    /** Same guard as destroy(): a title that is still on loan stays. */
    protected function bulkDelete(Model $model): void
    {
        if ($message = $this->onLoanMessage($model)) {
            throw ValidationException::withMessages(['ids' => $message]);
        }

        $model->delete();
    }

    protected function trashName(Model $model): string
    {
        return (string) $model->title;
    }

    private function onLoanMessage(Book $book): ?string
    {
        $out = $book->openIssues()->count();

        return $out > 0
            ? "This book cannot be deleted while {$out} cop".($out === 1 ? 'y is' : 'ies are').' still issued. Return '.($out === 1 ? 'it' : 'them').' first.'
            : null;
    }

    private function categories(?Book $book = null)
    {
        return BookCategory::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $book?->book_category_id))->orderBy('name')->pluck('name', 'id');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'author' => ['nullable', 'string', 'max:150'],
            'publisher' => ['nullable', 'string', 'max:150'],
            'isbn' => ['nullable', 'string', 'max:50',
                new UniqueScoped(Book::class, 'isbn', $request->route('book')?->id, 'A book with this ISBN is already in the library; add copies to it instead.')],
            'book_category_id' => ['nullable', 'integer', Rule::exists('book_categories', 'id')->whereNull('deleted_at')],
            'rack' => ['nullable', 'string', 'max:50'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
        ]);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
