<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('forum_question_mcqs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('forum_question_id');
            $table->text('option');
            $table->boolean('is_correct')->default(false);
            $table->foreign('forum_question_id')->references('id')->on('forum_questions')->onDelete('cascade');
            $table->timestamps();
        });
        Schema::table('forum_answers', function (Blueprint $table) {
            $table->unsignedBigInteger('forum_question_mcqs')->nullable();
            $table->foreign('forum_question_mcqs')->references('id')->on('forum_question_mcqs')->nullOnDelete();
            $table->text('answer')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('forum_answers', function (Blueprint $table) {
            $table->dropForeign(['forum_question_mcqs']);
            $table->dropColumn('forum_question_mcqs');
            $table->text('answer')->nullable(false)->change();
        });
        Schema::dropIfExists('forum_question_mcqs');
    }
};
