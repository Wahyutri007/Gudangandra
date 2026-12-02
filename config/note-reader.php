<?php

return [
    'enabled' => env('NOTE_READER_ENABLED', false),
    'url' => env('NOTE_READER_URL', 'http://127.0.0.1:11435/v1'),
    'model' => env('NOTE_READER_MODEL', 'gudangandra-nota'),
    'timeout' => 180,
];
