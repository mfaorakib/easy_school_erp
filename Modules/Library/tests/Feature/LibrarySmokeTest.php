<?php

namespace Modules\Library\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Library\Models\Book;
use Modules\Library\Models\BookCategory;
use Modules\Library\Models\BookIssue;
use Modules\Library\Models\LibraryMember;
use Tests\TestCase;

/** Every index / create / show / edit page of the Library module renders for a super-admin. */
class LibrarySmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_library_page_renders(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $category = BookCategory::create(['name' => 'Science', 'is_active' => true]);
        $book = Book::create(['title' => 'Physics', 'author' => 'N. Bohr', 'isbn' => '9780000000001', 'book_category_id' => $category->id, 'quantity' => 3, 'available' => 2, 'price' => 350]);
        $user = User::create(['name' => 'Reader', 'username' => 'reader', 'password' => bcrypt('x'), 'is_active' => true]);
        $member = LibraryMember::create(['user_id' => $user->id, 'member_no' => 'LM-0001', 'type' => 'staff', 'joined_on' => now(), 'is_active' => true]);
        $open = BookIssue::create([
            'book_id' => $book->id, 'library_member_id' => $member->id,
            'issue_date' => now()->subDays(20)->toDateString(), 'due_date' => now()->subDays(6)->toDateString(), 'is_returned' => false,
        ]);
        $done = BookIssue::create([
            'book_id' => $book->id, 'library_member_id' => $member->id,
            'issue_date' => now()->subDays(40)->toDateString(), 'due_date' => now()->subDays(26)->toDateString(),
            'return_date' => now()->subDays(20)->toDateString(), 'is_returned' => true,
            'fine' => 30, 'fine_collected' => true, 'fine_collected_at' => now(),
        ]);

        $pages = [
            route('library.categories.index'), route('library.categories.create'),
            route('library.categories.show', $category), route('library.categories.edit', $category),
            route('library.books.index'), route('library.books.create'),
            route('library.books.show', $book), route('library.books.edit', $book),
            route('library.books.index', ['category_id' => $category->id, 'q' => 'Phys', 'trashed' => 1]),
            route('library.members.index'), route('library.members.create'),
            route('library.members.show', $member), route('library.members.edit', $member),
            route('library.issue.index'), route('library.issue.index', ['member_type' => 'staff', 'trashed' => 1]),
            route('library.issue.show', $open), route('library.issue.edit', $open), route('library.issue.show', $done),
            route('library.issue.history'), route('library.issue.history', ['status' => 'returned', 'book_id' => $book->id, 'trashed' => 1]),
            route('library.issue.fine-receipt', $done),
            route('library.books.export', ['format' => 'csv']),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }

        // a returned loan has nothing left to edit
        $this->get(route('library.issue.edit', $done))->assertNotFound();
    }
}
