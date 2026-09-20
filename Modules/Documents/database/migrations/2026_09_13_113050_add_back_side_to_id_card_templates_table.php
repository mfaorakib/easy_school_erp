<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional back-side design for an ID card — same shape as the front's own
 * columns (title/colors/footer) plus its own field checklist, so a template
 * can print a second, differently-laid-out side (address, guardian/emergency
 * contact, validity, etc.) instead of only ever the front card repeated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('id_card_templates', function (Blueprint $table) {
            $table->boolean('back_enabled')->default(false)->after('is_active');
            $table->string('back_title')->nullable()->after('back_enabled');
            $table->string('back_background_color', 20)->nullable()->after('back_title');
            $table->string('back_text_color', 20)->nullable()->after('back_background_color');
            $table->json('back_fields')->nullable()->after('back_text_color');
            $table->text('back_note')->nullable()->after('back_fields');
            $table->string('back_footer_text')->nullable()->after('back_note');
        });
    }

    public function down(): void
    {
        Schema::table('id_card_templates', function (Blueprint $table) {
            $table->dropColumn([
                'back_enabled', 'back_title', 'back_background_color',
                'back_text_color', 'back_fields', 'back_note', 'back_footer_text',
            ]);
        });
    }
};
