<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Compress On Upload
    |--------------------------------------------------------------------------
    |
    | These are the defaults of the settings page of the addon in the control
    | panel. Once that page is saved, it decides, and this file only supplies
    | the API options beyond the compression level.
    |
    | Compress an asset when it is uploaded or reuploaded. Nothing is sent
    | until an API key is set (COMPRESSOR_API_KEY). The control panel action
    | and the compressor:assets command work with this turned off.
    |
    */

    'on_upload' => env('COMPRESSOR_ON_UPLOAD', true),

    /*
    |--------------------------------------------------------------------------
    | Asset Containers
    |--------------------------------------------------------------------------
    |
    | Handles of the asset containers to compress. Leave both lists empty for
    | all containers. "only" limits compression to the listed containers,
    | "except" leaves the listed containers out.
    |
    */

    'containers' => [
        'only' => [],
        'except' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Files To Skip
    |--------------------------------------------------------------------------
    |
    | Assets that are never sent to the API. Extensions are written without
    | the dot. A MIME type is either complete ("image/gif") or a whole group
    | ("video/*"). Sizes are in bytes; set "max_size" to the largest file of
    | your plan to keep larger files from being uploaded and refused.
    |
    */

    'skip' => [
        'extensions' => [],
        'mime_types' => [],
    ],

    'min_size' => 10_000,

    'max_size' => null,

    /*
    |--------------------------------------------------------------------------
    | Originals
    |--------------------------------------------------------------------------
    |
    | Keep the file as it was uploaded, so that a compressed asset can be
    | reverted, and so that compressing again starts from the original and
    | quality never degrades. The originals are stored outside the asset
    | containers, on the disk and under the path given here. On a host
    | without persistent local storage, point the disk at your S3 disk.
    |
    */

    'keep_originals' => env('COMPRESSOR_KEEP_ORIGINALS', true),

    'originals' => [
        'disk' => env('COMPRESSOR_ORIGINALS_DISK', 'local'),
        'path' => 'compressor/originals',
    ],

    /*
    |--------------------------------------------------------------------------
    | Glide Images
    |--------------------------------------------------------------------------
    |
    | Compress the images Glide generates: the resized versions your pages
    | serve. Every generated image is one more file sent to the API, so this
    | counts against your quota.
    |
    */

    'glide' => env('COMPRESSOR_GLIDE', false),

    /*
    |--------------------------------------------------------------------------
    | Savings In The Asset List
    |--------------------------------------------------------------------------
    |
    | Adds a "Compression" column to the asset list and a panel to the asset
    | editor that say what compression saved on each file. Nothing is written
    | to your blueprints.
    |
    */

    'savings_field' => env('COMPRESSOR_SAVINGS_FIELD', true),

    /*
    |--------------------------------------------------------------------------
    | API Options
    |--------------------------------------------------------------------------
    |
    | The settings of the API, as in its documentation, grouped by the kind of
    | file: image, video, audio, document. Without options a file is made
    | smaller in its own format.
    |
    | An asset is compressed in place, so an "output.format" is refused: it
    | would change the path of the asset and break every reference to it.
    |
    | 'options' => [
    |     'image' => ['compression' => 'high'],
    |     'video' => ['compression' => 'medium'],
    | ],
    |
    */

    'options' => [],

];
