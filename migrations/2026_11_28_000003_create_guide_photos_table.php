<?php

use ErnestDefoe\Stepwise\Photos\Photos;
use Flarum\Database\Migration;
use Illuminate\Container\Container;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

/*
 * Photos members upload for their guides (Photos\Photos): who uploaded which
 * file, and the post that first showed it (null until a saved post does).
 * Dropping the table on purge deletes the files too; disabling keeps them.
 */
$create = Migration::createTable('guide_photos', function (Blueprint $table) {
    $table->increments('id');
    $table->string('name', 40)->unique();
    $table->unsignedInteger('user_id')->nullable()->index();
    $table->unsignedInteger('post_id')->nullable()->index();
    $table->dateTime('created_at')->index();

    $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
});

$drop = $create['down'];
$create['down'] = function (Builder $schema) use ($drop) {
    // A migration closure is handed only the schema builder; Flarum's own
    // resolve() helper is this same Container::getInstance() call.
    Photos::purge(Container::getInstance());
    $drop($schema);
};

return $create;
