<?php

namespace Modules\DownloadCenter\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\DownloadCenter\Models\DownloadContent;
use Tests\TestCase;

/** Found in the browser: a content entry with no file and no link saved, leaving students a title with nothing to open. */
class ContentNeedsSomethingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        Storage::fake('local'); // uploads go to the private disk
    }

    public function test_an_entry_with_neither_file_nor_link_is_refused(): void
    {
        $this->post('/downloadcenter/contents', ['title' => 'Empty', 'is_published' => 1])->assertSessionHasErrors('file');

        $this->assertSame(0, DownloadContent::count());
    }

    public function test_a_link_alone_is_enough(): void
    {
        $this->post('/downloadcenter/contents', ['title' => 'Link', 'external_url' => 'https://example.com/syllabus'])->assertSessionHasNoErrors();

        $this->assertSame(1, DownloadContent::count());
    }

    public function test_a_file_alone_is_enough(): void
    {
        $this->post('/downloadcenter/contents', ['title' => 'File', 'file' => UploadedFile::fake()->create('syllabus.pdf', 10, 'application/pdf')])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, DownloadContent::count());
    }

    public function test_editing_an_entry_that_has_a_file_does_not_need_it_again(): void
    {
        $this->post('/downloadcenter/contents', ['title' => 'File', 'file' => UploadedFile::fake()->create('syllabus.pdf', 10, 'application/pdf')]);
        $content = DownloadContent::first();

        $this->put("/downloadcenter/contents/{$content->id}", ['title' => 'File renamed'])->assertSessionHasNoErrors();

        $this->assertSame('File renamed', $content->fresh()->title);
    }
}
