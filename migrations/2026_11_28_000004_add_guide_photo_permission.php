<?php

use Flarum\Database\Migration;
use Flarum\Group\Group;

// Members may upload photos for their guides; an admin can narrow it on the Permissions page.
return Migration::addPermissions([
    'ernestdefoe-stepwise.uploadPhotos' => Group::MEMBER_ID,
]);
