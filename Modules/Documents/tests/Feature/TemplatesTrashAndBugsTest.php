<?php

namespace Modules\Documents\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Documents\Models\CertificateTemplate;
use Modules\Documents\Models\IdCardTemplate;
use Tests\TestCase;

/**
 * ID card and certificate templates: the system-wide trash contract, plus the QA bugs
 * XS-1 (script in a template body), CERT-1 (delete message, unknown placeholder, duplicate
 * name) and M-11 (/documents/certificates/create 404).
 */
class TemplatesTrashAndBugsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        Storage::fake('public');
        $this->actingAsRole('super-admin');
    }

    private function cert(string $name = 'Zebra certificate', string $body = '<p>Hello {{name}}</p>'): CertificateTemplate
    {
        return CertificateTemplate::create(['name' => $name, 'holder_type' => 'student', 'body' => $body, 'orientation' => 'landscape', 'is_active' => true]);
    }

    private function idCard(string $name = 'Zebra card'): IdCardTemplate
    {
        return IdCardTemplate::create(['name' => $name, 'holder_type' => 'student', 'background_color' => '#4f46e5', 'text_color' => '#ffffff', 'orientation' => 'portrait', 'is_active' => true]);
    }

    /** @return array<string,mixed> a valid certificate form post */
    private function certForm(array $over = []): array
    {
        return $over + ['name' => 'Merit', 'holder_type' => 'student', 'orientation' => 'landscape', 'body' => '<p>{{name}} passed</p>', 'is_active' => '1'];
    }

    // ---------------------------------------------------------------- trash contract

    public function test_certificate_template_lifecycle(): void
    {
        $t = $this->cert();

        $this->delete(route('documents.certificateTemplates.destroy', $t))->assertRedirect();
        $this->assertSoftDeleted($t);
        $this->get(route('documents.certificateTemplates.index'))->assertViewHas('templates', fn ($p) => $p->total() === 0);
        $this->get(route('documents.certificateTemplates.index', ['trashed' => 1]))->assertViewHas('templates', fn ($p) => $p->total() === 1 && $p->first()->is($t));

        $this->post(route('documents.certificateTemplates.restore', $t->id))->assertRedirect();
        $this->assertNotSoftDeleted($t);

        $this->delete(route('documents.certificateTemplates.force', $t->id))->assertSessionHas('error');
        $t->delete();
        $this->delete(route('documents.certificateTemplates.force', $t->id))->assertSessionHas('status');
        $this->assertNull(CertificateTemplate::withTrashed()->find($t->id));
    }

    public function test_id_card_template_lifecycle(): void
    {
        $t = $this->idCard();

        $this->delete(route('documents.idCardTemplates.destroy', $t))->assertRedirect();
        $this->assertSoftDeleted($t);
        $this->get(route('documents.idCardTemplates.index', ['trashed' => 1]))->assertViewHas('templates', fn ($p) => $p->total() === 1);

        $this->post(route('documents.idCardTemplates.restore', $t->id))->assertRedirect();
        $this->assertNotSoftDeleted($t);

        $t->delete();
        $this->delete(route('documents.idCardTemplates.force', $t->id))->assertSessionHas('status');
        $this->assertNull(IdCardTemplate::withTrashed()->find($t->id));
    }

    public function test_bulk_actions(): void
    {
        $a = $this->cert('A');
        $b = $this->cert('B');

        $this->post(route('documents.certificateTemplates.bulk'), ['action' => 'delete', 'ids' => [$a->id, $b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);

        $this->post(route('documents.certificateTemplates.bulk'), ['action' => 'restore', 'ids' => [$a->id]]);
        $this->assertNotSoftDeleted($a);

        $this->post(route('documents.certificateTemplates.bulk'), ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull(CertificateTemplate::withTrashed()->find($b->id));

        $this->post(route('documents.idCardTemplates.bulk'), ['action' => 'delete'])->assertSessionHasErrors('ids');
    }

    public function test_lists_are_paginated_searchable_and_numbered(): void
    {
        foreach (range(1, 25) as $i) {
            $this->cert(sprintf('Cert %02d', $i));
            $this->idCard(sprintf('Card %02d', $i));
        }

        $this->get(route('documents.certificateTemplates.index', ['per_page' => 10, 'page' => 2]))->assertOk()->assertSee('Showing 11–20 of 25');
        $this->get(route('documents.certificateTemplates.index', ['q' => 'Cert 07']))->assertOk()->assertSee('Cert 07')->assertDontSee('Cert 08');
        $this->get(route('documents.idCardTemplates.index', ['per_page' => 10, 'page' => 3]))->assertOk()->assertSee('Showing 21–25 of 25');
    }

    public function test_a_user_without_template_permission_is_refused(): void
    {
        $t = $this->cert();
        $c = $this->idCard();
        $this->actingAsRole('teacher'); // no documents.templates.*

        $this->get(route('documents.certificateTemplates.index'))->assertForbidden();
        $this->delete(route('documents.certificateTemplates.destroy', $t))->assertForbidden();
        $this->post(route('documents.certificateTemplates.restore', $t->id))->assertForbidden();
        $this->delete(route('documents.certificateTemplates.force', $t->id))->assertForbidden();
        $this->post(route('documents.idCardTemplates.bulk'), ['action' => 'delete', 'ids' => [$c->id]])->assertForbidden();
    }

    public function test_forever_deleting_a_template_removes_its_artwork(): void
    {
        $this->post(route('documents.certificateTemplates.store'), $this->certForm([
            'header_image' => UploadedFile::fake()->image('head.png'),
        ]))->assertSessionHasNoErrors();
        $t = CertificateTemplate::firstOrFail();
        Storage::disk('public')->assertExists($t->header_image_path);

        $t->delete();
        $path = $t->header_image_path;
        $this->delete(route('documents.certificateTemplates.force', $t->id))->assertSessionHas('status');

        Storage::disk('public')->assertMissing($path);
    }

    // ---------------------------------------------------------------------- CERT-1

    public function test_deleting_a_certificate_template_says_it_was_trashed_not_saved(): void
    {
        $t = $this->cert('Merit');

        $this->delete(route('documents.certificateTemplates.destroy', $t))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Merit') && str_contains(strtolower($m), 'trash') && ! str_contains($m, 'saved'));
    }

    public function test_an_unknown_placeholder_is_refused_with_its_name(): void
    {
        $this->post(route('documents.certificateTemplates.store'), $this->certForm(['body' => '<p>Dear {{student_name}}, {{ name }}</p>']))
            ->assertSessionHasErrors('body');
        $this->assertStringContainsString('{{student_name}}', session('errors')->first('body'));

        $this->assertSame(0, CertificateTemplate::count());

        $this->post(route('documents.certificateTemplates.store'), $this->certForm(['body' => '<p>Dear {{ name }} of {{class}}</p>']))->assertSessionHasNoErrors();
        $this->assertSame(1, CertificateTemplate::count());
    }

    public function test_a_duplicate_template_name_is_refused(): void
    {
        $this->cert('Merit');
        $this->post(route('documents.certificateTemplates.store'), $this->certForm(['name' => 'Merit']))->assertSessionHasErrors('name');
        $this->assertSame(1, CertificateTemplate::count());

        // a trashed one still owns the name (a restore would otherwise bring back a twin)
        CertificateTemplate::first()->delete();
        $this->post(route('documents.certificateTemplates.store'), $this->certForm(['name' => 'Merit']))->assertSessionHasErrors('name');

        // renaming a template to its own name is fine
        $other = $this->cert('Other');
        $this->put(route('documents.certificateTemplates.update', $other), $this->certForm(['name' => 'Other']))->assertSessionHasNoErrors();

        $this->idCard('Card');
        $this->post(route('documents.idCardTemplates.store'), ['name' => 'Card', 'holder_type' => 'student', 'orientation' => 'portrait', 'background_color' => '#000000', 'text_color' => '#ffffff'])
            ->assertSessionHasErrors('name');
    }

    // ----------------------------------------------------------------------- XS-1

    public function test_script_and_event_handlers_are_stripped_when_a_template_is_saved(): void
    {
        $this->post(route('documents.certificateTemplates.store'), $this->certForm([
            'body' => '<p onclick="steal()">Dear {{name}}</p><script>window.__x=1</script><img src=x onerror=alert(1)><a href="javascript:alert(2)">link</a>',
        ]))->assertSessionHasNoErrors();

        $body = CertificateTemplate::firstOrFail()->body;

        $this->assertStringNotContainsString('<script', $body);
        $this->assertStringNotContainsString('onerror', $body);
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringNotContainsString('javascript:', $body);
        $this->assertStringContainsString('{{name}}', $body); // placeholders and ordinary markup survive
        $this->assertStringContainsString('Dear', $body);
    }

    public function test_a_script_already_in_an_older_template_is_removed_when_it_is_printed(): void
    {
        // A row saved before sanitising existed: written straight to the table.
        $t = $this->cert('Legacy', '<p>Dear {{name}}</p><script>window.__x=1</script><img src=x onerror=alert(1)>');

        $placement = $this->classAndSection();
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Ann', 'guardian_name' => 'Mum', 'guardian_mobile' => '01711000010'] + $placement);

        $html = $this->post(route('documents.certificates.generate'), ['template_id' => $t->id, 'holder_ids' => [$student->id]])
            ->assertOk()->getContent();

        $this->assertStringNotContainsString('window.__x', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringContainsString('Dear', $html);

        // and the preview screen too
        $this->post(route('documents.certificateTemplates.preview'), $this->certForm(['template_id' => $t->id, 'body' => $t->body]))
            ->assertOk()->assertDontSee('window.__x', false)->assertDontSee('onerror', false);
    }

    public function test_a_holder_name_is_escaped_not_run_as_markup(): void
    {
        $t = $this->cert('Plain', '<p>Dear {{name}}</p>');
        $placement = $this->classAndSection();
        $student = app(StudentAdmissionService::class)->admit(['first_name' => '<img src=x onerror=alert(1)>', 'guardian_name' => 'Mum', 'guardian_mobile' => '01711000010'] + $placement);

        $this->post(route('documents.certificates.generate'), ['template_id' => $t->id, 'holder_ids' => [$student->id]])
            ->assertOk()
            ->assertDontSee('<img src=x onerror=alert(1)>', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false);
    }

    // ----------------------------------------------------------------------- M-11

    public function test_certificates_create_and_id_cards_create_go_to_the_screen_instead_of_404(): void
    {
        $this->get('/documents/certificates/create')->assertRedirect(route('documents.certificates.index'));
        $this->get('/documents/id-cards/create')->assertRedirect(route('documents.idCards.index'));
    }

    // ----------------------------------------------------------------------- VAL-1

    public function test_template_fields_are_bounded(): void
    {
        $this->post(route('documents.certificateTemplates.store'), $this->certForm(['accent_color' => 'red; background:url(x)']))->assertSessionHasErrors('accent_color');
        $this->post(route('documents.certificateTemplates.store'), $this->certForm(['document_prefix' => 'TC{x}']))->assertSessionHasErrors('document_prefix');
        $this->post(route('documents.certificateTemplates.store'), $this->certForm(['body' => str_repeat('x', 20001)]))->assertSessionHasErrors('body');

        $card = ['name' => 'C', 'holder_type' => 'student', 'orientation' => 'portrait', 'background_color' => '#000000', 'text_color' => '#ffffff'];
        $this->post(route('documents.idCardTemplates.store'), ['background_color' => 'javascript:1'] + $card)->assertSessionHasErrors('background_color');
        $this->post(route('documents.idCardTemplates.store'), ['fields' => ['nonsense']] + $card)->assertSessionHasErrors('fields.0');
        $this->post(route('documents.idCardTemplates.store'), ['back_note' => str_repeat('x', 1001)] + $card)->assertSessionHasErrors('back_note');
    }

    public function test_every_template_page_renders(): void
    {
        $c = $this->cert('Page cert');
        $i = $this->idCard('Page card');

        foreach ([
            route('documents.certificateTemplates.index'),
            route('documents.certificateTemplates.index', ['trashed' => 1]),
            route('documents.certificateTemplates.create'),
            route('documents.certificateTemplates.show', $c),
            route('documents.certificateTemplates.edit', $c),
            route('documents.idCardTemplates.index'),
            route('documents.idCardTemplates.index', ['trashed' => 1]),
            route('documents.idCardTemplates.create'),
            route('documents.idCardTemplates.show', $i),
            route('documents.idCardTemplates.edit', $i),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
