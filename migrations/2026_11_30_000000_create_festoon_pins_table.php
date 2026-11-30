<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * The discussions Festoon has claimed for an occasion. A row means Festoon
 * pinned it (`released` false) or found it already pinned by hand, or saw a
 * moderator change its pin (`released` true): a released discussion is never
 * pinned or unpinned by Festoon. The row goes when the occasion ends, and with
 * the discussion if that is deleted.
 */
return Migration::createTable(
    'festoon_pins',
    function (Blueprint $table) {
        $table->unsignedInteger('discussion_id')->primary();
        $table->foreign('discussion_id')->references('id')->on('discussions')->cascadeOnDelete();
        $table->string('look_id', 100);
        $table->boolean('released')->default(false);
        $table->dateTime('created_at');
    }
);
