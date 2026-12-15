<?php

declare(strict_types=1);

return [
    // The cache store that keeps the marks; null is the app's default store. Every server and queue worker must share
    // it, so never `array`, and a store that is flushed or evicts early lets a repeat through.
    'store' => null,

    // Put in front of every mark's key in that store.
    'prefix' => 'notify-once:',
];
