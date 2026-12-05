<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name')->default('Untitled Project');
            $table->text('description')->nullable();
            $table->json('files')->nullable();
            $table->json('messages')->nullable();
            $table->unsignedInteger('version')->default(0);
            $table->boolean('published')->default(false);
            $table->string('public_slug')->nullable()->unique();
            $table->string('status', 32)->default('pending');
            $table->json('files_planned')->nullable();
            $table->json('files_generated')->nullable();
            $table->string('current_file')->nullable();
            $table->text('error')->nullable();
            $table->json('business_inputs')->nullable();
            $table->json('business_context')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
