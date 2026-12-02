<?php

namespace Modules\Library\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Library\Models\Book;
use Modules\Library\Models\BookIssue;
use Modules\Library\Models\LibraryMember;
use Tests\TestCase;

/** QA LIB-1 (due date), M-10 / M-11 (member form), VAL-1 (number caps) for the Library. */
class LibraryRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function member(string $name = 'Reader'): LibraryMember
    {
        $u = User::create(['name' => $name, 'username' => strtolower($name).'-u', 'password' => bcrypt('x'), 'is_active' => true]);

        return LibraryMember::create(['user_id' => $u->id, 'member_no' => 'LM-'.$u->id, 'type' => 'staff', 'joined_on' => now(), 'is_active' => true]);
    }

    public function test_LIB1_a_due_date_must_be_within_a_year_and_not_in_the_past(): void
    {
        $book = Book::create(['title' => 'Physics', 'quantity' => 3, 'available' => 3]);
        $member = $this->member();
        $base = ['book_id' => $book->id, 'library_member_id' => $member->id];

        $this->post('/library/issue', $base + ['due_date' => '2090-01-01'])->assertSessionHasErrors('due_date');
        $this->post('/library/issue', $base + ['due_date' => date('Y-m-d', strtotime('-1 day'))])->assertSessionHasErrors('due_date');
        $this->assertSame(0, BookIssue::count());
        $this->assertSame(3, $book->fresh()->available);

        $this->post('/library/issue', $base + ['due_date' => date('Y-m-d', strtotime('+10 days'))])->assertSessionHasNoErrors();
        $this->assertSame(1, BookIssue::count());
    }

    public function test_LIB1_an_open_loans_due_date_can_be_corrected_but_only_within_the_same_limits(): void
    {
        $book = Book::create(['title' => 'Physics', 'quantity' => 3, 'available' => 3]);
        $this->post('/library/issue', ['book_id' => $book->id, 'library_member_id' => $this->member()->id]);
        $issue = BookIssue::first();

        $this->put(route('library.issue.update', $issue), ['due_date' => '2090-01-01'])->assertSessionHasErrors('due_date');

        $new = date('Y-m-d', strtotime('+30 days'));
        $this->put(route('library.issue.update', $issue), ['due_date' => $new])->assertSessionHasNoErrors();
        $this->assertSame($new, $issue->fresh()->due_date->toDateString());
    }

    public function test_M11_the_member_create_page_exists_and_M10_offers_the_users_in_a_select(): void
    {
        $taken = $this->member('Taken');
        User::create(['name' => 'Candidate One', 'username' => 'cand1', 'password' => bcrypt('x'), 'is_active' => true]);

        $this->get('/library/members/create')->assertOk()
            // a real <select> (the kit upgrades every select to a searchable dropdown) listing only non-members
            ->assertSee('name="user_id"', false)
            ->assertSee('Candidate One')
            ->assertDontSee('Taken (');
    }

    public function test_adding_a_member_works_once_and_a_trashed_membership_must_be_restored_instead(): void
    {
        $user = User::create(['name' => 'Newbie', 'username' => 'newbie', 'password' => bcrypt('x'), 'is_active' => true]);

        $this->post('/library/members', ['user_id' => $user->id])->assertSessionHasNoErrors();
        $member = LibraryMember::first();
        $this->assertSame('LM-'.str_pad((string) $member->id, 4, '0', STR_PAD_LEFT), $member->member_no);

        $this->post('/library/members', ['user_id' => $user->id])->assertSessionHasErrors('user_id');

        $this->delete(route('library.members.destroy', $member));
        $this->post('/library/members', ['user_id' => $user->id])->assertSessionHasErrors('user_id');
        $this->get('/library/members/create')->assertOk()->assertDontSee('Newbie');

        $this->post(route('library.members.restore', $member->id));
        $this->assertNotSoftDeleted($member);
    }

    public function test_a_member_can_be_edited(): void
    {
        $member = $this->member();

        $this->put(route('library.members.update', $member), ['type' => 'student', 'joined_on' => '2025-01-10', 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertSame('student', $member->fresh()->type);
        $this->assertFalse($member->fresh()->is_active);

        $this->put(route('library.members.update', $member), ['type' => 'alien'])->assertSessionHasErrors('type');
    }

    public function test_VAL1_book_numbers_are_capped(): void
    {
        $this->post('/library/books', ['title' => 'A', 'quantity' => 100001])->assertSessionHasErrors('quantity');
        $this->post('/library/books', ['title' => 'A', 'quantity' => 0])->assertSessionHasErrors('quantity');
        $this->post('/library/books', ['title' => 'A', 'quantity' => 1, 'price' => 10000000])->assertSessionHasErrors('price');
        $this->assertSame(0, Book::count());
    }
}
