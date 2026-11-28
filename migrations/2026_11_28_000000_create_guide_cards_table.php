<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

/*
 * One row per guide block, kept in step with the post that holds it
 * (Index\Indexer). It exists so the library can ask "which posts hold guides"
 * without reading every post on the forum. It is an INDEX, never the source:
 * where the post lives and who may see it are read from `posts` at query time.
 */
return Migration::createTable('guide_cards', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('post_id');
    $table->unsignedSmallInteger('position');
    $table->string('title', 255);
    $table->string('image', 2000)->nullable();
    $table->unsignedTinyInteger('difficulty')->nullable()->index();
    $table->unsignedInteger('total_seconds')->nullable()->index();
    $table->unsignedInteger('cost_minor')->nullable();
    $table->string('yields', 255)->nullable();
    $table->unsignedSmallInteger('step_count')->default(0);
    $table->unsignedTinyInteger('group_count')->default(0);
    // A post id, not a foreign key: a remix outlives its original.
    $table->unsignedInteger('based_on_post_id')->nullable()->index();

    $table->unique(['post_id', 'position']);
    $table->foreign('post_id')->references('id')->on('posts')->cascadeOnDelete();
});
