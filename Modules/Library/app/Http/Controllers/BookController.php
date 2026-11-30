<?php

namespace Modules\Library\Http\Controllers;

use App\Core\Rules\UniqueScoped;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Library\Models\Book;
use Modules\Library\Models\BookCategory;

class BookController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:library.view', only: ['index', 'show', 'export']),
            new Middleware('permission:library.create', only: ['create', 'store']),
            new Middleware('permission:library.edit', only: ['edit', 'update']),
            new Middleware('permission:library.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request)
    {
        $books = Book::with('category')
            ->when($request->filled('q'), fn ($q) => $q->where(function ($q2) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q2->where('title', 'like', $term)
                    ->orWhere('author', 'like', $term)
                    ->orWhere('isbn', 'like', $term);
            }))
            ->orderBy('title')
            ->paginate(20)
            ->withQueryString();

        return view('library::books.index', ['books' => $books]);
    }

    /** Same query as index(), minus pagination — every matching book, not just the current page. */
    public function export(string $format, Request $request, TableExporter $exporter)
    {
        $books = Book::with('category')
            ->when($request->filled('q'), fn ($q) => $q->where(function ($q2) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q2->where('title', 'like', $term)
                    ->orWhere('author', 'like', $term)
                    ->orWhere('isbn', 'like', $term);
            }))
            ->orderBy('title')
            ->get();

        $headers = ['Title', 'Author', 'Category', 'Rack', 'Qty', __('ui.available')];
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

    public function create()
    {
        return view('library::books.form', ['book' => new Book, 'categories' => BookCategory::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['available'] = $data['quantity']; // new stock is fully available
        Book::create($data);

        return redirect()->route('library.books.index')->with('status', 'Book added.');
    }

    public function edit(Book $book)
    {
        return view('library::books.form', ['book' => $book, 'categories' => BookCategory::orderBy('name')->get()]);
    }

    public function update(Request $request, Book $book)
    {
        $data = $this->validated($request);
        // Keep available in step with quantity changes without going negative.
        $issued = $book->quantity - $book->available;
        $data['available'] = max(0, $data['quantity'] - $issued);
        $book->update($data);

        return redirect()->route('library.books.index')->with('status', 'Book updated.');
    }

    public function destroy(Book $book)
    {
        // Deleting a title that is still on loan leaves the loan pointing at a
        // book that no longer exists: the issue list showed the borrower with
        // a blank book name, and the return could not be matched to a title.
        $out = $book->openIssues()->count();
        if ($out > 0) {
            return redirect()->route('library.books.index')
                ->with('error', "This book cannot be deleted while {$out} cop".($out === 1 ? 'y is' : 'ies are').' still issued. Return '.($out === 1 ? 'it' : 'them').' first.');
        }

        $book->delete();

        return redirect()->route('library.books.index')->with('status', 'Book deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'author' => ['nullable', 'string', 'max:150'],
            'publisher' => ['nullable', 'string', 'max:150'],
            'isbn' => ['nullable', 'string', 'max:50',
                new UniqueScoped(Book::class, 'isbn', $request->route('book')?->id, 'A book with this ISBN is already in the library; add copies to it instead.')],
            'book_category_id' => ['nullable', 'integer', 'exists:book_categories,id'],
            'rack' => ['nullable', 'string', 'max:50'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
        ]);
    }
}
