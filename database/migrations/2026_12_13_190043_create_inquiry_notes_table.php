<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notes on an inquiry, kept like booking notes (author, date, newest first).
 * The comments already saved on inquiries become their first note, by whoever added the inquiry.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiry_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        DB::table('inquiries')->whereNotNull('message')->where('message', '!=', '')->orderBy('id')
            ->chunk(500, function ($inquiries): void {
                DB::table('inquiry_notes')->insert($inquiries->map(fn (object $inquiry): array => [
                    'inquiry_id' => $inquiry->id,
                    'user_id' => $inquiry->created_by,
                    'body' => $inquiry->message,
                    'created_at' => $inquiry->created_at,
                    'updated_at' => $inquiry->created_at,
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiry_notes');
    }
};
