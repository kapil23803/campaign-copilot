<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });

        // Admins are the framework's users table, tied to exactly one brand.
        Schema::table('users', function (Blueprint $t) {
            $t->unsignedBigInteger('brand_id')->nullable()->index();
        });

        Schema::create('participants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('email');
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['brand_id', 'email']);
        });

        Schema::create('events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->date('date');
            $t->timestamps();
        });

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('event_id')->constrained()->cascadeOnDelete();
            $t->boolean('attended');
            $t->timestamps();
            $t->unique(['participant_id', 'event_id']);
        });

        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('event_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->string('name');
            $t->string('subject');
            $t->text('message');
            $t->string('status')->default('draft'); // draft | approved | sent
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
        });

        Schema::create('campaign_recipients', function (Blueprint $t) {
            $t->id();
            $t->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $t->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $t->unique(['campaign_id', 'participant_id']);
        });

        // The "outbox": writing a row here IS sending. Nothing leaves the system.
        // The unique key is what makes a retried job unable to send twice.
        Schema::create('message_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $t->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $t->string('to_email');
            $t->string('subject');
            $t->text('body');
            $t->timestamp('sent_at');
            $t->timestamps();
            $t->unique(['campaign_id', 'participant_id']);
        });

        Schema::create('tool_calls', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->unsignedBigInteger('brand_id')->nullable()->index();
            $t->text('request')->nullable();   // what the admin typed
            $t->string('tool');
            $t->json('arguments')->nullable();
            $t->json('result')->nullable();
            $t->boolean('is_error')->default(false);
            $t->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role'); // user | assistant
            $t->text('content');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['chat_messages', 'tool_calls', 'message_logs', 'campaign_recipients', 'campaigns', 'reviews', 'attendances', 'events', 'participants'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('brand_id'));
        Schema::dropIfExists('brands');
    }
};
