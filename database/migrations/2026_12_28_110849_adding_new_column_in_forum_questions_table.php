<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('forum_questions', function (Blueprint $table) {
            //
            $table->unsignedBigInteger('admin_id')->nullable()->after('user_id');
            $table->foreign('admin_id')->references('id')->on('users')->onDelete('cascade');
            $table->unsignedBigInteger('exam_type_id')->nullable()->after('admin_id');
            $table->foreign('exam_type_id')->references('id')->on('exam_types')->onDelete('cascade');
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->boolean('created_by_admin')->default(false)->after('exam_type_id');
        });
        DB::statement("
            UPDATE forum_questions fq
            INNER JOIN student_profiles sp ON sp.id = fq.user_id
            SET fq.exam_type_id = sp.exam_type_id
            WHERE fq.exam_type_id IS NULL
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('forum_questions', function (Blueprint $table) {
            $table->dropForeign(['admin_id']);
            $table->dropForeign(['exam_type_id']);

            $table->dropColumn([
                'admin_id',
                'exam_type_id',
                'created_by_admin'
            ]);
        });
    }
};
