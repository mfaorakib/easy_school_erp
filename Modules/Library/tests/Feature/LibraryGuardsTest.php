<?php

namespace Modules\Library\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Library\Models\Book;
use Modules\Library\Models\BookIssue;
use Modules\Library\Models\LibraryMember;
use Tests\TestCase;

/**
 * Found in the browser: a book that was still issued could be deleted (the
 * borrower then showed against a blank title), and an oversized quantity or
 * price died with a 500 instead of a field error.
 */
class LibraryGuardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    /** @return array{0:Book,1:LibraryMember,2:BookIssue} */
    private function issueOut(): array
    {
        $book = Book::create(['title' => 'Physics', 'quantity' => 2, 'available' => 1]);
        $user = User::create(['name' => 'Reader', 'username' => 'reader', 'password' => bcrypt('x'), 'is_active' => true]);
        $member = LibraryMember::create(['user_id' => $user->id, 'member_no' => 'LM-1', 'type' => 'staff', 'joined_on' => now(), 'is_active' => true]);
        $issue = BookIssue::create([
            'book_id' => $book->id, 'library_member_id' => $member->id,
            'issue_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(), 'is_returned' => false,
        ]);

        return [$book, $member, $issue];
    }

    public function test_a_book_that_is_out_on_loan_cannot_be_deleted(): void
    {
        [$book] = $this->issueOut();

        $this->delete("/library/books/{$book->id}")->assertSessionHas('error');

        $this->assertNull($book->fresh()->deleted_at);
    }

    public function test_a_book_can_be_deleted_once_it_is_back(): void
    {
        [$book, , $issue] = $this->issueOut();
        $issue->update(['is_returned' => true, 'return_date' => now()->toDateString()]);

        $this->delete("/library/books/{$book->id}")->assertSessionHas('status');

        $this->assertNotNull(Book::withTrashed()->find($book->id)->deleted_at);
    }

    public function test_a_member_still_holding_a_book_cannot_be_removed(): void
    {
        [, $member] = $this->issueOut();

        $this->delete("/library/members/{$member->id}")->assertSessionHas('error');

        $this->assertNull($member->fresh()->deleted_at);
    }

    public function test_an_oversized_quantity_is_a_field_error_not_a_500(): void
    {
        $this->post('/library/books', ['title' => 'Many', 'quantity' => 99999999999])->assertSessionHasErrors('quantity');

        $this->assertSame(0, Book::count());
    }

    public function test_an_oversized_price_is_a_field_error_not_a_500(): void
    {
        $this->post('/library/books', ['title' => 'Dear', 'quantity' => 1, 'price' => 99999999999])->assertSessionHasErrors('price');

        $this->assertSame(0, Book::count());
    }

    public function test_a_normal_book_still_saves(): void
    {
        $this->post('/library/books', ['title' => 'Normal', 'quantity' => 5, 'price' => 350])->assertSessionHasNoErrors();

        $this->assertSame(1, Book::count());
    }

    public function test_the_same_isbn_cannot_be_entered_twice(): void
    {
        $this->post('/library/books', ['title' => 'Physics', 'quantity' => 2, 'isbn' => '9780000000001'])->assertSessionHasNoErrors();
        $this->post('/library/books', ['title' => 'Physics again', 'quantity' => 1, 'isbn' => '9780000000001'])->assertSessionHasErrors('isbn');

        $this->assertSame(1, Book::count());
    }

    public function test_books_without_an_isbn_do_not_clash_with_each_other(): void
    {
        $this->post('/library/books', ['title' => 'Notes A', 'quantity' => 1])->assertSessionHasNoErrors();
        $this->post('/library/books', ['title' => 'Notes B', 'quantity' => 1])->assertSessionHasNoErrors();

        $this->assertSame(2, Book::count());
    }
}
