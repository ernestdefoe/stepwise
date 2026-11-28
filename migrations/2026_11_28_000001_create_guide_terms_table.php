<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

/*
 * What the library looks guides up by, rebuilt with their card:
 *   - `word`: each word of the title, lowercased, so a search matches a word
 *     STARTING with what was typed and never needs a leading wildcard;
 *   - `tool` / `material`: an item's key (Items::key), for "needs" filters;
 *   - `photo`: the name of one of our uploaded photos the guide shows, so a
 *     photo is only deleted once no guide shows it.
 */
return Migration::createTable('guide_terms', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('card_id');
    $table->string('kind', 10);
    $table->string('term', 120);
    $table->string('label', 255)->nullable();

    $table->index(['kind', 'term']);
    $table->foreign('card_id')->references('id')->on('guide_cards')->cascadeOnDelete();
});
