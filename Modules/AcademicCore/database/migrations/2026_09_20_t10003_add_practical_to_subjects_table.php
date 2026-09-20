<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A subject can have BOTH a theory and a practical component -- Physics is
 * examined as theory 75 + practical 25, not as one or the other.
 *
 * The existing `type` enum('theory','practical') cannot express that: it makes
 * the subject one thing or the other. It stays as it is (it labels what kind of
 * subject this is, and the subject form already edits it); `has_practical` is
 * the separate question of whether a practical paper is also sat, and it is what
 * the exam side reads.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->boolean('has_practical')->default(false)->after('type');
        });

        // A subject already marked as a practical subject plainly has one, so it
        // starts out flagged rather than making someone re-tick every row.
        Schema::hasTable('subjects') && \DB::table('subjects')
            ->where('type', 'practical')
            ->update(['has_practical' => true]);
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropColumn('has_practical');
        });
    }
};
