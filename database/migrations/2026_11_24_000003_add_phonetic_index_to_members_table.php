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
            $table->text('phonetic')->nullable()->after('search');
        });

        Member::query()->orderBy('id')->each(function (Member $member) {
            $member->phonetic = $member->buildPhoneticIndex();
            $member->saveQuietly();
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('phonetic');
        });
    }
};
