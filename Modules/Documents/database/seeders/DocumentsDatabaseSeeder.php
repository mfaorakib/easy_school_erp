<?php

namespace Modules\Documents\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Modules\Documents\Models\CertificateTemplate;
use Modules\Documents\Models\IdCardTemplate;
use Modules\Documents\Support\DefaultTemplates;

class DocumentsDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        IdCardTemplate::firstOrCreate(
            ['name' => 'Student Card (Default)'],
            [
                'holder_type' => 'student',
                'background_color' => '#4f46e5',
                'text_color' => '#ffffff',
                'fields' => ['roll', 'blood_group', 'phone', 'session'],
                'footer_text' => 'If found, please return to the school office.',
                'signature_label' => 'Principal',
                'orientation' => 'portrait',
            ],
        );

        IdCardTemplate::firstOrCreate(
            ['name' => 'Staff Card (Default)'],
            [
                'holder_type' => 'staff',
                'background_color' => '#0ea5e9',
                'text_color' => '#ffffff',
                'fields' => ['phone', 'department'],
                'signature_label' => 'Principal',
                'orientation' => 'portrait',
            ],
        );

        // Certificates and letters: defined once in DefaultTemplates (the additive data
        // migration reads the same list). By name, trashed ones included, so re-running
        // the seeder never duplicates a template - or resurrects one the school deleted.
        foreach (DefaultTemplates::all() as $template) {
            CertificateTemplate::withTrashed()->firstOrCreate(
                ['name' => $template['name']],
                Arr::except($template, 'name'),
            );
        }
    }
}
