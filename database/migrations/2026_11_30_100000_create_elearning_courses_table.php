<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online self-paced courses sold on the website. Each one points at a course on the
 * Moodle portal; paying gives access to that Moodle course.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('elearning_courses', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('summary')->nullable();
            $table->longText('description')->nullable();
            $table->string('cover_image')->nullable();
            $table->decimal('price', 10, 2);
            $table->unsignedBigInteger('moodle_course_id');
            $table->unsignedInteger('access_days')->nullable(); // null = no expiry
            $table->string('duration_text')->nullable();         // e.g. "6 weeks, about 3 hours a week"
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete(); // related college course, optional
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('elearning_courses');
    }
};
