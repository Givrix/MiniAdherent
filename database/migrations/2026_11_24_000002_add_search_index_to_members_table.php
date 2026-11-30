<?php

use App\Models\Member;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->text('search')->nullable()->after('pseudo');
        });

        Member::query()->orderBy('id')->each(function (Member $member) {
            $member->search = $member->buildSearchIndex();
            $member->saveQuietly();
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('search');
        });
    }
};
