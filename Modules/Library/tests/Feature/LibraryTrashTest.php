<?php

namespace Modules\Library\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Library\Models\Book;
use Modules\Library\Models\BookCategory;
use Modules\Library\Models\BookIssue;
use Modules\Library\Models\LibraryMember;
use Tests\TestCase;

/**
 * The system-wide trash contract for the Library (books, categories, members) plus the
 * circulation ledger: deleting an open loan gives its copy back to the shelf, Restore takes
 * it again (refused when no copy is free), and a collected fine pins the loan.
 */
class LibraryTrashTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->admin = $this->actingAsRole('super-admin');
    }

    private function user(): User
    {
        $this->n++;

        return User::create(['name' => "Reader $this->n", 'username' => "reader$this->n", 'password' => bcrypt('x'), 'is_active' => true]);
    }

    private function member(): LibraryMember
    {
        $u = $this->user();

        return LibraryMember::create(['user_id' => $u->id, 'member_no' => 'LM-'.$u->id, 'type' => 'staff', 'joined_on' => now(), 'is_active' => true]);
    }

    private function book(string $title = 'Physics', int $qty = 2): Book
    {
        return Book::create(['title' => $title, 'quantity' => $qty, 'available' => $qty, 'is_active' => true]);
    }

    /** Issue through the real endpoint so availability moves exactly as in production. */
    private function lend(Book $book, LibraryMember $member): BookIssue
    {
        $this->post(route('library.issue.store'), ['book_id' => $book->id, 'library_member_id' => $member->id])->assertSessionHasNoErrors();

        return BookIssue::where('book_id', $book->id)->where('library_member_id', $member->id)->latest('id')->firstOrFail();
    }

    /** @param callable(int):Model $make */
    private function assertTrashLifecycle(string $route, string $var, callable $make): void
    {
        [$a, $b, $c] = [$make(1), $make(2), $make(3)];

        $this->delete(route("$route.destroy", $a))->assertRedirect();
        $this->assertSoftDeleted($a);
        $this->get(route("$route.index"))->assertOk()->assertViewHas($var, fn ($p) => $p->total() === 2);
        $this->get(route("$route.index", ['trashed' => 1]))->assertOk()
            ->assertViewHas($var, fn ($p) => $p->total() === 1 && $p->first()->is($a));

        $this->post(route("$route.restore", $a->id))->assertRedirect();
        $this->assertNotSoftDeleted($a);

        $this->delete(route("$route.force", $b->id))->assertSessionHas('error');
        $this->assertNotNull($b::find($b->id));
        $b->delete();
        $this->delete(route("$route.force", $b->id))->assertSessionHas('status');
        $this->assertNull($b::withTrashed()->find($b->id));

        $this->post(route("$route.bulk"), ['action' => 'delete', 'ids' => [$a->id, $c->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($c);
        $this->post(route("$route.bulk"), ['action' => 'restore', 'ids' => [$a->id]]);
        $this->assertNotSoftDeleted($a);
        $this->post(route("$route.bulk"), ['action' => 'force', 'ids' => [$c->id]]);
        $this->assertNull($c::withTrashed()->find($c->id));
        $this->post(route("$route.bulk"), ['action' => 'delete'])->assertSessionHasErrors('ids');

        // a librarian can circulate books but not delete anything
        $this->actingAsRole('librarian');
        $this->delete(route("$route.destroy", $a))->assertForbidden();
        $this->post(route("$route.restore", $a->id))->assertForbidden();
        $this->delete(route("$route.force", $a->id))->assertForbidden();
        $this->post(route("$route.bulk"), ['action' => 'delete', 'ids' => [$a->id]])->assertForbidden();
        $this->actingAs($this->admin);
    }

    public function test_books_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle('library.books', 'books', fn ($i) => $this->book("Book $i"));
    }

    public function test_book_categories_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle('library.categories', 'categories', fn ($i) => BookCategory::create(['name' => "Category $i", 'is_active' => true]));
    }

    public function test_members_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle('library.members', 'members', fn ($i) => $this->member());
    }

    public function test_a_book_on_loan_and_a_member_holding_books_cannot_be_bulk_deleted(): void
    {
        $book = $this->book();
        $member = $this->member();
        $this->lend($book, $member);

        // A guard that refuses a record in a bulk delete skips it and says why (the shared ManagesTrash contract), it is not a form error.
        $this->post(route('library.books.bulk'), ['action' => 'delete', 'ids' => [$book->id]])->assertSessionHas('error');
        $this->post(route('library.members.bulk'), ['action' => 'delete', 'ids' => [$member->id]])->assertSessionHas('error');

        $this->assertNotSoftDeleted($book);
        $this->assertNotSoftDeleted($member);
    }

    public function test_a_trashed_book_cannot_be_restored_over_a_live_one_with_the_same_isbn(): void
    {
        $old = Book::create(['title' => 'Chemistry', 'isbn' => '9780000000099', 'quantity' => 1, 'available' => 1]);
        $old->delete();
        Book::create(['title' => 'Chemistry 2e', 'isbn' => '9780000000099', 'quantity' => 1, 'available' => 1]);

        $this->post(route('library.books.restore', $old->id))->assertSessionHasErrors('restore');
        $this->assertSoftDeleted($old);
    }

    public function test_deleting_an_open_loan_puts_the_copy_back_and_restore_takes_it_again(): void
    {
        $book = $this->book('Biology', 1);
        $member = $this->member();
        $issue = $this->lend($book, $member);
        $this->assertSame(0, $book->fresh()->available);

        $this->delete(route('library.issue.destroy', $issue))->assertSessionHas('status');
        $this->assertSoftDeleted($issue);
        $this->assertSame(1, $book->fresh()->available);

        $this->get(route('library.issue.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('open', fn ($p) => $p->total() === 1);

        $this->post(route('library.issue.restore', $issue->id))->assertSessionHas('status');
        $this->assertNotSoftDeleted($issue);
        $this->assertSame(0, $book->fresh()->available);

        // trash it, hand the only copy to somebody else: restoring it must be refused
        $this->delete(route('library.issue.destroy', $issue));
        $this->lend($book, $this->member());
        $this->post(route('library.issue.restore', $issue->id))->assertSessionHasErrors('restore');
        $this->assertSoftDeleted($issue);
        $this->assertSame(0, $book->fresh()->available);
    }

    public function test_deleting_a_returned_loan_does_not_touch_availability_and_force_delete_needs_the_trash(): void
    {
        $book = $this->book('Maths', 3);
        $issue = $this->lend($book, $this->member());
        $this->post(route('library.issue.return', $issue));
        $this->assertSame(3, $book->fresh()->available);

        $this->delete(route('library.issue.force', $issue->id))->assertSessionHas('error');
        $this->delete(route('library.issue.destroy', $issue))->assertSessionHas('status');
        $this->assertSame(3, $book->fresh()->available);

        $this->delete(route('library.issue.force', $issue->id))->assertSessionHas('status');
        $this->assertNull(BookIssue::withTrashed()->find($issue->id));
        $this->assertSame(3, $book->fresh()->available);
    }

    public function test_a_loan_whose_fine_was_collected_cannot_be_deleted(): void
    {
        $book = $this->book('History', 2);
        $issue = $this->lend($book, $this->member());
        $issue->update(['is_returned' => true, 'return_date' => now()->toDateString(), 'fine' => 20, 'fine_collected' => true, 'fine_collected_at' => now()]);

        $this->delete(route('library.issue.destroy', $issue))->assertSessionHas('error');
        $this->assertNotSoftDeleted($issue);
    }

    public function test_lists_are_paginated_numbered_and_carry_view_edit_delete(): void
    {
        foreach (range(1, 25) as $i) {
            $this->book(sprintf('Volume %02d', $i));
        }
        $one = Book::where('title', 'Volume 11')->first();

        $this->get(route('library.books.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertSee('Volume 11')
            ->assertDontSee('Volume 01')
            ->assertSee('Showing 11–20 of 25')
            ->assertSee('data-label="#">11</td>', false)
            ->assertSee(route('library.books.show', $one), false)
            ->assertSee(route('library.books.edit', $one), false)
            ->assertSee(route('library.books.destroy', $one), false);

        $this->get(route('library.books.index', ['q' => 'Volume 07']))->assertOk()->assertSee('Volume 07')->assertDontSee('Volume 08');
    }
}
