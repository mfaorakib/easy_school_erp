<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Documents\Support\DefaultTemplates;

/**
 * Brings an EXISTING database up to the full set of default certificate and letter
 * templates (Testimonial, Bonafide, Date of Birth, Study, Merit, Participation,
 * Sports, Appreciation, Joining, Relieving, Salary, Warning, Promotion).
 *
 * Purely additive and safe to run any number of times:
 *  - inserts a template only when no template (live OR trashed) already carries that
 *    name, so a school's own copy - edited, renamed back, or deleted on purpose - is
 *    never touched or resurrected;
 *  - the four older defaults get the new wording (serial number, no more "Class Class 5")
 *    only while their stored body is still EXACTLY what the first release seeded;
 *    a template the school edited, even by one character, is left alone;
 *  - does nothing when the table is missing, or when it holds no templates at all: that
 *    is a fresh install, which DocumentsDatabaseSeeder fills (and a database that never
 *    ran the seeder should not suddenly grow thirteen templates behind its owner's back).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('certificate_templates') || ! DB::table('certificate_templates')->exists()) {
            return;
        }

        $now = now();
        $have = DB::table('certificate_templates')->pluck('name')->map(fn ($n) => mb_strtolower((string) $n))->all();

        foreach (DefaultTemplates::added() as $template) {
            if (in_array(mb_strtolower($template['name']), $have, true)) {
                continue;
            }

            DB::table('certificate_templates')->insert($template + ['is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            $have[] = mb_strtolower($template['name']);
        }

        // The compare is done here, byte for byte, not with SQL `=` (which ignores case and trailing spaces).
        $legacy = DefaultTemplates::legacyBodies();

        foreach (DefaultTemplates::existing() as $template) {
            $original = $legacy[$template['name']] ?? null;
            if ($original === null) {
                continue;
            }

            DB::table('certificate_templates')->where('name', $template['name'])->get(['id', 'body'])
                ->filter(fn ($row) => $row->body === $original)
                ->each(fn ($row) => DB::table('certificate_templates')->where('id', $row->id)->update(['body' => $template['body'], 'updated_at' => $now]));
        }
    }

    public function down(): void
    {
        // Data only, and the school may have edited it since: nothing to undo.
    }
};
