<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

/*
 * A member's place in a guide: which steps are done and which step they are
 * on. Keyed by the post and the guide's position in it, not by the card id,
 * because cards are rebuilt on every edit and progress must survive a typo fix.
 * `fingerprint` is a hash of the steps' text: when the steps change, the saved
 * ticks no longer say what they meant, so they start again.
 *
 * The member's own data: only they ever read it (Api\ProgressResource).
 */
return Migration::createTable('guide_progress', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('user_id');
    $table->unsignedInteger('post_id');
    $table->unsignedSmallInteger('position');
    $table->string('done', 1000);
    $table->unsignedSmallInteger('step')->default(1);
    $table->string('fingerprint', 16);
    $table->dateTime('started_at');
    $table->dateTime('completed_at')->nullable();
    $table->dateTime('updated_at');

    $table->unique(['user_id', 'post_id', 'position']);
    $table->index(['user_id', 'updated_at']);
    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
    $table->foreign('post_id')->references('id')->on('posts')->cascadeOnDelete();
});
